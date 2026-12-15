<?php
/**
 * Audit / activity logging.
 */

function log_activity(string $action, ?string $entityType = null, ?int $entityId = null, array $details = [], ?int $userId = null): void
{
    try {
        if ($userId === null && function_exists('current_user_id')) {
            $userId = current_user_id();
        }
        db_exec(
            'INSERT INTO activity_logs (user_id, action, entity_type, entity_id, details, ip_address, user_agent)
             VALUES (:u, :a, :t, :i, CAST(:d AS jsonb), :ip, :ua)',
            [
                'u'  => $userId,
                'a'  => $action,
                't'  => $entityType,
                'i'  => $entityId,
                'd'  => $details ? json_encode($details, JSON_UNESCAPED_UNICODE) : null,
                'ip' => client_ip(),
                'ua' => substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 255),
            ]
        );
    } catch (Throwable $e) {
        error_log('[IMFlow] audit log failed: ' . $e->getMessage());
    }
}

function activity_label(string $action): string
{
    $map = [
        'auth.login' => 'Signed in', 'auth.logout' => 'Signed out', 'auth.login_failed' => 'Failed sign-in',
        'auth.register' => 'Registered an account', 'auth.password_reset' => 'Reset password',
        'auth.password_reset_requested' => 'Requested password reset', 'auth.locked' => 'Account temporarily locked',
        'submission.created' => 'Created a submission', 'submission.submitted' => 'Submitted a material',
        'submission.updated' => 'Updated a draft', 'submission.status' => 'Changed submission status',
        'submission.resubmitted' => 'Resubmitted a revision', 'submission.deleted' => 'Deleted a draft',
        'assignment.created' => 'Assigned a reviewer', 'assignment.cancelled' => 'Cancelled a reviewer assignment',
        'review.saved' => 'Saved a review draft', 'review.submitted' => 'Submitted a review',
        'approval.decided' => 'Recorded an approval decision', 'archive.created' => 'Archived a material',
        'comment.added' => 'Added a comment', 'file.downloaded' => 'Downloaded a file',
        'user.verified' => 'Verified a faculty account', 'user.rejected' => 'Rejected a registration',
        'user.updated' => 'Updated a user', 'user.created' => 'Created a user', 'profile.updated' => 'Updated profile',
        'profile.password' => 'Changed password', 'settings.updated' => 'Updated system settings',
        'department.saved' => 'Saved a department', 'criteria.saved' => 'Saved review criteria',
        'report.exported' => 'Exported a report', 'security.csrf_failed' => 'Blocked request (CSRF)',
        'reviewer.updated' => 'Updated reviewer settings', 'materialtype.saved' => 'Saved a material type',
    ];
    return $map[$action] ?? ucfirst(str_replace(['.', '_'], ' ', $action));
}
