<?php
declare(strict_types=1);

namespace GlucoGen\Services;

final class AnalysisService
{
    public const FEATURES = [
        'age' => ['Âge', 'ans', 'metabolique'],
        'sex_male' => ['Sexe masculin (0/1)', '', 'metabolique'],
        'bmi' => ['IMC', 'kg/m²', 'metabolique'],
        'hba1c' => ['HbA1c', '%', 'metabolique'],
        'glucose_mgdl' => ['Glycémie', 'mg/dL', 'metabolique'],
        'systolic' => ['Pression systolique', 'mmHg', 'metabolique'],
        'tcf7l2_rs7903146' => ['TCF7L2 rs7903146 (copies simulées)', '', 'genetique'],
        'pparg_rs1801282' => ['PPARG rs1801282 (copies simulées)', '', 'genetique'],
        'kcnj11_rs5219' => ['KCNJ11 rs5219 (copies simulées)', '', 'genetique'],
        'slc30a8_rs13266634' => ['SLC30A8 rs13266634 (copies simulées)', '', 'genetique'],
        'n_other_variants' => ['Autres variations non annotées', '', 'genetique'],
    ];

    public static function featureLabel(string $f): string
    {
        return self::FEATURES[$f][0] ?? $f;
    }

    /** Builds the model input from stored data. Returns [features, warnings, errors, context]. */
    public static function buildFeatures(int $patientId): array
    {
        $p = Database::one('SELECT * FROM patients WHERE id = ?', [$patientId]);
        $errors = [];
        $warnings = [];
        $f = [];
        $f['age'] = age_from($p['birth_date'] ?? null);
        if ($f['age'] === null) $errors[] = 'Date de naissance manquante.';
        $f['sex_male'] = ($p['sex'] ?? '') === 'M' ? 1 : 0;

        $latest = static fn(string $col) => Database::one(
            "SELECT $col AS v, review_status, measured_at FROM medical_measurements WHERE patient_id = ? AND $col IS NOT NULL ORDER BY measured_at DESC LIMIT 1",
            [$patientId]
        );
        $unverified = 0;
        foreach (['hba1c' => 'hba1c', 'glucose_mgdl' => 'glucose_mgdl', 'systolic' => 'systolic', 'bmi' => 'bmi'] as $key => $col) {
            $row = $latest($col);
            if (!$row && $key === 'bmi') {
                $w = $latest('weight_kg');
                $h = $latest('height_cm');
                if ($w && $h && (float) $h['v'] > 0) {
                    $row = ['v' => round((float) $w['v'] / (((float) $h['v'] / 100) ** 2), 1), 'review_status' => $w['review_status']];
                }
            }
            if (!$row) {
                $errors[] = 'Mesure manquante : ' . self::featureLabel($key) . '.';
                $f[$key] = null;
                continue;
            }
            $f[$key] = (float) $row['v'];
            if ($row['review_status'] !== 'verifie') $unverified++;
        }
        if ($unverified > 0) {
            $warnings[] = $unverified . ' mesure(s) utilisée(s) non vérifiée(s) par le médecin.';
        }

        $mapped = Database::all('SELECT id, feature_key, gene_id FROM genetic_variants WHERE feature_key IS NOT NULL');
        $seqs = Database::all('SELECT id, gene_id, sequence FROM patient_sequences WHERE patient_id = ?', [$patientId]);
        $genesWithSeq = array_unique(array_map(fn($s) => (int) $s['gene_id'], $seqs));
        foreach ($mapped as $m) {
            $z = Database::value(
                "SELECT MAX(CASE sv.zygosity WHEN 'homozygote' THEN 2 ELSE 1 END)
                 FROM sequence_variants sv JOIN patient_sequences s ON s.id = sv.sequence_id
                 WHERE s.patient_id = ? AND sv.variant_id = ?",
                [$patientId, $m['id']]
            );
            $f[$m['feature_key']] = $z === null ? 0 : (int) $z;
            if (!in_array((int) $m['gene_id'], $genesWithSeq, true)) {
                $sym = Database::value('SELECT symbol FROM genes WHERE id = ?', [$m['gene_id']]);
                $warnings[] = "Aucune séquence $sym : la variable génétique correspondante vaut 0 par défaut.";
            }
        }
        $f['n_other_variants'] = (int) Database::value(
            'SELECT COUNT(*) FROM sequence_variants sv JOIN patient_sequences s ON s.id = sv.sequence_id WHERE s.patient_id = ? AND sv.variant_id IS NULL',
            [$patientId]
        );
        $ambiguous = 0;
        foreach ($seqs as $s) {
            $ambiguous += preg_match_all('/[NRYKMSWBDHV]/', $s['sequence']);
        }
        $ordered = [];
        foreach (array_keys(self::FEATURES) as $k) {
            $ordered[$k] = $f[$k] ?? null;
        }
        return [$ordered, $warnings, $errors, ['sequence_ids' => array_map(fn($s) => (int) $s['id'], $seqs), 'unverified' => $unverified, 'ambiguous' => $ambiguous]];
    }

    /** Runs the model and stores analysis, explanations, report and AI suggestions. */
    public static function run(array $user, int $patientId): array
    {
        [$features, $warnings, $errors, $ctx] = self::buildFeatures($patientId);
        if ($errors) {
            return ['ok' => false, 'error' => 'Données insuffisantes pour lancer l’analyse. ' . implode(' ', $errors)];
        }
        $res = AiClient::request('POST', '/predict', ['features' => $features]);
        if (!$res['ok']) {
            return ['ok' => false, 'error' => $res['error']];
        }
        $d = $res['data'];
        $doctor = Access::doctorForPatient($patientId);

        $analysisId = Database::transaction(function () use ($d, $features, $warnings, $ctx, $patientId, $user, $doctor) {
            $modelId = Database::value('SELECT id FROM ai_models WHERE version = ?', [$d['model']['version']]);
            if (!$modelId) {
                $info = AiClient::modelInfo();
                $meta = $info['ok'] ? $info['data']['model'] : [];
                Database::exec('UPDATE ai_models SET is_active = 0');
                $modelId = Database::insert('ai_models', [
                    'name' => $d['model']['name'], 'version' => $d['model']['version'], 'algorithm' => $d['model']['algorithm'],
                    'trained_at' => isset($meta['trained_at']) ? date('Y-m-d H:i:s', strtotime($meta['trained_at'])) : date('Y-m-d H:i:s'),
                    'dataset_rows' => $meta['dataset']['rows'] ?? null, 'dataset_seed' => $meta['dataset']['seed'] ?? null,
                    'metrics_json' => isset($meta['metrics']) ? json_encode(['rf' => $meta['metrics'], 'baseline' => $meta['baseline_metrics'] ?? null]) : null,
                    'features_json' => json_encode($d['features_used']), 'is_active' => 1,
                ]);
            }
            $limitations = array_merge($d['limitations'], $warnings);
            $aid = Database::insert('ai_analysis', [
                'analysis_uid' => 'AN-' . date('Ymd') . '-' . strtoupper(bin2hex(random_bytes(4))),
                'patient_id' => $patientId, 'model_id' => $modelId, 'requested_by' => $user['id'],
                'prediction_class' => $d['prediction'], 'prediction_label' => $d['label'], 'probability' => $d['probability'],
                'probabilities_json' => json_encode($d['probabilities']), 'input_features_json' => json_encode($features),
                'sequence_ids_json' => json_encode($ctx['sequence_ids']), 'limitations' => implode("\n", $limitations),
                'dataset_status' => $d['dataset_status'],
            ]);
            $method = $d['explanation']['method'];
            foreach ($d['explanation']['contributions'] as $c) {
                Database::insert('ai_explanations', ['analysis_id' => $aid, 'method' => $method, 'feature' => $c['feature'],
                    'feature_value' => $c['value'], 'contribution' => $c['contribution']]);
            }
            foreach (['model' => 'importance_modele', 'permutation' => 'permutation'] as $src => $m) {
                foreach ($d['global_importance'][$src] as $feat => $v) {
                    Database::insert('ai_explanations', ['analysis_id' => $aid, 'method' => $m, 'feature' => $feat,
                        'feature_value' => $features[$feat] ?? null, 'contribution' => $v]);
                }
            }
            $reportId = Database::insert('reports', ['analysis_id' => $aid, 'patient_id' => $patientId, 'doctor_id' => $doctor['doctor_id'] ?? null, 'status' => 'genere']);
            foreach (self::suggestions($patientId, $features, (float) $d['probability'], $ctx, $warnings) as [$cat, $text]) {
                Database::insert('recommendations', ['patient_id' => $patientId, 'doctor_id' => $doctor['doctor_id'] ?? null, 'report_id' => $reportId,
                    'origin' => 'ia', 'category' => $cat, 'content' => $text, 'status' => 'proposee']);
            }
            return $aid;
        });
        ActivityLog::record('analyse_ia', 'ai_analysis', $analysisId, ['patient_id' => $patientId, 'classe' => $d['prediction']]);
        $reportId = (int) Database::value('SELECT id FROM reports WHERE analysis_id = ?', [$analysisId]);
        return ['ok' => true, 'analysis_id' => $analysisId, 'report_id' => $reportId];
    }

    /** Explicit, rule based informational suggestions. Never treatments. */
    private static function suggestions(int $patientId, array $f, float $prob, array $ctx, array $warnings): array
    {
        $out = [];
        if ($ctx['unverified'] > 0) {
            $out[] = ['qualite_donnees', 'Vérifier les mesures saisies par le patient utilisées dans l’analyse : ' . $ctx['unverified'] . ' valeur(s) ne sont pas encore validées.'];
        }
        if ($ctx['ambiguous'] > 0) {
            $out[] = ['qualite_sequence', 'Revoir la qualité des séquences : ' . $ctx['ambiguous'] . ' position(s) ambiguë(s) (codes IUPAC) détectée(s).'];
        }
        foreach (['tcf7l2_rs7903146' => 'rs7903146 (TCF7L2)', 'pparg_rs1801282' => 'rs1801282 (PPARG)', 'kcnj11_rs5219' => 'rs5219 (KCNJ11)', 'slc30a8_rs13266634' => 'rs13266634 (SLC30A8)'] as $k => $name) {
            if (($f[$k] ?? 0) > 0) {
                $out[] = ['annotation', "Explorer l’annotation du variant simulé associé à $name et consulter les références du catalogue scientifique."];
            }
        }
        if ($prob < 0.6) {
            $out[] = ['modele', 'Confiance du modèle modérée (' . number_format($prob * 100, 0) . ' %). Envisager une nouvelle analyse après mise à jour des données.'];
        }
        if (($f['hba1c'] ?? 0) >= 6.5 || ($f['glucose_mgdl'] ?? 0) >= 126) {
            $out[] = ['mesures', 'Revoir les mesures métaboliques récentes (HbA1c ' . num($f['hba1c']) . ' %, glycémie ' . num($f['glucose_mgdl'], 0) . ' mg/dL) dans leur contexte clinique.'];
        }
        if ($warnings && !$ctx['unverified']) {
            $out[] = ['donnees_modele', 'Examiner les données utilisées par le modèle : ' . $warnings[0]];
        }
        $out[] = ['interpretation', 'La classification est expérimentale : toute interprétation clinique relève du médecin.'];
        return $out;
    }
}
