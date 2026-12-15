<?php
/**
 * Deterministic document inspection for BISU template comparison.
 *
 * Measures what can be measured exactly from the file itself – fonts, font
 * sizes, line spacing, alignment, margins, paper size, heading styles, page
 * numbers, tables – without any AI. Every measurement says how it was obtained
 * and whether it is exact or an estimate, so the comparison can report
 * "Unable to verify" instead of guessing.
 *
 * Personal metadata (author, last modified by, company, comments) is never
 * read into the profile, so it cannot reach the AI provider.
 */
class DocumentInspector
{
    private const NS_W = 'http://schemas.openxmlformats.org/wordprocessingml/2006/main';
    private const NS_R = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';

    /** Known paper sizes in inches (portrait). */
    public const PAPER = ['Letter' => [8.5, 11], 'A4' => [8.27, 11.69], 'Legal' => [8.5, 14], 'Long bond (8.5 × 13)' => [8.5, 13], 'A5' => [5.83, 8.27]];

    public static function inspect(string $path, string $ext): array
    {
        $ext = strtolower($ext);
        try {
            return $ext === 'docx' ? self::docx($path) : self::pdf($path);
        } catch (Throwable $e) {
            error_log('[IMFlow inspector] ' . $e->getMessage());
            return ['format' => $ext, 'error' => 'The file layout could not be read, so formatting checks cannot be verified.'];
        }
    }

    /* ================================================================ DOCX */

    private static function docx(string $path): array
    {
        $zip = new ZipArchive();
        if ($zip->open($path) !== true) throw new RuntimeException('zip open failed');
        $docXml = $zip->getFromName('word/document.xml');
        $stylesXml = $zip->getFromName('word/styles.xml') ?: '';
        $themeXml = $zip->getFromName('word/theme/theme1.xml') ?: '';
        $relsXml = $zip->getFromName('word/_rels/document.xml.rels') ?: '';
        $appXml = $zip->getFromName('docProps/app.xml') ?: '';
        $parts = [];
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $n = $zip->getNameIndex($i);
            if (preg_match('#^word/(header|footer)\d*\.xml$#', $n)) $parts[$n] = $zip->getFromIndex($i);
        }
        $zip->close();
        if ($docXml === false) throw new RuntimeException('no document.xml');

        $theme = self::themeFonts($themeXml);
        [$styles, $defaults] = self::styles($stylesXml, $theme);
        $rels = [];
        if ($relsXml && preg_match_all('#<Relationship\b[^>]*\bId="([^"]+)"[^>]*\bTarget="([^"]+)"#', $relsXml, $m, PREG_SET_ORDER)) {
            foreach ($m as $r) $rels[$r[1]] = 'word/' . ltrim($r[2], '/');
        }

        $dom = new DOMDocument();
        $dom->loadXML($docXml, LIBXML_NONET | LIBXML_COMPACT);
        $xp = new DOMXPath($dom);
        $xp->registerNamespace('w', self::NS_W);
        $xp->registerNamespace('r', self::NS_R);

        $fontChars = $sizeChars = $spacing = $align = [];
        $headings = [];
        $boldLines = [];
        $paraCount = $words = 0;
        $headingProps = [];
        $index = 0;
        foreach ($xp->query('//w:body//w:p') as $p) {
            $text = '';
            foreach ($xp->query('.//w:t', $p) as $t) $text .= $t->textContent;
            $text = trim(preg_replace('/\s+/u', ' ', $text));
            if ($text === '') continue;
            $index++;
            $paraCount++;
            $words += count(preg_split('/\s+/u', $text));
            $inTable = $xp->query('ancestor::w:tbl', $p)->length > 0;
            $styleId = ($s = $xp->query('./w:pPr/w:pStyle', $p)->item(0)) ? $s->getAttributeNS(self::NS_W, 'val') : ($defaults['paraStyle'] ?? 'Normal');
            $style = self::resolveStyle($styles, $styleId);
            $level = $style['outline'] ?? null;
            if (($o = $xp->query('./w:pPr/w:outlineLvl', $p)->item(0))) $level = (int) $o->getAttributeNS(self::NS_W, 'val');
            $isHeading = $level !== null && $level < 9 || preg_match('/^(heading\s*\d|title|subtitle)$/i', $style['name'] ?? '');

            // paragraph properties: defaults → style → direct
            $pp = array_merge($defaults['p'], $style['p'] ?? []);
            $ppDirect = self::pProps($xp->query('./w:pPr', $p)->item(0));
            $pp = array_merge($pp, $ppDirect);

            // runs
            $runChars = [];
            $allBold = true;
            foreach ($xp->query('./w:r|./w:hyperlink/w:r|./w:ins/w:r|./w:smartTag/w:r', $p) as $r) {
                $rt = '';
                foreach ($xp->query('./w:t', $r) as $t) $rt .= $t->textContent;
                $n = mb_strlen(preg_replace('/\s+/u', '', $rt));
                if ($n === 0) continue;
                $rp = array_merge($defaults['r'], $style['r'] ?? []);
                if (($rs = $xp->query('./w:rPr/w:rStyle', $r)->item(0))) {
                    $cs = self::resolveStyle($styles, $rs->getAttributeNS(self::NS_W, 'val'));
                    $rp = array_merge($rp, $cs['r'] ?? []);
                }
                $rp = array_merge($rp, self::rProps($xp->query('./w:rPr', $r)->item(0), $theme));
                $font = $rp['font'] ?? 'Unknown';
                $size = isset($rp['size']) ? (string) $rp['size'] : '11';      // Word's built-in default is 10 pt; docs almost always set it
                $runChars[] = [$font, $size, $n];
                if (empty($rp['bold'])) $allBold = false;
            }
            if (!$runChars) continue;

            if ($isHeading) {
                $lvl = $level === null ? 0 : $level + 1;
                $headings[] = ['text' => mb_substr($text, 0, 200), 'level' => $lvl, 'style' => $style['name'] ?? $styleId, 'index' => $index, 'styled' => true];
                if (!isset($headingProps[$lvl])) {
                    $headingProps[$lvl] = ['font' => $runChars[0][0], 'size' => (float) $runChars[0][1], 'bold' => $allBold, 'style' => $style['name'] ?? $styleId];
                }
                continue;
            }
            // Short bold lines are headings typed as bold text instead of a heading style
            if ($allBold && mb_strlen($text) <= 90 && !preg_match('/[.;,]$/u', $text) && !$inTable) {
                $headings[] = ['text' => mb_substr($text, 0, 200), 'level' => 0, 'style' => 'Bold text (no heading style)', 'index' => $index, 'styled' => false];
                $boldLines[] = $text;
                continue;
            }
            if ($inTable) {
                // Table text is counted for fonts but not for paragraph spacing/alignment
                foreach ($runChars as [$f, $sz, $n]) { $fontChars[$f] = ($fontChars[$f] ?? 0) + $n; $sizeChars[$sz] = ($sizeChars[$sz] ?? 0) + $n; }
                continue;
            }
            $chars = 0;
            foreach ($runChars as [$f, $sz, $n]) {
                $fontChars[$f] = ($fontChars[$f] ?? 0) + $n;
                $sizeChars[$sz] = ($sizeChars[$sz] ?? 0) + $n;
                $chars += $n;
            }
            if ($chars >= 25 && !$xp->query('./w:pPr/w:numPr', $p)->length) {
                $spacing[self::spacingKey($pp)] = ($spacing[self::spacingKey($pp)] ?? 0) + $chars;
                $jc = self::alignName($pp['jc'] ?? 'left');
                $align[$jc] = ($align[$jc] ?? 0) + $chars;
            }
        }

        // Sections: page size, orientation, margins, header/footer references
        $sections = [];
        $pageNumber = ['present' => false, 'where' => [], 'alignment' => null];
        foreach ($xp->query('//w:sectPr') as $sp) {
            $sz = $xp->query('./w:pgSz', $sp)->item(0);
            $mg = $xp->query('./w:pgMar', $sp)->item(0);
            $w = $sz ? (int) $sz->getAttributeNS(self::NS_W, 'w') / 1440 : null;
            $h = $sz ? (int) $sz->getAttributeNS(self::NS_W, 'h') / 1440 : null;
            $sections[] = [
                'width_in' => $w ? round($w, 2) : null, 'height_in' => $h ? round($h, 2) : null,
                'orientation' => $sz && $sz->getAttributeNS(self::NS_W, 'orient') === 'landscape' || ($w && $h && $w > $h) ? 'landscape' : 'portrait',
                'margins' => $mg ? array_map(fn($k) => round(abs((int) $mg->getAttributeNS(self::NS_W, $k)) / 1440, 2), ['top' => 'top', 'bottom' => 'bottom', 'left' => 'left', 'right' => 'right']) : null,
            ];
            foreach ($xp->query('./w:headerReference|./w:footerReference', $sp) as $ref) {
                $part = $rels[$ref->getAttributeNS(self::NS_R, 'id')] ?? null;
                if ($part && isset($parts[$part]) && self::hasPageField($parts[$part])) {
                    $kind = $ref->localName === 'footerReference' ? 'footer' : 'header';
                    $pageNumber['present'] = true;
                    $pageNumber['where'][$kind] = true;
                    $pageNumber['alignment'] ??= self::pageFieldAlignment($parts[$part]);
                }
            }
        }
        if (!$pageNumber['present'] && self::hasPageField($docXml)) {
            $pageNumber = ['present' => true, 'where' => ['body' => true], 'alignment' => null];
        }
        $pageNumber['where'] = array_keys($pageNumber['where']);

        $pages = preg_match('#<Pages>(\d+)</Pages>#', $appXml, $pm) ? (int) $pm[1] : null;
        return [
            'format' => 'docx',
            'paragraphs' => $paraCount,
            'words' => $words,
            'pages' => $pages,
            'pages_note' => $pages ? 'page count as last saved by the word processor' : null,
            'tables' => $xp->query('//w:body//w:tbl')->length,
            'images' => $xp->query('//w:body//w:drawing|//w:body//w:pict')->length,
            'sections' => $sections,
            'body_font' => self::distribution($fontChars),
            'body_size' => self::distribution($sizeChars, true),
            'line_spacing' => self::distribution($spacing),
            'alignment' => self::distribution($align),
            'headings' => $headings,
            'heading_props' => $headingProps,
            'uses_heading_styles' => (bool) array_filter($headings, fn($h) => $h['styled']),
            'bold_headings' => count($boldLines),
            'page_numbers' => $pageNumber,
            'exact' => ['font_family' => true, 'font_size' => true, 'line_spacing' => true, 'alignment' => true, 'margins' => true, 'paper_size' => true, 'heading_style' => true, 'page_numbering' => true],
        ];
    }

    private static function themeFonts(string $xml): array
    {
        $out = [];
        if (preg_match('#<a:majorFont>\s*<a:latin typeface="([^"]*)"#', $xml, $m)) $out['major'] = $m[1];
        if (preg_match('#<a:minorFont>\s*<a:latin typeface="([^"]*)"#', $xml, $m)) $out['minor'] = $m[1];
        return $out;
    }

    /** Parse styles.xml into [styleId => ['name','basedOn','p','r','outline']], plus document defaults. */
    private static function styles(string $xml, array $theme): array
    {
        $defaults = ['p' => [], 'r' => ['font' => $theme['minor'] ?? null, 'size' => 10.0], 'paraStyle' => 'Normal'];
        $defaults['r'] = array_filter($defaults['r'], fn($v) => $v !== null);
        $styles = [];
        if ($xml === '') return [$styles, $defaults];
        $dom = new DOMDocument();
        $dom->loadXML($xml, LIBXML_NONET | LIBXML_COMPACT);
        $xp = new DOMXPath($dom);
        $xp->registerNamespace('w', self::NS_W);
        if ($n = $xp->query('//w:docDefaults/w:rPrDefault/w:rPr')->item(0)) $defaults['r'] = array_merge($defaults['r'], self::rProps($n, $theme));
        if ($n = $xp->query('//w:docDefaults/w:pPrDefault/w:pPr')->item(0)) $defaults['p'] = self::pProps($n);
        foreach ($xp->query('//w:style') as $s) {
            $id = $s->getAttributeNS(self::NS_W, 'styleId');
            $name = ($n = $xp->query('./w:name', $s)->item(0)) ? $n->getAttributeNS(self::NS_W, 'val') : $id;
            $based = ($n = $xp->query('./w:basedOn', $s)->item(0)) ? $n->getAttributeNS(self::NS_W, 'val') : null;
            $ppr = $xp->query('./w:pPr', $s)->item(0);
            $outline = ($n = $xp->query('./w:pPr/w:outlineLvl', $s)->item(0)) ? (int) $n->getAttributeNS(self::NS_W, 'val') : null;
            if ($outline === null && preg_match('/^heading\s*(\d)$/i', $name, $hm)) $outline = (int) $hm[1] - 1;
            $styles[$id] = ['name' => $name, 'basedOn' => $based, 'p' => self::pProps($ppr), 'r' => self::rProps($xp->query('./w:rPr', $s)->item(0), $theme), 'outline' => $outline];
            if ($s->getAttributeNS(self::NS_W, 'type') === 'paragraph' && $s->getAttributeNS(self::NS_W, 'default') === '1') $defaults['paraStyle'] = $id;
        }
        return [$styles, $defaults];
    }

    private static function resolveStyle(array $styles, ?string $id, int $depth = 0): array
    {
        if ($id === null || !isset($styles[$id]) || $depth > 15) return [];
        $s = $styles[$id];
        $parent = self::resolveStyle($styles, $s['basedOn'], $depth + 1);
        return ['name' => $s['name'], 'outline' => $s['outline'] ?? ($parent['outline'] ?? null),
                'p' => array_merge($parent['p'] ?? [], $s['p']), 'r' => array_merge($parent['r'] ?? [], $s['r'])];
    }

    private static function pProps(?DOMNode $n): array
    {
        if (!$n instanceof DOMElement) return [];
        $out = [];
        foreach ($n->childNodes as $c) {
            if (!$c instanceof DOMElement || $c->namespaceURI !== self::NS_W) continue;
            if ($c->localName === 'jc') $out['jc'] = $c->getAttributeNS(self::NS_W, 'val');
            if ($c->localName === 'spacing') {
                if ($c->hasAttributeNS(self::NS_W, 'line')) $out['line'] = (int) $c->getAttributeNS(self::NS_W, 'line');
                if ($c->hasAttributeNS(self::NS_W, 'lineRule')) $out['lineRule'] = $c->getAttributeNS(self::NS_W, 'lineRule');
            }
        }
        return $out;
    }

    private static function rProps(?DOMNode $n, array $theme): array
    {
        if (!$n instanceof DOMElement) return [];
        $out = [];
        foreach ($n->childNodes as $c) {
            if (!$c instanceof DOMElement || $c->namespaceURI !== self::NS_W) continue;
            switch ($c->localName) {
                case 'rFonts':
                    $f = $c->getAttributeNS(self::NS_W, 'ascii') ?: $c->getAttributeNS(self::NS_W, 'hAnsi');
                    if (!$f && ($t = $c->getAttributeNS(self::NS_W, 'asciiTheme'))) $f = str_starts_with($t, 'major') ? ($theme['major'] ?? null) : ($theme['minor'] ?? null);
                    if ($f) $out['font'] = $f;
                    break;
                case 'sz':
                    $out['size'] = (int) $c->getAttributeNS(self::NS_W, 'val') / 2;
                    break;
                case 'b':
                    $v = $c->getAttributeNS(self::NS_W, 'val');
                    $out['bold'] = !in_array($v, ['0', 'false', 'off'], true);
                    break;
            }
        }
        return $out;
    }

    private static function spacingKey(array $pp): string
    {
        $rule = $pp['lineRule'] ?? 'auto';
        $line = $pp['line'] ?? 240;
        if ($rule === 'auto') return 'multiple:' . rtrim(rtrim(number_format($line / 240, 2, '.', ''), '0'), '.');
        return $rule . ':' . rtrim(rtrim(number_format($line / 20, 1, '.', ''), '0'), '.');      // exact / atLeast in points
    }

    public static function spacingLabel(string $key): string
    {
        [$rule, $v] = explode(':', $key) + [1 => ''];
        return match ($rule) {
            'multiple' => ['1' => 'Single (1.0)', '1.15' => '1.15', '1.5' => '1.5 lines', '2' => 'Double (2.0)'][$v] ?? "$v lines",
            'exact' => "Exactly $v pt", 'atLeast' => "At least $v pt", default => $key,
        };
    }

    private static function alignName(string $jc): string
    {
        return match ($jc) { 'both', 'distribute', 'lowKashida', 'mediumKashida', 'highKashida', 'thaiDistribute' => 'justified', 'center' => 'center', 'right', 'end' => 'right', default => 'left' };
    }

    private static function hasPageField(string $xml): bool
    {
        return (bool) preg_match('#w:instr="\s*PAGE\b|<w:instrText[^>]*>\s*PAGE\b#i', $xml);
    }

    private static function pageFieldAlignment(string $xml): ?string
    {
        if (preg_match_all('#<w:p[ >].*?</w:p>#s', $xml, $m)) {
            foreach ($m[0] as $p) {
                if (self::hasPageField($p)) {
                    return preg_match('#<w:jc w:val="([^"]+)"#', $p, $j) ? self::alignName($j[1]) : 'left';
                }
            }
        }
        return null;
    }

    /** [value => share] sorted, with the dominant value. */
    private static function distribution(array $counts, bool $numericKeys = false): ?array
    {
        $total = array_sum($counts);
        if ($total <= 0) return null;
        arsort($counts);
        $share = [];
        foreach ($counts as $k => $v) $share[(string) $k] = round($v / $total, 3);
        $dom = (string) array_key_first($share);
        return ['dominant' => $numericKeys ? (float) $dom : $dom, 'share' => $share[$dom], 'all' => array_slice($share, 0, 6, true), 'chars' => $total];
    }

    /* ================================================================= PDF */

    private static function pdf(string $path): array
    {
        class_exists(TextExtractor::class);      // PdfTextReader lives in TextExtractor.php
        $reader = new PdfTextReader((string) file_get_contents($path));
        $reader->text();
        $pageTexts = $reader->pageTexts;
        $sizes = array_values(array_filter($reader->pageSizes));
        $bbox = self::pdfTextBounds($path);
        if (!$sizes && $bbox) $sizes = array_map(fn($p) => [$p['w'], $p['h']], $bbox);

        $paper = null;
        if ($sizes) {
            [$w, $h] = $sizes[0];
            $paper = ['width_in' => round($w / 72, 2), 'height_in' => round($h / 72, 2), 'orientation' => $w > $h ? 'landscape' : 'portrait'];
        }
        // Estimated margins: distance from the page edge to the nearest text (not the margin setting itself)
        $margins = null;
        if ($bbox) {
            $m = ['top' => INF, 'bottom' => INF, 'left' => INF, 'right' => INF];
            foreach ($bbox as $p) {
                if ($p['xMin'] === null) continue;
                $m['left'] = min($m['left'], $p['xMin'] / 72);
                $m['right'] = min($m['right'], ($p['w'] - $p['xMax']) / 72);
                $m['top'] = min($m['top'], $p['yMin'] / 72);
                $m['bottom'] = min($m['bottom'], ($p['h'] - $p['yMax']) / 72);
            }
            if (is_finite($m['left'])) $margins = array_map(fn($v) => round($v, 2), $m);
        }
        $pdfFonts = [];
        foreach ($reader->fontChars as $name => $n) {
            $family = self::fontFamily($name);
            $pdfFonts[$family] = ($pdfFonts[$family] ?? 0) + $n;
        }
        return [
            'format' => 'pdf',
            'pages' => count($pageTexts) ?: null,
            'pages_note' => null,
            'sections' => $paper ? [$paper + ['margins' => null]] : [],
            'text_margins' => $margins,
            'body_font' => self::distribution($pdfFonts),
            'body_size' => self::distribution($reader->sizeChars, true),
            'line_spacing' => null,
            'alignment' => null,
            'headings' => [],
            'heading_props' => [],
            'uses_heading_styles' => null,
            'page_numbers' => self::pdfPageNumbers($pageTexts),
            'tables' => null,
            'images' => null,
            'exact' => ['font_family' => true, 'font_size' => false, 'line_spacing' => false, 'alignment' => false, 'margins' => false, 'paper_size' => true, 'heading_style' => false, 'page_numbering' => true],
        ];
    }

    /** "ABCDEF+Arial-BoldMT" → "Arial"; "TimesNewRomanPSMT" → "Times New Roman". */
    public static function fontFamily(string $name): string
    {
        $n = preg_replace('/^[A-Z]{6}\+/', '', $name);
        $n = preg_replace('/[-,].*$/', '', $n);
        $n = preg_replace('/(PSMT|PS|MT)$/', '', $n);
        $n = preg_replace('/(Bold|Italic|Oblique|Regular)+$/i', '', $n);
        $known = ['timesnewroman' => 'Times New Roman', 'arial' => 'Arial', 'calibri' => 'Calibri', 'cambria' => 'Cambria', 'helvetica' => 'Helvetica',
                  'times' => 'Times', 'georgia' => 'Georgia', 'verdana' => 'Verdana', 'tahoma' => 'Tahoma', 'bookmanoldstyle' => 'Bookman Old Style',
                  'centurygothic' => 'Century Gothic', 'garamond' => 'Garamond', 'liberationsans' => 'Liberation Sans', 'liberationserif' => 'Liberation Serif',
                  'dejavusans' => 'DejaVu Sans', 'couriernew' => 'Courier New', 'courier' => 'Courier', 'segoeui' => 'Segoe UI', 'aptos' => 'Aptos'];
        return $known[strtolower(str_replace(' ', '', $n))] ?? (preg_replace('/(?<=[a-z])(?=[A-Z])/', ' ', $n) ?: $name);
    }

    /** Word bounding boxes from Poppler's pdftotext -bbox (optional). Per page: w, h, xMin, yMin, xMax, yMax in points. */
    private static function pdfTextBounds(string $path): ?array
    {
        $bin = config('ai.pdftotext_path');
        if (!$bin) {
            if (!function_exists('exec')) return null;
            @exec(DIRECTORY_SEPARATOR === '\\' ? 'where pdftotext 2>NUL' : 'command -v pdftotext 2>/dev/null', $o, $code);
            $bin = $code === 0 && !empty($o[0]) ? trim($o[0]) : null;
        }
        if (!$bin || !is_file($bin)) return null;
        $tmp = tempnam(sys_get_temp_dir(), 'imfbb');
        @exec(escapeshellarg($bin) . ' -bbox -l 60 ' . escapeshellarg($path) . ' ' . escapeshellarg($tmp) . ' 2>&1', $o2, $code);
        $html = $code === 0 ? (string) @file_get_contents($tmp) : '';
        @unlink($tmp);
        if ($html === '' || !preg_match_all('#<page width="([\d.]+)" height="([\d.]+)">(.*?)</page>#s', $html, $pages, PREG_SET_ORDER)) return null;
        $out = [];
        foreach ($pages as $p) {
            $box = ['w' => (float) $p[1], 'h' => (float) $p[2], 'xMin' => null, 'yMin' => null, 'xMax' => null, 'yMax' => null];
            if (preg_match_all('#<word xMin="([\d.]+)" yMin="([\d.]+)" xMax="([\d.]+)" yMax="([\d.]+)"#', $p[3], $ws, PREG_SET_ORDER)) {
                foreach ($ws as $w) {
                    $box['xMin'] = min($box['xMin'] ?? INF, (float) $w[1]);
                    $box['yMin'] = min($box['yMin'] ?? INF, (float) $w[2]);
                    $box['xMax'] = max($box['xMax'] ?? 0, (float) $w[3]);
                    $box['yMax'] = max($box['yMax'] ?? 0, (float) $w[4]);
                }
            }
            $out[] = $box;
        }
        return $out;
    }

    /** Page numbers: a number (or "Page n") on the first or last line of most pages, increasing page by page. */
    private static function pdfPageNumbers(array $pageTexts): array
    {
        $n = count($pageTexts);
        if ($n < 2) return ['present' => null, 'where' => [], 'note' => 'Single-page PDF: page numbering cannot be judged.'];
        $hits = 0;
        $prev = null;
        foreach ($pageTexts as $i => $t) {
            $lines = array_values(array_filter(array_map('trim', preg_split('/\n+/', $t)), fn($l) => $l !== ''));
            $cands = array_merge(array_slice($lines, 0, 2), array_slice($lines, -2));
            foreach ($cands as $l) {
                if (preg_match('/^(?:page\s*)?(\d{1,4})(?:\s*(?:of|\/)\s*\d{1,4})?$/i', $l, $m) || preg_match('/^[-–]\s*(\d{1,4})\s*[-–]$/', $l, $m)) {
                    $num = (int) $m[1];
                    if ($prev === null || $num === $prev + 1 || $num === $i + 1) { $hits++; $prev = $num; break; }
                } elseif (preg_match('/^(?:page\s*)?([ivxlc]{1,7})$/i', $l)) {
                    $hits++;
                    break;
                }
            }
        }
        $present = $hits >= max(2, (int) ceil(($n - 1) * 0.6));
        return ['present' => $present, 'where' => [], 'note' => "Page numbers detected on $hits of $n pages."];
    }

    /** Paper name for a size in inches, or null. */
    public static function paperName(?float $w, ?float $h): ?string
    {
        if (!$w || !$h) return null;
        [$a, $b] = [min($w, $h), max($w, $h)];
        foreach (self::PAPER as $name => [$pw, $ph]) {
            if (abs($a - $pw) <= 0.06 && abs($b - $ph) <= 0.06) return $name;
        }
        return null;
    }
}
