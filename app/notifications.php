<?php
/**
 * Notification center with read/unread status.
 */
require __DIR__ . '/../includes/bootstrap.php';
$user = require_login();
$uid = (int) $user['id'];

// Open a notification: mark read and follow its link (same-site links only)
if ($open = int_param('open')) {
    $n = db_one('SELECT * FROM notifications WHERE id = :id AND user_id = :u', ['id' => $open, 'u' => $uid]);
    if ($n) {
        db_exec('UPDATE notifications SET is_read = TRUE, read_at = now() WHERE id = :id AND NOT is_read', ['id' => $open]);
        if ($n['link'] && str_starts_with($n['link'], base_path() . '/') && !str_starts_with($n['link'], '//')) {
            header('Location: ' . $n['link']);
            exit;
        }
    }
    redirect('app/notifications.php');
}

if (is_post()) {
    verify_csrf();
    $action = $_POST['action'] ?? '';
    $nid = int_param('id');
    if ($action === 'read_all') {
        db_exec('UPDATE notifications SET is_read = TRUE, read_at = now() WHERE user_id = :u AND NOT is_read', ['u' => $uid]);
        flash('success', 'All notifications marked as read.');
    } elseif ($action === 'toggle' && $nid) {
        db_exec('UPDATE notifications SET is_read = NOT is_read, read_at = CASE WHEN is_read THEN NULL ELSE now() END WHERE id = :id AND user_id = :u', ['id' => $nid, 'u' => $uid]);
    } elseif ($action === 'delete' && $nid) {
        db_exec('DELETE FROM notifications WHERE id = :id AND user_id = :u', ['id' => $nid, 'u' => $uid]);
    } elseif ($action === 'clear_read') {
        $n = db_exec('DELETE FROM notifications WHERE user_id = :u AND is_read', ['u' => $uid]);
        flash('success', "Removed {$n} read notification(s).");
    }
    redirect('app/notifications.php', array_filter(['filter' => $_POST['filter'] ?? null, 'page' => $_POST['page'] ?? null]));
}

$filter = ($_GET['filter'] ?? '') === 'unread' ? 'unread' : 'all';
$where = 'user_id = :u' . ($filter === 'unread' ? ' AND NOT is_read' : '');
$p = paginate((int) db_val("SELECT count(*) FROM notifications WHERE $where", ['u' => $uid]), 20);
$rows = db_all("SELECT * FROM notifications WHERE $where ORDER BY created_at DESC LIMIT {$p['per']} OFFSET {$p['offset']}", ['u' => $uid]);
$unread = unread_notification_count($uid);
$all = (int) db_val('SELECT count(*) FROM notifications WHERE user_id = :u', ['u' => $uid]);

$pageTitle = 'Notifications';
$pageDesc = 'Updates about submissions, reviews, approvals and your account.';
$activeNav = 'notifications';
$breadcrumbs = [['Notifications', null]];
$pageActions = '';
if ($unread) {
    $pageActions .= '<form method="post">' . csrf_field() . '<input type="hidden" name="action" value="read_all"><button class="btn btn-light"><i class="bi bi-check2-all"></i>Mark all as read</button></form>';
}
if ($all > $unread) {
    $pageActions .= '<form method="post" data-confirm="Delete all read notifications?">' . csrf_field() . '<input type="hidden" name="action" value="clear_read"><button class="btn btn-light"><i class="bi bi-trash"></i>Clear read</button></form>';
}
require APP_ROOT . '/includes/layout/app_top.php';
?>
<div class="card-x">
    <nav class="tabs-x">
        <a href="?filter=all" class="<?= $filter === 'all' ? 'on' : '' ?>">All<span class="n"><?= $all ?></span></a>
        <a href="?filter=unread" class="<?= $filter === 'unread' ? 'on' : '' ?>">Unread<span class="n"><?= $unread ?></span></a>
    </nav>
    <?php if (!$rows): ?>
        <?= empty_state($filter === 'unread' ? 'No unread notifications' : 'No notifications yet', 'You will be notified when your materials or reviews move forward.', 'bell') ?>
    <?php else: ?>
        <?php foreach ($rows as $n): [$ic, $tone] = notification_icon($n['type']); ?>
            <div class="notif-item<?= $n['is_read'] ? '' : ' unread' ?> align-items-center" style="border-radius:0">
                <span class="ic tone-<?= e($tone) ?>"><i class="bi bi-<?= e($ic) ?>"></i></span>
                <a class="flex-grow-1 text-body" href="<?= e(url('app/notifications.php', ['open' => $n['id']])) ?>">
                    <b><?= e($n['title']) ?><?php if (!$n['is_read']): ?> <span class="badge rounded-pill" style="background:var(--purple-600);font-size:.6rem">NEW</span><?php endif; ?></b>
                    <p style="-webkit-line-clamp:3"><?= e($n['message']) ?></p>
                    <small><?= e(fmt_datetime($n['created_at'])) ?> · <?= e(time_ago($n['created_at'])) ?></small>
                </a>
                <div class="d-flex gap-1">
                    <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="toggle"><input type="hidden" name="id" value="<?= (int) $n['id'] ?>"><input type="hidden" name="filter" value="<?= e($filter) ?>"><input type="hidden" name="page" value="<?= (int) $p['page'] ?>">
                        <button class="btn btn-sm btn-light" title="<?= $n['is_read'] ? 'Mark as unread' : 'Mark as read' ?>" aria-label="<?= $n['is_read'] ? 'Mark as unread' : 'Mark as read' ?>"><i class="bi bi-<?= $n['is_read'] ? 'envelope' : 'envelope-open' ?>"></i></button></form>
                    <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= (int) $n['id'] ?>"><input type="hidden" name="filter" value="<?= e($filter) ?>">
                        <button class="btn btn-sm btn-light" title="Delete" aria-label="Delete notification"><i class="bi bi-trash"></i></button></form>
                </div>
            </div>
        <?php endforeach; ?>
        <?= pagination_links($p) ?>
    <?php endif; ?>
</div>
<?php require APP_ROOT . '/includes/layout/app_bottom.php';
