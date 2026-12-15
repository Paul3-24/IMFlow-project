<?php
/**
 * Offline, rule-based stand-in for an LLM (AI_PROVIDER=mock).
 *
 * It lets IMFlow's AI features run end to end without an API key and without
 * sending data anywhere: useful for demos, training and automated tests. Its
 * findings come from simple text rules (spelling list, sentence length,
 * section keywords, word overlap), so they are far less capable than a real
 * model. Results are labelled with the provider name everywhere they appear.
 */
class MockAI
{
    private const MISSPELLINGS = [
        'retreive' => 'retrieve', 'recieve' => 'receive', 'seperate' => 'separate', 'occured' => 'occurred',
        'definately' => 'definitely', 'untill' => 'until', 'alot' => 'a lot', 'accomodate' => 'accommodate',
        'acheive' => 'achieve', 'begining' => 'beginning', 'beleive' => 'believe', 'calender' => 'calendar',
        'enviroment' => 'environment', 'existance' => 'existence', 'goverment' => 'government', 'independant' => 'independent',
        'occurence' => 'occurrence', 'publically' => 'publicly', 'reccomend' => 'recommend', 'recomend' => 'recommend',
        'succesful' => 'successful', 'tommorow' => 'tomorrow', 'wich' => 'which', 'teh' => 'the', 'thier' => 'their',
        'lenght' => 'length', 'arguement' => 'argument', 'grammer' => 'grammar', 'knowlege' => 'knowledge',
        'neccessary' => 'necessary', 'paralel' => 'parallel', 'proccess' => 'process', 'refered' => 'referred',
        'responsability' => 'responsibility', 'similiar' => 'similar', 'studnets' => 'students', 'informations' => 'information',
    ];
    private const VAGUE = ['etc.', 'and so on', 'things', 'stuff', 'some kind of', 'various', 'a number of', 'and others'];

    private const SECTIONS = [
        'learning objectives' => ['objective', 'intended learning outcome', 'learning outcome', 'at the end of'],
        'introduction or overview' => ['introduction', 'overview', 'rationale'],
        'lesson content' => ['lesson', 'chapter', 'module', 'unit', 'topic'],
        'learning activities' => ['activity', 'exercise', 'practice', 'task'],
        'assessment' => ['assessment', 'quiz', 'test', 'evaluation', 'exam', 'questions'],
        'answer key or rubric' => ['answer key', 'rubric', 'scoring guide', 'key to correction'],
        'summary' => ['summary', 'conclusion', 'key points', 'recap'],
        'references' => ['reference', 'bibliography', 'works cited', 'sources'],
    ];

    /* ----------------------------------------------------------- helpers */

    private static function sentences(string $p): array
    {
        return array_values(array_filter(array_map('trim', preg_split('/(?<=[.!?])\s+(?=[A-Z"(])/u', $p)), fn($s) => $s !== ''));
    }

    private static function words(string $s): array
    {
        preg_match_all('/[\p{L}\']{3,}/u', mb_strtolower($s), $m);
        return $m[0];
    }

    private static function headings(array $paras): array
    {
        $h = [];
        foreach ($paras as $i => $p) {
            if (str_starts_with($p, '#') || (mb_strlen($p) < 70 && preg_match('/^(module|lesson|chapter|unit|part|section|activity|assessment|references?|summary|introduction|objectives?)\b/i', $p))) {
                $h[$i] = ltrim($p, '# ');
            }
        }
        return $h;
    }

    private static function has(array $paras, array $keys): ?int
    {
        foreach ($paras as $i => $p) {
            $l = mb_strtolower($p);
            foreach ($keys as $k) if (str_contains($l, $k)) return $i;
        }
        return null;
    }

    /** Writing issues as [paragraph, category, original, suggested, explanation, severity] */
    public static function writingIssues(array $paras, int $limit = 60): array
    {
        $out = [];
        foreach ($paras as $i => $p) {
            if (str_starts_with($p, '#')) continue;
            foreach (self::MISSPELLINGS as $bad => $good) {
                if (preg_match('/\b' . $bad . '\b/i', $p, $m)) {
                    $fixed = ctype_upper($m[0][0]) ? ucfirst($good) : $good;
                    $out[] = ['paragraph' => $i + 1, 'category' => 'spelling', 'original' => $m[0], 'suggestion' => $fixed,
                              'explanation' => "\"{$m[0]}\" appears to be misspelled.", 'severity' => 'low'];
                }
            }
            if (preg_match('/\b(\w+)\s+\1\b/i', $p, $m) && !is_numeric($m[1])) {
                $out[] = ['paragraph' => $i + 1, 'category' => 'grammar', 'original' => $m[0], 'suggestion' => $m[1],
                          'explanation' => 'Repeated word.', 'severity' => 'low'];
            }
            if (preg_match('/\b(It|This|He|She|The (?:system|student|teacher|database|program))\s+(allow|provide|help|make|show|give|need|contain|include|require)\b/', $p, $m)) {
                $out[] = ['paragraph' => $i + 1, 'category' => 'grammar', 'original' => $m[0], 'suggestion' => $m[1] . ' ' . $m[2] . 's',
                          'explanation' => 'Subject–verb agreement: a singular subject takes a singular verb.', 'severity' => 'medium'];
            }
            foreach (self::sentences($p) as $s) {
                $wc = str_word_count($s);
                if ($wc > 38) {
                    $out[] = ['paragraph' => $i + 1, 'category' => 'readability', 'original' => mb_strimwidth($s, 0, 160, '…'), 'suggestion' => null,
                              'explanation' => "This sentence has about $wc words. Consider splitting it into two or three shorter sentences.", 'severity' => 'medium'];
                }
                if (preg_match('/^[a-z]/', $s) && $wc > 3 && !preg_match('/^(e\.g|i\.e|etc)/', $s)) {
                    $out[] = ['paragraph' => $i + 1, 'category' => 'grammar', 'original' => mb_substr($s, 0, 1), 'suggestion' => mb_strtoupper(mb_substr($s, 0, 1)),
                              'explanation' => 'A sentence should start with a capital letter.', 'severity' => 'low'];
                }
            }
            foreach (self::VAGUE as $v) {
                if (stripos($p, $v) !== false) {
                    $out[] = ['paragraph' => $i + 1, 'category' => 'ambiguity', 'original' => $v, 'suggestion' => null,
                              'explanation' => "\"$v\" is vague. Name the specific items or examples you mean.", 'severity' => 'low'];
                    break;
                }
            }
            if (preg_match('/\b(is|are|was|were|be|been)\s+(\w+ed)\s+by\b/i', $p, $m)) {
                $out[] = ['paragraph' => $i + 1, 'category' => 'sentence_structure', 'original' => $m[0], 'suggestion' => null,
                          'explanation' => 'Passive voice. An active sentence ("X does Y") is often clearer for learners.', 'severity' => 'low'];
            }
            if (count($out) >= $limit) break;
        }
        return array_slice($out, 0, $limit);
    }

    /* ------------------------------------------------------- document analysis */

    public static function analysis(array $paras, array $meta): array
    {
        $text = implode("\n", $paras);
        $heads = self::headings($paras);
        $found = [];
        $missing = [];
        foreach (self::SECTIONS as $name => $keys) {
            $at = self::has($paras, $keys);
            if ($at !== null) $found[] = ['section' => ucfirst($name), 'location' => 'P' . ($at + 1)];
            else $missing[] = ['section' => ucfirst($name), 'reason' => "No part of the text mentions " . implode(', ', array_slice($keys, 0, 3)) . '.', 'severity' => in_array($name, ['learning objectives', 'assessment', 'references'], true) ? 'high' : 'medium'];
        }
        $unclear = [];
        foreach (self::writingIssues($paras, 200) as $w) {
            if (in_array($w['category'], ['readability', 'ambiguity'], true) && count($unclear) < 6) {
                $unclear[] = ['location' => 'P' . $w['paragraph'], 'excerpt' => $w['original'], 'issue' => $w['explanation'], 'suggestion' => 'Rewrite this part in shorter, more specific sentences.'];
            }
        }
        // Inconsistency: the same heading number used twice, or numbered lessons out of order
        $incons = [];
        $nums = [];
        foreach ($heads as $i => $h) {
            if (preg_match('/^(lesson|chapter|module|unit)\s+([\d.]+)/i', $h, $m)) {
                $k = strtolower($m[1]) . ' ' . $m[2];
                if (isset($nums[$k])) $incons[] = ['location' => 'P' . ($nums[$k] + 1) . ', P' . ($i + 1), 'description' => ucfirst($k) . ' is numbered twice.', 'excerpts' => [$heads[$nums[$k]], $h]];
                $nums[$k] = $i;
            }
        }
        $wordCount = str_word_count($text);
        $first = '';
        foreach ($paras as $p) { if (!str_starts_with($p, '#') && mb_strlen($p) > 60) { $first = $p; break; } }
        $recs = [];
        foreach ($missing as $m) $recs[] = ['priority' => $m['severity'], 'recommendation' => 'Add a ' . strtolower($m['section']) . ' section.', 'rationale' => $m['reason']];
        if ($unclear) $recs[] = ['priority' => 'medium', 'recommendation' => 'Simplify long or vague passages (see "Unclear explanations").', 'rationale' => 'Shorter, specific sentences are easier for learners to follow.'];
        if (count($heads) < 3) $recs[] = ['priority' => 'medium', 'recommendation' => 'Use clear headings for each lesson and part.', 'rationale' => 'Only ' . count($heads) . ' heading(s) were detected.'];

        return [
            'summary' => sprintf('This %s ("%s") has about %d words in %d paragraphs and %d detected headings. %s',
                strtolower($meta['material_type'] ?? 'document'), $meta['title'] ?? 'untitled', $wordCount, count($paras), count($heads),
                $first ? 'It opens with: "' . mb_strimwidth($first, 0, 180, '…') . '"' : ''),
            'key_topics' => array_values(array_slice(array_map(fn($h) => mb_strimwidth($h, 0, 80, '…'), $heads), 0, 8)),
            'sections_found' => $found,
            'missing_sections' => $missing,
            'unclear_explanations' => $unclear,
            'organization' => [
                'assessment' => count($heads) >= 3 ? 'The document is divided into headed parts.' : 'The document has few headings, so its structure is hard to follow.',
                'strengths' => count($heads) >= 3 ? ['Headings separate the main parts.'] : [],
                'issues' => count($heads) < 3 ? ['Add headings for lessons, activities and assessments.'] : [],
            ],
            'inconsistencies' => $incons,
            'recommendations' => array_slice($recs, 0, 10),
        ];
    }

    /* --------------------------------------------------------- writing */

    public static function writing(array $paras): array
    {
        return ['overview' => 'Rule-based check for common spelling errors, repeated words, subject–verb agreement, long sentences, vague words and passive voice.',
                'suggestions' => self::writingIssues($paras)];
    }

    /* ------------------------------------------------------ evaluation */

    public static function evaluation(array $paras, array $criteria): array
    {
        $issues = self::writingIssues($paras, 500);
        $heads = self::headings($paras);
        $obj = self::has($paras, self::SECTIONS['learning objectives']);
        $ref = self::has($paras, self::SECTIONS['references']);
        $act = self::has($paras, self::SECTIONS['learning activities']);
        $asm = self::has($paras, self::SECTIONS['assessment']);
        $out = [];
        foreach ($criteria as $c) {
            $max = (int) $c['max_score'];
            [$ratio, $strengths, $weak] = match ($c['code']) {
                'learning_objectives' => $obj !== null ? [0.8, ['Learning objectives are stated (P' . ($obj + 1) . ').'], []] : [0.4, [], [['issue' => 'No stated learning objectives were found.', 'location' => 'Whole document', 'explanation' => 'Objectives guide content and assessment.']]],
                'references' => $ref !== null ? [0.8, ['A reference section is present (P' . ($ref + 1) . ').'], []] : [0.4, [], [['issue' => 'No reference list was found.', 'location' => 'End of document', 'explanation' => 'Sources should be cited and listed.']]],
                'organization' => count($heads) >= 3 ? [0.8, [count($heads) . ' headings structure the document.'], []] : [0.5, [], [['issue' => 'Few headings.', 'location' => 'Whole document', 'explanation' => 'Headings help learners navigate.']]],
                'grammar_readability' => [max(0.4, 1 - count($issues) / 40), [], array_map(fn($i) => ['issue' => $i['explanation'], 'location' => 'P' . $i['paragraph'], 'explanation' => 'Excerpt: ' . $i['original']], array_slice($issues, 0, 4))],
                'instructional_relevance' => ($act !== null && $asm !== null) ? [0.8, ['Includes activities and assessment.'], []] : [0.6, [], [['issue' => 'Activities or assessments are missing.', 'location' => 'Lessons', 'explanation' => 'Practice and assessment show how objectives are met.']]],
                default => [0.7, [], [['issue' => 'The offline demo provider cannot judge this criterion.', 'location' => '—', 'explanation' => 'Connect a real AI provider, or judge it yourself.']]],
            };
            $score = max(1, min($max, (int) round($ratio * $max)));
            $out[] = ['criterion_code' => $c['code'], 'suggested_score' => $score, 'strengths' => $strengths, 'weaknesses' => $weak,
                      'suggested_feedback' => $weak ? 'Consider: ' . implode(' ', array_map(fn($w) => $w['issue'], array_slice($weak, 0, 3))) : 'No major concerns found by the offline rules for this criterion.'];
        }
        $recs = [];
        if ($obj === null) $recs[] = 'State measurable learning objectives at the start of each lesson.';
        if ($asm === null) $recs[] = 'Add assessments aligned with the objectives, with an answer key or rubric.';
        if ($ref === null) $recs[] = 'Add a reference list and cite sources in the text.';
        if (count($issues) > 5) $recs[] = 'Proofread for grammar and spelling (' . count($issues) . ' possible issues found).';
        return [
            'overall_summary' => 'Offline rule-based pre-check of ' . count($paras) . ' paragraphs. Use it as a checklist only; the reviewer must read the material and judge every criterion.',
            'criteria' => $out,
            'sections_needing_improvement' => array_map(fn($w) => ['location' => 'P' . $w['paragraph'], 'reason' => $w['explanation']], array_slice(array_filter($issues, fn($i) => $i['severity'] !== 'low'), 0, 5)),
            'suggested_overall_comment' => 'The material ' . ($obj !== null ? 'states its learning objectives' : 'does not yet state learning objectives') . ' and ' . ($ref !== null ? 'includes references' : 'lacks a reference list') . '. ' . ($recs ? 'Main points to address: ' . implode(' ', $recs) : 'The offline check found no major structural gaps.'),
            'suggested_recommended_revisions' => $recs,
        ];
    }

    /* -------------------------------------------------------- revision */

    public static function revision(array $comments, array $added, array $removed, string $notes): array
    {
        $addedText = mb_strtolower(implode(' ', $added) . ' ' . $notes);
        $addedWords = array_flip(self::words($addedText));
        $checks = [];
        $unresolved = [];
        foreach ($comments as $c) {
            $w = array_unique(array_diff(self::words($c['text']), ['the', 'and', 'for', 'with', 'that', 'this', 'are', 'should', 'please', 'more', 'add', 'each', 'from', 'into', 'have', 'material']));
            $hit = $w ? count(array_filter($w, fn($x) => isset($addedWords[$x]))) / count($w) : 0;
            $status = $hit >= 0.5 ? 'addressed' : ($hit >= 0.2 ? 'partially_addressed' : (count($added) ? 'not_addressed' : 'unclear'));
            $checks[] = ['comment_id' => $c['id'], 'status' => $status, 'evidence' => $hit > 0 ? 'Added or changed text shares ' . round($hit * 100) . '% of this comment\'s key words.' : 'No added text relates to this comment\'s key words.',
                         'note' => 'Word-overlap heuristic only; read the revised text to confirm.'];
            if ($status === 'not_addressed') $unresolved[] = ['concern' => mb_strimwidth($c['text'], 0, 200, '…'), 'related_comment' => $c['id'], 'severity' => 'medium'];
        }
        return [
            'summary' => sprintf('%d paragraph(s) added or changed and %d removed. %d of %d reviewer comment(s) look addressed by word overlap.', count($added), count($removed),
                count(array_filter($checks, fn($c) => $c['status'] === 'addressed')), count($checks)),
            'significant_changes' => array_merge(
                array_map(fn($a) => ['type' => 'added', 'description' => mb_strimwidth($a, 0, 180, '…'), 'location' => ''], array_slice($added, 0, 6)),
                array_map(fn($r) => ['type' => 'removed', 'description' => mb_strimwidth($r, 0, 180, '…'), 'location' => ''], array_slice($removed, 0, 4))),
            'comment_checks' => $checks,
            'unresolved_concerns' => $unresolved,
            'revision_summary' => $notes !== '' ? 'Author\'s change notes: ' . mb_strimwidth($notes, 0, 400, '…') : 'The author gave no change notes.',
        ];
    }

    /* ------------------------------------------------- BISU template comparison */

    /**
     * Offline stand-in for the template comparison. Uses keyword evidence only, so
     * every "passed" carries a real quote; otherwise it reports what it could not find.
     */
    public static function templateComparison(array $items, array $paras, bool $writing): array
    {
        $findings = [];
        foreach ($items as $n => $r) {
            $keys = array_map('mb_strtolower', $r['params']['keywords'] ?? []);
            $hit = $keys ? self::has($paras, $keys) : null;
            $id = 'R' . ($n + 1);
            if ($hit !== null) {
                $quote = mb_substr(ltrim($paras[$hit], '#- '), 0, 120);
                $findings[] = ['id' => $id, 'status' => $r['category'] === 'writing' ? 'needs_improvement' : 'passed', 'actual' => 'Related text found at P' . ($hit + 1) . '.',
                    'evidence' => $quote, 'location' => 'P' . ($hit + 1),
                    'explanation' => 'The offline demo provider found text related to this requirement. A real AI model judges it in more depth.', 'suggestion' => ''];
            } elseif ($r['check_type'] === 'section_present') {
                $findings[] = ['id' => $id, 'status' => 'missing', 'actual' => 'No related text found.', 'evidence' => '', 'location' => '',
                    'explanation' => 'The offline demo provider found no text for this section.', 'suggestion' => 'Add the section described by the template.'];
            } else {
                $findings[] = ['id' => $id, 'status' => 'unable_to_verify', 'actual' => 'Not assessed by the offline demo provider.', 'evidence' => '', 'location' => '',
                    'explanation' => 'This requirement needs a real AI model or a manual check.', 'suggestion' => ''];
            }
        }
        $out = ['summary' => 'Offline demo result: formatting was measured from the file and content requirements were matched by keywords only. Connect Google Gemini for a full review.',
                'findings' => $findings, 'recommendations' => []];
        if ($writing) {
            $issues = self::writingIssues($paras, 30);
            $by = [];
            foreach ($issues as $i) $by[in_array($i['category'], ['spelling', 'grammar'], true) ? 'grammar_spelling' : ($i['category'] === 'readability' ? 'readability' : 'clarity')][] = $i;
            foreach (['grammar_spelling', 'clarity', 'readability', 'organization', 'terminology'] as $a) {
                $list = $by[$a] ?? [];
                $out['general_writing'][] = ['aspect' => $a, 'status' => $list ? 'needs_improvement' : 'passed',
                    'actual' => $list ? count($list) . ' possible issue(s) found.' : 'No issues found by the simple offline checks.',
                    'explanation' => $list ? 'See the examples.' : 'The offline checks are limited; a real AI model reviews this more thoroughly.',
                    'suggestion' => $list ? 'Correct the quoted passages.' : '',
                    'examples' => array_map(fn($i) => ['location' => 'P' . $i['paragraph'], 'quote' => $i['original'], 'fix' => $i['suggestion'] ?? ''], array_slice($list, 0, 3))];
            }
        }
        return $out;
    }
}
