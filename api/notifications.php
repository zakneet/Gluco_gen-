<?php
declare(strict_types=1);
require dirname(__DIR__) . '/includes/bootstrap.php';

use GlucoGen\Services\Auth;
use GlucoGen\Services\Database;
use GlucoGen\Services\Notifier;

$u = Auth::require();
if (is_post()) {
    verify_csrf();
    if (input('action') === 'read_all') {
        Database::exec('UPDATE notifications SET is_read = 1, read_at = NOW() WHERE user_id = ? AND is_read = 0', [$u['id']]);
        json_response(['ok' => true, 'unread' => 0]);
    }
    if (input('action') === 'read') {
        Database::exec('UPDATE notifications SET is_read = 1, read_at = NOW() WHERE id = ? AND user_id = ?', [input_int('id'), $u['id']]);
        json_response(['ok' => true, 'unread' => Notifier::unreadCount($u['id'])]);
    }
    json_response(['ok' => false, 'error' => 'Action inconnue.'], 400);
}
json_response(['ok' => true, 'unread' => Notifier::unreadCount($u['id']), 'items' => array_map(fn($n) => [
    'id' => (int) $n['id'], 'title' => $n['title'], 'category' => $n['category'], 'read' => (bool) $n['is_read'], 'created_at' => $n['created_at'],
], Notifier::latest($u['id'], 10))]);
