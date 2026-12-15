<?php
/**
 * Create a new submission, or edit an existing draft (?id=).
 */
require __DIR__ . '/../includes/bootstrap.php';
$user = require_perm('submissions.create');

$editId = int_param('id');
$sub = null;
$existingFiles = [];
if ($editId) {
    $sub = load_submission($editId);
    if (!$sub || (int) $sub['faculty_id'] !== (int) $user['id']) {
        abort(404, 'Submission not found.');
    }
    if ($sub['status'] !== 'draft') {
        flash('info', 'Only drafts can be edited. Use “Upload revision” when IMDC requests changes.');
        redirect('app/submission.php', ['id' => $editId]);
    }
    $existingFiles = db_all('SELECT f.* FROM submission_files f JOIN revisions r ON r.id = f.revision_id WHERE r.submission_id = :s ORDER BY f.file_role, f.id', ['s' => $editId]);
}

$departments = db_all('SELECT id, name FROM departments WHERE is_active ORDER BY name');
$types = db_all('SELECT id, name FROM material_types WHERE is_active ORDER BY name');
$mainExt = setting_list('allowed_extensions', 'pdf,docx');
$suppExt = setting_list('supporting_extensions', 'pdf,docx,xlsx,pptx,png,jpg,jpeg,zip');
$maxSupp = (int) setting('max_supporting_files', 5);
$errors = [];

$val = fn(string $k, $default = '') => $_POST[$k] ?? ($sub[$k] ?? $default);

if (is_post()) {
    verify_csrf();
    $in = [
        'title'            => trim((string) ($_POST['title'] ?? '')),
        'description'      => trim((string) ($_POST['description'] ?? '')),
        'material_type_id' => int_param('material_type_id'),
        'course_code'      => strtoupper(trim((string) ($_POST['course_code'] ?? ''))),
        'course_title'     => trim((string) ($_POST['course_title'] ?? '')),
        'department_id'    => int_param('department_id'),
        'academic_year'    => (string) ($_POST['academic_year'] ?? ''),
        'semester'         => (string) ($_POST['semester'] ?? ''),
    ];
    $submitNow = ($_POST['action'] ?? '') === 'submit';

    if (mb_strlen($in['title']) < 5 || mb_strlen($in['title']) > 255) $errors['title'] = 'Title must be 5–255 characters.';
    if (mb_strlen($in['description']) < 20) $errors['description'] = 'Describe the material in at least 20 characters (purpose, coverage, intended learners).';
    if (!db_val('SELECT 1 FROM material_types WHERE id = :i AND is_active', ['i' => $in['material_type_id']])) $errors['material_type_id'] = 'Select the material type.';
    if (!preg_match('/^[A-Z0-9 \-]{2,30}$/', $in['course_code'])) $errors['course_code'] = 'Enter a course code such as IT 211.';
    if (mb_strlen($in['course_title']) < 3 || mb_strlen($in['course_title']) > 150) $errors['course_title'] = 'Enter the descriptive course title.';
    if (!db_val('SELECT 1 FROM departments WHERE id = :i AND is_active', ['i' => $in['department_id']])) $errors['department_id'] = 'Select the department.';
    if (!in_array($in['academic_year'], academic_year_options(), true)) $errors['academic_year'] = 'Select the academic year.';
    if (!in_array($in['semester'], ['1st Semester', '2nd Semester', 'Midyear'], true)) $errors['semester'] = 'Select the semester.';

    $main = normalize_files($_FILES['main_file'] ?? null);
    $supp = normalize_files($_FILES['supporting_files'] ?? null);
    $hasMain = (bool) array_filter($existingFiles, fn($f) => $f['file_role'] === 'main');
    if ($main) {
        if ($err = validate_upload($main[0], $mainExt)) $errors['main_file'] = $err;
    } elseif (!$hasMain && $submitNow) {
        $errors['main_file'] = 'Attach the instructional material file (' . strtoupper(implode(' or ', $mainExt)) . ').';
    }
    $removeIds = array_map('intval', (array) ($_POST['remove_files'] ?? []));
    $keptSupp = count(array_filter($existingFiles, fn($f) => $f['file_role'] === 'supporting' && !in_array((int) $f['id'], $removeIds, true)));
    if ($keptSupp + count($supp) > $maxSupp) {
        $errors['supporting_files'] = "Attach at most {$maxSupp} supporting documents.";
    }
    foreach ($supp as $f) {
        if ($err = validate_upload($f, $suppExt)) { $errors['supporting_files'] = $err; break; }
    }

    if (!$errors) {
        try {
            $id = db_tx(function () use ($in, $sub, $user, $main, $supp, $removeIds, $existingFiles) {
                if ($sub) {
                    db_exec('UPDATE instructional_materials SET title = :title, description = :description, material_type_id = :material_type_id,
                             course_code = :course_code, course_title = :course_title, department_id = :department_id,
                             academic_year = :academic_year, semester = :semester WHERE id = :mid', $in + ['mid' => $sub['material_id']]);
                    $sid = (int) $sub['id'];
                    $revId = (int) current_revision($sid)['id'];
                    db_exec('UPDATE submissions SET updated_at = now() WHERE id = :id', ['id' => $sid]);
                    log_activity('submission.updated', 'submission', $sid);
                } else {
                    $mid = (int) db_val('INSERT INTO instructional_materials (faculty_id, department_id, material_type_id, title, description, course_code, course_title, academic_year, semester)
                        VALUES (:u, :department_id, :material_type_id, :title, :description, :course_code, :course_title, :academic_year, :semester) RETURNING id', $in + ['u' => $user['id']]);
                    $sid = (int) db_val("INSERT INTO submissions (material_id, reference_no, status) VALUES (:m, 'tmp-' || substr(md5(random()::text), 1, 20), 'draft') RETURNING id", ['m' => $mid]);
                    db_exec('UPDATE submissions SET reference_no = :r WHERE id = :id', ['r' => generate_reference($sid), 'id' => $sid]);
                    db_exec("INSERT INTO submission_status_history (submission_id, from_status, to_status, changed_by, remarks) VALUES (:s, NULL, 'draft', :u, 'Draft created')",
                        ['s' => $sid, 'u' => $user['id']]);
                    $revId = (int) db_val('INSERT INTO revisions (submission_id, version_no, change_notes, submitted_by) VALUES (:s, 1, :n, :u) RETURNING id',
                        ['s' => $sid, 'n' => 'Original submission', 'u' => $user['id']]);
                    log_activity('submission.created', 'submission', $sid);
                }
                // remove files
                foreach ($existingFiles as $f) {
                    $replaceMain = $main && $f['file_role'] === 'main';
                    if ($replaceMain || in_array((int) $f['id'], $removeIds, true)) {
                        db_exec('DELETE FROM submission_files WHERE id = :id', ['id' => $f['id']]);
                        @unlink(config('upload_dir') . '/' . $f['stored_name']);
                    }
                }
                if ($main) store_upload($main[0], $revId, 'main');
                foreach ($supp as $f) store_upload($f, $revId, 'supporting');
                return $sid;
            });
            if ($submitNow) {
                wf_submit(load_submission($id));
                flash('success', 'Submitted! IMDC has been notified and will check your submission for completeness.');
            } else {
                flash('success', 'Draft saved. You can come back and submit it any time.');
            }
            clear_old();
            redirect('app/submission.php', ['id' => $id]);
        } catch (WorkflowException $e) {
            $errors['form'] = $e->getMessage();
        }
    }
}

$pageTitle = $sub ? 'Edit draft' : 'New Submission';
$pageDesc = 'Provide the details IMDC needs to check and review your instructional material.';
$activeNav = $sub ? 'my-submissions' : 'new-submission';
$breadcrumbs = [['My Submissions', url('app/submissions.php')], [$pageTitle, null]];
require APP_ROOT . '/includes/layout/app_top.php';
?>
<?php if ($errors): ?>
    <div class="alert alert-danger" role="alert"><i class="bi bi-exclamation-octagon-fill"></i><div><?= e($errors['form'] ?? 'Please fix the highlighted fields below. Attached files need to be selected again.') ?></div></div>
<?php endif; ?>

<form method="post" enctype="multipart/form-data" data-validate action="<?= e(url('app/submission-new.php', $sub ? ['id' => $sub['id']] : [])) ?>">
    <?= csrf_field() ?>
    <div class="row g-4">
        <div class="col-xl-8">
            <div class="card-x mb-4">
                <div class="card-head"><div><h2>Material details</h2><p class="sub">What is this instructional material?</p></div></div>
                <div class="card-body">
                    <div class="row g-3">
                        <div class="col-12 field">
                            <label class="form-label" for="title">Material title<span class="req">*</span></label>
                            <input class="form-control<?= field_class($errors, 'title') ?>" id="title" name="title" required minlength="5" maxlength="255" value="<?= e($val('title')) ?>" placeholder="e.g. Module in Data Structures and Algorithms">
                            <?= field_error($errors, 'title') ?>
                        </div>
                        <div class="col-12 field">
                            <label class="form-label" for="description">Description<span class="req">*</span></label>
                            <textarea class="form-control<?= field_class($errors, 'description') ?>" id="description" name="description" rows="4" required minlength="20" placeholder="Purpose, topics covered, intended learners, and how it will be used in class."><?= e($val('description')) ?></textarea>
                            <?= field_error($errors, 'description') ?: '<div class="form-text">Reviewers read this first — make it specific.</div>' ?>
                        </div>
                        <div class="col-md-6 field">
                            <label class="form-label" for="material_type_id">Material type<span class="req">*</span></label>
                            <select class="form-select<?= field_class($errors, 'material_type_id') ?>" id="material_type_id" name="material_type_id" required>
                                <option value="">Select type…</option>
                                <?php foreach ($types as $t): ?><option value="<?= (int) $t['id'] ?>" <?= (int) $val('material_type_id') === (int) $t['id'] ? 'selected' : '' ?>><?= e($t['name']) ?></option><?php endforeach; ?>
                            </select>
                            <?= field_error($errors, 'material_type_id') ?>
                        </div>
                        <div class="col-md-6 field">
                            <label class="form-label" for="department_id">Department<span class="req">*</span></label>
                            <select class="form-select<?= field_class($errors, 'department_id') ?>" id="department_id" name="department_id" required>
                                <option value="">Select department…</option>
                                <?php foreach ($departments as $d): ?><option value="<?= (int) $d['id'] ?>" <?= (int) $val('department_id', $user['department_id']) === (int) $d['id'] ? 'selected' : '' ?>><?= e($d['name']) ?></option><?php endforeach; ?>
                            </select>
                            <?= field_error($errors, 'department_id') ?>
                        </div>
                        <div class="col-md-4 field">
                            <label class="form-label" for="course_code">Course code<span class="req">*</span></label>
                            <input class="form-control<?= field_class($errors, 'course_code') ?>" id="course_code" name="course_code" required maxlength="30" value="<?= e($val('course_code')) ?>" placeholder="IT 211">
                            <?= field_error($errors, 'course_code') ?>
                        </div>
                        <div class="col-md-8 field">
                            <label class="form-label" for="course_title">Subject / course title<span class="req">*</span></label>
                            <input class="form-control<?= field_class($errors, 'course_title') ?>" id="course_title" name="course_title" required maxlength="150" value="<?= e($val('course_title')) ?>" placeholder="Data Structures and Algorithms">
                            <?= field_error($errors, 'course_title') ?>
                        </div>
                        <div class="col-md-6 field">
                            <label class="form-label" for="academic_year">Academic year<span class="req">*</span></label>
                            <select class="form-select<?= field_class($errors, 'academic_year') ?>" id="academic_year" name="academic_year" required>
                                <?php foreach (academic_year_options() as $ay): ?><option <?= $val('academic_year', current_academic_year()) === $ay ? 'selected' : '' ?>><?= e($ay) ?></option><?php endforeach; ?>
                            </select>
                            <?= field_error($errors, 'academic_year') ?>
                        </div>
                        <div class="col-md-6 field">
                            <label class="form-label" for="semester">Semester<span class="req">*</span></label>
                            <select class="form-select<?= field_class($errors, 'semester') ?>" id="semester" name="semester" required>
                                <option value="">Select semester…</option>
                                <?php foreach (['1st Semester', '2nd Semester', 'Midyear'] as $sem): ?><option <?= $val('semester') === $sem ? 'selected' : '' ?>><?= $sem ?></option><?php endforeach; ?>
                            </select>
                            <?= field_error($errors, 'semester') ?>
                        </div>
                    </div>
                </div>
            </div>

            <div class="card-x">
                <div class="card-head"><div><h2>Files</h2><p class="sub">Main material and supporting documents (max <?= (int) setting('max_upload_mb', 20) ?> MB each)</p></div></div>
                <div class="card-body">
                    <?php if ($existingFiles): ?>
                        <p class="form-label">Attached to this draft</p>
                        <?php foreach ($existingFiles as $f): ?>
                            <div class="d-flex align-items-center gap-2">
                                <div class="flex-grow-1"><?= file_row($f, false) ?></div>
                                <?php if ($f['file_role'] === 'supporting'): ?>
                                    <div class="form-check ms-2 text-nowrap"><input class="form-check-input" type="checkbox" name="remove_files[]" value="<?= (int) $f['id'] ?>" id="rm<?= (int) $f['id'] ?>"><label class="form-check-label small" for="rm<?= (int) $f['id'] ?>">Remove</label></div>
                                <?php endif; ?>
                            </div>
                        <?php endforeach; ?>
                        <hr>
                    <?php endif; ?>
                    <div class="mb-4 field">
                        <label class="form-label" for="main_file">Instructional material file<?= $existingFiles ? ' <span class="text-muted fw-normal">(choose only to replace)</span>' : '<span class="req">*</span>' ?></label>
                        <div class="dropzone<?= isset($errors['main_file']) ? ' is-invalid' : '' ?>" data-list="main-list" data-ext="<?= e(implode(',', $mainExt)) ?>" data-max-mb="<?= (int) setting('max_upload_mb', 20) ?>">
                            <input type="file" id="main_file" name="main_file" accept="<?= e('.' . implode(',.', $mainExt)) ?>" <?= $existingFiles ? '' : 'required' ?> data-label="Main file">
                            <i class="bi bi-cloud-arrow-up"></i>
                            <div class="fw-semibold mt-2">Drop your file here or <span style="color:var(--purple-600)">browse</span></div>
                            <div class="small text-muted"><?= e(strtoupper(implode(', ', $mainExt))) ?> · up to <?= (int) setting('max_upload_mb', 20) ?> MB</div>
                        </div>
                        <ul class="file-list" id="main-list"></ul>
                        <?= field_error($errors, 'main_file') ?>
                    </div>
                    <div class="field">
                        <label class="form-label" for="supporting_files">Supporting documents <span class="text-muted fw-normal">(optional — e.g. syllabus, answer keys, permissions)</span></label>
                        <div class="dropzone<?= isset($errors['supporting_files']) ? ' is-invalid' : '' ?>" data-list="supp-list" data-ext="<?= e(implode(',', $suppExt)) ?>" data-max-mb="<?= (int) setting('max_upload_mb', 20) ?>" data-max-count="<?= $maxSupp ?>">
                            <input type="file" id="supporting_files" name="supporting_files[]" multiple accept="<?= e('.' . implode(',.', $suppExt)) ?>">
                            <i class="bi bi-paperclip"></i>
                            <div class="fw-semibold mt-2">Add supporting documents</div>
                            <div class="small text-muted">Up to <?= $maxSupp ?> files · <?= e(strtoupper(implode(', ', $suppExt))) ?></div>
                        </div>
                        <ul class="file-list" id="supp-list"></ul>
                        <?= field_error($errors, 'supporting_files') ?>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-xl-4">
            <div class="card-x mb-4 position-sticky" style="top:calc(var(--topbar-h) + 1rem)">
                <div class="card-head"><h2>Submit</h2></div>
                <div class="card-body">
                    <dl class="dl-x mb-3" style="grid-template-columns:110px 1fr">
                        <dt>Faculty</dt><dd><?= e(full_name($user)) ?></dd>
                        <dt>Reference</dt><dd><?= $sub ? e($sub['reference_no']) : '<span class="text-muted">Assigned on save</span>' ?></dd>
                        <dt>Submission date</dt><dd><?= e(date('M j, Y')) ?></dd>
                        <dt>Status</dt><dd><?= status_badge('draft') ?></dd>
                    </dl>
                    <div class="d-grid gap-2">
                        <button class="btn btn-primary btn-lg" type="submit" name="action" value="submit" data-confirm="Submit this material to IMDC? You won't be able to edit it until IMDC returns it for revision."><i class="bi bi-send"></i>Submit to IMDC</button>
                        <button class="btn btn-light" type="submit" name="action" value="draft" formnovalidate><i class="bi bi-save"></i>Save as draft</button>
                    </div>
                    <hr>
                    <p class="small fw-semibold mb-2">Before you submit</p>
                    <ul class="small text-muted ps-3 mb-0">
                        <li>Follow the IMDC format and include references.</li>
                        <li>Upload the complete material as one file.</li>
                        <li>Attach your course syllabus as a supporting document.</li>
                        <li>Make sure third-party content has permission.</li>
                    </ul>
                </div>
            </div>
        </div>
    </div>
</form>
<?php require APP_ROOT . '/includes/layout/app_bottom.php';
