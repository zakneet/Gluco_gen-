<?php
declare(strict_types=1);
require dirname(__DIR__) . '/includes/app.php';

use GlucoGen\Services\Access;
use GlucoGen\Services\AppointmentService;
use GlucoGen\Services\Auth;
use GlucoGen\Services\Database;
use GlucoGen\Services\Notifier;

$u = Auth::require('patient');
$pid = (int) $u['patient_id'];
$doctor = Access::doctorForPatient($pid);

if (is_post()) {
    verify_csrf();
    $action = input('action');
    if ($action === 'request') {
        if (!$doctor) {
            flash('error', 'Aucun médecin référent ne vous est encore affecté.');
            redirect('patient/appointments.php');
        }
        $type = input('appt_type') === 'en_ligne' ? 'en_ligne' : 'presentiel';
        $reason = mb_substr((string) input('reason', ''), 0, 500);
        [$start, $err] = AppointmentService::parseSlot((string) input('date', ''), (string) input('time', ''), 30);
        if (!$err && mb_strlen($reason) < 5) $err = 'Précisez le motif du rendez-vous (5 caractères minimum).';
        if (!$err && AppointmentService::conflict((int) $doctor['doctor_id'], $start, 30)) $err = 'Ce créneau n’est pas disponible. Choisissez un autre horaire.';
        if ($err) {
            flash('error', $err);
            redirect('patient/appointments.php#demande');
        }
        $id = Database::insert('appointments', ['patient_id' => $pid, 'doctor_id' => $doctor['doctor_id'], 'starts_at' => $start, 'duration_min' => 30,
            'appt_type' => $type, 'reason' => $reason, 'status' => 'en_attente', 'created_by' => $u['id']]);
        log_activity('rdv_cree', 'appointment', $id, ['type' => $type]);
        Notifier::notify((int) $doctor['user_id'], 'rendez_vous', 'Demande de rendez-vous de ' . $u['first_name'] . ' ' . $u['last_name'],
            fr_date($start, true) . ', ' . label('appt_type', $type) . '.', 'telemedicine/consultation.php?id=' . $id);
        flash('success', 'Demande envoyée. Vous serez notifié dès que votre médecin l’aura confirmée.');
        redirect('patient/appointments.php');
    }
    $a = Access::requireAppointment($u, input_int('id'));
    $c = AppointmentService::context((int) $a['id']);
    if ($action === 'cancel') {
        if (!in_array($a['status'], AppointmentService::OPEN, true) || strtotime($a['starts_at']) < time()) {
            flash('error', 'Ce rendez-vous ne peut plus être annulé.');
        } else {
            Database::exec("UPDATE appointments SET status = 'annule' WHERE id = ?", [$a['id']]);
            log_activity('rdv_modifie', 'appointment', (int) $a['id'], ['statut' => 'annule', 'par' => 'patient']);
            Notifier::notify((int) $c['d_user'], 'rendez_vous', 'Rendez-vous annulé par ' . $c['p_first'] . ' ' . $c['p_last'], fr_date($a['starts_at'], true), 'telemedicine/consultation.php?id=' . $a['id']);
            flash('success', 'Rendez-vous annulé.');
        }
    } elseif ($action === 'reschedule') {
        $msg = mb_substr((string) input('message', ''), 0, 500);
        if (!in_array($a['status'], AppointmentService::OPEN, true) || mb_strlen($msg) < 5) {
            flash('error', 'Indiquez vos disponibilités pour la demande de report.');
        } else {
            Database::exec('UPDATE appointments SET reschedule_request = ? WHERE id = ?', [$msg, $a['id']]);
            log_activity('rdv_modifie', 'appointment', (int) $a['id'], ['demande_report' => true]);
            Notifier::notify((int) $c['d_user'], 'rendez_vous', 'Demande de report de ' . $c['p_first'] . ' ' . $c['p_last'], $msg, 'telemedicine/consultation.php?id=' . $a['id']);
            flash('success', 'Votre demande de report a été transmise à votre médecin.');
        }
    }
    redirect('patient/appointments.php');
}

$month = preg_match('/^\d{4}-\d{2}$/', (string) input('m', '')) ? (string) input('m') : date('Y-m');
$all = appointments_query('a.patient_id = ?', [$pid], 'a.starts_at DESC', 300);
$upcoming = array_reverse(array_filter($all, fn($a) => strtotime($a['starts_at']) >= time() && in_array($a['status'], AppointmentService::OPEN, true)));
$past = array_filter($all, fn($a) => !(strtotime($a['starts_at']) >= time() && in_array($a['status'], AppointmentService::OPEN, true)));
$prev = date('Y-m', strtotime($month . '-01 -1 month'));
$nextM = date('Y-m', strtotime($month . '-01 +1 month'));

app_start($u, 'Rendez-vous', 'appointments', 'Planification et historique');
?>
<div class="gg-page-head">
  <div><h1>Rendez-vous</h1><p><?= $doctor ? 'Vos rendez-vous avec le Dr ' . e($doctor['first_name'] . ' ' . $doctor['last_name']) . ', votre médecin référent.' : 'Un médecin référent doit vous être affecté avant de pouvoir demander un rendez-vous.' ?></p></div>
  <?php if ($doctor): ?><button class="btn btn-gg-primary" data-bs-toggle="modal" data-bs-target="#requestModal"><?= icon('calendar-plus') ?>Demander un rendez-vous</button><?php endif; ?>
</div>

<div class="row g-3">
  <div class="col-xl-5">
    <div class="gg-card mb-3">
      <div class="gg-card-head"><h2>À venir</h2><span class="sub"><?= count($upcoming) ?></span></div>
      <?php if (!$upcoming): echo empty_state('calendar-days', 'Aucun rendez-vous à venir', 'Demandez un créneau en présentiel ou en ligne.');
      else: foreach ($upcoming as $a): ?>
        <div class="gg-reco mb-2">
          <div class="flex-grow-1">
            <div class="d-flex justify-content-between gap-2 flex-wrap"><strong><?= e(fr_date($a['starts_at'], true)) ?></strong><?= status_badge('appt_status', $a['status']) ?></div>
            <div class="small text-muted mt-1"><?= e(label('appt_type', $a['appt_type'])) ?>, <?= (int) $a['duration_min'] ?> min. <?= e($a['reason']) ?></div>
            <?php if ($a['reschedule_request']): ?><div class="small mt-1"><span class="gg-badge gg-badge-blue">Report demandé</span> <?= e($a['reschedule_request']) ?></div><?php endif; ?>
            <div class="d-flex gap-2 mt-2 flex-wrap">
              <?php if ($a['appt_type'] === 'en_ligne' && $a['meet_url'] && $a['status'] === 'confirme'): ?>
                <a class="btn btn-sm btn-join" href="<?= e(url('telemedicine/join.php?id=' . $a['id'])) ?>" target="_blank" rel="noopener noreferrer"><?= icon('video') ?>Rejoindre la consultation</a>
              <?php endif; ?>
              <a class="btn btn-sm btn-gg-ghost" href="<?= e(url('telemedicine/consultation.php?id=' . $a['id'])) ?>">Détails</a>
              <button class="btn btn-sm btn-gg-ghost" data-bs-toggle="modal" data-bs-target="#resModal" data-appt="<?= (int) $a['id'] ?>"><?= icon('calendar-clock') ?>Demander un report</button>
              <form method="post" data-confirm="Annuler ce rendez-vous ? Votre médecin sera prévenu."><?= csrf_field() ?><input type="hidden" name="action" value="cancel"><input type="hidden" name="id" value="<?= (int) $a['id'] ?>"><button class="btn btn-sm btn-gg-danger"><?= icon('x') ?>Annuler</button></form>
            </div>
          </div>
        </div>
      <?php endforeach; endif; ?>
    </div>
    <div class="gg-card">
      <div class="gg-card-head"><h2>Historique</h2></div>
      <?php if (!$past): echo empty_state('history', 'Aucun historique', 'Vos consultations passées apparaîtront ici.');
      else: ?><ul class="gg-list"><?php foreach (array_slice($past, 0, 12) as $a) echo appointment_row($a, 'patient'); ?></ul><?php endif; ?>
    </div>
  </div>
  <div class="col-xl-7">
    <div class="gg-card">
      <div class="gg-card-head">
        <h2><?= e(ucfirst(fr_months()[(int) substr($month, 5) - 1]) . ' ' . substr($month, 0, 4)) ?></h2>
        <div class="d-flex gap-2">
          <a class="gg-icon-btn" href="?m=<?= $prev ?>" aria-label="Mois précédent"><?= icon('chevron-left') ?></a>
          <a class="btn btn-sm btn-gg-ghost" href="?m=<?= date('Y-m') ?>">Aujourd’hui</a>
          <a class="gg-icon-btn" href="?m=<?= $nextM ?>" aria-label="Mois suivant"><?= icon('chevron-right') ?></a>
        </div>
      </div>
      <?= month_calendar($all, $month, 'patient') ?>
      <div class="gg-legend mt-3"><span><i style="background:var(--gg-blue)"></i>Présentiel</span><span><i style="background:var(--gg-teal)"></i>En ligne</span><span><i style="background:#94A3B8"></i>Hachuré : en attente</span></div>
    </div>
  </div>
</div>

<div class="modal fade" id="requestModal" data-hash="demande" tabindex="-1" aria-labelledby="reqTitle" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered"><form class="modal-content" method="post">
    <?= csrf_field() ?><input type="hidden" name="action" value="request">
    <div class="modal-header"><h5 class="modal-title" id="reqTitle">Demander un rendez-vous</h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fermer"></button></div>
    <div class="modal-body row g-3">
      <div class="col-6"><label class="form-label" for="rq-date">Date</label><input class="form-control" type="date" id="rq-date" name="date" min="<?= date('Y-m-d') ?>" required></div>
      <div class="col-6"><label class="form-label" for="rq-time">Heure</label><input class="form-control" type="time" id="rq-time" name="time" min="07:00" max="20:00" step="900" value="10:00" required></div>
      <div class="col-12"><label class="form-label">Type de consultation</label>
        <div class="d-flex gap-3"><div class="form-check"><input class="form-check-input" type="radio" name="appt_type" id="t1" value="presentiel" checked><label class="form-check-label" for="t1">Présentiel</label></div>
        <div class="form-check"><input class="form-check-input" type="radio" name="appt_type" id="t2" value="en_ligne"><label class="form-check-label" for="t2">En ligne (Google Meet)</label></div></div></div>
      <div class="col-12"><label class="form-label" for="rq-reason">Motif</label><textarea class="form-control" id="rq-reason" name="reason" maxlength="500" required placeholder="ex. Suivi de mes glycémies"></textarea></div>
      <div class="col-12 form-text">Médecin : Dr <?= e(($doctor['first_name'] ?? '') . ' ' . ($doctor['last_name'] ?? '')) ?>. Durée indicative 30 minutes.</div>
    </div>
    <div class="modal-footer"><button type="button" class="btn btn-gg-ghost" data-bs-dismiss="modal">Fermer</button><button class="btn btn-gg-primary" type="submit"><?= icon('send') ?>Envoyer la demande</button></div>
  </form></div>
</div>

<div class="modal fade" id="resModal" tabindex="-1" aria-labelledby="resTitle" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered"><form class="modal-content" method="post">
    <?= csrf_field() ?><input type="hidden" name="action" value="reschedule"><input type="hidden" name="id" id="resId">
    <div class="modal-header"><h5 class="modal-title" id="resTitle">Demander un report</h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fermer"></button></div>
    <div class="modal-body"><label class="form-label" for="res-msg">Vos disponibilités</label><textarea class="form-control" id="res-msg" name="message" maxlength="500" required placeholder="ex. Disponible mardi ou jeudi après 14 h"></textarea></div>
    <div class="modal-footer"><button type="button" class="btn btn-gg-ghost" data-bs-dismiss="modal">Fermer</button><button class="btn btn-gg-primary" type="submit">Envoyer</button></div>
  </form></div>
</div>
<?php app_end($u, ['<script>document.getElementById("resModal").addEventListener("show.bs.modal",e=>{document.getElementById("resId").value=e.relatedTarget.dataset.appt;});</script>']);
