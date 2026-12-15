<?php
/**
 * File upload validation, storage and helpers.
 */

const MIME_WHITELIST = [
    'pdf'  => ['application/pdf'],
    'docx' => ['application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'application/zip', 'application/octet-stream'],
    'xlsx' => ['application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'application/zip', 'application/octet-stream'],
    'pptx' => ['application/vnd.openxmlformats-officedocument.presentationml.presentation', 'application/zip', 'application/octet-stream'],
    'png'  => ['image/png'],
    'jpg'  => ['image/jpeg'],
    'jpeg' => ['image/jpeg'],
    'zip'  => ['application/zip', 'application/x-zip-compressed'],
];

const CANONICAL_MIME = [
    'pdf' => 'application/pdf',
    'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
    'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
    'pptx' => 'application/vnd.openxmlformats-officedocument.presentationml.presentation',
    'png' => 'image/png', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'zip' => 'application/zip',
];

function max_upload_bytes(): int
{
    return max(1, (int) setting('max_upload_mb', 20)) * 1024 * 1024;
}

/** Turn $_FILES['x'] (single or multiple) into a list of file arrays, skipping empty slots. */
function normalize_files(?array $f): array
{
    if (!$f || !isset($f['name'])) {
        return [];
    }
    if (!is_array($f['name'])) {
        return $f['error'] === UPLOAD_ERR_NO_FILE ? [] : [$f];
    }
    $out = [];
    foreach ($f['name'] as $i => $name) {
        if ($f['error'][$i] === UPLOAD_ERR_NO_FILE) {
            continue;
        }
        $out[] = ['name' => $name, 'type' => $f['type'][$i], 'tmp_name' => $f['tmp_name'][$i], 'error' => $f['error'][$i], 'size' => $f['size'][$i]];
    }
    return $out;
}

/**
 * Validate an uploaded file. Returns an error message or null.
 */
function validate_upload(array $file, array $allowedExt): ?string
{
    $name = (string) $file['name'];
    switch ($file['error']) {
        case UPLOAD_ERR_OK:
            break;
        case UPLOAD_ERR_INI_SIZE:
        case UPLOAD_ERR_FORM_SIZE:
            return "“{$name}” is larger than the server allows. Check upload_max_filesize in php.ini.";
        case UPLOAD_ERR_PARTIAL:
            return "“{$name}” was only partially uploaded. Try again.";
        default:
            return "“{$name}” could not be uploaded (error {$file['error']}).";
    }
    $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
    if (!in_array($ext, $allowedExt, true)) {
        return "“{$name}” is not an allowed file type. Allowed: " . strtoupper(implode(', ', $allowedExt)) . '.';
    }
    if ($file['size'] <= 0) {
        return "“{$name}” is empty.";
    }
    if ($file['size'] > max_upload_bytes()) {
        return "“{$name}” exceeds the " . setting('max_upload_mb', 20) . ' MB limit.';
    }
    if (!is_uploaded_file($file['tmp_name']) && !defined('IMFLOW_TESTING')) {
        return "“{$name}” is not a valid upload.";
    }
    $mime = function_exists('finfo_open') ? (new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']) : ($file['type'] ?? '');
    if (!in_array($mime, MIME_WHITELIST[$ext] ?? [], true)) {
        return "“{$name}” does not look like a real ." . $ext . " file (detected {$mime}).";
    }
    // Office files are zip containers: make sure the structure matches.
    if (in_array($ext, ['docx', 'xlsx', 'pptx'], true) && class_exists('ZipArchive')) {
        $zip = new ZipArchive();
        $expected = ['docx' => 'word/document.xml', 'xlsx' => 'xl/workbook.xml', 'pptx' => 'ppt/presentation.xml'][$ext];
        if ($zip->open($file['tmp_name']) !== true || $zip->locateName($expected) === false) {
            return "“{$name}” is damaged or not a valid .{$ext} document.";
        }
        $zip->close();
    }
    if ($ext === 'pdf') {
        $fh = fopen($file['tmp_name'], 'rb');
        $head = fread($fh, 5);
        fclose($fh);
        if ($head !== '%PDF-') {
            return "“{$name}” is not a valid PDF.";
        }
    }
    return null;
}

/**
 * Move a validated upload into storage and record it. Returns the new file row id.
 */
function store_upload(array $file, int $revisionId, string $role): int
{
    $ext = strtolower(pathinfo((string) $file['name'], PATHINFO_EXTENSION));
    $sub = date('Y/m');
    $dir = config('upload_dir') . '/' . $sub;
    if (!is_dir($dir) && !mkdir($dir, 0775, true) && !is_dir($dir)) {
        throw new RuntimeException('Upload folder is not writable: ' . $dir);
    }
    $stored = $sub . '/' . bin2hex(random_bytes(16)) . '.' . $ext;
    $target = config('upload_dir') . '/' . $stored;
    $ok = defined('IMFLOW_TESTING') ? copy($file['tmp_name'], $target) : move_uploaded_file($file['tmp_name'], $target);
    if (!$ok) {
        throw new RuntimeException('Could not save the uploaded file. Check folder permissions on storage/uploads.');
    }
    $original = preg_replace('/[^\pL\pN\s._()\-]/u', '_', basename((string) $file['name']));
    return (int) db_val(
        'INSERT INTO submission_files (revision_id, file_role, original_name, stored_name, mime_type, file_size, sha256, uploaded_by)
         VALUES (:r, :role, :o, :s, :m, :z, :h, :u) RETURNING id',
        ['r' => $revisionId, 'role' => $role, 'o' => mb_substr($original, 0, 255), 's' => $stored,
         'm' => CANONICAL_MIME[$ext] ?? 'application/octet-stream', 'z' => filesize($target),
         'h' => hash_file('sha256', $target), 'u' => current_user_id()]
    );
}

function stored_file_path(array $fileRow): string
{
    $path = realpath(config('upload_dir') . '/' . $fileRow['stored_name']);
    $root = realpath(config('upload_dir'));
    if (!$path || !$root || !str_starts_with($path, $root)) {
        throw new RuntimeException('File not found in storage.');
    }
    return $path;
}

function file_icon(string $name): string
{
    return match (strtolower(pathinfo($name, PATHINFO_EXTENSION))) {
        'pdf' => 'file-earmark-pdf',
        'docx' => 'file-earmark-word',
        'xlsx' => 'file-earmark-excel',
        'pptx' => 'file-earmark-slides',
        'png', 'jpg', 'jpeg' => 'file-earmark-image',
        'zip' => 'file-earmark-zip',
        default => 'file-earmark',
    };
}

/** Extract plain-text paragraphs from a .docx (for preview and version comparison). */
function docx_paragraphs(string $path, int $limit = 3000): ?array
{
    if (!class_exists('ZipArchive')) {
        return null;
    }
    $zip = new ZipArchive();
    if ($zip->open($path) !== true) {
        return null;
    }
    $xml = $zip->getFromName('word/document.xml');
    $zip->close();
    if ($xml === false) {
        return null;
    }
    $xml = preg_replace('#<w:tab[^>]*/>#', "\t", $xml);
    $xml = preg_replace('#<w:br[^>]*/>#', "\n", $xml);
    $paras = [];
    if (preg_match_all('#<w:p[ >].*?</w:p>#s', $xml, $m)) {
        foreach ($m[0] as $p) {
            $text = html_entity_decode(strip_tags(str_replace('</w:t>', '</w:t>', $p)), ENT_QUOTES | ENT_XML1, 'UTF-8');
            $text = trim(preg_replace('/[ \x{00A0}]+/u', ' ', $text));
            if ($text !== '') {
                $paras[] = $text;
                if (count($paras) >= $limit) {
                    break;
                }
            }
        }
    }
    return $paras;
}

/**
 * Line diff (LCS). Returns list of ['op' => ' '|'+'|'-', 'text' => string].
 */
function diff_lines(array $a, array $b): array
{
    $n = count($a);
    $m = count($b);
    if ($n * $m > 4000000) { // keep memory bounded for very large documents
        return array_merge(array_map(fn($t) => ['op' => '-', 'text' => $t], $a), array_map(fn($t) => ['op' => '+', 'text' => $t], $b));
    }
    $L = array_fill(0, $n + 1, array_fill(0, $m + 1, 0));
    for ($i = $n - 1; $i >= 0; $i--) {
        for ($j = $m - 1; $j >= 0; $j--) {
            $L[$i][$j] = $a[$i] === $b[$j] ? $L[$i + 1][$j + 1] + 1 : max($L[$i + 1][$j], $L[$i][$j + 1]);
        }
    }
    $out = [];
    $i = $j = 0;
    while ($i < $n && $j < $m) {
        if ($a[$i] === $b[$j]) {
            $out[] = ['op' => ' ', 'text' => $a[$i]];
            $i++;
            $j++;
        } elseif ($L[$i + 1][$j] >= $L[$i][$j + 1]) {
            $out[] = ['op' => '-', 'text' => $a[$i++]];
        } else {
            $out[] = ['op' => '+', 'text' => $b[$j++]];
        }
    }
    while ($i < $n) $out[] = ['op' => '-', 'text' => $a[$i++]];
    while ($j < $m) $out[] = ['op' => '+', 'text' => $b[$j++]];
    return $out;
}
