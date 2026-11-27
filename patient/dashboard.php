<?php
declare(strict_types=1);
require dirname(__DIR__) . '/includes/app.php';

use GlucoGen\Services\Access;
use GlucoGen\Services\Auth;
use GlucoGen\Services\Database;
use GlucoGen\Services\Notifier;

$u = Auth::require('patient');
$pid = (int) $u['patient_id'];
$p = Access::requirePatient($u, $pid);
$doctor = Access::doctorForPatient($pid);

$glu = latest_measure($pid, 'glucose_mgdl');
$a1c = latest_measure($pid, 'hba1c');
$bmi = latest_measure($pid, 'bmi');
$bp = latest_measure($pid, 'systolic');
$series = chart_series(measurements_for($pid, 12));
$upcoming = appointments_query("a.patient_id = ? AND a.starts_at >= NOW() AND a.status IN ('en_attente','confirme','reporte')", [$pid], 'a.starts_at ASC', 4);
$history = appointments_query("a.patient_id = ? AND (a.starts_at < NOW() OR a.status IN ('termine','annule'))", [$pid], 'a.starts_at DESC', 3);
$report = Database::one(
    "SELECT r.*, a.prediction_label, a.created_at AS analysed_at FROM reports r JOIN ai_analysis a ON a.id = r.analysis_id
     WHERE r.patient_id = ? AND r.shared_with_patient = 1 AND r.status = 'revise' ORDER BY r.shared_at DESC LIMIT 1", [$pid]);
$recos = Database::all("SELECT * FROM recommendations WHERE patient_id = ? AND is_shared = 1 AND status IN ('approuvee','completee') ORDER BY shared_at DESC LIMIT 3", [$pid]);
$seqStats = Database::one(
    'SELECT COUNT(DISTINCT s.id) AS seqs, COUNT(DISTINCT s.gene_id) AS genes, COUNT(sv.id) AS variants, MAX(s.is_synthetic) AS synth
     FROM patient_sequences s LEFT JOIN sequence_variants sv ON sv.sequence_id = s.id WHERE s.patient_id = ?', [$pid]);
$notifs = Notifier::latest($u['id'], 4);
$next = $upcoming[0] ?? null;

app_start($u, 'Tableau de bord', 'dashboard', 'Espace patient');
?>
<section class="gg-hero-banner">
  <canvas class="gg-mini-helix" id="bannerHelix" aria-hidden="true"></canvas>
  <h1>Bonjour <?= e($u['first_name']) ?>.</h1>
  <p><?php if ($doctor): ?>Votre médecin référent est le Dr <?= e($doctor['first_name'] . ' ' . $doctor['last_name']) ?>. Retrouvez ici vos mesures, votre profil génétique et vos rendez-vous.<?php else: ?>Votre compte est actif. L’équipe GlucoGen va vous affecter un médecin référent ; vous pouvez déjà enregistrer vos mesures.<?php endif; ?></p>
  <div class="actions">
    <a class="btn btn-gg-primary" href="<?= e(url('patient/measurements.php#ajout')) ?>"><?= icon('plus') ?>Ajouter une mesure</a>
    <a class="btn btn-gg-light" href="<?= e(url('genomic/explorer.php?patient=' . $pid)) ?>"><?= icon('dna') ?>Explorer mon ADN</a>
    <?php if ($next && $next['appt_type'] === 'en_ligne' && $next['meet_url'] && $next['status'] === 'confirme'): ?>
      <a class="btn btn-join" href="<?= e(url('telemedicine/join.php?id=' . $next['id'])) ?>" target="_blank" rel="noopener noreferrer"><?= icon('video') ?>Rejoindre la consultation</a>
    <?php endif; ?>
  </div>
  <?php if ($next): ?>
  <div class="gg-float-chip hide-sm" style="right:34px;top:26px">
    <span class="gg-stat-icon tone-teal"><?= icon($next['appt_type'] === 'en_ligne' ? 'video' : 'calendar-days') ?></span>
    <span><small>Prochain rendez-vous</small><strong><?= e(fr_short_date($next['starts_at'], true)) ?></strong></span>
  </div>
  <?php endif; ?>
  <?php if ($glu): ?>
  <div class="gg-float-chip hide-sm" style="right:210px;bottom:24px">
    <span class="gg-stat-icon tone-blue"><?= icon('droplet') ?></span>
    <span><small>Dernière glycémie</small><strong><?= num($glu['v'], 0) ?> mg/dL</strong></span>
  </div>
  <?php endif; ?>
</section>

<div class="row g-3 mb-3">
  <?php foreach ([
      ['Glycémie', $glu, 'mg/dL', 0, 'droplet', 'teal'],
      ['HbA1c', $a1c, '%', 1, 'percent', 'blue'],
      ['IMC', $bmi, 'kg/m²', 1, 'scale', 'amber'],
      ['Tension', $bp, 'mmHg', 0, 'heart-pulse', 'rose'],
  ] as [$lbl, $m, $unit, $dec, $ic, $tone]): ?>
  <div class="col-sm-6 col-xl-3">
    <div class="gg-card tight h-100">
      <div class="gg-stat">
        <span class="gg-stat-icon tone-<?= $tone ?>"><?= icon($ic) ?></span>
        <div>
          <div class="gg-stat-value"><?= $m ? ($lbl === 'Tension' ? (int) $m['v'] . '/' . (int) $m['diastolic'] : num($m['v'], $dec)) : 'n.d.' ?><span class="gg-stat-unit"><?= $m ? e($unit) : '' ?></span></div>
          <div class="gg-stat-label"><?= e($lbl) ?><?= $m ? ', ' . e(fr_short_date($m['measured_at'])) : '' ?></div>
          <?php if ($m): ?><div class="mt-1"><?= $m['source'] === 'synthetique' ? synthetic_badge(true) : status_badge('review', $m['review_status']) ?></div><?php endif; ?>
        </div>
      </div>
    </div>
  </div>
  <?php endforeach; ?>
</div>

<div class="row g-3">
  <div class="col-xl-8">
    <div class="gg-card h-100">
      <div class="gg-card-head">
        <div><h2>Évolution de mes mesures</h2><span class="sub">12 dernières mesures enregistrées</span></div>
        <div class="gg-tabs mb-0" style="padding:4px">
          <button class="active" data-chart-mode="trend" data-mode="glucose">Glycémie et HbA1c</button>
          <button data-chart-mode="trend" data-mode="bp">Tension et IMC</button>
        </div>
      </div>
      <?php if ($series['labels']): ?><div class="gg-chart-box"><canvas id="trend" aria-label="Courbe des mesures"></canvas></div>
      <?php else: echo empty_state('activity', 'Pas encore de mesures', 'Ajoutez votre première mesure pour voir son évolution.', 'Ajouter une mesure', 'patient/measurements.php#ajout'); endif; ?>
    </div>
  </div>
  <div class="col-xl-4">
    <div class="gg-card h-100">
      <div class="gg-card-head"><h2>Rendez-vous à venir</h2><a class="small" href="<?= e(url('patient/appointments.php')) ?>">Tout voir</a></div>
      <?php if ($upcoming): ?><ul class="gg-list"><?php foreach ($upcoming as $a) echo appointment_row($a, 'patient'); ?></ul>
      <?php else: echo empty_state('calendar-days', 'Aucun rendez-vous prévu', 'Demandez un créneau à votre médecin référent.', $doctor ? 'Demander un rendez-vous' : null, 'patient/appointments.php#demande'); endif; ?>
    </div>
  </div>

  <div class="col-lg-6 col-xl-4">
    <div class="gg-card gg-panel-dark h-100">
      <div class="gg-card-head"><h2>Profil génétique</h2><?= synthetic_badge((bool) ($seqStats['synth'] ?? 0)) ?></div>
      <?php if ((int) $seqStats['seqs'] > 0): ?>
        <div class="d-flex gap-4 mb-3">
          <div><div class="gg-stat-value" style="color:#fff"><?= (int) $seqStats['seqs'] ?></div><div class="small">séquences</div></div>
          <div><div class="gg-stat-value" style="color:#fff"><?= (int) $seqStats['genes'] ?></div><div class="small">gènes étudiés</div></div>
          <div><div class="gg-stat-value" style="color:#fff"><?= (int) $seqStats['variants'] ?></div><div class="small">variations</div></div>
        </div>
        <p class="small" style="color:#9FB3C8">Les variations affichées sont simulées ou issues d’une comparaison à une référence synthétique. Elles ne constituent pas un diagnostic.</p>
        <a class="btn btn-gg-light" href="<?= e(url('genomic/explorer.php?patient=' . $pid . '#twin')) ?>"><?= icon('rotate-3d') ?>Ouvrir le jumeau numérique</a>
      <?php else: ?>
        <p>Aucune séquence n’est encore associée à votre dossier. Votre médecin pourra en importer une.</p>
      <?php endif; ?>
    </div>
  </div>

  <div class="col-lg-6 col-xl-4">
    <div class="gg-card h-100">
      <div class="gg-card-head"><h2>Dernier rapport</h2><a class="small" href="<?= e(url('patient/reports.php')) ?>">Mes rapports</a></div>
      <?php if ($report): ?>
        <span class="gg-badge gg-badge-teal mb-2"><?= icon('user-check') ?>Revu par votre médecin</span>
        <h3 class="mt-2"><?= e(fr_date($report['shared_at'])) ?></h3>
        <p class="text-muted small"><?= e(mb_strimwidth((string) ($report['patient_summary'] ?: $report['interpretation'] ?: 'Votre médecin a partagé ce rapport avec vous.'), 0, 180, '…')) ?></p>
        <a class="btn btn-gg-ghost btn-sm" href="<?= e(url('patient/report.php?id=' . $report['id'])) ?>">Lire le rapport</a>
      <?php else: echo empty_state('file-chart-column', 'Aucun rapport partagé', 'Les rapports apparaissent ici une fois revus et partagés par votre médecin.'); endif; ?>
    </div>
  </div>

  <div class="col-lg-6 col-xl-4">
    <div class="gg-card h-100">
      <div class="gg-card-head"><h2>Recommandations</h2><a class="small" href="<?= e(url('patient/recommendations.php')) ?>">Tout voir</a></div>
      <?php if ($recos): foreach ($recos as $r): ?>
        <div class="gg-reco"><span class="gg-stat-icon tone-teal" style="width:34px;height:34px"><?= icon('clipboard-check') ?></span><div><div class="small fw-semibold"><?= e($r['content']) ?></div><div class="text-muted" style="font-size:.76rem"><?= e(fr_short_date($r['shared_at'])) ?></div></div></div>
      <?php endforeach; else: echo empty_state('clipboard-check', 'Aucune recommandation', 'Les recommandations de votre médecin s’afficheront ici.'); endif; ?>
    </div>
  </div>

  <div class="col-lg-6">
    <div class="gg-card h-100">
      <div class="gg-card-head"><h2>Mon profil</h2><a class="small" href="<?= e(url('patient/profile.php')) ?>">Modifier</a></div>
      <dl class="gg-kv">
        <dt>Identifiant</dt><dd class="gg-mono"><?= e($p['code']) ?></dd>
        <dt>Âge</dt><dd><?= ($a = age_from($p['birth_date'])) !== null ? $a . ' ans' : 'Non renseigné' ?></dd>
        <dt>Médecin référent</dt><dd><?= $doctor ? 'Dr ' . e($doctor['first_name'] . ' ' . $doctor['last_name']) . '<small class="d-block text-muted">' . e($doctor['specialty']) . '</small>' : '<span class="gg-badge gg-badge-amber">Affectation en attente</span>' ?></dd>
        <dt>Inscription</dt><dd><?= e(fr_date($p['created_at'])) ?></dd>
      </dl>
    </div>
  </div>
  <div class="col-lg-6">
    <div class="gg-card h-100">
      <div class="gg-card-head"><h2>Activité récente</h2><a class="small" href="<?= e(url('notifications/index.php')) ?>">Notifications</a></div>
      <?php if ($notifs || $history): ?><ul class="gg-list">
        <?php foreach ($notifs as $n): ?><li><span class="gg-stat-icon tone-blue" style="width:34px;height:34px"><?= icon(Notifier::categoryIcon($n['category'])) ?></span><div><div class="t"><?= e($n['title']) ?></div><div class="d"><?= e(time_ago($n['created_at'])) ?></div></div></li><?php endforeach; ?>
        <?php foreach ($history as $h): ?><li><span class="gg-stat-icon tone-navy" style="width:34px;height:34px"><?= icon('history') ?></span><div><div class="t">Consultation <?= e(mb_strtolower(label('appt_status', $h['status']))) ?></div><div class="d"><?= e(fr_short_date($h['starts_at'], true)) ?>, Dr <?= e($h['d_last']) ?></div></div></li><?php endforeach; ?>
      </ul><?php else: echo empty_state('bell', 'Rien de nouveau', 'Les événements de votre suivi apparaîtront ici.'); endif; ?>
    </div>
  </div>
</div>
<?php
app_end($u, [measurement_chart_script('trend', $series), '<script>document.addEventListener("DOMContentLoaded",()=>GG.miniHelix(document.getElementById("bannerHelix"),{vertical:false,center:.5,amp:.22}));</script>']);
