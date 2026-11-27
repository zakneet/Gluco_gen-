<?php
declare(strict_types=1);
require dirname(__DIR__) . '/includes/app.php';

use GlucoGen\Services\Auth;
use GlucoGen\Services\Database;

$u = Auth::require('admin');

if (is_post()) {
    verify_csrf();
    $action = (string) input('action');
    if ($action === 'create') {
        $role = in_array(input('role'), ['patient', 'doctor', 'admin'], true) ? (string) input('role') : '';
        $email = mb_strtolower((string) input('email', ''));
        $first = mb_substr((string) input('first_name', ''), 0, 80);
        $last = mb_substr((string) input('last_name', ''), 0, 80);
        $pwd = (string) ($_POST['password'] ?? '');
        $err = null;
        if (!$role || $first === '' || $last === '') $err = 'Rôle, prénom et nom sont requis.';
        elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) $err = 'Adresse e-mail invalide.';
        elseif (Database::value('SELECT 1 FROM users WHERE email = ?', [$email])) $err = 'Cette adresse est déjà utilisée.';
        elseif ($e = Auth::validatePassword($pwd)) $err = $e;
        $birth = (string) input('birth_date', '');
        if (!$err && $role === 'patient' && !DateTime::createFromFormat('Y-m-d', $birth)) $err = 'Date de naissance requise pour un patient.';
        if ($err) {
            flash('error', $err);
            redirect('admin/users.php#nouveau');
        }
        $uid = Database::transaction(function () use ($role, $email, $first, $last, $pwd, $birth) {
            $uid = Database::insert('users', ['email' => $email, 'password_hash' => password_hash($pwd, PASSWORD_DEFAULT), 'role' => $role, 'first_name' => $first, 'last_name' => $last,
                'phone' => mb_substr((string) input('phone', ''), 0, 30) ?: null]);
            if ($role === 'doctor') {
                Database::insert('doctors', ['user_id' => $uid, 'specialty' => mb_substr((string) input('specialty', ''), 0, 120) ?: 'Endocrinologie et diabétologie', 'license_number' => mb_substr((string) input('license_number', ''), 0, 40) ?: null]);
            }
            if ($role === 'patient') {
                Database::insert('patients', ['user_id' => $uid, 'code' => 'GG-P-' . str_pad((string) $uid, 4, '0', STR_PAD_LEFT), 'first_name' => $first, 'last_name' => $last,
                    'email' => $email, 'birth_date' => $birth, 'sex' => in_array(input('sex'), ['F', 'M', 'autre'], true) ? input('sex') : null]);
            }
            return $uid;
        });
        log_activity('compte_cree', 'user', $uid, ['role' => $role]);
        flash('success', 'Compte créé.' . ($role === 'patient' ? ' Pensez à lui affecter un médecin référent.' : ''));
        redirect($role === 'patient' ? 'admin/assignments.php' : 'admin/users.php');
    }
    if ($action === 'status') {
        $id = input_int('id');
        if ($id === $u['id']) {
            flash('error', 'Vous ne pouvez pas désactiver votre propre compte.');
        } else {
            $new = input('status') === 'active' ? 'active' : 'inactive';
            Database::exec('UPDATE users SET status = ? WHERE id = ?', [$new, $id]);
            log_activity('compte_statut', 'user', $id, ['statut' => $new]);
            flash('success', $new === 'active' ? 'Compte activé.' : 'Compte désactivé : la personne ne peut plus se connecter.');
        }
        redirect('admin/users.php');
    }
}

$rows = Database::all(
    "SELECT u.*, d.specialty, p.code AS p_code, p.is_synthetic,
            (SELECT CONCAT(du.first_name, ' ', du.last_name) FROM doctor_patient_assignments a JOIN doctors dd ON dd.id = a.doctor_id JOIN users du ON du.id = dd.user_id WHERE a.patient_id = p.id) AS referent,
            (SELECT COUNT(*) FROM doctor_patient_assignments a WHERE a.doctor_id = d.id) AS n_patients
     FROM users u LEFT JOIN doctors d ON d.user_id = u.id LEFT JOIN patients p ON p.user_id = u.id ORDER BY u.role, u.last_name");
app_start($u, 'Comptes', 'users', count($rows) . ' comptes');
?>
<div class="gg-page-head">
  <div><h1>Comptes utilisateurs</h1><p>Création, modification et activation des comptes. Les mots de passe sont hachés et ne sont jamais affichés.</p></div>
  <button class="btn btn-gg-primary" data-bs-toggle="modal" data-bs-target="#newUser"><?= icon('user-plus') ?>Créer un compte</button>
</div>
<div class="gg-card">
  <div class="gg-toolbar">
    <div class="gg-search"><?= icon('search') ?><input class="form-control" placeholder="Nom, e-mail…" data-filter-table="usersTable" aria-label="Rechercher"></div>
    <select class="form-select" style="max-width:180px" data-filter-for="usersTable" data-filter-key="role" aria-label="Rôle"><option value="">Tous les rôles</option><option value="patient">Patients</option><option value="doctor">Médecins</option><option value="admin">Administrateurs</option></select>
    <select class="form-select" style="max-width:180px" data-filter-for="usersTable" data-filter-key="status" aria-label="Statut"><option value="">Tous les statuts</option><option value="active">Actifs</option><option value="inactive">Désactivés</option></select>
  </div>
  <div class="gg-table-wrap"><table class="gg-table" id="usersTable"><thead><tr><th>Utilisateur</th><th>Rôle</th><th>Détail</th><th>Dernière connexion</th><th>Statut</th><th></th></tr></thead><tbody>
  <?php foreach ($rows as $r): ?>
    <tr data-role="<?= e($r['role']) ?>" data-status="<?= e($r['status']) ?>">
      <td><div class="gg-person"><span class="gg-avatar"><?= e(initials($r['first_name'], $r['last_name'])) ?></span><div><strong><?= e($r['first_name'] . ' ' . $r['last_name']) ?></strong><?= $r['is_demo'] ? ' <span class="gg-badge gg-badge-slate">Démo</span>' : '' ?><small><?= e($r['email']) ?></small></div></div></td>
      <td><?= e(label('role', $r['role'])) ?></td>
      <td class="small"><?php if ($r['role'] === 'doctor'): ?><?= e($r['specialty']) ?>, <?= (int) $r['n_patients'] ?> patient(s)<?php elseif ($r['role'] === 'patient'): ?><span class="gg-mono"><?= e($r['p_code']) ?></span><br><?= $r['referent'] ? 'Dr ' . e($r['referent']) : '<span class="gg-badge gg-badge-amber">Sans médecin</span>' ?><?php else: ?>Administration<?php endif; ?></td>
      <td class="small"><?= $r['last_login_at'] ? e(fr_short_date($r['last_login_at'], true)) : '<span class="text-muted">Jamais</span>' ?></td>
      <td><?= status_badge('raw', $r['status']) === '' ? '' : '<span class="gg-badge gg-badge-' . ($r['status'] === 'active' ? 'teal' : 'rose') . '">' . ($r['status'] === 'active' ? 'Actif' : 'Désactivé') . '</span>' ?></td>
      <td class="text-end text-nowrap">
        <a class="btn btn-sm btn-gg-ghost" href="<?= e(url('admin/user_edit.php?id=' . $r['id'])) ?>"><?= icon('pencil') ?>Modifier</a>
        <?php if ((int) $r['id'] !== $u['id']): ?>
        <form method="post" class="d-inline" data-confirm="<?= $r['status'] === 'active' ? 'Désactiver ce compte ? La personne ne pourra plus se connecter.' : 'Réactiver ce compte ?' ?>"><?= csrf_field() ?><input type="hidden" name="action" value="status"><input type="hidden" name="id" value="<?= (int) $r['id'] ?>"><input type="hidden" name="status" value="<?= $r['status'] === 'active' ? 'inactive' : 'active' ?>">
          <button class="btn btn-sm <?= $r['status'] === 'active' ? 'btn-gg-danger' : 'btn-gg-primary' ?>"><?= icon($r['status'] === 'active' ? 'user-x' : 'user-check') ?><?= $r['status'] === 'active' ? 'Désactiver' : 'Activer' ?></button></form>
        <?php endif; ?>
      </td>
    </tr>
  <?php endforeach; ?></tbody></table><div class="gg-empty gg-filter-empty" style="display:none"><p>Aucun compte ne correspond.</p></div></div>
</div>

<div class="modal fade" id="newUser" data-hash="nouveau" tabindex="-1" aria-labelledby="nuTitle" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered"><form class="modal-content" method="post">
    <?= csrf_field() ?><input type="hidden" name="action" value="create">
    <div class="modal-header"><h5 class="modal-title" id="nuTitle">Créer un compte</h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fermer"></button></div>
    <div class="modal-body row g-3">
      <div class="col-12"><label class="form-label" for="nu-role">Rôle</label><select class="form-select" id="nu-role" name="role" required><option value="patient">Patient</option><option value="doctor">Médecin</option><option value="admin">Administrateur</option></select></div>
      <div class="col-6"><label class="form-label" for="nu-f">Prénom</label><input class="form-control" id="nu-f" name="first_name" required></div>
      <div class="col-6"><label class="form-label" for="nu-l">Nom</label><input class="form-control" id="nu-l" name="last_name" required></div>
      <div class="col-12"><label class="form-label" for="nu-e">E-mail</label><input class="form-control" type="email" id="nu-e" name="email" required autocomplete="off"></div>
      <div class="col-6"><label class="form-label" for="nu-ph">Téléphone</label><input class="form-control" id="nu-ph" name="phone"></div>
      <div class="col-6"><label class="form-label" for="nu-pw">Mot de passe initial</label><input class="form-control" type="password" id="nu-pw" name="password" required autocomplete="new-password"><div class="form-text">10 caractères, majuscule, minuscule, chiffre.</div></div>
      <div class="col-6" data-for="patient"><label class="form-label" for="nu-b">Date de naissance</label><input class="form-control" type="date" id="nu-b" name="birth_date"></div>
      <div class="col-6" data-for="patient"><label class="form-label" for="nu-s">Sexe</label><select class="form-select" id="nu-s" name="sex"><option value="">Non précisé</option><option value="F">Femme</option><option value="M">Homme</option><option value="autre">Autre</option></select></div>
      <div class="col-6" data-for="doctor" style="display:none"><label class="form-label" for="nu-sp">Spécialité</label><input class="form-control" id="nu-sp" name="specialty" value="Endocrinologie et diabétologie"></div>
      <div class="col-6" data-for="doctor" style="display:none"><label class="form-label" for="nu-li">Numéro d’ordre</label><input class="form-control" id="nu-li" name="license_number"></div>
    </div>
    <div class="modal-footer"><button type="button" class="btn btn-gg-ghost" data-bs-dismiss="modal">Fermer</button><button class="btn btn-gg-primary"><?= icon('user-plus') ?>Créer le compte</button></div>
  </form></div>
</div>
<?php app_end($u, ['<script>document.addEventListener("DOMContentLoaded",()=>{const r=document.getElementById("nu-role");const f=()=>document.querySelectorAll("[data-for]").forEach(x=>x.style.display=x.dataset.for===r.value?"":"none");r.addEventListener("change",f);f();});</script>']);
