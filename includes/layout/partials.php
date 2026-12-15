<?php
/**
 * Shared view partials.
 */

function logo_mark(int $size = 40): string
{
    $id = 'lg' . random_int(1000, 9999);
    return '<svg class="brand-mark" width="' . $size . '" height="' . $size . '" viewBox="0 0 40 40" aria-hidden="true">'
        . '<defs><linearGradient id="' . $id . '" x1="0" y1="0" x2="1" y2="1"><stop offset="0" stop-color="#9675EB"/><stop offset="1" stop-color="#6A45CF"/></linearGradient></defs>'
        . '<rect width="40" height="40" rx="11" fill="url(#' . $id . ')"/>'
        . '<rect x="10" y="9" width="15" height="19" rx="3" fill="#fff" opacity=".38"/>'
        . '<rect x="14" y="12" width="15" height="19" rx="3" fill="#fff"/>'
        . '<path d="M17.5 21.6l2.6 2.6 5-5.2" fill="none" stroke="#7955D9" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"/>'
        . '</svg>';
}

function brand(string $class = '', bool $withSub = true, string $href = ''): string
{
    $href = $href ?: url('index.php');
    return '<a class="brand ' . e($class) . '" href="' . e($href) . '">' . logo_mark()
        . '<span class="brand-text"><span class="brand-name">IMFlow</span>'
        . ($withSub ? '<span class="brand-sub">Bohol Island State University</span>' : '') . '</span></a>';
}

/** <head> contents common to every page. */
function page_head(string $title, string $description = ''): string
{
    $desc = $description ?: 'IMFlow – Instructional Materials Workflow System of BISU Candijay Campus IMDC.';
    return '<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">'
        . '<title>' . e($title) . ' · IMFlow</title>'
        . '<meta name="description" content="' . e($desc) . '">'
        . '<meta name="theme-color" content="#0B1738">'
        . '<link rel="icon" href="' . e(url('assets/img/favicon.svg')) . '" type="image/svg+xml">'
        . '<link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>'
        . '<link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">'
        . '<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">'
        . '<link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">'
        . '<link href="' . e(asset('css/app.css')) . '" rel="stylesheet">';
}

function page_scripts(bool $charts = false): string
{
    return '<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>'
        . ($charts ? '<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js"></script>' : '')
        . '<script src="' . e(asset('js/app.js')) . '"></script>'
        . '<script src="' . e(asset('js/ai.js')) . '"></script>';
}

function flash_html(): string
{
    $icons = ['success' => 'check-circle-fill', 'danger' => 'exclamation-octagon-fill', 'warning' => 'exclamation-triangle-fill', 'info' => 'info-circle-fill'];
    $html = '';
    foreach (take_flashes() as $f) {
        $type = isset($icons[$f['type']]) ? $f['type'] : 'info';
        $html .= '<div class="alert alert-' . $type . ' alert-dismissible fade show" role="alert"><i class="bi bi-' . $icons[$type] . '"></i><div>'
            . e($f['msg']) . '</div><button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button></div>';
    }
    return $html;
}

/** Field error helpers for forms. */
function field_class(array $errors, string $name): string
{
    return isset($errors[$name]) ? ' is-invalid' : '';
}

function field_error(array $errors, string $name): string
{
    return isset($errors[$name]) ? '<div class="invalid-feedback d-block">' . e($errors[$name]) . '</div>' : '';
}

function stat_card(string $label, $value, string $icon, string $tone = 'primary', string $hint = '', ?string $href = null): string
{
    $tag = $href ? 'a href="' . e($href) . '"' : 'div';
    $close = $href ? 'a' : 'div';
    return '<' . $tag . ' class="stat-card"><div class="ic tone-' . e($tone) . '"><i class="bi bi-' . e($icon) . '"></i></div>'
        . '<div><div class="label">' . e($label) . '</div><div class="value">' . e((string) $value) . '</div>'
        . ($hint ? '<div class="trend">' . e($hint) . '</div>' : '') . '</div></' . $close . '>';
}

function empty_state(string $title, string $text, string $icon = 'inbox', string $action = ''): string
{
    return '<div class="empty"><div class="ic"><i class="bi bi-' . e($icon) . '"></i></div><h3>' . e($title) . '</h3><p class="mb-3">' . e($text) . '</p>' . $action . '</div>';
}

function tracker_html(array $sub, bool $compact = false): string
{
    $icons = ['done' => 'check-lg', 'fail' => 'x-lg', 'skip' => 'dash'];
    $html = '<div class="tracker" role="list" aria-label="Submission progress">';
    foreach (progress_steps($sub) as $s) {
        $icon = $icons[$s['state']] ?? $s['icon'];
        $html .= '<div class="step ' . e($s['state']) . '" role="listitem"><div class="node"><i class="bi bi-' . e($icon) . '"></i></div>'
            . ($compact ? '' : '<div class="lbl">' . e($s['label']) . '</div>')
            . '<span class="visually-hidden">' . e($s['state']) . '</span></div>';
    }
    return $html . '</div>';
}

/** Small horizontal progress bar for tables. */
function mini_progress(array $sub): string
{
    $steps = progress_steps($sub);
    $done = count(array_filter($steps, fn($s) => in_array($s['state'], ['done', 'skip'], true)));
    $pct = (int) round($done / count($steps) * 100);
    $cls = match ($sub['status']) { 'revision_required' => 'warn', 'rejected' => 'fail', 'archived', 'approved' => 'ok', default => '' };
    if ($sub['status'] === 'draft') {
        $pct = 4;
    }
    return '<div class="mini-progress ' . $cls . '" title="' . $pct . '% complete"><span style="width:' . $pct . '%"></span></div>';
}

function file_row(array $f, bool $canPreview = true): string
{
    $ext = strtolower(pathinfo($f['original_name'], PATHINFO_EXTENSION));
    $cls = $ext === 'pdf' ? '' : ($ext === 'docx' ? 'word' : 'other');
    $preview = $canPreview && in_array($ext, ['pdf', 'docx'], true)
        ? '<a class="btn btn-sm btn-light" href="' . e(url('app/preview.php', ['file' => $f['id']])) . '"><i class="bi bi-eye"></i><span class="d-none d-sm-inline">Preview</span></a>' : '';
    return '<div class="file-row"><div class="fic ' . $cls . '"><i class="bi bi-' . e(file_icon($f['original_name'])) . '"></i></div>'
        . '<div class="meta"><b title="' . e($f['original_name']) . '">' . e($f['original_name']) . '</b><small>'
        . ($f['file_role'] === 'main' ? 'Main material' : 'Supporting document') . ' · ' . human_size($f['file_size']) . ' · ' . fmt_date($f['uploaded_at']) . '</small></div>'
        . '<div class="d-flex gap-1">' . $preview . '<a class="btn btn-sm btn-light" href="' . e(url('app/download.php', ['file' => $f['id']])) . '"><i class="bi bi-download"></i><span class="d-none d-sm-inline">Download</span></a></div></div>';
}

function avatar(array $u, string $prefix = '', string $class = ''): string
{
    return '<span class="avatar ' . e($class) . '">' . e(initials($u[$prefix . 'first_name'] ?? '?', $u[$prefix . 'last_name'] ?? '')) . '</span>';
}

/** Embed data for app.js without inline script execution (CSP friendly). */
function json_data(string $id, $data): string
{
    return '<script type="application/json" id="' . e($id) . '">' . json_encode($data, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) . '</script>';
}
