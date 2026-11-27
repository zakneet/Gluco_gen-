<?php
declare(strict_types=1);

use GlucoGen\Services\AnalysisService;
use GlucoGen\Services\Database;
use GlucoGen\Services\RecommendationService;

/** Report and recommendation view fragments shared by the clinical workspace and the report page. */

function explanations_for(int $analysisId, string $method): array
{
    return Database::all('SELECT feature, feature_value, contribution FROM ai_explanations WHERE analysis_id = ? AND method = ? ORDER BY ABS(contribution) DESC', [$analysisId, $method]);
}

function shap_canvas(int $analysisId, int $limit = 11, string $height = ''): string
{
    $rows = explanations_for($analysisId, 'shap');
    $method = 'shap';
    if (!$rows) {
        $rows = explanations_for($analysisId, 'importance_modele');
        $method = 'importance_modele';
    }
    $rows = array_slice($rows, 0, $limit);
    $data = [
        'labels' => array_map(fn($r) => AnalysisService::featureLabel($r['feature']), $rows),
        'values' => array_map(fn($r) => round((float) $r['contribution'], 4), $rows),
        'raw' => array_map(fn($r) => $r['feature_value'] !== null ? (float) $r['feature_value'] : null, $rows),
        'signed' => $method === 'shap',
    ];
    return '<div class="gg-chart-box' . ($height ? '' : ' sm') . '"' . ($height ? ' style="height:' . e($height) . '"' : '') . '><canvas data-shap="' . e(json_encode($data)) . '" aria-label="Contributions des variables"></canvas></div>'
        . '<p class="small text-muted mt-2 mb-0">' . ($method === 'shap'
            ? 'Valeurs SHAP pour la classe prédite : une barre positive pousse le modèle vers cette classe, une barre négative l’en éloigne. Elles décrivent le modèle, pas une causalité biologique.'
            : 'SHAP indisponible : importance globale des variables du modèle (méthode de repli).') . '</p>';
}

function intelligence_panel(array $a, string $self): string
{
    $probs = json_decode((string) $a['probabilities_json'], true) ?: [];
    $features = json_decode((string) $a['input_features_json'], true) ?: [];
    $steps = ['genere' => 1, 'en_revue' => 2, 'revise' => 3, 'rejete' => 3];
    $st = $steps[$a['report_status']] ?? 1;
    $pct = (int) round((float) $a['probability'] * 100);
    $classLetter = strtoupper(substr($a['prediction_class'], -1));
    $nAi = (int) Database::value("SELECT COUNT(*) FROM recommendations WHERE report_id = ? AND origin = 'ia' AND status = 'proposee'", [$a['report_id']]);
    $interp = Database::value('SELECT interpretation FROM reports WHERE id = ?', [$a['report_id']]);
    ob_start(); ?>
<div class="gg-card gg-panel-dark h-100" style="border-radius:24px">
  <div class="d-flex justify-content-between flex-wrap gap-2 mb-3">
    <div><h2 class="mb-0">Intelligence médicale</h2><span class="small" style="color:#9FB3C8">Analyse <?= e($a['analysis_uid']) ?>, <?= e(fr_short_date($a['created_at'], true)) ?>, modèle <?= e($a['version'] ?? 'n.d.') ?></span></div>
    <div class="d-flex gap-1 align-items-start flex-wrap"><span class="gg-badge gg-badge-exp">Expérimental, non clinique</span><?= status_badge('report_status', $a['report_status']) ?></div>
  </div>
  <div class="row g-3">
    <div class="col-md-5">
      <div class="d-flex gap-3 align-items-center">
        <div class="gg-result-ring" style="--p:<?= $pct ?>"><div><b><?= e($classLetter) ?></b><small><?= $pct ?> %</small></div></div>
        <div>
          <div class="small" style="color:#9FB3C8">Résultat expérimental</div>
          <div class="fw-semibold" style="color:#fff"><?= e($a['prediction_label']) ?></div>
          <div class="small mt-1" style="color:#9FB3C8">Probabilité estimée par le modèle pour cette classe simulée. Ce n’est pas un diagnostic.</div>
        </div>
      </div>
      <div class="mt-3">
        <?php foreach (['profil_a' => 'Profil A', 'profil_b' => 'Profil B', 'profil_c' => 'Profil C'] as $k => $lbl): $v = (float) ($probs[$k] ?? 0); ?>
          <div class="d-flex align-items-center gap-2 small mb-1"><span style="width:64px"><?= $lbl ?></span><div class="flex-grow-1" style="height:8px;border-radius:9px;background:rgba(255,255,255,.1)"><div style="height:100%;width:<?= round($v * 100) ?>%;border-radius:9px;background:<?= $k === $a['prediction_class'] ? 'var(--gg-teal-2)' : '#5C7894' ?>"></div></div><span style="width:38px;text-align:right"><?= round($v * 100) ?> %</span></div>
        <?php endforeach; ?>
      </div>
      <div class="gg-step mt-3">
        <span class="<?= $st > 1 ? 'done' : 'now' ?>">Généré</span><span class="<?= $st > 2 ? 'done' : ($st === 2 ? 'now' : '') ?>">En revue</span><span class="<?= $st === 3 ? ($a['report_status'] === 'rejete' ? 'now' : 'done') : '' ?>"><?= $a['report_status'] === 'rejete' ? 'Rejeté' : 'Révisé' ?></span>
      </div>
    </div>
    <div class="col-md-7">
      <div class="small mb-1" style="color:#9FB3C8">Principales contributions (explicabilité)</div>
      <div style="background:#fff;border-radius:16px;padding:12px"><?= shap_canvas((int) $a['id'], 7) ?></div>
    </div>
  </div>
  <div class="row g-2 mt-2">
    <div class="col-sm-6"><div style="background:rgba(255,255,255,.06);border-radius:14px;padding:12px">
      <div class="small" style="color:#9FB3C8">Variables génétiques (simulées)</div>
      <?php foreach (['tcf7l2_rs7903146', 'pparg_rs1801282', 'kcnj11_rs5219', 'slc30a8_rs13266634', 'n_other_variants'] as $k): ?><div class="d-flex justify-content-between small"><span><?= e(AnalysisService::featureLabel($k)) ?></span><b style="color:#fff"><?= e((string) ($features[$k] ?? 'n.d.')) ?></b></div><?php endforeach; ?>
    </div></div>
    <div class="col-sm-6"><div style="background:rgba(255,255,255,.06);border-radius:14px;padding:12px">
      <div class="small" style="color:#9FB3C8">Interprétation du médecin</div>
      <div class="small" style="color:#fff;white-space:pre-line"><?= $interp ? e(mb_strimwidth($interp, 0, 260, '…')) : 'Pas encore rédigée.' ?></div>
      <div class="small mt-2" style="color:#9FB3C8"><?= $nAi ?> suggestion(s) IA à revoir</div>
    </div></div>
  </div>
  <div class="d-flex gap-2 mt-3 flex-wrap">
    <a class="btn btn-gg-primary" href="<?= e(url('doctor/report.php?id=' . $a['report_id'])) ?>"><?= icon('file-check-2') ?>Revoir le rapport complet</a>
    <button class="btn btn-gg-light" data-goto-tab="genomique"><?= icon('rotate-3d') ?>Séquence et jumeau numérique</button>
  </div>
</div>
<?php
    return (string) ob_get_clean();
}

function report_chart_scripts(): string
{
    return <<<'HTML'
<script>document.addEventListener("DOMContentLoaded",()=>{
document.querySelectorAll("canvas[data-shap]").forEach(c=>{const d=JSON.parse(c.dataset.shap);
new Chart(c,{type:"bar",data:{labels:d.labels,datasets:[{data:d.values,backgroundColor:d.values.map(v=>v>=0?"#0D9488":"#2563EB"),borderRadius:6,barThickness:14}]},
options:{indexAxis:"y",maintainAspectRatio:false,plugins:{legend:{display:false},tooltip:{callbacks:{label:(ctx)=>(d.signed?"Contribution ":"Importance ")+ctx.raw.toLocaleString("fr-FR")+(d.raw[ctx.dataIndex]!==null?", valeur "+d.raw[ctx.dataIndex].toLocaleString("fr-FR"):"")}}},
scales:{x:{grid:{color:"#EEF2F6"}},y:{grid:{display:false},ticks:{color:"#334155"}}}}});});
document.querySelectorAll("canvas[data-imp]").forEach(c=>{const d=JSON.parse(c.dataset.imp);
new Chart(c,{type:"bar",data:{labels:d.labels,datasets:[{label:"Importance du modèle (impureté)",data:d.model,backgroundColor:"#0B1F33",borderRadius:5},{label:"Importance par permutation",data:d.perm,backgroundColor:"#14B8A6",borderRadius:5}]},
options:{indexAxis:"y",maintainAspectRatio:false,plugins:{legend:{position:"bottom"}},scales:{y:{grid:{display:false}}}}});});
document.querySelectorAll("canvas[data-probs]").forEach(c=>{const d=JSON.parse(c.dataset.probs);
new Chart(c,{type:"doughnut",data:{labels:d.labels,datasets:[{data:d.values,backgroundColor:["#0D9488","#2563EB","#D97706"],borderWidth:0}]},options:{maintainAspectRatio:false,cutout:"70%",plugins:{legend:{position:"bottom"}}}});});
document.querySelectorAll("[data-goto-tab]").forEach(b=>{if(b.dataset.bound)return;b.dataset.bound=1;b.addEventListener("click",()=>document.querySelector(`[data-gg-tabs] [data-tab="${b.dataset.gotoTab}"]`)?.click());});
});</script>
HTML;
}

function recommendations_list(array $recos, string $action): string
{
    $ai = array_filter($recos, fn($r) => $r['origin'] === 'ia');
    $doc = array_filter($recos, fn($r) => $r['origin'] === 'medecin');
    $btn = static function (array $r, string $do, string $label, string $cls, string $ic) use ($action): string {
        return '<form method="post" action="' . e(url($action)) . '" class="d-inline">' . csrf_field()
            . '<input type="hidden" name="action" value="reco_act"><input type="hidden" name="reco_id" value="' . (int) $r['id'] . '"><input type="hidden" name="do" value="' . $do . '">'
            . '<button class="btn btn-sm ' . $cls . '">' . icon($ic) . e($label) . '</button></form>';
    };
    $item = static function (array $r) use ($btn, $action): string {
        $isAi = $r['origin'] === 'ia';
        $h = '<div class="gg-reco ' . ($isAi ? 'ai' : '') . ' mb-2" style="flex-direction:column;gap:6px">'
            . '<div class="d-flex justify-content-between gap-2 flex-wrap"><span class="d-flex gap-1 flex-wrap">'
            . ($isAi ? '<span class="gg-badge gg-badge-exp">' . icon('sparkles') . 'Suggestion informative IA</span>' : '<span class="gg-badge gg-badge-teal">' . icon('stethoscope') . 'Médecin</span>')
            . '<span class="gg-badge gg-badge-slate">' . e(RecommendationService::categoryLabel($r['category'])) . '</span>'
            . ($r['is_shared'] ? '<span class="gg-badge gg-badge-blue">Partagée avec le patient</span>' : '') . '</span>'
            . status_badge('reco_status', $r['status']) . '</div>'
            . '<div>' . e($r['content']) . '</div><div class="d-flex gap-1 flex-wrap align-items-center">';
        if (in_array($r['status'], ['proposee', 'approuvee'], true)) {
            if ($r['status'] === 'proposee') $h .= $btn($r, 'approve', 'Approuver', 'btn-gg-ghost', 'check');
            if (!$r['is_shared']) $h .= $btn($r, 'share', 'Partager', 'btn-gg-primary', 'send');
            else $h .= $btn($r, 'unshare', 'Retirer le partage', 'btn-gg-ghost', 'eye-off');
            if ($r['status'] === 'proposee') $h .= $btn($r, 'reject', 'Rejeter', 'btn-gg-danger', 'x');
            if ($r['status'] === 'approuvee') $h .= $btn($r, 'complete', 'Complétée', 'btn-gg-ghost', 'check-check');
            $h .= '<details class="d-inline-block"><summary class="btn btn-sm btn-gg-ghost">' . icon('pencil') . 'Modifier</summary>'
                . '<form method="post" action="' . e(url($action)) . '" class="mt-2" style="min-width:280px">' . csrf_field()
                . '<input type="hidden" name="action" value="reco_act"><input type="hidden" name="reco_id" value="' . (int) $r['id'] . '"><input type="hidden" name="do" value="edit">'
                . '<textarea class="form-control mb-2" name="content" rows="3" aria-label="Texte de la recommandation">' . e($r['content']) . '</textarea>'
                . '<button class="btn btn-sm btn-gg-primary">Enregistrer</button></form></details>';
        }
        if (in_array($r['status'], ['completee', 'rejetee', 'approuvee'], true)) $h .= $btn($r, 'archive', 'Archiver', 'btn-gg-ghost', 'archive');
        return $h . '</div></div>';
    };
    ob_start(); ?>
<h3 class="mt-2">Suggestions informatives de l’IA <span class="text-muted small fw-normal">(règles explicites et résultats du modèle, jamais de traitement)</span></h3>
<?php $active = array_filter($ai, fn($r) => $r['status'] !== 'archivee');
echo $active ? implode('', array_map($item, $active)) : '<p class="text-muted small">Aucune suggestion IA en attente.</p>'; ?>
<h3 class="mt-4">Recommandations du médecin</h3>
<?php $activeDoc = array_filter($doc, fn($r) => $r['status'] !== 'archivee');
echo $activeDoc ? implode('', array_map($item, $activeDoc)) : '<p class="text-muted small">Aucune recommandation rédigée.</p>';
$arch = array_filter($recos, fn($r) => $r['status'] === 'archivee');
if ($arch): ?><details class="mt-2"><summary class="small">Archives (<?= count($arch) ?>)</summary><?= implode('', array_map(fn($r) => '<div class="small text-muted py-1">' . e($r['content']) . '</div>', $arch)) ?></details><?php endif;
    return (string) ob_get_clean();
}

function recommendation_form(string $action, ?int $reportId = null): string
{
    ob_start(); ?>
<form method="post" action="<?= e(url($action)) ?>" class="row g-2">
  <?= csrf_field() ?><input type="hidden" name="action" value="reco_add"><?php if ($reportId): ?><input type="hidden" name="report_id" value="<?= $reportId ?>"><?php endif; ?>
  <div class="col-12"><label class="form-label" for="rc-cat">Catégorie</label><select class="form-select" id="rc-cat" name="category">
    <?php foreach (['suivi', 'mesures', 'hygiene_de_vie', 'examens', 'consultation'] as $c): ?><option value="<?= $c ?>"><?= e(RecommendationService::categoryLabel($c)) ?></option><?php endforeach; ?></select></div>
  <div class="col-12"><label class="form-label" for="rc-content">Recommandation</label><textarea class="form-control" id="rc-content" name="content" rows="4" required placeholder="ex. Mesurer la glycémie à jeun trois fois par semaine pendant un mois."></textarea></div>
  <div class="col-12 form-check ms-1"><input class="form-check-input" type="checkbox" name="share" value="1" id="rc-share"><label class="form-check-label small" for="rc-share">Partager immédiatement avec le patient</label></div>
  <div class="col-12"><button class="btn btn-gg-primary w-100"><?= icon('plus') ?>Ajouter</button></div>
</form>
<?php
    return (string) ob_get_clean();
}
