<?php
declare(strict_types=1);

/**
 * Appointment reminder processor. Run from the Windows Task Scheduler (or cron) every 15 minutes:
 *   C:\xampp\php\php.exe C:\path\to\GlucoGen\cron\reminders.php
 * Each appointment is claimed atomically (reminder_sent_at), so a reminder is never sent twice.
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit;
}
require dirname(__DIR__) . '/includes/bootstrap.php';

$r = GlucoGen\Services\AppointmentService::processReminders();
GlucoGen\Services\ActivityLog::record('rappels_traites', null, null, $r + ['source' => 'cron']);
echo date('Y-m-d H:i:s') . ' rappels envoyés : ' . $r['processed'] . PHP_EOL;
