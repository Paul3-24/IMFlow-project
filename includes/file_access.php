<?php
/**
 * Shared permission check for downloading / previewing a stored file.
 * Returns [fileRow, submissionRow] or aborts.
 */
function authorize_file(int $fileId, array $user): array
{
    $f = db_one('SELECT f.*, r.submission_id, r.version_no FROM submission_files f JOIN revisions r ON r.id = f.revision_id WHERE f.id = :id', ['id' => $fileId]);
    if (!$f) {
        abort(404, 'File not found.');
    }
    $sub = load_submission((int) $f['submission_id']);
    if (!$sub || !can_view_submission($sub, $user)) {
        abort(403, 'You do not have access to this file.');
    }
    $isOwner = (int) $sub['faculty_id'] === (int) $user['id'];
    $isStaff = in_array($user['role'], ['admin', 'staff'], true);
    $isReviewer = $user['role'] === 'reviewer' && is_assigned_reviewer((int) $sub['id'], (int) $user['id']);
    if ($sub['status'] === 'draft' && !$isOwner) {
        abort(403, 'You do not have access to this file.');
    }
    if (!$isOwner && !$isStaff && !$isReviewer) {
        // Archive visitors may only open the archived final version
        $finalRev = (int) db_val('SELECT revision_id FROM archived_materials WHERE submission_id = :s', ['s' => $sub['id']]);
        if ((int) $f['revision_id'] !== $finalRev) {
            abort(403, 'Only the archived final version is available.');
        }
    }
    return [$f, $sub];
}
