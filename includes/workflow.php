<?php
/**
 * Submission workflow engine: statuses, transitions, permissions and
 * the service functions that move a submission through its life cycle.
 *
 *  draft → submitted → initial_checking → awaiting_assignment → under_review
 *        → (revision_required → resubmitted → …) → approved → archived
 *                                                 ↘ rejected
 */

const STATUS_META = [
    'draft'               => ['Draft', 'secondary', 'pencil-square', 'Not yet submitted to IMDC.'],
    'submitted'           => ['Submitted', 'primary', 'send', 'Waiting for IMDC to check completeness.'],
    'initial_checking'    => ['Under Initial Checking', 'info', 'search', 'IMDC staff is checking the submission for completeness.'],
    'awaiting_assignment' => ['Awaiting Reviewer Assignment', 'purple', 'person-plus', 'Complete. Waiting for a reviewer to be assigned.'],
    'under_review'        => ['Under Review', 'info', 'eyeglasses', 'A reviewer is evaluating the material.'],
    'revision_required'   => ['Revision Required', 'warning', 'arrow-repeat', 'The faculty member needs to revise and resubmit.'],
    'resubmitted'         => ['Resubmitted', 'primary', 'arrow-up-circle', 'A revised version is waiting for IMDC action.'],
    'approved'            => ['Approved', 'success', 'patch-check', 'Approved. Waiting to be archived.'],
    'rejected'            => ['Rejected', 'danger', 'x-octagon', 'The material was not approved.'],
    'archived'            => ['Archived', 'dark', 'archive', 'Approved and stored in the IM archive.'],
];

const STATUS_TRANSITIONS = [
    'draft'               => ['submitted'],
    'submitted'           => ['initial_checking'],
    'initial_checking'    => ['awaiting_assignment', 'revision_required'],
    'awaiting_assignment' => ['under_review'],
    'under_review'        => ['revision_required', 'approved', 'rejected'],
    'revision_required'   => ['resubmitted'],
    'resubmitted'         => ['initial_checking', 'under_review', 'revision_required', 'approved', 'rejected'],
    'approved'            => ['archived'],
    'rejected'            => [],
    'archived'            => [],
];

class WorkflowException extends RuntimeException {}

function status_meta(string $status): array
{
    $m = STATUS_META[$status] ?? [ucfirst($status), 'secondary', 'circle', ''];
    return ['label' => $m[0], 'tone' => $m[1], 'icon' => $m[2], 'hint' => $m[3]];
}

function status_badge(string $status): string
{
    $m = status_meta($status);
    return '<span class="status-badge tone-' . e($m['tone']) . '"><i class="bi bi-' . e($m['icon']) . '"></i>' . e($m['label']) . '</span>';
}

function status_options(): array
{
    return array_map(fn($m) => $m[0], STATUS_META);
}

/* ------------------------------------------------------------------
 *  Loading & access control
 * ------------------------------------------------------------------ */

function submission_select_sql(): string
{
    return 'SELECT s.*, m.title, m.description, m.course_code, m.course_title,
                   m.academic_year, m.semester, m.faculty_id, m.department_id, m.material_type_id,
                   d.name AS department_name, d.code AS department_code, mt.name AS material_type,
                   u.first_name AS faculty_first_name, u.last_name AS faculty_last_name, u.email AS faculty_email,
                   a.archive_code, a.visibility, a.archived_at
              FROM submissions s
              JOIN instructional_materials m ON m.id = s.material_id
              JOIN departments d ON d.id = m.department_id
              JOIN material_types mt ON mt.id = m.material_type_id
              JOIN users u ON u.id = m.faculty_id
         LEFT JOIN archived_materials a ON a.submission_id = s.id';
}

function load_submission(int $id): ?array
{
    return db_one(submission_select_sql() . ' WHERE s.id = :id', ['id' => $id]);
}

function current_revision(int $submissionId): ?array
{
    return db_one('SELECT * FROM revisions WHERE submission_id = :s ORDER BY version_no DESC LIMIT 1', ['s' => $submissionId]);
}

function reviewer_record(int $userId): ?array
{
    return db_one('SELECT * FROM reviewers WHERE user_id = :u', ['u' => $userId]);
}

function is_assigned_reviewer(int $submissionId, int $userId): bool
{
    return (bool) db_val(
        "SELECT 1 FROM reviewer_assignments ra JOIN reviewers r ON r.id = ra.reviewer_id
          WHERE ra.submission_id = :s AND r.user_id = :u AND ra.status <> 'cancelled' LIMIT 1",
        ['s' => $submissionId, 'u' => $userId]
    );
}

/** Whether the archived copy may be seen by $user under its visibility rule. */
function archive_visible_to(array $sub, array $user): bool
{
    if ($sub['status'] !== 'archived') {
        return false;
    }
    if (in_array($user['role'], ['admin', 'staff'], true) || (int) $sub['faculty_id'] === (int) $user['id']) {
        return true;
    }
    return match ($sub['visibility']) {
        'campus'     => true,
        'department' => (int) $user['department_id'] === (int) $sub['department_id'],
        default      => false,
    };
}

function can_view_submission(array $sub, array $user): bool
{
    if (in_array($user['role'], ['admin', 'staff'], true)) {
        return true;
    }
    if ((int) $sub['faculty_id'] === (int) $user['id']) {
        return true;
    }
    if ($user['role'] === 'reviewer' && is_assigned_reviewer((int) $sub['id'], (int) $user['id'])) {
        return true;
    }
    return archive_visible_to($sub, $user);
}

/* ------------------------------------------------------------------
 *  Status changes
 * ------------------------------------------------------------------ */

function change_status(array $sub, string $to, ?string $remarks = null): void
{
    $from = $sub['status'];
    if (!in_array($to, STATUS_TRANSITIONS[$from] ?? [], true)) {
        throw new WorkflowException(sprintf('Cannot move a submission from "%s" to "%s".',
            status_meta($from)['label'], status_meta($to)['label']));
    }
    db_exec('UPDATE submissions SET status = :t WHERE id = :id AND status = :f',
        ['t' => $to, 'id' => $sub['id'], 'f' => $from]) === 1
        or throw new WorkflowException('This submission was changed by someone else. Refresh and try again.');
    db_exec('INSERT INTO submission_status_history (submission_id, from_status, to_status, changed_by, remarks)
             VALUES (:s, :f, :t, :u, :r)',
        ['s' => $sub['id'], 'f' => $from, 't' => $to, 'u' => current_user_id(), 'r' => $remarks]);
    log_activity('submission.status', 'submission', (int) $sub['id'], ['from' => $from, 'to' => $to]);
}

function submission_link(int $id): string
{
    return url('app/submission.php', ['id' => $id]);
}

/* ------------------------------------------------------------------
 *  Workflow actions
 * ------------------------------------------------------------------ */

/** Faculty sends a draft to IMDC. */
function wf_submit(array $sub): void
{
    db_tx(function () use ($sub) {
        if (!db_val("SELECT 1 FROM submission_files f JOIN revisions r ON r.id = f.revision_id
                     WHERE r.submission_id = :s AND f.file_role = 'main'", ['s' => $sub['id']])) {
            throw new WorkflowException('Attach the main material file before submitting.');
        }
        change_status($sub, 'submitted', 'Submitted by faculty');
        db_exec('UPDATE submissions SET submitted_at = now() WHERE id = :id', ['id' => $sub['id']]);
        db_exec('UPDATE revisions SET submitted_at = now() WHERE submission_id = :s AND version_no = 1', ['s' => $sub['id']]);
        $link = submission_link((int) $sub['id']);
        notify((int) $sub['faculty_id'], 'submission_success', 'Submission successful',
            "“{$sub['title']}” ({$sub['reference_no']}) was submitted to IMDC.", $link);
        notify_roles(['admin', 'staff'], 'submission_received', 'New submission received',
            full_name($sub, 'faculty_') . " submitted “{$sub['title']}” for checking.", $link);
        log_activity('submission.submitted', 'submission', (int) $sub['id'], ['ref' => $sub['reference_no']]);
    });
}

/** IMDC staff opens the completeness check. */
function wf_start_check(array $sub): void
{
    db_tx(function () use ($sub) {
        change_status($sub, 'initial_checking', 'Completeness check started');
        notify((int) $sub['faculty_id'], 'submission_received', 'Submission received by IMDC',
            "IMDC has received “{$sub['title']}” and is checking it for completeness.", submission_link((int) $sub['id']));
    });
}

/** Result of the completeness check. */
function wf_finish_check(array $sub, bool $complete, string $notes): void
{
    db_tx(function () use ($sub, $complete, $notes) {
        db_exec('UPDATE submissions SET checked_by = :u, checked_at = now(), check_notes = :n WHERE id = :id',
            ['u' => current_user_id(), 'n' => $notes ?: null, 'id' => $sub['id']]);
        $link = submission_link((int) $sub['id']);
        if ($complete) {
            change_status($sub, 'awaiting_assignment', $notes ?: 'Passed completeness check');
            notify_roles(['admin', 'staff'], 'submission_received', 'Ready for reviewer assignment',
                "“{$sub['title']}” passed the completeness check.", $link, current_user_id());
        } else {
            if (trim($notes) === '') {
                throw new WorkflowException('Explain what is missing so the faculty member can fix it.');
            }
            change_status($sub, 'revision_required', 'Incomplete: ' . $notes);
            add_comment((int) $sub['id'], 'Completeness check — please address: ' . $notes);
            notify((int) $sub['faculty_id'], 'revision_requested', 'Submission incomplete',
                "“{$sub['title']}” is missing requirements. Open it to see what to fix.", $link);
        }
    });
}

/** Assign a reviewer to the current version. */
function wf_assign_reviewer(array $sub, int $reviewerId, ?string $dueDate, string $notes = ''): void
{
    db_tx(function () use ($sub, $reviewerId, $dueDate, $notes) {
        if (!in_array($sub['status'], ['awaiting_assignment', 'resubmitted', 'under_review'], true)) {
            throw new WorkflowException('Reviewers can only be assigned after the completeness check.');
        }
        $rev = db_one("SELECT r.*, u.id AS user_id, u.first_name, u.last_name, u.status AS user_status
                         FROM reviewers r JOIN users u ON u.id = r.user_id WHERE r.id = :id", ['id' => $reviewerId]);
        if (!$rev || !$rev['is_active'] || $rev['user_status'] !== 'active') {
            throw new WorkflowException('That reviewer is not available.');
        }
        if ((int) $rev['user_id'] === (int) $sub['faculty_id']) {
            throw new WorkflowException('A faculty member cannot review their own material.');
        }
        $version = current_revision((int) $sub['id']);
        $dup = db_val("SELECT 1 FROM reviewer_assignments WHERE revision_id = :r AND reviewer_id = :v AND status <> 'cancelled'",
            ['r' => $version['id'], 'v' => $reviewerId]);
        if ($dup) {
            throw new WorkflowException('This reviewer is already assigned to the current version.');
        }
        if ($dueDate !== null && $dueDate !== '' && (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $dueDate) || strtotime($dueDate) < strtotime('today'))) {
            throw new WorkflowException('Choose a due date from today onward.');
        }
        $due = $dueDate ?: date('Y-m-d', strtotime('+' . (int) setting('review_due_days', 14) . ' days'));
        $aid = (int) db_val('INSERT INTO reviewer_assignments (submission_id, revision_id, reviewer_id, assigned_by, due_date, notes)
                             VALUES (:s, :r, :v, :u, :d, :n) RETURNING id',
            ['s' => $sub['id'], 'r' => $version['id'], 'v' => $reviewerId, 'u' => current_user_id(), 'd' => $due, 'n' => $notes ?: null]);
        if ($sub['status'] !== 'under_review') {
            change_status($sub, 'under_review', 'Reviewer assigned to v' . $version['version_no']);
            notify((int) $sub['faculty_id'], 'reviewer_assigned', 'Material is now under review',
                "A reviewer has been assigned to “{$sub['title']}” (v{$version['version_no']}).", submission_link((int) $sub['id']));
        }
        notify((int) $rev['user_id'], 'reviewer_assigned', 'New material assigned for review',
            "You were assigned to review “{$sub['title']}” (v{$version['version_no']}). Due " . fmt_date($due) . '.',
            url('app/review.php', ['assignment' => $aid]));
        log_activity('assignment.created', 'submission', (int) $sub['id'], ['reviewer_id' => $reviewerId, 'assignment_id' => $aid]);
    });
}

function wf_cancel_assignment(int $assignmentId): void
{
    db_tx(function () use ($assignmentId) {
        $a = db_one("SELECT ra.*, r.user_id FROM reviewer_assignments ra JOIN reviewers r ON r.id = ra.reviewer_id WHERE ra.id = :id", ['id' => $assignmentId]);
        if (!$a || !in_array($a['status'], ['assigned', 'in_progress'], true)) {
            throw new WorkflowException('Only open assignments can be cancelled.');
        }
        db_exec("UPDATE reviewer_assignments SET status = 'cancelled' WHERE id = :id", ['id' => $assignmentId]);
        $sub = load_submission((int) $a['submission_id']);
        notify((int) $a['user_id'], 'system', 'Review assignment cancelled',
            "Your assignment for “{$sub['title']}” was cancelled by IMDC.", null);
        log_activity('assignment.cancelled', 'submission', (int) $a['submission_id'], ['assignment_id' => $assignmentId]);
        // If no open/complete assignment remains on the current version, go back to awaiting assignment state
        $remaining = (int) db_val("SELECT count(*) FROM reviewer_assignments WHERE revision_id = :r AND status <> 'cancelled'", ['r' => $a['revision_id']]);
        if ($remaining === 0 && $sub['status'] === 'under_review') {
            db_exec("UPDATE submissions SET status = 'awaiting_assignment' WHERE id = :id", ['id' => $sub['id']]);
            db_exec('INSERT INTO submission_status_history (submission_id, from_status, to_status, changed_by, remarks)
                     VALUES (:s, :f, :t, :u, :r)',
                ['s' => $sub['id'], 'f' => 'under_review', 't' => 'awaiting_assignment', 'u' => current_user_id(), 'r' => 'All reviewer assignments cancelled']);
        }
    });
}

/**
 * Reviewer saves (draft) or submits an evaluation.
 * $scores = [criterion_id => ['score' => int, 'remarks' => string]]
 */
function wf_save_review(array $assignment, array $data, bool $final): int
{
    return db_tx(function () use ($assignment, $data, $final) {
        if (!in_array($assignment['status'], ['assigned', 'in_progress'], true)) {
            throw new WorkflowException('This review is closed.');
        }
        $sub = load_submission((int) $assignment['submission_id']);
        if ($sub['status'] !== 'under_review') {
            throw new WorkflowException('This submission is no longer under review.');
        }
        $criteria = db_all('SELECT * FROM evaluation_criteria WHERE is_active ORDER BY sort_order, id');
        $weighted = 0.0;
        $weights = 0.0;
        foreach ($criteria as $c) {
            $s = $data['scores'][$c['id']]['score'] ?? null;
            if ($s === null || $s === '') {
                if ($final) {
                    throw new WorkflowException("Score every criterion (missing: {$c['name']}).");
                }
                continue;
            }
            if (!preg_match('/^\d+$/', (string) $s) || (int) $s < 1 || (int) $s > (int) $c['max_score']) {
                throw new WorkflowException("Score for {$c['name']} must be between 1 and {$c['max_score']}.");
            }
            $weighted += ((int) $s / (int) $c['max_score']) * (float) $c['weight'];
            $weights += (float) $c['weight'];
        }
        $overall = $weights > 0 ? round($weighted / $weights * 100, 2) : null;
        $rec = $data['recommendation'] ?? '';
        if ($final) {
            if (!in_array($rec, ['approve', 'minor_revisions', 'major_revisions', 'reject'], true)) {
                throw new WorkflowException('Choose a recommendation.');
            }
            if (mb_strlen(trim($data['summary'] ?? '')) < 10) {
                throw new WorkflowException('Write an overall evaluation summary (at least 10 characters).');
            }
            if (in_array($rec, ['minor_revisions', 'major_revisions'], true) && mb_strlen(trim($data['recommendations'] ?? '')) < 10) {
                throw new WorkflowException('List the revisions the faculty member should make.');
            }
        }
        $completeness = isset($data['completeness_ok']) && $data['completeness_ok'] !== '' ? (int) $data['completeness_ok'] : null;

        $reviewId = db_val('SELECT id FROM reviews WHERE assignment_id = :a', ['a' => $assignment['id']]);
        $params = [
            'rec' => $rec ?: null, 'ov' => $overall, 'sum' => trim($data['summary'] ?? '') ?: null,
            'recs' => trim($data['recommendations'] ?? '') ?: null, 'st' => $final ? 'submitted' : 'draft',
            'c' => $completeness === null ? null : ($completeness ? 'true' : 'false'),
        ];
        if ($reviewId) {
            db_exec('UPDATE reviews SET recommendation = :rec, overall_score = :ov, summary = :sum, recommendations = :recs,
                            status = :st, completeness_ok = CAST(:c AS boolean),
                            submitted_at = CASE WHEN :st2 = \'submitted\' THEN now() ELSE NULL END
                      WHERE id = :id', $params + ['id' => $reviewId, 'st2' => $params['st']]);
        } else {
            $reviewId = db_val('INSERT INTO reviews (assignment_id, submission_id, revision_id, reviewer_id, recommendation, overall_score,
                                       summary, recommendations, status, completeness_ok, submitted_at)
                                VALUES (:a, :s, :r, :v, :rec, :ov, :sum, :recs, :st, CAST(:c AS boolean),
                                        CASE WHEN :st2 = \'submitted\' THEN now() ELSE NULL END) RETURNING id',
                $params + ['a' => $assignment['id'], 's' => $assignment['submission_id'], 'r' => $assignment['revision_id'],
                           'v' => $assignment['reviewer_id'], 'st2' => $params['st']]);
        }
        $reviewId = (int) $reviewId;
        foreach ($criteria as $c) {
            $s = $data['scores'][$c['id']]['score'] ?? '';
            if ($s === '' || $s === null) {
                db_exec('DELETE FROM review_scores WHERE review_id = :r AND criterion_id = :c', ['r' => $reviewId, 'c' => $c['id']]);
                continue;
            }
            db_exec('INSERT INTO review_scores (review_id, criterion_id, score, remarks) VALUES (:r, :c, :s, :m)
                     ON CONFLICT (review_id, criterion_id) DO UPDATE SET score = EXCLUDED.score, remarks = EXCLUDED.remarks',
                ['r' => $reviewId, 'c' => $c['id'], 's' => (int) $s, 'm' => trim($data['scores'][$c['id']]['remarks'] ?? '') ?: null]);
        }

        if (!$final) {
            db_exec("UPDATE reviewer_assignments SET status = 'in_progress' WHERE id = :id", ['id' => $assignment['id']]);
            log_activity('review.saved', 'submission', (int) $sub['id'], ['review_id' => $reviewId]);
            return $reviewId;
        }

        db_exec("UPDATE reviewer_assignments SET status = 'completed', completed_at = now() WHERE id = :id", ['id' => $assignment['id']]);
        log_activity('review.submitted', 'submission', (int) $sub['id'], ['review_id' => $reviewId, 'recommendation' => $rec]);
        $link = submission_link((int) $sub['id']);
        notify_roles(['admin', 'staff'], 'review_completed', 'Review completed',
            "A review of “{$sub['title']}” was submitted (" . recommendation_label($rec) . ').', $link);
        notify((int) $sub['faculty_id'], 'review_completed', 'Review completed',
            "A reviewer finished evaluating “{$sub['title']}”.", $link);

        // When every reviewer on this version is done, act on the recommendations.
        $open = (int) db_val("SELECT count(*) FROM reviewer_assignments WHERE revision_id = :r AND status IN ('assigned','in_progress')",
            ['r' => $assignment['revision_id']]);
        if ($open === 0) {
            $recs = array_column(db_all("SELECT recommendation FROM reviews WHERE revision_id = :r AND status = 'submitted'",
                ['r' => $assignment['revision_id']]), 'recommendation');
            if (array_intersect($recs, ['minor_revisions', 'major_revisions'])) {
                change_status(load_submission((int) $sub['id']), 'revision_required', 'Reviewer requested revisions');
                notify((int) $sub['faculty_id'], 'revision_requested', 'Revision requested',
                    "Reviewers requested revisions to “{$sub['title']}”. Read the feedback and upload a revised version.", $link);
            } else {
                notify_roles(['admin'], 'review_completed', 'Ready for final decision',
                    "All reviews for “{$sub['title']}” are in. A final decision is needed.", url('app/approvals.php'));
            }
        }
        return $reviewId;
    });
}

/** Final approval decision – administrators only. */
function wf_decide(array $sub, string $decision, string $remarks): void
{
    db_tx(function () use ($sub, $decision, $remarks) {
        if (!can('approvals.decide')) {
            throw new WorkflowException('Only authorized personnel can make approval decisions.');
        }
        if (!in_array($sub['status'], ['under_review', 'resubmitted'], true)) {
            throw new WorkflowException('A decision can only be made while the material is under review or resubmitted.');
        }
        if (!in_array($decision, ['approved', 'approved_minor', 'major_revisions', 'rejected'], true)) {
            throw new WorkflowException('Choose a valid decision.');
        }
        if (!db_val("SELECT 1 FROM reviews WHERE submission_id = :s AND status = 'submitted'", ['s' => $sub['id']])) {
            throw new WorkflowException('At least one submitted review is required before a decision.');
        }
        if ($decision !== 'approved' && mb_strlen(trim($remarks)) < 5) {
            throw new WorkflowException('Add remarks explaining the decision.');
        }
        $rev = current_revision((int) $sub['id']);
        db_exec('INSERT INTO approvals (submission_id, revision_id, decision, remarks, decided_by) VALUES (:s, :r, :d, :m, :u)',
            ['s' => $sub['id'], 'r' => $rev['id'], 'd' => $decision, 'm' => trim($remarks) ?: null, 'u' => current_user_id()]);
        db_exec("UPDATE reviewer_assignments SET status = 'cancelled' WHERE revision_id = :r AND status IN ('assigned','in_progress')", ['r' => $rev['id']]);
        db_exec('UPDATE submissions SET final_decision = :d WHERE id = :id', ['d' => $decision, 'id' => $sub['id']]);
        $label = decision_meta($decision)[0];
        $link = submission_link((int) $sub['id']);
        switch ($decision) {
            case 'approved':
                change_status($sub, 'approved', 'Final decision: ' . $label);
                db_exec("UPDATE revisions SET status = 'final' WHERE id = :id", ['id' => $rev['id']]);
                notify((int) $sub['faculty_id'], 'material_approved', 'Material approved',
                    "Congratulations! “{$sub['title']}” has been approved.", $link);
                if (setting_bool('auto_archive')) {
                    wf_archive(load_submission((int) $sub['id']), 'campus');
                }
                break;
            case 'approved_minor':
            case 'major_revisions':
                change_status($sub, 'revision_required', 'Final decision: ' . $label);
                notify((int) $sub['faculty_id'], 'revision_requested', $label,
                    "“{$sub['title']}”: {$label}. Upload a revised version to continue.", $link);
                break;
            case 'rejected':
                change_status($sub, 'rejected', 'Final decision: ' . $label);
                notify((int) $sub['faculty_id'], 'material_rejected', 'Material not approved',
                    "“{$sub['title']}” was not approved. Open it to read the remarks.", $link);
                break;
        }
        if (trim($remarks) !== '') {
            add_comment((int) $sub['id'], "Decision ({$label}): " . trim($remarks));
        }
        log_activity('approval.decided', 'submission', (int) $sub['id'], ['decision' => $decision]);
    });
}

/**
 * Faculty uploads a revised version (v+1) after a revision request.
 * $carrySupportingIds: supporting files of the previous version to copy forward.
 */
function wf_resubmit(array $sub, array $mainFile, array $supporting, string $notes, array $carrySupportingIds = []): int
{
    return db_tx(function () use ($sub, $mainFile, $supporting, $notes, $carrySupportingIds) {
        if ($sub['status'] !== 'revision_required') {
            throw new WorkflowException('This material is not waiting for a revision.');
        }
        if (mb_strlen(trim($notes)) < 10) {
            throw new WorkflowException('Describe what you changed (at least 10 characters).');
        }
        $prev = current_revision((int) $sub['id']);
        $newNo = (int) $prev['version_no'] + 1;
        db_exec("UPDATE revisions SET status = 'superseded' WHERE id = :id", ['id' => $prev['id']]);
        $revId = (int) db_val('INSERT INTO revisions (submission_id, version_no, change_notes, submitted_by) VALUES (:s, :v, :n, :u) RETURNING id',
            ['s' => $sub['id'], 'v' => $newNo, 'n' => trim($notes), 'u' => current_user_id()]);
        store_upload($mainFile, $revId, 'main');
        foreach ($supporting as $f) {
            store_upload($f, $revId, 'supporting');
        }
        // Carry forward unchanged supporting documents (copied so each version stays self-contained)
        foreach ($carrySupportingIds as $fid) {
            $f = db_one("SELECT * FROM submission_files WHERE id = :id AND revision_id = :r AND file_role = 'supporting'", ['id' => (int) $fid, 'r' => $prev['id']]);
            if (!$f) {
                continue;
            }
            $ext = pathinfo($f['stored_name'], PATHINFO_EXTENSION);
            $newName = date('Y/m') . '/' . bin2hex(random_bytes(16)) . '.' . $ext;
            @mkdir(dirname(config('upload_dir') . '/' . $newName), 0775, true);
            if (@copy(stored_file_path($f), config('upload_dir') . '/' . $newName)) {
                db_exec('INSERT INTO submission_files (revision_id, file_role, original_name, stored_name, mime_type, file_size, sha256, uploaded_by)
                         VALUES (:r, \'supporting\', :o, :s, :m, :z, :h, :u)',
                    ['r' => $revId, 'o' => $f['original_name'], 's' => $newName, 'm' => $f['mime_type'], 'z' => $f['file_size'], 'h' => $f['sha256'], 'u' => current_user_id()]);
            }
        }
        db_exec('UPDATE submissions SET current_version = :v WHERE id = :id', ['v' => $newNo, 'id' => $sub['id']]);
        change_status($sub, 'resubmitted', "Version {$newNo} uploaded");
        $link = submission_link((int) $sub['id']);
        notify((int) $sub['faculty_id'], 'submission_success', 'Revision submitted',
            "Version {$newNo} of “{$sub['title']}” was submitted to IMDC.", $link);
        notify_roles(['admin', 'staff'], 'submission_received', 'Revised version received',
            full_name($sub, 'faculty_') . " uploaded v{$newNo} of “{$sub['title']}”.", $link);
        foreach (db_all("SELECT DISTINCT r.user_id FROM reviewer_assignments ra JOIN reviewers r ON r.id = ra.reviewer_id
                         WHERE ra.submission_id = :s AND ra.status = 'completed'", ['s' => $sub['id']]) as $r) {
            notify((int) $r['user_id'], 'submission_received', 'Material you reviewed was revised',
                "“{$sub['title']}” now has version {$newNo}. IMDC may ask you to re-review it.", null);
        }
        log_activity('submission.resubmitted', 'submission', (int) $sub['id'], ['version' => $newNo]);
        return $newNo;
    });
}

function wf_archive(array $sub, string $visibility): void
{
    db_tx(function () use ($sub, $visibility) {
        if (!in_array($visibility, ['campus', 'department', 'restricted'], true)) {
            throw new WorkflowException('Choose who can see the archived copy.');
        }
        $rev = current_revision((int) $sub['id']);
        change_status($sub, 'archived', 'Archived (' . $visibility . ')');
        $code = sprintf('IMDC-%s-%s-%04d', $sub['department_code'], substr($sub['academic_year'], 2, 2) . substr($sub['academic_year'], 7, 2), $sub['id']);
        db_exec('INSERT INTO archived_materials (submission_id, revision_id, archive_code, visibility, archived_by) VALUES (:s, :r, :c, :v, :u)',
            ['s' => $sub['id'], 'r' => $rev['id'], 'c' => $code, 'v' => $visibility, 'u' => current_user_id()]);
        db_exec("UPDATE revisions SET status = 'final' WHERE id = :id", ['id' => $rev['id']]);
        notify((int) $sub['faculty_id'], 'material_archived', 'Material archived',
            "“{$sub['title']}” is now in the IM archive as {$code}.", submission_link((int) $sub['id']));
        log_activity('archive.created', 'submission', (int) $sub['id'], ['code' => $code, 'visibility' => $visibility]);
    });
}

function add_comment(int $submissionId, string $text, ?int $reviewId = null): void
{
    $rev = current_revision($submissionId);
    db_exec('INSERT INTO review_comments (submission_id, review_id, revision_id, user_id, comment) VALUES (:s, :r, :v, :u, :c)',
        ['s' => $submissionId, 'r' => $reviewId, 'v' => $rev['id'] ?? null, 'u' => current_user_id(), 'c' => $text]);
}

/* ------------------------------------------------------------------
 *  Progress tracker & guidance
 * ------------------------------------------------------------------ */

/**
 * Returns the visual steps with a state each: done | current | warn | fail | skip | todo.
 */
function progress_steps(array $sub): array
{
    $steps = [
        ['key' => 'submit', 'label' => 'Submitted', 'icon' => 'send'],
        ['key' => 'check', 'label' => 'Initial check', 'icon' => 'search'],
        ['key' => 'assign', 'label' => 'Reviewer assigned', 'icon' => 'person-plus'],
        ['key' => 'review', 'label' => 'Review', 'icon' => 'eyeglasses'],
        ['key' => 'revise', 'label' => 'Revision', 'icon' => 'arrow-repeat'],
        ['key' => 'decide', 'label' => 'Decision', 'icon' => 'patch-check'],
        ['key' => 'archive', 'label' => 'Archived', 'icon' => 'archive'],
    ];
    $revised = (int) $sub['current_version'] > 1;
    // index of the step in progress, plus overrides
    [$current, $state] = match ($sub['status']) {
        'draft'               => [0, 'current'],
        'submitted'           => [1, 'todo-next'],
        'initial_checking'    => [1, 'current'],
        'awaiting_assignment' => [2, 'current'],
        'under_review'        => [3, 'current'],
        'revision_required'   => [4, 'warn'],
        'resubmitted'         => [5, 'current'],
        'approved'            => [6, 'current'],
        'rejected'            => [5, 'fail'],
        'archived'            => [7, 'done'],
        default               => [0, 'current'],
    };
    foreach ($steps as $i => &$s) {
        if ($i < $current) {
            $s['state'] = 'done';
        } elseif ($i === $current) {
            $s['state'] = $state === 'todo-next' ? 'current' : $state;
        } else {
            $s['state'] = 'todo';
        }
        if ($s['key'] === 'revise' && $s['state'] === 'done' && !$revised) {
            $s['state'] = 'skip';
            $s['label'] = 'No revision';
        }
        if ($s['key'] === 'revise' && $revised && $s['state'] !== 'warn') {
            $s['label'] = 'Revised (v' . $sub['current_version'] . ')';
        }
    }
    if ($sub['status'] === 'rejected') {
        $steps[5]['label'] = 'Rejected';
    }
    if ($sub['status'] === 'resubmitted') {
        $steps[5]['label'] = 'Re-check / decision';
    }
    return $steps;
}

/** One-line "what happens next" guidance for the viewer. */
function next_action_text(array $sub, string $role): string
{
    $mine = $role === 'faculty';
    return match ($sub['status']) {
        'draft'               => $mine ? 'Finish your draft and click “Submit to IMDC”.' : 'The faculty member has not submitted this yet.',
        'submitted'           => $mine ? 'IMDC will check your submission for completeness.' : 'Start the completeness check.',
        'initial_checking'    => $mine ? 'IMDC is checking your files and details.' : 'Mark the submission complete or return it to the faculty member.',
        'awaiting_assignment' => $mine ? 'IMDC will assign a reviewer shortly.' : 'Assign a reviewer to evaluate this material.',
        'under_review'        => $mine ? 'A reviewer is evaluating your material. You will be notified of the result.'
                                       : ($role === 'admin' ? 'Wait for reviews, then record the final decision.' : 'Reviewers are evaluating this material.'),
        'revision_required'   => $mine ? 'Read the feedback below and upload a revised version.' : 'Waiting for the faculty member to revise.',
        'resubmitted'         => $mine ? 'IMDC will re-check your revised version.' : 'Re-check the revision, re-assign a reviewer, or record a decision.',
        'approved'            => $mine ? 'Approved! IMDC will archive the final version.' : 'Archive the approved version.',
        'rejected'            => $mine ? 'This material was not approved. See the remarks below.' : 'Closed — rejected.',
        'archived'            => 'Final version stored in the IM archive.',
        default               => '',
    };
}

function generate_reference(int $id): string
{
    return sprintf('IM-%s-%04d', date('Y'), $id);
}
