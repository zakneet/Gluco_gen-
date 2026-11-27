<?php
declare(strict_types=1);
require dirname(__DIR__) . '/includes/app.php';
require dirname(__DIR__) . '/includes/genomics_view.php';
require dirname(__DIR__) . '/includes/report_view.php';

use GlucoGen\Services\Access;
use GlucoGen\Services\AnalysisService;
use GlucoGen\Services\Auth;
use GlucoGen\Services\Database;
use GlucoGen\Services\Notifier;
use GlucoGen\Services\RecommendationService;

$u = Auth::require('doctor');
$id = input_int('id');
$r = Database::one(
    'SELECT r.*, a.analysis_uid, a.prediction_class, a.prediction_label, a.probability, a.probabilities_json, a.input_features_json, a.sequence_ids_json,
            a.limitations, a.dataset_status, a.created_at AS analysed_at, m.name AS model_name, m.version, m.algorithm, m.metrics_json
     FROM reports r JOIN ai_analysis a ON a.id = r.analysis_id LEFT JOIN ai_models m ON m.id = a.model_id WHERE r.id = ?', [$id]);
if (!$r) abort_not_found();
$p = Access::requirePatient($u, (int) $r['patient_id']);
$self = 'doctor/report.php?id=' . $id;

if (is_post()) {
    verify_csrf();
    $action = (string) input('action');
    $save = static function () use ($id) {
        Database::exec('UPDATE reports SET physician_notes = ?, interpretation = ?, patient_summary = ? WHERE id = ?', [
            mb_substr((string) input('physician_notes', ''), 0, 8000) ?: null,
            mb_substr((string) input('interpretation', ''), 0, 8000) ?: null,
            mb_substr((string) input('patient_summary', ''), 0, 4000) ?: null, $id]);
    };
    switch ($action) {
        case 'save_review':
            $save();
            if ($r['status'] === 'genere') Database::exec("UPDATE reports SET status = 'en_revue' WHERE id = ?", [$id]);
            log_activity('rapport_revue', 'report', $id, ['patient_id' => (int) $r['patient_id']]);
            flash('success', 'Revue enregistrée.');
            break;
        case 'approve':
            $save();
            if (trim((string) input('interpretation', '')) === '') {
                flash('error', 'Rédigez votre interprétation avant d’approuver le rapport.');
                break;
            }
            Database::exec("UPDATE reports SET status = 'revise', reviewed_at = NOW() WHERE id = ?", [$id]);
            log_activity('rapport_approuve', 'report', $id, ['patient_id' => (int) $r['patient_id']]);
            flash('success', 'Rapport approuvé. Vous pouvez maintenant le partager avec le patient.');
            break;
        case 'reject':
            $save();
            Database::exec("UPDATE reports SET status = 'rejete', shared_with_patient = 0, reviewed_at = NOW() WHERE id = ?", [$id]);
            log_activity('rapport_rejete', 'report', $id, ['patient_id' => (int) $r['patient_id']]);
            flash('success', 'Rapport rejeté. Il ne sera pas visible par le patient.');
            break;
        case 'share':
            if ($r['status'] !== 'revise') {
                flash('error', 'Seul un rapport approuvé peut être partagé.');
                break;
            }
            Database::exec('UPDATE reports SET shared_with_patient = 1, shared_at = NOW() WHERE id = ?', [$id]);
            log_activity('rapport_partage', 'report', $id, ['patient_id' => (int) $r['patient_id']]);
            if ($p['user_id']) {
                Notifier::notify((int) $p['user_id'], 'rapport', 'Un rapport revu par votre médecin est disponible', 'Rapport du ' . fr_short_date(date('Y-m-d')) . '.',
                    'patient/report.php?id=' . $id, 'rapport_partage', ['doctor' => $u['first_name'] . ' ' . $u['last_name']]);
                flash('success', 'Rapport partagé. Le patient a été notifié.');
            } else {
                flash('info', 'Rapport marqué comme partagé. Ce profil synthétique n’a pas de compte patient à notifier.');
            }
            break;
        case 'unshare':
            Database::exec('UPDATE reports SET shared_with_patient = 0 WHERE id = ?', [$id]);
            log_activity('rapport_partage', 'report', $id, ['retire' => true, 'patient_id' => (int) $r['patient_id']]);
            flash('success', 'Le rapport n’est plus visible par le patient.');
            break;
        case 'reanalyze':
            Database::exec('UPDATE reports SET reanalysis_requested = 1 WHERE id = ?', [$id]);
            log_activity('reanalyse_demandee', 'report', $id, ['patient_id' => (int) $r['patient_id']]);
            $res = AnalysisService::run($u, (int) $r['patient_id']);
            if ($res['ok']) {
                flash('success', 'Nouvelle analyse générée.');
                redirect('doctor/report.php?id=' . $res['report_id']);
            }
            flash('error', $res['error']);
            break;
        case 'reco_add':
            $content = trim(mb_substr((string) input('content', ''), 0, 2000));
            if (mb_strlen($content) >= 5) {
                RecommendationService::create($u, (int) $r['patient_id'], (string) input('category', 'suivi'), $content, $id, input('share') === '1');
                flash('success', 'Recommandation ajoutée.');
            } else {
                flash('error', 'La recommandation est trop courte.');
            }
            break;
        case 'reco_act':
            $err = RecommendationService::act($u, input_int('reco_id'), (string) input('do'), (string) input('content', ''));
            flash($err ? 'error' : 'success', $err ?? 'Recommandation mise à jour.');
            break;
    }
    redirect($self);
}

$features = json_decode((string) $r['input_features_json'], true) ?: [];
$probs = json_decode((string) $r['probabilities_json'], true) ?: [];
$metrics = json_decode((string) $r['metrics_json'], true) ?: [];
$seqIds = array_map('intval', json_decode((string) $r['sequence_ids_json'], true) ?: []);
$allSeq = sequences_for((int) $r['patient_id']);
$usedSeq = array_values(array_filter($allSeq, fn($s) => in_array((int) $s['id'], $seqIds, true)));
$genes = $usedSeq ? Database::all('SELECT DISTINCT g.* FROM genes g JOIN patient_sequences s ON s.gene_id = g.id WHERE s.id IN (' . implode(',', $seqIds) . ')') : [];
$variants = $usedSeq ? Database::all(
    'SELECT sv.*, s.identifier, g.symbol, gv.rsid FROM sequence_variants sv JOIN patient_sequences s ON s.id = sv.sequence_id LEFT JOIN genes g ON g.id = s.gene_id
     LEFT JOIN genetic_variants gv ON gv.id = sv.variant_id WHERE sv.sequence_id IN (' . implode(',', $seqIds) . ') ORDER BY g.symbol, sv.position') : [];
$refs = $genes ? Database::all('SELECT * FROM scientific_references WHERE gene_id IN (' . implode(',', array_map(fn($g) => (int) $g['id'], $genes)) . ") AND verification = 'reference_publiee' ORDER BY pub_year") : [];
$imp = explanations_for((int) $r['analysis_id'], 'importance_modele');
$perm = [];
foreach (explanations_for((int) $r['analysis_id'], 'permutation') as $x) $perm[$x['feature']] = (float) $x['contribution'];
$impData = ['labels' => array_map(fn($x) => AnalysisService::featureLabel($x['feature']), $imp), 'model' => array_map(fn($x) => (float) $x['contribution'], $imp), 'perm' => array_map(fn($x) => $perm[$x['feature']] ?? 0, $imp)];
$probData = ['labels' => ['Profil A', 'Profil B', 'Profil C'], 'values' => [(float) ($probs['profil_a'] ?? 0), (float) ($probs['profil_b'] ?? 0), (float) ($probs['profil_c'] ?? 0)]];
$recos = Database::all('SELECT * FROM recommendations WHERE report_id = ? ORDER BY created_at', [$id]);
$hasPdf = class_exists('Dompdf\\Dompdf');

app_start($u, 'Rapport IA', 'reports', $p['first_name'] . ' ' . $p['last_name'] . ', ' . $r['analysis_uid']);
?>
<div class="gg-page-head">
  <div>
    <div class="d-flex gap-2 align-items-center flex-wrap mb-1"><?= status_badge('report_status', $r['status']) ?><span class="gg-badge gg-badge-exp">Expérimental</span><?= $r['shared_with_patient'] ? '<span class="gg-badge gg-badge-teal">Partagé avec le patient</span>' : '' ?><?= synthetic_badge((bool) $p['is_synthetic']) ?></div>
    <h1>Rapport d’analyse <?= e($r['analysis_uid']) ?></h1>
    <p><a href="<?= e(url('doctor/patient.php?id=' . $p['id'])) ?>"><?= e($p['first_name'] . ' ' . $p['last_name']) ?></a>, <span class="gg-mono"><?= e($p['code']) ?></span>. Analyse du <?= e(fr_date($r['analysed_at'], true)) ?>.</p>
  </div>
  <div class="d-flex gap-2 flex-wrap no-print">
    <a class="btn btn-gg-ghost" href="<?= e(url('reports/pdf.php?id=' . $id)) ?>" target="_blank" rel="noopener"><?= icon('file-down') ?><?= $hasPdf ? 'Télécharger le PDF' : 'Version imprimable' ?></a>
    <form method="post" data-confirm="Lancer une nouvelle analyse avec les données actuelles du patient ?"><?= csrf_field() ?><input type="hidden" name="action" value="reanalyze"><button class="btn btn-gg-ghost"><?= icon('refresh-cw') ?>Nouvelle analyse</button></form>
  </div>
</div>

<div class="gg-disclaimer mb-3"><?= icon('flask-conical') ?><span><strong>Données synthétiques et modèle expérimental.</strong> Ce rapport est produit par un modèle entraîné exclusivement sur des données simulées. La classification décrit un scénario de simulation : elle ne constitue ni un diagnostic, ni une décision thérapeutique.</span></div>

<div class="row g-3">
  <div class="col-xl-8">
    <div class="gg-card mb-3">
      <div class="gg-card-head"><h2>Résultat expérimental</h2><span class="sub"><?= e($r['dataset_status']) ?></span></div>
      <div class="row g-3 align-items-center">
        <div class="col-md-4"><div class="gg-chart-box sm"><canvas data-probs="<?= e(json_encode($probData)) ?>" aria-label="Probabilités par classe"></canvas></div></div>
        <div class="col-md-8">
          <div class="small text-muted">Classification expérimentale</div>
          <div class="h4 mb-1" style="font-family:var(--gg-display)"><?= e($r['prediction_label']) ?></div>
          <div class="mb-3">Probabilité du modèle : <strong><?= number_format((float) $r['probability'] * 100, 1, ',', ' ') ?> %</strong></div>
          <dl class="gg-kv">
            <dt>Modèle</dt><dd><?= e($r['model_name']) ?></dd>
            <dt>Version</dt><dd class="gg-mono"><?= e($r['version']) ?></dd>
            <dt>Algorithme</dt><dd><?= e($r['algorithm']) ?></dd>
            <?php if (!empty($metrics['rf'])): ?><dt>Performance (test synthétique)</dt><dd>Exactitude <?= num($metrics['rf']['accuracy'] * 100) ?> %, F1 macro <?= num($metrics['rf']['f1_macro'] * 100) ?> %<?php if (!empty($metrics['baseline'])): ?><small class="d-block text-muted">Référence régression logistique : exactitude <?= num($metrics['baseline']['accuracy'] * 100) ?> %</small><?php endif; ?></dd><?php endif; ?>
          </dl>
        </div>
      </div>
    </div>

    <div class="gg-card mb-3">
      <div class="gg-card-head"><div><h2>Explicabilité de cette prédiction</h2><span class="sub">Contributions SHAP par variable (TreeExplainer)</span></div></div>
      <?= shap_canvas((int) $r['analysis_id'], 11, '340px') ?>
    </div>

    <div class="gg-card mb-3">
      <div class="gg-card-head"><div><h2>Importance globale des variables</h2><span class="sub">Propre au modèle, identique pour tous les patients</span></div></div>
      <div class="gg-chart-box" style="height:360px"><canvas data-imp="<?= e(json_encode($impData)) ?>" aria-label="Importance globale"></canvas></div>
      <p class="small text-muted mt-2 mb-0">L’importance par impureté et l’importance par permutation mesurent la dépendance du modèle à chaque variable. Une variable importante est corrélée à la classe simulée dans les données d’entraînement ; cela ne prouve aucune causalité biologique.</p>
    </div>

    <div class="gg-card mb-3">
      <h2>Variables d’entrée</h2>
      <div class="row g-3">
        <?php foreach (['metabolique' => 'Variables métaboliques', 'genetique' => 'Variables génétiques (dérivées des séquences)'] as $grp => $title): ?>
        <div class="col-md-6"><h3><?= e($title) ?></h3><dl class="gg-kv">
          <?php foreach (AnalysisService::FEATURES as $k => [$lbl, $unit, $g]): if ($g !== $grp) continue; ?>
            <dt><?= e($lbl) ?></dt><dd><?= e(isset($features[$k]) ? (is_float($features[$k]) ? num($features[$k]) : (string) $features[$k]) : 'n.d.') ?> <?= e($unit) ?></dd>
          <?php endforeach; ?></dl></div>
        <?php endforeach; ?>
      </div>
    </div>

    <div class="gg-card mb-3">
      <div class="gg-card-head"><div><h2>Séquences et variants étudiés</h2><span class="sub">Basculez entre la séquence et le jumeau numérique sans quitter le rapport</span></div></div>
      <?php if ($genes): ?><div class="d-flex gap-1 flex-wrap mb-3"><?php foreach ($genes as $g): ?><span class="gg-badge gg-badge-teal"><?= e($g['symbol']) ?></span><?php endforeach; ?></div><?php endif; ?>
      <?php if ($variants): ?>
      <div class="gg-table-wrap mb-3"><table class="gg-table"><thead><tr><th>Gène</th><th>Séquence</th><th>Position</th><th>Changement</th><th>rsID associé</th><th>Statut</th></tr></thead><tbody>
        <?php foreach ($variants as $v): ?><tr><td><?= e($v['symbol']) ?></td><td class="gg-mono small"><?= e($v['identifier']) ?></td><td><?= (int) $v['position'] ?></td><td><span class="nt-<?= e($v['ref_nt']) ?>"><?= e($v['ref_nt']) ?></span> vers <span class="nt-<?= e($v['alt_nt']) ?>"><?= e($v['alt_nt']) ?></span></td><td class="gg-mono small"><?= e($v['rsid'] ?? 'aucun') ?></td><td><?= synthetic_badge((bool) $v['is_synthetic']) ?: '<span class="gg-badge gg-badge-blue">Observé</span>' ?></td></tr><?php endforeach; ?>
      </tbody></table></div>
      <?php endif; ?>
      <?= genomic_explorer($usedSeq ?: $allSeq, null, 'rpgeno') ?>
    </div>

    <div class="gg-card mb-3">
      <h2>Références scientifiques</h2>
      <?php if (!$refs): ?><p class="text-muted mb-0">Aucune référence associée aux gènes étudiés.</p><?php endif; ?>
      <?php foreach ($refs as $ref): ?><div class="mb-2"><a href="<?= e($ref['url']) ?>" target="_blank" rel="noopener noreferrer" class="fw-semibold"><?= e($ref['title']) ?></a><div class="small text-muted"><?= e($ref['authors']) ?> <?= e($ref['journal']) ?>, <?= (int) $ref['pub_year'] ?>, doi:<?= e($ref['doi']) ?></div></div><?php endforeach; ?>
      <p class="small text-muted mb-0 mt-2">Ces publications documentent des associations en population. Elles ne valident pas le modèle et ne s’appliquent pas directement aux séquences simulées.</p>
    </div>

    <div class="gg-card">
      <h2>Limites</h2>
      <ul class="mb-0"><?php foreach (array_filter(explode("\n", (string) $r['limitations'])) as $l): ?><li><?= e($l) ?></li><?php endforeach; ?></ul>
    </div>
  </div>

  <div class="col-xl-4">
    <div class="gg-card mb-3" style="position:sticky;top:84px">
      <h2>Revue du médecin</h2>
      <form method="post" class="row g-2">
        <?= csrf_field() ?>
        <div class="col-12"><label class="form-label" for="interp">Interprétation clinique</label><textarea class="form-control" id="interp" name="interpretation" rows="5" placeholder="Votre lecture du résultat, dans le contexte clinique du patient."><?= e($r['interpretation']) ?></textarea></div>
        <div class="col-12"><label class="form-label" for="psum">Message pour le patient</label><textarea class="form-control" id="psum" name="patient_summary" rows="4" placeholder="Texte simple visible par le patient si le rapport est partagé."><?= e($r['patient_summary']) ?></textarea></div>
        <div class="col-12"><label class="form-label" for="pnotes">Notes internes</label><textarea class="form-control" id="pnotes" name="physician_notes" rows="3" placeholder="Non visibles par le patient."><?= e($r['physician_notes']) ?></textarea></div>
        <div class="col-12 d-grid gap-2">
          <button class="btn btn-gg-ghost" name="action" value="save_review"><?= icon('save') ?>Enregistrer la revue</button>
          <?php if ($r['status'] !== 'revise'): ?><button class="btn btn-gg-primary" name="action" value="approve"><?= icon('check') ?>Approuver le rapport</button><?php endif; ?>
          <?php if ($r['status'] !== 'rejete'): ?><button class="btn btn-gg-danger" name="action" value="reject" data-confirm="Rejeter ce rapport ? Il ne pourra pas être partagé."><?= icon('x') ?>Rejeter</button><?php endif; ?>
        </div>
      </form>
      <hr>
      <?php if ($r['status'] === 'revise' && !$r['shared_with_patient']): ?>
        <form method="post" data-confirm="Partager ce rapport revu avec le patient ? Il verra votre message et votre interprétation, sans les détails techniques."><?= csrf_field() ?><input type="hidden" name="action" value="share"><button class="btn btn-gg-blue w-100"><?= icon('send') ?>Partager avec le patient</button></form>
      <?php elseif ($r['shared_with_patient']): ?>
        <p class="small mb-2">Partagé le <?= e(fr_short_date($r['shared_at'], true)) ?>.</p>
        <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="unshare"><button class="btn btn-gg-ghost w-100"><?= icon('eye-off') ?>Retirer le partage</button></form>
      <?php else: ?>
        <p class="small text-muted mb-0">Le partage avec le patient est possible après approbation.</p>
      <?php endif; ?>
      <?php if ($r['reanalysis_requested']): ?><p class="small text-muted mt-2 mb-0">Une nouvelle analyse a été demandée à partir de ce rapport.</p><?php endif; ?>
    </div>
  </div>

  <div class="col-12">
    <div class="row g-3">
      <div class="col-xl-8"><div class="gg-card"><h2>Recommandations liées au rapport</h2><?= recommendations_list($recos, $self) ?></div></div>
      <div class="col-xl-4"><div class="gg-card"><h3>Ajouter une recommandation</h3><?= recommendation_form($self, $id) ?></div></div>
    </div>
  </div>
</div>
<?php app_end($u, [report_chart_scripts(), genomic_explorer_script()]);
