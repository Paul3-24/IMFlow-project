<?php
/**
 * IMFlow AI configuration (administrators): provider status, feature switches,
 * privacy authorization, request limits, chatbot knowledge base and usage log.
 * API keys are NOT editable here; they live in the server environment (.env).
 */
require __DIR__ . '/../../includes/bootstrap.php';
$user = require_perm('settings.manage');
$tab = in_array($_GET['tab'] ?? '', ['config', 'knowledge', 'usage'], true) ? $_GET['tab'] : 'config';

$boolKeys = ['ai_enabled', 'ai_feature_analysis', 'ai_feature_writing', 'ai_feature_evaluation', 'ai_feature_revision', 'ai_feature_chatbot',
             'ai_feature_insights', 'ai_external_authorized', 'ai_redact_personal'];
$numKeys = ['ai_hourly_limit' => [1, 1000], 'ai_daily_limit' => [1, 10000], 'ai_max_input_chars' => [2000, 400000], 'ai_chat_history_turns' => [0, 20]];

if (is_post()) {
    verify_csrf();
    try {
        switch ($_POST['form'] ?? '') {
            case 'config':
                $changes = [];
                foreach ($boolKeys as $k) {
                    $v = !empty($_POST['s'][$k]) ? '1' : '0';
                    if ($v !== (string) setting($k, '0')) $changes[$k] = $v;
                }
                foreach ($numKeys as $k => [$min, $max]) {
                    $v = trim((string) ($_POST['s'][$k] ?? ''));
                    if (!preg_match('/^\d+$/', $v) || (int) $v < $min || (int) $v > $max) {
                        throw new InvalidArgumentException(db_val('SELECT label FROM system_settings WHERE key = :k', ['k' => $k]) . " must be a whole number from $min to $max.");
                    }
                    if ($v !== (string) setting($k)) $changes[$k] = $v;
                }
                if ((int) ($changes['ai_daily_limit'] ?? setting('ai_daily_limit')) < (int) ($changes['ai_hourly_limit'] ?? setting('ai_hourly_limit'))) {
                    throw new InvalidArgumentException('The daily limit cannot be lower than the hourly limit.');
                }
                db_tx(function () use ($changes, $user) {
                    foreach ($changes as $k => $v) {
                        db_exec('UPDATE system_settings SET value = :v, updated_by = :u, updated_at = now() WHERE key = :k', ['v' => $v, 'u' => $user['id'], 'k' => $k]);
                    }
                });
                if (isset($changes['ai_external_authorized'])) {
                    log_activity($changes['ai_external_authorized'] === '1' ? 'ai.authorization_granted' : 'ai.authorization_revoked', 'settings', null,
                        ['provider' => AIService::provider(), 'reference' => mb_substr(trim((string) ($_POST['auth_reference'] ?? '')), 0, 200)]);
                }
                log_activity('ai.settings_updated', 'settings', null, ['changed' => array_keys($changes)]);
                flash('success', $changes ? 'AI settings saved.' : 'No changes to save.');
                break;
            case 'article':
                $aid = int_param('id');
                $title = trim((string) ($_POST['title'] ?? ''));
                $content = trim((string) ($_POST['content'] ?? ''));
                $aud = (string) ($_POST['audience'] ?? 'all');
                $cat = preg_replace('/[^a-z_]/', '', strtolower(trim((string) ($_POST['category'] ?? 'general')))) ?: 'general';
                if (!empty($_POST['delete']) && $aid) {
                    db_exec('DELETE FROM ai_knowledge_articles WHERE id = :id', ['id' => $aid]);
                    log_activity('ai.knowledge_deleted', 'ai_knowledge', $aid);
                    flash('success', 'Article deleted.');
                    break;
                }
                if (mb_strlen($title) < 4 || mb_strlen($title) > 200) throw new InvalidArgumentException('Title must be 4–200 characters.');
                if (mb_strlen($content) < 20 || mb_strlen($content) > 20000) throw new InvalidArgumentException('Content must be 20–20,000 characters.');
                if (!in_array($aud, ['all', 'faculty', 'reviewer', 'staff_admin', 'admin'], true)) throw new InvalidArgumentException('Choose who may see this article.');
                if (db_val('SELECT 1 FROM ai_knowledge_articles WHERE lower(title) = lower(:t) AND id <> :id', ['t' => $title, 'id' => $aid])) throw new InvalidArgumentException('An article with that title already exists.');
                $p = ['t' => $title, 'c' => $content, 'a' => $aud, 'cat' => mb_substr($cat, 0, 40), 'ap' => !empty($_POST['is_approved']), 'u' => $user['id']];
                if ($aid) db_exec('UPDATE ai_knowledge_articles SET title = :t, content = :c, audience = :a, category = :cat, is_approved = :ap, updated_by = :u WHERE id = :id', $p + ['id' => $aid]);
                else db_exec('INSERT INTO ai_knowledge_articles (title, content, audience, category, is_approved, updated_by) VALUES (:t, :c, :a, :cat, :ap, :u)', $p);
                log_activity('ai.knowledge_saved', 'ai_knowledge', $aid ?: null, ['title' => $title]);
                flash('success', 'Knowledge article saved.');
                break;
        }
    } catch (InvalidArgumentException $e) {
        flash('danger', $e->getMessage());
    }
    redirect('app/admin/ai-settings.php', ['tab' => $tab]);
}

settings_all(true);
$labels = array_column(db_all("SELECT key, label FROM system_settings WHERE key LIKE 'ai\\_%'"), 'label', 'key');
$problem = AIService::configurationProblem();
$audLabels = ['all' => 'Everyone', 'faculty' => 'Faculty', 'reviewer' => 'Reviewers', 'staff_admin' => 'IMDC staff & admins', 'admin' => 'Administrators only'];

$pageTitle = 'IMFlow AI Settings';
$pageDesc = 'Configure the AI Assistant: features, privacy, limits and the chatbot\'s knowledge base.';
$activeNav = 'settings';
$breadcrumbs = [['System Settings', url('app/admin/settings.php')], ['IMFlow AI', null]];
require APP_ROOT . '/includes/layout/app_top.php';
?>
<div class="card-x">
    <nav class="tabs-x">
        <?php foreach (['config' => ['sliders', 'Configuration'], 'knowledge' => ['journal-bookmark', 'Knowledge base'], 'usage' => ['activity', 'Usage log']] as $k => [$ic, $l]): ?>
            <a class="<?= $tab === $k ? 'on' : '' ?>" href="?tab=<?= $k ?>"><i class="bi bi-<?= $ic ?>"></i><?= $l ?></a>
        <?php endforeach; ?>
    </nav>
    <div class="card-body">
<?php if ($tab === 'config'): ?>
    <div class="row g-4">
        <div class="col-xl-5">
            <div class="p-3 rounded-3 border mb-3">
                <h3 class="h6 mb-3">AI provider <span class="small text-muted fw-normal">(set in the server's .env file)</span></h3>
                <dl class="dl-x mb-0" style="grid-template-columns:120px 1fr">
                    <dt>Provider</dt><dd><?= e(AIService::providerLabel()) ?> <code class="small">AI_PROVIDER=<?= e(AIService::provider()) ?></code></dd>
                    <dt>Model</dt><dd><code><?= e(AIService::model()) ?></code></dd>
                    <dt>API key</dt><dd><?php if (AIService::isMock()): ?>Not needed<?php elseif (!empty(AIService::providerConfig()['api_key'])): ?><span class="text-success"><i class="bi bi-check-circle"></i> Set</span> <span class="text-muted small">(never shown)</span><?php else: ?><span class="text-danger">Missing</span><?php endif; ?></dd>
                    <dt>Data location</dt><dd><?= AIService::isExternal() ? 'External service: material text leaves this server' : 'This server / local network' ?></dd>
                    <dt>Timeout</dt><dd><?= (int) config('ai.timeout') ?> s, <?= (int) config('ai.retries') ?> retry</dd>
                    <dt>PDF reader</dt><dd><?= config('ai.pdftotext_path') ? 'pdftotext (' . e(basename((string) config('ai.pdftotext_path'))) . ')' : 'Built-in (pdftotext used automatically if on PATH)' ?></dd>
                    <dt>Status</dt><dd><?= $problem ? '<span class="text-danger">' . e($problem) . '</span>' : '<span class="text-success"><i class="bi bi-check-circle"></i> Ready</span>' ?></dd>
                </dl>
                <?php if (AIService::isMock()): ?><p class="small text-muted mt-3 mb-0">The offline demo provider uses simple text rules instead of a language model, so results are basic. Set <code>AI_PROVIDER</code> and an API key in <code>.env</code> to use a real model. See the README, section "IMFlow AI".</p><?php endif; ?>
            </div>
        </div>
        <div class="col-xl-7">
            <form method="post"><?= csrf_field() ?><input type="hidden" name="form" value="config">
                <h3 class="h6 small-caps text-muted mb-1">Features</h3>
                <?php foreach (['ai_enabled', 'ai_feature_analysis', 'ai_feature_writing', 'ai_feature_evaluation', 'ai_feature_revision', 'ai_feature_chatbot', 'ai_feature_insights'] as $k): ?>
                    <div class="setting-row"><label class="fw-semibold small" for="s_<?= $k ?>"><?= e($labels[$k] ?? $k) ?><?= $k === 'ai_enabled' ? '<span class="d-block text-muted fw-normal">Master switch. Off hides every AI feature.</span>' : '' ?></label>
                        <div class="form-check form-switch"><input class="form-check-input" type="checkbox" role="switch" id="s_<?= $k ?>" name="s[<?= $k ?>]" value="1" <?= setting_bool($k) ? 'checked' : '' ?>></div></div>
                <?php endforeach; ?>
                <h3 class="h6 small-caps text-muted mt-4 mb-1">Privacy</h3>
                <div class="setting-row"><label class="fw-semibold small" for="s_ai_external_authorized"><?= e($labels['ai_external_authorized']) ?>
                    <span class="d-block text-muted fw-normal">Turn on only after the university has approved sending instructional materials to this provider (data privacy review, provider terms that exclude training on API data).</span></label>
                    <div class="form-check form-switch"><input class="form-check-input" type="checkbox" role="switch" id="s_ai_external_authorized" name="s[ai_external_authorized]" value="1" <?= setting_bool('ai_external_authorized') ? 'checked' : '' ?>></div></div>
                <div class="setting-row"><label class="fw-semibold small" for="authRef">Authorization reference <span class="d-block text-muted fw-normal">Memo or approval number, recorded in the audit log when you change the switch above</span></label>
                    <div><input class="form-control" id="authRef" name="auth_reference" maxlength="200" placeholder="e.g. Office of the Campus Director memo no. …"></div></div>
                <div class="setting-row"><label class="fw-semibold small" for="s_ai_redact_personal"><?= e($labels['ai_redact_personal']) ?></label>
                    <div class="form-check form-switch"><input class="form-check-input" type="checkbox" role="switch" id="s_ai_redact_personal" name="s[ai_redact_personal]" value="1" <?= setting_bool('ai_redact_personal') ? 'checked' : '' ?>></div></div>
                <h3 class="h6 small-caps text-muted mt-4 mb-1">Limits</h3>
                <?php foreach ($numKeys as $k => [$min, $max]): ?>
                    <div class="setting-row"><label class="fw-semibold small" for="s_<?= $k ?>"><?= e($labels[$k] ?? $k) ?></label>
                        <div><input class="form-control" type="number" id="s_<?= $k ?>" name="s[<?= $k ?>]" min="<?= $min ?>" max="<?= $max ?>" value="<?= e(setting($k)) ?>"></div></div>
                <?php endforeach; ?>
                <div class="text-end mt-3"><button class="btn btn-primary"><i class="bi bi-check2"></i>Save AI settings</button></div>
            </form>
        </div>
    </div>

<?php elseif ($tab === 'knowledge'):
    $articles = db_all('SELECT k.*, u.first_name, u.last_name FROM ai_knowledge_articles k LEFT JOIN users u ON u.id = k.updated_by ORDER BY k.category, k.title'); ?>
    <p class="small text-muted">The chatbot answers only from <b>approved</b> articles that the user's role may see. Add the IMDC's official guidelines here (formats, templates, deadlines). If an answer is not covered, the chatbot refers the user to IMDC instead of guessing.</p>
    <?php foreach (array_merge($articles, [null]) as $a): ?>
        <details class="kb-item"<?= $a ? '' : ' open' ?>>
            <summary><?= $a ? '<b>' . e($a['title']) . '</b> <span class="chip">' . e($audLabels[$a['audience']]) . '</span> <span class="chip">' . e($a['category']) . '</span>' . ($a['is_approved'] ? '' : ' <span class="status-badge tone-warning">Not approved</span>') : '<b><i class="bi bi-plus-lg"></i> Add an article</b>' ?></summary>
            <form method="post" class="pt-3" data-validate><?= csrf_field() ?><input type="hidden" name="form" value="article"><input type="hidden" name="id" value="<?= (int) ($a['id'] ?? 0) ?>">
                <div class="row g-2">
                    <div class="col-md-6"><label class="form-label small">Title</label><input class="form-control form-control-sm" name="title" value="<?= e($a['title'] ?? '') ?>" required maxlength="200"></div>
                    <div class="col-md-3"><label class="form-label small">Visible to</label><select class="form-select form-select-sm" name="audience"><?php foreach ($audLabels as $k => $l): ?><option value="<?= $k ?>" <?= ($a['audience'] ?? 'all') === $k ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select></div>
                    <div class="col-md-3"><label class="form-label small">Category</label><input class="form-control form-control-sm" name="category" value="<?= e($a['category'] ?? 'general') ?>" maxlength="40"></div>
                    <div class="col-12"><label class="form-label small">Content</label><textarea class="form-control form-control-sm" name="content" rows="5" required maxlength="20000"><?= e($a['content'] ?? '') ?></textarea></div>
                </div>
                <div class="d-flex flex-wrap align-items-center gap-3 mt-2">
                    <div class="form-check form-switch m-0"><input class="form-check-input" type="checkbox" name="is_approved" value="1" id="ap<?= (int) ($a['id'] ?? 0) ?>" <?= ($a['is_approved'] ?? true) ? 'checked' : '' ?>><label class="form-check-label small" for="ap<?= (int) ($a['id'] ?? 0) ?>">Approved source</label></div>
                    <button class="btn btn-sm btn-primary"><?= $a ? 'Save' : 'Add article' ?></button>
                    <?php if ($a): ?><button class="btn btn-sm btn-light text-danger" name="delete" value="1" data-confirm="Delete this article?">Delete</button>
                        <span class="small text-muted ms-auto">Updated <?= e(time_ago($a['updated_at'])) ?><?= $a['first_name'] ? ' by ' . e(full_name($a)) : '' ?></span><?php endif; ?>
                </div>
            </form>
        </details>
    <?php endforeach; ?>

<?php else:
    $totals = db_one("SELECT
        (SELECT count(*) FROM ai_analysis_results WHERE created_at > now() - interval '30 days') AS analyses,
        (SELECT count(*) FROM ai_analysis_results WHERE status = 'failed' AND created_at > now() - interval '30 days') AS failed,
        (SELECT count(*) FROM ai_revision_comparisons WHERE created_at > now() - interval '30 days') AS comparisons,
        (SELECT count(*) FROM ai_chat_history WHERE role = 'user' AND created_at > now() - interval '30 days') AS questions,
        (SELECT count(*) FROM ai_chat_history WHERE role = 'assistant' AND is_fallback AND created_at > now() - interval '30 days') AS fallbacks,
        (SELECT COALESCE(sum(input_tokens), 0) + COALESCE(sum(output_tokens), 0) FROM ai_analysis_results WHERE created_at > now() - interval '30 days')
      + (SELECT COALESCE(sum(input_tokens), 0) + COALESCE(sum(output_tokens), 0) FROM ai_chat_history WHERE created_at > now() - interval '30 days')
      + (SELECT COALESCE(sum(input_tokens), 0) + COALESCE(sum(output_tokens), 0) FROM ai_revision_comparisons WHERE created_at > now() - interval '30 days') AS tokens");
    $log = db_all("(SELECT a.created_at, u.first_name, u.last_name, a.analysis_type AS kind, a.source_label AS detail, a.status, a.provider, a.duration_ms, a.error_message
                      FROM ai_analysis_results a JOIN users u ON u.id = a.user_id)
                   UNION ALL
                   (SELECT c.created_at, u.first_name, u.last_name, 'revision_comparison', s.reference_no, c.status, c.provider, c.duration_ms, c.error_message
                      FROM ai_revision_comparisons c JOIN users u ON u.id = c.requested_by JOIN submissions s ON s.id = c.submission_id)
                   UNION ALL
                   (SELECT h.created_at, u.first_name, u.last_name, 'chat', CASE WHEN h.is_fallback THEN 'Referred to IMDC (no approved source)' ELSE 'Answered' END,
                           CASE WHEN h.error_message IS NULL THEN 'completed' ELSE 'failed' END, h.provider, h.duration_ms, h.error_message
                      FROM ai_chat_history h JOIN users u ON u.id = h.user_id WHERE h.role = 'assistant')
                   ORDER BY created_at DESC LIMIT 60"); ?>
    <div class="row g-3 mb-4">
        <div class="col-6 col-lg-2"><?= stat_card('Analyses', $totals['analyses'], 'file-earmark-text', 'primary', '30 days') ?></div>
        <div class="col-6 col-lg-2"><?= stat_card('Failed', $totals['failed'], 'exclamation-octagon', $totals['failed'] ? 'danger' : 'success', '30 days') ?></div>
        <div class="col-6 col-lg-2"><?= stat_card('Comparisons', $totals['comparisons'], 'arrow-left-right', 'info', '30 days') ?></div>
        <div class="col-6 col-lg-2"><?= stat_card('Chat questions', $totals['questions'], 'chat-dots', 'purple', '30 days') ?></div>
        <div class="col-6 col-lg-2"><?= stat_card('Referred to IMDC', $totals['fallbacks'], 'signpost', 'warning', 'No approved source') ?></div>
        <div class="col-6 col-lg-2"><?= stat_card('Tokens', number_format((int) $totals['tokens']), 'cpu', 'secondary', 'Reported by provider') ?></div>
    </div>
    <p class="small text-muted">Every AI request is recorded. Document text is not shown here; results are visible to the person who ran them and to administrators.</p>
    <div class="table-responsive"><table class="table table-x"><thead><tr><th>When</th><th>User</th><th>Feature</th><th>Detail</th><th>Status</th><th>Provider</th><th class="text-end">Time</th></tr></thead><tbody>
        <?php foreach ($log as $l): ?><tr><td class="small text-nowrap"><?= e(fmt_datetime($l['created_at'])) ?></td><td class="small"><?= e(full_name($l)) ?></td>
            <td class="small"><?= e(AI_TYPE_META[$l['kind']][0] ?? ($l['kind'] === 'chat' ? 'Chatbot' : 'Revision comparison')) ?></td>
            <td class="small"><?= e(mb_strimwidth((string) $l['detail'], 0, 60, '…')) ?><?php if ($l['error_message']): ?><div class="text-danger"><?= e(mb_strimwidth($l['error_message'], 0, 120, '…')) ?></div><?php endif; ?></td>
            <td><span class="status-badge tone-<?= $l['status'] === 'completed' ? 'success' : ($l['status'] === 'failed' ? 'danger' : 'secondary') ?>"><?= e(ucfirst($l['status'])) ?></span></td>
            <td class="small"><?= e($l['provider']) ?></td><td class="small text-end"><?= $l['duration_ms'] ? number_format($l['duration_ms'] / 1000, 1) . ' s' : '—' ?></td></tr><?php endforeach; ?>
        <?php if (!$log): ?><tr><td colspan="7" class="text-muted">No AI requests yet.</td></tr><?php endif; ?>
    </tbody></table></div>
<?php endif; ?>
    </div>
</div>
<?php require APP_ROOT . '/includes/layout/app_bottom.php';
