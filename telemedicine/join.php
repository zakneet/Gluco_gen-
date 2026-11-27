<?php
declare(strict_types=1);
require dirname(__DIR__) . '/includes/bootstrap.php';

use GlucoGen\Services\Access;
use GlucoGen\Services\AppointmentService;
use GlucoGen\Services\Auth;
use GlucoGen\Services\Database;

/** Opens the stored Meet URL after checking access and re-validating the link. */
$u = Auth::require('patient', 'doctor');
$a = Access::requireAppointment($u, input_int('id'));
$url = (string) Database::value('SELECT meet_url FROM teleconsultations WHERE appointment_id = ?', [$a['id']]);
if ($a['appt_type'] !== 'en_ligne' || !in_array($a['status'], ['confirme', 'reporte'], true) || $url === '' || AppointmentService::validateMeetUrl($url) !== null) {
    flash('error', 'Le lien de consultation n’est pas disponible pour ce rendez-vous.');
    redirect('telemedicine/consultation.php?id=' . $a['id']);
}
log_activity('teleconsultation', 'appointment', (int) $a['id'], ['action' => 'rejoindre', 'role' => $u['role']]);
header('Referrer-Policy: no-referrer');
header('Location: ' . $url, true, 302);
exit;
