<?php
/**
 * Authenticated layout – top half.
 * Expects: $pageTitle, optional $pageDesc, $breadcrumbs [[label, url|null]], $activeNav, $pageActions (html), $useCharts
 */
$user = current_user();
$pageTitle = $pageTitle ?? 'IMFlow';
$breadcrumbs = $breadcrumbs ?? [];
$activeNav = $activeNav ?? '';
$layoutUnread = unread_notification_count((int) $user['id']);
$layoutNotifs = recent_notifications((int) $user['id'], 6);
$layoutCounts = [];
if ($user['role'] === 'reviewer') {
    $layoutCounts['pending'] = (int) db_val("SELECT count(*) FROM reviewer_assignments ra JOIN reviewers r ON r.id = ra.reviewer_id
        WHERE r.user_id = :u AND ra.status IN ('assigned','in_progress')", ['u' => $user['id']]);
} elseif ($user['role'] === 'admin') {
    $layoutCounts['approvals'] = (int) db_val("SELECT count(DISTINCT s.id) FROM submissions s WHERE s.status IN ('under_review','resubmitted')
        AND EXISTS (SELECT 1 FROM reviews r WHERE r.submission_id = s.id AND r.status = 'submitted')
        AND NOT EXISTS (SELECT 1 FROM reviewer_assignments ra JOIN revisions v ON v.id = ra.revision_id
                        WHERE ra.submission_id = s.id AND v.version_no = s.current_version AND ra.status IN ('assigned','in_progress'))");
}
if (in_array($user['role'], ['admin', 'staff'], true)) {
    $layoutCounts['faculty'] = (int) db_val("SELECT count(*) FROM users WHERE status = 'pending'");
    $layoutCounts['submissions'] = (int) db_val("SELECT count(*) FROM submissions WHERE status IN ('submitted','resubmitted','initial_checking','awaiting_assignment')");
}
$layoutCounts['notifications'] = $layoutUnread;
?><!doctype html>
<html lang="en">
<head>
<?= page_head($pageTitle) ?>
</head>
<body class="app">
<a href="#main" class="visually-hidden-focusable">Skip to content</a>
<script src="<?= e(asset('js/early.js')) ?>"></script>

<aside class="app-sidebar" id="sidebar" aria-label="Main navigation">
    <div class="sb-head"><?= brand('', false, url('app/dashboard.php')) ?></div>
    <nav class="sb-nav">
        <div class="sb-label"><?= e($user['role_label']) ?> workspace</div>
        <?php foreach (nav_items() as [$navKey, $navLabel, $navIcon, $navHref]): ?>
            <a class="sb-link<?= $activeNav === $navKey ? ' active' : '' ?>" href="<?= e(url($navHref)) ?>" title="<?= e($navLabel) ?>"<?= $activeNav === $navKey ? ' aria-current="page"' : '' ?>>
                <i class="bi bi-<?= e($navIcon) ?>"></i><span><?= e($navLabel) ?></span>
                <?php if (!empty($layoutCounts[$navKey])): ?><b class="count"><?= (int) $layoutCounts[$navKey] ?></b><?php endif; ?>
            </a>
        <?php endforeach; ?>
        <?php if ($user['role'] === 'admin'): ?>
            <div class="sb-label mt-3">Account</div>
            <a class="sb-link<?= $activeNav === 'notifications' ? ' active' : '' ?>" href="<?= e(url('app/notifications.php')) ?>" title="Notifications"><i class="bi bi-bell"></i><span>Notifications</span><?php if ($layoutUnread): ?><b class="count"><?= $layoutUnread ?></b><?php endif; ?></a>
            <a class="sb-link<?= $activeNav === 'profile' ? ' active' : '' ?>" href="<?= e(url('app/profile.php')) ?>" title="My Profile"><i class="bi bi-person-circle"></i><span>My Profile</span></a>
        <?php endif; ?>
    </nav>
    <div class="sb-foot">
        <div class="sb-user">
            <?= avatar($user) ?>
            <div class="meta"><b><?= e(full_name($user)) ?></b><small><?= e($user['role_label']) ?></small></div>
        </div>
    </div>
</aside>
<div class="sb-backdrop" data-sidebar-close></div>

<div class="app-main">
    <header class="app-topbar">
        <button class="topbar-btn" type="button" data-sidebar-toggle aria-label="Toggle navigation"><i class="bi bi-layout-sidebar"></i></button>
        <form class="search d-none d-md-block" action="<?= e(url($user['role'] === 'reviewer' ? 'app/reviews.php' : 'app/submissions.php')) ?>" method="get" role="search">
        </form>
        <div class="ms-auto d-flex align-items-center gap-2">
            <div class="dropdown">
                <button class="topbar-btn" type="button" data-bs-toggle="dropdown" data-bs-auto-close="outside" aria-expanded="false" aria-label="Notifications (<?= $layoutUnread ?> unread)">
                    <i class="bi bi-bell"></i><?php if ($layoutUnread): ?><span class="dot" data-unread-count><?= $layoutUnread > 99 ? '99+' : $layoutUnread ?></span><?php endif; ?>
                </button>
                <div class="dropdown-menu dropdown-menu-end notif-menu">
                    <div class="head"><b>Notifications</b>
                        <?php if ($layoutUnread): ?><button class="btn btn-sm btn-link p-0" type="button" data-mark-all-read>Mark all read</button><?php endif; ?>
                    </div>
                    <div class="list">
                        <?php if (!$layoutNotifs): ?>
                            <div class="p-4 text-center text-muted small">You're all caught up.</div>
                        <?php endif; ?>
                        <?php foreach ($layoutNotifs as $layoutN): [$layoutIc, $layoutTone] = notification_icon($layoutN['type']); ?>
                            <a class="notif-item<?= $layoutN['is_read'] ? '' : ' unread' ?>" href="<?= e(url('app/notifications.php', ['open' => $layoutN['id']])) ?>">
                                <span class="ic tone-<?= e($layoutTone) ?>"><i class="bi bi-<?= e($layoutIc) ?>"></i></span>
                                <span><b><?= e($layoutN['title']) ?></b><p><?= e($layoutN['message']) ?></p><small><?= e(time_ago($layoutN['created_at'])) ?></small></span>
                            </a>
                        <?php endforeach; ?>
                    </div>
                    <a class="foot" href="<?= e(url('app/notifications.php')) ?>">View all notifications</a>
                </div>
            </div>
            <div class="dropdown">
                <button class="profile-btn" type="button" data-bs-toggle="dropdown" aria-expanded="false">
                    <?= avatar($user, '', 'sm') ?>
                    <span class="meta"><b><?= e($user['first_name']) ?></b><small><?= e($user['role_label']) ?></small></span>
                    <i class="bi bi-chevron-down small text-muted"></i>
                </button>
                <ul class="dropdown-menu dropdown-menu-end">
                    <li class="px-3 py-2 small"><b class="d-block"><?= e(full_name($user)) ?></b><span class="text-muted"><?= e($user['email']) ?></span></li>
                    <li><hr class="dropdown-divider"></li>
                    <li><a class="dropdown-item" href="<?= e(url('app/profile.php')) ?>"><i class="bi bi-person"></i>My profile</a></li>
                    <li><a class="dropdown-item" href="<?= e(url('app/notifications.php')) ?>"><i class="bi bi-bell"></i>Notifications</a></li>
                    <?php if (can('settings.manage')): ?><li><a class="dropdown-item" href="<?= e(url('app/admin/settings.php')) ?>"><i class="bi bi-sliders"></i>System settings</a></li><?php endif; ?>
                    <li><hr class="dropdown-divider"></li>
                    <li>
                        <form method="post" action="<?= e(url('logout.php')) ?>"><?= csrf_field() ?>
                            <button class="dropdown-item text-danger" type="submit"><i class="bi bi-box-arrow-right"></i>Sign out</button>
                        </form>
                    </li>
                </ul>
            </div>
        </div>
    </header>

    <main class="app-content" id="main">
        <div class="page-head">
            <div>
                <?php if ($breadcrumbs): ?>
                    <nav aria-label="breadcrumb"><ol class="breadcrumb">
                        <li class="breadcrumb-item"><a href="<?= e(url('app/dashboard.php')) ?>"><i class="bi bi-house-door"></i></a></li>
                        <?php foreach ($breadcrumbs as $bcI => [$bcLabel, $bcHref]): ?>
                            <?php if ($bcHref && $bcI < count($breadcrumbs) - 1): ?>
                                <li class="breadcrumb-item"><a href="<?= e($bcHref) ?>"><?= e($bcLabel) ?></a></li>
                            <?php else: ?>
                                <li class="breadcrumb-item active" aria-current="page"><?= e($bcLabel) ?></li>
                            <?php endif; ?>
                        <?php endforeach; ?>
                    </ol></nav>
                <?php endif; ?>
                <h1><?= e($pageTitle) ?></h1>
                <?php if (!empty($pageDesc)): ?><p class="desc"><?= e($pageDesc) ?></p><?php endif; ?>
            </div>
            <?php if (!empty($pageActions)): ?><div class="d-flex flex-wrap gap-2"><?= $pageActions ?></div><?php endif; ?>
        </div>
        <?= flash_html() ?>
