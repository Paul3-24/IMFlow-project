<?php
/**
 * System settings: general options, departments, material types and review criteria.
 */
require __DIR__ . '/../../includes/bootstrap.php';
$user = require_perm('settings.manage');
$tab = in_array($_GET['tab'] ?? '', ['general', 'departments', 'types', 'criteria'], true) ? $_GET['tab'] : 'general';
$errors = [];

if (is_post()) {
    verify_csrf();
    $form = $_POST['form'] ?? '';
    try {
        switch ($form) {
            case 'general':
                // AI settings have their own page (app/admin/ai-settings.php)
                $rows = db_all("SELECT * FROM system_settings WHERE key NOT LIKE 'ai\\_%'");
                foreach ($rows as $s) {
                    $v = $s['input_type'] === 'bool' ? (!empty($_POST['s'][$s['key']]) ? '1' : '0') : trim((string) ($_POST['s'][$s['key']] ?? $s['value']));
                    if ($s['input_type'] === 'number' && (!preg_match('/^\d+$/', $v) || (int) $v < 1 || (int) $v > 500)) {
                        throw new InvalidArgumentException("{$s['label']} must be a whole number between 1 and 500.");
                    }
                    if (in_array($s['key'], ['allowed_extensions', 'supporting_extensions'], true)) {
                        $list = array_filter(array_map(fn($x) => strtolower(trim($x)), explode(',', $v)));
                        $bad = array_diff($list, array_keys(MIME_WHITELIST));
                        if (!$list || $bad) throw new InvalidArgumentException("{$s['label']}: supported types are " . implode(', ', array_keys(MIME_WHITELIST)) . '.');
                        $v = implode(',', $list);
                    }
                    if ($s['key'] === 'contact_email' && $v !== '' && !filter_var($v, FILTER_VALIDATE_EMAIL)) throw new InvalidArgumentException('Enter a valid IMDC contact email.');
                    if ($v !== $s['value']) {
                        db_exec('UPDATE system_settings SET value = :v, updated_by = :u, updated_at = now() WHERE key = :k', ['v' => $v, 'u' => $user['id'], 'k' => $s['key']]);
                    }
                }
                log_activity('settings.updated', 'settings', null);
                flash('success', 'Settings saved.');
                break;
            case 'department':
                $did = int_param('id');
                $code = strtoupper(trim((string) ($_POST['code'] ?? '')));
                $name = trim((string) ($_POST['name'] ?? ''));
                if (!preg_match('/^[A-Z0-9\-]{2,20}$/', $code) || mb_strlen($name) < 3) throw new InvalidArgumentException('Enter a code (2–20 letters/numbers) and a name.');
                if (db_val('SELECT 1 FROM departments WHERE (upper(code) = :c OR lower(name) = lower(:n)) AND id <> :id', ['c' => $code, 'n' => $name, 'id' => $did])) throw new InvalidArgumentException('A department with that code or name already exists.');
                if ($did) db_exec('UPDATE departments SET code = :c, name = :n, is_active = :a WHERE id = :id', ['c' => $code, 'n' => $name, 'a' => !empty($_POST['is_active']), 'id' => $did]);
                else db_exec('INSERT INTO departments (code, name) VALUES (:c, :n)', ['c' => $code, 'n' => $name]);
                log_activity('department.saved', 'department', $did ?: null, ['code' => $code]);
                flash('success', 'Department saved.');
                break;
            case 'type':
                $tid = int_param('id');
                $name = trim((string) ($_POST['name'] ?? ''));
                if (mb_strlen($name) < 3 || mb_strlen($name) > 80) throw new InvalidArgumentException('Material type name must be 3–80 characters.');
                if (db_val('SELECT 1 FROM material_types WHERE lower(name) = lower(:n) AND id <> :id', ['n' => $name, 'id' => $tid])) throw new InvalidArgumentException('That material type already exists.');
                if ($tid) db_exec('UPDATE material_types SET name = :n, is_active = :a WHERE id = :id', ['n' => $name, 'a' => !empty($_POST['is_active']), 'id' => $tid]);
                else db_exec('INSERT INTO material_types (name) VALUES (:n)', ['n' => $name]);
                log_activity('materialtype.saved', 'material_type', $tid ?: null);
                flash('success', 'Material type saved.');
                break;
            case 'criterion':
                $cid = int_param('id');
                $name = trim((string) ($_POST['name'] ?? ''));
                $desc = trim((string) ($_POST['description'] ?? ''));
                $max = int_param('max_score', 5);
                $weight = (float) ($_POST['weight'] ?? 1);
                $order = int_param('sort_order');
                $guidance = trim((string) ($_POST['ai_guidance'] ?? ''));
                $code = trim(preg_replace('/[^a-z0-9]+/', '_', strtolower($name)), '_') ?: 'criterion';
                if (mb_strlen($name) < 3) throw new InvalidArgumentException('Criterion name is required.');
                if ($max < 2 || $max > 10) throw new InvalidArgumentException('Max score must be between 2 and 10.');
                if ($weight <= 0 || $weight > 10) throw new InvalidArgumentException('Weight must be between 0.1 and 10.');
                if (mb_strlen($guidance) > 1000) throw new InvalidArgumentException('AI guidance is limited to 1,000 characters.');
                if (db_val('SELECT 1 FROM evaluation_criteria WHERE lower(name) = lower(:n) AND id <> :id', ['n' => $name, 'id' => $cid])) throw new InvalidArgumentException('A criterion with that name already exists.');
                $params = ['n' => $name, 'd' => $desc ?: null, 'm' => $max, 'w' => (string) $weight, 'o' => $order, 'g' => $guidance ?: null, 'ai' => !empty($_POST['use_for_ai'])];
                if ($cid) db_exec('UPDATE evaluation_criteria SET name = :n, description = :d, max_score = :m, weight = :w, sort_order = :o, ai_guidance = :g, use_for_ai = :ai, is_active = :a WHERE id = :id', $params + ['a' => !empty($_POST['is_active']), 'id' => $cid]);
                else {
                    $base = substr($code, 0, 34);
                    $code = $base;
                    for ($i = 2; db_val('SELECT 1 FROM evaluation_criteria WHERE code = :c', ['c' => $code]); $i++) $code = $base . '_' . $i;
                    db_exec('INSERT INTO evaluation_criteria (code, name, description, max_score, weight, sort_order, ai_guidance, use_for_ai) VALUES (:c, :n, :d, :m, :w, :o, :g, :ai)', $params + ['c' => $code]);
                }
                log_activity('criteria.saved', 'criterion', $cid ?: null);
                flash('success', 'Review criterion saved.');
                break;
        }
    } catch (InvalidArgumentException $e) {
        flash('danger', $e->getMessage());
    }
    redirect('app/admin/settings.php', ['tab' => $tab]);
}

$settings = db_all('SELECT s.*, u.first_name, u.last_name FROM system_settings s LEFT JOIN users u ON u.id = s.updated_by ORDER BY s.key');
$groups = [
    'Campus & contact' => ['site_name', 'campus_name', 'contact_email', 'contact_phone', 'contact_address'],
    'Uploads' => ['max_upload_mb', 'allowed_extensions', 'supporting_extensions', 'max_supporting_files'],
    'Workflow' => ['review_due_days', 'auto_archive'],
    'Accounts & system' => ['campus_email_domain', 'demo_mode', 'mail_enabled'],
];
$byKey = array_column($settings, null, 'key');
$departments = db_all('SELECT d.*, (SELECT count(*) FROM instructional_materials m WHERE m.department_id = d.id) AS used FROM departments d ORDER BY d.name');
$types = db_all('SELECT t.*, (SELECT count(*) FROM instructional_materials m WHERE m.material_type_id = t.id) AS used FROM material_types t ORDER BY t.name');
$criteria = db_all('SELECT * FROM evaluation_criteria ORDER BY sort_order, id');

$pageTitle = 'System Settings';
$pageDesc = 'Configure IMFlow for the IMDC.';
$activeNav = 'settings';
$breadcrumbs = [['System Settings', null]];
require APP_ROOT . '/includes/layout/app_top.php';
$phpLimit = ini_get('upload_max_filesize');
?>
<div class="card-x">
    <nav class="tabs-x">
        <?php foreach (['general' => ['sliders', 'General'], 'departments' => ['building', 'Departments'], 'types' => ['collection', 'Material types'], 'criteria' => ['list-check', 'Evaluation criteria']] as $k => [$ic, $l]): ?>
            <a class="<?= $tab === $k ? 'on' : '' ?>" href="?tab=<?= $k ?>"><i class="bi bi-<?= $ic ?>"></i><?= $l ?></a>
        <?php endforeach; ?>
        <a href="<?= e(url('app/admin/ai-settings.php')) ?>"><i class="bi bi-stars"></i>IMFlow AI</a>
    </nav>
    <div class="card-body">
    <?php if ($tab === 'general'): ?>
        <form method="post"><?= csrf_field() ?><input type="hidden" name="form" value="general">
            <?php foreach ($groups as $g => $keys): ?>
                <h3 class="h6 small-caps text-muted mt-3 mb-1"><?= e($g) ?></h3>
                <?php foreach ($keys as $k): if (!isset($byKey[$k])) continue; $s = $byKey[$k]; ?>
                    <div class="setting-row">
                        <label class="fw-semibold small" for="s_<?= e($k) ?>"><?= e($s['label']) ?>
                            <?php if ($k === 'max_upload_mb'): ?><span class="d-block text-muted fw-normal">PHP currently allows <?= e($phpLimit) ?> per file (upload_max_filesize)</span><?php endif; ?>
                            <?php if ($k === 'demo_mode'): ?><span class="d-block text-muted fw-normal">Turn off in production</span><?php endif; ?></label>
                        <div>
                            <?php if ($s['input_type'] === 'bool'): ?>
                                <div class="form-check form-switch"><input class="form-check-input" type="checkbox" role="switch" id="s_<?= e($k) ?>" name="s[<?= e($k) ?>]" value="1" <?= $s['value'] === '1' ? 'checked' : '' ?>></div>
                            <?php else: ?>
                                <input class="form-control" id="s_<?= e($k) ?>" name="s[<?= e($k) ?>]" type="<?= $s['input_type'] === 'number' ? 'number' : 'text' ?>" value="<?= e($s['value']) ?>" <?= $s['input_type'] === 'number' ? 'min="1" max="500"' : 'maxlength="255"' ?>>
                            <?php endif; ?>
                        </div>
                    </div>
                <?php endforeach; ?>
            <?php endforeach; ?>
            <div class="text-end mt-3"><button class="btn btn-primary"><i class="bi bi-check2"></i>Save settings</button></div>
        </form>

    <?php elseif ($tab === 'departments'): ?>
        <div class="table-responsive"><table class="table table-x">
            <thead><tr><th>Code</th><th>Name</th><th>Materials</th><th>Active</th><th></th></tr></thead>
            <tbody>
            <?php foreach ($departments as $d): ?>
                <tr><td colspan="5" class="p-0">
                    <form method="post" class="d-flex flex-wrap align-items-center gap-2 px-3 py-2"><?= csrf_field() ?><input type="hidden" name="form" value="department"><input type="hidden" name="id" value="<?= (int) $d['id'] ?>">
                        <input class="form-control form-control-sm" style="width:110px" name="code" value="<?= e($d['code']) ?>" required aria-label="Code">
                        <input class="form-control form-control-sm flex-grow-1" style="min-width:220px;width:auto" name="name" value="<?= e($d['name']) ?>" required aria-label="Name">
                        <span class="chip"><?= (int) $d['used'] ?> materials</span>
                        <div class="form-check form-switch m-0"><input class="form-check-input" type="checkbox" name="is_active" value="1" <?= $d['is_active'] ? 'checked' : '' ?> aria-label="Active"></div>
                        <button class="btn btn-sm btn-light">Save</button>
                    </form>
                </td></tr>
            <?php endforeach; ?>
            </tbody>
        </table></div>
        <form method="post" class="d-flex flex-wrap gap-2 mt-3 p-3 rounded-3" style="background:var(--bg)" data-validate><?= csrf_field() ?><input type="hidden" name="form" value="department">
            <input class="form-control" style="width:130px" name="code" placeholder="Code" required maxlength="20" aria-label="New department code">
            <input class="form-control flex-grow-1" style="width:auto" name="name" placeholder="Department name" required aria-label="New department name">
            <button class="btn btn-primary"><i class="bi bi-plus-lg"></i>Add department</button>
        </form>

    <?php elseif ($tab === 'types'): ?>
        <?php foreach ($types as $t): ?>
            <form method="post" class="d-flex flex-wrap align-items-center gap-2 py-2 border-bottom"><?= csrf_field() ?><input type="hidden" name="form" value="type"><input type="hidden" name="id" value="<?= (int) $t['id'] ?>">
                <input class="form-control form-control-sm flex-grow-1" style="width:auto" name="name" value="<?= e($t['name']) ?>" required aria-label="Type name">
                <span class="chip"><?= (int) $t['used'] ?> materials</span>
                <div class="form-check form-switch m-0"><input class="form-check-input" type="checkbox" name="is_active" value="1" <?= $t['is_active'] ? 'checked' : '' ?> aria-label="Active"></div>
                <button class="btn btn-sm btn-light">Save</button>
            </form>
        <?php endforeach; ?>
        <form method="post" class="d-flex gap-2 mt-3 p-3 rounded-3" style="background:var(--bg)" data-validate><?= csrf_field() ?><input type="hidden" name="form" value="type">
            <input class="form-control" name="name" placeholder="New material type, e.g. Activity Sheet" required aria-label="New material type"><button class="btn btn-primary text-nowrap"><i class="bi bi-plus-lg"></i>Add type</button>
        </form>

    <?php else: ?>
        <p class="small text-muted">Reviewers score each active criterion. The overall score is the weighted average, expressed out of 100. Criteria marked "AI" are offered to the AI preliminary evaluation; the AI guidance tells it what to look for. AI never sets official scores.</p>
        <?php foreach (array_merge($criteria, [null]) as $c): ?>
            <form method="post" class="p-3 mb-3 rounded-3 border" <?= $c ? '' : 'style="background:var(--bg)"' ?> data-validate><?= csrf_field() ?><input type="hidden" name="form" value="criterion"><input type="hidden" name="id" value="<?= (int) ($c['id'] ?? 0) ?>">
                <?php if (!$c): ?><b class="d-block mb-2">Add a criterion</b><?php endif; ?>
                <div class="row g-2 align-items-end">
                    <div class="col-md-4 field"><label class="form-label small">Name</label><input class="form-control form-control-sm" name="name" value="<?= e($c['name'] ?? '') ?>" required></div>
                    <div class="col-md-4 field"><label class="form-label small">Description</label><input class="form-control form-control-sm" name="description" value="<?= e($c['description'] ?? '') ?>"></div>
                    <div class="col-4 col-md-1"><label class="form-label small">Max</label><input class="form-control form-control-sm" type="number" min="2" max="10" name="max_score" value="<?= (int) ($c['max_score'] ?? 5) ?>"></div>
                    <div class="col-4 col-md-1"><label class="form-label small">Weight</label><input class="form-control form-control-sm" type="number" min="0.1" max="10" step="0.1" name="weight" value="<?= e($c['weight'] ?? '1') ?>"></div>
                    <div class="col-4 col-md-1"><label class="form-label small">Order</label><input class="form-control form-control-sm" type="number" name="sort_order" value="<?= (int) ($c['sort_order'] ?? count($criteria) + 1) ?>"></div>
                    <div class="col-md-1 d-flex gap-2 align-items-center">
                        <?php if ($c): ?><div class="form-check form-switch m-0" title="Active on the review form"><input class="form-check-input" type="checkbox" name="is_active" value="1" <?= $c['is_active'] ? 'checked' : '' ?> aria-label="Active"></div><?php endif; ?>
                        <button class="btn btn-sm <?= $c ? 'btn-light' : 'btn-primary' ?>"><?= $c ? 'Save' : 'Add' ?></button>
                    </div>
                    <div class="col-md-10 field"><label class="form-label small">AI guidance <span class="text-muted">(what the AI should look for)</span></label><input class="form-control form-control-sm" name="ai_guidance" maxlength="1000" value="<?= e($c['ai_guidance'] ?? '') ?>"></div>
                    <div class="col-md-2 d-flex align-items-end"><div class="form-check m-0"><input class="form-check-input" type="checkbox" name="use_for_ai" value="1" id="ai<?= (int) ($c['id'] ?? 0) ?>" <?= ($c['use_for_ai'] ?? true) ? 'checked' : '' ?>><label class="form-check-label small" for="ai<?= (int) ($c['id'] ?? 0) ?>">Use for AI</label></div></div>
                </div>
            </form>
        <?php endforeach; ?>
    <?php endif; ?>
    </div>
</div>
<?php require APP_ROOT . '/includes/layout/app_bottom.php';
