<?php
declare(strict_types=1);
require dirname(__DIR__) . '/includes/app.php';

use GlucoGen\Services\AiClient;
use GlucoGen\Services\AnalysisService;
use GlucoGen\Services\Auth;
use GlucoGen\Services\Database;

$u = Auth::require('admin');
if (is_post()) {
    verify_csrf();
    $t = AiClient::request('POST', '/train', [], 300);
    if ($t['ok']) {
        $m = $t['data']['model'];
        log_activity('modele_entraine', 'ai_model', null, ['version' => $m['version'], 'accuracy' => $m['metrics']['accuracy']]);
        flash('success', 'Modèle ' . $m['version'] . ' entraîné. Exactitude sur le jeu de test synthétique : ' . number_format($m['metrics']['accuracy'] * 100, 1, ',', ' ') . ' %.');
    } else {
        flash('error', 'Entraînement impossible : ' . $t['error']);
    }
    redirect('admin/ai.php');
}
$health = AiClient::health();
$info = $health['ok'] ? AiClient::modelInfo() : ['ok' => false, 'error' => $health['error']];
$m = $info['ok'] ? $info['data']['model'] : null;
$history = Database::all('SELECT m.*, (SELECT COUNT(*) FROM ai_analysis a WHERE a.model_id = m.id) AS n FROM ai_models m ORDER BY m.id DESC');

app_start($u, 'Modèle IA', 'ai', 'Service Python, métriques et explicabilité');
?>
<div class="gg-page-head">
  <div><h1>Modèle IA expérimental</h1><p>Métriques calculées par le service à chaque entraînement, sur un jeu de test synthétique. Elles ne constituent pas une validation clinique.</p></div>
  <form method="post" data-confirm="Réentraîner le modèle sur le jeu synthétique actuel ? Les nouvelles analyses utiliseront la nouvelle version."><?= csrf_field() ?><button class="btn btn-gg-primary" <?= $health['ok'] ? '' : 'disabled' ?>><?= icon('refresh-cw') ?>Réentraîner</button></form>
</div>
<?php if (!$health['ok']): ?>
  <div class="gg-card"><?= empty_state('server-off', 'Service IA hors ligne', $health['error'] . ' Commande : python python_ai/app.py') ?></div>
<?php elseif (!$m): ?>
  <div class="gg-card"><?= empty_state('brain-circuit', 'Aucun modèle entraîné', 'Lancez un entraînement pour créer la première version.') ?></div>
<?php else:
    $labels = array_keys($m['classes']);
    $cm = $m['metrics']['confusion_matrix'];
    $maxCm = max(array_map('max', $cm)) ?: 1; ?>
<div class="row g-3 mb-3">
  <?php foreach ([['Exactitude', 'accuracy'], ['Précision (macro)', 'precision_macro'], ['Rappel (macro)', 'recall_macro'], ['F1 (macro)', 'f1_macro']] as [$l, $k]): ?>
    <div class="col-6 col-xl-3"><div class="gg-card tight"><div class="gg-stat-value"><?= number_format($m['metrics'][$k] * 100, 1, ',', ' ') ?><span class="gg-stat-unit">%</span></div><div class="gg-stat-label"><?= $l ?>, Random Forest</div><div class="small text-muted">Référence logistique : <?= number_format($m['baseline_metrics'][$k] * 100, 1, ',', ' ') ?> %</div></div></div>
  <?php endforeach; ?>
</div>
<div class="row g-3">
  <div class="col-xl-4"><div class="gg-card h-100">
    <h2>Version active</h2>
    <dl class="gg-kv">
      <dt>Nom</dt><dd><?= e($m['name']) ?></dd><dt>Version</dt><dd class="gg-mono"><?= e($m['version']) ?></dd><dt>Algorithme</dt><dd><?= e($m['algorithm']) ?></dd>
      <dt>Référence</dt><dd><?= e($m['baseline']) ?></dd><dt>Entraîné le</dt><dd><?= e(fr_short_date(str_replace('T', ' ', $m['trained_at']), true)) ?></dd>
      <dt>Jeu de données</dt><dd><?= (int) $m['dataset']['rows'] ?> lignes, graine <?= e((string) ($m['dataset']['seed'] ?? 'n.d.')) ?></dd><dt>Découpage</dt><dd><?= e($m['split']) ?></dd>
      <dt>Explicabilité</dt><dd><?= $info['data']['shap_available'] ? 'SHAP TreeExplainer disponible' : 'Repli sur l’importance du modèle' ?></dd>
    </dl>
    <div class="gg-disclaimer mt-3"><?= icon('flask-conical') ?><span><?= e($m['disclaimer']) ?></span></div>
  </div></div>
  <div class="col-xl-4"><div class="gg-card h-100">
    <h2>Matrice de confusion</h2>
    <p class="small text-muted">Lignes : classe réelle simulée. Colonnes : classe prédite.</p>
    <table class="gg-table text-center"><thead><tr><th></th><?php foreach ($labels as $l): ?><th class="text-center"><?= e(strtoupper(substr($l, -1))) ?></th><?php endforeach; ?></tr></thead><tbody>
      <?php foreach ($cm as $i => $row): ?><tr><th><?= e(strtoupper(substr($labels[$i], -1))) ?></th><?php foreach ($row as $j => $v): $a = $v / $maxCm; ?><td style="background:rgba(<?= $i === $j ? '13,148,136' : '225,29,72' ?>,<?= round($a * ($i === $j ? .55 : .35), 2) ?>);font-weight:600"><?= (int) $v ?></td><?php endforeach; ?></tr><?php endforeach; ?>
    </tbody></table>
    <h3 class="mt-3">Par classe</h3>
    <table class="gg-table small"><thead><tr><th>Classe</th><th>Précision</th><th>Rappel</th><th>F1</th><th>n</th></tr></thead><tbody>
      <?php foreach ($m['metrics']['per_class'] as $c => $pc): ?><tr><td><?= e(strtoupper(substr($c, -1))) ?></td><td><?= number_format($pc['precision'] * 100, 1, ',', '') ?></td><td><?= number_format($pc['recall'] * 100, 1, ',', '') ?></td><td><?= number_format($pc['f1'] * 100, 1, ',', '') ?></td><td><?= (int) $pc['support'] ?></td></tr><?php endforeach; ?>
    </tbody></table>
  </div></div>
  <div class="col-xl-4"><div class="gg-card h-100">
    <h2>Importance des variables</h2>
    <div class="gg-chart-box" style="height:360px"><canvas id="impChart"></canvas></div>
  </div></div>
  <div class="col-12"><div class="gg-card">
    <h2>Historique des versions utilisées</h2>
    <?php if (!$history): ?><p class="text-muted mb-0">Les versions sont enregistrées dans la base lors de la première analyse qui les utilise.</p><?php else: ?>
    <div class="gg-table-wrap"><table class="gg-table"><thead><tr><th>Version</th><th>Entraînée le</th><th>Lignes</th><th>Exactitude</th><th>Analyses</th><th>Active</th></tr></thead><tbody>
      <?php foreach ($history as $h): $mt = json_decode((string) $h['metrics_json'], true); ?><tr><td class="gg-mono"><?= e($h['version']) ?></td><td><?= e(fr_short_date($h['trained_at'], true)) ?></td><td><?= (int) $h['dataset_rows'] ?></td><td><?= isset($mt['rf']['accuracy']) ? number_format($mt['rf']['accuracy'] * 100, 1, ',', ' ') . ' %' : 'n.d.' ?></td><td><?= (int) $h['n'] ?></td><td><?= $h['version'] === $m['version'] ? '<span class="gg-badge gg-badge-teal">Chargée</span>' : '' ?></td></tr><?php endforeach; ?>
    </tbody></table></div><?php endif; ?>
  </div></div>
</div>
<?php
$fi = $m['feature_importance_model'];
arsort($fi);
app_end($u, ['<script>document.addEventListener("DOMContentLoaded",()=>{new Chart(document.getElementById("impChart"),{type:"bar",data:{labels:' . json_encode(array_map([AnalysisService::class, 'featureLabel'], array_keys($fi))) . ',datasets:[{label:"Impureté",data:' . json_encode(array_values($fi)) . ',backgroundColor:"#0B1F33",borderRadius:5},{label:"Permutation",data:' . json_encode(array_map(fn($k) => $m['permutation_importance'][$k], array_keys($fi))) . ',backgroundColor:"#14B8A6",borderRadius:5}]},options:{indexAxis:"y",maintainAspectRatio:false,plugins:{legend:{position:"bottom"}},scales:{y:{grid:{display:false},ticks:{font:{size:10}}}}}});});</script>']);
endif;
if (!$m) app_end($u);
