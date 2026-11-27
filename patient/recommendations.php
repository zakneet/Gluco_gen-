<?php
declare(strict_types=1);
require dirname(__DIR__) . '/includes/app.php';

use GlucoGen\Services\Auth;
use GlucoGen\Services\Database;

$u = Auth::require('patient');
$pid = (int) $u['patient_id'];
if (is_post()) {
    verify_csrf();
    // A patient may only mark as done a recommendation that was shared with him
    $rid = input_int('id');
    $n = Database::exec("UPDATE recommendations SET status = 'completee' WHERE id = ? AND patient_id = ? AND is_shared = 1 AND status = 'approuvee'", [$rid, $pid]);
    if ($n) {
        log_activity('recommandation_modifiee', 'recommendation', $rid, ['statut' => 'completee', 'par' => 'patient']);
        flash('success', 'Recommandation marquée comme réalisée.');
    }
    redirect('patient/recommendations.php');
}
$rows = Database::all(
    "SELECT r.*, du.first_name AS d_first, du.last_name AS d_last FROM recommendations r LEFT JOIN doctors d ON d.id = r.doctor_id LEFT JOIN users du ON du.id = d.user_id
     WHERE r.patient_id = ? AND r.is_shared = 1 AND r.status IN ('approuvee','completee') ORDER BY r.status = 'completee', r.shared_at DESC",
    [$pid]
);
app_start($u, 'Recommandations', 'recommendations', 'Partagées par votre médecin');
?>
<div class="gg-page-head"><div><h1>Recommandations</h1><p>Recommandations rédigées ou validées par votre médecin référent. Elles ne remplacent pas un échange en consultation.</p></div></div>
<div class="gg-card">
  <?php if (!$rows): echo empty_state('clipboard-check', 'Aucune recommandation', 'Votre médecin partagera ici ses recommandations de suivi.');
  else: foreach ($rows as $r): ?>
    <div class="gg-reco">
      <span class="gg-stat-icon <?= $r['status'] === 'completee' ? 'tone-navy' : 'tone-teal' ?>"><?= icon($r['status'] === 'completee' ? 'check-check' : 'clipboard-check') ?></span>
      <div class="flex-grow-1">
        <div class="fw-semibold" style="<?= $r['status'] === 'completee' ? 'text-decoration:line-through;color:#64748B' : '' ?>"><?= e($r['content']) ?></div>
        <div class="small text-muted mt-1"><?= e(ucfirst(str_replace('_', ' ', $r['category']))) ?>, Dr <?= e($r['d_last']) ?>, <?= e(fr_short_date($r['shared_at'])) ?></div>
      </div>
      <?php if ($r['status'] === 'approuvee'): ?>
        <form method="post"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $r['id'] ?>"><button class="btn btn-sm btn-gg-ghost"><?= icon('check') ?>Fait</button></form>
      <?php else: ?><?= status_badge('reco_status', 'completee') ?><?php endif; ?>
    </div>
  <?php endforeach; endif; ?>
</div>
<?php app_end($u);
