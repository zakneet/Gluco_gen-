<?php
declare(strict_types=1);
require dirname(__DIR__) . '/includes/app.php';

use GlucoGen\Services\Access;
use GlucoGen\Services\Auth;
use GlucoGen\Services\Database;

$u = Auth::require('patient');
$pid = (int) $u['patient_id'];
$p = Access::requirePatient($u, $pid);

if (is_post()) {
    verify_csrf();
    if (input('action') === 'profile') {
        $phone = (string) input('phone', '');
        $address = mb_substr((string) input('address', ''), 0, 255);
        if ($phone !== '' && !preg_match('/^[+0-9 ().]{6,20}$/', $phone)) {
            flash('error', 'Numéro de téléphone invalide.');
        } else {
            Database::exec('UPDATE patients SET phone = ?, address = ? WHERE id = ?', [$phone ?: null, $address ?: null, $pid]);
            Database::exec('UPDATE users SET phone = ? WHERE id = ?', [$phone ?: null, $u['id']]);
            log_activity('profil_modifie', 'patient', $pid);
            flash('success', 'Profil mis à jour.');
        }
    } elseif (input('action') === 'password') {
        $row = Database::one('SELECT password_hash FROM users WHERE id = ?', [$u['id']]);
        $new = (string) ($_POST['new_password'] ?? '');
        if (!password_verify((string) ($_POST['current_password'] ?? ''), $row['password_hash'])) {
            flash('error', 'Mot de passe actuel incorrect.');
        } elseif ($err = Auth::validatePassword($new)) {
            flash('error', $err);
        } else {
            Database::exec('UPDATE users SET password_hash = ? WHERE id = ?', [password_hash($new, PASSWORD_DEFAULT), $u['id']]);
            session_regenerate_id(true);
            log_activity('compte_modifie', 'user', $u['id'], ['mot_de_passe' => 'modifié']);
            flash('success', 'Mot de passe modifié.');
        }
    }
    redirect('patient/profile.php');
}
$doctor = Access::doctorForPatient($pid);
app_start($u, 'Mon profil', 'profile', 'Informations personnelles');
?>
<div class="row g-3">
  <div class="col-lg-4">
    <div class="gg-card text-center">
      <span class="gg-avatar lg mx-auto mb-3"><?= e(initials($p['first_name'], $p['last_name'])) ?></span>
      <h2 class="mb-1"><?= e($p['first_name'] . ' ' . $p['last_name']) ?></h2>
      <div class="gg-mono text-muted"><?= e($p['code']) ?></div>
      <hr>
      <dl class="gg-kv text-start">
        <dt>E-mail</dt><dd><?= e($u['email']) ?></dd>
        <dt>Naissance</dt><dd><?= e(fr_short_date($p['birth_date'])) ?></dd>
        <dt>Sexe</dt><dd><?= e(label('sex', $p['sex']) ?: 'Non précisé') ?></dd>
        <dt>Médecin</dt><dd><?= $doctor ? 'Dr ' . e($doctor['first_name'] . ' ' . $doctor['last_name']) : 'En attente' ?></dd>
        <dt>Statut</dt><dd><?= status_badge('raw', 'active') ?></dd>
      </dl>
    </div>
  </div>
  <div class="col-lg-8">
    <div class="gg-card mb-3">
      <h2>Coordonnées</h2>
      <form method="post" class="row g-3"><?= csrf_field() ?><input type="hidden" name="action" value="profile">
        <div class="col-md-6"><label class="form-label" for="phone">Téléphone</label><input class="form-control" id="phone" name="phone" type="tel" value="<?= e($p['phone']) ?>" autocomplete="tel"></div>
        <div class="col-md-6"><label class="form-label" for="address">Adresse</label><input class="form-control" id="address" name="address" value="<?= e($p['address']) ?>" autocomplete="street-address"></div>
        <div class="col-12 form-text">Le nom, la date de naissance et l’e-mail sont modifiables par l’administrateur sur demande.</div>
        <div class="col-12"><button class="btn btn-gg-primary"><?= icon('save') ?>Enregistrer</button></div>
      </form>
    </div>
    <div class="gg-card">
      <h2>Mot de passe</h2>
      <form method="post" class="row g-3"><?= csrf_field() ?><input type="hidden" name="action" value="password">
        <div class="col-md-6"><label class="form-label" for="cp">Mot de passe actuel</label><input class="form-control" type="password" id="cp" name="current_password" autocomplete="current-password" required></div>
        <div class="col-md-6"><label class="form-label" for="np">Nouveau mot de passe</label><input class="form-control" type="password" id="np" name="new_password" autocomplete="new-password" required><div class="form-text">10 caractères, majuscule, minuscule et chiffre.</div></div>
        <div class="col-12"><button class="btn btn-gg-navy"><?= icon('key-round') ?>Changer le mot de passe</button></div>
      </form>
    </div>
  </div>
</div>
<?php app_end($u);
