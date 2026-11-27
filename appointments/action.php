<?php
declare(strict_types=1);
require dirname(__DIR__) . '/includes/app.php';

use GlucoGen\Services\Access;
use GlucoGen\Services\AppointmentService;
use GlucoGen\Services\Auth;
use GlucoGen\Services\Database;
use GlucoGen\Services\Notifier;

/** Doctor side appointment workflow. Every action re-checks ownership server side. */
$u = Auth::require('doctor');
if (!is_post()) {
    redirect('doctor/appointments.php');
}
verify_csrf();
$action = (string) input('action');
$back = (string) input('back', 'doctor/appointments.php');
if (!preg_match('#^(doctor|telemedicine)/[a-z_]+\.php(\?[a-z_]+=\d+)?(\#[a-z]+)?$#', $back)) {
    $back = 'doctor/appointments.php';
}
$did = (int) $u['doctor_id'];

$notifyPatient = static function (array $c, string $title, string $body, string $template) {
    if ($c['p_user']) {
        Notifier::notify((int) $c['p_user'], $c['appt_type'] === 'en_ligne' ? 'teleconsultation' : 'rendez_vous', $title, $body,
            'telemedicine/consultation.php?id=' . $c['id'], $template, AppointmentService::emailVars($c));
    }
};

if ($action === 'create') {
    $pid = input_int('patient_id');
    if (!Access::doctorHasPatient($did, $pid)) {
        abort_forbidden();
    }
    $duration = input_int('duration', 30);
    [$start, $err] = AppointmentService::parseSlot((string) input('date', ''), (string) input('time', ''), $duration);
    $type = input('appt_type') === 'en_ligne' ? 'en_ligne' : 'presentiel';
    $reason = mb_substr((string) input('reason', ''), 0, 500);
    $meet = trim((string) input('meet_url', ''));
    if (!$err && mb_strlen($reason) < 3) $err = 'Indiquez le motif du rendez-vous.';
    if (!$err && $type === 'en_ligne' && $meet !== '') $err = AppointmentService::validateMeetUrl($meet);
    if (!$err && AppointmentService::conflict($did, $start, $duration)) $err = 'Conflit avec un autre rendez-vous de votre agenda.';
    if ($err) {
        flash('error', $err);
        redirect($back);
    }
    $id = Database::transaction(function () use ($pid, $did, $start, $duration, $type, $reason, $u, $meet) {
        $id = Database::insert('appointments', ['patient_id' => $pid, 'doctor_id' => $did, 'starts_at' => $start, 'duration_min' => $duration,
            'appt_type' => $type, 'reason' => $reason, 'status' => 'confirme', 'is_follow_up' => input('follow_up') ? 1 : 0, 'created_by' => $u['id']]);
        if ($type === 'en_ligne') {
            Database::insert('teleconsultations', ['appointment_id' => $id, 'meet_url' => $meet ?: null]);
        }
        return $id;
    });
    log_activity('rdv_cree', 'appointment', $id, ['type' => $type, 'par' => 'medecin']);
    $c = AppointmentService::context($id);
    $notifyPatient($c, ($type === 'en_ligne' ? 'Consultation en ligne planifiée' : 'Rendez-vous planifié') . ' le ' . fr_short_date($start, true),
        'Avec le Dr ' . $c['d_first'] . ' ' . $c['d_last'] . '.', $type === 'en_ligne' ? 'teleconsultation' : 'rdv_confirme');
    flash('success', 'Rendez-vous planifié et patient notifié.');
    redirect('telemedicine/consultation.php?id=' . $id);
}

$a = Access::requireAppointment($u, input_int('id'));
$id = (int) $a['id'];
$c = AppointmentService::context($id);

switch ($action) {
    case 'confirm':
        if (!in_array($a['status'], ['en_attente', 'reporte'], true)) {
            flash('error', 'Seul un rendez-vous en attente ou reporté peut être confirmé.');
            break;
        }
        $meet = trim((string) input('meet_url', ''));
        if ($a['appt_type'] === 'en_ligne' && $meet !== '' && ($err = AppointmentService::validateMeetUrl($meet))) {
            flash('error', $err);
            break;
        }
        Database::transaction(function () use ($id, $a, $meet) {
            Database::exec("UPDATE appointments SET status = 'confirme', reschedule_request = NULL WHERE id = ?", [$id]);
            if ($a['appt_type'] === 'en_ligne') {
                Database::exec('INSERT INTO teleconsultations (appointment_id, meet_url) VALUES (?, ?) ON DUPLICATE KEY UPDATE meet_url = COALESCE(VALUES(meet_url), meet_url)', [$id, $meet ?: null]);
            }
        });
        $c = AppointmentService::context($id);
        log_activity('rdv_modifie', 'appointment', $id, ['statut' => 'confirme']);
        $notifyPatient($c, ($a['appt_type'] === 'en_ligne' ? 'Consultation en ligne confirmée' : 'Rendez-vous confirmé') . ' : ' . fr_short_date($a['starts_at'], true),
            'Avec le Dr ' . $c['d_first'] . ' ' . $c['d_last'] . '.', $a['appt_type'] === 'en_ligne' ? 'teleconsultation' : 'rdv_confirme');
        flash('success', 'Rendez-vous confirmé. Le patient a été notifié.');
        break;

    case 'cancel':
        if (!in_array($a['status'], AppointmentService::OPEN, true)) {
            flash('error', 'Ce rendez-vous ne peut pas être annulé.');
            break;
        }
        $reason = mb_substr((string) input('cancel_reason', ''), 0, 300);
        Database::exec("UPDATE appointments SET status = 'annule', notes = CONCAT(COALESCE(notes,''), ?) WHERE id = ?", [$reason ? "\nAnnulation : " . $reason : '', $id]);
        log_activity('rdv_modifie', 'appointment', $id, ['statut' => 'annule']);
        $vars = AppointmentService::emailVars($c) + ['reason' => $reason];
        if ($c['p_user']) {
            Notifier::notify((int) $c['p_user'], 'rendez_vous', 'Rendez-vous du ' . fr_short_date($a['starts_at'], true) . ' annulé', $reason ?: 'Annulé par votre médecin.', 'patient/appointments.php', 'rdv_annule', $vars);
        }
        flash('success', 'Rendez-vous annulé.');
        break;

    case 'reschedule':
        $duration = input_int('duration', (int) $a['duration_min']);
        [$start, $err] = AppointmentService::parseSlot((string) input('date', ''), (string) input('time', ''), $duration);
        if (!$err && !in_array($a['status'], AppointmentService::OPEN, true)) $err = 'Ce rendez-vous ne peut pas être déplacé.';
        if (!$err && AppointmentService::conflict($did, $start, $duration, $id)) $err = 'Conflit avec un autre rendez-vous de votre agenda.';
        if ($err) {
            flash('error', $err);
            break;
        }
        Database::exec("UPDATE appointments SET starts_at = ?, duration_min = ?, status = 'reporte', reschedule_request = NULL, reminder_sent_at = NULL WHERE id = ?", [$start, $duration, $id]);
        log_activity('rdv_modifie', 'appointment', $id, ['statut' => 'reporte']);
        $c = AppointmentService::context($id);
        $notifyPatient($c, 'Rendez-vous déplacé au ' . fr_short_date($start, true), 'Nouveau créneau proposé par le Dr ' . $c['d_last'] . '.', 'rdv_reporte');
        flash('success', 'Rendez-vous déplacé. Le patient a été notifié.');
        break;

    case 'set_type':
        $type = input('appt_type') === 'en_ligne' ? 'en_ligne' : 'presentiel';
        if (!in_array($a['status'], AppointmentService::OPEN, true)) {
            flash('error', 'Rendez-vous clos.');
            break;
        }
        Database::exec('UPDATE appointments SET appt_type = ? WHERE id = ?', [$type, $id]);
        if ($type === 'en_ligne') {
            Database::exec('INSERT IGNORE INTO teleconsultations (appointment_id) VALUES (?)', [$id]);
        }
        log_activity('rdv_modifie', 'appointment', $id, ['type' => $type]);
        flash('success', $type === 'en_ligne' ? 'Consultation passée en ligne. Ajoutez le lien Google Meet.' : 'Consultation passée en présentiel.');
        break;

    case 'set_meet':
        $meet = trim((string) input('meet_url', ''));
        if ($a['appt_type'] !== 'en_ligne') {
            flash('error', 'Le lien Meet concerne uniquement les consultations en ligne.');
            break;
        }
        if ($meet === '' || ($err = AppointmentService::validateMeetUrl($meet))) {
            flash('error', $err ?? 'Collez le lien Google Meet de la réunion.');
            break;
        }
        Database::exec('INSERT INTO teleconsultations (appointment_id, meet_url) VALUES (?, ?) ON DUPLICATE KEY UPDATE meet_url = VALUES(meet_url)', [$id, $meet]);
        log_activity('teleconsultation', 'appointment', $id, ['lien_meet' => 'enregistré']);
        $c = AppointmentService::context($id);
        if (in_array($a['status'], ['confirme', 'reporte'], true)) {
            $notifyPatient($c, 'Lien de visioconférence disponible', 'Consultation du ' . fr_short_date($a['starts_at'], true) . '.', 'lien_meet');
        }
        flash('success', 'Lien Google Meet enregistré' . (in_array($a['status'], ['confirme', 'reporte'], true) ? ' et partagé avec le patient.' : '. Il sera visible après confirmation.'));
        break;

    case 'notes':
        Database::exec('UPDATE appointments SET notes = ? WHERE id = ?', [mb_substr((string) input('notes', ''), 0, 4000), $id]);
        log_activity('rdv_modifie', 'appointment', $id, ['notes' => true]);
        flash('success', 'Notes enregistrées.');
        break;

    case 'complete':
        if (!in_array($a['status'], ['confirme', 'reporte'], true)) {
            flash('error', 'Seul un rendez-vous confirmé peut être clôturé.');
            break;
        }
        $summary = trim(mb_substr((string) input('summary', ''), 0, 6000));
        if (mb_strlen($summary) < 10) {
            flash('error', 'Rédigez un compte rendu de consultation (10 caractères minimum).');
            break;
        }
        Database::transaction(function () use ($id, $a, $summary, $did, $u) {
            Database::exec("UPDATE appointments SET status = 'termine' WHERE id = ?", [$id]);
            if ($a['appt_type'] === 'en_ligne') {
                Database::exec('INSERT INTO teleconsultations (appointment_id, summary, completed_at) VALUES (?, ?, NOW()) ON DUPLICATE KEY UPDATE summary = VALUES(summary), completed_at = NOW()', [$id, $summary]);
            }
            Database::insert('medical_records', ['patient_id' => $a['patient_id'], 'doctor_id' => $did, 'record_type' => 'consultation',
                'title' => 'Consultation du ' . fr_short_date($a['starts_at']) . ' (' . label('appt_type', $a['appt_type']) . ')', 'content' => $summary, 'created_by' => $u['id']]);
        });
        log_activity('teleconsultation', 'appointment', $id, ['statut' => 'termine']);
        flash('success', 'Consultation clôturée et compte rendu ajouté au dossier.');
        break;

    case 'follow_up':
        $duration = input_int('duration', 30);
        [$start, $err] = AppointmentService::parseSlot((string) input('date', ''), (string) input('time', ''), $duration);
        $type = input('appt_type') === 'en_ligne' ? 'en_ligne' : 'presentiel';
        if (!$err && AppointmentService::conflict($did, $start, $duration)) $err = 'Conflit avec un autre rendez-vous de votre agenda.';
        if ($err) {
            flash('error', $err);
            break;
        }
        $fid = Database::transaction(function () use ($a, $did, $start, $duration, $type, $u, $id) {
            $fid = Database::insert('appointments', ['patient_id' => $a['patient_id'], 'doctor_id' => $did, 'starts_at' => $start, 'duration_min' => $duration,
                'appt_type' => $type, 'reason' => 'Suivi de la consultation du ' . fr_short_date($a['starts_at']), 'status' => 'confirme', 'is_follow_up' => 1, 'created_by' => $u['id']]);
            if ($type === 'en_ligne') {
                Database::insert('teleconsultations', ['appointment_id' => $fid]);
            }
            Database::exec('INSERT INTO teleconsultations (appointment_id, follow_up_appointment_id) VALUES (?, ?) ON DUPLICATE KEY UPDATE follow_up_appointment_id = VALUES(follow_up_appointment_id)', [$id, $fid]);
            return $fid;
        });
        log_activity('rdv_cree', 'appointment', $fid, ['suivi_de' => $id]);
        $fc = AppointmentService::context($fid);
        $notifyPatient($fc, 'Rendez-vous de suivi planifié le ' . fr_short_date($start, true), 'Avec le Dr ' . $fc['d_last'] . '.', $type === 'en_ligne' ? 'teleconsultation' : 'rdv_confirme');
        flash('success', 'Rendez-vous de suivi planifié.');
        redirect('telemedicine/consultation.php?id=' . $fid);

    default:
        flash('error', 'Action inconnue.');
}
redirect($back);
