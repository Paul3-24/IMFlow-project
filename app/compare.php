<?php
/**
 * Compare two versions of a submission: metadata, files and (for DOCX) a text diff.
 */
require __DIR__ . '/../includes/bootstrap.php';
$user = require_login();
$id = int_param('id');
$sub = load_submission($id);
$isOwner = $sub && (int) $sub['faculty_id'] === (int) $user['id'];
if (!$sub || !can_view_submission($sub, $user) || (!$isOwner && !in_array($user['role'], ['admin', 'staff'], true) && !is_assigned_reviewer($id, (int) $user['id']))) {
    abort(404, 'Submission not found.');
}
$versions = db_all('SELECT v.*, u.first_name, u.last_name FROM revisions v JOIN users u ON u.id = v.submitted_by WHERE v.submission_id = :s ORDER BY v.version_no', ['s' => $id]);
if (count($versions) < 2) {
    flash('info', 'There is only one version so far.');
    redirect('app/submission.php', ['id' => $id]);
}
$byNo = array_column($versions, null, 'version_no');
$max = max(array_keys($byNo));
$b = int_param('b', $max);
$a = int_param('a', $b - 1);
if (!isset($byNo[$a]) || !isset($byNo[$b]) || $a === $b) {
    $b = $max;
    $a = $max - 1;
}
if ($a > $b) [$a, $b] = [$b, $a];
$va = $byNo[$a];
$vb = $byNo[$b];
$files = fn($rid) => db_all('SELECT * FROM submission_files WHERE revision_id = :r ORDER BY file_role, id', ['r' => $rid]);
$fa = $files($va['id']);
$fb = $files($vb['id']);
$mainA = current(array_filter($fa, fn($f) => $f['file_role'] === 'main')) ?: null;
$mainB = current(array_filter($fb, fn($f) => $f['file_role'] === 'main')) ?: null;

$diff = null;
$diffNote = '';
$stats = ['+' => 0, '-' => 0, ' ' => 0];
if ($mainA && $mainB) {
    if ($mainA['sha256'] === $mainB['sha256']) {
        $diffNote = 'The main files are identical (same checksum).';
    } elseif (str_ends_with(strtolower($mainA['original_name']), '.docx') && str_ends_with(strtolower($mainB['original_name']), '.docx')) {
        try {
            $pa = docx_paragraphs(stored_file_path($mainA));
            $pb = docx_paragraphs(stored_file_path($mainB));
            if ($pa !== null && $pb !== null) {
                $diff = diff_lines($pa, $pb);
                foreach ($diff as $d) $stats[$d['op']]++;
            }
        } catch (RuntimeException $e) {
            $diffNote = 'One of the files is missing from storage.';
        }
    } else {
        $diffNote = 'Text comparison is available when both versions are DOCX files. Open the files side by side below.';
    }
}
$reviewsA = db_all("SELECT recommendation, summary, recommendations FROM reviews WHERE revision_id = :r AND status = 'submitted'", ['r' => $va['id']]);

$pageTitle = 'Compare versions';
$pageDesc = $sub['title'];
$activeNav = $isOwner ? 'my-submissions' : ($user['role'] === 'reviewer' ? 'assigned' : 'submissions');
$breadcrumbs = [[$sub['reference_no'], submission_link($id)], ['Compare', null]];
require APP_ROOT . '/includes/layout/app_top.php';
?>
<form class="card-x mb-4" method="get"><input type="hidden" name="id" value="<?= $id ?>">
    <div class="card-body d-flex flex-wrap align-items-end gap-3">
        <div><label class="form-label" for="a">Older version</label><select class="form-select" id="a" name="a"><?php foreach ($versions as $v): ?><option value="<?= (int) $v['version_no'] ?>" <?= (int) $v['version_no'] === $a ? 'selected' : '' ?>>v<?= (int) $v['version_no'] ?> · <?= e(fmt_date($v['submitted_at'])) ?></option><?php endforeach; ?></select></div>
        <i class="bi bi-arrow-right fs-4 text-muted mb-2"></i>
        <div><label class="form-label" for="b">Newer version</label><select class="form-select" id="b" name="b"><?php foreach ($versions as $v): ?><option value="<?= (int) $v['version_no'] ?>" <?= (int) $v['version_no'] === $b ? 'selected' : '' ?>>v<?= (int) $v['version_no'] ?> · <?= e(fmt_date($v['submitted_at'])) ?></option><?php endforeach; ?></select></div>
        <button class="btn btn-primary">Compare</button>
    </div>
</form>

<div class="row g-4 mb-4">
    <?php foreach ([[$va, $fa, 'Older'], [$vb, $fb, 'Newer']] as [$v, $fl, $label]): ?>
        <div class="col-lg-6"><div class="card-x h-100">
            <div class="card-head"><div><h2><span class="vtag me-2">v<?= (int) $v['version_no'] ?></span><?= $label ?> version</h2><p class="sub"><?= e(fmt_datetime($v['submitted_at'])) ?> · <?= e(full_name($v)) ?></p></div></div>
            <div class="card-body">
                <?php if ($v['version_no'] > 1): ?><p class="small"><b>Change notes:</b> <?= e($v['change_notes']) ?></p><?php else: ?><p class="small text-muted">Original submission</p><?php endif; ?>
                <?php foreach ($fl as $f) echo file_row($f); ?>
            </div>
        </div></div>
    <?php endforeach; ?>
</div>

<?php if ($reviewsA): ?>
<div class="card-x mb-4"><div class="card-head"><div><h2>Feedback given on v<?= $a ?></h2><p class="sub">Check that v<?= $b ?> addresses these points</p></div></div><div class="card-body">
    <?php foreach ($reviewsA as $i => $r): ?><div class="review-box"><b>Reviewer <?= chr(65 + $i) ?> · <?= e(recommendation_label($r['recommendation'])) ?></b>
        <?php if ($r['recommendations']): ?><p class="small mb-0 mt-1" style="white-space:pre-line"><?= e($r['recommendations']) ?></p><?php else: ?><p class="small mb-0 mt-1"><?= e($r['summary']) ?></p><?php endif; ?></div><?php endforeach; ?>
</div></div>
<?php endif; ?>

<div class="card-x">
    <div class="card-head"><div><h2>Content changes</h2><p class="sub">Main file, paragraph by paragraph</p></div>
        <?php if ($diff !== null): ?><div class="d-flex gap-2"><span class="status-badge tone-success">+<?= $stats['+'] ?> added</span><span class="status-badge tone-danger">−<?= $stats['-'] ?> removed</span><span class="status-badge tone-secondary"><?= $stats[' '] ?> unchanged</span></div><?php endif; ?></div>
    <div class="card-body">
        <?php if ($diff === null): ?>
            <p class="text-muted mb-0"><i class="bi bi-info-circle me-1"></i><?= e($diffNote ?: 'No comparison available.') ?></p>
        <?php else: ?>
            <div class="form-check form-switch mb-3"><input class="form-check-input" type="checkbox" id="onlyChanges" checked data-only-changes><label class="form-check-label small" for="onlyChanges">Show changed paragraphs only</label></div>
            <div class="diff" id="diffBox">
                <?php foreach ($diff as $d): ?>
                    <div class="<?= $d['op'] === '+' ? 'add' : ($d['op'] === '-' ? 'del' : 'same') ?>"<?= $d['op'] === ' ' ? ' hidden' : '' ?>><?= e($d['text']) ?></div>
                <?php endforeach; ?>
                <?php if (!$stats['+'] && !$stats['-']): ?><div>No text changes detected (formatting or images may differ).</div><?php endif; ?>
            </div>
        <?php endif; ?>
    </div>
</div>
<?php require APP_ROOT . '/includes/layout/app_bottom.php';
