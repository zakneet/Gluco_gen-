<?php
declare(strict_types=1);

use GlucoGen\Services\Database;
use GlucoGen\Services\Notifier;

function html_head(string $title, string $bodyClass = '', array $extraHead = []): void
{
    ?><!doctype html>
<html lang="fr">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="csrf-token" content="<?= e(csrf_token()) ?>">
<meta name="theme-color" content="#0B1F33">
<title><?= e($title) ?> | GlucoGen</title>
<link rel="icon" type="image/svg+xml" href="<?= e(url('assets/images/logo-mark.svg')) ?>">
<link href="<?= e(asset('vendor/fonts/fonts.css')) ?>" rel="stylesheet">
<link href="<?= e(asset('vendor/bootstrap/bootstrap.min.css')) ?>" rel="stylesheet">
<link href="<?= e(asset('css/app.css')) ?>" rel="stylesheet">
<script type="importmap"><?= json_encode(['imports' => ['three' => url('assets/vendor/three/three.module.js'), 'three/addons/' => url('assets/vendor/three/addons/'), 'gg/dna3d' => asset('js/dna3d.js')]], JSON_UNESCAPED_SLASHES) ?></script>
<?php foreach ($extraHead as $h) echo $h, "\n"; ?>
</head>
<body class="<?= e($bodyClass) ?>">
<?php
}

function html_scripts(array $scripts = []): void
{
    ?>
<script src="<?= e(asset('vendor/bootstrap/bootstrap.bundle.min.js')) ?>"></script>
<script src="<?= e(asset('vendor/lucide/lucide.min.js')) ?>"></script>
<script src="<?= e(asset('vendor/chart/chart.umd.min.js')) ?>"></script>
<script>window.GG = { base: <?= json_encode(base_path(), JSON_UNESCAPED_SLASHES) ?>, csrf: <?= json_encode(csrf_token()) ?> };</script>
<script src="<?= e(asset('js/app.js')) ?>"></script>
<?php foreach ($scripts as $s) echo $s, "\n"; ?>
</body>
</html>
<?php
}

function nav_items(array $u): array
{
    $unread = Notifier::unreadCount($u['id']);
    return match ($u['role']) {
        'patient' => [
            'Mon espace' => [
                ['dashboard', 'Tableau de bord', 'layout-dashboard', 'patient/dashboard.php'],
                ['measurements', 'Mes mesures', 'activity', 'patient/measurements.php'],
                ['genomics', 'Profil génétique', 'dna', 'genomic/explorer.php?patient=' . ($u['patient_id'] ?? 0)],
                ['reports', 'Mes rapports', 'file-chart-column', 'patient/reports.php'],
                ['recommendations', 'Recommandations', 'clipboard-check', 'patient/recommendations.php'],
            ],
            'Suivi' => [
                ['appointments', 'Rendez-vous', 'calendar-days', 'patient/appointments.php'],
                ['tele', 'Téléconsultations', 'video', 'telemedicine/index.php'],
                ['notifications', 'Notifications', 'bell', 'notifications/index.php', $unread],
                ['profile', 'Mon profil', 'user-round', 'patient/profile.php'],
            ],
        ],
        'doctor' => [
            'Clinique' => [
                ['dashboard', 'Tableau de bord', 'layout-dashboard', 'doctor/dashboard.php'],
                ['patients', 'Mes patients', 'users-round', 'doctor/patients.php'],
                ['reports', 'Rapports IA', 'file-chart-column', 'doctor/reports.php', (int) Database::value("SELECT COUNT(*) FROM reports WHERE doctor_id = ? AND status IN ('genere','en_revue')", [$u['doctor_id']])],
                ['catalog', 'Catalogue scientifique', 'library-big', 'doctor/catalog.php'],
            ],
            'Agenda' => [
                ['appointments', 'Rendez-vous', 'calendar-days', 'doctor/appointments.php', (int) Database::value("SELECT COUNT(*) FROM appointments WHERE doctor_id = ? AND status = 'en_attente'", [$u['doctor_id']])],
                ['tele', 'Téléconsultations', 'video', 'telemedicine/index.php'],
                ['notifications', 'Notifications', 'bell', 'notifications/index.php', $unread],
            ],
        ],
        default => [
            'Administration' => [
                ['dashboard', 'Vue d’ensemble', 'layout-dashboard', 'admin/dashboard.php'],
                ['users', 'Comptes', 'users-round', 'admin/users.php'],
                ['assignments', 'Affectations', 'link-2', 'admin/assignments.php'],
            ],
            'Plateforme' => [
                ['dataset', 'Données synthétiques', 'database-zap', 'admin/dataset.php'],
                ['ai', 'Modèle IA', 'brain-circuit', 'admin/ai.php'],
                ['comms', 'Notifications et e-mails', 'mail', 'admin/communications.php'],
                ['logs', 'Journal d’activité', 'scroll-text', 'admin/logs.php'],
            ],
        ],
    };
}

function fab_items(array $u): array
{
    return match ($u['role']) {
        'patient' => [
            ['Ajouter une mesure', 'plus-circle', 'patient/measurements.php#ajout'],
            ['Demander un rendez-vous', 'calendar-plus', 'patient/appointments.php#demande'],
            ['Explorer mon ADN', 'dna', 'genomic/explorer.php?patient=' . ($u['patient_id'] ?? 0) . '#twin'],
        ],
        'doctor' => [
            ['Planifier un rendez-vous', 'calendar-plus', 'doctor/appointments.php#nouveau'],
            ['Rapports à revoir', 'file-check-2', 'doctor/reports.php'],
            ['Rechercher un patient', 'search', 'doctor/patients.php'],
            ['Catalogue des gènes', 'library-big', 'doctor/catalog.php'],
        ],
        default => [
            ['Créer un compte', 'user-plus', 'admin/users.php#nouveau'],
            ['Générer des données', 'database-zap', 'admin/dataset.php'],
            ['État du service IA', 'brain-circuit', 'admin/ai.php'],
        ],
    };
}

function app_start(array $u, string $title, string $active, string $subtitle = '', array $extraHead = []): void
{
    html_head($title, 'gg-app', $extraHead);
    $notifs = Notifier::latest($u['id'], 6);
    $unread = Notifier::unreadCount($u['id']);
    $roleLabel = label('role', $u['role']);
    $displayName = ($u['role'] === 'doctor' ? 'Dr ' : '') . $u['first_name'] . ' ' . $u['last_name'];
    ?>
<a class="visually-hidden-focusable" href="#contenu">Aller au contenu</a>
<div class="gg-shell">
  <aside class="gg-sidebar" id="ggSidebar" aria-label="Navigation principale">
    <a class="gg-brand" href="<?= e(url(\GlucoGen\Services\Auth::homeFor($u['role']))) ?>">
      <img src="<?= e(url('assets/images/logo-mark.svg')) ?>" alt="" width="38" height="38"><span>Gluco<em>Gen</em></span>
    </a>
    <nav class="gg-nav">
      <?php foreach (nav_items($u) as $group => $items): ?>
        <div class="gg-nav-group"><?= e($group) ?></div>
        <?php foreach ($items as $it): ?>
          <a href="<?= e(url($it[3])) ?>" class="<?= $it[0] === $active ? 'active' : '' ?>" <?= $it[0] === $active ? 'aria-current="page"' : '' ?>>
            <?= icon($it[2]) ?><span><?= e($it[1]) ?></span>
            <?php if (!empty($it[4])): ?><span class="gg-count"><?= (int) $it[4] ?></span><?php endif; ?>
          </a>
        <?php endforeach; ?>
      <?php endforeach; ?>
    </nav>
    <div class="gg-sidebar-foot">
      <strong>Prototype académique</strong>
      Données synthétiques et IA expérimentale. Aucun diagnostic n’est produit par la plateforme.
    </div>
  </aside>
  <div class="gg-backdrop" id="ggBackdrop"></div>
  <div class="gg-main">
    <header class="gg-topbar">
      <button class="gg-burger" id="ggBurger" aria-label="Ouvrir le menu"><?= icon('menu') ?></button>
      <div class="gg-topbar-title"><?= e($title) ?><?php if ($subtitle): ?><small><?= e($subtitle) ?></small><?php endif; ?></div>
      <div class="gg-topbar-actions">
        <div class="dropdown">
          <button class="gg-icon-btn" data-bs-toggle="dropdown" aria-expanded="false" aria-label="Notifications (<?= $unread ?> non lues)">
            <?= icon('bell') ?><?php if ($unread): ?><span class="gg-dot" id="ggNotifDot"><?= $unread > 9 ? '9+' : $unread ?></span><?php endif; ?>
          </button>
          <div class="dropdown-menu dropdown-menu-end gg-notif-menu">
            <div class="d-flex justify-content-between align-items-center px-2 py-1 mb-1">
              <strong class="small">Notifications</strong>
              <?php if ($unread): ?><button class="btn btn-sm btn-gg-ghost" data-mark-all-read>Tout marquer comme lu</button><?php endif; ?>
            </div>
            <?php if (!$notifs): ?>
              <div class="gg-empty py-3"><p class="mb-0">Aucune notification pour le moment.</p></div>
            <?php endif; ?>
            <?php foreach ($notifs as $n): ?>
              <a class="gg-notif-item <?= $n['is_read'] ? '' : 'unread' ?>" href="<?= e(url('notifications/open.php?id=' . $n['id'])) ?>">
                <span class="gg-stat-icon tone-teal" style="width:34px;height:34px;border-radius:10px"><?= icon(Notifier::categoryIcon($n['category'])) ?></span>
                <span><span class="t d-block"><?= e($n['title']) ?></span><span class="d"><?= e(time_ago($n['created_at'])) ?></span></span>
              </a>
            <?php endforeach; ?>
            <a class="dropdown-item justify-content-center small mt-1" href="<?= e(url('notifications/index.php')) ?>">Voir tout l’historique</a>
          </div>
        </div>
        <div class="dropdown">
          <a class="gg-user-chip" href="#" data-bs-toggle="dropdown" aria-expanded="false">
            <span class="gg-avatar"><?= e(initials($u['first_name'], $u['last_name'])) ?></span>
            <span class="meta"><?= e($displayName) ?><small><?= e($roleLabel) ?></small></span>
          </a>
          <ul class="dropdown-menu dropdown-menu-end">
            <?php if ($u['role'] === 'patient'): ?><li><a class="dropdown-item" href="<?= e(url('patient/profile.php')) ?>"><?= icon('user-round') ?>Mon profil</a></li><?php endif; ?>
            <li><a class="dropdown-item" href="<?= e(url('notifications/index.php')) ?>"><?= icon('bell') ?>Notifications</a></li>
            <li><hr class="dropdown-divider"></li>
            <li>
              <form method="post" action="<?= e(url('logout.php')) ?>"><?= csrf_field() ?>
                <button class="dropdown-item text-danger" type="submit"><?= icon('log-out') ?>Se déconnecter</button>
              </form>
            </li>
          </ul>
        </div>
      </div>
    </header>
    <main class="gg-content" id="contenu">
<?php
}

function app_end(array $u, array $scripts = []): void
{
    ?>
    </main>
  </div>
</div>
<div class="gg-fab" id="ggFab">
  <div class="gg-fab-menu" role="menu">
    <?php foreach (fab_items($u) as [$lbl, $ic, $href]): ?>
      <a href="<?= e(url($href)) ?>" role="menuitem"><?= icon($ic) ?><?= e($lbl) ?></a>
    <?php endforeach; ?>
  </div>
  <button class="gg-fab-btn" aria-label="Actions rapides" aria-expanded="false"><?= icon('plus') ?></button>
</div>
<?php
    render_toasts_and_confirm();
    html_scripts($scripts);
}

function render_toasts_and_confirm(): void
{
    $flashes = take_flashes();
    ?>
<div class="gg-toasts" id="ggToasts" aria-live="polite">
  <?php foreach ($flashes as $f):
      $tone = ['success' => ['teal', 'circle-check'], 'error' => ['rose', 'circle-alert'], 'warning' => ['amber', 'triangle-alert'], 'info' => ['blue', 'info']][$f['type']] ?? ['blue', 'info']; ?>
    <div class="gg-toast" role="status">
      <span class="gg-stat-icon tone-<?= $tone[0] ?>"><?= icon($tone[1]) ?></span>
      <div><?= e($f['message']) ?></div>
      <button class="x" aria-label="Fermer"><?= icon('x') ?></button>
    </div>
  <?php endforeach; ?>
</div>
<div class="modal fade" id="ggConfirm" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content">
      <div class="modal-header"><h5 class="modal-title">Confirmer l’action</h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fermer"></button></div>
      <div class="modal-body"><p class="mb-0" id="ggConfirmText"></p></div>
      <div class="modal-footer">
        <button type="button" class="btn btn-gg-ghost" data-bs-dismiss="modal">Annuler</button>
        <button type="button" class="btn btn-gg-primary" id="ggConfirmOk">Confirmer</button>
      </div>
    </div>
  </div>
</div>
<?php
}

function empty_state(string $icon, string $title, string $text, ?string $ctaLabel = null, ?string $ctaHref = null): string
{
    return '<div class="gg-empty"><div class="gg-empty-icon">' . icon($icon) . '</div><h3>' . e($title) . '</h3><p>' . e($text) . '</p>'
        . ($ctaLabel ? '<a class="btn btn-gg-primary btn-sm" href="' . e(url($ctaHref)) . '">' . e($ctaLabel) . '</a>' : '') . '</div>';
}

function synthetic_badge(bool $isSynthetic): string
{
    return $isSynthetic ? '<span class="gg-badge gg-badge-synth" title="Donnée simulée, sans valeur clinique">' . icon('flask-conical') . 'Simulé</span>' : '';
}
