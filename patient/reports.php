<?php
declare(strict_types=1);
require dirname(__DIR__) . '/includes/app.php';

use GlucoGen\Services\Auth;
use GlucoGen\Services\Database;

$u = Auth::require('patient');
// Only reports explicitly reviewed AND shared by the referring physician
$rows = Database::all(
    "SELECT r.*, du.first_name AS d_first, du.last_name AS d_last FROM reports r
     LEFT JOIN doctors d ON d.id = r.doctor_id LEFT JOIN users du ON du.id = d.user_id
     WHERE r.patient_id = ? AND r.shared_with_patient = 1 AND r.status = 'revise' ORDER BY r.shared_at DESC",
    [$u['patient_id']]
);
app_start($u, 'Mes rapports', 'reports', 'Rapports revus par votre médecin');
?>
<div class="gg-page-head"><div><h1>Mes rapports</h1><p>Seuls les rapports revus et partagés par votre médecin référent sont visibles ici. Ils sont issus d’un modèle expérimental et ne constituent pas un diagnostic.</p></div></div>
<div class="gg-card">
  <?php if (!$rows): echo empty_state('file-chart-column', 'Aucun rapport partagé', 'Votre médecin n’a pas encore partagé de rapport. Vous serez notifié dès qu’un rapport sera disponible.');
  else: ?>
  <ul class="gg-list">
    <?php foreach ($rows as $r): ?>
      <li>
        <span class="gg-stat-icon tone-teal"><?= icon('file-check-2') ?></span>
        <div class="flex-grow-1"><div class="t">Rapport du <?= e(fr_date($r['shared_at'])) ?></div><div class="d">Revu par le Dr <?= e($r['d_first'] . ' ' . $r['d_last']) ?></div></div>
        <a class="btn btn-sm btn-gg-ghost" href="<?= e(url('patient/report.php?id=' . $r['id'])) ?>">Lire</a>
      </li>
    <?php endforeach; ?>
  </ul>
  <?php endif; ?>
</div>
<?php app_end($u);
