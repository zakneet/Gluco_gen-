<?php
declare(strict_types=1);
require __DIR__ . '/includes/bootstrap.php';
require __DIR__ . '/includes/layout.php';

use GlucoGen\Services\Auth;
use GlucoGen\Services\Database;

if ($u = Auth::user()) {
    redirect(Auth::homeFor($u['role']));
}
$errors = [];
$v = ['first_name' => '', 'last_name' => '', 'email' => '', 'phone' => '', 'birth_date' => '', 'sex' => ''];
if (is_post()) {
    verify_csrf();
    foreach ($v as $k => $_) {
        $v[$k] = (string) input($k, '');
    }
    $v['email'] = mb_strtolower($v['email']);
    $pwd = (string) ($_POST['password'] ?? '');
    if ($v['first_name'] === '' || mb_strlen($v['first_name']) > 80) $errors['first_name'] = 'Indiquez votre prénom.';
    if ($v['last_name'] === '' || mb_strlen($v['last_name']) > 80) $errors['last_name'] = 'Indiquez votre nom.';
    if (!filter_var($v['email'], FILTER_VALIDATE_EMAIL)) $errors['email'] = 'Adresse e-mail invalide.';
    elseif (Database::value('SELECT 1 FROM users WHERE email = ?', [$v['email']])) $errors['email'] = 'Un compte existe déjà avec cette adresse.';
    if ($v['phone'] !== '' && !preg_match('/^[+0-9 ().]{6,20}$/', $v['phone'])) $errors['phone'] = 'Numéro de téléphone invalide.';
    $bd = DateTime::createFromFormat('Y-m-d', $v['birth_date']);
    if (!$bd || $bd > new DateTime('today') || $bd < new DateTime('-120 years')) $errors['birth_date'] = 'Date de naissance invalide.';
    if (!in_array($v['sex'], ['', 'F', 'M', 'autre'], true)) $errors['sex'] = 'Valeur invalide.';
    if ($e = Auth::validatePassword($pwd)) $errors['password'] = $e;
    elseif ($pwd !== ($_POST['password_confirm'] ?? '')) $errors['password_confirm'] = 'Les mots de passe ne correspondent pas.';
    if (empty($_POST['consent'])) $errors['consent'] = 'Vous devez accepter les conditions d’utilisation du prototype.';

    if (!$errors) {
        $uid = Database::transaction(function () use ($v, $pwd) {
            $uid = Database::insert('users', ['email' => $v['email'], 'password_hash' => password_hash($pwd, PASSWORD_DEFAULT), 'role' => 'patient',
                'first_name' => $v['first_name'], 'last_name' => $v['last_name'], 'phone' => $v['phone'] ?: null]);
            $pid = Database::insert('patients', ['user_id' => $uid, 'code' => 'GG-P-' . str_pad((string) $uid, 4, '0', STR_PAD_LEFT),
                'first_name' => $v['first_name'], 'last_name' => $v['last_name'], 'email' => $v['email'], 'phone' => $v['phone'] ?: null,
                'birth_date' => $v['birth_date'], 'sex' => $v['sex'] ?: null]);
            return $uid;
        });
        $_SESSION['uid'] = $uid;
        log_activity('inscription', 'user', $uid);
        // Notify administrators so they can assign the referring physician
        foreach (Database::all("SELECT id FROM users WHERE role = 'admin' AND status = 'active'") as $a) {
            \GlucoGen\Services\Notifier::notify((int) $a['id'], 'systeme', 'Nouveau patient à affecter', $v['first_name'] . ' ' . $v['last_name'] . ' attend l’affectation d’un médecin référent.', 'admin/assignments.php');
        }
        unset($_SESSION['uid']);
        Auth::attempt($v['email'], $pwd);
        flash('success', 'Votre compte est créé. Un médecin référent vous sera affecté par l’équipe GlucoGen.');
        redirect('patient/dashboard.php');
    }
}
$err = fn($k) => isset($errors[$k]) ? '<div class="invalid-feedback d-block">' . e($errors[$k]) . '</div>' : '';
$cls = fn($k) => isset($errors[$k]) ? ' is-invalid' : '';
html_head('Créer un compte patient');
?>
<div class="gg-auth">
  <aside class="gg-auth-art">
    <canvas id="authHelix" aria-hidden="true"></canvas>
    <a class="gg-brand" href="<?= e(url('index.php')) ?>"><img src="<?= e(url('assets/images/logo-mark.svg')) ?>" alt="" width="38" height="38"><span>Gluco<em>Gen</em></span></a>
    <div>
      <h2>Un médecin référent, un dossier, un suivi continu.</h2>
      <p style="max-width:44ch;color:#B8C9DA">Après inscription, un médecin référent unique vous est affecté. Il est le seul praticien à accéder à votre dossier.</p>
    </div>
    <p class="small mb-0" style="color:#8FA6BD">Vos données restent visibles par vous et votre médecin uniquement.</p>
  </aside>
  <div class="gg-auth-form">
    <form method="post" novalidate style="max-width:520px">
      <?= csrf_field() ?>
      <h1>Créer un compte patient</h1>
      <p class="text-muted">Quelques informations pour ouvrir votre espace de suivi.</p>
      <div class="row g-3">
        <div class="col-sm-6"><label class="form-label" for="first_name">Prénom</label><input class="form-control<?= $cls('first_name') ?>" id="first_name" name="first_name" value="<?= e($v['first_name']) ?>" autocomplete="given-name" required><?= $err('first_name') ?></div>
        <div class="col-sm-6"><label class="form-label" for="last_name">Nom</label><input class="form-control<?= $cls('last_name') ?>" id="last_name" name="last_name" value="<?= e($v['last_name']) ?>" autocomplete="family-name" required><?= $err('last_name') ?></div>
        <div class="col-12"><label class="form-label" for="email">Adresse e-mail</label><input class="form-control<?= $cls('email') ?>" type="email" id="email" name="email" value="<?= e($v['email']) ?>" autocomplete="email" required><?= $err('email') ?></div>
        <div class="col-sm-6"><label class="form-label" for="birth_date">Date de naissance</label><input class="form-control<?= $cls('birth_date') ?>" type="date" id="birth_date" name="birth_date" value="<?= e($v['birth_date']) ?>" autocomplete="bday" required><?= $err('birth_date') ?></div>
        <div class="col-sm-6"><label class="form-label" for="sex">Sexe (facultatif)</label>
          <select class="form-select<?= $cls('sex') ?>" id="sex" name="sex"><option value="">Non précisé</option>
            <?php foreach (['F' => 'Femme', 'M' => 'Homme', 'autre' => 'Autre'] as $k => $l): ?><option value="<?= $k ?>" <?= $v['sex'] === $k ? 'selected' : '' ?>><?= $l ?></option><?php endforeach; ?>
          </select></div>
        <div class="col-12"><label class="form-label" for="phone">Téléphone (facultatif)</label><input class="form-control<?= $cls('phone') ?>" type="tel" id="phone" name="phone" value="<?= e($v['phone']) ?>" autocomplete="tel"><?= $err('phone') ?></div>
        <div class="col-sm-6"><label class="form-label" for="password">Mot de passe</label><input class="form-control<?= $cls('password') ?>" type="password" id="password" name="password" autocomplete="new-password" required><?= $err('password') ?><div class="form-text">10 caractères minimum, avec majuscule, minuscule et chiffre.</div></div>
        <div class="col-sm-6"><label class="form-label" for="password_confirm">Confirmation</label><input class="form-control<?= $cls('password_confirm') ?>" type="password" id="password_confirm" name="password_confirm" autocomplete="new-password" required><?= $err('password_confirm') ?></div>
        <div class="col-12">
          <div class="form-check"><input class="form-check-input<?= $cls('consent') ?>" type="checkbox" id="consent" name="consent" value="1">
            <label class="form-check-label small" for="consent">Je comprends que GlucoGen est un prototype académique, que ses analyses sont expérimentales et ne remplacent pas un avis médical.</label></div>
          <?= $err('consent') ?>
        </div>
      </div>
      <button class="btn btn-gg-primary w-100 mt-4" type="submit"><?= icon('user-plus') ?>Créer mon compte</button>
      <p class="mt-3 small text-center">Déjà inscrit ? <a href="<?= e(url('login.php')) ?>">Se connecter</a></p>
    </form>
  </div>
</div>
<?php
render_toasts_and_confirm();
html_scripts(['<script>document.addEventListener("DOMContentLoaded",()=>GG.miniHelix(document.getElementById("authHelix"),{vertical:true,center:.78,amp:.12}));</script>']);
