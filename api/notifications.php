<?php
/**
 * REST-style notifications endpoint.
 *   GET  /api/notifications.php?count=1     → {ok, unread}
 *   GET  /api/notifications.php             → {ok, unread, items[]}
 *   POST /api/notifications.php {action: "mark_read", id} | {action: "mark_all_read"}   (X-CSRF-Token header)
 */
require __DIR__ . '/../includes/bootstrap.php';
$user = require_login();
$uid = (int) $user['id'];

if (is_post()) {
    $body = json_decode((string) file_get_contents('php://input'), true) ?: [];
    $_POST = array_merge($_POST, $body);
    verify_csrf();
    switch ($body['action'] ?? '') {
        case 'mark_read':
            db_exec('UPDATE notifications SET is_read = TRUE, read_at = now() WHERE id = :id AND user_id = :u', ['id' => (int) ($body['id'] ?? 0), 'u' => $uid]);
            break;
        case 'mark_all_read':
            db_exec('UPDATE notifications SET is_read = TRUE, read_at = now() WHERE user_id = :u AND NOT is_read', ['u' => $uid]);
            break;
        default:
            json_response(['ok' => false, 'error' => 'Unknown action'], 400);
    }
    json_response(['ok' => true, 'unread' => unread_notification_count($uid)]);
}

if (!empty($_GET['count'])) {
    json_response(['ok' => true, 'unread' => unread_notification_count($uid)]);
}
$items = array_map(fn($n) => [
    'id' => (int) $n['id'], 'type' => $n['type'], 'title' => $n['title'], 'message' => $n['message'],
    'link' => $n['link'], 'is_read' => (bool) $n['is_read'], 'created_at' => $n['created_at'],
], recent_notifications($uid, min(50, max(1, int_param('limit', 20)))));
json_response(['ok' => true, 'unread' => unread_notification_count($uid), 'items' => $items]);
