<?php
declare(strict_types=1);
require dirname(__DIR__) . '/includes/app.php';

use GlucoGen\Services\Auth;
use GlucoGen\Services\Database;

$u = Auth::require('doctor');
$did = (int) $u['doctor_id'];
$q = fn(string $sql) => (int) Database::value($sql, [$did]);

$nPatients = $q('SELECT COUNT(*) FROM doctor_patient_assignments WHERE doctor_id = ?');
$nToday = $q("SELECT COUNT(*) FROM appointments WHERE doctor_id = ? AND DATE(starts_at) = CURDATE() AND status IN ('confirme','reporte','en_attente')");
$nPending = $q("SELECT COUNT(*) FROM appointments WHERE doctor_id = ? AND status = 'en_attente' AND starts_at >= NOW()");
$nReports = $q("SELECT COUNT(*) FROM reports WHERE doctor_id = ? AND status IN ('genere','en_revue')");
$nUnverified = $q("SELECT COUNT(*) FROM medical_measurements m JOIN doctor_patient_assignments a ON a.patient_id = m.patient_id WHERE a.doctor_id = ? AND m.review_status = 'non_verifie' AND m.source = 'patient'");

$today = appointments_query("a.doctor_id = ? AND DATE(a.starts_at) = CURDATE() AND a.status <> 'annule'", [$did], 'a.starts_at ASC', 10);
$upcoming = appointments_query("a.doctor_id = ? AND a.starts_at > NOW() AND a.status IN ('en_attente','confirme','reporte')", [$did], 'a.starts_at ASC', 6);
$pendingReports = Database::all(
    "SELECT r.id, r.status, r.created_at, p.first_name, p.last_name, p.id AS pid, a.prediction_label, a.probability FROM reports r
     JOIN patients p ON p.id = r.patient_id JOIN ai_analysis a ON a.id = r.analysis_id
     WHERE r.doctor_id = ? AND r.status IN ('genere','en_revue') ORDER BY r.created_at DESC LIMIT 5", [$did]);
$activity = Database::all(
    "SELECT 'mesure' AS kind, m.created_at AS at, p.first_name, p.last_name, p.id AS pid, CONCAT('Mesure ', IF(m.source='patient','saisie par le patient','ajoutée')) AS label
       FROM medical_measurements m JOIN doctor_patient_assignments a ON a.patient_id = m.patient_id JOIN patients p ON p.id = m.patient_id
       WHERE a.doctor_id = ? AND m.source <> 'synthetique'
     UNION ALL
     SELECT 'rdv', ap.created_at, p.first_name, p.last_name, p.id, CONCAT('Rendez-vous ', LOWER(ap.status)) FROM appointments ap JOIN patients p ON p.id = ap.patient_id WHERE ap.doctor_id = ?
     UNION ALL
     SELECT 'analyse', an.created_at, p.first_name, p.last_name, p.id, 'Analyse IA expérimentale' FROM ai_analysis an JOIN doctor_patient_assignments a ON a.patient_id = an.patient_id JOIN patients p ON p.id = an.patient_id WHERE a.doctor_id = ?
     ORDER BY at DESC LIMIT 8", [$did, $did, $did]);
$monthly = Database::all(
    "SELECT DATE_FORMAT(starts_at, '%Y-%m') AS m, SUM(appt_type='presentiel') AS pres, SUM(appt_type='en_ligne') AS online
     FROM appointments WHERE doctor_id = ? AND starts_at >= DATE_SUB(CURDATE(), INTERVAL 5 MONTH) AND status <> 'annule' GROUP BY m ORDER BY m", [$did]);
$statusDist = Database::all("SELECT status, COUNT(*) AS n FROM appointments WHERE doctor_id = ? GROUP BY status", [$did]);
$profiles = Database::all(
    "SELECT an.prediction_class AS c, COUNT(*) AS n FROM ai_analysis an JOIN doctor_patient_assignments a ON a.patient_id = an.patient_id
     WHERE a.doctor_id = ? AND an.id = (SELECT MAX(x.id) FROM ai_analysis x WHERE x.patient_id = an.patient_id) GROUP BY an.prediction_class", [$did]);

app_start($u, 'Tableau de bord', 'dashboard', 'Espace médecin');
?>
<section class="gg-hero-banner">
  <canvas class="gg-mini-helix" id="bannerHelix" aria-hidden="true"></canvas>
  <h1>Bonjour Dr <?= e($u['last_name']) ?>.</h1>
  <p><?= $nToday ? 'Vous avez ' . $nToday . ' rendez-vous aujourd’hui' : 'Aucun rendez-vous aujourd’hui' ?><?= $nReports ? ' et ' . $nReports . ' rapport(s) IA en attente de revue.' : '.' ?></p>
  <div class="actions">
    <a class="btn btn-gg-primary" href="<?= e(url('doctor/patients.php')) ?>"><?= icon('users-round') ?>Mes patients</a>
    <a class="btn btn-gg-light" href="<?= e(url('doctor/reports.php')) ?>"><?= icon('file-check-2') ?>Revoir les rapports</a>
    <a class="btn btn-gg-light" href="<?= e(url('doctor/appointments.php#nouveau')) ?>"><?= icon('calendar-plus') ?>Planifier</a>
  </div>
  <div class="gg-float-chip" style="right:40px;top:24px"><span class="gg-stat-icon tone-amber"><?= icon('hourglass') ?></span><span><small>Demandes en attente</small><strong><?= $nPending ?></strong></span></div>
  <div class="gg-float-chip" style="right:230px;bottom:22px"><span class="gg-stat-icon tone-rose"><?= icon('flag') ?></span><span><small>Mesures à vérifier</small><strong><?= $nUnverified ?></strong></span></div>
</section>

<div class="row g-3 mb-3">
  <?php foreach ([
      ['Patients suivis', $nPatients, 'users-round', 'teal', 'doctor/patients.php'],
      ['Rendez-vous aujourd’hui', $nToday, 'calendar-check', 'blue', 'doctor/appointments.php'],
      ['Demandes à confirmer', $nPending, 'hourglass', 'amber', 'doctor/appointments.php?status=en_attente'],
      ['Rapports à revoir', $nReports, 'file-chart-column', 'rose', 'doctor/reports.php'],
  ] as [$lbl, $val, $ic, $tone, $href]): ?>
  <div class="col-sm-6 col-xl-3"><a class="gg-card tight d-block h-100" href="<?= e(url($href)) ?>" style="color:inherit">
    <div class="gg-stat"><span class="gg-stat-icon tone-<?= $tone ?>"><?= icon($ic) ?></span><div><div class="gg-stat-value"><?= $val ?></div><div class="gg-stat-label"><?= e($lbl) ?></div></div></div>
  </a></div>
  <?php endforeach; ?>
</div>

<div class="row g-3">
  <div class="col-xl-4">
    <div class="gg-card h-100">
      <div class="gg-card-head"><h2>Aujourd’hui</h2><span class="sub"><?= e(fr_date(date('Y-m-d'))) ?></span></div>
      <?php if ($today): ?><ul class="gg-list"><?php foreach ($today as $a): ?>
        <li><div class="gg-date-tile"><b style="font-size:.95rem"><?= date('H:i', strtotime($a['starts_at'])) ?></b><span><?= (int) $a['duration_min'] ?> min</span></div>
          <div class="flex-grow-1"><a class="t d-block" href="<?= e(url('telemedicine/consultation.php?id=' . $a['id'])) ?>"><?= e($a['p_first'] . ' ' . $a['p_last']) ?></a><span class="d"><?= e(label('appt_type', $a['appt_type'])) ?>. <?= e(mb_strimwidth($a['reason'], 0, 40, '…')) ?></span></div>
          <?= status_badge('appt_status', $a['status']) ?></li>
      <?php endforeach; ?></ul>
      <?php else: echo empty_state('coffee', 'Journée libre', 'Aucun rendez-vous prévu aujourd’hui.'); endif; ?>
    </div>
  </div>
  <div class="col-xl-4">
    <div class="gg-card h-100">
      <div class="gg-card-head"><h2>Prochains rendez-vous</h2><a class="small" href="<?= e(url('doctor/appointments.php')) ?>">Agenda</a></div>
      <?php if ($upcoming): ?><ul class="gg-list"><?php foreach ($upcoming as $a) echo appointment_row($a, 'doctor'); ?></ul>
      <?php else: echo empty_state('calendar-days', 'Agenda vide', 'Aucun rendez-vous à venir.'); endif; ?>
    </div>
  </div>
  <div class="col-xl-4">
    <div class="gg-card h-100">
      <div class="gg-card-head"><h2>Rapports IA en attente</h2><a class="small" href="<?= e(url('doctor/reports.php')) ?>">Tous</a></div>
      <?php if ($pendingReports): ?><ul class="gg-list"><?php foreach ($pendingReports as $r): ?>
        <li><span class="gg-stat-icon tone-blue" style="width:36px;height:36px"><?= icon('brain-circuit') ?></span>
          <div class="flex-grow-1"><a class="t d-block" href="<?= e(url('doctor/report.php?id=' . $r['id'])) ?>"><?= e($r['first_name'] . ' ' . $r['last_name']) ?></a><span class="d"><?= e($r['prediction_label']) ?></span></div>
          <?= status_badge('report_status', $r['status']) ?></li>
      <?php endforeach; ?></ul>
      <?php else: echo empty_state('file-check-2', 'Tout est revu', 'Aucun rapport en attente de validation.'); endif; ?>
    </div>
  </div>

  <div class="col-xl-5">
    <div class="gg-card h-100">
      <div class="gg-card-head"><div><h2>Activité des rendez-vous</h2><span class="sub">Six derniers mois, hors annulations</span></div></div>
      <div class="gg-chart-box sm"><canvas id="apptChart"></canvas></div>
    </div>
  </div>
  <div class="col-md-6 col-xl-3">
    <div class="gg-card h-100">
      <div class="gg-card-head"><div><h2>Profils simulés</h2><span class="sub">Dernière analyse par patient</span></div></div>
      <?php if ($profiles): ?><div class="gg-chart-box sm"><canvas id="profileChart"></canvas></div>
      <?php else: echo empty_state('brain-circuit', 'Aucune analyse', 'Lancez une analyse depuis un dossier patient.'); endif; ?>
    </div>
  </div>
  <div class="col-md-6 col-xl-4">
    <div class="gg-card h-100">
      <div class="gg-card-head"><h2>Activité récente des patients</h2></div>
      <?php if ($activity): ?><ul class="gg-list"><?php foreach ($activity as $ev): ?>
        <li><span class="gg-stat-icon tone-<?= ['mesure' => 'teal', 'rdv' => 'blue', 'analyse' => 'amber'][$ev['kind']] ?>" style="width:34px;height:34px"><?= icon(['mesure' => 'activity', 'rdv' => 'calendar-days', 'analyse' => 'brain-circuit'][$ev['kind']]) ?></span>
          <div><a class="t d-block" href="<?= e(url('doctor/patient.php?id=' . $ev['pid'])) ?>"><?= e($ev['first_name'] . ' ' . $ev['last_name']) ?></a><span class="d"><?= e(str_replace(['en_attente', 'confirme', 'termine', 'annule', 'reporte'], ['en attente', 'confirmé', 'terminé', 'annulé', 'reporté'], $ev['label'])) ?>, <?= e(time_ago($ev['at'])) ?></span></div></li>
      <?php endforeach; ?></ul>
      <?php else: echo empty_state('activity', 'Pas d’activité', 'L’activité de vos patients apparaîtra ici.'); endif; ?>
    </div>
  </div>
</div>
<?php
$months = array_map(fn($r) => ucfirst(fr_months()[(int) substr($r['m'], 5) - 1]), $monthly);
$profileLabels = ['profil_a' => 'Profil A', 'profil_b' => 'Profil B', 'profil_c' => 'Profil C'];
app_end($u, ['<script>document.addEventListener("DOMContentLoaded",()=>{GG.miniHelix(document.getElementById("bannerHelix"),{vertical:false,center:.5,amp:.22});
const a=document.getElementById("apptChart");if(a)new Chart(a,{type:"bar",data:{labels:' . json_encode($months) . ',datasets:[{label:"Présentiel",data:' . json_encode(array_map(fn($r) => (int) $r['pres'], $monthly)) . ',backgroundColor:"#2563EB",borderRadius:6},{label:"En ligne",data:' . json_encode(array_map(fn($r) => (int) $r['online'], $monthly)) . ',backgroundColor:"#0D9488",borderRadius:6}]},options:{maintainAspectRatio:false,scales:{x:{stacked:true,grid:{display:false}},y:{stacked:true,ticks:{precision:0}}},plugins:{legend:{position:"bottom"}}}});
const p=document.getElementById("profileChart");if(p)new Chart(p,{type:"doughnut",data:{labels:' . json_encode(array_map(fn($r) => $profileLabels[$r['c']] ?? $r['c'], $profiles)) . ',datasets:[{data:' . json_encode(array_map(fn($r) => (int) $r['n'], $profiles)) . ',backgroundColor:["#0D9488","#2563EB","#D97706"],borderWidth:0}]},options:{maintainAspectRatio:false,cutout:"68%",plugins:{legend:{position:"bottom"}}}});});</script>']);
