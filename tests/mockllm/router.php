<?php
// Fake LLM endpoint for tests: speaks Anthropic Messages, OpenAI Chat Completions and Gemini generateContent.
$raw = file_get_contents('php://input');
$req = json_decode($raw, true) ?: [];
$hdr = function_exists('getallheaders') ? array_change_key_case(getallheaders()) : [];
file_put_contents(__DIR__ . '/requests.log', json_encode(['uri' => $_SERVER['REQUEST_URI'], 'headers' => $hdr, 'body' => $req]) . "\n", FILE_APPEND);
$mode = getenv('MOCK_MODE') ?: (is_file(__DIR__ . '/mode') ? trim(file_get_contents(__DIR__ . '/mode')) : 'ok');
if ($mode === 'error500') { http_response_code(500); echo json_encode(['error' => ['message' => 'boom']]); exit; }
if ($mode === 'badkey') { http_response_code(401); echo json_encode(['error' => ['type' => 'authentication_error', 'message' => 'invalid x-api-key']]); exit; }
if ($mode === 'slow') { sleep(5); }
$isGemini = str_contains($_SERVER['REQUEST_URI'], ':generateContent');
if ($isGemini && $mode === 'badkey') { http_response_code(400); echo json_encode(['error' => ['code' => 400, 'status' => 'INVALID_ARGUMENT', 'message' => 'API key not valid. Please pass a valid API key.']]); exit; }
if ($isGemini) {
    $system = $req['systemInstruction']['parts'][0]['text'] ?? '';
    $last = end($req['contents']);
    $userMsg = $last['parts'][0]['text'] ?? '';
} else {
    $system = $req['system'] ?? ($req['messages'][0]['content'] ?? '');
    $userMsg = end($req['messages'])['content'] ?? '';
}
if (str_contains($system, 'TASK: Compare an instructional material')) {
    preg_match_all('/^- (R\d+) /m', $system . "\n" . $userMsg, $ids);
    preg_match('/\[P\d+\] ([^\n]{20,60})/', $userMsg, $para);
    $real = trim($para[1] ?? '');
    $findings = [];
    foreach (array_unique($ids[1]) as $k => $rid) {
        $findings[] = ['id' => $rid, 'status' => 'passed', 'actual' => 'Present.', 'evidence' => $k === 0 ? 'THIS QUOTE IS NOT IN THE DOCUMENT AT ALL' : $real,
                       'location' => 'P2', 'explanation' => 'Looks fine.', 'suggestion' => ''];
    }
    $findings[] = ['id' => 'R99', 'status' => 'missing', 'actual' => 'x', 'evidence' => '', 'location' => '', 'explanation' => 'Invented requirement', 'suggestion' => 'x'];
    $out = ['summary' => 'Compared with the template.', 'findings' => $findings,
        'general_writing' => [['aspect' => 'grammar_spelling', 'status' => 'needs_improvement', 'actual' => 'Some errors.', 'explanation' => 'Typos.', 'suggestion' => 'Proofread.',
            'examples' => [['location' => 'P1', 'quote' => 'NOT A REAL QUOTE FROM THE TEXT', 'fix' => 'x'], ['location' => 'P2', 'quote' => $real, 'fix' => 'y']]]],
        'recommendations' => [['priority' => 'high', 'recommendation' => 'Add the missing safety rules section.']]];
} elseif (str_contains($system, 'TASK: Analyze an instructional material')) {
    $out = ['summary' => 'A module on databases.', 'key_topics' => ['Databases'], 'sections_found' => [['section' => 'Objectives', 'location' => 'P2']],
        'missing_sections' => [['section' => 'References', 'reason' => 'No reference list', 'severity' => 'high']],
        'unclear_explanations' => [['location' => 'P4', 'excerpt' => 'It allow users', 'issue' => 'Grammar makes it unclear', 'suggestion' => 'It allows users']],
        'organization' => ['assessment' => 'Logical.', 'strengths' => ['Headings'], 'issues' => ['No summary']],
        'inconsistencies' => [], 'recommendations' => [['priority' => 'high', 'recommendation' => 'Add references', 'rationale' => 'Required']]];
} elseif (str_contains($system, 'copy editor')) {
    preg_match('/\[P(\d+)\][^\n]*retreive/', $userMsg, $m);
    $out = ['overview' => 'Mostly clear.', 'suggestions' => [
        ['paragraph' => (int) ($m[1] ?? 1), 'category' => 'spelling', 'original' => 'retreive', 'suggestion' => 'retrieve', 'explanation' => 'Spelling', 'severity' => 'low'],
        ['paragraph' => 1, 'category' => 'wording', 'original' => 'TEXT THAT IS NOT THERE', 'suggestion' => 'x', 'explanation' => 'Hallucinated quote', 'severity' => 'low']]];
} elseif (str_contains($system, 'PRELIMINARY evaluation')) {
    preg_match_all('/^- ([a-z_]+):/m', $system, $codes);
    $out = ['overall_summary' => 'Decent.', 'criteria' => array_merge(array_map(fn($c) => ['criterion_code' => $c, 'suggested_score' => 9, 'strengths' => ['ok'], 'weaknesses' => [['issue' => 'weak ' . $c, 'location' => 'P1', 'explanation' => 'because']], 'suggested_feedback' => 'Improve ' . $c], $codes[1]),
        [['criterion_code' => 'invented_criterion', 'suggested_score' => 5, 'strengths' => [], 'weaknesses' => [], 'suggested_feedback' => 'x']]),
        'sections_needing_improvement' => [['location' => 'P3', 'reason' => 'thin']], 'suggested_overall_comment' => 'Overall fine.', 'suggested_recommended_revisions' => ['Add references']];
} elseif (str_contains($system, 'check a revised instructional material')) {
    $out = ['summary' => 'References were added.', 'significant_changes' => [['type' => 'added', 'description' => 'References section', 'location' => 'end']],
        'comment_checks' => [['comment_id' => 'C1', 'status' => 'addressed', 'evidence' => '+ References', 'note' => ''], ['comment_id' => 'C99', 'status' => 'addressed', 'evidence' => 'fake', 'note' => '']],
        'unresolved_concerns' => [], 'revision_summary' => 'Good revision.'];
} elseif (str_contains($system, 'management briefing')) {
    $out = ['headline' => 'There are 4242 pending items.', 'summary' => ['Things are fine.'], 'pending_summary' => 'Few pending.', 'bottlenecks' => [],
        'revision_themes' => [['theme' => 'References', 'review_ids' => [1, 2, 999999], 'example' => 'add refs']], 'document_issues' => '', 'monthly_activity' => '', 'recommendations' => []];
} else {
    $out = null;   // chat
}
$text = $out === null ? 'You can submit from New Submission [S1].' : "```json\n" . json_encode($out) . "\n```";
header('Content-Type: application/json');
if ($isGemini) {
    echo json_encode(['candidates' => [['content' => ['role' => 'model', 'parts' => [['text' => $text]]], 'finishReason' => 'STOP']],
        'usageMetadata' => ['promptTokenCount' => 321, 'candidatesTokenCount' => 45, 'thoughtsTokenCount' => 7], 'modelVersion' => 'fake']);
} elseif (str_contains($_SERVER['REQUEST_URI'], '/v1/messages')) {
    echo json_encode(['id' => 'msg_test', 'type' => 'message', 'role' => 'assistant', 'model' => $req['model'], 'stop_reason' => 'end_turn',
        'content' => [['type' => 'text', 'text' => $text]], 'usage' => ['input_tokens' => 111, 'output_tokens' => 22]]);
} else {
    echo json_encode(['id' => 'chatcmpl', 'choices' => [['index' => 0, 'message' => ['role' => 'assistant', 'content' => $text], 'finish_reason' => 'stop']],
        'usage' => ['prompt_tokens' => 99, 'completion_tokens' => 11]]);
}
