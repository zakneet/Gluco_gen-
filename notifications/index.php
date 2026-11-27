<?php
declare(strict_types=1);
require dirname(__DIR__) . '/includes/app.php';

use GlucoGen\Services\Auth;
use GlucoGen\Services\Database;
use GlucoGen\Services\Notifier;

$u = Auth::require();
if (is_post()) {
    verify_csrf();
    if (input('action') === 'read_all') {
        Database::exec('UPDATE notifications SET is_read = 1, read_at = NOW() WHERE user_id = ? AND is_read = 0', [$u['id']]);
        flash('success', 'Toutes les notifications sont marquées comme lues.');
    } elseif (input('action') === 'toggle') {
        Database::exec('UPDATE notifications SET is_read = 1 - is_read, read_at = IF(is_read = 0, NOW(), NULL) WHERE id = ? AND user_id = ?', [input_int('id'), $u['id']]);
    }
    redirect('notifications/index.php' . (input('f') ? '?f=' . urlencode((string) input('f')) : ''));
}
$filter = (string) input('f', '');
$cats = ['rendez_vous', 'teleconsultation', 'rappel', 'rapport', 'recommandation', 'donnees', 'systeme'];
$where = 'user_id = ?';
$params = [$u['id']];
if ($filter === 'non_lues') {
    $where .= ' AND is_read = 0';
} elseif (in_array($filter, $cats, true)) {
    $where .= ' AND category = ?';
    $params[] = $filter;
}
$rows = Database::all("SELECT * FROM notifications WHERE $where ORDER BY created_at DESC, id DESC LIMIT 200", $params);
$unread = Notifier::unreadCount($u['id']);

app_start($u, 'Notifications', 'notifications', $unread . ' non lue(s)');
?>
<div class="gg-page-head">
  <div><h1>Notifications</h1><p>Historique de vos notifications. Les e-mails associés sont envoyés lorsque le serveur SMTP est configuré.</p></div>
  <?php if ($unread): ?><form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="read_all"><button class="btn btn-gg-ghost"><?= icon('check-check') ?>Tout marquer comme lu</button></form><?php endif; ?>
</div>
<div class="gg-tabs">
  <a href="?" class="<?= $filter === '' ? 'active' : '' ?>">Toutes</a>
  <a href="?f=non_lues" class="<?= $filter === 'non_lues' ? 'active' : '' ?>">Non lues<?= $unread ? ' (' . $unread . ')' : '' ?></a>
  <?php foreach ($cats as $cat): ?><a href="?f=<?= $cat ?>" class="<?= $filter === $cat ? 'active' : '' ?>"><?= e(label('notif', $cat)) ?></a><?php endforeach; ?>
</div>
<div class="gg-card">
  <?php if (!$rows): echo empty_state('bell', 'Aucune notification', 'Rien à afficher pour ce filtre.');
  else: ?><ul class="gg-list"><?php foreach ($rows as $n): ?>
    <li style="<?= $n['is_read'] ? '' : 'background:#F0FDFA;margin:0 -12px;padding:12px;border-radius:12px' ?>">
      <span class="gg-stat-icon tone-<?= $n['is_read'] ? 'navy' : 'teal' ?>"><?= icon(Notifier::categoryIcon($n['category'])) ?></span>
      <div class="flex-grow-1">
        <div class="t"><?= e($n['title']) ?></div>
        <?php if ($n['body']): ?><div class="small"><?= e($n['body']) ?></div><?php endif; ?>
        <div class="d"><?= e(label('notif', $n['category'])) ?>, <?= e(fr_short_date($n['created_at'], true)) ?></div>
      </div>
      <div class="d-flex gap-1">
        <?php if ($n['link']): ?><a class="btn btn-sm btn-gg-ghost" href="<?= e(url('notifications/open.php?id=' . $n['id'])) ?>">Ouvrir</a><?php endif; ?>
        <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="toggle"><input type="hidden" name="id" value="<?= (int) $n['id'] ?>"><input type="hidden" name="f" value="<?= e($filter) ?>">
          <button class="btn btn-sm btn-gg-ghost" title="<?= $n['is_read'] ? 'Marquer non lue' : 'Marquer lue' ?>" aria-label="<?= $n['is_read'] ? 'Marquer non lue' : 'Marquer lue' ?>"><?= icon($n['is_read'] ? 'mail' : 'mail-open') ?></button></form>
      </div>
    </li>
  <?php endforeach; ?></ul><?php endif; ?>
</div>
<?php app_end($u);
