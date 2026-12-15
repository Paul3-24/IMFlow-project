<?php
/**
 * Plain-text extraction from PDF and DOCX files for the AI Assistant.
 *
 *  - DOCX: read word/document.xml with ZipArchive; headings are kept as
 *    "## Heading" so the AI can see the document's structure.
 *  - PDF:  use Poppler's pdftotext when it is installed (PDFTOTEXT_PATH or on
 *    PATH), otherwise a built-in reader that handles Flate-compressed text,
 *    object streams and ToUnicode font maps (most PDFs saved from Word or
 *    LibreOffice). Scanned PDFs (images only) have no text and are rejected.
 *
 * Returns ['paragraphs' => string[], 'text' => string, 'method' => string].
 */
class TextExtractor
{
    public const MIN_CHARS = 80;

    /** Validate a file before processing. Throws AIException with a user-facing message. */
    public static function validate(string $path, string $originalName): string
    {
        $ext = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));
        if (!in_array($ext, ['pdf', 'docx'], true)) {
            throw new AIException('Only PDF and DOCX files can be analyzed.', 422);
        }
        if (!is_file($path) || !is_readable($path)) {
            throw new AIException('The file could not be found in storage.', 404);
        }
        $size = filesize($path);
        if ($size === 0) {
            throw new AIException('The file is empty.', 422);
        }
        if ($size > max_upload_bytes()) {
            throw new AIException('The file is larger than the upload limit (' . human_size(max_upload_bytes()) . ').', 422);
        }
        $head = (string) file_get_contents($path, false, null, 0, 1024);
        if ($ext === 'pdf' && !str_contains($head, '%PDF-')) {
            throw new AIException('This file is not a valid PDF.', 422);
        }
        if ($ext === 'docx' && !str_starts_with($head, "PK\x03\x04")) {
            throw new AIException('This file is not a valid DOCX document.', 422);
        }
        return $ext;
    }

    public static function extract(string $path, string $originalName): array
    {
        $ext = self::validate($path, $originalName);
        $out = $ext === 'docx' ? self::docx($path) : self::pdf($path);
        $max = (int) config('ai.extract_max_chars', 400000);
        $paras = [];
        $total = 0;
        foreach ($out['paragraphs'] as $p) {
            $p = trim(preg_replace('/[ \t\x{00A0}]+/u', ' ', $p));
            if ($p === '') continue;
            $total += mb_strlen($p) + 1;
            if ($total > $max) break;
            $paras[] = $p;
        }
        $text = implode("\n", $paras);
        if (mb_strlen(preg_replace('/\s+/u', '', $text)) < self::MIN_CHARS) {
            throw new AIException($ext === 'pdf'
                ? 'No readable text was found in this PDF. It may be a scanned image; upload the DOCX version or a text-based PDF.'
                : 'No readable text was found in this document.', 422);
        }
        return ['paragraphs' => $paras, 'text' => $text, 'method' => $out['method']];
    }

    /* ------------------------------------------------------------------ DOCX */

    public static function docx(string $path): array
    {
        if (!class_exists('ZipArchive')) {
            throw new AIException('The PHP zip extension is required to read DOCX files. Enable extension=zip in php.ini.', 500);
        }
        $zip = new ZipArchive();
        if ($zip->open($path) !== true) {
            throw new AIException('The DOCX file could not be opened. It may be damaged or password-protected.', 422);
        }
        $xml = $zip->getFromName('word/document.xml');
        $zip->close();
        if ($xml === false) {
            throw new AIException('This DOCX file has no document body.', 422);
        }
        $xml = preg_replace('#<w:tab[^>]*/>#', "\t", $xml);
        $xml = preg_replace('#<w:br[^>]*/>#', ' ', $xml);
        $xml = preg_replace('#<w:delText[^>]*>.*?</w:delText>#s', '', $xml);   // tracked deletions
        $paras = [];
        if (preg_match_all('#<w:p[ >].*?</w:p>#s', $xml, $m)) {
            foreach ($m[0] as $p) {
                $text = '';
                if (preg_match_all('#<w:t(?:\s[^>]*)?>(.*?)</w:t>#s', $p, $t)) {
                    $text = html_entity_decode(implode('', $t[1]), ENT_QUOTES | ENT_XML1, 'UTF-8');
                }
                $text = trim($text);
                if ($text === '') continue;
                if (preg_match('#<w:pStyle w:val="(Heading\d|Title|Subtitle)"#i', $p, $s)) {
                    $level = preg_match('/(\d)/', $s[1], $d) ? (int) $d[1] : 1;
                    $text = str_repeat('#', min(4, $level + 1)) . ' ' . $text;
                } elseif (str_contains($p, '<w:numPr>')) {
                    $text = '- ' . $text;
                }
                $paras[] = $text;
            }
        }
        return ['paragraphs' => $paras, 'method' => 'docx'];
    }

    /* ------------------------------------------------------------------- PDF */

    public static function pdf(string $path): array
    {
        $bin = self::pdftotextBinary();
        if ($bin) {
            $tmp = tempnam(sys_get_temp_dir(), 'imf');
            $cmd = escapeshellarg($bin) . ' -enc UTF-8 -nopgbrk ' . escapeshellarg($path) . ' ' . escapeshellarg($tmp) . ' 2>&1';
            @exec($cmd, $o, $code);
            $txt = $code === 0 ? (string) @file_get_contents($tmp) : '';
            @unlink($tmp);
            if (trim($txt) !== '') {
                return ['paragraphs' => self::splitParagraphs($txt), 'method' => 'pdftotext'];
            }
        }
        $txt = (new PdfTextReader((string) file_get_contents($path)))->text();
        return ['paragraphs' => self::splitParagraphs($txt), 'method' => 'builtin-pdf'];
    }

    private static function pdftotextBinary(): ?string
    {
        $configured = config('ai.pdftotext_path');
        if ($configured) {
            return is_file($configured) ? $configured : null;
        }
        if (!function_exists('exec')) {
            return null;
        }
        $finder = DIRECTORY_SEPARATOR === '\\' ? 'where pdftotext 2>NUL' : 'command -v pdftotext 2>/dev/null';
        @exec($finder, $out, $code);
        return ($code === 0 && !empty($out[0]) && is_file(trim($out[0]))) ? trim($out[0]) : null;
    }

    /** Join wrapped lines into paragraphs; blank lines separate paragraphs. */
    public static function splitParagraphs(string $txt): array
    {
        $txt = str_replace(["\r\n", "\r", "\f"], "\n", $txt);
        $blocks = preg_split("/\n\s*\n/", $txt);
        $paras = [];
        foreach ($blocks as $b) {
            $lines = array_values(array_filter(array_map('trim', explode("\n", $b)), fn($l) => $l !== ''));
            if (!$lines) continue;
            $cur = '';
            foreach ($lines as $l) {
                // Keep list items and short heading-like lines on their own
                $isItem = preg_match('/^([\-•▪●*]|\d+[.)]|[a-z][.)])\s+/u', $l);
                if ($cur !== '' && ($isItem || (mb_strlen($cur) < 60 && !preg_match('/[,;:]$/', $cur) && preg_match('/^\p{Lu}/u', $l)))) {
                    $paras[] = $cur;
                    $cur = $l;
                } else {
                    $cur = $cur === '' ? $l : (str_ends_with($cur, '-') ? substr($cur, 0, -1) . $l : $cur . ' ' . $l);
                }
            }
            if ($cur !== '') $paras[] = $cur;
        }
        return $paras;
    }
}

/**
 * Small, dependency-free PDF text reader (fallback when pdftotext is absent).
 */
class PdfTextReader
{
    private string $data;
    /** @var array<int,string> object number => raw object body */
    private array $objects = [];

    /** Per-page text, page sizes [w, h] in points, and characters drawn per font / size. */
    public array $pageTexts = [];
    public array $pageSizes = [];
    public array $fontChars = [];
    public array $sizeChars = [];

    public function __construct(string $data)
    {
        $this->data = $data;
        $this->indexObjects();
    }

    /** MediaBox of a page (inherited from the page tree when missing); [width, height] in points. */
    private function mediaBox(string $page): ?array
    {
        $box = null;
        if (preg_match('#/MediaBox\s*\[\s*([-\d.]+)\s+([-\d.]+)\s+([-\d.]+)\s+([-\d.]+)\s*\]#', $page, $m)) {
            $box = $m;
        } elseif (preg_match('#/Parent\s+(\d+\s+\d+\s+R)#', $page, $p)) {
            $parent = $this->resolve($p[1]) ?? '';
            for ($d = 0; $d < 10 && $parent !== ''; $d++) {
                if (preg_match('#/MediaBox\s*\[\s*([-\d.]+)\s+([-\d.]+)\s+([-\d.]+)\s+([-\d.]+)\s*\]#', $parent, $m)) { $box = $m; break; }
                $parent = preg_match('#/Parent\s+(\d+\s+\d+\s+R)#', $parent, $p) ? ($this->resolve($p[1]) ?? '') : '';
            }
        }
        if (!$box) return null;
        $w = abs((float) $box[3] - (float) $box[1]);
        $h = abs((float) $box[4] - (float) $box[2]);
        if (preg_match('#/Rotate\s+(90|270)#', $page)) [$w, $h] = [$h, $w];
        return [$w, $h];
    }

    public function text(): string
    {
        $out = [];
        $this->pageTexts = [];
        $this->pageSizes = [];
        foreach ($this->pages() as $page) {
            $fonts = $this->pageFonts($page);
            $pageText = '';
            foreach ($this->pageContents($page) as $stream) {
                $pageText .= $this->parseContent($stream, $fonts);
            }
            $out[] = $pageText;
            $out[] = "\n";
            $this->pageTexts[] = $pageText;
            $this->pageSizes[] = $this->mediaBox($page);
        }
        if (!$out || trim(implode('', $out)) === '') {
            // No page tree found: parse every content-like stream
            foreach ($this->objects as $body) {
                $s = $this->streamOf($body);
                if ($s !== null && preg_match('/\b(Tj|TJ)\b/', $s)) {
                    $out[] = $this->parseContent($s, []);
                }
            }
        }
        return implode("\n", $out);
    }

    private function indexObjects(): void
    {
        if (preg_match_all('/(\d+)\s+(\d+)\s+obj\b(.*?)\bendobj/s', $this->data, $m, PREG_SET_ORDER)) {
            foreach ($m as $o) {
                $this->objects[(int) $o[1]] = $o[3];
            }
        }
        // Objects packed inside object streams (PDF 1.5+)
        foreach ($this->objects as $body) {
            if (!preg_match('#/Type\s*/ObjStm#', $body)) continue;
            $s = $this->streamOf($body);
            if ($s === null || !preg_match('#/N\s+(\d+)#', $body, $n) || !preg_match('#/First\s+(\d+)#', $body, $f)) continue;
            $header = preg_split('/\s+/', trim(substr($s, 0, (int) $f[1])));
            $pairs = array_chunk($header, 2);
            foreach ($pairs as $i => $p) {
                if (count($p) < 2) continue;
                $start = (int) $f[1] + (int) $p[1];
                $end = isset($pairs[$i + 1][1]) ? (int) $f[1] + (int) $pairs[$i + 1][1] : strlen($s);
                $num = (int) $p[0];
                if (!isset($this->objects[$num])) {
                    $this->objects[$num] = substr($s, $start, $end - $start);
                }
            }
        }
    }

    private function resolve(string $ref): ?string
    {
        return preg_match('/^\s*(\d+)\s+\d+\s+R/', $ref, $m) ? ($this->objects[(int) $m[1]] ?? null) : null;
    }

    private function streamOf(string $body): ?string
    {
        $p = strpos($body, 'stream');
        if ($p === false) return null;
        $dict = substr($body, 0, $p);
        $raw = substr($body, $p + 6);
        $raw = ltrim(substr($raw, 0, 2), "\r\n") . substr($raw, 2);
        $e = strrpos($raw, 'endstream');
        if ($e !== false) $raw = substr($raw, 0, $e);
        $raw = rtrim($raw, "\r\n");
        if (preg_match('#/Subtype\s*/Image#', $dict)) return null;
        $filters = [];
        if (preg_match('#/Filter\s*\[([^\]]*)\]#', $dict, $fm) || preg_match('#/Filter\s*(/\w+)#', $dict, $fm)) {
            preg_match_all('#/(\w+)#', $fm[1], $names);
            $filters = $names[1];
        }
        foreach ($filters as $f) {
            if ($f === 'FlateDecode' || $f === 'Fl') {
                $d = @gzuncompress($raw);
                if ($d === false) $d = @gzinflate(substr($raw, 2));
                if ($d === false) $d = @gzinflate($raw);
                if ($d === false) return null;
                $raw = $d;
            } elseif ($f === 'ASCII85Decode' || $f === 'A85') {
                $raw = self::ascii85($raw);
            } elseif ($f === 'ASCIIHexDecode' || $f === 'AHx') {
                $hex = preg_replace('/[^0-9A-Fa-f]/', '', strstr($raw, '>', true) ?: $raw);
                $raw = (string) @hex2bin(strlen($hex) % 2 ? $hex . '0' : $hex);
            } else {
                return null;   // unsupported filter (DCT, LZW, ...)
            }
        }
        return $raw;
    }

    private static function ascii85(string $in): string
    {
        $in = preg_replace('/\s+/', '', $in);
        if (str_starts_with($in, '<~')) $in = substr($in, 2);
        $e = strpos($in, '~>');
        if ($e !== false) $in = substr($in, 0, $e);
        $out = '';
        $tuple = [];
        for ($i = 0, $n = strlen($in); $i < $n; $i++) {
            $c = $in[$i];
            if ($c === 'z' && !$tuple) { $out .= "\0\0\0\0"; continue; }
            $tuple[] = ord($c) - 33;
            if (count($tuple) === 5) {
                $v = 0;
                foreach ($tuple as $t) $v = $v * 85 + $t;
                $out .= pack('N', $v);
                $tuple = [];
            }
        }
        if ($tuple) {
            $k = count($tuple);
            while (count($tuple) < 5) $tuple[] = 84;
            $v = 0;
            foreach ($tuple as $t) $v = $v * 85 + $t;
            $out .= substr(pack('N', $v), 0, $k - 1);
        }
        return $out;
    }

    /** Page objects in document order. */
    private function pages(): array
    {
        $root = null;
        foreach ($this->objects as $body) {
            if (preg_match('#/Type\s*/Catalog#', $body) && preg_match('#/Pages\s+(\d+\s+\d+\s+R)#', $body, $m)) {
                $root = $m[1];
                break;
            }
        }
        $pages = [];
        $walk = function (?string $ref, int $depth) use (&$walk, &$pages) {
            if ($depth > 30 || $ref === null) return;
            $node = $this->resolve($ref);
            if ($node === null) return;
            if (preg_match('#/Type\s*/Pages\b#', $node) && preg_match('#/Kids\s*\[(.*?)\]#s', $node, $k)) {
                preg_match_all('/\d+\s+\d+\s+R/', $k[1], $kids);
                foreach ($kids[0] as $kid) $walk($kid, $depth + 1);
            } elseif (preg_match('#/Type\s*/Page\b#', $node)) {
                $pages[] = $node;
            }
        };
        $walk($root, 0);
        return $pages;
    }

    private function pageContents(string $page): array
    {
        $streams = [];
        if (preg_match('#/Contents\s*\[(.*?)\]#s', $page, $m)) {
            preg_match_all('/\d+\s+\d+\s+R/', $m[1], $refs);
            $refs = $refs[0];
        } elseif (preg_match('#/Contents\s+(\d+\s+\d+\s+R)#', $page, $m)) {
            $refs = [$m[1]];
        } else {
            $refs = [];
        }
        foreach ($refs as $r) {
            $o = $this->resolve($r);
            $s = $o !== null ? $this->streamOf($o) : null;
            if ($s !== null) $streams[] = $s;
        }
        return $streams;
    }

    /** Font resource name => ['map' => [code => utf8], 'bytes' => 1|2] */
    private function pageFonts(string $page): array
    {
        $res = null;
        if (preg_match('#/Resources\s+(\d+\s+\d+\s+R)#', $page, $m)) {
            $res = $this->resolve($m[1]);
        } elseif (preg_match('#/Resources\s*(<<.*)#s', $page, $m)) {
            $res = $m[1];
        }
        if ($res === null) return [];
        $fontDict = null;
        if (preg_match('#/Font\s+(\d+\s+\d+\s+R)#', $res, $m)) {
            $fontDict = $this->resolve($m[1]);
        } elseif (preg_match('#/Font\s*<<(.*?)>>#s', $res, $m)) {
            $fontDict = $m[1];
        }
        if ($fontDict === null) return [];
        $fonts = [];
        if (preg_match_all('#/([A-Za-z0-9_.+\-]+)\s+(\d+\s+\d+\s+R)#', $fontDict, $fm, PREG_SET_ORDER)) {
            foreach ($fm as $f) {
                $font = $this->resolve($f[2]) ?? '';
                $map = [];
                $bytes = preg_match('#/Encoding\s*/Identity-H#', $font) || preg_match('#/Subtype\s*/Type0#', $font) ? 2 : 1;
                if (preg_match('#/ToUnicode\s+(\d+\s+\d+\s+R)#', $font, $tu)) {
                    $cm = $this->resolve($tu[1]);
                    $cmap = $cm !== null ? $this->streamOf($cm) : null;
                    if ($cmap !== null) {
                        [$map, $cbytes] = $this->parseCMap($cmap);
                        if ($cbytes) $bytes = $cbytes;
                    }
                }
                $base = preg_match('#/BaseFont\s*/([^\s/\[\]()<>]+)#', $font, $bf) ? preg_replace('/^[A-Z]{6}\+/', '', $bf[1]) : $f[1];
                $fonts[$f[1]] = ['map' => $map, 'bytes' => $bytes, 'base' => $base];
            }
        }
        return $fonts;
    }

    private function parseCMap(string $cmap): array
    {
        $map = [];
        $bytes = 0;
        if (preg_match('/begincodespacerange\s*<([0-9A-Fa-f]+)>/', $cmap, $cs)) {
            $bytes = (int) (strlen($cs[1]) / 2);
        }
        if (preg_match_all('/beginbfchar(.*?)endbfchar/s', $cmap, $blocks)) {
            foreach ($blocks[1] as $b) {
                if (preg_match_all('/<([0-9A-Fa-f]+)>\s*<([0-9A-Fa-f]+)>/', $b, $pairs, PREG_SET_ORDER)) {
                    foreach ($pairs as $p) $map[hexdec($p[1])] = $this->utf16hex($p[2]);
                }
            }
        }
        if (preg_match_all('/beginbfrange(.*?)endbfrange/s', $cmap, $blocks)) {
            foreach ($blocks[1] as $b) {
                if (preg_match_all('/<([0-9A-Fa-f]+)>\s*<([0-9A-Fa-f]+)>\s*(<[0-9A-Fa-f]+>|\[[^\]]*\])/', $b, $rs, PREG_SET_ORDER)) {
                    foreach ($rs as $r) {
                        $lo = hexdec($r[1]);
                        $hi = min(hexdec($r[2]), $lo + 65535);
                        if ($r[3][0] === '[') {
                            preg_match_all('/<([0-9A-Fa-f]+)>/', $r[3], $items);
                            foreach ($items[1] as $i => $h) $map[$lo + $i] = $this->utf16hex($h);
                        } else {
                            $base = hexdec(trim($r[3], '<>'));
                            for ($c = $lo; $c <= $hi; $c++) $map[$c] = $this->codepoint($base + $c - $lo);
                        }
                    }
                }
            }
        }
        return [$map, $bytes];
    }

    private function utf16hex(string $hex): string
    {
        $bin = @hex2bin(strlen($hex) % 2 ? '0' . $hex : $hex);
        return $bin === false ? '' : (string) mb_convert_encoding($bin, 'UTF-8', 'UTF-16BE');
    }

    private function codepoint(int $cp): string
    {
        return $cp > 0 && $cp < 0x110000 ? mb_chr($cp, 'UTF-8') : '';
    }

    private function decodeString(string $bin, ?array $font): string
    {
        if ($font && $font['map']) {
            $out = '';
            $step = $font['bytes'] ?: 1;
            for ($i = 0; $i + $step <= strlen($bin); $i += $step) {
                $code = $step === 2 ? (ord($bin[$i]) << 8) | ord($bin[$i + 1]) : ord($bin[$i]);
                $out .= $font['map'][$code] ?? ($step === 1 ? $this->latin($bin[$i]) : '');
            }
            return $out;
        }
        if ($font && $font['bytes'] === 2) {
            return '';   // CID font without a ToUnicode map: not recoverable
        }
        $out = '';
        for ($i = 0; $i < strlen($bin); $i++) $out .= $this->latin($bin[$i]);
        return $out;
    }

    private function latin(string $ch): string
    {
        $o = ord($ch);
        if ($o < 32) return '';
        return $o < 128 ? $ch : (string) mb_convert_encoding($ch, 'UTF-8', 'Windows-1252');
    }

    /** Interpret text-showing operators of a content stream. */
    private function parseContent(string $s, array $fonts): string
    {
        $out = '';
        $font = null;
        $len = strlen($s);
        $operands = [];
        $i = 0;
        $lastY = null;
        $fontSize = 0.0;
        $tmScale = 1.0;
        $ctm = 1.0;
        $stack = [];
        $count = function (string $txt) use (&$font, &$fontSize, &$tmScale, &$ctm) {
            $n = mb_strlen(preg_replace('/\s+/u', '', $txt));
            if ($n === 0) return;
            $name = $font['base'] ?? 'unknown';
            $this->fontChars[$name] = ($this->fontChars[$name] ?? 0) + $n;
            $size = (string) (round(abs($fontSize * $tmScale * $ctm) * 2) / 2);
            $this->sizeChars[$size] = ($this->sizeChars[$size] ?? 0) + $n;
        };
        $scale = fn(array $ops) => count($ops) >= 4 ? sqrt(abs(((float) ($ops[0][1] ?? 1)) * ((float) ($ops[3][1] ?? 1)) - ((float) ($ops[1][1] ?? 0)) * ((float) ($ops[2][1] ?? 0)))) : 1.0;
        while ($i < $len) {
            $c = $s[$i];
            if ($c === '(') {
                [$str, $i] = $this->readLiteral($s, $i);
                $operands[] = ['s', $str];
                continue;
            }
            if ($c === '<' && ($s[$i + 1] ?? '') !== '<') {
                $e = strpos($s, '>', $i);
                if ($e === false) break;
                $hex = preg_replace('/[^0-9A-Fa-f]/', '', substr($s, $i + 1, $e - $i - 1));
                $operands[] = ['s', (string) @hex2bin(strlen($hex) % 2 ? $hex . '0' : $hex)];
                $i = $e + 1;
                continue;
            }
            if ($c === '[') { $operands[] = ['['];  $i++; continue; }
            if ($c === ']') { $operands[] = [']'];  $i++; continue; }
            if ($c === '/') {
                preg_match('#/([^\s/\[\]()<>{}%]+)#A', $s, $m, 0, $i);
                $operands[] = ['n', $m[1] ?? ''];
                $i += strlen($m[0] ?? '/');
                continue;
            }
            if ($c === '%') { $e = strpos($s, "\n", $i); $i = $e === false ? $len : $e; continue; }
            if (ctype_space($c)) { $i++; continue; }
            if (preg_match('/[-+.\d]+/A', $s, $m, 0, $i)) {
                $operands[] = ['v', (float) $m[0]];
                $i += strlen($m[0]);
                continue;
            }
            if (preg_match('/[A-Za-z\'"*]+/A', $s, $m, 0, $i)) {
                $op = $m[0];
                $i += strlen($op);
                switch ($op) {
                    case 'Tf':
                        foreach ($operands as $o) {
                            if ($o[0] === 'n') $font = $fonts[$o[1]] ?? null;
                            if ($o[0] === 'v') $fontSize = (float) $o[1];
                        }
                        break;
                    case 'q': $stack[] = $ctm; break;
                    case 'Q': $ctm = $stack ? array_pop($stack) : 1.0; break;
                    case 'cm': $ctm *= $scale($operands) ?: 1.0; break;
                    case 'BT': $tmScale = 1.0; break;
                    case 'Tj': case "'": case '"':
                        if ($op !== 'Tj') $out .= "\n";
                        foreach ($operands as $o) if ($o[0] === 's') { $t = $this->decodeString($o[1], $font); $out .= $t; $count($t); }
                        break;
                    case 'TJ':
                        foreach ($operands as $o) {
                            if ($o[0] === 's') { $t = $this->decodeString($o[1], $font); $out .= $t; $count($t); }
                            elseif ($o[0] === 'v' && $o[1] < -200) $out .= ' ';
                        }
                        break;
                    case 'Td': case 'TD':
                        $y = $operands[1][1] ?? 0;
                        if (abs((float) $y) > 0.1) $out .= "\x01" . round(abs((float) $y), 1) . "\x01";
                        elseif (($operands[0][1] ?? 0) > 1) $out .= ' ';
                        break;
                    case 'Tm':
                        $tmScale = $scale($operands) ?: 1.0;
                        $y = (float) ($operands[5][1] ?? 0);
                        if ($lastY !== null && abs($y - $lastY) > 0.1) $out .= "\x01" . round(abs($y - $lastY), 1) . "\x01";
                        $lastY = $y;
                        break;
                    case 'T*': $out .= "\n"; break;
                    case 'ET': $out .= ' '; break;
                    case 'BI':   // inline image: skip to EI
                        $e = strpos($s, 'EI', $i);
                        $i = $e === false ? $len : $e + 2;
                        break;
                }
                $operands = [];
                continue;
            }
            $i++;
        }
        // Line moves: a gap clearly larger than the usual line spacing starts a new paragraph
        preg_match_all('/\x01([\d.]+)\x01/', $out, $gm);
        $gaps = array_map('floatval', $gm[1]);
        sort($gaps);
        $typical = $gaps ? $gaps[intdiv(count($gaps), 2)] : 0;
        $out = preg_replace_callback('/\x01([\d.]+)\x01/', fn($m) => ((float) $m[1] > $typical * 1.35 + 0.5) ? "\n\n" : "\n", $out);
        return preg_replace('/[ ]{2,}/', ' ', $out);
    }

    private function readLiteral(string $s, int $i): array
    {
        $depth = 0;
        $out = '';
        $len = strlen($s);
        for ($i++; $i < $len; $i++) {
            $c = $s[$i];
            if ($c === '\\') {
                $n = $s[++$i] ?? '';
                $map = ['n' => "\n", 'r' => "\r", 't' => "\t", 'b' => "\x08", 'f' => "\f", '(' => '(', ')' => ')', '\\' => '\\'];
                if (isset($map[$n])) { $out .= $map[$n]; }
                elseif (ctype_digit($n)) {
                    $oct = $n;
                    while (strlen($oct) < 3 && ctype_digit($s[$i + 1] ?? 'x')) $oct .= $s[++$i];
                    $out .= chr(octdec($oct) & 0xFF);
                } elseif ($n === "\r" || $n === "\n") {
                    if ($n === "\r" && ($s[$i + 1] ?? '') === "\n") $i++;
                }
                continue;
            }
            if ($c === '(') $depth++;
            if ($c === ')') {
                if ($depth === 0) return [$out, $i + 1];
                $depth--;
            }
            $out .= $c;
        }
        return [$out, $len];
    }
}
