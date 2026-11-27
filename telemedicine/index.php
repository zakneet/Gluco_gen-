<?php
declare(strict_types=1);
require dirname(__DIR__) . '/includes/app.php';

use GlucoGen\Services\Auth;

$u = Auth::require('patient', 'doctor');
$isDoc = $u['role'] === 'doctor';
$where = ($isDoc ? 'a.doctor_id = ?' : 'a.patient_id = ?') . " AND a.appt_type = 'en_ligne'";
$param = [$isDoc ? $u['doctor_id'] : $u['patient_id']];
$upcoming = appointments_query($where . " AND a.status IN ('en_attente','confirme','reporte') AND a.starts_at >= DATE_SUB(NOW(), INTERVAL 2 HOUR)", $param, 'a.starts_at ASC');
$past = appointments_query($where . " AND NOT (a.status IN ('en_attente','confirme','reporte') AND a.starts_at >= DATE_SUB(NOW(), INTERVAL 2 HOUR))", $param, 'a.starts_at DESC', 50);

app_start($u, 'Téléconsultations', 'tele', 'Consultations en ligne via Google Meet');
?>
<div class="gg-page-head">
  <div><h1>Téléconsultations</h1><p>Les liens Google Meet sont ajoutés manuellement par le médecin. Le bouton « Rejoindre la consultation » ouvre le lien enregistré après vérification de vos droits.</p></div>
  <?php if ($isDoc): ?><a class="btn btn-gg-primary" href="<?= e(url('doctor/appointments.php#nouveau')) ?>"><?= icon('video') ?>Planifier une téléconsultation</a><?php endif; ?>
</div>
<div class="row g-3">
  <div class="col-lg-7">
    <div class="gg-card">
      <div class="gg-card-head"><h2>À venir</h2><span class="sub"><?= count($upcoming) ?></span></div>
      <?php if (!$upcoming): echo empty_state('video', 'Aucune téléconsultation prévue', $isDoc ? 'Planifiez une consultation en ligne avec un de vos patients.' : 'Demandez un rendez-vous en ligne à votre médecin.', $isDoc ? null : 'Demander un rendez-vous', 'patient/appointments.php#demande');
      else: foreach ($upcoming as $a):
          $ready = $a['meet_url'] && in_array($a['status'], ['confirme', 'reporte'], true); ?>
        <div class="gg-reco mb-2 align-items-center">
          <span class="gg-avatar"><?= e($isDoc ? initials($a['p_first'], $a['p_last']) : initials($a['d_first'], $a['d_last'])) ?></span>
          <div class="flex-grow-1">
            <strong><?= $isDoc ? e($a['p_first'] . ' ' . $a['p_last']) : 'Dr ' . e($a['d_first'] . ' ' . $a['d_last']) ?></strong>
            <div class="small text-muted"><?= e(fr_date($a['starts_at'], true)) ?></div>
            <div class="mt-1 d-flex gap-1 flex-wrap"><?= status_badge('appt_status', $a['status']) ?><?= $a['meet_url'] ? '<span class="gg-badge gg-badge-teal">Lien Meet prêt</span>' : '<span class="gg-badge gg-badge-amber">Lien à ajouter</span>' ?></div>
          </div>
          <div class="d-flex flex-column gap-1">
            <?php if ($ready): ?><a class="btn btn-sm btn-join" href="<?= e(url('telemedicine/join.php?id=' . $a['id'])) ?>" target="_blank" rel="noopener noreferrer"><?= icon('video') ?>Rejoindre la consultation</a><?php endif; ?>
            <a class="btn btn-sm btn-gg-ghost" href="<?= e(url('telemedicine/consultation.php?id=' . $a['id'])) ?>"><?= $isDoc ? 'Gérer' : 'Détails' ?></a>
          </div>
        </div>
      <?php endforeach; endif; ?>
    </div>
  </div>
  <div class="col-lg-5">
    <div class="gg-card">
      <div class="gg-card-head"><h2>Historique</h2></div>
      <?php if (!$past): echo empty_state('history', 'Aucun historique', 'Les téléconsultations terminées ou annulées apparaîtront ici.');
      else: ?><ul class="gg-list"><?php foreach ($past as $a): ?>
        <li><div class="flex-grow-1"><a class="t d-block" href="<?= e(url('telemedicine/consultation.php?id=' . $a['id'])) ?>"><?= $isDoc ? e($a['p_first'] . ' ' . $a['p_last']) : 'Dr ' . e($a['d_last']) ?></a><span class="d"><?= e(fr_short_date($a['starts_at'], true)) ?><?= $a['summary'] ? ', compte rendu disponible' : '' ?></span></div><?= status_badge('appt_status', $a['status']) ?></li>
      <?php endforeach; ?></ul><?php endif; ?>
    </div>
  </div>
</div>
<?php app_end($u);
