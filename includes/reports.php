<?php
/**
 * Report definitions shared by the Reports page and the exporters.
 * Each report returns ['title' => ..., 'columns' => [...], 'rows' => [[...], ...]].
 */

const REPORTS = [
    'summary'     => 'Submission summary',
    'approvals'   => 'Approval summary',
    'pending'     => 'Pending submissions',
    'faculty'     => 'Faculty submission records',
    'departments' => 'Department performance',
    'monthly'     => 'Monthly statistics',
    'yearly'      => 'Yearly statistics',
    'submissions' => 'Submission register',
    'archive'     => 'Archived materials',
];

function report_filters(): array
{
    $f = ['from' => null, 'to' => null, 'department_id' => null, 'ay' => null, 'year' => (int) date('Y')];
    foreach (['from', 'to'] as $k) {
        $v = (string) ($_GET[$k] ?? '');
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) && strtotime($v)) $f[$k] = $v;
    }
    if ($d = int_param('department_id')) $f['department_id'] = $d;
    if (preg_match('/^\d{4}-\d{4}$/', (string) ($_GET['ay'] ?? ''))) $f['ay'] = $_GET['ay'];
    $y = int_param('year');
    if ($y >= 2000 && $y <= 2100) $f['year'] = $y;
    return $f;
}

/** WHERE fragment on submissions s / instructional_materials m for the common filters. */
function report_where(array $f, array &$params, string $dateCol = 's.submitted_at'): string
{
    $w = ["s.status <> 'draft'"];
    if ($f['from']) { $w[] = "$dateCol >= :from"; $params['from'] = $f['from']; }
    if ($f['to']) { $w[] = "$dateCol < (CAST(:to AS date) + 1)"; $params['to'] = $f['to']; }
    if ($f['department_id']) { $w[] = 'm.department_id = :dept'; $params['dept'] = $f['department_id']; }
    if ($f['ay']) { $w[] = 'm.academic_year = :ay'; $params['ay'] = $f['ay']; }
    return ' WHERE ' . implode(' AND ', $w);
}

function report_data(string $key, array $f): array
{
    $p = [];
    $base = ' FROM submissions s JOIN instructional_materials m ON m.id = s.material_id JOIN departments d ON d.id = m.department_id
              JOIN users u ON u.id = m.faculty_id JOIN material_types mt ON mt.id = m.material_type_id ';
    switch ($key) {
        case 'summary':
            $w = report_where($f, $p);
            $counts = array_column(db_all("SELECT s.status, count(*) AS n $base $w GROUP BY s.status", $p), 'n', 'status');
            $total = array_sum($counts);
            $rows = [];
            foreach (STATUS_META as $st => $m) {
                if ($st === 'draft') continue;
                $n = (int) ($counts[$st] ?? 0);
                $rows[] = [$m[0], $n, $total ? round($n / $total * 100, 1) . '%' : '0%'];
            }
            $rows[] = ['Total', $total, '100%'];
            return ['title' => REPORTS[$key], 'columns' => ['Status', 'Submissions', 'Share'], 'rows' => $rows];

        case 'approvals':
            $w = report_where($f, $p, 'a.decided_at');
            $rows = db_all("SELECT a.decision, count(*) AS n, round(avg(EXTRACT(EPOCH FROM (a.decided_at - s.submitted_at)) / 86400), 1) AS days
                $base JOIN approvals a ON a.submission_id = s.id $w GROUP BY a.decision", $p);
            $map = array_column($rows, null, 'decision');
            $total = array_sum(array_column($rows, 'n'));
            $out = [];
            foreach (['approved', 'approved_minor', 'major_revisions', 'rejected'] as $d) {
                $n = (int) ($map[$d]['n'] ?? 0);
                $out[] = [decision_meta($d)[0], $n, $total ? round($n / $total * 100, 1) . '%' : '0%', $map[$d]['days'] ?? '—'];
            }
            $out[] = ['Total decisions', $total, '100%', ''];
            return ['title' => REPORTS[$key], 'columns' => ['Decision', 'Count', 'Share', 'Avg. days from submission'], 'rows' => $out];

        case 'pending':
            $w = report_where($f, $p) . " AND s.status IN ('submitted','initial_checking','awaiting_assignment','under_review','revision_required','resubmitted')";
            $rows = db_all("SELECT s.reference_no, m.title, u.first_name || ' ' || u.last_name AS faculty, d.code, s.status, s.current_version,
                    to_char(s.submitted_at, 'YYYY-MM-DD') AS submitted, (current_date - s.updated_at::date) AS idle
                $base $w ORDER BY s.updated_at", $p);
            return ['title' => REPORTS[$key], 'columns' => ['Reference', 'Title', 'Faculty', 'Dept', 'Status', 'Version', 'Submitted', 'Days since update'],
                'rows' => array_map(fn($r) => [$r['reference_no'], $r['title'], $r['faculty'], $r['code'], status_meta($r['status'])['label'], 'v' . $r['current_version'], $r['submitted'], (int) $r['idle']], $rows)];

        case 'faculty':
            $w = report_where($f, $p);
            $rows = db_all("SELECT u.last_name || ', ' || u.first_name AS name, fp.faculty_id, d.code, count(*) AS total,
                    count(*) FILTER (WHERE s.status IN ('approved','archived')) AS approved,
                    count(*) FILTER (WHERE s.status = 'rejected') AS rejected,
                    count(*) FILTER (WHERE s.status NOT IN ('approved','archived','rejected')) AS in_progress,
                    sum(s.current_version - 1) AS revisions
                $base LEFT JOIN faculty_profiles fp ON fp.user_id = u.id $w GROUP BY u.id, fp.faculty_id, d.code ORDER BY name", $p);
            return ['title' => REPORTS[$key], 'columns' => ['Faculty', 'Faculty ID', 'Dept', 'Submitted', 'Approved', 'Rejected', 'In progress', 'Revisions made'],
                'rows' => array_map(fn($r) => [$r['name'], $r['faculty_id'] ?? '—', $r['code'], (int) $r['total'], (int) $r['approved'], (int) $r['rejected'], (int) $r['in_progress'], (int) $r['revisions']], $rows)];

        case 'departments':
            $w = report_where($f, $p);
            $rows = db_all("SELECT d.code, d.name, count(*) AS total,
                    count(*) FILTER (WHERE s.status IN ('approved','archived')) AS approved,
                    count(*) FILTER (WHERE s.status = 'rejected') AS rejected,
                    count(*) FILTER (WHERE s.status NOT IN ('approved','archived','rejected')) AS pending,
                    round(avg(s.current_version), 1) AS avg_versions,
                    round(avg(EXTRACT(EPOCH FROM (ap.decided_at - s.submitted_at)) / 86400) FILTER (WHERE ap.decision = 'approved'), 1) AS days
                $base LEFT JOIN LATERAL (SELECT decided_at, decision FROM approvals a WHERE a.submission_id = s.id ORDER BY decided_at DESC LIMIT 1) ap ON TRUE
                $w GROUP BY d.id ORDER BY d.code", $p);
            return ['title' => REPORTS[$key], 'columns' => ['Code', 'Department', 'Submitted', 'Approved', 'Rejected', 'Pending', 'Approval rate', 'Avg. versions', 'Avg. days to approval'],
                'rows' => array_map(fn($r) => [$r['code'], $r['name'], (int) $r['total'], (int) $r['approved'], (int) $r['rejected'], (int) $r['pending'],
                    ($r['approved'] + $r['rejected']) ? round($r['approved'] / ($r['approved'] + $r['rejected']) * 100) . '%' : '—', $r['avg_versions'], $r['days'] ?? '—'], $rows)];

        case 'monthly':
            $p['y'] = $f['year'];
            $deptSql = $f['department_id'] ? ' AND m.department_id = :dept' : '';
            if ($f['department_id']) $p['dept'] = $f['department_id'];
            $rows = db_all("SELECT to_char(mo, 'Mon YYYY') AS label,
                    (SELECT count(*) FROM submissions s JOIN instructional_materials m ON m.id = s.material_id WHERE date_trunc('month', s.submitted_at) = mo $deptSql) AS submitted,
                    (SELECT count(*) FROM revisions v JOIN submissions s ON s.id = v.submission_id JOIN instructional_materials m ON m.id = s.material_id WHERE v.version_no > 1 AND date_trunc('month', v.submitted_at) = mo $deptSql) AS revisions,
                    (SELECT count(*) FROM reviews r JOIN submissions s ON s.id = r.submission_id JOIN instructional_materials m ON m.id = s.material_id WHERE r.status = 'submitted' AND date_trunc('month', r.submitted_at) = mo $deptSql) AS reviews,
                    (SELECT count(*) FROM approvals a JOIN submissions s ON s.id = a.submission_id JOIN instructional_materials m ON m.id = s.material_id WHERE a.decision = 'approved' AND date_trunc('month', a.decided_at) = mo $deptSql) AS approved,
                    (SELECT count(*) FROM archived_materials a JOIN submissions s ON s.id = a.submission_id JOIN instructional_materials m ON m.id = s.material_id WHERE date_trunc('month', a.archived_at) = mo $deptSql) AS archived
                FROM generate_series(make_date(CAST(:y AS int), 1, 1), make_date(CAST(:y AS int), 12, 1), interval '1 month') mo ORDER BY mo", $p);
            return ['title' => REPORTS[$key] . ' ' . $f['year'], 'columns' => ['Month', 'Submitted', 'Revisions', 'Reviews', 'Approved', 'Archived'],
                'rows' => array_map(fn($r) => [$r['label'], (int) $r['submitted'], (int) $r['revisions'], (int) $r['reviews'], (int) $r['approved'], (int) $r['archived']], $rows)];

        case 'yearly':
            $deptSql = $f['department_id'] ? ' AND m.department_id = :dept' : '';
            if ($f['department_id']) $p['dept'] = $f['department_id'];
            $rows = db_all("SELECT y,
                    (SELECT count(*) FROM submissions s JOIN instructional_materials m ON m.id = s.material_id WHERE EXTRACT(YEAR FROM s.submitted_at) = y $deptSql) AS submitted,
                    (SELECT count(*) FROM approvals a JOIN submissions s ON s.id = a.submission_id JOIN instructional_materials m ON m.id = s.material_id WHERE a.decision = 'approved' AND EXTRACT(YEAR FROM a.decided_at) = y $deptSql) AS approved,
                    (SELECT count(*) FROM approvals a JOIN submissions s ON s.id = a.submission_id JOIN instructional_materials m ON m.id = s.material_id WHERE a.decision = 'rejected' AND EXTRACT(YEAR FROM a.decided_at) = y $deptSql) AS rejected,
                    (SELECT count(*) FROM archived_materials a JOIN submissions s ON s.id = a.submission_id JOIN instructional_materials m ON m.id = s.material_id WHERE EXTRACT(YEAR FROM a.archived_at) = y $deptSql) AS archived
                FROM generate_series(EXTRACT(YEAR FROM now())::int - 4, EXTRACT(YEAR FROM now())::int) y ORDER BY y", $p);
            return ['title' => REPORTS[$key], 'columns' => ['Year', 'Submitted', 'Approved', 'Rejected', 'Archived'],
                'rows' => array_map(fn($r) => [(string) $r['y'], (int) $r['submitted'], (int) $r['approved'], (int) $r['rejected'], (int) $r['archived']], $rows)];

        case 'submissions':
            $w = report_where($f, $p);
            if (isset(STATUS_META[$_GET['status'] ?? ''])) { $w .= ' AND s.status = :st'; $p['st'] = $_GET['status']; }
            if (($q = trim((string) ($_GET['q'] ?? ''))) !== '') { $w .= ' AND (m.title ILIKE :q OR s.reference_no ILIKE :q)'; $p['q'] = "%$q%"; }
            $rows = db_all("SELECT s.reference_no, m.title, mt.name AS type, m.course_code, u.first_name || ' ' || u.last_name AS faculty, d.code,
                    m.academic_year, m.semester, s.status, s.current_version, to_char(s.submitted_at, 'YYYY-MM-DD') AS submitted
                $base $w ORDER BY s.submitted_at DESC NULLS LAST", $p);
            return ['title' => REPORTS[$key], 'columns' => ['Reference', 'Title', 'Type', 'Course', 'Faculty', 'Dept', 'AY', 'Semester', 'Status', 'Version', 'Submitted'],
                'rows' => array_map(fn($r) => [$r['reference_no'], $r['title'], $r['type'], $r['course_code'], $r['faculty'], $r['code'], $r['academic_year'], $r['semester'], status_meta($r['status'])['label'], 'v' . $r['current_version'], $r['submitted']], $rows)];

        case 'archive':
            $w = report_where($f, $p, 'a.archived_at') . " AND s.status = 'archived'";
            $rows = db_all("SELECT a.archive_code, m.title, mt.name AS type, m.course_code, d.code, m.academic_year, m.semester,
                    u.first_name || ' ' || u.last_name AS faculty, a.visibility, to_char(a.archived_at, 'YYYY-MM-DD') AS archived
                $base JOIN archived_materials a ON a.submission_id = s.id $w ORDER BY d.code, m.academic_year DESC, m.title", $p);
            return ['title' => REPORTS[$key], 'columns' => ['Archive code', 'Title', 'Type', 'Course', 'Dept', 'AY', 'Semester', 'Author', 'Access', 'Archived'],
                'rows' => array_map(fn($r) => array_values($r), $rows)];
    }
    throw new InvalidArgumentException('Unknown report');
}
