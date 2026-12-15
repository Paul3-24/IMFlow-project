<?php
/**
 * BISU instructional-material templates: templates per material type, their
 * version history and the requirements of each version.
 *
 * Only administrators manage templates. IMDC staff and reviewers can read
 * every template; faculty can read the requirements of active, published
 * templates (that is what the analyzer compares their work against).
 * Published versions are locked so every past analysis keeps pointing at the
 * exact requirements it used.
 */
class TemplateService
{
    /** check_type => [label, default category, parameter fields, how it is checked] */
    public const CHECK_TYPES = [
        'section_present' => ['Required section', 'structure', ['keywords', 'position'], 'Rule: looks for a matching heading; Gemini then looks for the section under other names.'],
        'section_order'   => ['Section order', 'structure', ['sections'], 'Rule: compares the order of the matching headings.'],
        'font_family'     => ['Font type', 'formatting', ['font', 'min_share'], 'Rule: measured from the file (DOCX exact; PDF from embedded font names).'],
        'font_size'       => ['Font size', 'formatting', ['size', 'tolerance', 'min_share'], 'Rule: measured from the file (DOCX exact; PDF estimated).'],
        'line_spacing'    => ['Line spacing', 'formatting', ['value', 'tolerance', 'min_share'], 'Rule: DOCX only. A PDF cannot be verified.'],
        'margins'         => ['Page margins', 'formatting', ['top', 'bottom', 'left', 'right', 'tolerance'], 'Rule: DOCX exact. A PDF can only show text intruding into a margin.'],
        'alignment'       => ['Paragraph alignment', 'formatting', ['align', 'min_share'], 'Rule: DOCX only.'],
        'heading_style'   => ['Heading styles', 'formatting', ['require_styles', 'font', 'size', 'bold'], 'Rule: DOCX only (Word heading styles and their font).'],
        'page_numbering'  => ['Page numbers', 'formatting', ['location', 'align'], 'Rule: DOCX page field in header/footer; PDF numbers on each page.'],
        'paper_size'      => ['Paper size', 'formatting', ['paper'], 'Rule: page size from the file.'],
        'orientation'     => ['Page orientation', 'formatting', ['orient'], 'Rule: page size from the file.'],
        'ai_review'       => ['Content / writing (AI review)', 'content', ['instructions', 'keywords'], 'Gemini reads the text and must quote evidence before it can mark this as passed.'],
        'manual'          => ['Manual check only', 'content', [], 'Never checked automatically; always reported as "Unable to verify".'],
    ];
    public const CATEGORIES = ['structure' => 'Document structure', 'formatting' => 'Formatting', 'content' => 'Content completeness', 'writing' => 'Writing quality'];
    public const ALIGN = ['left' => 'Left', 'justified' => 'Justified', 'center' => 'Centered', 'right' => 'Right'];

    /* -------------------------------------------------------------- access */

    public static function canManage(array $user): bool
    {
        return $user['role'] === 'admin';
    }

    public static function canViewAll(array $user): bool
    {
        return in_array($user['role'], ['admin', 'staff', 'reviewer'], true);
    }

    public static function requireManage(array $user): void
    {
        if (!self::canManage($user)) throw new AIException('Only IMDC administrators can manage BISU templates.', 403);
    }

    /* --------------------------------------------------------------- reads */

    public static function all(): array
    {
        return db_all("SELECT t.*, mt.name AS material_type,
                              (SELECT v.version_label FROM bisu_template_versions v WHERE v.template_id = t.id AND v.status = 'published') AS published_version,
                              (SELECT count(*) FROM bisu_template_versions v WHERE v.template_id = t.id) AS version_count,
                              (SELECT count(*) FROM ai_analysis_results a JOIN bisu_template_versions v ON v.id = a.template_version_id WHERE v.template_id = t.id) AS analysis_count
                         FROM bisu_templates t JOIN material_types mt ON mt.id = t.material_type_id
                        ORDER BY mt.name, t.is_active DESC, t.name");
    }

    public static function find(int $id): ?array
    {
        return db_one('SELECT t.*, mt.name AS material_type FROM bisu_templates t JOIN material_types mt ON mt.id = t.material_type_id WHERE t.id = :id', ['id' => $id]);
    }

    public static function versions(int $templateId): array
    {
        return db_all("SELECT v.*, (SELECT count(*) FROM bisu_template_requirements r WHERE r.version_id = v.id) AS requirement_count,
                              (SELECT count(*) FROM ai_analysis_results a WHERE a.template_version_id = v.id) AS analysis_count,
                              u.first_name || ' ' || u.last_name AS published_by_name
                         FROM bisu_template_versions v LEFT JOIN users u ON u.id = v.published_by
                        WHERE v.template_id = :t ORDER BY v.created_at DESC, v.id DESC", ['t' => $templateId]);
    }

    public static function version(int $id): ?array
    {
        return db_one('SELECT v.*, t.name AS template_name, t.is_demo, t.is_active, t.material_type_id, mt.name AS material_type
                         FROM bisu_template_versions v JOIN bisu_templates t ON t.id = v.template_id JOIN material_types mt ON mt.id = t.material_type_id
                        WHERE v.id = :id', ['id' => $id]);
    }

    public static function requirements(int $versionId): array
    {
        $rows = db_all('SELECT * FROM bisu_template_requirements WHERE version_id = :v ORDER BY sort_order, id', ['v' => $versionId]);
        foreach ($rows as &$r) $r['params'] = json_decode($r['params'] ?: '{}', true) ?: [];
        return $rows;
    }

    /** The active template (with its published version) for a material type, or null. */
    public static function activeForType(int $materialTypeId): ?array
    {
        $v = db_one("SELECT v.id FROM bisu_templates t JOIN bisu_template_versions v ON v.template_id = t.id AND v.status = 'published'
                      WHERE t.material_type_id = :m AND t.is_active", ['m' => $materialTypeId]);
        if (!$v) return null;
        $version = self::version((int) $v['id']);
        return ['version' => $version, 'requirements' => self::requirements((int) $v['id'])];
    }

    /** Safe summary for the browser (analyzer preview). */
    public static function publicSummary(?array $active, ?array $type = null): array
    {
        if (!$active) {
            return ['available' => false, 'material_type' => $type['name'] ?? null,
                    'message' => 'BISU template comparison is currently unavailable for this material type because no approved template has been published by the IMDC. You can still run a general document analysis, which does not check BISU compliance.'];
        }
        $v = $active['version'];
        return [
            'available' => true,
            'template' => $v['template_name'], 'version' => $v['version_label'], 'version_id' => (int) $v['id'], 'is_demo' => (bool) $v['is_demo'],
            'material_type' => $v['material_type'], 'reference' => $v['guideline_reference'], 'published_at' => $v['published_at'] ? fmt_date($v['published_at']) : null,
            'has_file' => !empty($v['file_stored_name']),
            'file_url' => !empty($v['file_stored_name']) ? url('app/ai/template-file.php', ['version' => $v['id']]) : null,
            'requirements' => array_map(fn($r) => ['category' => self::CATEGORIES[$r['category']], 'name' => $r['name'], 'expected' => $r['expected'],
                'required' => (bool) $r['is_required'], 'how' => self::CHECK_TYPES[$r['check_type']][0]], $active['requirements']),
        ];
    }

    /* -------------------------------------------------------------- writes */

    public static function saveTemplate(array $user, array $in, ?int $id = null): int
    {
        self::requireManage($user);
        $name = trim((string) ($in['name'] ?? ''));
        $desc = trim((string) ($in['description'] ?? ''));
        $type = (int) ($in['material_type_id'] ?? 0);
        if ($name === '' || mb_strlen($name) > 160) throw new AIException('Enter a template name (up to 160 characters).', 422);
        if (!db_val('SELECT 1 FROM material_types WHERE id = :id', ['id' => $type])) throw new AIException('Choose the material type this template applies to.', 422);
        if (db_val('SELECT 1 FROM bisu_templates WHERE material_type_id = :m AND lower(name) = lower(:n) AND id <> :id', ['m' => $type, 'n' => $name, 'id' => $id ?? 0])) {
            throw new AIException('A template with this name already exists for that material type.', 422);
        }
        if ($id) {
            $t = self::find($id) ?? throw new AIException('Template not found.', 404);
            if ($t['is_active'] && (int) $t['material_type_id'] !== $type) {
                throw new AIException('Deactivate the template before moving it to another material type.', 422);
            }
            db_exec('UPDATE bisu_templates SET name = :n, description = :d, material_type_id = :m WHERE id = :id', ['n' => $name, 'd' => $desc ?: null, 'm' => $type, 'id' => $id]);
            log_activity('template.updated', 'bisu_template', $id, ['name' => $name]);
            return $id;
        }
        return db_tx(function () use ($user, $name, $desc, $type, $in) {
            $tid = (int) db_val('INSERT INTO bisu_templates (material_type_id, name, description, created_by) VALUES (:m, :n, :d, :u) RETURNING id',
                ['m' => $type, 'n' => $name, 'd' => $desc ?: null, 'u' => $user['id']]);
            $label = self::cleanLabel($in['version_label'] ?? '1.0');
            db_exec('INSERT INTO bisu_template_versions (template_id, version_label, guideline_reference, effective_date, change_notes, created_by)
                     VALUES (:t, :l, :g, :e, :c, :u)', ['t' => $tid, 'l' => $label, 'g' => self::str($in['guideline_reference'] ?? '', 255),
                     'e' => self::date($in['effective_date'] ?? ''), 'c' => 'First version', 'u' => $user['id']]);
            log_activity('template.created', 'bisu_template', $tid, ['name' => $name]);
            return $tid;
        });
    }

    public static function setActive(array $user, int $templateId, bool $active): string
    {
        self::requireManage($user);
        $t = self::find($templateId) ?? throw new AIException('Template not found.', 404);
        if (!$active) {
            db_exec('UPDATE bisu_templates SET is_active = FALSE WHERE id = :id', ['id' => $templateId]);
            log_activity('template.deactivated', 'bisu_template', $templateId);
            return 'Template deactivated. The analyzer no longer uses it.';
        }
        if (!db_val("SELECT 1 FROM bisu_template_versions WHERE template_id = :t AND status = 'published'", ['t' => $templateId])) {
            throw new AIException('Publish a version before activating this template.', 422);
        }
        $other = db_one('SELECT id, name FROM bisu_templates WHERE material_type_id = :m AND is_active AND id <> :id', ['m' => $t['material_type_id'], 'id' => $templateId]);
        db_tx(function () use ($t, $templateId, $other) {
            if ($other) db_exec('UPDATE bisu_templates SET is_active = FALSE WHERE id = :id', ['id' => $other['id']]);
            db_exec('UPDATE bisu_templates SET is_active = TRUE WHERE id = :id', ['id' => $templateId]);
        });
        log_activity('template.activated', 'bisu_template', $templateId, ['replaced' => $other['id'] ?? null]);
        return 'Template activated for ' . $t['material_type'] . ($other ? '. "' . $other['name'] . '" was deactivated.' : '.');
    }

    public static function deleteTemplate(array $user, int $templateId): void
    {
        self::requireManage($user);
        if (db_val('SELECT 1 FROM ai_analysis_results a JOIN bisu_template_versions v ON v.id = a.template_version_id WHERE v.template_id = :t LIMIT 1', ['t' => $templateId])) {
            throw new AIException('This template has been used in analysis reports, so it is kept for the record. Deactivate it instead.', 422);
        }
        $files = db_all('SELECT file_stored_name FROM bisu_template_versions WHERE template_id = :t AND file_stored_name IS NOT NULL', ['t' => $templateId]);
        db_exec('DELETE FROM bisu_templates WHERE id = :id', ['id' => $templateId]);
        foreach ($files as $f) self::unlinkStored($f['file_stored_name']);
        log_activity('template.deleted', 'bisu_template', $templateId);
    }

    /** New draft version, copying the requirements of the latest version. */
    public static function newVersion(array $user, int $templateId, array $in): int
    {
        self::requireManage($user);
        self::find($templateId) ?? throw new AIException('Template not found.', 404);
        if (db_val("SELECT 1 FROM bisu_template_versions WHERE template_id = :t AND status = 'draft'", ['t' => $templateId])) {
            throw new AIException('This template already has a draft version. Publish or delete it first.', 422);
        }
        $label = self::cleanLabel($in['version_label'] ?? '');
        if (db_val('SELECT 1 FROM bisu_template_versions WHERE template_id = :t AND version_label = :l', ['t' => $templateId, 'l' => $label])) {
            throw new AIException('That version label is already used.', 422);
        }
        return db_tx(function () use ($user, $templateId, $label, $in) {
            $prev = db_one('SELECT * FROM bisu_template_versions WHERE template_id = :t ORDER BY created_at DESC, id DESC LIMIT 1', ['t' => $templateId]);
            $vid = (int) db_val('INSERT INTO bisu_template_versions (template_id, version_label, guideline_reference, effective_date, change_notes, created_by)
                                 VALUES (:t, :l, :g, :e, :c, :u) RETURNING id', ['t' => $templateId, 'l' => $label,
                'g' => self::str($in['guideline_reference'] ?? ($prev['guideline_reference'] ?? ''), 255), 'e' => self::date($in['effective_date'] ?? ''),
                'c' => self::str($in['change_notes'] ?? '', 2000) ?: null, 'u' => $user['id']]);
            if ($prev) {
                db_exec('INSERT INTO bisu_template_requirements (version_id, category, check_type, name, expected, params, is_required, sort_order)
                         SELECT :v, category, check_type, name, expected, params, is_required, sort_order FROM bisu_template_requirements WHERE version_id = :p',
                    ['v' => $vid, 'p' => $prev['id']]);
            }
            log_activity('template.version_created', 'bisu_template', $templateId, ['version' => $label, 'copied_from' => $prev['version_label'] ?? null]);
            return $vid;
        });
    }

    public static function updateVersion(array $user, int $versionId, array $in): void
    {
        $v = self::draft($user, $versionId);
        $label = self::cleanLabel($in['version_label'] ?? $v['version_label']);
        if (db_val('SELECT 1 FROM bisu_template_versions WHERE template_id = :t AND version_label = :l AND id <> :id', ['t' => $v['template_id'], 'l' => $label, 'id' => $versionId])) {
            throw new AIException('That version label is already used.', 422);
        }
        db_exec('UPDATE bisu_template_versions SET version_label = :l, guideline_reference = :g, effective_date = :e, change_notes = :c WHERE id = :id', [
            'l' => $label, 'g' => self::str($in['guideline_reference'] ?? '', 255) ?: null, 'e' => self::date($in['effective_date'] ?? ''),
            'c' => self::str($in['change_notes'] ?? '', 2000) ?: null, 'id' => $versionId]);
        log_activity('template.version_updated', 'bisu_template', (int) $v['template_id'], ['version' => $label]);
    }

    public static function publish(array $user, int $versionId): void
    {
        $v = self::draft($user, $versionId);
        if (!db_val('SELECT count(*) FROM bisu_template_requirements WHERE version_id = :v', ['v' => $versionId])) {
            throw new AIException('Add at least one requirement before publishing.', 422);
        }
        db_tx(function () use ($v, $versionId, $user) {
            db_exec("UPDATE bisu_template_versions SET status = 'retired' WHERE template_id = :t AND status = 'published'", ['t' => $v['template_id']]);
            db_exec("UPDATE bisu_template_versions SET status = 'published', published_by = :u, published_at = now() WHERE id = :id", ['u' => $user['id'], 'id' => $versionId]);
        });
        log_activity('template.version_published', 'bisu_template', (int) $v['template_id'], ['version' => $v['version_label']]);
    }

    public static function deleteDraft(array $user, int $versionId): int
    {
        $v = self::draft($user, $versionId);
        if ((int) db_val('SELECT count(*) FROM bisu_template_versions WHERE template_id = :t', ['t' => $v['template_id']]) <= 1) {
            throw new AIException('A template needs at least one version. Delete the template instead.', 422);
        }
        db_exec('DELETE FROM bisu_template_versions WHERE id = :id', ['id' => $versionId]);
        if ($v['file_stored_name']) self::unlinkStored($v['file_stored_name']);
        log_activity('template.version_deleted', 'bisu_template', (int) $v['template_id'], ['version' => $v['version_label']]);
        return (int) $v['template_id'];
    }

    /** Draft versions are the only editable ones. */
    private static function draft(array $user, int $versionId): array
    {
        self::requireManage($user);
        $v = self::version($versionId) ?? throw new AIException('Version not found.', 404);
        if ($v['status'] !== 'draft') throw new AIException('Published and retired versions are locked to keep past reports accurate. Create a new version to make changes.', 422);
        return $v;
    }

    /* --------------------------------------------------------- requirements */

    public static function saveRequirement(array $user, int $versionId, array $in, ?int $id = null): int
    {
        self::draft($user, $versionId);
        $type = (string) ($in['check_type'] ?? '');
        if (!isset(self::CHECK_TYPES[$type])) throw new AIException('Choose how this requirement is checked.', 422);
        $cat = (string) ($in['category'] ?? self::CHECK_TYPES[$type][1]);
        if (!isset(self::CATEGORIES[$cat])) throw new AIException('Choose a category.', 422);
        $name = trim((string) ($in['name'] ?? ''));
        $expected = trim((string) ($in['expected'] ?? ''));
        if ($name === '' || mb_strlen($name) > 160) throw new AIException('Enter a requirement name (up to 160 characters).', 422);
        if ($expected === '' || mb_strlen($expected) > 2000) throw new AIException('Describe the expected BISU standard (up to 2,000 characters), in the words of the official guideline.', 422);
        $params = self::params($type, (array) ($in['p'] ?? []));
        $data = ['c' => $cat, 't' => $type, 'n' => $name, 'e' => $expected, 'p' => json_encode($params, JSON_UNESCAPED_UNICODE),
                 'r' => !empty($in['is_required']) ? 't' : 'f', 'o' => max(0, min(32000, (int) ($in['sort_order'] ?? 0)))];
        if ($id) {
            $n = db_exec('UPDATE bisu_template_requirements SET category = :c, check_type = :t, name = :n, expected = :e, params = CAST(:p AS jsonb), is_required = :r, sort_order = :o
                           WHERE id = :id AND version_id = :v', $data + ['id' => $id, 'v' => $versionId]);
            if (!$n) throw new AIException('Requirement not found.', 404);
        } else {
            $data['o'] = $data['o'] ?: (int) db_val('SELECT COALESCE(max(sort_order), 0) + 10 FROM bisu_template_requirements WHERE version_id = :v', ['v' => $versionId]);
            $id = (int) db_val('INSERT INTO bisu_template_requirements (version_id, category, check_type, name, expected, params, is_required, sort_order)
                                VALUES (:v, :c, :t, :n, :e, CAST(:p AS jsonb), :r, :o) RETURNING id', $data + ['v' => $versionId]);
        }
        log_activity('template.requirement_saved', 'bisu_requirement', $id, ['version_id' => $versionId, 'name' => $name]);
        return $id;
    }

    public static function deleteRequirement(array $user, int $versionId, int $id): void
    {
        self::draft($user, $versionId);
        db_exec('DELETE FROM bisu_template_requirements WHERE id = :id AND version_id = :v', ['id' => $id, 'v' => $versionId]);
        log_activity('template.requirement_deleted', 'bisu_requirement', $id, ['version_id' => $versionId]);
    }

    /** Validate and normalise the machine-checkable values of a requirement. */
    public static function params(string $type, array $p): array
    {
        $num = function (string $k, float $min, float $max, ?float $default = null, string $label = '') use ($p) {
            $v = trim((string) ($p[$k] ?? ''));
            if ($v === '') {
                if ($default === null) throw new AIException("Enter the $label.", 422);
                return $default;
            }
            if (!is_numeric($v) || (float) $v < $min || (float) $v > $max) throw new AIException("The $label must be a number from $min to $max.", 422);
            return round((float) $v, 3);
        };
        $list = fn(string $k) => array_values(array_filter(array_map(fn($x) => mb_substr(trim($x), 0, 120), preg_split('/[\n,;]+/', (string) ($p[$k] ?? ''))), fn($x) => $x !== ''));
        $share = fn() => $num('min_share', 0.1, 1, 0.8, 'minimum share');
        return match ($type) {
            'section_present' => (function () use ($list, $p) {
                $kw = $list('keywords');
                if (!$kw) throw new AIException('List at least one heading name to look for (one per line or comma-separated).', 422);
                $pos = in_array($p['position'] ?? '', ['start', 'end'], true) ? $p['position'] : null;
                return array_filter(['keywords' => array_slice($kw, 0, 12), 'position' => $pos]);
            })(),
            'section_order' => (function () use ($p) {
                $lines = array_values(array_filter(array_map('trim', preg_split('/\n+/', (string) ($p['sections'] ?? ''))), fn($x) => $x !== ''));
                if (count($lines) < 2) throw new AIException('List at least two sections in their required order, one per line (use | for alternative names).', 422);
                return ['sections' => array_map(fn($l) => mb_substr($l, 0, 200), array_slice($lines, 0, 20))];
            })(),
            'font_family' => (function () use ($p, $share) {
                $f = trim((string) ($p['font'] ?? ''));
                if ($f === '' || mb_strlen($f) > 80) throw new AIException('Enter the required font name.', 422);
                return ['font' => $f, 'min_share' => $share()];
            })(),
            'font_size' => ['size' => $num('size', 6, 72, null, 'font size (pt)'), 'tolerance' => $num('tolerance', 0, 4, 0.5, 'tolerance'), 'min_share' => $share()],
            'line_spacing' => ['value' => $num('value', 0.5, 4, null, 'line spacing'), 'tolerance' => $num('tolerance', 0, 1, 0.05, 'tolerance'), 'min_share' => $num('min_share', 0.1, 1, 0.7, 'minimum share')],
            'margins' => ['top' => $num('top', 0, 4, null, 'top margin (inches)'), 'bottom' => $num('bottom', 0, 4, null, 'bottom margin (inches)'),
                          'left' => $num('left', 0, 4, null, 'left margin (inches)'), 'right' => $num('right', 0, 4, null, 'right margin (inches)'),
                          'tolerance' => $num('tolerance', 0, 1, 0.05, 'tolerance')],
            'alignment' => (function () use ($p, $num) {
                $a = (string) ($p['align'] ?? '');
                if (!isset(self::ALIGN[$a])) throw new AIException('Choose the required alignment.', 422);
                return ['value' => $a, 'min_share' => $num('min_share', 0.1, 1, 0.7, 'minimum share')];
            })(),
            'heading_style' => array_filter(['require_styles' => true, 'font' => trim((string) ($p['font'] ?? '')) ?: null,
                'size' => trim((string) ($p['size'] ?? '')) !== '' ? $num('size', 6, 72, null, 'heading size') : null,
                'bold' => !empty($p['bold']) ? true : null], fn($v) => $v !== null),
            'page_numbering' => array_filter(['location' => in_array($p['location'] ?? '', ['header', 'footer'], true) ? $p['location'] : null,
                'align' => isset(self::ALIGN[$p['align'] ?? '']) && ($p['align'] ?? '') !== 'justified' ? $p['align'] : null]),
            'paper_size' => (function () use ($p) {
                $s = (string) ($p['paper'] ?? '');
                if (!isset(DocumentInspector::PAPER[$s])) throw new AIException('Choose the paper size.', 422);
                return ['size' => $s];
            })(),
            'orientation' => ['value' => ($p['orient'] ?? '') === 'landscape' ? 'landscape' : 'portrait'],
            'ai_review' => (function () use ($p, $list) {
                $i = trim((string) ($p['instructions'] ?? ''));
                if ($i === '' || mb_strlen($i) > 1000) throw new AIException('Tell the AI what to check for this requirement (up to 1,000 characters).', 422);
                return array_filter(['instructions' => $i, 'keywords' => $list('keywords') ?: null]);
            })(),
            'manual' => [],
            default => [],
        };
    }

    /** Human-readable description of the measurable values. */
    public static function describeParams(string $type, array $p): string
    {
        $in = fn($v) => rtrim(rtrim(number_format((float) $v, 2), '0'), '.') . ' in';
        return match ($type) {
            'section_present' => 'Heading: ' . implode(' / ', $p['keywords'] ?? []) . (!empty($p['position']) ? ' · near the ' . ($p['position'] === 'start' ? 'beginning' : 'end') : ''),
            'section_order' => implode(' → ', array_map(fn($s) => explode('|', $s)[0], $p['sections'] ?? [])),
            'font_family' => ($p['font'] ?? '') . ' · at least ' . round(($p['min_share'] ?? 0.8) * 100) . '% of body text',
            'font_size' => ($p['size'] ?? '') . ' pt ± ' . ($p['tolerance'] ?? 0.5) . ' · at least ' . round(($p['min_share'] ?? 0.8) * 100) . '% of body text',
            'line_spacing' => ($p['value'] ?? '') . ' lines ± ' . ($p['tolerance'] ?? 0.05),
            'margins' => 'Top ' . $in($p['top'] ?? 0) . ', bottom ' . $in($p['bottom'] ?? 0) . ', left ' . $in($p['left'] ?? 0) . ', right ' . $in($p['right'] ?? 0),
            'alignment' => (self::ALIGN[$p['value'] ?? ''] ?? '') . ' · at least ' . round(($p['min_share'] ?? 0.7) * 100) . '% of paragraphs',
            'heading_style' => 'Word heading styles' . (!empty($p['font']) ? ' · ' . $p['font'] : '') . (!empty($p['size']) ? ' ' . $p['size'] . ' pt' : '') . (!empty($p['bold']) ? ' · bold' : ''),
            'page_numbering' => 'Page numbers' . (!empty($p['location']) ? ' in the ' . $p['location'] : '') . (!empty($p['align']) ? ', ' . strtolower(self::ALIGN[$p['align']]) : ''),
            'paper_size' => $p['size'] ?? '',
            'orientation' => ucfirst($p['value'] ?? 'portrait'),
            'ai_review' => $p['instructions'] ?? '',
            default => 'Checked by a person',
        };
    }

    /* ---------------------------------------------------------- template files */

    public static function storeFile(array $user, int $versionId, array $file): void
    {
        $v = self::draft($user, $versionId);
        if ($err = validate_upload($file, ['pdf', 'docx'])) throw new AIException($err, 422);
        $stored = self::storeUpload($file, 'templates');
        db_exec('UPDATE bisu_template_versions SET file_original_name = :o, file_stored_name = :s, file_mime = :m, file_size = :z, file_sha256 = :h WHERE id = :id', [
            'o' => mb_substr(preg_replace('/[^\pL\pN\s._()\-]/u', '_', basename((string) $file['name'])), 0, 255), 's' => $stored['stored_name'],
            'm' => $stored['mime'], 'z' => $stored['size'], 'h' => $stored['sha256'], 'id' => $versionId]);
        if ($v['file_stored_name']) self::unlinkStored($v['file_stored_name']);
        log_activity('template.file_uploaded', 'bisu_template', (int) $v['template_id'], ['version' => $v['version_label'], 'file' => $file['name']]);
    }

    /**
     * Suggest requirements from the uploaded template DOCX: its headings become
     * "required section" items and its measured formatting becomes formatting
     * items. They are added to the draft for the administrator to review and edit;
     * nothing is published automatically.
     */
    public static function importFromFile(array $user, int $versionId): int
    {
        $v = self::draft($user, $versionId);
        if (empty($v['file_stored_name']) || !str_ends_with(strtolower($v['file_stored_name']), '.docx')) {
            throw new AIException('Upload the official template as a DOCX file first. Requirements can only be suggested from a DOCX template.', 422);
        }
        $path = self::storedPath($v['file_stored_name']);
        $x = TextExtractor::extract($path, 'template.docx');
        $prof = DocumentInspector::inspect($path, 'docx');
        $existing = array_map(fn($r) => mb_strtolower($r['name']), self::requirements($versionId));
        $order = (int) db_val('SELECT COALESCE(max(sort_order), 0) FROM bisu_template_requirements WHERE version_id = :v', ['v' => $versionId]);
        $added = 0;
        $add = function (string $cat, string $type, string $name, string $expected, array $params) use ($versionId, &$order, &$added, &$existing) {
            if (in_array(mb_strtolower($name), $existing, true)) return;
            $order += 10;
            db_exec('INSERT INTO bisu_template_requirements (version_id, category, check_type, name, expected, params, is_required, sort_order)
                     VALUES (:v, :c, :t, :n, :e, CAST(:p AS jsonb), TRUE, :o)', ['v' => $versionId, 'c' => $cat, 't' => $type, 'n' => mb_substr($name, 0, 160),
                     'e' => $expected, 'p' => json_encode($params, JSON_UNESCAPED_UNICODE), 'o' => $order]);
            $existing[] = mb_strtolower($name);
            $added++;
        };
        $sections = [];
        foreach ($prof['headings'] ?? [] as $h) {
            if (!$h['styled'] || $h['level'] < 1 || $h['level'] > 2) continue;
            $title = trim(preg_replace('/^[\dIVXivx]+[.)]\s*|\s*[:\-–]\s*$/u', '', $h['text']));
            if ($title === '' || mb_strlen($title) > 80 || count($sections) >= 25) continue;
            $sections[] = $title;
            $add('structure', 'section_present', $title, "The material includes the section “{$title}” (from the template file – edit to match the official guideline).", ['keywords' => [$title]]);
        }
        if (count($sections) >= 2) {
            $add('structure', 'section_order', 'Section order', 'Sections follow the order of the template: ' . implode(', ', $sections) . '.', ['sections' => $sections]);
        }
        if (!empty($prof['body_font']['dominant'])) $add('formatting', 'font_family', 'Body font', "Body text in {$prof['body_font']['dominant']} (measured from the template file).", ['font' => $prof['body_font']['dominant'], 'min_share' => 0.8]);
        if (!empty($prof['body_size']['dominant'])) $add('formatting', 'font_size', 'Body font size', "Body text at {$prof['body_size']['dominant']} pt (measured from the template file).", ['size' => $prof['body_size']['dominant'], 'tolerance' => 0.5, 'min_share' => 0.8]);
        if (!empty($prof['line_spacing']['dominant']) && str_starts_with($prof['line_spacing']['dominant'], 'multiple:')) {
            $val = (float) substr($prof['line_spacing']['dominant'], 9);
            $add('formatting', 'line_spacing', 'Line spacing', 'Body text line spacing ' . DocumentInspector::spacingLabel($prof['line_spacing']['dominant']) . ' (measured from the template file).', ['value' => $val, 'tolerance' => 0.05, 'min_share' => 0.7]);
        }
        $sec = $prof['sections'][0] ?? null;
        if ($sec && $sec['margins']) {
            $m = $sec['margins'];
            $add('formatting', 'margins', 'Page margins', "Margins: top {$m['top']} in, bottom {$m['bottom']} in, left {$m['left']} in, right {$m['right']} in (measured from the template file).", $m + ['tolerance' => 0.05]);
        }
        if ($sec && ($paper = DocumentInspector::paperName($sec['width_in'], $sec['height_in']))) {
            $add('formatting', 'paper_size', 'Paper size', "$paper paper (measured from the template file).", ['size' => $paper]);
        }
        if (!empty($prof['page_numbers']['present'])) {
            $loc = $prof['page_numbers']['where'][0] ?? null;
            $add('formatting', 'page_numbering', 'Page numbers', 'Pages are numbered' . ($loc ? " in the $loc" : '') . ' (as in the template file).', array_filter(['location' => in_array($loc, ['header', 'footer'], true) ? $loc : null]));
        }
        if (!empty($prof['uses_heading_styles'])) $add('formatting', 'heading_style', 'Heading styles', 'Section titles use the heading styles of the template.', ['require_styles' => true]);
        log_activity('template.requirements_imported', 'bisu_template', (int) $v['template_id'], ['version' => $v['version_label'], 'added' => $added, 'paragraphs' => count($x['paragraphs'])]);
        return $added;
    }

    /* ----------------------------------------------------------------- utils */

    /** Store an uploaded PDF/DOCX under storage/uploads/<folder>/Y/m with a random name. */
    public static function storeUpload(array $file, string $folder): array
    {
        $ext = strtolower(pathinfo((string) $file['name'], PATHINFO_EXTENSION));
        $sub = $folder . '/' . date('Y/m');
        $dir = config('upload_dir') . '/' . $sub;
        if (!is_dir($dir) && !mkdir($dir, 0775, true) && !is_dir($dir)) throw new AIException('The upload folder is not writable.', 500);
        $stored = $sub . '/' . bin2hex(random_bytes(16)) . '.' . $ext;
        $target = config('upload_dir') . '/' . $stored;
        $ok = is_uploaded_file($file['tmp_name']) ? move_uploaded_file($file['tmp_name'], $target) : (defined('IMFLOW_TESTING') && copy($file['tmp_name'], $target));
        if (!$ok) throw new AIException('Could not save the uploaded file. Check folder permissions on storage/uploads.', 500);
        return ['stored_name' => $stored, 'mime' => CANONICAL_MIME[$ext] ?? 'application/octet-stream', 'size' => filesize($target), 'sha256' => hash_file('sha256', $target), 'path' => $target];
    }

    public static function storedPath(string $stored): string
    {
        try {
            return stored_file_path(['stored_name' => $stored]);
        } catch (RuntimeException $e) {
            throw new AIException('The file is missing from storage.', 404);
        }
    }

    private static function unlinkStored(string $stored): void
    {
        try {
            @unlink(stored_file_path(['stored_name' => $stored]));
        } catch (RuntimeException $e) {
        }
    }

    private static function cleanLabel($v): string
    {
        $l = trim((string) $v);
        if ($l === '' || mb_strlen($l) > 30 || !preg_match('/^[\pL\pN ._\-]+$/u', $l)) throw new AIException('Enter a version label such as 2026.1 or 1.0 (letters, numbers, dots, dashes).', 422);
        return $l;
    }

    private static function str($v, int $max): string
    {
        return mb_substr(trim((string) $v), 0, $max);
    }

    private static function date($v): ?string
    {
        $v = trim((string) $v);
        if ($v === '') return null;
        $d = DateTime::createFromFormat('Y-m-d', $v);
        if (!$d || $d->format('Y-m-d') !== $v) throw new AIException('Enter the effective date as YYYY-MM-DD.', 422);
        return $v;
    }
}
