<?php
declare(strict_types=1);
require dirname(__DIR__) . '/includes/app.php';

use GlucoGen\Services\Auth;
use GlucoGen\Services\Database;

$u = Auth::require('patient');
$id = input_int('id');
$r = Database::one(
    "SELECT r.*, a.analysis_uid, a.created_at AS analysed_at, du.first_name AS d_first, du.last_name AS d_last
     FROM reports r JOIN ai_analysis a ON a.id = r.analysis_id LEFT JOIN doctors d ON d.id = r.doctor_id LEFT JOIN users du ON du.id = d.user_id
     WHERE r.id = ? AND r.patient_id = ? AND r.shared_with_patient = 1 AND r.status = 'revise'",
    [$id, $u['patient_id']]
);
if (!$r) {
    abort_not_found();
}
$recos = Database::all("SELECT * FROM recommendations WHERE report_id = ? AND patient_id = ? AND is_shared = 1 AND origin = 'medecin' ORDER BY created_at", [$id, $u['patient_id']]);
app_start($u, 'Rapport partagé', 'reports', 'Revu par votre médecin');
?>
<div class="gg-page-head">
  <div><h1>Rapport du <?= e(fr_date($r['shared_at'])) ?></h1><p>Revu et partagé par le Dr <?= e($r['d_first'] . ' ' . $r['d_last']) ?>.</p></div>
  <a class="btn btn-gg-ghost no-print" href="<?= e(url('reports/pdf.php?id=' . $r['id'])) ?>" target="_blank" rel="noopener"><?= icon('file-down') ?>Télécharger le PDF</a>
</div>
<div class="row g-3">
  <div class="col-lg-8">
    <div class="gg-card">
      <h2>Ce que votre médecin retient</h2>
      <div style="white-space:pre-line;font-size:1rem;line-height:1.7"><?= e($r['patient_summary'] ?: ($r['interpretation'] ?: 'Votre médecin n’a pas ajouté de commentaire écrit. Parlez-en lors de votre prochain rendez-vous.')) ?></div>
    </div>
    <?php if ($recos): ?>
    <div class="gg-card mt-3">
      <h2>Recommandations associées</h2>
      <?php foreach ($recos as $c): ?><div class="gg-reco"><span class="gg-stat-icon tone-teal" style="width:34px;height:34px"><?= icon('clipboard-check') ?></span><div><?= e($c['content']) ?></div></div><?php endforeach; ?>
    </div>
    <?php endif; ?>
  </div>
  <div class="col-lg-4">
    <div class="gg-card">
      <h3>À savoir</h3>
      <div class="gg-disclaimer mb-3"><?= icon('flask-conical') ?><span>Ce rapport s’appuie sur un modèle de recherche entraîné sur des données synthétiques. Il ne constitue ni un diagnostic ni une prescription.</span></div>
      <dl class="gg-kv">
        <dt>Référence</dt><dd class="gg-mono"><?= e($r['analysis_uid']) ?></dd>
        <dt>Analyse</dt><dd><?= e(fr_short_date($r['analysed_at'])) ?></dd>
        <dt>Revue</dt><dd><?= e(fr_short_date($r['reviewed_at'])) ?></dd>
      </dl>
      <a class="btn btn-gg-primary w-100 mt-3" href="<?= e(url('patient/appointments.php#demande')) ?>"><?= icon('calendar-plus') ?>En parler avec mon médecin</a>
    </div>
  </div>
</div>
<?php app_end($u);
