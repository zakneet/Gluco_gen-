<?php
declare(strict_types=1);
require dirname(__DIR__) . '/includes/app.php';

use GlucoGen\Services\Auth;
use GlucoGen\Services\Database;

$u = Auth::require('doctor');
$rows = Database::all(
    "SELECT p.*, (SELECT glucose_mgdl FROM medical_measurements m WHERE m.patient_id = p.id AND glucose_mgdl IS NOT NULL ORDER BY measured_at DESC LIMIT 1) AS last_glu,
            (SELECT hba1c FROM medical_measurements m WHERE m.patient_id = p.id AND hba1c IS NOT NULL ORDER BY measured_at DESC LIMIT 1) AS last_a1c,
            (SELECT MAX(measured_at) FROM medical_measurements m WHERE m.patient_id = p.id) AS last_measure,
            (SELECT COUNT(*) FROM patient_sequences s WHERE s.patient_id = p.id) AS n_seq,
            (SELECT prediction_class FROM ai_analysis an WHERE an.patient_id = p.id ORDER BY an.id DESC LIMIT 1) AS last_class,
            (SELECT COUNT(*) FROM medical_measurements m WHERE m.patient_id = p.id AND m.review_status = 'non_verifie' AND m.source = 'patient') AS to_review,
            (SELECT MIN(starts_at) FROM appointments ap WHERE ap.patient_id = p.id AND ap.starts_at >= NOW() AND ap.status IN ('confirme','en_attente','reporte')) AS next_appt
     FROM patients p JOIN doctor_patient_assignments a ON a.patient_id = p.id WHERE a.doctor_id = ? ORDER BY p.is_synthetic, p.last_name",
    [$u['doctor_id']]
);
app_start($u, 'Mes patients', 'patients', count($rows) . ' patient(s) suivi(s)');
?>
<div class="gg-page-head">
  <div><h1>Mes patients</h1><p>Seuls les patients dont vous êtes le médecin référent sont listés. Les profils synthétiques sont générés pour la démonstration et clairement identifiés.</p></div>
</div>
<div class="gg-card">
  <div class="gg-toolbar">
    <div class="gg-search"><?= icon('search') ?><input class="form-control" placeholder="Nom, identifiant…" data-filter-table="patTable" aria-label="Rechercher un patient"></div>
    <select class="form-select" style="max-width:200px" data-filter-for="patTable" data-filter-key="kind" aria-label="Type de dossier"><option value="">Tous les dossiers</option><option value="reel">Comptes patients</option><option value="synth">Profils synthétiques</option></select>
    <select class="form-select" style="max-width:220px" data-filter-for="patTable" data-filter-key="class" aria-label="Profil IA"><option value="">Toutes les analyses</option><option value="profil_a">Profil simulé A</option><option value="profil_b">Profil simulé B</option><option value="profil_c">Profil simulé C</option><option value="none">Sans analyse</option></select>
    <select class="form-select" style="max-width:200px" data-filter-for="patTable" data-filter-key="review" aria-label="Mesures"><option value="">Toutes les mesures</option><option value="1">Mesures à vérifier</option></select>
  </div>
  <?php if (!$rows): echo empty_state('users-round', 'Aucun patient affecté', 'L’administrateur affecte les patients à leur médecin référent.');
  else: ?>
  <div class="gg-table-wrap"><table class="gg-table" id="patTable">
    <thead><tr><th>Patient</th><th>Âge</th><th>Glycémie</th><th>HbA1c</th><th>Séquences</th><th>Dernière analyse</th><th>Prochain RDV</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($rows as $p): ?>
      <tr data-kind="<?= $p['is_synthetic'] ? 'synth' : 'reel' ?>" data-class="<?= e($p['last_class'] ?? 'none') ?>" data-review="<?= $p['to_review'] ? '1' : '0' ?>">
        <td><div class="gg-person"><span class="gg-avatar"><?= e(initials($p['first_name'], $p['last_name'])) ?></span><div><a class="row-link" href="<?= e(url('doctor/patient.php?id=' . $p['id'])) ?>"><?= e($p['first_name'] . ' ' . $p['last_name']) ?></a><small class="gg-mono"><?= e($p['code']) ?></small></div></div></td>
        <td><?= ($a = age_from($p['birth_date'])) !== null ? $a . ' ans' : 'n.d.' ?></td>
        <td><?= $p['last_glu'] !== null ? num($p['last_glu'], 0) . ' <small class="text-muted">mg/dL</small>' : 'n.d.' ?></td>
        <td><?= $p['last_a1c'] !== null ? num($p['last_a1c']) . ' %' : 'n.d.' ?></td>
        <td><?= (int) $p['n_seq'] ?></td>
        <td><?= $p['last_class'] ? '<span class="gg-badge gg-badge-exp">' . e(strtoupper(substr($p['last_class'], -1))) . ' simulé</span>' : '<span class="text-muted small">Aucune</span>' ?></td>
        <td><?= $p['next_appt'] ? e(fr_short_date($p['next_appt'], true)) : '<span class="text-muted small">Aucun</span>' ?></td>
        <td class="text-end"><div class="d-flex gap-1 justify-content-end align-items-center"><?= synthetic_badge((bool) $p['is_synthetic']) ?><?= $p['to_review'] ? '<span class="gg-badge gg-badge-amber">' . (int) $p['to_review'] . ' à vérifier</span>' : '' ?><a class="btn btn-sm btn-gg-ghost" href="<?= e(url('doctor/patient.php?id=' . $p['id'])) ?>">Ouvrir</a></div></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table><div class="gg-empty gg-filter-empty" style="display:none"><p>Aucun patient ne correspond à ces critères.</p></div></div>
  <?php endif; ?>
</div>
<?php app_end($u);
