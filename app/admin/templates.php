<?php
/**
 * BISU instructional-material templates.
 * Administrators create and manage templates; IMDC staff and reviewers can view them.
 */
require __DIR__ . '/../../includes/bootstrap.php';
$user = require_login();
if (!TemplateService::canViewAll($user)) abort(403);
$manage = TemplateService::canManage($user);

if (is_post()) {
    verify_csrf();
    try {
        $id = TemplateService::saveTemplate($user, $_POST);
        flash('success', 'Template created with a draft version. Add its requirements, upload the official file, then publish and activate it.');
        redirect('app/admin/template.php', ['id' => $id]);
    } catch (AIException $e) {
        keep_old($_POST);
        flash('danger', $e->getMessage());
        redirect('app/admin/templates.php', ['new' => 1]);
    }
}

$templates = TemplateService::all();
$types = db_all('SELECT id, name FROM material_types WHERE is_active ORDER BY name');
$covered = array_column(array_filter($templates, fn($t) => $t['is_active'] && $t['published_version']), 'material_type', 'material_type');

$pageTitle = 'BISU Templates';
$pageDesc = 'Official instructional-material templates and requirements used by the AI Document Analyzer.';
$activeNav = 'templates';
$breadcrumbs = [['IMFlow AI', url('app/ai/index.php')], ['BISU Templates', null]];
require APP_ROOT . '/includes/layout/app_top.php';
?>

<div class="row g-4">
    <div class="<?= $manage ? 'col-xl-8' : 'col-12' ?>">
        <div class="card-x">
            <div class="card-head"><div><h2>Templates</h2><p class="sub"><?= count($templates) ?> template(s) · <?= count($covered) ?> of <?= count($types) ?> material types have an active template</p></div></div>
            <?php if (!$templates): ?>
                <?= empty_state('No templates yet', 'Upload the official BISU template for each material type.', 'journal-richtext') ?>
            <?php else: ?>
            <div class="table-responsive"><table class="table table-x align-middle mb-0">
                <thead><tr><th>Template</th><th>Material type</th><th>Published version</th><th>Status</th><th class="text-end">Reports</th></tr></thead>
                <tbody>
                <?php foreach ($templates as $t): ?>
                    <tr>
                        <td><a class="fw-semibold" href="<?= e(url('app/admin/template.php', ['id' => $t['id']])) ?>"><?= e($t['name']) ?></a>
                            <?php if ($t['is_demo']): ?><span class="status-badge tone-warning ms-1"><i class="bi bi-cone-striped"></i>Demonstration data</span><?php endif; ?>
                            <span class="d-block small text-muted"><?= (int) $t['version_count'] ?> version(s)</span></td>
                        <td><?= e($t['material_type']) ?></td>
                        <td><?= $t['published_version'] ? e($t['published_version']) : '<span class="text-muted">None yet</span>' ?></td>
                        <td><?= $t['is_active'] ? '<span class="status-badge tone-success"><i class="bi bi-toggle-on"></i>Active</span>' : '<span class="status-badge tone-secondary"><i class="bi bi-toggle-off"></i>Inactive</span>' ?></td>
                        <td class="text-end"><?= (int) $t['analysis_count'] ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table></div>
            <?php endif; ?>
        </div>
        <div class="card-x mt-4"><div class="card-head"><h2>Coverage by material type</h2></div><div class="card-body d-flex flex-wrap gap-2">
            <?php foreach ($types as $ty): ?>
                <span class="status-badge tone-<?= isset($covered[$ty['name']]) ? 'success' : 'secondary' ?>"><i class="bi bi-<?= isset($covered[$ty['name']]) ? 'check2' : 'dash' ?>"></i><?= e($ty['name']) ?></span>
            <?php endforeach; ?>
            <p class="small text-muted w-100 mb-0 mt-2">Material types without an active template get a general analysis only, with no BISU compliance claim.</p>
        </div></div>
    </div>
    <?php if ($manage): ?>
    <div class="col-xl-4">
        <form class="card-x" method="post" id="new" novalidate>
            <?= csrf_field() ?>
            <div class="card-head"><div><h2>New template</h2><p class="sub">Starts as a draft; nothing is used until you publish and activate it</p></div></div>
            <div class="card-body d-grid gap-3">
                <div><label class="form-label" for="tName">Template name<span class="req">*</span></label>
                    <input class="form-control" id="tName" name="name" maxlength="160" required value="<?= e(old('name')) ?>" placeholder="e.g. BISU Module Template"></div>
                <div><label class="form-label" for="tType">Material type<span class="req">*</span></label>
                    <select class="form-select" id="tType" name="material_type_id" required><option value="">Select…</option>
                        <?php foreach ($types as $ty): ?><option value="<?= (int) $ty['id'] ?>" <?= (string) old('material_type_id') === (string) $ty['id'] ? 'selected' : '' ?>><?= e($ty['name']) ?></option><?php endforeach; ?>
                    </select></div>
                <div><label class="form-label" for="tDesc">Description</label>
                    <textarea class="form-control" id="tDesc" name="description" rows="3" maxlength="2000"><?= e(old('description')) ?></textarea></div>
                <div class="row g-2">
                    <div class="col-6"><label class="form-label" for="tVer">First version<span class="req">*</span></label><input class="form-control" id="tVer" name="version_label" value="<?= e(old('version_label', '1.0')) ?>" maxlength="30" required></div>
                    <div class="col-6"><label class="form-label" for="tEff">Effective date</label><input class="form-control" type="date" id="tEff" name="effective_date" value="<?= e(old('effective_date')) ?>"></div>
                </div>
                <div><label class="form-label" for="tRef">Guideline reference</label><input class="form-control" id="tRef" name="guideline_reference" maxlength="255" value="<?= e(old('guideline_reference')) ?>" placeholder="e.g. IMDC Memo No. …"></div>
                <button class="btn btn-primary" type="submit"><i class="bi bi-plus-lg"></i>Create template</button>
            </div>
        </form>
    </div>
    <?php endif; ?>
</div>
<?php clear_old(); require APP_ROOT . '/includes/layout/app_bottom.php';
