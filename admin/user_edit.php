<?php
declare(strict_types=1);
require dirname(__DIR__) . '/includes/app.php';

use GlucoGen\Services\Auth;
use GlucoGen\Services\Database;

$u = Auth::require('admin');
$id = input_int('id');
$t = Database::one('SELECT u.*, d.specialty, d.license_number, p.id AS pid, p.birth_date, p.sex, p.code FROM users u LEFT JOIN doctors d ON d.user_id = u.id LEFT JOIN patients p ON p.user_id = u.id WHERE u.id = ?', [$id]);
if (!$t) abort_not_found();

if (is_post()) {
    verify_csrf();
    if (input('action') === 'save') {
        $email = mb_strtolower((string) input('email', ''));
        $first = mb_substr((string) input('first_name', ''), 0, 80);
        $last = mb_substr((string) input('last_name', ''), 0, 80);
        $phone = mb_substr((string) input('phone', ''), 0, 30) ?: null;
        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || $first === '' || $last === '') {
            flash('error', 'Nom, prénom et e-mail valides sont requis.');
        } elseif (Database::value('SELECT 1 FROM users WHERE email = ? AND id <> ?', [$email, $id])) {
            flash('error', 'Cette adresse est déjà utilisée par un autre compte.');
        } else {
            Database::transaction(function () use ($t, $id, $email, $first, $last, $phone) {
                Database::exec('UPDATE users SET email = ?, first_name = ?, last_name = ?, phone = ? WHERE id = ?', [$email, $first, $last, $phone, $id]);
                if ($t['role'] === 'doctor') {
                    Database::exec('UPDATE doctors SET specialty = ?, license_number = ? WHERE user_id = ?', [mb_substr((string) input('specialty', ''), 0, 120), mb_substr((string) input('license_number', ''), 0, 40) ?: null, $id]);
                }
                if ($t['role'] === 'patient' && $t['pid']) {
                    $bd = DateTime::createFromFormat('Y-m-d', (string) input('birth_date', ''));
                    Database::exec('UPDATE patients SET first_name = ?, last_name = ?, email = ?, phone = ?, birth_date = COALESCE(?, birth_date), sex = ? WHERE id = ?',
                        [$first, $last, $email, $phone, $bd ? $bd->format('Y-m-d') : null, in_array(input('sex'), ['F', 'M', 'autre'], true) ? input('sex') : null, $t['pid']]);
                }
            });
            log_activity('compte_modifie', 'user', $id, ['champs' => 'profil']);
            flash('success', 'Compte mis à jour.');
        }
    } elseif (input('action') === 'password') {
        $pwd = (string) ($_POST['password'] ?? '');
        if ($err = Auth::validatePassword($pwd)) {
            flash('error', $err);
        } else {
            Database::exec('UPDATE users SET password_hash = ? WHERE id = ?', [password_hash($pwd, PASSWORD_DEFAULT), $id]);
            log_activity('compte_modifie', 'user', $id, ['mot_de_passe' => 'réinitialisé']);
            flash('success', 'Mot de passe réinitialisé. Communiquez-le à la personne par un canal sûr.');
        }
    }
    redirect('admin/user_edit.php?id=' . $id);
}

app_start($u, 'Modifier un compte', 'users', $t['first_name'] . ' ' . $t['last_name']);
?>
<div class="gg-page-head"><div><h1><?= e($t['first_name'] . ' ' . $t['last_name']) ?></h1><p><?= e(label('role', $t['role'])) ?>, créé le <?= e(fr_date($t['created_at'])) ?>.</p></div><a class="btn btn-gg-ghost" href="<?= e(url('admin/users.php')) ?>"><?= icon('arrow-left') ?>Retour</a></div>
<div class="row g-3">
  <div class="col-lg-8"><div class="gg-card">
    <h2>Informations du compte</h2>
    <form method="post" class="row g-3"><?= csrf_field() ?><input type="hidden" name="action" value="save">
      <div class="col-md-6"><label class="form-label" for="f">Prénom</label><input class="form-control" id="f" name="first_name" value="<?= e($t['first_name']) ?>" required></div>
      <div class="col-md-6"><label class="form-label" for="l">Nom</label><input class="form-control" id="l" name="last_name" value="<?= e($t['last_name']) ?>" required></div>
      <div class="col-md-6"><label class="form-label" for="em">E-mail</label><input class="form-control" type="email" id="em" name="email" value="<?= e($t['email']) ?>" required></div>
      <div class="col-md-6"><label class="form-label" for="ph">Téléphone</label><input class="form-control" id="ph" name="phone" value="<?= e($t['phone']) ?>"></div>
      <?php if ($t['role'] === 'doctor'): ?>
        <div class="col-md-6"><label class="form-label" for="sp">Spécialité</label><input class="form-control" id="sp" name="specialty" value="<?= e($t['specialty']) ?>"></div>
        <div class="col-md-6"><label class="form-label" for="li">Numéro d’ordre</label><input class="form-control" id="li" name="license_number" value="<?= e($t['license_number']) ?>"></div>
      <?php elseif ($t['role'] === 'patient'): ?>
        <div class="col-md-6"><label class="form-label" for="bd">Date de naissance</label><input class="form-control" type="date" id="bd" name="birth_date" value="<?= e($t['birth_date']) ?>"></div>
        <div class="col-md-6"><label class="form-label" for="sx">Sexe</label><select class="form-select" id="sx" name="sex"><option value="">Non précisé</option><?php foreach (['F' => 'Femme', 'M' => 'Homme', 'autre' => 'Autre'] as $k => $v): ?><option value="<?= $k ?>" <?= $t['sex'] === $k ? 'selected' : '' ?>><?= $v ?></option><?php endforeach; ?></select></div>
      <?php endif; ?>
      <div class="col-12"><button class="btn btn-gg-primary"><?= icon('save') ?>Enregistrer</button></div>
    </form>
  </div></div>
  <div class="col-lg-4"><div class="gg-card">
    <h2>Réinitialiser le mot de passe</h2>
    <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="password">
      <label class="form-label" for="pw">Nouveau mot de passe</label><input class="form-control mb-2" type="password" id="pw" name="password" autocomplete="new-password" required>
      <button class="btn btn-gg-navy w-100"><?= icon('key-round') ?>Réinitialiser</button>
    </form>
    <hr><dl class="gg-kv"><dt>Statut</dt><dd><?= $t['status'] === 'active' ? 'Actif' : 'Désactivé' ?></dd><dt>Dernière connexion</dt><dd><?= e($t['last_login_at'] ? fr_short_date($t['last_login_at'], true) : 'Jamais') ?></dd><?php if ($t['code']): ?><dt>Code patient</dt><dd class="gg-mono"><?= e($t['code']) ?></dd><?php endif; ?></dl>
  </div></div>
</div>
<?php app_end($u);
