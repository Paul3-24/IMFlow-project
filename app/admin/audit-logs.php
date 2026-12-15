<?php
/**
 * Audit log viewer.
 */
require __DIR__ . '/../../includes/bootstrap.php';
$user = require_perm('audit.view');

$where = [];
$params = [];
$q = trim((string) ($_GET['q'] ?? ''));
if ($q !== '') { $where[] = "((u.first_name || ' ' || u.last_name) ILIKE :q OR l.action ILIKE :q OR l.ip_address ILIKE :q OR CAST(l.details AS text) ILIKE :q)"; $params['q'] = "%$q%"; }
$group = (string) ($_GET['group'] ?? '');
if (preg_match('/^[a-z]+$/', $group)) { $where[] = 'l.action LIKE :g'; $params['g'] = $group . '.%'; }
if ($uid = int_param('user')) { $where[] = 'l.user_id = :u'; $params['u'] = $uid; }
foreach (['from' => '>=', 'to' => '<'] as $k => $op) {
    $v = (string) ($_GET[$k] ?? '');
    if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $v)) { $where[] = "l.created_at $op " . ($k === 'to' ? "(CAST(:$k AS date) + 1)" : ":$k"); $params[$k] = $v; }
}
$w = $where ? ' WHERE ' . implode(' AND ', $where) : '';
$from = ' FROM activity_logs l LEFT JOIN users u ON u.id = l.user_id';
$p = paginate((int) db_val('SELECT count(*)' . $from . $w, $params), 30);
$rows = db_all('SELECT l.*, u.first_name, u.last_name' . $from . $w . " ORDER BY l.created_at DESC LIMIT {$p['per']} OFFSET {$p['offset']}", $params);
$groups = array_column(db_all("SELECT DISTINCT split_part(action, '.', 1) AS g FROM activity_logs ORDER BY 1"), 'g');

$pageTitle = 'Audit Logs';
$pageDesc = 'Who did what, and when — a record of important actions in IMFlow.';
$activeNav = 'audit';
$breadcrumbs = [['Audit Logs', null]];
require APP_ROOT . '/includes/layout/app_top.php';
$tones = ['auth' => 'info', 'submission' => 'primary', 'review' => 'purple', 'approval' => 'success', 'archive' => 'dark', 'security' => 'danger', 'user' => 'warning', 'settings' => 'secondary'];
?>
<div class="card-x">
    <form class="filters" method="get">
        <div class="input-icon grow"><i class="bi bi-search"></i><input class="form-control w-100" type="search" name="q" value="<?= e($q) ?>" placeholder="Search user, action, IP or details…" aria-label="Search logs"></div>
        <select class="form-select" name="group" aria-label="Category"><option value="">All categories</option><?php foreach ($groups as $g): ?><option value="<?= e($g) ?>" <?= $group === $g ? 'selected' : '' ?>><?= e(ucfirst($g)) ?></option><?php endforeach; ?></select>
        <input class="form-control" type="date" name="from" value="<?= e($_GET['from'] ?? '') ?>" aria-label="From date">
        <input class="form-control" type="date" name="to" value="<?= e($_GET['to'] ?? '') ?>" aria-label="To date">
        <button class="btn btn-light"><i class="bi bi-funnel"></i>Filter</button>
    </form>
    <?php if (!$rows): ?><?= empty_state('No log entries', 'Nothing matches these filters.', 'journal-text') ?><?php else: ?>
    <div class="table-responsive"><table class="table table-x">
        <thead><tr><th>When</th><th>User</th><th>Action</th><th>Target</th><th>Details</th><th>IP address</th></tr></thead>
        <tbody>
        <?php foreach ($rows as $l): $g = explode('.', $l['action'])[0]; $d = $l['details'] ? json_decode($l['details'], true) : []; ?>
            <tr>
                <td class="small text-nowrap"><?= e(fmt_datetime($l['created_at'])) ?></td>
                <td class="text-nowrap"><?= $l['first_name'] ? e(full_name($l)) : '<span class="text-muted">—</span>' ?></td>
                <td><span class="status-badge tone-<?= $tones[$g] ?? 'secondary' ?>"><?= e(activity_label($l['action'])) ?></span></td>
                <td class="small"><?php if ($l['entity_type'] === 'submission' && $l['entity_id']): ?><a href="<?= e(submission_link((int) $l['entity_id'])) ?>">Submission #<?= (int) $l['entity_id'] ?></a><?php elseif ($l['entity_type']): ?><?= e(ucfirst($l['entity_type'])) ?><?= $l['entity_id'] ? ' #' . (int) $l['entity_id'] : '' ?><?php endif; ?></td>
                <td class="small text-muted" style="max-width:280px"><?php foreach ($d as $k => $v): ?><span class="me-2"><b><?= e($k) ?>:</b> <?= e(is_scalar($v) ? (is_bool($v) ? ($v ? 'yes' : 'no') : $v) : json_encode($v)) ?></span><?php endforeach; ?></td>
                <td class="small text-muted"><?= e($l['ip_address']) ?></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table></div>
    <?= pagination_links($p) ?>
    <?php endif; ?>
</div>
<?php require APP_ROOT . '/includes/layout/app_bottom.php';
