<?php
/**
 * One BISU template: details, version history, official file and requirements.
 * Administrators edit draft versions; published versions are locked.
 */
require __DIR__ . '/../../includes/bootstrap.php';
$user = require_login();
if (!TemplateService::canViewAll($user)) abort(403);
$manage = TemplateService::canManage($user);
$t = TemplateService::find(int_param('id'));
if (!$t) abort(404, 'Template not found.');

if (is_post()) {
    verify_csrf();
    $vid = (int) ($_POST['version_id'] ?? 0);
    $back = ['id' => $t['id'], 'version' => $vid ?: null];
    try {
        if ($vid && !db_val('SELECT 1 FROM bisu_template_versions WHERE id = :v AND template_id = :t', ['v' => $vid, 't' => $t['id']])) {
            throw new AIException('Version not found.', 404);
        }
        switch ($_POST['action'] ?? '') {
            case 'update_template':
                TemplateService::saveTemplate($user, $_POST, (int) $t['id']);
                flash('success', 'Template details saved.');
                break;
            case 'activate':
            case 'deactivate':
                flash('success', TemplateService::setActive($user, (int) $t['id'], $_POST['action'] === 'activate'));
                break;
            case 'delete_template':
                TemplateService::deleteTemplate($user, (int) $t['id']);
                flash('success', 'Template deleted.');
                redirect('app/admin/templates.php');
            case 'new_version':
                $back['version'] = TemplateService::newVersion($user, (int) $t['id'], $_POST);
                flash('success', 'Draft version created with the requirements of the previous version. Update it, then publish.');
                break;
            case 'update_version':
                TemplateService::updateVersion($user, $vid, $_POST);
                flash('success', 'Version details saved.');
                break;
            case 'upload_file':
                $f = $_FILES['template_file'] ?? null;
                if (!$f || ($f['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) throw new AIException('Choose the official template file (PDF or DOCX).', 422);
                TemplateService::storeFile($user, $vid, $f);
                flash('success', 'Template file uploaded.');
                break;
            case 'import':
                $n = TemplateService::importFromFile($user, $vid);
                flash($n ? 'success' : 'info', $n ? "$n requirement(s) suggested from the template file. Review and edit each one against the official guideline before publishing." : 'No new requirements could be suggested from the file.');
                break;
            case 'publish':
                TemplateService::publish($user, $vid);
                flash('success', 'Version published. It is now locked' . ($t['is_active'] ? ' and the analyzer uses it.' : '. Activate the template so the analyzer uses it.'));
                break;
            case 'delete_version':
                TemplateService::deleteDraft($user, $vid);
                $back['version'] = null;
                flash('success', 'Draft version deleted.');
                break;
            case 'save_req':
                TemplateService::saveRequirement($user, $vid, $_POST, (int) ($_POST['req_id'] ?? 0) ?: null);
                flash('success', 'Requirement saved.');
                break;
            case 'delete_req':
                TemplateService::deleteRequirement($user, $vid, (int) ($_POST['req_id'] ?? 0));
                flash('success', 'Requirement deleted.');
                break;
            default:
                throw new AIException('Unknown action.', 422);
        }
    } catch (AIException $e) {
        flash('danger', $e->getMessage());
    }
    redirect('app/admin/template.php', array_filter($back));
}

$versions = TemplateService::versions((int) $t['id']);
$sel = null;
foreach ($versions as $v) if ((int) $v['id'] === int_param('version')) $sel = $v;
if (!$sel) foreach (['draft', 'published', 'retired'] as $st) { foreach ($versions as $v) if ($v['status'] === $st) { $sel = $v; break 2; } }
$reqs = $sel ? TemplateService::requirements((int) $sel['id']) : [];
$editable = $manage && $sel && $sel['status'] === 'draft';
$hasDraft = (bool) array_filter($versions, fn($v) => $v['status'] === 'draft');
$types = db_all('SELECT id, name FROM material_types WHERE is_active ORDER BY name');
$vTone = ['draft' => 'info', 'published' => 'success', 'retired' => 'secondary'];

/** The add/edit form for one requirement. */
function req_form(array $sel, ?array $r): string
{
    $p = $r['params'] ?? [];
    $val = fn(string $k, $d = '') => e((string) ($p[$k] ?? $d));
    $list = fn(string $k) => e(implode("\n", (array) ($p[$k] ?? [])));
    $sel_ = fn($a, $b) => (string) $a === (string) $b ? ' selected' : '';
    $id = $r ? 'r' . $r['id'] : 'new';
    $h = '<form method="post" class="req-form" data-req-form' . ($r ? ' data-editing="1"' : '') . ' novalidate>' . csrf_field()
        . '<input type="hidden" name="action" value="save_req"><input type="hidden" name="version_id" value="' . (int) $sel['id'] . '">' . ($r ? '<input type="hidden" name="req_id" value="' . (int) $r['id'] . '">' : '')
        . '<div class="row g-2">';
    $h .= '<div class="col-md-6"><label class="form-label" for="ct' . $id . '">How it is checked</label><select class="form-select" name="check_type" id="ct' . $id . '">';
    foreach (TemplateService::CHECK_TYPES as $k => [$label, $cat, $fields, $help]) {
        $h .= '<option value="' . $k . '" data-category="' . $cat . '" data-fields="' . e(implode(',', $fields)) . '" data-help="' . e($help) . '"' . $sel_($r['check_type'] ?? 'section_present', $k) . '>' . e($label) . '</option>';
    }
    $h .= '</select><div class="form-text" data-check-help></div></div>';
    $h .= '<div class="col-md-6"><label class="form-label" for="cat' . $id . '">Category</label><select class="form-select" name="category" id="cat' . $id . '">';
    foreach (TemplateService::CATEGORIES as $k => $label) $h .= '<option value="' . $k . '"' . $sel_($r['category'] ?? 'structure', $k) . '>' . e($label) . '</option>';
    $h .= '</select></div>';
    $h .= '<div class="col-md-8"><label class="form-label" for="nm' . $id . '">Requirement name</label><input class="form-control" name="name" id="nm' . $id . '" maxlength="160" required value="' . e($r['name'] ?? '') . '"></div>';
    $h .= '<div class="col-md-4"><label class="form-label" for="so' . $id . '">Order</label><input class="form-control" type="number" name="sort_order" id="so' . $id . '" min="0" max="32000" value="' . e((string) ($r['sort_order'] ?? '')) . '" placeholder="auto"></div>';
    $h .= '<div class="col-12"><label class="form-label" for="ex' . $id . '">Expected BISU standard <span class="small text-muted">(in the words of the official guideline)</span></label><textarea class="form-control" name="expected" id="ex' . $id . '" rows="2" maxlength="2000" required>' . e($r['expected'] ?? '') . '</textarea></div>';
    // parameter fields (shown per check type by ai.js)
    $f = fn(string $key, string $html) => '<div class="col-md-6" data-param="' . $key . '">' . $html . '</div>';
    $h .= $f('keywords', '<label class="form-label">Heading names / keywords</label><textarea class="form-control" name="p[keywords]" rows="2" placeholder="One per line, e.g. Learning Objectives">' . $list('keywords') . '</textarea>');
    $h .= $f('position', '<label class="form-label">Position</label><select class="form-select" name="p[position]"><option value="">Anywhere</option><option value="start"' . $sel_($p['position'] ?? '', 'start') . '>Near the beginning</option><option value="end"' . $sel_($p['position'] ?? '', 'end') . '>Near the end</option></select>');
    $h .= $f('sections', '<label class="form-label">Sections in required order</label><textarea class="form-control" name="p[sections]" rows="4" placeholder="One per line; alternatives with |, e.g. Introduction|Overview">' . $list('sections') . '</textarea>');
    $h .= $f('font', '<label class="form-label">Font</label><input class="form-control" name="p[font]" maxlength="80" value="' . $val('font') . '" placeholder="e.g. Arial">');
    $h .= $f('size', '<label class="form-label">Size (pt)</label><input class="form-control" type="number" step="0.5" name="p[size]" value="' . $val('size') . '">');
    $h .= $f('value', '<label class="form-label">Line spacing (lines)</label><input class="form-control" type="number" step="0.05" name="p[value]" value="' . (($r['check_type'] ?? '') === 'line_spacing' ? $val('value') : '') . '" placeholder="e.g. 1.5">');
    $h .= $f('tolerance', '<label class="form-label">Tolerance</label><input class="form-control" type="number" step="0.01" name="p[tolerance]" value="' . $val('tolerance') . '" placeholder="default">');
    $h .= $f('min_share', '<label class="form-label">Minimum share of text (0.1–1)</label><input class="form-control" type="number" step="0.05" min="0.1" max="1" name="p[min_share]" value="' . $val('min_share') . '" placeholder="default">');
    foreach (['top', 'bottom', 'left', 'right'] as $m) {
        $h .= $f($m, '<label class="form-label">' . ucfirst($m) . ' margin (in)</label><input class="form-control" type="number" step="0.01" name="p[' . $m . ']" value="' . $val($m) . '">');
    }
    $alignVal = ($r['check_type'] ?? '') === 'alignment' ? ($p['value'] ?? '') : ($p['align'] ?? '');
    $h .= $f('align', '<label class="form-label">Alignment</label><select class="form-select" name="p[align]"><option value="">' . (($r['check_type'] ?? '') === 'page_numbering' ? 'Any' : 'Select…') . '</option>'
        . implode('', array_map(fn($k, $l) => '<option value="' . $k . '"' . $sel_($alignVal, $k) . '>' . $l . '</option>', array_keys(TemplateService::ALIGN), TemplateService::ALIGN)) . '</select>');
    $h .= $f('bold', '<div class="form-check mt-4"><input class="form-check-input" type="checkbox" name="p[bold]" value="1" id="bd' . $id . '"' . (!empty($p['bold']) ? ' checked' : '') . '><label class="form-check-label" for="bd' . $id . '">Headings must be bold</label></div>');
    $h .= $f('require_styles', '<p class="small text-muted mt-2 mb-0">Section titles must use Word heading styles. Optionally set the Heading 1 font, size and bold below.</p>');
    $h .= $f('location', '<label class="form-label">Location</label><select class="form-select" name="p[location]"><option value="">Header or footer</option><option value="footer"' . $sel_($p['location'] ?? '', 'footer') . '>Footer</option><option value="header"' . $sel_($p['location'] ?? '', 'header') . '>Header</option></select>');
    $h .= $f('paper', '<label class="form-label">Paper size</label><select class="form-select" name="p[paper]"><option value="">Select…</option>'
        . implode('', array_map(fn($k) => '<option' . $sel_($p['size'] ?? '', $k) . '>' . e($k) . '</option>', array_keys(DocumentInspector::PAPER))) . '</select>');
    $h .= $f('orient', '<label class="form-label">Orientation</label><select class="form-select" name="p[orient]"><option value="portrait">Portrait</option><option value="landscape"' . (($r['check_type'] ?? '') === 'orientation' && ($p['value'] ?? '') === 'landscape' ? ' selected' : '') . '>Landscape</option></select>');
    $h .= $f('instructions', '<label class="form-label">What the AI should check</label><textarea class="form-control" name="p[instructions]" rows="2" maxlength="1000">' . $val('instructions') . '</textarea>');
    $h .= '<div class="col-12"><div class="form-check"><input class="form-check-input" type="checkbox" name="is_required" value="1" id="rq' . $id . '"' . (($r['is_required'] ?? true) ? ' checked' : '') . '><label class="form-check-label" for="rq' . $id . '">Required (unchecked = optional)</label></div></div>';
    $h .= '<div class="col-12 d-flex gap-2"><button class="btn btn-primary btn-sm" type="submit"><i class="bi bi-check2"></i>' . ($r ? 'Save requirement' : 'Add requirement') . '</button></div>';
    return $h . '</div></form>';
}

$pageTitle = $t['name'];
$pageDesc = $t['material_type'] . ' template' . ($t['is_demo'] ? ' · demonstration data' : '');
$activeNav = 'templates';
$breadcrumbs = [['BISU Templates', url('app/admin/templates.php')], [$t['name'], null]];
$pageActions = '';
if ($manage) {
    $pageActions .= '<form method="post" class="d-inline">' . csrf_field() . '<input type="hidden" name="action" value="' . ($t['is_active'] ? 'deactivate' : 'activate') . '">'
        . '<button class="btn btn-' . ($t['is_active'] ? 'light' : 'primary') . ' btn-sm" type="submit"><i class="bi bi-toggle-' . ($t['is_active'] ? 'off' : 'on') . '"></i>' . ($t['is_active'] ? 'Deactivate' : 'Activate') . '</button></form>';
}
require APP_ROOT . '/includes/layout/app_top.php';
?>
<?php if ($t['is_demo']): ?>
<div class="alert alert-warning"><i class="bi bi-cone-striped"></i><div><b>Demonstration data.</b> This template and its requirements are placeholders for trying the feature. They are <b>not</b> official BISU or IMDC standards. Deactivate or delete it once the official template is published.</div></div>
<?php endif; ?>

<div class="row g-4">
    <div class="col-xl-4">
        <div class="card-x">
            <div class="card-head"><div><h2>Template</h2><p class="sub"><?= $t['is_active'] ? '<span class="status-badge tone-success"><i class="bi bi-toggle-on"></i>Active – used by the analyzer</span>' : '<span class="status-badge tone-secondary"><i class="bi bi-toggle-off"></i>Inactive</span>' ?></p></div></div>
            <div class="card-body">
            <?php if ($manage): ?>
                <form method="post" class="d-grid gap-2" novalidate><?= csrf_field() ?><input type="hidden" name="action" value="update_template">
                    <div><label class="form-label" for="tn">Name</label><input class="form-control" id="tn" name="name" maxlength="160" value="<?= e($t['name']) ?>" required></div>
                    <div><label class="form-label" for="tt">Material type</label><select class="form-select" id="tt" name="material_type_id">
                        <?php foreach ($types as $ty): ?><option value="<?= (int) $ty['id'] ?>" <?= (int) $ty['id'] === (int) $t['material_type_id'] ? 'selected' : '' ?>><?= e($ty['name']) ?></option><?php endforeach; ?></select></div>
                    <div><label class="form-label" for="td">Description</label><textarea class="form-control" id="td" name="description" rows="3" maxlength="2000"><?= e($t['description'] ?? '') ?></textarea></div>
                    <button class="btn btn-light btn-sm" type="submit"><i class="bi bi-check2"></i>Save details</button>
                </form>
            <?php else: ?>
                <p class="mb-1"><b>Material type:</b> <?= e($t['material_type']) ?></p><p class="mb-0 small"><?= e($t['description'] ?? '') ?></p>
            <?php endif; ?>
            </div>
        </div>

        <div class="card-x mt-4">
            <div class="card-head"><div><h2>Version history</h2><p class="sub">Every report keeps the version it used</p></div></div>
            <div class="list-group list-group-flush">
            <?php foreach ($versions as $v): ?>
                <a class="list-group-item list-group-item-action<?= $sel && (int) $sel['id'] === (int) $v['id'] ? ' active-soft' : '' ?>" href="<?= e(url('app/admin/template.php', ['id' => $t['id'], 'version' => $v['id']])) ?>">
                    <div class="d-flex justify-content-between align-items-center"><b>Version <?= e($v['version_label']) ?></b><span class="status-badge tone-<?= $vTone[$v['status']] ?>"><?= e(ucfirst($v['status'])) ?></span></div>
                    <span class="small text-muted d-block"><?= (int) $v['requirement_count'] ?> requirement(s) · <?= (int) $v['analysis_count'] ?> report(s)<?= $v['published_at'] ? ' · published ' . e(fmt_date($v['published_at'])) . ($v['published_by_name'] ? ' by ' . e($v['published_by_name']) : '') : '' ?></span>
                </a>
            <?php endforeach; ?>
            </div>
            <?php if ($manage && !$hasDraft): ?>
            <form method="post" class="card-body border-top d-grid gap-2" novalidate><?= csrf_field() ?><input type="hidden" name="action" value="new_version">
                <b class="small">New version (for updated guidelines)</b>
                <div class="row g-2"><div class="col-6"><input class="form-control form-control-sm" name="version_label" maxlength="30" placeholder="Label, e.g. 2027.1" required></div>
                    <div class="col-6"><input class="form-control form-control-sm" type="date" name="effective_date" aria-label="Effective date"></div></div>
                <input class="form-control form-control-sm" name="change_notes" maxlength="2000" placeholder="What changed in the guideline">
                <button class="btn btn-light btn-sm" type="submit"><i class="bi bi-plus-lg"></i>Create draft (copies current requirements)</button>
            </form>
            <?php endif; ?>
        </div>

        <?php if ($manage): ?>
        <form method="post" class="mt-3" data-confirm="Delete this template and all its versions? This cannot be undone."><?= csrf_field() ?><input type="hidden" name="action" value="delete_template">
            <button class="btn btn-link btn-sm text-danger p-0" type="submit"><i class="bi bi-trash"></i> Delete template</button>
            <span class="d-block small text-muted">Templates used in reports are kept for the record; deactivate them instead.</span>
        </form>
        <?php endif; ?>
    </div>

    <div class="col-xl-8">
    <?php if ($sel): ?>
        <div class="card-x">
            <div class="card-head flex-wrap gap-2">
                <div><h2>Version <?= e($sel['version_label']) ?> <span class="status-badge tone-<?= $vTone[$sel['status']] ?> ms-1"><?= e(ucfirst($sel['status'])) ?></span></h2>
                    <p class="sub"><?= $sel['status'] === 'draft' ? 'Draft – editable, not used by the analyzer until published' : 'Locked – create a new version to change requirements' ?></p></div>
                <?php if ($editable): ?>
                <div class="d-flex gap-2">
                    <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="publish"><input type="hidden" name="version_id" value="<?= (int) $sel['id'] ?>">
                        <button class="btn btn-primary btn-sm" type="submit" <?= $reqs ? '' : 'disabled' ?>><i class="bi bi-send-check"></i>Publish version</button></form>
                    <?php if (count($versions) > 1): ?>
                    <form method="post" data-confirm="Delete this draft version?"><?= csrf_field() ?><input type="hidden" name="action" value="delete_version"><input type="hidden" name="version_id" value="<?= (int) $sel['id'] ?>">
                        <button class="btn btn-light btn-sm" type="submit"><i class="bi bi-trash"></i>Delete draft</button></form>
                    <?php endif; ?>
                </div>
                <?php endif; ?>
            </div>
            <div class="card-body">
                <?php if ($editable): ?>
                <form method="post" class="row g-2 mb-3" novalidate><?= csrf_field() ?><input type="hidden" name="action" value="update_version"><input type="hidden" name="version_id" value="<?= (int) $sel['id'] ?>">
                    <div class="col-md-3"><label class="form-label small" for="vl">Version label</label><input class="form-control form-control-sm" id="vl" name="version_label" maxlength="30" value="<?= e($sel['version_label']) ?>"></div>
                    <div class="col-md-3"><label class="form-label small" for="ve">Effective date</label><input class="form-control form-control-sm" type="date" id="ve" name="effective_date" value="<?= e($sel['effective_date'] ?? '') ?>"></div>
                    <div class="col-md-6"><label class="form-label small" for="vg">Guideline reference</label><input class="form-control form-control-sm" id="vg" name="guideline_reference" maxlength="255" value="<?= e($sel['guideline_reference'] ?? '') ?>"></div>
                    <div class="col-md-9"><label class="form-label small" for="vc">Change notes</label><input class="form-control form-control-sm" id="vc" name="change_notes" maxlength="2000" value="<?= e($sel['change_notes'] ?? '') ?>"></div>
                    <div class="col-md-3 d-flex align-items-end"><button class="btn btn-light btn-sm w-100" type="submit">Save version</button></div>
                </form>
                <?php else: ?>
                <p class="small mb-3"><?= $sel['guideline_reference'] ? '<b>Guideline:</b> ' . e($sel['guideline_reference']) . ' · ' : '' ?><?= $sel['effective_date'] ? '<b>Effective:</b> ' . e(fmt_date($sel['effective_date'])) . ' · ' : '' ?><?= e($sel['change_notes'] ?? '') ?></p>
                <?php endif; ?>

                <div class="tpl-file">
                    <i class="bi bi-file-earmark-richtext fs-4"></i>
                    <div class="flex-grow-1">
                        <?php if ($sel['file_stored_name']): ?>
                            <b><?= e($sel['file_original_name']) ?></b><span class="d-block small text-muted"><?= e(human_size((int) $sel['file_size'])) ?> · official template file</span>
                            <a class="small" href="<?= e(url('app/ai/template-file.php', ['version' => $sel['id']])) ?>"><i class="bi bi-download me-1"></i>Download</a>
                        <?php else: ?><b>No template file uploaded</b><span class="d-block small text-muted">Upload the official BISU template (PDF or DOCX).</span><?php endif; ?>
                    </div>
                    <?php if ($editable): ?>
                    <form method="post" enctype="multipart/form-data" class="d-flex gap-2 align-items-center flex-wrap"><?= csrf_field() ?><input type="hidden" name="action" value="upload_file"><input type="hidden" name="version_id" value="<?= (int) $sel['id'] ?>">
                        <input class="form-control form-control-sm" type="file" name="template_file" accept=".pdf,.docx" required aria-label="Template file">
                        <button class="btn btn-light btn-sm" type="submit"><i class="bi bi-upload"></i>Upload</button></form>
                    <?php endif; ?>
                </div>
                <?php if ($editable && $sel['file_stored_name'] && str_ends_with(strtolower($sel['file_stored_name']), '.docx')): ?>
                <form method="post" class="mt-2"><?= csrf_field() ?><input type="hidden" name="action" value="import"><input type="hidden" name="version_id" value="<?= (int) $sel['id'] ?>">
                    <button class="btn btn-link btn-sm p-0" type="submit"><i class="bi bi-magic"></i> Suggest requirements from the template file</button>
                    <span class="small text-muted">(headings and measured formatting; review each one before publishing)</span></form>
                <?php endif; ?>
            </div>
        </div>

        <div class="card-x mt-4">
            <div class="card-head"><div><h2>Requirements</h2><p class="sub"><?= count($reqs) ?> requirement(s)</p></div></div>
            <div class="card-body">
            <?php if (!$reqs): ?><?= empty_state('No requirements yet', $editable ? 'Add the required sections, formatting rules and content checks from the official guideline.' : 'This version has no requirements.', 'list-check') ?><?php endif; ?>
            <?php $lastCat = null; foreach ($reqs as $r): if ($r['category'] !== $lastCat): $lastCat = $r['category']; ?>
                <h3 class="req-cat"><?= e(TemplateService::CATEGORIES[$r['category']]) ?></h3>
            <?php endif; ?>
                <details class="req-item">
                    <summary>
                        <div><b><?= e($r['name']) ?></b><?= $r['is_required'] ? '' : ' <span class="chip">Optional</span>' ?> <span class="chip"><?= e(TemplateService::CHECK_TYPES[$r['check_type']][0]) ?></span>
                            <span class="d-block small text-muted"><?= e($r['expected']) ?></span>
                            <span class="d-block small tpl-how"><?= e(TemplateService::describeParams($r['check_type'], $r['params'])) ?></span></div>
                        <?php if ($editable): ?><span class="small text-primary">Edit</span><?php endif; ?>
                    </summary>
                    <?php if ($editable): ?>
                    <div class="req-edit">
                        <?= req_form($sel, $r) ?>
                        <form method="post" class="mt-2" data-confirm="Delete this requirement?"><?= csrf_field() ?><input type="hidden" name="action" value="delete_req"><input type="hidden" name="version_id" value="<?= (int) $sel['id'] ?>"><input type="hidden" name="req_id" value="<?= (int) $r['id'] ?>">
                            <button class="btn btn-link btn-sm text-danger p-0" type="submit"><i class="bi bi-trash"></i> Delete requirement</button></form>
                    </div>
                    <?php else: ?>
                    <p class="small text-muted mb-0 mt-2"><?= e(TemplateService::CHECK_TYPES[$r['check_type']][3]) ?></p>
                    <?php endif; ?>
                </details>
            <?php endforeach; ?>
            </div>
        </div>

        <?php if ($editable): ?>
        <div class="card-x mt-4"><div class="card-head"><div><h2>Add a requirement</h2><p class="sub">Use only what the official BISU / IMDC guideline states</p></div></div>
            <div class="card-body"><?= req_form($sel, null) ?></div></div>
        <?php endif; ?>
    <?php endif; ?>
    </div>
</div>
<?php require APP_ROOT . '/includes/layout/app_bottom.php';
