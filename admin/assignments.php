<?php
declare(strict_types=1);
require dirname(__DIR__) . '/includes/app.php';

use GlucoGen\Services\Auth;
use GlucoGen\Services\Database;
use GlucoGen\Services\Notifier;

/** One referring physician per patient (UNIQUE patient_id). Admin sees identity only, never clinical data. */
$u = Auth::require('admin');

if (is_post()) {
    verify_csrf();
    $pid = input_int('patient_id');
    $did = input_int('doctor_id');
    $patient = Database::one('SELECT id, user_id, first_name, last_name FROM patients WHERE id = ?', [$pid]);
    $doctor = Database::one("SELECT d.id, d.user_id, u.first_name, u.last_name FROM doctors d JOIN users u ON u.id = d.user_id WHERE d.id = ? AND u.status = 'active'", [$did]);
    if (!$patient || !$doctor) {
        flash('error', 'Patient ou médecin invalide.');
        redirect('admin/assignments.php');
    }
    $previous = Database::one('SELECT a.doctor_id, d.user_id FROM doctor_patient_assignments a JOIN doctors d ON d.id = a.doctor_id WHERE a.patient_id = ?', [$pid]);
    if ($previous && (int) $previous['doctor_id'] === $did) {
        flash('info', 'Ce médecin est déjà le référent de ce patient.');
        redirect('admin/assignments.php');
    }
    Database::exec('INSERT INTO doctor_patient_assignments (doctor_id, patient_id, assigned_by) VALUES (?, ?, ?)
                    ON DUPLICATE KEY UPDATE doctor_id = VALUES(doctor_id), assigned_by = VALUES(assigned_by), assigned_at = NOW()', [$did, $pid, $u['id']]);
    log_activity('affectation', 'patient', $pid, ['doctor_id' => $did, 'ancien' => $previous['doctor_id'] ?? null]);
    Notifier::notify((int) $doctor['user_id'], 'systeme', 'Nouveau patient affecté : ' . $patient['first_name'] . ' ' . $patient['last_name'], 'Vous êtes désormais son médecin référent.', 'doctor/patient.php?id=' . $pid);
    if ($patient['user_id']) {
        Notifier::notify((int) $patient['user_id'], 'systeme', 'Votre médecin référent : Dr ' . $doctor['first_name'] . ' ' . $doctor['last_name'], 'Vous pouvez maintenant demander un rendez-vous.', 'patient/appointments.php');
    }
    if ($previous) {
        Notifier::notify((int) $previous['user_id'], 'systeme', 'Patient réaffecté : ' . $patient['first_name'] . ' ' . $patient['last_name'], 'Ce dossier est confié à un autre médecin référent.', null);
    }
    flash('success', 'Affectation enregistrée. Le médecin et le patient ont été notifiés.');
    redirect('admin/assignments.php');
}

$doctors = Database::all("SELECT d.id, u.first_name, u.last_name, d.specialty, (SELECT COUNT(*) FROM doctor_patient_assignments a WHERE a.doctor_id = d.id) AS n FROM doctors d JOIN users u ON u.id = d.user_id WHERE u.status = 'active' ORDER BY u.last_name");
$patients = Database::all(
    'SELECT p.id, p.code, p.first_name, p.last_name, p.is_synthetic, p.user_id, a.doctor_id, a.assigned_at FROM patients p
     LEFT JOIN doctor_patient_assignments a ON a.patient_id = p.id ORDER BY a.doctor_id IS NOT NULL, p.is_synthetic, p.last_name');
app_start($u, 'Affectations', 'assignments', 'Médecin référent unique par patient');
?>
<div class="gg-page-head"><div><h1>Affectations médecin patient</h1><p>Chaque patient a un seul médecin référent, seul autorisé à consulter son dossier. Changer d’affectation retire immédiatement l’accès à l’ancien médecin.</p></div></div>
<div class="row g-3 mb-3">
  <?php foreach ($doctors as $d): ?><div class="col-md-6 col-xl-3"><div class="gg-card tight"><div class="gg-person"><span class="gg-avatar"><?= e(initials($d['first_name'], $d['last_name'])) ?></span><div><strong>Dr <?= e($d['first_name'] . ' ' . $d['last_name']) ?></strong><small><?= (int) $d['n'] ?> patient(s), <?= e($d['specialty']) ?></small></div></div></div></div><?php endforeach; ?>
</div>
<div class="gg-card">
  <div class="gg-toolbar"><div class="gg-search"><?= icon('search') ?><input class="form-control" placeholder="Patient, code…" data-filter-table="asTable" aria-label="Rechercher"></div>
    <select class="form-select" style="max-width:200px" data-filter-for="asTable" data-filter-key="state" aria-label="État"><option value="">Tous</option><option value="none">Sans médecin</option><option value="ok">Affectés</option></select></div>
  <div class="gg-table-wrap"><table class="gg-table" id="asTable"><thead><tr><th>Patient</th><th>Type</th><th>Médecin référent</th><th>Depuis</th><th></th></tr></thead><tbody>
    <?php foreach ($patients as $p): ?>
      <tr data-state="<?= $p['doctor_id'] ? 'ok' : 'none' ?>">
        <td><strong><?= e($p['first_name'] . ' ' . $p['last_name']) ?></strong><small class="d-block gg-mono"><?= e($p['code']) ?></small></td>
        <td><?= $p['is_synthetic'] ? synthetic_badge(true) : '<span class="gg-badge gg-badge-blue">Compte patient</span>' ?></td>
        <td colspan="2">
          <form method="post" class="d-flex gap-2 align-items-center flex-wrap"><?= csrf_field() ?><input type="hidden" name="patient_id" value="<?= (int) $p['id'] ?>">
            <select class="form-select form-select-sm" name="doctor_id" style="max-width:260px" aria-label="Médecin référent">
              <?php if (!$p['doctor_id']): ?><option value="">Choisir un médecin</option><?php endif; ?>
              <?php foreach ($doctors as $d): ?><option value="<?= (int) $d['id'] ?>" <?= (int) $p['doctor_id'] === (int) $d['id'] ? 'selected' : '' ?>>Dr <?= e($d['first_name'] . ' ' . $d['last_name']) ?></option><?php endforeach; ?>
            </select>
            <span class="small text-muted"><?= $p['assigned_at'] ? 'depuis le ' . e(fr_short_date($p['assigned_at'])) : '<span class="gg-badge gg-badge-amber">Sans médecin</span>' ?></span>
            <button class="btn btn-sm <?= $p['doctor_id'] ? 'btn-gg-ghost' : 'btn-gg-primary' ?> ms-auto" <?= $p['doctor_id'] ? 'data-confirm="Changer le médecin référent ? L’ancien médecin perdra l’accès au dossier."' : '' ?>><?= icon('link-2') ?><?= $p['doctor_id'] ? 'Réaffecter' : 'Affecter' ?></button>
          </form>
        </td>
        <td></td>
      </tr>
    <?php endforeach; ?></tbody></table><div class="gg-empty gg-filter-empty" style="display:none"><p>Aucun patient ne correspond.</p></div></div>
</div>
<?php app_end($u);
