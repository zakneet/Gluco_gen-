<?php
declare(strict_types=1);
require dirname(__DIR__) . '/includes/bootstrap.php';

use GlucoGen\Services\Access;
use GlucoGen\Services\AnalysisService;
use GlucoGen\Services\Auth;
use GlucoGen\Services\Database;

$u = Auth::require('doctor', 'patient');
$id = input_int('id');
$r = Database::one(
    'SELECT r.*, a.analysis_uid, a.prediction_label, a.probability, a.input_features_json, a.limitations, a.dataset_status, a.created_at AS analysed_at,
            m.name AS model_name, m.version, m.algorithm, du.first_name AS d_first, du.last_name AS d_last
     FROM reports r JOIN ai_analysis a ON a.id = r.analysis_id LEFT JOIN ai_models m ON m.id = a.model_id
     LEFT JOIN doctors d ON d.id = r.doctor_id LEFT JOIN users du ON du.id = d.user_id WHERE r.id = ?', [$id]);
if (!$r) abort_not_found();
$p = Access::requirePatient($u, (int) $r['patient_id']);
$isPatient = $u['role'] === 'patient';
if ($isPatient && !($r['shared_with_patient'] && $r['status'] === 'revise')) {
    abort_not_found();
}

$features = json_decode((string) $r['input_features_json'], true) ?: [];
$contrib = Database::all("SELECT feature, contribution FROM ai_explanations WHERE analysis_id = ? AND method = 'shap' ORDER BY ABS(contribution) DESC LIMIT 8", [$r['analysis_id']]);
$max = max(array_map(fn($c) => abs((float) $c['contribution']), $contrib) ?: [1]) ?: 1;
$recos = Database::all("SELECT content, category FROM recommendations WHERE report_id = ? AND origin = 'medecin' AND status IN ('approuvee','completee')" . ($isPatient ? ' AND is_shared = 1' : ''), [$id]);
$statusLabel = label('report_status', $r['status']);

ob_start(); ?>
<!doctype html><html lang="fr"><head><meta charset="utf-8"><title>Rapport <?= e($r['analysis_uid']) ?></title>
<style>
  @page { margin: 28px 34px; }
  body { font-family: "DejaVu Sans", sans-serif; font-size: 10.5px; color: #0F1C2B; line-height: 1.45; }
  .head { background: #0B1F33; color: #fff; padding: 16px 20px; border-radius: 10px; }
  .head h1 { font-size: 18px; margin: 0 0 4px; } .head p { margin: 0; color: #B8C9DA; }
  h2 { font-size: 13px; color: #0B1F33; margin: 18px 0 6px; border-bottom: 1px solid #E2E8F0; padding-bottom: 4px; }
  table { width: 100%; border-collapse: collapse; } td, th { padding: 4px 6px; text-align: left; vertical-align: top; }
  th { color: #64748B; font-weight: normal; width: 38%; }
  .warn { background: #FFFBEB; border: 1px solid #FDE68A; color: #78350F; padding: 8px 10px; border-radius: 8px; margin-top: 12px; }
  .bar { height: 9px; border-radius: 4px; } .pos { background: #0D9488; } .neg { background: #2563EB; }
  .badge { display: inline-block; padding: 2px 8px; border-radius: 9px; background: #EDE9FE; color: #5B21B6; font-size: 9.5px; }
  .muted { color: #64748B; } .box { border: 1px solid #E2E8F0; border-radius: 8px; padding: 8px 10px; margin-bottom: 6px; }
  .foot { margin-top: 20px; color: #64748B; font-size: 9px; border-top: 1px solid #E2E8F0; padding-top: 6px; }
  .print { margin: 12px 0; } @media print { .print { display: none; } }
</style></head><body>
<?php if (!class_exists('Dompdf\\Dompdf')): ?><div class="print"><button onclick="window.print()">Imprimer ou enregistrer en PDF</button></div><?php endif; ?>
<div class="head">
  <h1>GlucoGen, rapport <?= $isPatient ? 'revu par votre médecin' : 'd’analyse expérimentale' ?></h1>
  <p><?= e($p['first_name'] . ' ' . $p['last_name']) ?>, <?= e($p['code']) ?>. Référence <?= e($r['analysis_uid']) ?>, analyse du <?= e(fr_short_date($r['analysed_at'], true)) ?>.</p>
</div>
<div class="warn"><strong>Prototype académique.</strong> Résultat issu d’un modèle expérimental entraîné sur des données synthétiques. Il ne constitue ni un diagnostic ni une prescription.</div>

<?php if ($isPatient): ?>
  <h2>Message de votre médecin</h2>
  <p style="white-space:pre-line"><?= e($r['patient_summary'] ?: ($r['interpretation'] ?: 'Votre médecin n’a pas ajouté de commentaire écrit.')) ?></p>
<?php else: ?>
  <h2>Résultat</h2>
  <table>
    <tr><th>Classification expérimentale</th><td><span class="badge"><?= e($r['prediction_label']) ?></span></td></tr>
    <tr><th>Probabilité du modèle</th><td><?= number_format((float) $r['probability'] * 100, 1, ',', ' ') ?> %</td></tr>
    <tr><th>Modèle</th><td><?= e($r['model_name']) ?>, version <?= e($r['version']) ?></td></tr>
    <tr><th>Algorithme</th><td><?= e($r['algorithm']) ?></td></tr>
    <tr><th>Jeu de données</th><td><?= e($r['dataset_status']) ?></td></tr>
    <tr><th>Statut de validation</th><td><?= e($statusLabel) ?><?= $r['reviewed_at'] ? ', le ' . e(fr_short_date($r['reviewed_at'])) : '' ?></td></tr>
  </table>
  <h2>Variables d’entrée</h2>
  <table><?php foreach ($features as $k => $v): ?><tr><th><?= e(AnalysisService::featureLabel($k)) ?></th><td><?= e(is_float($v) ? num($v) : (string) $v) ?></td></tr><?php endforeach; ?></table>
  <h2>Contributions SHAP (classe prédite)</h2>
  <table><?php foreach ($contrib as $c): $w = (int) round(abs((float) $c['contribution']) / $max * 180); ?>
    <tr><th><?= e(AnalysisService::featureLabel($c['feature'])) ?></th><td><div class="bar <?= (float) $c['contribution'] >= 0 ? 'pos' : 'neg' ?>" style="width:<?= max(2, $w) ?>px"></div></td><td style="width:60px"><?= number_format((float) $c['contribution'], 3, ',', ' ') ?></td></tr>
  <?php endforeach; ?></table>
  <p class="muted">Les contributions décrivent le comportement du modèle et ne prouvent pas une causalité biologique.</p>
  <h2>Interprétation du médecin</h2>
  <p style="white-space:pre-line"><?= e($r['interpretation'] ?: 'Non rédigée.') ?></p>
  <?php if ($r['physician_notes']): ?><h2>Notes internes</h2><p style="white-space:pre-line"><?= e($r['physician_notes']) ?></p><?php endif; ?>
  <h2>Limites</h2>
  <?php foreach (array_filter(explode("\n", (string) $r['limitations'])) as $l): ?><div>• <?= e($l) ?></div><?php endforeach; ?>
<?php endif; ?>

<?php if ($recos): ?><h2>Recommandations du médecin</h2><?php foreach ($recos as $c): ?><div class="box"><?= e($c['content']) ?></div><?php endforeach; endif; ?>
<div class="foot">Revu par Dr <?= e(($r['d_first'] ?? '') . ' ' . ($r['d_last'] ?? '')) ?>. Document généré le <?= e(fr_short_date(date('Y-m-d H:i:s'), true)) ?> par GlucoGen. Ce prototype ne revendique aucune conformité réglementaire.</div>
</body></html>
<?php
$html = (string) ob_get_clean();
log_activity('rapport_revue', 'report', $id, ['export' => 'pdf', 'patient_id' => (int) $r['patient_id']]);

if (class_exists('Dompdf\\Dompdf')) {
    $opts = new Dompdf\Options();
    $opts->set('isRemoteEnabled', false);
    $opts->set('defaultFont', 'DejaVu Sans');
    $opts->setChroot(GG_ROOT);
    $pdf = new Dompdf\Dompdf($opts);
    $pdf->loadHtml($html, 'UTF-8');
    $pdf->setPaper('A4');
    $pdf->render();
    $pdf->stream('GlucoGen-' . $r['analysis_uid'] . '.pdf', ['Attachment' => false]);
    exit;
}
echo $html;
