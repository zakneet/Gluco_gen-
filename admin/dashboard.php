<?php
declare(strict_types=1);
require dirname(__DIR__) . '/includes/app.php';

use GlucoGen\Services\ActivityLog;
use GlucoGen\Services\AiClient;
use GlucoGen\Services\Auth;
use GlucoGen\Services\Database;
use GlucoGen\Services\Mailer;

$u = Auth::require('admin');
$byRole = [];
foreach (Database::all("SELECT role, status, COUNT(*) AS n FROM users GROUP BY role, status") as $r) {
    $byRole[$r['role']][$r['status']] = (int) $r['n'];
}
$nSynth = (int) Database::value('SELECT COUNT(*) FROM patients WHERE is_synthetic = 1');
$unassigned = (int) Database::value('SELECT COUNT(*) FROM patients p LEFT JOIN doctor_patient_assignments a ON a.patient_id = p.id WHERE a.id IS NULL');
$health = AiClient::health();
$model = Database::one('SELECT * FROM ai_models WHERE is_active = 1 ORDER BY id DESC LIMIT 1');
$lastRun = Database::one('SELECT * FROM dataset_runs ORDER BY id DESC LIMIT 1');
$nAnalyses = (int) Database::value('SELECT COUNT(*) FROM ai_analysis');
$emails = Database::all('SELECT status, COUNT(*) AS n FROM email_log GROUP BY status');
$signups = Database::all("SELECT DATE_FORMAT(created_at, '%Y-%m') AS m, COUNT(*) AS n FROM users WHERE created_at >= DATE_SUB(CURDATE(), INTERVAL 6 MONTH) GROUP BY m ORDER BY m");
$events = Database::all("SELECT DATE(created_at) AS d, COUNT(*) AS n FROM activity_logs WHERE created_at >= DATE_SUB(CURDATE(), INTERVAL 13 DAY) GROUP BY d ORDER BY d");
$recent = Database::all('SELECT l.*, u.first_name, u.last_name, u.role FROM activity_logs l LEFT JOIN users u ON u.id = l.user_id ORDER BY l.id DESC LIMIT 8');
$apptCount = (int) Database::value("SELECT COUNT(*) FROM appointments WHERE starts_at >= NOW() AND status IN ('confirme','en_attente','reporte')");

app_start($u, 'Vue d’ensemble', 'dashboard', 'Administration de la plateforme');
?>
<section class="gg-hero-banner">
  <canvas class="gg-mini-helix" id="bannerHelix" aria-hidden="true"></canvas>
  <h1>Administration GlucoGen</h1>
  <p>Comptes, affectations, données synthétiques et modèle. Les contenus cliniques des patients ne sont pas accessibles depuis cet espace.</p>
  <div class="actions">
    <a class="btn btn-gg-primary" href="<?= e(url('admin/users.php#nouveau')) ?>"><?= icon('user-plus') ?>Créer un compte</a>
    <a class="btn btn-gg-light" href="<?= e(url('admin/assignments.php')) ?>"><?= icon('link-2') ?>Affectations<?= $unassigned ? ' (' . $unassigned . ' en attente)' : '' ?></a>
  </div>
  <div class="gg-float-chip" style="right:40px;top:26px"><span class="gg-stat-icon <?= $health['ok'] ? 'tone-teal' : 'tone-rose' ?>"><?= icon('brain-circuit') ?></span><span><small>Service IA</small><strong><?= $health['ok'] ? 'En ligne' : 'Hors ligne' ?></strong></span></div>
  <div class="gg-float-chip" style="right:220px;bottom:24px"><span class="gg-stat-icon tone-amber"><?= icon('mail') ?></span><span><small>SMTP</small><strong><?= Mailer::isConfigured() ? 'Configuré' : 'Non configuré' ?></strong></span></div>
</section>

<div class="row g-3 mb-3">
  <?php foreach ([
      ['Patients', array_sum($byRole['patient'] ?? []), 'heart-pulse', 'teal', ($byRole['patient']['inactive'] ?? 0) . ' compte(s) désactivé(s)'],
      ['Médecins', array_sum($byRole['doctor'] ?? []), 'stethoscope', 'blue', ($byRole['doctor']['active'] ?? 0) . ' actif(s)'],
      ['Profils synthétiques', $nSynth, 'flask-conical', 'amber', $lastRun ? 'Seed ' . $lastRun['seed'] : 'Aucune génération'],
      ['Analyses IA', $nAnalyses, 'brain-circuit', 'rose', $model ? 'Modèle ' . $model['version'] : 'Modèle non enregistré'],
  ] as [$l, $v, $ic, $t, $sub]): ?>
    <div class="col-sm-6 col-xl-3"><div class="gg-card tight h-100"><div class="gg-stat"><span class="gg-stat-icon tone-<?= $t ?>"><?= icon($ic) ?></span><div><div class="gg-stat-value"><?= (int) $v ?></div><div class="gg-stat-label"><?= e($l) ?><br><span class="small"><?= e($sub) ?></span></div></div></div></div></div>
  <?php endforeach; ?>
</div>

<div class="row g-3">
  <div class="col-xl-8"><div class="gg-card h-100">
    <div class="gg-card-head"><div><h2>Activité de la plateforme</h2><span class="sub">Événements journalisés sur 14 jours</span></div></div>
    <div class="gg-chart-box"><canvas id="evChart"></canvas></div>
  </div></div>
  <div class="col-xl-4"><div class="gg-card h-100">
    <h2>État du système</h2>
    <ul class="gg-list">
      <li><span class="gg-stat-icon <?= $health['ok'] ? 'tone-teal' : 'tone-rose' ?>" style="width:34px;height:34px"><?= icon('server') ?></span><div class="flex-grow-1"><div class="t">Service IA Flask</div><div class="d"><?= $health['ok'] ? 'Joignable, modèle ' . ($health['data']['model_loaded'] ? 'chargé' : 'non chargé') : e($health['error']) ?></div></div></li>
      <li><span class="gg-stat-icon tone-teal" style="width:34px;height:34px"><?= icon('database') ?></span><div class="flex-grow-1"><div class="t">Base MySQL</div><div class="d">Connectée, <?= e((string) Database::value('SELECT VERSION()')) ?></div></div></li>
      <li><span class="gg-stat-icon <?= Mailer::isConfigured() ? 'tone-teal' : 'tone-amber' ?>" style="width:34px;height:34px"><?= icon('mail') ?></span><div class="flex-grow-1"><div class="t">E-mails SMTP</div><div class="d"><?= Mailer::isConfigured() ? 'Configuré' : 'Non configuré : les notifications restent internes' ?><?php foreach ($emails as $em): ?>, <?= (int) $em['n'] ?> <?= e(str_replace('_', ' ', $em['status'])) ?><?php endforeach; ?></div></div></li>
      <li><span class="gg-stat-icon tone-blue" style="width:34px;height:34px"><?= icon('calendar-days') ?></span><div class="flex-grow-1"><div class="t">Rendez-vous à venir</div><div class="d"><?= $apptCount ?> sur la plateforme</div></div></li>
      <li><span class="gg-stat-icon <?= $unassigned ? 'tone-amber' : 'tone-teal' ?>" style="width:34px;height:34px"><?= icon('link-2') ?></span><div class="flex-grow-1"><div class="t">Patients sans médecin</div><div class="d"><?= $unassigned ?></div></div></li>
      <li><span class="gg-stat-icon tone-navy" style="width:34px;height:34px"><?= icon('video') ?></span><div class="flex-grow-1"><div class="t">Google Calendar</div><div class="d"><?= config('calendar.google_enabled') ? 'Activé' : 'Non configuré, liens Meet saisis manuellement' ?></div></div></li>
    </ul>
  </div></div>
  <div class="col-xl-5"><div class="gg-card h-100">
    <div class="gg-card-head"><h2>Inscriptions</h2><span class="sub">6 derniers mois</span></div>
    <div class="gg-chart-box sm"><canvas id="suChart"></canvas></div>
  </div></div>
  <div class="col-xl-7"><div class="gg-card h-100">
    <div class="gg-card-head"><h2>Derniers événements</h2><a class="small" href="<?= e(url('admin/logs.php')) ?>">Journal complet</a></div>
    <ul class="gg-list"><?php foreach ($recent as $l): ?>
      <li><span class="gg-stat-icon tone-navy" style="width:32px;height:32px"><?= icon('history') ?></span><div class="flex-grow-1"><div class="t"><?= e(ActivityLog::eventLabel($l['event_type'])) ?></div><div class="d"><?= $l['first_name'] ? e($l['first_name'] . ' ' . $l['last_name'] . ', ' . label('role', $l['role'])) : 'Système ou visiteur' ?>, <?= e(time_ago($l['created_at'])) ?></div></div></li>
    <?php endforeach; ?></ul>
  </div></div>
</div>
<?php
$days = [];
$map = array_column($events, 'n', 'd');
for ($i = 13; $i >= 0; $i--) { $d = date('Y-m-d', strtotime("-$i days")); $days[date('d/m', strtotime($d))] = (int) ($map[$d] ?? 0); }
app_end($u, ['<script>document.addEventListener("DOMContentLoaded",()=>{GG.miniHelix(document.getElementById("bannerHelix"),{vertical:false,center:.5,amp:.22});
const c=document.getElementById("evChart").getContext("2d");const g=c.createLinearGradient(0,0,0,300);g.addColorStop(0,"rgba(37,99,235,.3)");g.addColorStop(1,"rgba(37,99,235,0)");
new Chart(c,{type:"line",data:{labels:' . json_encode(array_keys($days)) . ',datasets:[{label:"Événements",data:' . json_encode(array_values($days)) . ',borderColor:"#2563EB",backgroundColor:g,fill:true,tension:.35}]},options:{maintainAspectRatio:false,plugins:{legend:{display:false}},scales:{y:{ticks:{precision:0}},x:{grid:{display:false}}}}});
new Chart(document.getElementById("suChart"),{type:"bar",data:{labels:' . json_encode(array_map(fn($r) => ucfirst(fr_months()[(int) substr($r['m'], 5) - 1]), $signups)) . ',datasets:[{data:' . json_encode(array_map(fn($r) => (int) $r['n'], $signups)) . ',backgroundColor:"#0D9488",borderRadius:6}]},options:{maintainAspectRatio:false,plugins:{legend:{display:false}},scales:{y:{ticks:{precision:0}},x:{grid:{display:false}}}}});});</script>']);
