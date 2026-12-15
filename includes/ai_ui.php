<?php
/**
 * Shared view helpers for the IMFlow AI Assistant pages.
 */

const AI_CATEGORY_LABELS = [
    'grammar' => 'Grammar', 'spelling' => 'Spelling', 'wording' => 'Clearer wording', 'sentence_structure' => 'Sentence structure',
    'readability' => 'Readability', 'ambiguity' => 'Ambiguity', 'instructional' => 'Instructional content', 'missing_section' => 'Missing section',
    'unclear' => 'Needs improvement', 'organization' => 'Organization', 'inconsistency' => 'Possible inconsistency', 'recommendation' => 'Recommendation',
    'criterion_feedback' => 'Criterion feedback', 'general_feedback' => 'Overall comment',
];

const AI_TYPE_META = [
    'document_analysis'      => ['AI Document Analysis', 'file-earmark-text'],
    'writing_assistant'      => ['AI Writing Assistant', 'spellcheck'],
    'preliminary_evaluation' => ['AI Preliminary Evaluation', 'clipboard-data'],
    'workflow_insights'      => ['AI Workflow Insights', 'graph-up-arrow'],
    'template_comparison'    => ['BISU Template Comparison', 'clipboard2-check'],
];

function ai_label(string $extra = ''): string
{
    return '<span class="ai-label"><i class="bi bi-stars"></i>' . e(AIService::LABEL) . ($extra ? ' · ' . e($extra) : '') . '</span>';
}

/** Banner shown on every AI page: provider, advisory notice, privacy state. */
function ai_notice(bool $withPrivacy = true): string
{
    return '';
}

/** Explicit per-request consent box (only when content leaves the server). */
function ai_consent_field(): string
{
    if (!AIService::isExternal()) {
        return '<input type="hidden" name="confirm" value="1">';
    }
    return '<div class="form-check ai-consent"><input class="form-check-input" type="checkbox" name="confirm" value="1" id="aiConfirm" required>'
        . '<label class="form-check-label small" for="aiConfirm">I confirm this material may be sent to ' . e(AIService::providerLabel())
        . ' for analysis under the institution\'s AI authorization. It is not used to train AI models.</label></div>';
}

/** Gate a page: returns an HTML message when the feature is unavailable, or '' when usable. */
function ai_unavailable(string $feature, array $user): string
{
    if (!AIService::enabled()) {
        return empty_state('IMFlow AI is turned off', 'An administrator has disabled the AI Assistant in System Settings.', 'stars');
    }
    if (!AIService::featureEnabled($feature)) {
        return empty_state(AIService::FEATURES[$feature][2] . ' is turned off', 'An administrator can turn it on in System Settings › IMFlow AI.', 'toggle-off');
    }
    if (!in_array($user['role'], AIService::FEATURES[$feature][1], true)) {
        return empty_state('Not available for your role', AIService::FEATURES[$feature][2] . ' is not part of your workspace.', 'lock');
    }
    if ($p = AIService::configurationProblem()) {
        return '<div class="alert alert-warning"><i class="bi bi-exclamation-triangle-fill"></i><div>The AI service is not configured yet. ' . e($p) . '</div></div>';
    }
    return '';
}

/** Document source picker: one of the user's files, an upload, or pasted text. */
function ai_source_picker(array $user, bool $allowText = true, ?int $preselect = null): string
{
    $files = DocumentAnalysisService::pickableFiles($user);
    $html = '<div class="ai-source">';
    $html .= '<div class="rec-options mb-3" role="radiogroup" aria-label="Document source">'
        . '<input type="radio" name="source" id="srcFile" value="file" ' . ($files ? 'checked' : 'disabled') . ' data-ai-source><label for="srcFile"><i class="bi bi-folder2-open"></i>From a submission</label>'
        . '<input type="radio" name="source" id="srcUpload" value="upload" ' . ($files ? '' : 'checked') . ' data-ai-source><label for="srcUpload"><i class="bi bi-upload"></i>Upload a file</label>'
        . ($allowText ? '<input type="radio" name="source" id="srcText" value="text" data-ai-source><label for="srcText"><i class="bi bi-textarea-t"></i>Paste text</label>' : '')
        . '</div>';
    $html .= '<div data-ai-pane="file"' . ($files ? '' : ' hidden') . '><label class="form-label" for="fileId">File</label><select class="form-select" name="file_id" id="fileId">';
    $last = null;
    foreach ($files as $f) {
        if ($last !== $f['submission_id']) {
            if ($last !== null) $html .= '</optgroup>';
            $html .= '<optgroup label="' . e($f['reference_no'] . ' · ' . mb_strimwidth($f['title'], 0, 60, '…')) . '">';
            $last = $f['submission_id'];
        }
        $html .= '<option value="' . (int) $f['id'] . '" data-type="' . (int) $f['material_type_id'] . '"' . ($preselect === (int) $f['id'] ? ' selected' : '') . '>v' . (int) $f['version_no'] . ' · '
            . ($f['file_role'] === 'main' ? 'Main: ' : 'Supporting: ') . e($f['original_name']) . '</option>';
    }
    if ($last !== null) $html .= '</optgroup>';
    $html .= '</select><div class="form-text">PDF and DOCX files of materials you can access.</div></div>';
    $html .= '<div data-ai-pane="upload"' . ($files ? ' hidden' : '') . '><label class="form-label" for="aiDoc">PDF or DOCX file</label>'
        . '<input class="form-control" type="file" name="document" id="aiDoc" accept=".pdf,.docx">'
        . '<div class="form-text">Up to ' . e(human_size(max_upload_bytes())) . '. Stored privately for you; other users cannot open it.</div></div>';
    if ($allowText) {
        $html .= '<div data-ai-pane="text" hidden><label class="form-label" for="aiText">Text</label>'
            . '<textarea class="form-control" name="text" id="aiText" rows="8" maxlength="100000" placeholder="Paste a section of your material…"></textarea></div>';
    }
    return $html . '</div>';
}

function ai_submit_button(string $label, string $icon = 'stars'): string
{
    return '<button class="btn btn-primary" type="submit" data-ai-submit><i class="bi bi-' . e($icon) . '"></i><span>' . e($label) . '</span></button>';
}

function ai_error_box(): string
{
    return '<div class="alert alert-danger mt-3" data-ai-error hidden role="alert"><i class="bi bi-exclamation-octagon-fill"></i><div></div></div>';
}

function ai_severity_badge(string $sev): string
{
    $tone = ['high' => 'danger', 'medium' => 'warning', 'low' => 'secondary'][$sev] ?? 'secondary';
    return '<span class="status-badge tone-' . $tone . '">' . e(ucfirst($sev)) . '</span>';
}

/** One suggestion card with accept / edit / reject controls. */
function ai_suggestion_card(array $s, bool $canDecide, string $acceptLabel = 'Accept'): string
{
    $status = $s['status'];
    $statusTone = ['accepted' => 'success', 'modified' => 'info', 'rejected' => 'secondary', 'pending' => 'purple'][$status] ?? 'secondary';
    $cat = AI_CATEGORY_LABELS[$s['category']] ?? ucfirst($s['category']);
    $html = '<div class="ai-sugg is-' . e($status) . '" data-sugg="' . (int) $s['id'] . '" data-status="' . e($status) . '">'
        . '<div class="ai-sugg-head"><div class="d-flex flex-wrap gap-2 align-items-center">'
        . '<span class="chip">' . e($cat) . '</span>' . ($s['location'] ? '<span class="small text-muted">' . e($s['location']) . '</span>' : '')
        . ($s['suggested_score'] !== null ? '<span class="chip chip-ai" title="Advisory only. Not copied to the review.">AI suggests ' . e(rtrim(rtrim((string) $s['suggested_score'], '0'), '.')) . '</span>' : '')
        . '</div><div class="d-flex gap-2 align-items-center">' . ai_severity_badge($s['severity'])
        . '<span class="status-badge tone-' . $statusTone . '" data-sugg-status>' . e(ucfirst($status)) . '</span></div></div>';
    $html .= '<p class="ai-sugg-expl">' . nl2br(e($s['explanation'])) . '</p>';
    if ($s['original_text'] !== null && $s['suggested_text'] !== null && !in_array($s['category'], ['criterion_feedback', 'general_feedback', 'recommendation'], true)) {
        $html .= '<div class="ai-edit"><del>' . e($s['original_text']) . '</del><ins>' . e($s['suggested_text']) . '</ins></div>';
    } else {
        if ($s['original_text'] !== null) $html .= '<blockquote class="ai-quote">' . e($s['original_text']) . '</blockquote>';
        if ($s['suggested_text'] !== null) $html .= '<div class="ai-proposed"><span class="small-caps text-muted">Suggested text</span><div style="white-space:pre-line">' . e($s['suggested_text']) . '</div></div>';
    }
    $html .= '<div class="ai-final"' . ($status === 'modified' ? '' : ' hidden') . '><span class="small-caps text-muted">Your edited version</span><div data-final-text style="white-space:pre-line">' . e($s['final_text'] ?? '') . '</div></div>';
    if ($canDecide) {
        $editable = $s['suggested_text'] ?? '';
        $html .= '<div class="ai-sugg-actions">'
            . '<button type="button" class="btn btn-sm btn-light text-success" data-sugg-action="accept"><i class="bi bi-check2"></i>' . e($acceptLabel) . '</button>'
            . ($s['suggested_text'] !== null ? '<button type="button" class="btn btn-sm btn-light" data-sugg-action="edit"><i class="bi bi-pencil"></i>Edit</button>' : '')
            . '<button type="button" class="btn btn-sm btn-light text-danger" data-sugg-action="reject"><i class="bi bi-x-lg"></i>Reject</button>'
            . '<button type="button" class="btn btn-sm btn-link text-muted" data-sugg-action="reset"' . ($status === 'pending' ? ' hidden' : '') . '>Undo</button>'
            . '</div><div class="ai-edit-box" hidden><textarea class="form-control form-control-sm" rows="3" maxlength="4000">' . e($s['final_text'] ?? $editable) . '</textarea>'
            . '<div class="d-flex gap-2 mt-2"><button type="button" class="btn btn-sm btn-primary" data-sugg-action="save-edit">Save my version</button><button type="button" class="btn btn-sm btn-light" data-sugg-action="cancel-edit">Cancel</button></div></div>';
    }
    return $html . '</div>';
}

function ai_status_counts(array $suggestions): array
{
    $c = ['pending' => 0, 'accepted' => 0, 'modified' => 0, 'rejected' => 0];
    foreach ($suggestions as $s) $c[$s['status']] = ($c[$s['status']] ?? 0) + 1;
    return $c;
}

/** Tool tiles for the dashboards' IMFlow AI section. */
function ai_tools_for(string $role): array
{
    $t = [
        'faculty' => [
            ['analysis', 'AI Document Analyzer', 'clipboard2-check', 'Compare your material with the IMDC-approved BISU template: structure, formatting, content and writing.', 'app/ai/analyze.php'],
            ['writing', 'AI Writing Assistant', 'spellcheck', 'Grammar, wording and readability suggestions you accept one by one.', 'app/ai/writing.php'],
            ['revision', 'AI Revision Assistant', 'arrow-left-right', 'Check a revision against reviewer comments before resubmitting.', 'app/ai/revision.php'],
            ['chatbot', 'IMFlow AI Chatbot', 'chat-dots', 'Ask how to submit, what a status means, or about your feedback.', 'app/ai/chat.php'],
        ],
        'reviewer' => [
            ['evaluation', 'AI Preliminary Evaluation', 'clipboard-data', 'Criterion-by-criterion pre-check of an assigned material.', 'app/ai/evaluate.php'],
            ['evaluation', 'AI Feedback Suggestions', 'chat-square-quote', 'Draft remarks you edit, accept or reject before they reach your review.', 'app/ai/evaluate.php'],
            ['analysis', 'AI Document Summary', 'file-earmark-text', 'A concise summary and structure check of an assigned material.', 'app/ai/analyze.php'],
            ['revision', 'AI Revision Comparison', 'arrow-left-right', 'What changed between versions and which comments look addressed.', 'app/ai/revision.php'],
        ],
        'admin' => [
            ['insights', 'AI Workflow Insights', 'graph-up-arrow', 'A briefing on pending work and bottlenecks, built from live records.', 'app/ai/insights.php'],
            ['insights', 'AI Submission Analytics', 'bar-chart-line', 'Stage durations, monthly activity and revision-request themes.', 'app/ai/insights.php#analytics'],
            ['insights', 'Common Document Issues', 'exclamation-diamond', 'Issue categories found by AI and the weakest-scoring criteria.', 'app/ai/insights.php#issues'],
            ['settings', 'BISU Templates', 'journal-richtext', 'Upload approved templates, define requirements and publish versions for the analyzer.', 'app/admin/templates.php'],
            ['settings', 'AI Configuration Settings', 'sliders', 'Provider status, feature switches, limits, privacy and knowledge base.', 'app/admin/ai-settings.php'],
        ],
    ];
    $t['staff'] = [
        $t['admin'][0], $t['admin'][1], $t['admin'][2],
        ['analysis', 'AI Document Analyzer', 'file-earmark-text', 'Check a submission\'s completeness before assigning reviewers.', 'app/ai/analyze.php'],
    ];
    return $t[$role] ?? [];
}

function ai_dashboard_section(array $user): string
{
    $tools = ai_tools_for($user['role']);
    if (!$tools) return '';
    $on = AIService::enabled();
    $html = '<section class="card-x ai-section mb-4" aria-labelledby="aiSectionTitle"><div class="card-head"><div><h2 id="aiSectionTitle"><i class="bi bi-stars me-2 text-primary"></i>IMFlow AI</h2>'
        . '<p class="sub">' . ($on ? 'AI suggestions to help you prepare and review materials. People make every decision.' : 'The AI Assistant is turned off by the administrator.') . '</p></div>'
        . '<a class="btn btn-light btn-sm" href="' . e(url('app/ai/index.php')) . '">Open AI Assistant</a></div><div class="card-body"><div class="ai-tiles">';
    foreach ($tools as [$feature, $label, $icon, $desc, $href]) {
        $avail = $feature === 'settings' ? can('settings.manage') : AIService::canUse($feature, $user);
        $html .= '<' . ($avail ? 'a href="' . e(url($href)) . '"' : 'div aria-disabled="true"') . ' class="ai-tile' . ($avail ? '' : ' off') . '">'
            . '<span class="ic tone-purple"><i class="bi bi-' . e($icon) . '"></i></span><span><b>' . e($label) . '</b><small>' . e($desc) . '</small>'
            . ($avail ? '' : '<small class="text-muted fst-italic">Turned off</small>') . '</span></' . ($avail ? 'a' : 'div') . '>';
    }
    return $html . '</div></div></section>';
}
