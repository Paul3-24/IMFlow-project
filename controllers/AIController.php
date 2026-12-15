<?php
/**
 * HTTP entry point for every IMFlow AI action (called by assets/js/ai.js
 * through api/ai.php). Each action checks login, CSRF, role and feature
 * switches, then delegates to a service. Responses are JSON:
 *   {ok: true, ...}  or  {ok: false, error: "message safe to show"}
 */
class AIController
{
    private array $user;

    public function __construct(array $user)
    {
        $this->user = $user;
    }

    public function handle(string $action): never
    {
        if (!is_post()) {
            json_response(['ok' => false, 'error' => 'Use POST.'], 405);
        }
        @set_time_limit(max(60, (int) config('ai.timeout', 90) * 2 + 30));
        $in = $_POST;
        $upload = isset($_FILES['document']) && is_array($_FILES['document']) && !is_array($_FILES['document']['name']) ? $_FILES['document'] : null;
        try {
            $data = match ($action) {
                'analyze'      => $this->resultLink(DocumentAnalysisService::analyze($this->user, $in, $upload)),
                'compare'      => $this->reportLink(TemplateComparisonService::analyze($this->user, $in, $upload)),
                'template_for_type' => $this->templateForType($in),
                'writing'      => $this->resultLink(DocumentAnalysisService::writing($this->user, $in, $upload)),
                'evaluate'     => $this->resultLink(DocumentAnalysisService::evaluate($this->user, $in)),
                'suggestion'   => ['suggestion' => DocumentAnalysisService::decide((int) ($in['id'] ?? 0), (string) ($in['decision'] ?? ''), $in['text'] ?? null, $this->user)],
                'apply_review' => $this->applyReview((int) ($in['analysis_id'] ?? 0)),
                'revision'     => ['redirect' => url('app/ai/revision.php', ['id' => RevisionAnalysisService::compare($this->user, $in, $upload)])],
                'verify'       => $this->verify(),
                'chat'         => ChatbotService::ask($this->user, (string) ($in['message'] ?? ''), $in['conversation'] ?? null),
                'chat_new'     => ['conversation' => ChatbotService::newConversation()],
                'insights'     => $this->resultLink(InsightsService::generate($this->user, (int) ($in['days'] ?? 90))),
                default        => throw new AIException('Unknown AI action.', 404),
            };
            json_response(['ok' => true] + $data);
        } catch (AIException $e) {
            json_response(['ok' => false, 'error' => $e->getMessage()], $e->status());
        } catch (Throwable $e) {
            json_response(['ok' => false, 'error' => AIService::userError($e)], 500);
        }
    }

    private function resultLink(int $analysisId): array
    {
        $uuid = db_val('SELECT public_id::text FROM ai_analysis_results WHERE id = :id', ['id' => $analysisId]);
        return ['id' => $analysisId, 'redirect' => url('app/ai/result.php', ['id' => $uuid])];
    }

    private function reportLink(int $analysisId): array
    {
        $uuid = db_val('SELECT public_id::text FROM ai_analysis_results WHERE id = :id', ['id' => $analysisId]);
        return ['id' => $analysisId, 'redirect' => url('app/ai/report.php', ['id' => $uuid])];
    }

    /** Which BISU template applies (by material type, or by a submission file's type). Never trusts a template id from the browser. */
    private function templateForType(array $in): array
    {
        $typeId = (int) ($in['material_type_id'] ?? 0);
        if (!$typeId && !empty($in['file_id'])) {
            $f = db_one('SELECT r.submission_id FROM submission_files f JOIN revisions r ON r.id = f.revision_id WHERE f.id = :id', ['id' => (int) $in['file_id']]);
            $sub = $f ? load_submission((int) $f['submission_id']) : null;
            if (!$sub || !DocumentAnalysisService::canUseSubmission($sub, $this->user)) throw new AIException('You do not have access to this file.', 403);
            $typeId = (int) $sub['material_type_id'];
        }
        $type = db_one('SELECT id, name FROM material_types WHERE id = :id', ['id' => $typeId]);
        if (!$type) return ['template' => ['available' => false, 'message' => 'Select the material type to find the applicable BISU template.'], 'material_type_id' => null];
        return ['template' => TemplateService::publicSummary(TemplateService::activeForType($typeId), $type), 'material_type_id' => (int) $type['id']];
    }

    private function applyReview(int $analysisId): array
    {
        $n = DocumentAnalysisService::applyToReviewDraft($analysisId, $this->user);
        $an = db_one('SELECT assignment_id FROM ai_analysis_results WHERE id = :id', ['id' => $analysisId]);
        flash('success', "$n accepted AI suggestion(s) were copied into your review draft. Check them and choose every score yourself before submitting.");
        return ['filled' => $n, 'redirect' => url('app/review.php', ['assignment' => $an['assignment_id']])];
    }

    private function verify(): array
    {
        $id = (int) ($_POST['id'] ?? 0);
        RevisionAnalysisService::verify($id, (string) ($_POST['status'] ?? ''), (string) ($_POST['notes'] ?? ''), $this->user);
        return ['redirect' => url('app/ai/revision.php', ['id' => $id])];
    }
}
