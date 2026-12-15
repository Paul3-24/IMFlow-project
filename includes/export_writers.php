<?php
/**
 * Dependency-free exporters: XLSX (Office Open XML via ZipArchive), CSV and PDF.
 */

function export_csv(string $filename, array $report): never
{
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $filename . '.csv"');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF"); // UTF-8 BOM for Excel
    fputcsv($out, [$report['title']]);
    fputcsv($out, $report['columns']);
    foreach ($report['rows'] as $r) {
        fputcsv($out, array_map(fn($v) => is_string($v) && preg_match('/^[=+\-@]/', $v) ? "'" . $v : $v, $r)); // formula-injection guard
    }
    fclose($out);
    exit;
}

function xlsx_col(int $i): string
{
    $s = '';
    for ($i++; $i > 0; $i = intdiv($i - 1, 26)) {
        $s = chr(65 + ($i - 1) % 26) . $s;
    }
    return $s;
}

function export_xlsx(string $filename, array $report, string $subtitle = ''): never
{
    if (!class_exists('ZipArchive')) {
        export_csv($filename, $report); // fallback when the zip extension is disabled
    }
    $x = fn($v) => htmlspecialchars((string) $v, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    $rowsXml = '';
    $r = 1;
    $cell = function (int $c, int $r, $v, int $style = 0) use ($x) {
        $ref = xlsx_col($c) . $r;
        if (is_int($v) || is_float($v)) {
            return '<c r="' . $ref . '" s="' . $style . '"><v>' . $v . '</v></c>';
        }
        return '<c r="' . $ref . '" t="inlineStr" s="' . $style . '"><is><t xml:space="preserve">' . $x($v) . '</t></is></c>';
    };
    $rowsXml .= '<row r="1">' . $cell(0, 1, $report['title'], 1) . '</row>';
    $rowsXml .= '<row r="2">' . $cell(0, 2, $subtitle ?: ('Generated ' . date('M j, Y g:i A') . ' · IMFlow, ' . setting('campus_name', 'BISU Candijay Campus')), 3) . '</row>';
    $r = 4;
    $hdr = '';
    foreach ($report['columns'] as $i => $col) $hdr .= $cell($i, $r, $col, 2);
    $rowsXml .= '<row r="' . $r . '">' . $hdr . '</row>';
    $widths = array_map(fn($c) => mb_strlen($c), $report['columns']);
    foreach ($report['rows'] as $row) {
        $r++;
        $cells = '';
        foreach (array_values($row) as $i => $v) {
            $v = $v ?? '';
            $cells .= $cell($i, $r, $v);
            $widths[$i] = max($widths[$i] ?? 8, min(60, mb_strlen((string) $v)));
        }
        $rowsXml .= '<row r="' . $r . '">' . $cells . '</row>';
    }
    $cols = '';
    foreach ($widths as $i => $w) $cols .= '<col min="' . ($i + 1) . '" max="' . ($i + 1) . '" width="' . ($w + 3) . '" customWidth="1"/>';
    $lastCol = xlsx_col(max(0, count($report['columns']) - 1));

    $sheet = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
        . '<sheetViews><sheetView workbookViewId="0"><pane ySplit="4" topLeftCell="A5" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews>'
        . '<cols>' . $cols . '</cols><sheetData>' . $rowsXml . '</sheetData>'
        . '<autoFilter ref="A4:' . $lastCol . max(4, $r) . '"/></worksheet>';
    $styles = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
        . '<fonts count="4"><font><sz val="11"/><name val="Calibri"/></font><font><b/><sz val="14"/><color rgb="FF0B1738"/><name val="Calibri"/></font><font><b/><sz val="11"/><color rgb="FFFFFFFF"/><name val="Calibri"/></font><font><i/><sz val="9"/><color rgb="FF778096"/><name val="Calibri"/></font></fonts>'
        . '<fills count="3"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill><fill><patternFill patternType="solid"><fgColor rgb="FF7955D9"/><bgColor indexed="64"/></patternFill></fill></fills>'
        . '<borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders>'
        . '<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
        . '<cellXfs count="4"><xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/><xf numFmtId="0" fontId="1" fillId="0" borderId="0" xfId="0" applyFont="1"/>'
        . '<xf numFmtId="0" fontId="2" fillId="2" borderId="0" xfId="0" applyFont="1" applyFill="1"/><xf numFmtId="0" fontId="3" fillId="0" borderId="0" xfId="0" applyFont="1"/></cellXfs>'
        . '</styleSheet>';
    $sheetName = $x(mb_substr(preg_replace('/[\[\]\*\?\/\\\\:]/', '', $report['title']), 0, 31));

    $tmp = tempnam(sys_get_temp_dir(), 'imx');
    $zip = new ZipArchive();
    $zip->open($tmp, ZipArchive::OVERWRITE);
    $zip->addFromString('[Content_Types].xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/><Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/></Types>');
    $zip->addFromString('_rels/.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>');
    $zip->addFromString('xl/workbook.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets><sheet name="' . $sheetName . '" sheetId="1" r:id="rId1"/></sheets><definedNames><definedName name="_xlnm._FilterDatabase" localSheetId="0" hidden="1">\'' . $sheetName . '\'!$A$4:$' . $lastCol . '$' . max(4, $r) . '</definedName></definedNames></workbook>');
    $zip->addFromString('xl/_rels/workbook.xml.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/><Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/></Relationships>');
    $zip->addFromString('xl/worksheets/sheet1.xml', $sheet);
    $zip->addFromString('xl/styles.xml', $styles);
    $zip->close();

    header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    header('Content-Disposition: attachment; filename="' . $filename . '.xlsx"');
    header('Content-Length: ' . filesize($tmp));
    readfile($tmp);
    @unlink($tmp);
    exit;
}

/**
 * Minimal PDF table writer (A4 landscape, Helvetica, WinAnsi). No external libraries.
 */
function export_pdf(string $filename, array $report, string $subtitle = ''): never
{
    $W = 842; $H = 595; $M = 36;               // A4 landscape, margins
    $enc = function (string $s): string {
        $s = function_exists('iconv') ? (string) @iconv('UTF-8', 'Windows-1252//TRANSLIT', $s) : utf8_decode($s);
        return str_replace(['\\', '(', ')', "\r", "\n"], ['\\\\', '\\(', '\\)', ' ', ' '], $s);
    };
    // Approximate Helvetica width: 0.5em average, 0.55 bold
    $tw = fn(string $s, float $size, bool $bold = false) => mb_strlen($s) * $size * ($bold ? 0.56 : 0.5);
    $fit = function (string $s, float $width, float $size) use ($tw) {
        if ($tw($s, $size) <= $width) return $s;
        while ($s !== '' && $tw($s . '…', $size) > $width) $s = mb_substr($s, 0, -1);
        return $s . '…';
    };
    $cols = $report['columns'];
    $n = count($cols);
    // column widths proportional to content length (capped)
    $lens = array_map(fn($c) => max(4, mb_strlen($c)), $cols);
    foreach (array_slice($report['rows'], 0, 200) as $row) {
        foreach (array_values($row) as $i => $v) $lens[$i] = max($lens[$i], min(45, mb_strlen((string) $v)));
    }
    $avail = $W - 2 * $M;
    $sum = array_sum($lens);
    $widths = array_map(fn($l) => $avail * $l / $sum, $lens);

    $pages = [];
    $rows = $report['rows'];
    $fs = 8.5; $rowH = 17;
    $i = 0;
    $pageNo = 0;
    do {
        $pageNo++;
        $c = '';
        $y = $H - $M;
        if ($pageNo === 1) {
            $c .= sprintf("0.043 0.09 0.22 rg BT /F2 16 Tf %.2F %.2F Td (%s) Tj ET\n", $M, $y - 14, $enc($report['title']));
            $c .= sprintf("0.467 0.502 0.588 rg BT /F1 9 Tf %.2F %.2F Td (%s) Tj ET\n", $M, $y - 30, $enc($subtitle ?: ('Generated ' . date('M j, Y g:i A') . ' - IMFlow, ' . setting('campus_name', 'BISU Candijay Campus'))));
            $y -= 48;
        }
        // header row
        $c .= sprintf("0.475 0.333 0.851 rg %.2F %.2F %.2F %.2F re f\n", $M, $y - $rowH, $avail, $rowH);
        $x = $M;
        foreach ($cols as $k => $col) {
            $c .= sprintf("1 1 1 rg BT /F2 %.1F Tf %.2F %.2F Td (%s) Tj ET\n", $fs, $x + 4, $y - $rowH + 5.5, $enc($fit($col, $widths[$k] - 8, $fs)));
            $x += $widths[$k];
        }
        $y -= $rowH;
        $r = 0;
        while ($i < count($rows) && $y - $rowH > $M + 20) {
            if ($r % 2 === 1) $c .= sprintf("0.965 0.969 0.98 rg %.2F %.2F %.2F %.2F re f\n", $M, $y - $rowH, $avail, $rowH);
            $x = $M;
            $isTotal = is_string($rows[$i][0] ?? null) && str_starts_with((string) $rows[$i][0], 'Total');
            foreach (array_values($rows[$i]) as $k => $v) {
                $c .= sprintf("0.09 0.125 0.2 rg BT /%s %.1F Tf %.2F %.2F Td (%s) Tj ET\n", $isTotal ? 'F2' : 'F1', $fs, $x + 4, $y - $rowH + 5.5, $enc($fit((string) ($v ?? ''), $widths[$k] - 8, $fs)));
                $x += $widths[$k];
            }
            $c .= sprintf("0.89 0.902 0.933 RG 0.5 w %.2F %.2F m %.2F %.2F l S\n", $M, $y - $rowH, $M + $avail, $y - $rowH);
            $y -= $rowH;
            $i++;
            $r++;
        }
        if (!$rows) {
            $c .= sprintf("0.467 0.502 0.588 rg BT /F1 10 Tf %.2F %.2F Td (No data for the selected filters.) Tj ET\n", $M + 4, $y - 16);
        }
        $pages[] = $c;
    } while ($i < count($rows));

    $total = count($pages);
    foreach ($pages as $k => &$c) {
        $c .= sprintf("0.467 0.502 0.588 rg BT /F1 8 Tf %.2F %.2F Td (IMFlow - Instructional Materials Development Center) Tj ET\n", $M, $M - 14);
        $c .= sprintf("BT /F1 8 Tf %.2F %.2F Td (Page %d of %d) Tj ET\n", $W - $M - 50, $M - 14, $k + 1, $total);
    }
    unset($c);

    // Assemble objects
    $objs = [];
    $objs[1] = '<< /Type /Catalog /Pages 2 0 R >>';
    $objs[3] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>';
    $objs[4] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>';
    $kids = [];
    $next = 5;
    foreach ($pages as $content) {
        $pid = $next++;
        $cid = $next++;
        $kids[] = "$pid 0 R";
        $objs[$pid] = "<< /Type /Page /Parent 2 0 R /MediaBox [0 0 $W $H] /Resources << /Font << /F1 3 0 R /F2 4 0 R >> >> /Contents $cid 0 R >>";
        $objs[$cid] = '<< /Length ' . strlen($content) . " >>\nstream\n" . $content . "\nendstream";
    }
    $objs[2] = '<< /Type /Pages /Kids [' . implode(' ', $kids) . '] /Count ' . count($kids) . ' >>';
    $objs[$next] = '<< /Title (' . $enc($report['title']) . ') /Producer (IMFlow) /CreationDate (D:' . date('YmdHis') . ') >>';
    $info = $next;
    ksort($objs);
    $pdf = "%PDF-1.4\n%\xE2\xE3\xCF\xD3\n";
    $offsets = [];
    foreach ($objs as $id => $body) {
        $offsets[$id] = strlen($pdf);
        $pdf .= "$id 0 obj\n$body\nendobj\n";
    }
    $xref = strlen($pdf);
    $pdf .= 'xref' . "\n0 " . (count($objs) + 1) . "\n0000000000 65535 f \n";
    foreach ($offsets as $off) $pdf .= sprintf("%010d 00000 n \n", $off);
    $pdf .= 'trailer << /Size ' . (count($objs) + 1) . " /Root 1 0 R /Info $info 0 R >>\nstartxref\n$xref\n%%EOF";

    header('Content-Type: application/pdf');
    header('Content-Disposition: attachment; filename="' . $filename . '.pdf"');
    header('Content-Length: ' . strlen($pdf));
    echo $pdf;
    exit;
}
