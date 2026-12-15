<?php
/**
 * Minimal DOCX writer (ZipArchive) for the writing assistant's edited copy.
 * Paragraphs starting with "#" become headings; "- " become bullet-style lines.
 */
class DocxWriter
{
    public static function build(array $paragraphs, string $title, string $note): string
    {
        if (!class_exists('ZipArchive')) {
            throw new AIException('The PHP zip extension is required to create DOCX files.', 500);
        }
        $x = fn(string $s) => htmlspecialchars(preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', '', $s), ENT_XML1 | ENT_QUOTES, 'UTF-8');
        $p = fn(string $text, string $style = '', bool $italic = false) => '<w:p>' . ($style ? '<w:pPr><w:pStyle w:val="' . $style . '"/></w:pPr>' : '')
            . '<w:r>' . ($italic ? '<w:rPr><w:i/><w:color w:val="778096"/></w:rPr>' : '') . '<w:t xml:space="preserve">' . $x($text) . '</w:t></w:r></w:p>';
        $body = $p($title, 'Title') . $p($note, '', true);
        $cell = fn(string $text, bool $head = false, string $fill = '') => '<w:tc><w:tcPr>' . ($fill ? '<w:shd w:val="clear" w:color="auto" w:fill="' . $fill . '"/>' : '') . '</w:tcPr>'
            . implode('', array_map(fn($line) => '<w:p><w:pPr><w:spacing w:after="40"/></w:pPr><w:r><w:rPr>' . ($head ? '<w:b/><w:color w:val="FFFFFF"/>' : '') . '<w:sz w:val="19"/></w:rPr><w:t xml:space="preserve">' . $x($line) . '</w:t></w:r></w:p>', explode("\n", $text) ?: [''])) . '</w:tc>';
        foreach ($paragraphs as $para) {
            if (is_array($para) && isset($para['table'])) {
                // ['table' => [[cells…], …], 'header' => true] – first row styled as a header
                $border = '<w:top w:val="single" w:sz="4" w:color="C9CEDB"/><w:left w:val="single" w:sz="4" w:color="C9CEDB"/><w:bottom w:val="single" w:sz="4" w:color="C9CEDB"/><w:right w:val="single" w:sz="4" w:color="C9CEDB"/><w:insideH w:val="single" w:sz="4" w:color="C9CEDB"/><w:insideV w:val="single" w:sz="4" w:color="C9CEDB"/>';
                $body .= '<w:tbl><w:tblPr><w:tblW w:w="5000" w:type="pct"/><w:tblBorders>' . $border . '</w:tblBorders><w:tblCellMar><w:left w:w="80" w:type="dxa"/><w:right w:w="80" w:type="dxa"/></w:tblCellMar></w:tblPr>';
                foreach ($para['table'] as $i => $row) {
                    $head = $i === 0 && !empty($para['header']);
                    $body .= '<w:tr>' . implode('', array_map(fn($c) => $cell((string) $c, $head, $head ? '111F49' : ''), $row)) . '</w:tr>';
                }
                $body .= '</w:tbl>' . $p('');
                continue;
            }
            if (preg_match('/^(#{1,4})\s+(.*)$/u', $para, $m)) {
                $body .= $p($m[2], 'Heading' . max(1, min(3, strlen($m[1]) - 1)));
            } else {
                $body .= $p($para);
            }
        }
        $doc = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><w:document xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"><w:body>'
            . $body . '<w:sectPr><w:pgSz w:w="12240" w:h="15840"/><w:pgMar w:top="1440" w:right="1440" w:bottom="1440" w:left="1440" w:header="720" w:footer="720" w:gutter="0"/></w:sectPr></w:body></w:document>';
        $styles = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><w:styles xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main">'
            . '<w:docDefaults><w:rPrDefault><w:rPr><w:rFonts w:ascii="Calibri" w:hAnsi="Calibri" w:cs="Calibri"/><w:sz w:val="22"/></w:rPr></w:rPrDefault><w:pPrDefault><w:pPr><w:spacing w:after="160" w:line="276" w:lineRule="auto"/></w:pPr></w:pPrDefault></w:docDefaults>'
            . '<w:style w:type="paragraph" w:default="1" w:styleId="Normal"><w:name w:val="Normal"/></w:style>'
            . '<w:style w:type="paragraph" w:styleId="Title"><w:name w:val="Title"/><w:basedOn w:val="Normal"/><w:rPr><w:b/><w:sz w:val="36"/><w:color w:val="0B1738"/></w:rPr></w:style>'
            . '<w:style w:type="paragraph" w:styleId="Heading1"><w:name w:val="heading 1"/><w:basedOn w:val="Normal"/><w:pPr><w:keepNext/><w:spacing w:before="240"/><w:outlineLvl w:val="0"/></w:pPr><w:rPr><w:b/><w:sz w:val="30"/><w:color w:val="111F49"/></w:rPr></w:style>'
            . '<w:style w:type="paragraph" w:styleId="Heading2"><w:name w:val="heading 2"/><w:basedOn w:val="Normal"/><w:pPr><w:keepNext/><w:spacing w:before="200"/><w:outlineLvl w:val="1"/></w:pPr><w:rPr><w:b/><w:sz w:val="26"/><w:color w:val="7955D9"/></w:rPr></w:style>'
            . '<w:style w:type="paragraph" w:styleId="Heading3"><w:name w:val="heading 3"/><w:basedOn w:val="Normal"/><w:pPr><w:keepNext/><w:outlineLvl w:val="2"/></w:pPr><w:rPr><w:b/><w:sz w:val="23"/></w:rPr></w:style>'
            . '</w:styles>';
        $tmp = tempnam(sys_get_temp_dir(), 'imfdocx');
        $zip = new ZipArchive();
        $zip->open($tmp, ZipArchive::OVERWRITE);
        $zip->addFromString('[Content_Types].xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/word/document.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.document.main+xml"/><Override PartName="/word/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.styles+xml"/></Types>');
        $zip->addFromString('_rels/.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="word/document.xml"/></Relationships>');
        $zip->addFromString('word/_rels/document.xml.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/></Relationships>');
        $zip->addFromString('word/document.xml', $doc);
        $zip->addFromString('word/styles.xml', $styles);
        $zip->close();
        $data = (string) file_get_contents($tmp);
        @unlink($tmp);
        return $data;
    }
}
