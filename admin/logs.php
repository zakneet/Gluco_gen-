<?php
declare(strict_types=1);
require dirname(__DIR__) . '/includes/app.php';

use GlucoGen\Services\ActivityLog;
use GlucoGen\Services\Auth;
use GlucoGen\Services\Database;

$u = Auth::require('admin');
$event = (string) input('event', '');
$role = in_array(input('role'), ['patient', 'doctor', 'admin'], true) ? (string) input('role') : '';
$from = DateTime::createFromFormat('Y-m-d', (string) input('from', '')) ? (string) input('from') : '';
$page = max(1, input_int('page', 1));
$where = ['1=1'];
$params = [];
if ($event !== '' && preg_match('/^[a-z_]+$/', $event)) { $where[] = 'l.event_type = ?'; $params[] = $event; }
if ($role) { $where[] = 'u.role = ?'; $params[] = $role; }
if ($from) { $where[] = 'l.created_at >= ?'; $params[] = $from . ' 00:00:00'; }
$w = implode(' AND ', $where);
$total = (int) Database::value("SELECT COUNT(*) FROM activity_logs l LEFT JOIN users u ON u.id = l.user_id WHERE $w", $params);
$per = 50;
$rows = Database::all("SELECT l.*, u.first_name, u.last_name, u.role FROM activity_logs l LEFT JOIN users u ON u.id = l.user_id WHERE $w ORDER BY l.id DESC LIMIT $per OFFSET " . (($page - 1) * $per), $params);
$types = array_column(Database::all('SELECT DISTINCT event_type FROM activity_logs ORDER BY event_type'), 'event_type');
$pages = max(1, (int) ceil($total / $per));
$qs = fn(int $p) => '?' . http_build_query(['event' => $event, 'role' => $role, 'from' => $from, 'page' => $p]);

app_start($u, 'Journal d’activité', 'logs', $total . ' événement(s)');
?>
<div class="gg-page-head"><div><h1>Journal d’activité</h1><p>Traçabilité des actions importantes. Aucun mot de passe, jeton ni contenu clinique n’est enregistré dans ce journal : seuls des identifiants et métadonnées techniques le sont.</p></div></div>
<div class="gg-card">
  <form class="gg-toolbar" method="get">
    <select class="form-select" name="event" style="max-width:260px" aria-label="Type d’événement"><option value="">Tous les événements</option><?php foreach ($types as $t): ?><option value="<?= e($t) ?>" <?= $event === $t ? 'selected' : '' ?>><?= e(ActivityLog::eventLabel($t)) ?></option><?php endforeach; ?></select>
    <select class="form-select" name="role" style="max-width:190px" aria-label="Rôle"><option value="">Tous les rôles</option><?php foreach (['patient', 'doctor', 'admin'] as $r): ?><option value="<?= $r ?>" <?= $role === $r ? 'selected' : '' ?>><?= e(label('role', $r)) ?></option><?php endforeach; ?></select>
    <input class="form-control" type="date" name="from" value="<?= e($from) ?>" style="max-width:180px" aria-label="Depuis le">
    <button class="btn btn-gg-navy"><?= icon('filter') ?>Filtrer</button><a class="btn btn-gg-ghost" href="?">Réinitialiser</a>
  </form>
  <?php if (!$rows): echo empty_state('scroll-text', 'Aucun événement', 'Aucun événement ne correspond aux filtres.'); else: ?>
  <div class="gg-table-wrap"><table class="gg-table"><thead><tr><th>Date</th><th>Événement</th><th>Utilisateur</th><th>Entité</th><th>Métadonnées</th><th>IP</th></tr></thead><tbody>
    <?php foreach ($rows as $l): ?><tr>
      <td class="small text-nowrap"><?= e(fr_short_date($l['created_at'], true)) ?></td>
      <td><span class="gg-badge gg-badge-<?= str_contains($l['event_type'], 'refuse') || str_contains($l['event_type'], 'echec') ? 'rose' : 'slate' ?>"><?= e(ActivityLog::eventLabel($l['event_type'])) ?></span></td>
      <td class="small"><?= $l['first_name'] ? e($l['first_name'] . ' ' . $l['last_name']) . '<br><span class="text-muted">' . e(label('role', $l['role'])) . '</span>' : '<span class="text-muted">Anonyme</span>' ?></td>
      <td class="small gg-mono"><?= $l['entity_type'] ? e($l['entity_type'] . ($l['entity_id'] ? ' #' . $l['entity_id'] : '')) : '' ?></td>
      <td class="small gg-mono" style="max-width:320px;word-break:break-all"><?= e((string) $l['metadata']) ?></td>
      <td class="small gg-mono"><?= e($l['ip_address']) ?></td></tr><?php endforeach; ?>
  </tbody></table></div>
  <div class="d-flex justify-content-between align-items-center mt-3"><span class="small text-muted">Page <?= $page ?> sur <?= $pages ?></span>
    <div class="d-flex gap-2"><?php if ($page > 1): ?><a class="btn btn-sm btn-gg-ghost" href="<?= e($qs($page - 1)) ?>"><?= icon('chevron-left') ?>Précédent</a><?php endif; ?><?php if ($page < $pages): ?><a class="btn btn-sm btn-gg-ghost" href="<?= e($qs($page + 1)) ?>">Suivant<?= icon('chevron-right') ?></a><?php endif; ?></div></div>
  <?php endif; ?>
</div>
<?php app_end($u);
