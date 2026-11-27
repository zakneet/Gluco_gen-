<?php
declare(strict_types=1);
require dirname(__DIR__) . '/includes/app.php';

use GlucoGen\Services\AiClient;
use GlucoGen\Services\Auth;
use GlucoGen\Services\DatasetImporter;
use GlucoGen\Services\Database;

$u = Auth::require('admin');

if (is_post()) {
    verify_csrf();
    $seed = input_int('seed', 42);
    $n = input_int('patients', 24);
    $rows = input_int('rows', 3000);
    if ($seed > 10000000 || $n < 4 || $n > 200 || $rows < 500 || $rows > 50000) {
        flash('error', 'Paramètres hors limites (patients 4 à 200, lignes 500 à 50 000).');
        redirect('admin/dataset.php');
    }
    $res = AiClient::request('POST', '/dataset/generate', ['seed' => $seed, 'patients' => $n, 'rows' => $rows], 120);
    if (!$res['ok']) {
        flash('error', 'Génération impossible : ' . $res['error']);
        redirect('admin/dataset.php');
    }
    $summary = DatasetImporter::import($res['data']['bundle'], $u['id']);
    log_activity('dataset_genere', 'dataset_run', null, ['seed' => $seed, 'patients' => $n, 'lignes' => $rows]);
    $msg = 'Jeu synthétique généré (seed ' . $seed . ') : ' . $summary['crees'] . ' profils créés, ' . $summary['comptes_demo'] . ' compte(s) démo enrichi(s), ' . $summary['supprimes'] . ' ancien(s) profil(s) remplacé(s).';
    if (input('retrain') === '1') {
        $t = AiClient::request('POST', '/train', [], 300);
        if ($t['ok']) {
            $m = $t['data']['model'];
            log_activity('modele_entraine', 'ai_model', null, ['version' => $m['version'], 'accuracy' => $m['metrics']['accuracy']]);
            $msg .= ' Modèle réentraîné : ' . $m['version'] . ', exactitude ' . number_format($m['metrics']['accuracy'] * 100, 1, ',', ' ') . ' %.';
        } else {
            flash('warning', 'Réentraînement échoué : ' . $t['error']);
        }
    }
    flash('success', $msg);
    redirect('admin/dataset.php');
}

$runs = Database::all('SELECT r.*, u.first_name, u.last_name FROM dataset_runs r LEFT JOIN users u ON u.id = r.created_by ORDER BY r.id DESC LIMIT 20');
$last = $runs[0] ?? null;
$dist = $last ? (json_decode((string) $last['summary_json'], true)['entrainement']['class_distribution'] ?? []) : [];
$scen = Database::all('SELECT synthetic_scenario AS s, COUNT(*) AS n FROM patients WHERE is_synthetic = 1 GROUP BY synthetic_scenario');
$counts = [
    'Profils synthétiques' => (int) Database::value('SELECT COUNT(*) FROM patients WHERE is_synthetic = 1'),
    'Séquences synthétiques' => (int) Database::value('SELECT COUNT(*) FROM patient_sequences WHERE is_synthetic = 1'),
    'Variants simulés' => (int) Database::value('SELECT COUNT(*) FROM sequence_variants WHERE is_synthetic = 1'),
    'Mesures synthétiques' => (int) Database::value("SELECT COUNT(*) FROM medical_measurements WHERE source = 'synthetique'"),
];
$health = AiClient::health();

app_start($u, 'Données synthétiques', 'dataset', 'Générateur reproductible');
?>
<div class="gg-page-head"><div><h1>Données synthétiques</h1><p>Le générateur Python produit des patients, mesures, séquences, variants et étiquettes de scénario entièrement simulés. Une même graine produit toujours le même jeu de données.</p></div></div>
<div class="row g-3 mb-3">
  <?php foreach ($counts as $l => $v): ?><div class="col-6 col-xl-3"><div class="gg-card tight"><div class="gg-stat-value"><?= $v ?></div><div class="gg-stat-label"><?= e($l) ?></div></div></div><?php endforeach; ?>
</div>
<div class="row g-3">
  <div class="col-xl-5"><div class="gg-card h-100">
    <h2>Générer un jeu de données</h2>
    <?php if (!$health['ok']): ?><div class="gg-disclaimer mb-3"><?= icon('triangle-alert') ?><span><?= e($health['error']) ?></span></div><?php endif; ?>
    <div class="gg-disclaimer info mb-3"><?= icon('info') ?><span>La régénération remplace les profils synthétiques (sans compte) et les données synthétiques des comptes de démonstration. Les données saisies par de vrais utilisateurs ne sont jamais supprimées.</span></div>
    <form method="post" class="row g-3" data-confirm="Régénérer les données synthétiques ? Les profils synthétiques actuels, leurs analyses et rendez-vous seront remplacés.">
      <?= csrf_field() ?>
      <div class="col-4"><label class="form-label" for="seed">Graine</label><input class="form-control" type="number" id="seed" name="seed" min="0" value="<?= (int) ($last['seed'] ?? 42) ?>"></div>
      <div class="col-4"><label class="form-label" for="pt">Patients</label><input class="form-control" type="number" id="pt" name="patients" min="4" max="200" value="24"></div>
      <div class="col-4"><label class="form-label" for="rw">Lignes d’entraînement</label><input class="form-control" type="number" id="rw" name="rows" min="500" max="50000" step="500" value="3000"></div>
      <div class="col-12 form-check ms-2"><input class="form-check-input" type="checkbox" name="retrain" value="1" id="rt" checked><label class="form-check-label" for="rt">Réentraîner le modèle sur le nouveau jeu</label></div>
      <div class="col-12"><button class="btn btn-gg-primary w-100" <?= $health['ok'] ? '' : 'disabled' ?>><?= icon('database-zap') ?>Générer et importer</button></div>
    </form>
    <hr>
    <h3>Hypothèses du générateur</h3>
    <ul class="small mb-0">
      <li>Références de 600 pb aléatoires (graine fixe), sans lien avec les séquences génomiques réelles.</li>
      <li>Une position par gène représente un variant documenté (rsID) à titre d’illustration.</li>
      <li>Génotypes tirés selon une loi binomiale avec des fréquences illustratives.</li>
      <li>Un score latent inventé combine âge, IMC et génotypes ; les mesures et l’étiquette de scénario en dérivent avec du bruit.</li>
      <li>Les étiquettes « profil A, B, C » sont des classes de simulation, jamais des diagnostics.</li>
    </ul>
  </div></div>
  <div class="col-xl-7"><div class="gg-card mb-3">
    <div class="gg-card-head"><h2>Dernier jeu d’entraînement</h2><span class="sub"><?= $last ? 'Seed ' . (int) $last['seed'] . ', ' . (int) $last['training_rows'] . ' lignes' : 'Aucun' ?></span></div>
    <div class="row g-3"><div class="col-md-6"><div class="gg-chart-box sm"><canvas id="distChart"></canvas></div><p class="small text-muted text-center mt-1">Répartition des classes simulées</p></div>
    <div class="col-md-6"><div class="gg-chart-box sm"><canvas id="scenChart"></canvas></div><p class="small text-muted text-center mt-1">Scénarios des profils de l’application</p></div></div>
  </div>
  <div class="gg-card">
    <h2>Historique des générations</h2>
    <?php if (!$runs): echo empty_state('database', 'Aucune génération', 'Lancez une première génération.'); else: ?>
    <div class="gg-table-wrap"><table class="gg-table"><thead><tr><th>Date</th><th>Graine</th><th>Patients</th><th>Lignes</th><th>Par</th></tr></thead><tbody>
      <?php foreach ($runs as $r): ?><tr><td><?= e(fr_short_date($r['created_at'], true)) ?></td><td class="gg-mono"><?= (int) $r['seed'] ?></td><td><?= (int) $r['app_patients'] ?></td><td><?= (int) $r['training_rows'] ?></td><td><?= $r['first_name'] ? e($r['first_name'] . ' ' . $r['last_name']) : 'Installation' ?></td></tr><?php endforeach; ?>
    </tbody></table></div><?php endif; ?>
  </div></div>
</div>
<?php app_end($u, ['<script>document.addEventListener("DOMContentLoaded",()=>{
new Chart(document.getElementById("distChart"),{type:"doughnut",data:{labels:["Profil A","Profil B","Profil C"],datasets:[{data:' . json_encode([(int) ($dist['profil_a'] ?? 0), (int) ($dist['profil_b'] ?? 0), (int) ($dist['profil_c'] ?? 0)]) . ',backgroundColor:["#0D9488","#2563EB","#D97706"],borderWidth:0}]},options:{maintainAspectRatio:false,cutout:"66%",plugins:{legend:{position:"bottom"}}}});
new Chart(document.getElementById("scenChart"),{type:"doughnut",data:{labels:' . json_encode(array_map(fn($s) => $s['s'] === 'sans_variant_simule' ? 'Sans variant simulé' : 'Variants simulés', $scen)) . ',datasets:[{data:' . json_encode(array_map(fn($s) => (int) $s['n'], $scen)) . ',backgroundColor:["#0B1F33","#14B8A6"],borderWidth:0}]},options:{maintainAspectRatio:false,cutout:"66%",plugins:{legend:{position:"bottom"}}}});});</script>']);
