<?php
declare(strict_types=1);
require __DIR__ . '/includes/bootstrap.php';
require __DIR__ . '/includes/layout.php';

use GlucoGen\Services\Auth;

if ($u = Auth::user()) {
    redirect(Auth::homeFor($u['role']));
}
$error = null;
$email = '';
if (is_post()) {
    verify_csrf();
    $email = (string) input('email', '');
    [$ok, $error] = Auth::attempt($email, (string) ($_POST['password'] ?? ''));
    if ($ok) {
        $u = Auth::user();
        flash('success', 'Bienvenue ' . $u['first_name'] . '.');
        redirect(Auth::homeFor($u['role']));
    }
}
$demo = [
    ['Patient', 'amina.patient@glucogen.local', 'Patient2026A'],
    ['Patient', 'youssef.patient@glucogen.local', 'Patient2026A'],
    ['Médecin', 'dr.haddad@glucogen.local', 'Medecin2026A'],
    ['Médecin', 'dr.mansouri@glucogen.local', 'Medecin2026A'],
    ['Administrateur', 'admin@glucogen.local', 'GlucoAdmin2026'],
];
html_head('Connexion');
?>
<div class="gg-auth">
  <aside class="gg-auth-art">
    <canvas id="authHelix" aria-hidden="true"></canvas>
    <a class="gg-brand" href="<?= e(url('index.php')) ?>"><img src="<?= e(url('assets/images/logo-mark.svg')) ?>" alt="" width="38" height="38"><span>Gluco<em>Gen</em></span></a>
    <div>
      <h2>Votre suivi du diabète, de la séquence à la consultation.</h2>
      <p style="max-width:44ch;color:#B8C9DA">Mesures, profil génétique, rapports revus par le médecin et téléconsultation réunis dans un espace sécurisé.</p>
    </div>
    <p class="small mb-0" style="color:#8FA6BD">Prototype académique. Les données de démonstration sont entièrement fictives.</p>
  </aside>
  <div class="gg-auth-form">
    <div class="gg-auth-box">
      <h1>Connexion</h1>
      <p class="text-muted">Accédez à votre espace patient, médecin ou administrateur.</p>
      <?php if ($error): ?><div class="gg-disclaimer mb-3" role="alert"><?= icon('circle-alert') ?><span><?= e($error) ?></span></div><?php endif; ?>
      <form method="post" novalidate>
        <?= csrf_field() ?>
        <div class="mb-3">
          <label class="form-label" for="email">Adresse e-mail</label>
          <input class="form-control" type="email" id="email" name="email" value="<?= e($email) ?>" autocomplete="username" required>
        </div>
        <div class="mb-3">
          <label class="form-label" for="password">Mot de passe</label>
          <input class="form-control" type="password" id="password" name="password" autocomplete="current-password" required>
        </div>
        <button class="btn btn-gg-primary w-100" type="submit"><?= icon('log-in') ?>Se connecter</button>
      </form>
      <p class="mt-3 small text-center">Pas encore de compte ? <a href="<?= e(url('register.php')) ?>">Créer un compte patient</a></p>
      <div class="gg-demo-box">
        <strong class="d-block mb-2">Comptes de démonstration fictifs</strong>
        <div class="d-grid gap-2">
          <?php foreach ($demo as [$role, $em, $pw]): ?>
            <button type="button" data-demo-email="<?= e($em) ?>" data-demo-pw="<?= e($pw) ?>"><span><?= e($em) ?></span><span class="text-muted"><?= e($role) ?></span></button>
          <?php endforeach; ?>
        </div>
      </div>
    </div>
  </div>
</div>
<?php
render_toasts_and_confirm();
html_scripts(['<script>document.addEventListener("DOMContentLoaded",()=>{GG.miniHelix(document.getElementById("authHelix"),{vertical:true,center:.78,amp:.12});
document.querySelectorAll("[data-demo-email]").forEach(b=>b.addEventListener("click",()=>{document.getElementById("email").value=b.dataset.demoEmail;document.getElementById("password").value=b.dataset.demoPw;document.getElementById("password").focus();}));});</script>']);
