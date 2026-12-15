<?php
/**
 * In-app notifications.
 */

const NOTIFICATION_ICONS = [
    'submission_success'  => ['send-check', 'primary'],
    'submission_received' => ['inbox', 'primary'],
    'reviewer_assigned'   => ['person-check', 'info'],
    'review_completed'    => ['clipboard-check', 'info'],
    'revision_requested'  => ['arrow-repeat', 'warning'],
    'material_approved'   => ['patch-check', 'success'],
    'material_rejected'   => ['x-octagon', 'danger'],
    'material_archived'   => ['archive', 'secondary'],
    'account'             => ['person-badge', 'primary'],
    'comment'             => ['chat-left-text', 'info'],
    'system'              => ['info-circle', 'secondary'],
];

function notify(int $userId, string $type, string $title, string $message, ?string $link = null): void
{
    db_exec(
        'INSERT INTO notifications (user_id, type, title, message, link) VALUES (:u, :t, :ti, :m, :l)',
        ['u' => $userId, 't' => $type, 'ti' => mb_substr($title, 0, 160), 'm' => $message, 'l' => $link]
    );
}

/** Notify every active user holding one of the given roles. */
function notify_roles(array $roles, string $type, string $title, string $message, ?string $link = null, ?int $exceptUserId = null): void
{
    $in = implode(',', array_fill(0, count($roles), '?'));
    $ids = db_all(
        "SELECT u.id FROM users u JOIN roles r ON r.id = u.role_id WHERE u.status = 'active' AND r.name IN ($in)",
        array_values($roles)
    );
    foreach ($ids as $row) {
        if ($exceptUserId !== null && (int) $row['id'] === $exceptUserId) {
            continue;
        }
        notify((int) $row['id'], $type, $title, $message, $link);
    }
}

function unread_notification_count(int $userId): int
{
    return (int) db_val('SELECT count(*) FROM notifications WHERE user_id = :u AND NOT is_read', ['u' => $userId]);
}

function recent_notifications(int $userId, int $limit = 6): array
{
    return db_all('SELECT * FROM notifications WHERE user_id = :u ORDER BY created_at DESC LIMIT :l', ['u' => $userId, 'l' => $limit]);
}

function notification_icon(string $type): array
{
    return NOTIFICATION_ICONS[$type] ?? NOTIFICATION_ICONS['system'];
}
