<?php
declare(strict_types=1);

namespace GlucoGen\Services;

/** Physician controlled lifecycle of recommendations (AI suggestions and physician authored). */
final class RecommendationService
{
    public const CATEGORIES = [
        'suivi' => 'Suivi', 'mesures' => 'Mesures', 'hygiene_de_vie' => 'Hygiène de vie', 'examens' => 'Examens complémentaires',
        'consultation' => 'Consultation', 'qualite_donnees' => 'Qualité des données', 'qualite_sequence' => 'Qualité de séquence',
        'annotation' => 'Annotation génétique', 'modele' => 'Modèle IA', 'donnees_modele' => 'Données du modèle', 'interpretation' => 'Interprétation',
    ];

    public static function categoryLabel(string $c): string
    {
        return self::CATEGORIES[$c] ?? ucfirst(str_replace('_', ' ', $c));
    }

    public static function create(array $doctor, int $patientId, string $category, string $content, ?int $reportId, bool $share): int
    {
        $id = Database::insert('recommendations', [
            'patient_id' => $patientId, 'doctor_id' => $doctor['doctor_id'], 'report_id' => $reportId, 'origin' => 'medecin',
            'category' => array_key_exists($category, self::CATEGORIES) ? $category : 'suivi', 'content' => $content,
            'status' => 'approuvee', 'is_shared' => $share ? 1 : 0, 'shared_at' => $share ? date('Y-m-d H:i:s') : null,
        ]);
        ActivityLog::record('recommandation_creee', 'recommendation', $id, ['patient_id' => $patientId, 'partagee' => $share]);
        if ($share) self::notifyShared($id);
        return $id;
    }

    /** @return string|null error */
    public static function act(array $doctor, int $id, string $action, ?string $content = null): ?string
    {
        $r = Database::one('SELECT * FROM recommendations WHERE id = ?', [$id]);
        if (!$r || !Access::doctorHasPatient((int) $doctor['doctor_id'], (int) $r['patient_id'])) {
            return 'Recommandation introuvable ou non autorisée.';
        }
        switch ($action) {
            case 'edit':
                $content = trim((string) $content);
                if (mb_strlen($content) < 5) return 'Le texte est trop court.';
                // Editing an AI suggestion turns it into physician authored content
                Database::exec("UPDATE recommendations SET content = ?, origin = 'medecin', doctor_id = ? WHERE id = ?", [$content, $doctor['doctor_id'], $id]);
                break;
            case 'approve':
                Database::exec("UPDATE recommendations SET status = 'approuvee', doctor_id = ? WHERE id = ?", [$doctor['doctor_id'], $id]);
                break;
            case 'reject':
                Database::exec("UPDATE recommendations SET status = 'rejetee', is_shared = 0 WHERE id = ?", [$id]);
                break;
            case 'share':
                if (!in_array($r['status'], ['approuvee', 'proposee'], true)) return 'Seule une recommandation approuvée peut être partagée.';
                if ($r['origin'] === 'ia') {
                    // An AI suggestion must be reviewed: sharing it means the physician endorses and approves it
                    Database::exec("UPDATE recommendations SET origin = 'medecin' WHERE id = ?", [$id]);
                }
                Database::exec("UPDATE recommendations SET status = 'approuvee', is_shared = 1, shared_at = NOW(), doctor_id = ? WHERE id = ?", [$doctor['doctor_id'], $id]);
                self::notifyShared($id);
                break;
            case 'unshare':
                Database::exec('UPDATE recommendations SET is_shared = 0 WHERE id = ?', [$id]);
                break;
            case 'complete':
                Database::exec("UPDATE recommendations SET status = 'completee' WHERE id = ?", [$id]);
                break;
            case 'archive':
                Database::exec("UPDATE recommendations SET status = 'archivee', is_shared = 0 WHERE id = ?", [$id]);
                break;
            default:
                return 'Action inconnue.';
        }
        ActivityLog::record('recommandation_modifiee', 'recommendation', $id, ['action' => $action, 'patient_id' => (int) $r['patient_id']]);
        return null;
    }

    private static function notifyShared(int $id): void
    {
        $r = Database::one(
            'SELECT r.content, p.user_id, du.first_name AS d_first, du.last_name AS d_last FROM recommendations r JOIN patients p ON p.id = r.patient_id
             LEFT JOIN doctors d ON d.id = r.doctor_id LEFT JOIN users du ON du.id = d.user_id WHERE r.id = ?', [$id]);
        if ($r && $r['user_id']) {
            Notifier::notify((int) $r['user_id'], 'recommandation', 'Nouvelle recommandation de votre médecin', mb_strimwidth($r['content'], 0, 160, '…'),
                'patient/recommendations.php', 'recommandation', ['doctor' => $r['d_first'] . ' ' . $r['d_last'], 'content' => $r['content']]);
        }
    }
}
