<?php
declare(strict_types=1);

namespace GlucoGen\Services;

/**
 * Imports a bundle produced by python_ai/generator.py.
 * Regeneration replaces synthetic patients (no login account) and the synthetic data attached
 * to demo accounts. Data entered by real users (patient or doctor measurements, uploaded
 * sequences) is never deleted.
 */
final class DatasetImporter
{
    public static function import(array $bundle, ?int $byUser): array
    {
        if (empty($bundle['patients']) || empty($bundle['references'])) {
            throw new \RuntimeException('Bundle synthétique incomplet.');
        }
        $genes = [];
        foreach (Database::all('SELECT id, symbol FROM genes') as $g) {
            $genes[$g['symbol']] = (int) $g['id'];
        }
        $doctors = array_map('intval', array_column(
            Database::all("SELECT d.id FROM doctors d JOIN users u ON u.id = d.user_id WHERE u.status = 'active' ORDER BY u.is_demo DESC, d.id"), 'id'));
        if (!$doctors) {
            throw new \RuntimeException('Aucun médecin actif pour l’affectation des patients synthétiques.');
        }

        return Database::transaction(function () use ($bundle, $genes, $doctors, $byUser) {
            foreach ($bundle['references'] as $r) {
                if (!isset($genes[$r['gene']])) continue;
                Database::exec(
                    'INSERT INTO reference_sequences (gene_id, label, sequence, seq_length, is_synthetic, generator_seed) VALUES (?,?,?,?,1,?)
                     ON DUPLICATE KEY UPDATE sequence = VALUES(sequence), seq_length = VALUES(seq_length), generator_seed = VALUES(generator_seed), label = VALUES(label)',
                    [$genes[$r['gene']], 'Référence synthétique ' . $r['gene'] . ' (non génomique)', $r['sequence'], $r['length'], $bundle['reference_seed']]
                );
            }
            $variantIds = [];
            foreach ($bundle['mapped_variants'] as $m) {
                Database::exec('UPDATE genetic_variants SET synthetic_position = ?, feature_key = ? WHERE rsid = ?', [$m['position'], $m['feature_key'], $m['rsid']]);
                $variantIds[$m['feature_key']] = (int) Database::value('SELECT id FROM genetic_variants WHERE rsid = ?', [$m['rsid']]);
            }

            $removed = Database::exec('DELETE FROM patients WHERE is_synthetic = 1 AND user_id IS NULL');
            $demoPatients = Database::all("SELECT p.id FROM patients p JOIN users u ON u.id = p.user_id WHERE u.is_demo = 1 AND u.role = 'patient' ORDER BY p.id");
            foreach ($demoPatients as $dp) {
                Database::exec("DELETE FROM medical_measurements WHERE patient_id = ? AND source = 'synthetique'", [$dp['id']]);
                Database::exec("DELETE FROM patient_sequences WHERE patient_id = ? AND origin = 'synthetique'", [$dp['id']]);
            }

            $created = 0;
            $attached = 0;
            foreach ($bundle['patients'] as $i => $prof) {
                if (isset($demoPatients[$i])) {
                    $pid = (int) $demoPatients[$i]['id'];
                    Database::exec('UPDATE patients SET birth_date = ?, sex = ?, synthetic_scenario = ? WHERE id = ?', [$prof['birth_date'], $prof['sex'], $prof['scenario'], $pid]);
                    $attached++;
                } else {
                    $pid = Database::insert('patients', [
                        'code' => 'GG-S-' . str_pad((string) ($prof['index'] + 1), 4, '0', STR_PAD_LEFT) . '-' . $bundle['seed'],
                        'first_name' => $prof['first_name'], 'last_name' => $prof['last_name'], 'birth_date' => $prof['birth_date'],
                        'sex' => $prof['sex'], 'is_synthetic' => 1, 'synthetic_scenario' => $prof['scenario'],
                        'diabetes_context' => 'Profil synthétique généré automatiquement',
                    ]);
                    Database::insert('doctor_patient_assignments', ['doctor_id' => $doctors[$created % count($doctors)], 'patient_id' => $pid, 'assigned_by' => $byUser]);
                    $created++;
                }
                foreach ($prof['measurements'] as $m) {
                    $bmi = ($m['weight_kg'] && $m['height_cm']) ? round($m['weight_kg'] / (($m['height_cm'] / 100) ** 2), 1) : null;
                    Database::insert('medical_measurements', [
                        'patient_id' => $pid, 'measured_at' => $m['measured_at'], 'glucose_mgdl' => $m['glucose_mgdl'], 'hba1c' => $m['hba1c'],
                        'weight_kg' => $m['weight_kg'], 'height_cm' => $m['height_cm'], 'bmi' => $bmi, 'systolic' => $m['systolic'],
                        'diastolic' => $m['diastolic'], 'source' => 'synthetique', 'review_status' => 'verifie',
                        'notes' => 'Mesure synthétique (générateur, seed ' . $bundle['seed'] . ')',
                    ]);
                }
                foreach ($prof['sequences'] as $s) {
                    $seq = $s['sequence'];
                    $sid = Database::insert('patient_sequences', [
                        'patient_id' => $pid, 'gene_id' => $genes[$s['gene']] ?? null,
                        'identifier' => 'SYN-' . $s['gene'] . '-' . $pid . '-' . $bundle['seed'],
                        'label' => 'Séquence synthétique ' . $s['gene'], 'sequence' => $seq, 'seq_length' => strlen($seq),
                        'gc_content' => SequenceService::gcContent($seq), 'origin' => 'synthetique', 'is_synthetic' => 1,
                        'fasta_header' => 'synthetic|' . $s['gene'] . '|seed=' . $bundle['seed'],
                        'notes' => 'Séquence simulée : aucune valeur biologique ou clinique.',
                    ]);
                    foreach ($s['variants'] as $v) {
                        Database::insert('sequence_variants', [
                            'sequence_id' => $sid, 'variant_id' => $v['feature_key'] ? ($variantIds[$v['feature_key']] ?? null) : null,
                            'position' => $v['position'], 'ref_nt' => $v['ref'], 'alt_nt' => $v['alt'], 'variant_type' => 'SNV',
                            'zygosity' => $v['zygosity'], 'annotation' => $v['annotation'], 'source' => 'Générateur synthétique', 'is_synthetic' => 1,
                        ]);
                    }
                }
            }
            $summary = ['crees' => $created, 'comptes_demo' => $attached, 'supprimes' => $removed, 'entrainement' => $bundle['training'] ?? null];
            Database::insert('dataset_runs', [
                'seed' => (int) $bundle['seed'], 'app_patients' => count($bundle['patients']),
                'training_rows' => (int) ($bundle['training']['rows'] ?? 0), 'summary_json' => json_encode($summary, JSON_UNESCAPED_UNICODE), 'created_by' => $byUser,
            ]);
            return $summary;
        });
    }
}
