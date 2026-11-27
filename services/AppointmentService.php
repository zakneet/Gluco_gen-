<?php
declare(strict_types=1);

namespace GlucoGen\Services;

final class AppointmentService
{
    public const OPEN = ['en_attente', 'confirme', 'reporte'];

    public static function validateMeetUrl(string $url): ?string
    {
        $url = trim($url);
        if ($url === '') return null;
        if (!filter_var($url, FILTER_VALIDATE_URL)) return 'Lien invalide.';
        $p = parse_url($url);
        if (($p['scheme'] ?? '') !== 'https' || strtolower($p['host'] ?? '') !== 'meet.google.com') {
            return 'Le lien doit être une adresse https://meet.google.com/...';
        }
        if (!preg_match('#^/[a-z]{3}-[a-z]{4}-[a-z]{3}$#', $p['path'] ?? '') && !preg_match('#^/lookup/[A-Za-z0-9_-]+$#', $p['path'] ?? '')) {
            return 'Format de code Meet attendu : abc-defg-hij.';
        }
        return null;
    }

    /** Returns a conflicting appointment for the doctor, or null. */
    public static function conflict(int $doctorId, string $start, int $duration, ?int $ignoreId = null): ?array
    {
        return Database::one(
            "SELECT * FROM appointments WHERE doctor_id = ? AND status IN ('en_attente','confirme','reporte') AND id <> ?
             AND starts_at < DATE_ADD(?, INTERVAL ? MINUTE) AND DATE_ADD(starts_at, INTERVAL duration_min MINUTE) > ? LIMIT 1",
            [$doctorId, $ignoreId ?? 0, $start, $duration, $start]
        );
    }

    /** Validates date, time, duration. Returns [datetime string, error]. */
    public static function parseSlot(string $date, string $time, int $duration, bool $allowPast = false): array
    {
        $dt = \DateTime::createFromFormat('Y-m-d H:i', $date . ' ' . $time);
        if (!$dt || $dt->format('Y-m-d H:i') !== $date . ' ' . $time) {
            return [null, 'Date ou heure invalide.'];
        }
        if (!$allowPast && $dt < new \DateTime()) {
            return [null, 'Le créneau doit être situé dans le futur.'];
        }
        $h = (int) $dt->format('G');
        if ($h < 7 || $h > 20) {
            return [null, 'Les rendez-vous sont possibles entre 7 h et 20 h.'];
        }
        if (!in_array($duration, [15, 20, 30, 45, 60], true)) {
            return [null, 'Durée invalide.'];
        }
        return [$dt->format('Y-m-d H:i:00'), null];
    }

    public static function context(int $appointmentId): array
    {
        return Database::one(
            'SELECT a.*, p.first_name AS p_first, p.last_name AS p_last, p.user_id AS p_user, p.code AS p_code,
                    du.first_name AS d_first, du.last_name AS d_last, du.id AS d_user, t.meet_url, t.summary, t.completed_at, t.id AS tele_id
             FROM appointments a JOIN patients p ON p.id = a.patient_id JOIN doctors d ON d.id = a.doctor_id JOIN users du ON du.id = d.user_id
             LEFT JOIN teleconsultations t ON t.appointment_id = a.id WHERE a.id = ?',
            [$appointmentId]
        ) ?? [];
    }

    public static function emailVars(array $c): array
    {
        $ts = strtotime($c['starts_at']);
        return [
            'first_name' => $c['p_first'], 'doctor' => $c['d_first'] . ' ' . $c['d_last'],
            'date' => fr_date($c['starts_at']), 'time' => date('H:i', $ts),
            'type' => label('appt_type', $c['appt_type']), 'meet_url' => $c['meet_url'] ?? '',
        ];
    }

    /** Sends reminders for confirmed appointments in the next 24 hours, once. */
    public static function processReminders(): array
    {
        $rows = Database::all(
            "SELECT id FROM appointments WHERE status IN ('confirme','reporte') AND reminder_sent_at IS NULL
             AND starts_at > NOW() AND starts_at <= DATE_ADD(NOW(), INTERVAL 24 HOUR)"
        );
        $sent = 0;
        foreach ($rows as $r) {
            // claim the row first so two concurrent runs never send twice
            if (Database::exec('UPDATE appointments SET reminder_sent_at = NOW() WHERE id = ? AND reminder_sent_at IS NULL', [$r['id']]) !== 1) {
                continue;
            }
            $c = self::context((int) $r['id']);
            $vars = self::emailVars($c);
            if ($c['p_user']) {
                Notifier::notify((int) $c['p_user'], 'rappel', 'Rappel : rendez-vous ' . $vars['date'] . ' à ' . $vars['time'],
                    'Avec le Dr ' . $vars['doctor'] . ' (' . $vars['type'] . ').', 'patient/appointments.php', 'rappel', $vars);
            }
            Notifier::notify((int) $c['d_user'], 'rappel', 'Rappel : ' . $c['p_first'] . ' ' . $c['p_last'] . ' à ' . $vars['time'],
                $vars['date'] . ', ' . $vars['type'] . '.', 'doctor/appointments.php');
            $sent++;
        }
        return ['processed' => $sent];
    }
}
