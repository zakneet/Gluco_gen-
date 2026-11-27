<?php
declare(strict_types=1);
require dirname(__DIR__) . '/includes/app.php';
require dirname(__DIR__) . '/includes/genomics_view.php';
require dirname(__DIR__) . '/includes/report_view.php';

use GlucoGen\Services\Access;
use GlucoGen\Services\ActivityLog;
use GlucoGen\Services\AnalysisService;
use GlucoGen\Services\Auth;
use GlucoGen\Services\Database;
use GlucoGen\Services\RecommendationService;

$u = Auth::require('doctor');
$pid = input_int('id');
$p = Access::requirePatient($u, $pid);
$self = 'doctor/patient.php?id=' . $pid;

if (is_post()) {
    verify_csrf();
    $action = (string) input('action');
    $hash = '';
    switch ($action) {
        case 'add_measure':
            [$data, $errors] = validate_measurement($_POST);
            if ($errors) {
                foreach ($errors as $m) flash('error', $m);
            } else {
                $id = Database::insert('medical_measurements', $data + ['patient_id' => $pid, 'source' => 'medecin', 'submitted_by' => $u['id'],
                    'review_status' => 'verifie', 'reviewed_by' => $u['id'], 'reviewed_at' => date('Y-m-d H:i:s')]);
                log_activity('mesure_ajoutee', 'medical_measurement', $id, ['patient_id' => $pid, 'par' => 'medecin']);
                flash('success', 'Mesure ajoutée au dossier.');
            }
            $hash = '#mesures';
            break;
        case 'review_measure':
            $decision = input('decision') === 'verifie' ? 'verifie' : 'a_controler';
            $n = Database::exec('UPDATE medical_measurements SET review_status = ?, reviewed_by = ?, reviewed_at = NOW(), review_note = ? WHERE id = ? AND patient_id = ?',
                [$decision, $u['id'], $decision === 'a_controler' ? 'Valeur à contrôler' : null, input_int('measure_id'), $pid]);
            if ($n) {
                log_activity('mesure_revue', 'medical_measurement', input_int('measure_id'), ['patient_id' => $pid, 'decision' => $decision]);
                flash('success', $decision === 'verifie' ? 'Mesure validée.' : 'Mesure marquée à contrôler.');
            }
            $hash = '#mesures';
            break;
        case 'add_record':
            $type = in_array(input('record_type'), ['antecedent', 'note', 'consultation', 'traitement_declare'], true) ? (string) input('record_type') : 'note';
            $title = mb_substr(trim((string) input('title', '')), 0, 190);
            $content = trim(mb_substr((string) input('content', ''), 0, 8000));
            if ($title === '' || $content === '') {
                flash('error', 'Titre et contenu sont requis.');
            } else {
                $id = Database::insert('medical_records', ['patient_id' => $pid, 'doctor_id' => $u['doctor_id'], 'record_type' => $type, 'title' => $title, 'content' => $content, 'created_by' => $u['id']]);
                log_activity('note_clinique', 'medical_record', $id, ['patient_id' => $pid, 'type' => $type]);
                flash('success', 'Entrée ajoutée au dossier.');
            }
            $hash = '#notes';
            break;
        case 'run_analysis':
            $res = AnalysisService::run($u, $pid);
            if ($res['ok']) {
                flash('success', 'Analyse expérimentale terminée. Le rapport est prêt pour votre revue.');
                redirect('doctor/report.php?id=' . $res['report_id']);
            }
            flash('error', $res['error']);
            $hash = '#ia';
            break;
        case 'reco_add':
            $content = trim(mb_substr((string) input('content', ''), 0, 2000));
            if (mb_strlen($content) < 5) {
                flash('error', 'La recommandation est trop courte.');
            } else {
                RecommendationService::create($u, $pid, (string) input('category', 'suivi'), $content, input_int('report_id') ?: null, input('share') === '1');
                flash('success', input('share') === '1' ? 'Recommandation créée et partagée avec le patient.' : 'Recommandation créée.');
            }
            $hash = '#recommandations';
            break;
        case 'reco_act':
            $err = RecommendationService::act($u, input_int('reco_id'), (string) input('do'), (string) input('content', ''));
            flash($err ? 'error' : 'success', $err ?? 'Recommandation mise à jour.');
            $hash = '#recommandations';
            break;
    }
    redirect($self . $hash);
}

$doctor = Access::doctorForPatient($pid);
$rows = measurements_for($pid);
$series = chart_series(array_slice($rows, 0, 30));
$sequences = sequences_for($pid);
$records = Database::all('SELECT r.*, u.first_name, u.last_name FROM medical_records r LEFT JOIN users u ON u.id = r.created_by WHERE r.patient_id = ? ORDER BY r.created_at DESC', [$pid]);
$analyses = Database::all(
    'SELECT a.*, r.id AS report_id, r.status AS report_status, r.shared_with_patient, m.version FROM ai_analysis a JOIN reports r ON r.analysis_id = a.id
     LEFT JOIN ai_models m ON m.id = a.model_id WHERE a.patient_id = ? ORDER BY a.created_at DESC', [$pid]);
$latest = $analyses[0] ?? null;
$recos = Database::all('SELECT * FROM recommendations WHERE patient_id = ? ORDER BY FIELD(status, "proposee","approuvee","completee","rejetee","archivee"), created_at DESC', [$pid]);
$appts = appointments_query('a.patient_id = ?', [$pid], 'a.starts_at DESC', 50);
$knownVariants = Database::all(
    'SELECT gv.rsid, gv.label, g.symbol, sv.zygosity, sv.is_synthetic FROM sequence_variants sv JOIN patient_sequences s ON s.id = sv.sequence_id
     JOIN genetic_variants gv ON gv.id = sv.variant_id JOIN genes g ON g.id = gv.gene_id WHERE s.patient_id = ?', [$pid]);
$otherVariants = (int) Database::value('SELECT COUNT(*) FROM sequence_variants sv JOIN patient_sequences s ON s.id = sv.sequence_id WHERE s.patient_id = ? AND sv.variant_id IS NULL', [$pid]);
$like1 = '%"patient_id":' . $pid . ',%';
$like2 = '%"patient_id":' . $pid . '}%';
$logs = Database::all(
    "SELECT l.*, u.first_name, u.last_name, u.role FROM activity_logs l LEFT JOIN users u ON u.id = l.user_id
     WHERE (l.entity_type = 'patient' AND l.entity_id = ?) OR l.metadata LIKE ? OR l.metadata LIKE ? ORDER BY l.created_at DESC LIMIT 60", [$pid, $like1, $like2]);
[$featPreview, $featWarnings, $featErrors] = AnalysisService::buildFeatures($pid);
$toReview = count(array_filter($rows, fn($m) => $m['review_status'] === 'non_verifie' && $m['source'] === 'patient'));
$age = age_from($p['birth_date']);
$lastGlu = latest_measure($pid, 'glucose_mgdl');
$lastA1c = latest_measure($pid, 'hba1c');
$lastBmi = latest_measure($pid, 'bmi');

app_start($u, $p['first_name'] . ' ' . $p['last_name'], 'patients', 'Espace clinique, ' . $p['code']);
?>
<div class="gg-card gg-panel-dark mb-3" style="border-radius:26px">
  <div class="d-flex flex-wrap gap-3 align-items-center">
    <span class="gg-avatar lg"><?= e(initials($p['first_name'], $p['last_name'])) ?></span>
    <div class="flex-grow-1">
      <div class="d-flex gap-2 align-items-center flex-wrap"><h1 class="mb-0" style="color:#fff"><?= e($p['first_name'] . ' ' . $p['last_name']) ?></h1><?= synthetic_badge((bool) $p['is_synthetic']) ?></div>
      <div style="color:#9FB3C8"><span class="gg-mono"><?= e($p['code']) ?></span>, <?= $age !== null ? $age . ' ans' : 'âge inconnu' ?>, <?= e(mb_strtolower(label('sex', $p['sex']) ?: 'sexe non précisé')) ?><?= $p['synthetic_scenario'] ? ', scénario ' . e(str_replace('_', ' ', $p['synthetic_scenario'])) : '' ?></div>
    </div>
    <div class="d-flex gap-4 flex-wrap">
      <div><div class="gg-stat-value" style="color:#fff;font-size:1.5rem"><?= $lastGlu ? num($lastGlu['v'], 0) : 'n.d.' ?></div><div class="small">Glycémie mg/dL</div></div>
      <div><div class="gg-stat-value" style="color:#fff;font-size:1.5rem"><?= $lastA1c ? num($lastA1c['v']) : 'n.d.' ?></div><div class="small">HbA1c %</div></div>
      <div><div class="gg-stat-value" style="color:#fff;font-size:1.5rem"><?= $lastBmi ? num($lastBmi['v']) : 'n.d.' ?></div><div class="small">IMC</div></div>
      <div><div class="gg-stat-value" style="color:#fff;font-size:1.5rem"><?= count($sequences) ?></div><div class="small">Séquences</div></div>
    </div>
    <div class="d-flex gap-2 flex-wrap">
      <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="run_analysis"><button class="btn btn-gg-primary" <?= $featErrors ? 'disabled title="' . e(implode(' ', $featErrors)) . '"' : '' ?>><?= icon('brain-circuit') ?>Lancer une analyse IA</button></form>
      <a class="btn btn-gg-light" href="<?= e(url('doctor/appointments.php?patient=' . $pid . '#nouveau')) ?>"><?= icon('calendar-plus') ?>Rendez-vous</a>
    </div>
  </div>
</div>

<div class="gg-tabs" data-gg-tabs="ws" role="tablist">
  <button data-tab="synthese" class="active"><?= icon('layout-panel-left') ?>Synthèse</button>
  <button data-tab="mesures"><?= icon('activity') ?>Mesures<?= $toReview ? ' <span class="gg-badge gg-badge-amber">' . $toReview . '</span>' : '' ?></button>
  <button data-tab="genomique"><?= icon('dna') ?>Génomique</button>
  <button data-tab="ia"><?= icon('brain-circuit') ?>Analyses IA</button>
  <button data-tab="recommandations"><?= icon('clipboard-check') ?>Recommandations</button>
  <button data-tab="notes"><?= icon('notebook-pen') ?>Notes et antécédents</button>
  <button data-tab="rendezvous"><?= icon('calendar-days') ?>Rendez-vous</button>
  <button data-tab="activite"><?= icon('history') ?>Activité</button>
</div>

<!-- Synthesis: medical intelligence panel -->
<div class="gg-tab-pane active" data-pane-group="ws" data-pane="synthese">
  <div class="row g-3">
    <div class="col-xl-8">
      <?php if ($latest): ?>
        <?= intelligence_panel($latest, $self) ?>
      <?php else: ?>
        <div class="gg-card h-100">
          <h2>Intelligence médicale</h2>
          <?= empty_state('brain-circuit', 'Aucune analyse expérimentale', $featErrors ? 'Données manquantes : ' . implode(' ', $featErrors) : 'Les données nécessaires sont disponibles. Lancez une analyse pour obtenir une classification expérimentale expliquée.') ?>
        </div>
      <?php endif; ?>
    </div>
    <div class="col-xl-4">
      <div class="gg-card mb-3">
        <h3>Profil génétique</h3>
        <?php if ($knownVariants || $otherVariants): ?>
          <?php foreach ($knownVariants as $kv): ?>
            <div class="d-flex justify-content-between align-items-center py-1"><span><strong><?= e($kv['symbol']) ?></strong> <span class="gg-mono small"><?= e($kv['rsid']) ?></span></span><span class="d-flex gap-1"><?= $kv['zygosity'] !== 'non_determine' ? '<span class="gg-badge gg-badge-slate">' . e(label('zygosity', $kv['zygosity'])) . '</span>' : '' ?><?= synthetic_badge((bool) $kv['is_synthetic']) ?></span></div>
          <?php endforeach; ?>
          <div class="small text-muted mt-2"><?= $otherVariants ?> autre(s) variation(s) sans annotation.</div>
        <?php else: ?><p class="text-muted small mb-0">Aucun variant enregistré sur les séquences de ce patient.</p><?php endif; ?>
        <button class="btn btn-sm btn-gg-ghost mt-3" data-goto-tab="genomique"><?= icon('rotate-3d') ?>Séquences et jumeau numérique</button>
      </div>
      <div class="gg-card mb-3">
        <h3>Données pour le modèle</h3>
        <dl class="gg-kv">
          <?php foreach ($featPreview as $k => $v): ?><dt><?= e(AnalysisService::featureLabel($k)) ?></dt><dd><?= $v === null ? '<span class="gg-badge gg-badge-rose">manquant</span>' : e(is_float($v) ? num($v) : (string) $v) ?></dd><?php endforeach; ?>
        </dl>
        <?php foreach ($featWarnings as $w): ?><div class="small text-muted mt-2"><?= icon('info') ?> <?= e($w) ?></div><?php endforeach; ?>
      </div>
      <div class="gg-card">
        <h3>Suivi</h3>
        <dl class="gg-kv">
          <dt>Médecin référent</dt><dd>Dr <?= e($doctor['first_name'] . ' ' . $doctor['last_name']) ?></dd>
          <dt>Contact</dt><dd><?= e($p['email'] ?: 'Non renseigné') ?><?= $p['phone'] ? '<br>' . e($p['phone']) : '' ?></dd>
          <dt>Mesures à vérifier</dt><dd><?= $toReview ?></dd>
          <dt>Recommandations IA à revoir</dt><dd><?= count(array_filter($recos, fn($r) => $r['origin'] === 'ia' && $r['status'] === 'proposee')) ?></dd>
          <dt>Prochain rendez-vous</dt><dd><?php $nx = array_values(array_filter(array_reverse($appts), fn($a) => strtotime($a['starts_at']) > time() && in_array($a['status'], ['confirme', 'en_attente', 'reporte'], true)))[0] ?? null; echo $nx ? e(fr_short_date($nx['starts_at'], true)) : 'Aucun'; ?></dd>
        </dl>
      </div>
    </div>
  </div>
</div>

<div class="gg-tab-pane" data-pane-group="ws" data-pane="mesures">
  <div class="row g-3">
    <div class="col-xl-7"><div class="gg-card h-100">
      <div class="gg-card-head"><h2>Tendances</h2>
        <div class="gg-tabs mb-0" style="padding:4px"><button class="active" data-chart-mode="trend" data-mode="glucose">Glycémie et HbA1c</button><button data-chart-mode="trend" data-mode="bp">Tension et IMC</button></div></div>
      <?php if ($series['labels']): ?><div class="gg-chart-box"><canvas id="trend"></canvas></div><?php else: echo empty_state('activity', 'Aucune mesure', 'Ajoutez une première mesure.'); endif; ?>
    </div></div>
    <div class="col-xl-5"><div class="gg-card h-100">
      <div class="gg-card-head"><h2>Ajouter une mesure</h2><span class="gg-badge gg-badge-teal">Saisie médecin, vérifiée</span></div>
      <?= measurement_form(url($self)) ?>
    </div></div>
    <div class="col-12"><div class="gg-card">
      <div class="gg-card-head"><h2>Historique et revue</h2><span class="sub">Les mesures saisies par le patient restent « non vérifiées » jusqu’à votre validation.</span></div>
      <div class="gg-toolbar">
        <div class="gg-search"><?= icon('search') ?><input class="form-control" placeholder="Filtrer" data-filter-table="measTable" aria-label="Filtrer les mesures"></div>
        <select class="form-select" style="max-width:220px" data-filter-for="measTable" data-filter-key="source" aria-label="Source"><option value="">Toutes les sources</option><option value="patient">Saisie patient</option><option value="medecin">Saisie médecin</option><option value="synthetique">Synthétique</option></select>
      </div>
      <?= measurements_table($rows, true, url($self)) ?>
    </div></div>
  </div>
</div>

<div class="gg-tab-pane" data-pane-group="ws" data-pane="genomique">
  <div class="gg-card">
    <div class="gg-card-head">
      <div><h2>Génomique</h2><span class="sub">Séquence, comparaison, variants, jumeau numérique et gène, sans quitter le dossier.</span></div>
      <div class="d-flex gap-2"><a class="btn btn-sm btn-gg-ghost" href="<?= e(url('genomic/explorer.php?patient=' . $pid)) ?>"><?= icon('maximize-2') ?>Plein écran</a><button class="btn btn-sm btn-gg-primary" data-bs-toggle="modal" data-bs-target="#seqModal"><?= icon('plus') ?>Ajouter une séquence</button></div>
    </div>
    <?= genomic_explorer($sequences, null, 'wsgeno') ?>
    <?php if ($sequences): ?>
    <details class="mt-3"><summary class="fw-semibold">Gérer les séquences (<?= count($sequences) ?>)</summary>
      <div class="gg-table-wrap mt-2"><table class="gg-table"><thead><tr><th>Identifiant</th><th>Gène</th><th>Origine</th><th>Longueur</th><th>GC</th><th>Variants</th><th></th></tr></thead><tbody>
      <?php foreach ($sequences as $s): ?>
        <tr><td class="gg-mono small"><?= e($s['identifier']) ?><small class="d-block text-muted" style="font-family:var(--gg-font)"><?= e($s['label']) ?></small></td><td><?= e($s['gene_symbol'] ?? 'n.d.') ?></td><td><?= e(label('seq_origin', $s['origin'])) ?> <?= synthetic_badge((bool) $s['is_synthetic']) ?></td><td><?= number_format((int) $s['seq_length'], 0, ',', ' ') ?> pb</td><td><?= num($s['gc_content']) ?> %</td><td><?= (int) $s['n_var'] ?></td>
          <td class="text-end"><form method="post" action="<?= e(url('genomic/sequence_save.php')) ?>" data-confirm="Supprimer définitivement cette séquence et ses variants ?"><?= csrf_field() ?><input type="hidden" name="mode" value="delete"><input type="hidden" name="patient_id" value="<?= $pid ?>"><input type="hidden" name="sequence_id" value="<?= (int) $s['id'] ?>"><input type="hidden" name="back" value="<?= e($self) ?>"><button class="btn btn-sm btn-gg-danger" aria-label="Supprimer"><?= icon('trash-2') ?></button></form></td></tr>
      <?php endforeach; ?></tbody></table></div>
    </details>
    <?php endif; ?>
  </div>
</div>

<div class="gg-tab-pane" data-pane-group="ws" data-pane="ia">
  <div class="gg-card">
    <div class="gg-card-head"><div><h2>Analyses IA expérimentales</h2><span class="sub">Random Forest entraîné sur données synthétiques. Résultats non cliniques, soumis à votre revue.</span></div>
      <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="run_analysis"><button class="btn btn-gg-primary" <?= $featErrors ? 'disabled' : '' ?>><?= icon('play') ?>Nouvelle analyse</button></form></div>
    <?php if ($featErrors): ?><div class="gg-disclaimer mb-3"><?= icon('triangle-alert') ?><span><?= e(implode(' ', $featErrors)) ?></span></div><?php endif; ?>
    <?php if (!$analyses): echo empty_state('brain-circuit', 'Aucune analyse', 'Lancez une première analyse pour générer un rapport.');
    else: ?>
    <div class="gg-table-wrap"><table class="gg-table"><thead><tr><th>Analyse</th><th>Date</th><th>Classification expérimentale</th><th>Probabilité</th><th>Modèle</th><th>Statut du rapport</th><th>Partage</th><th></th></tr></thead><tbody>
      <?php foreach ($analyses as $a): ?>
        <tr><td class="gg-mono small"><?= e($a['analysis_uid']) ?></td><td><?= e(fr_short_date($a['created_at'], true)) ?></td><td><span class="gg-badge gg-badge-exp"><?= e($a['prediction_label']) ?></span></td><td><?= number_format((float) $a['probability'] * 100, 0) ?> %</td><td class="gg-mono small"><?= e($a['version']) ?></td>
          <td><?= status_badge('report_status', $a['report_status']) ?></td><td><?= $a['shared_with_patient'] ? '<span class="gg-badge gg-badge-teal">Partagé</span>' : '<span class="gg-badge gg-badge-slate">Non partagé</span>' ?></td>
          <td class="text-end"><a class="btn btn-sm btn-gg-ghost" href="<?= e(url('doctor/report.php?id=' . $a['report_id'])) ?>">Ouvrir le rapport</a></td></tr>
      <?php endforeach; ?></tbody></table></div>
    <?php endif; ?>
  </div>
</div>

<div class="gg-tab-pane" data-pane-group="ws" data-pane="recommandations">
  <div class="row g-3">
    <div class="col-xl-8"><div class="gg-card"><h2>Recommandations</h2>
      <?= recommendations_list($recos, $self) ?>
    </div></div>
    <div class="col-xl-4"><div class="gg-card"><h3>Nouvelle recommandation</h3><?= recommendation_form($self) ?></div></div>
  </div>
</div>

<div class="gg-tab-pane" data-pane-group="ws" data-pane="notes">
  <div class="row g-3">
    <div class="col-xl-8"><div class="gg-card"><h2>Historique médical</h2>
      <?php if (!$records): echo empty_state('notebook-pen', 'Aucune entrée', 'Ajoutez antécédents, notes cliniques ou traitements déclarés.');
      else: foreach ($records as $r): ?>
        <div class="gg-reco mb-2" style="flex-direction:column;gap:4px">
          <div class="d-flex justify-content-between flex-wrap gap-2"><strong><?= e($r['title']) ?></strong><span class="d-flex gap-1"><span class="gg-badge gg-badge-blue"><?= e(label('record_type', $r['record_type'])) ?></span><span class="small text-muted"><?= e(fr_short_date($r['created_at'], true)) ?></span></span></div>
          <div style="white-space:pre-line" class="small"><?= e($r['content']) ?></div>
          <?php if ($r['first_name']): ?><div class="small text-muted"><?= e($r['first_name'] . ' ' . $r['last_name']) ?></div><?php endif; ?>
        </div>
      <?php endforeach; endif; ?>
    </div></div>
    <div class="col-xl-4"><div class="gg-card"><h3>Ajouter une entrée</h3>
      <form method="post" class="row g-2"><?= csrf_field() ?><input type="hidden" name="action" value="add_record">
        <div class="col-12"><label class="form-label" for="rt">Type</label><select class="form-select" id="rt" name="record_type"><option value="note">Note clinique</option><option value="antecedent">Antécédent</option><option value="traitement_declare">Traitement déclaré</option><option value="consultation">Compte rendu de consultation</option></select></div>
        <div class="col-12"><label class="form-label" for="rtitle">Titre</label><input class="form-control" id="rtitle" name="title" maxlength="190" required></div>
        <div class="col-12"><label class="form-label" for="rcontent">Contenu</label><textarea class="form-control" id="rcontent" name="content" rows="5" required></textarea></div>
        <div class="col-12"><button class="btn btn-gg-primary w-100"><?= icon('save') ?>Ajouter au dossier</button></div>
      </form></div></div>
  </div>
</div>

<div class="gg-tab-pane" data-pane-group="ws" data-pane="rendezvous">
  <div class="gg-card">
    <div class="gg-card-head"><h2>Rendez-vous et téléconsultations</h2><a class="btn btn-sm btn-gg-primary" href="<?= e(url('doctor/appointments.php?patient=' . $pid . '#nouveau')) ?>"><?= icon('calendar-plus') ?>Planifier</a></div>
    <?php if (!$appts): echo empty_state('calendar-days', 'Aucun rendez-vous', 'Planifiez un rendez-vous en présentiel ou en ligne.');
    else: ?><div class="gg-table-wrap"><table class="gg-table"><thead><tr><th>Date</th><th>Type</th><th>Motif</th><th>Statut</th><th>Compte rendu</th><th></th></tr></thead><tbody>
      <?php foreach ($appts as $a): ?><tr><td><?= e(fr_short_date($a['starts_at'], true)) ?></td><td><?= e(label('appt_type', $a['appt_type'])) ?><?= $a['meet_url'] ? ' ' . icon('video') : '' ?></td><td class="small"><?= e(mb_strimwidth($a['reason'], 0, 60, '…')) ?></td><td><?= status_badge('appt_status', $a['status']) ?></td><td class="small"><?= $a['summary'] ? e(mb_strimwidth($a['summary'], 0, 50, '…')) : '<span class="text-muted">n.d.</span>' ?></td><td class="text-end"><a class="btn btn-sm btn-gg-ghost" href="<?= e(url('telemedicine/consultation.php?id=' . $a['id'])) ?>">Gérer</a></td></tr><?php endforeach; ?>
    </tbody></table></div><?php endif; ?>
  </div>
</div>

<div class="gg-tab-pane" data-pane-group="ws" data-pane="activite">
  <div class="gg-card"><h2>Journal d’activité du dossier</h2>
    <?php if (!$logs): echo empty_state('history', 'Aucune activité', 'Les actions sur ce dossier sont journalisées ici.');
    else: ?><ul class="gg-list"><?php foreach ($logs as $l): ?>
      <li><span class="gg-stat-icon tone-navy" style="width:34px;height:34px"><?= icon('history') ?></span><div class="flex-grow-1"><div class="t"><?= e(ActivityLog::eventLabel($l['event_type'])) ?></div><div class="d"><?= $l['first_name'] ? e($l['first_name'] . ' ' . $l['last_name'] . ' (' . label('role', $l['role']) . ')') : 'Système' ?>, <?= e(fr_short_date($l['created_at'], true)) ?></div></div></li>
    <?php endforeach; ?></ul><?php endif; ?>
  </div>
</div>
<?php
echo sequence_modal($pid, $self);
app_end($u, [measurement_chart_script('trend', $series), genomic_explorer_script(), report_chart_scripts(), '<script>document.addEventListener("DOMContentLoaded",()=>{document.querySelectorAll("[data-goto-tab]").forEach(b=>b.addEventListener("click",()=>document.querySelector(`[data-gg-tabs="ws"] [data-tab="${b.dataset.gotoTab}"]`).click()));
const h=location.hash.replace("#","");if(["sequence","compare","variants","twin","gene"].includes(h)){document.querySelector(`[data-gg-tabs="ws"] [data-tab="genomique"]`).click();document.querySelector(`[data-gg-tabs="wsgeno"] [data-tab="${h}"]`)?.click();}});</script>']);
