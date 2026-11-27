<?php
declare(strict_types=1);
require dirname(__DIR__) . '/includes/app.php';

use GlucoGen\Services\Access;
use GlucoGen\Services\Auth;
use GlucoGen\Services\Database;
use GlucoGen\Services\Notifier;

$u = Auth::require('patient');
$pid = (int) $u['patient_id'];
Access::requirePatient($u, $pid);
$errors = [];

if (is_post()) {
    verify_csrf();
    if (input('action') === 'add_measure') {
        [$data, $errors] = validate_measurement($_POST);
        if (!$errors) {
            $id = Database::insert('medical_measurements', $data + ['patient_id' => $pid, 'source' => 'patient', 'submitted_by' => $u['id'], 'review_status' => 'non_verifie']);
            log_activity('mesure_ajoutee', 'medical_measurement', $id, ['patient_id' => $pid]);
            if ($doc = Access::doctorForPatient($pid)) {
                Notifier::notify((int) $doc['user_id'], 'donnees', 'Nouvelle mesure de ' . $u['first_name'] . ' ' . $u['last_name'],
                    'Mesure saisie par le patient, en attente de vérification.', 'doctor/patient.php?id=' . $pid . '#mesures');
            }
            flash('success', 'Mesure enregistrée. Elle sera vérifiée par votre médecin.');
            redirect('patient/measurements.php');
        }
        foreach ($errors as $m) flash('error', $m);
    }
}
$rows = measurements_for($pid);
$series = chart_series(array_slice($rows, 0, 30));

app_start($u, 'Mes mesures', 'measurements', 'Données médicales');
?>
<div class="gg-page-head">
  <div><h1>Mes mesures</h1><p>Vos valeurs sont marquées « non vérifiées » jusqu’à leur revue par votre médecin. Elles ne sont pas considérées comme des données médicales validées.</p></div>
</div>
<div class="row g-3">
  <div class="col-xl-5">
    <div class="gg-card h-100">
      <div class="gg-card-head"><h2>Ajouter une mesure</h2><span class="gg-badge gg-badge-amber">Saisie patient</span></div>
      <?= measurement_form(url('patient/measurements.php'), null, $errors) ?>
    </div>
  </div>
  <div class="col-xl-7">
    <div class="gg-card h-100">
      <div class="gg-card-head">
        <div><h2>Tendances</h2><span class="sub">30 dernières mesures</span></div>
        <div class="gg-tabs mb-0" style="padding:4px">
          <button class="active" data-chart-mode="trend" data-mode="glucose">Glycémie et HbA1c</button>
          <button data-chart-mode="trend" data-mode="bp">Tension et IMC</button>
        </div>
      </div>
      <?php if ($series['labels']): ?><div class="gg-chart-box"><canvas id="trend"></canvas></div><?php else: echo empty_state('activity', 'Aucune donnée', 'Les courbes apparaîtront après votre première mesure.'); endif; ?>
    </div>
  </div>
  <div class="col-12">
    <div class="gg-card">
      <div class="gg-card-head"><h2>Historique</h2><span class="sub"><?= count($rows) ?> mesure(s)</span></div>
      <div class="gg-toolbar">
        <div class="gg-search"><?= icon('search') ?><input class="form-control" placeholder="Rechercher dans l’historique" data-filter-table="measTable" aria-label="Filtrer"></div>
        <select class="form-select" style="max-width:220px" data-filter-for="measTable" data-filter-key="source" aria-label="Filtrer par source">
          <option value="">Toutes les sources</option><option value="patient">Saisie patient</option><option value="medecin">Saisie médecin</option><option value="synthetique">Donnée synthétique</option>
        </select>
      </div>
      <?= measurements_table($rows, false) ?>
    </div>
  </div>
</div>
<?php
app_end($u, [measurement_chart_script('trend', $series)]);
