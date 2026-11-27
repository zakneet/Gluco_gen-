<?php
declare(strict_types=1);
require dirname(__DIR__) . '/includes/app.php';

use GlucoGen\Services\Auth;
use GlucoGen\Services\Database;

$u = Auth::require('doctor');
$rows = Database::all(
    "SELECT r.*, a.analysis_uid, a.prediction_label, a.prediction_class, a.probability, a.created_at AS analysed_at, p.first_name, p.last_name, p.code, p.is_synthetic, p.id AS pid
     FROM reports r JOIN ai_analysis a ON a.id = r.analysis_id JOIN patients p ON p.id = r.patient_id
     JOIN doctor_patient_assignments da ON da.patient_id = p.id AND da.doctor_id = ?
     ORDER BY FIELD(r.status, 'genere','en_revue','revise','rejete'), a.created_at DESC", [$u['doctor_id']]);
$count = array_count_values(array_column($rows, 'status'));
app_start($u, 'Rapports IA', 'reports', 'Revue et validation');
?>
<div class="gg-page-head"><div><h1>Rapports IA</h1><p>Chaque rapport expérimental doit être revu, approuvé ou rejeté avant tout partage avec le patient.</p></div></div>
<div class="row g-3 mb-3">
  <?php foreach (['genere' => ['Générés', 'blue', 'sparkles'], 'en_revue' => ['En revue', 'amber', 'eye'], 'revise' => ['Révisés', 'teal', 'check'], 'rejete' => ['Rejetés', 'rose', 'x']] as $k => [$l, $t, $ic]): ?>
    <div class="col-6 col-xl-3"><div class="gg-card tight"><div class="gg-stat"><span class="gg-stat-icon tone-<?= $t ?>"><?= icon($ic) ?></span><div><div class="gg-stat-value"><?= (int) ($count[$k] ?? 0) ?></div><div class="gg-stat-label"><?= $l ?></div></div></div></div></div>
  <?php endforeach; ?>
</div>
<div class="gg-card">
  <div class="gg-toolbar">
    <div class="gg-search"><?= icon('search') ?><input class="form-control" placeholder="Patient, identifiant d’analyse…" data-filter-table="repTable" aria-label="Rechercher"></div>
    <select class="form-select" style="max-width:200px" data-filter-for="repTable" data-filter-key="status" aria-label="Statut"><option value="">Tous les statuts</option><option value="genere">Généré</option><option value="en_revue">En revue</option><option value="revise">Révisé</option><option value="rejete">Rejeté</option></select>
  </div>
  <?php if (!$rows): echo empty_state('file-chart-column', 'Aucun rapport', 'Lancez une analyse IA depuis le dossier d’un patient.', 'Mes patients', 'doctor/patients.php');
  else: ?>
  <div class="gg-table-wrap"><table class="gg-table" id="repTable"><thead><tr><th>Patient</th><th>Analyse</th><th>Classification expérimentale</th><th>Probabilité</th><th>Statut</th><th>Partage</th><th></th></tr></thead><tbody>
    <?php foreach ($rows as $r): ?>
      <tr data-status="<?= e($r['status']) ?>">
        <td><div class="gg-person"><span class="gg-avatar"><?= e(initials($r['first_name'], $r['last_name'])) ?></span><div><a class="row-link" href="<?= e(url('doctor/patient.php?id=' . $r['pid'])) ?>"><?= e($r['first_name'] . ' ' . $r['last_name']) ?></a><small class="gg-mono"><?= e($r['code']) ?></small></div></div></td>
        <td class="small"><span class="gg-mono"><?= e($r['analysis_uid']) ?></span><br><span class="text-muted"><?= e(fr_short_date($r['analysed_at'], true)) ?></span></td>
        <td><span class="gg-badge gg-badge-exp"><?= e($r['prediction_label']) ?></span></td>
        <td><?= number_format((float) $r['probability'] * 100, 0) ?> %</td>
        <td><?= status_badge('report_status', $r['status']) ?></td>
        <td><?= $r['shared_with_patient'] ? '<span class="gg-badge gg-badge-teal">Partagé</span>' : '<span class="gg-badge gg-badge-slate">Non</span>' ?></td>
        <td class="text-end"><a class="btn btn-sm <?= in_array($r['status'], ['genere', 'en_revue'], true) ? 'btn-gg-primary' : 'btn-gg-ghost' ?>" href="<?= e(url('doctor/report.php?id=' . $r['id'])) ?>"><?= in_array($r['status'], ['genere', 'en_revue'], true) ? 'Revoir' : 'Ouvrir' ?></a></td>
      </tr>
    <?php endforeach; ?></tbody></table><div class="gg-empty gg-filter-empty" style="display:none"><p>Aucun rapport ne correspond.</p></div></div>
  <?php endif; ?>
</div>
<?php app_end($u);
