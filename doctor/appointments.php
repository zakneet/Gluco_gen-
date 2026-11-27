<?php
declare(strict_types=1);
require dirname(__DIR__) . '/includes/app.php';

use GlucoGen\Services\Auth;
use GlucoGen\Services\Database;

$u = Auth::require('doctor');
$did = (int) $u['doctor_id'];
$month = preg_match('/^\d{4}-\d{2}$/', (string) input('m', '')) ? (string) input('m') : date('Y-m');
$statusFilter = in_array(input('status'), ['en_attente', 'confirme', 'reporte', 'termine', 'annule'], true) ? (string) input('status') : '';
$all = appointments_query('a.doctor_id = ?', [$did], 'a.starts_at DESC', 500);
$monthAppts = array_filter($all, fn($a) => substr($a['starts_at'], 0, 7) === $month);
$pending = array_filter($all, fn($a) => $a['status'] === 'en_attente' && strtotime($a['starts_at']) >= time());
$patients = Database::all('SELECT p.id, p.first_name, p.last_name, p.code, p.is_synthetic FROM patients p JOIN doctor_patient_assignments a ON a.patient_id = p.id WHERE a.doctor_id = ? ORDER BY p.is_synthetic, p.last_name', [$did]);
$preselect = input_int('patient');
$prev = date('Y-m', strtotime($month . '-01 -1 month'));
$next = date('Y-m', strtotime($month . '-01 +1 month'));

app_start($u, 'Rendez-vous', 'appointments', 'Agenda du médecin');
?>
<div class="gg-page-head">
  <div><h1>Agenda</h1><p>Confirmez les demandes, planifiez des consultations en présentiel ou en ligne. Les conflits d’horaire sont refusés automatiquement.</p></div>
  <button class="btn btn-gg-primary" data-bs-toggle="modal" data-bs-target="#newAppt"><?= icon('calendar-plus') ?>Nouveau rendez-vous</button>
</div>

<?php if ($pending): ?>
<div class="gg-card mb-3">
  <div class="gg-card-head"><h2>Demandes à confirmer</h2><span class="gg-badge gg-badge-amber"><?= count($pending) ?></span></div>
  <div class="row g-2">
    <?php foreach (array_reverse($pending) as $a): ?>
    <div class="col-lg-6"><div class="gg-reco">
      <span class="gg-avatar"><?= e(initials($a['p_first'], $a['p_last'])) ?></span>
      <div class="flex-grow-1"><strong><?= e($a['p_first'] . ' ' . $a['p_last']) ?></strong><div class="small text-muted"><?= e(fr_date($a['starts_at'], true)) ?>, <?= e(mb_strtolower(label('appt_type', $a['appt_type']))) ?></div><div class="small"><?= e($a['reason']) ?></div></div>
      <div class="d-flex flex-column gap-1">
        <?php if ($a['appt_type'] === 'presentiel'): ?>
          <form method="post" action="<?= e(url('appointments/action.php')) ?>"><?= csrf_field() ?><input type="hidden" name="action" value="confirm"><input type="hidden" name="id" value="<?= (int) $a['id'] ?>"><button class="btn btn-sm btn-gg-primary"><?= icon('check') ?>Confirmer</button></form>
        <?php else: ?>
          <a class="btn btn-sm btn-gg-primary" href="<?= e(url('telemedicine/consultation.php?id=' . $a['id'])) ?>"><?= icon('video') ?>Confirmer avec lien</a>
        <?php endif; ?>
        <a class="btn btn-sm btn-gg-ghost" href="<?= e(url('telemedicine/consultation.php?id=' . $a['id'])) ?>">Détails</a>
      </div>
    </div></div>
    <?php endforeach; ?>
  </div>
</div>
<?php endif; ?>

<div class="gg-tabs" data-gg-tabs="agenda">
  <button data-tab="liste" class="active"><?= icon('list') ?>Liste</button>
  <button data-tab="calendrier"><?= icon('calendar-days') ?>Calendrier</button>
</div>
<div class="gg-tab-pane active" data-pane-group="agenda" data-pane="liste">
  <div class="gg-card">
    <div class="gg-toolbar">
      <div class="gg-search"><?= icon('search') ?><input class="form-control" placeholder="Patient, motif…" data-filter-table="apptTable" aria-label="Rechercher"></div>
      <select class="form-select" style="max-width:190px" data-filter-for="apptTable" data-filter-key="status" aria-label="Statut"><option value="">Tous les statuts</option><?php foreach (['en_attente', 'confirme', 'reporte', 'termine', 'annule'] as $s): ?><option value="<?= $s ?>" <?= $statusFilter === $s ? 'selected' : '' ?>><?= e(label('appt_status', $s)) ?></option><?php endforeach; ?></select>
      <select class="form-select" style="max-width:170px" data-filter-for="apptTable" data-filter-key="type" aria-label="Type"><option value="">Tous les types</option><option value="presentiel">Présentiel</option><option value="en_ligne">En ligne</option></select>
      <select class="form-select" style="max-width:170px" data-filter-for="apptTable" data-filter-key="when" aria-label="Période"><option value="">Toutes les dates</option><option value="futur" selected>À venir</option><option value="passe">Passés</option></select>
    </div>
    <?php if (!$all): echo empty_state('calendar-days', 'Agenda vide', 'Planifiez votre premier rendez-vous.');
    else: ?>
    <div class="gg-table-wrap"><table class="gg-table" id="apptTable"><thead><tr><th>Date</th><th>Patient</th><th>Type</th><th>Motif</th><th>Statut</th><th></th></tr></thead><tbody>
      <?php foreach (array_reverse($all) as $a): $future = strtotime($a['starts_at']) >= strtotime('today'); ?>
        <tr data-status="<?= e($a['status']) ?>" data-type="<?= e($a['appt_type']) ?>" data-when="<?= $future ? 'futur' : 'passe' ?>" <?= $future ? '' : 'style="display:none"' ?>>
          <td><strong><?= e(fr_short_date($a['starts_at'], true)) ?></strong><small class="d-block text-muted"><?= (int) $a['duration_min'] ?> min</small></td>
          <td><a class="row-link" href="<?= e(url('doctor/patient.php?id=' . $a['patient_id'])) ?>"><?= e($a['p_first'] . ' ' . $a['p_last']) ?></a></td>
          <td><?= e(label('appt_type', $a['appt_type'])) ?><?= $a['appt_type'] === 'en_ligne' ? ($a['meet_url'] ? ' <span class="gg-badge gg-badge-teal">Meet</span>' : ' <span class="gg-badge gg-badge-amber">lien manquant</span>') : '' ?></td>
          <td class="small"><?= e(mb_strimwidth($a['reason'], 0, 60, '…')) ?><?= $a['reschedule_request'] ? '<br><span class="gg-badge gg-badge-blue">Report demandé</span>' : '' ?></td>
          <td><?= status_badge('appt_status', $a['status']) ?></td>
          <td class="text-end text-nowrap">
            <?php if ($a['appt_type'] === 'en_ligne' && $a['meet_url'] && in_array($a['status'], ['confirme', 'reporte'], true)): ?><a class="btn btn-sm btn-join" href="<?= e(url('telemedicine/join.php?id=' . $a['id'])) ?>" target="_blank" rel="noopener noreferrer"><?= icon('video') ?>Rejoindre</a><?php endif; ?>
            <a class="btn btn-sm btn-gg-ghost" href="<?= e(url('telemedicine/consultation.php?id=' . $a['id'])) ?>">Gérer</a>
          </td>
        </tr>
      <?php endforeach; ?></tbody></table><div class="gg-empty gg-filter-empty" style="display:none"><p>Aucun rendez-vous ne correspond.</p></div></div>
    <?php endif; ?>
  </div>
</div>
<div class="gg-tab-pane" data-pane-group="agenda" data-pane="calendrier">
  <div class="gg-card">
    <div class="gg-card-head">
      <h2><?= e(ucfirst(fr_months()[(int) substr($month, 5) - 1]) . ' ' . substr($month, 0, 4)) ?></h2>
      <div class="d-flex gap-2"><a class="gg-icon-btn" href="?m=<?= $prev ?>#calendrier" aria-label="Mois précédent"><?= icon('chevron-left') ?></a><a class="btn btn-sm btn-gg-ghost" href="?m=<?= date('Y-m') ?>#calendrier">Aujourd’hui</a><a class="gg-icon-btn" href="?m=<?= $next ?>#calendrier" aria-label="Mois suivant"><?= icon('chevron-right') ?></a></div>
    </div>
    <?= month_calendar($all, $month, 'doctor') ?>
    <div class="gg-legend mt-3"><span><i style="background:var(--gg-blue)"></i>Présentiel</span><span><i style="background:var(--gg-teal)"></i>En ligne</span><span><i style="background:#94A3B8"></i>Hachuré : en attente</span><span><?= count($monthAppts) ?> rendez-vous ce mois</span></div>
  </div>
</div>

<div class="modal fade" id="newAppt" data-hash="nouveau" tabindex="-1" aria-labelledby="naTitle" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered"><form class="modal-content" method="post" action="<?= e(url('appointments/action.php')) ?>">
    <?= csrf_field() ?><input type="hidden" name="action" value="create">
    <div class="modal-header"><h5 class="modal-title" id="naTitle">Nouveau rendez-vous</h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fermer"></button></div>
    <div class="modal-body row g-3">
      <div class="col-12"><label class="form-label" for="na-p">Patient</label><select class="form-select" id="na-p" name="patient_id" required>
        <?php foreach ($patients as $p): ?><option value="<?= (int) $p['id'] ?>" <?= $preselect === (int) $p['id'] ? 'selected' : '' ?>><?= e($p['last_name'] . ' ' . $p['first_name'] . ' (' . $p['code'] . ')' . ($p['is_synthetic'] ? ', synthétique' : '')) ?></option><?php endforeach; ?></select></div>
      <div class="col-5"><label class="form-label" for="na-d">Date</label><input class="form-control" type="date" id="na-d" name="date" min="<?= date('Y-m-d') ?>" required></div>
      <div class="col-4"><label class="form-label" for="na-t">Heure</label><input class="form-control" type="time" id="na-t" name="time" step="900" min="07:00" max="20:00" value="09:00" required></div>
      <div class="col-3"><label class="form-label" for="na-du">Durée</label><select class="form-select" id="na-du" name="duration"><?php foreach ([15, 20, 30, 45, 60] as $d): ?><option value="<?= $d ?>" <?= $d === 30 ? 'selected' : '' ?>><?= $d ?> min</option><?php endforeach; ?></select></div>
      <div class="col-12"><label class="form-label">Type</label><div class="d-flex gap-3">
        <div class="form-check"><input class="form-check-input" type="radio" name="appt_type" id="na-t1" value="presentiel" checked><label class="form-check-label" for="na-t1">Présentiel</label></div>
        <div class="form-check"><input class="form-check-input" type="radio" name="appt_type" id="na-t2" value="en_ligne"><label class="form-check-label" for="na-t2">En ligne (Google Meet)</label></div></div></div>
      <div class="col-12" data-meet-field style="display:none"><label class="form-label" for="na-meet">Lien Google Meet (facultatif à cette étape)</label><input class="form-control" type="url" id="na-meet" name="meet_url" placeholder="https://meet.google.com/abc-defg-hij"><div class="form-text">Créez la réunion dans Google Meet puis collez son lien. Vous pourrez l’ajouter plus tard.</div></div>
      <div class="col-12"><label class="form-label" for="na-r">Motif</label><input class="form-control" id="na-r" name="reason" maxlength="500" required placeholder="ex. Revue du rapport d’analyse"></div>
      <div class="col-12 form-check ms-2"><input class="form-check-input" type="checkbox" name="follow_up" value="1" id="na-f"><label class="form-check-label" for="na-f">Rendez-vous de suivi</label></div>
    </div>
    <div class="modal-footer"><button type="button" class="btn btn-gg-ghost" data-bs-dismiss="modal">Fermer</button><button class="btn btn-gg-primary"><?= icon('calendar-check') ?>Planifier et notifier</button></div>
  </form></div>
</div>
<?php app_end($u, ['<script>document.addEventListener("DOMContentLoaded",()=>{const f=document.querySelector("[data-meet-field]");document.querySelectorAll("input[name=appt_type]").forEach(r=>r.addEventListener("change",()=>{f.style.display=document.getElementById("na-t2").checked?"":"none";}));
const st=document.querySelector("[data-filter-key=status]");if(st&&st.value){document.querySelector("[data-filter-key=when]").value="";st.dispatchEvent(new Event("change"));}});</script>']);
