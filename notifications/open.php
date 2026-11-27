<?php
declare(strict_types=1);
require dirname(__DIR__) . '/includes/bootstrap.php';

use GlucoGen\Services\Auth;
use GlucoGen\Services\Database;

$u = Auth::require();
$n = Database::one('SELECT * FROM notifications WHERE id = ? AND user_id = ?', [input_int('id'), $u['id']]);
if (!$n) {
    abort_not_found();
}
Database::exec('UPDATE notifications SET is_read = 1, read_at = COALESCE(read_at, NOW()) WHERE id = ?', [$n['id']]);
// Only internal relative links are stored; never redirect to an external host.
$link = (string) $n['link'];
redirect($link !== '' && preg_match('#^[a-z_]+/[a-z_]+\.php(\?[a-z_=&0-9]+)?(\#[a-z]+)?$#', $link) ? $link : 'notifications/index.php');
