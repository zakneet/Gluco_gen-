<?php
declare(strict_types=1);

namespace GlucoGen\Services;

/**
 * Ownership rules, enforced server side for every record access:
 *  - a patient only reaches his own patient row;
 *  - a doctor only reaches patients assigned to him (one referring doctor per patient);
 *  - an administrator manages accounts but does not read clinical content.
 */
final class Access
{
    public static function canViewPatient(array $user, int $patientId): bool
    {
        if ($patientId <= 0) return false;
        return match ($user['role']) {
            'patient' => ($user['patient_id'] ?? 0) === $patientId,
            'doctor' => self::doctorHasPatient((int) ($user['doctor_id'] ?? 0), $patientId),
            default => false,
        };
    }

    public static function canEditClinical(array $user, int $patientId): bool
    {
        return $user['role'] === 'doctor' && self::doctorHasPatient((int) $user['doctor_id'], $patientId);
    }

    public static function doctorHasPatient(int $doctorId, int $patientId): bool
    {
        return (bool) Database::value(
            'SELECT 1 FROM doctor_patient_assignments WHERE doctor_id = ? AND patient_id = ?',
            [$doctorId, $patientId]
        );
    }

    public static function doctorForPatient(int $patientId): ?array
    {
        return Database::one(
            'SELECT d.id AS doctor_id, u.id AS user_id, u.first_name, u.last_name, u.email, d.specialty
             FROM doctor_patient_assignments a JOIN doctors d ON d.id = a.doctor_id JOIN users u ON u.id = d.user_id
             WHERE a.patient_id = ?',
            [$patientId]
        );
    }

    public static function requirePatient(array $user, int $patientId): array
    {
        if (!self::canViewPatient($user, $patientId)) {
            ActivityLog::record('acces_refuse', 'patient', $patientId);
            abort_forbidden();
        }
        $p = Database::one('SELECT * FROM patients WHERE id = ?', [$patientId]);
        if (!$p) abort_not_found();
        return $p;
    }

    /** Load a sequence after checking the caller may see its patient. */
    public static function requireSequence(array $user, int $sequenceId): array
    {
        $s = Database::one(
            'SELECT s.*, g.symbol AS gene_symbol, g.full_name AS gene_name FROM patient_sequences s LEFT JOIN genes g ON g.id = s.gene_id WHERE s.id = ?',
            [$sequenceId]
        );
        if (!$s) abort_not_found();
        self::requirePatient($user, (int) $s['patient_id']);
        return $s;
    }

    public static function requireAppointment(array $user, int $id): array
    {
        $a = Database::one('SELECT * FROM appointments WHERE id = ?', [$id]);
        if (!$a) abort_not_found();
        $ok = ($user['role'] === 'patient' && (int) $a['patient_id'] === ($user['patient_id'] ?? 0))
            || ($user['role'] === 'doctor' && (int) $a['doctor_id'] === ($user['doctor_id'] ?? 0));
        if (!$ok) {
            ActivityLog::record('acces_refuse', 'appointment', $id);
            abort_forbidden();
        }
        return $a;
    }
}
