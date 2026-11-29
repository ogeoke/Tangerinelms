<?php

/*
 * Tangerine365 - The E-Learning Suite
 *
 * A real Excel workbook (.xlsx) from the HTML tables of a report, with PHP's zip and DOM only.
 * Excel opens an HTML table saved as .xls with a "format and extension don't match" warning; this does not.
 */

defined('IN_TANGERINE365') or exit('Direct access is forbidden.');

/**
 * One sheet holding every table of the HTML, one under the other: header cells bold, group headers merged
 * and in the brand colour (taken from the inline style the report printer gives them), numbers as numbers.
 */
function report_html_to_xlsx(string $html, string $sheetName = 'Report'): string
{
    $doc = new DOMDocument();
    $prev = libxml_use_internal_errors(true);
    $doc->loadHTML('<?xml encoding="utf-8"?><html><body>' . $html . '</body></html>');
    libxml_clear_errors();
    libxml_use_internal_errors($prev);
    $xp = new DOMXPath($doc);

    $rows = [];   // each: list of [col, text, style]
    $merges = [];
    $widths = [];
    $bars = [];   // column => rows holding a progress bar
    $colors = ['group' => 'CD373C', 'head' => 'F5D7D8'];
    $r = 0;
    $tables = $doc->getElementsByTagName('table');
    foreach ($tables as $t => $table) {
        if ($t > 0 && $r > 0) {
            ++$r; // a blank row between two tables
        }
        $caption = $table->getElementsByTagName('caption')->item(0);
        if ($caption && trim($caption->textContent) !== '') {
            $rows[$r++] = [[0, report_xlsx_text($caption->textContent), 'caption']];
        }
        foreach ($table->getElementsByTagName('tr') as $tr) {
            $c = 0;
            $cells = [];
            $inFoot = $tr->parentNode && strtolower($tr->parentNode->nodeName) === 'tfoot';
            foreach ($tr->childNodes as $cell) {
                $tag = strtolower($cell->nodeName);
                if ($tag !== 'td' && $tag !== 'th') {
                    continue;
                }
                $span = max(1, (int) $cell->getAttribute('colspan'));
                $text = report_xlsx_text($cell->textContent);
                $bar = $tag === 'td' ? $xp->query('.//*[@role="progressbar"]', $cell)->item(0) : null;
                $css = strtolower($cell->getAttribute('style') . ' bgcolor:' . $cell->getAttribute('bgcolor'));
                if ($tag === 'th') {
                    $style = $span > 1 || strpos($css, 'color:#ffffff') !== false ? 'group' : 'head';
                    if (preg_match('/background:\s*#([0-9a-f]{6})/', $css, $m)) {
                        $colors[$style] = strtoupper($m[1]);
                    }
                } elseif (count($tables) > 1 && $t === 0 && !$table->getElementsByTagName('th')->length) {
                    $style = $r === 0 ? 'title' : 'muted'; // the report's name and date above the data
                } else {
                    $style = $inFoot ? 'foot' : 'body';
                }
                if ($bar) {
                    // the progress bar of the page: a percentage with an Excel data bar
                    $text = (string) (min(100, max(0, (float) $bar->getAttribute('aria-valuenow'))) / 100);
                    $style = 'bar';
                    $bars[$c][] = $r + 1;
                    $widths[$c] = max($widths[$c] ?? 8, 18);
                }
                $cells[] = [$c, $text, $style];
                if ($span > 1) {
                    $merges[] = report_xlsx_col($c) . ($r + 1) . ':' . report_xlsx_col($c + $span - 1) . ($r + 1);
                    for ($i = 1; $i < $span; ++$i) {
                        $cells[] = [$c + $i, '', $style]; // merged cells keep the border and fill
                    }
                } elseif ($style !== 'title' && $style !== 'muted') {
                    $widths[$c] = max($widths[$c] ?? 8, min(60, mb_strlen($text) + 2));
                }
                $c += $span;
            }
            if ($cells) {
                $rows[$r++] = $cells;
            }
        }
    }

    $styleIds = ['body' => 1, 'head' => 2, 'group' => 3, 'foot' => 4, 'title' => 5, 'muted' => 6, 'caption' => 7, 'pct' => 8, 'bar' => 9];
    $sheet = '';
    foreach ($rows as $i => $cells) {
        $sheet .= '<row r="' . ($i + 1) . '">';
        foreach ($cells as [$c, $text, $style]) {
            $ref = report_xlsx_col($c) . ($i + 1);
            $s = $styleIds[$style];
            // a number stays a number unless it is a code with leading zeros ("001")
            if ($style === 'bar') {
                $sheet .= '<c r="' . $ref . '" s="' . $s . '"><v>' . $text . '</v></c>';
                continue;
            }
            if ($style === 'body' || $style === 'foot') {
                // "66.67%" is the number 0.6667 shown as a percentage
                if (preg_match('/^(-?\d{1,12}(\.\d+)?)\s?%$/', $text, $pm)) {
                    $sheet .= '<c r="' . $ref . '" s="' . $styleIds['pct'] . '"><v>' . ((float) $pm[1] / 100) . '</v></c>';
                    continue;
                }
                if (preg_match('/^-?(0|[1-9]\d{0,14})(\.\d+)?$/', $text)) {
                    $sheet .= '<c r="' . $ref . '" s="' . $s . '"><v>' . $text . '</v></c>';
                    continue;
                }
            }
            $sheet .= '<c r="' . $ref . '" s="' . $s . '" t="inlineStr"><is><t xml:space="preserve">' . htmlspecialchars($text, ENT_XML1 | ENT_QUOTES, 'UTF-8') . '</t></is></c>';
        }
        $sheet .= '</row>';
    }
    ksort($widths);
    $cols = '';
    foreach ($widths as $c => $w) {
        $cols .= '<col min="' . ($c + 1) . '" max="' . ($c + 1) . '" width="' . $w . '" customWidth="1"/>';
    }

    $dataBars = '';
    $priority = 1;
    foreach ($bars as $c => $barRows) {
        $col = report_xlsx_col($c);
        $dataBars .= '<conditionalFormatting sqref="' . $col . min($barRows) . ':' . $col . max($barRows) . '"><cfRule type="dataBar" priority="' . $priority++ . '"><dataBar>'
            . '<cfvo type="num" val="0"/><cfvo type="num" val="1"/><color rgb="FF' . $colors['group'] . '"/></dataBar></cfRule></conditionalFormatting>';
    }

    $sheetXml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
        . ($cols ? '<cols>' . $cols . '</cols>' : '')
        . '<sheetData>' . $sheet . '</sheetData>'
        . ($merges ? '<mergeCells count="' . count($merges) . '">' . implode('', array_map(fn ($m) => '<mergeCell ref="' . $m . '"/>', $merges)) . '</mergeCells>' : '')
        . $dataBars
        . '</worksheet>';

    $border = '<border><left style="thin"><color rgb="FFC8D0CB"/></left><right style="thin"><color rgb="FFC8D0CB"/></right><top style="thin"><color rgb="FFC8D0CB"/></top><bottom style="thin"><color rgb="FFC8D0CB"/></bottom><diagonal/></border>';
    $stylesXml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
        . '<fonts count="5"><font><sz val="11"/><name val="Calibri"/></font><font><b/><sz val="11"/><name val="Calibri"/></font>'
        . '<font><b/><sz val="11"/><color rgb="FFFFFFFF"/><name val="Calibri"/></font><font><b/><sz val="14"/><color rgb="FF' . $colors['group'] . '"/><name val="Calibri"/></font>'
        . '<font><sz val="10"/><color rgb="FF6B7280"/><name val="Calibri"/></font></fonts>'
        . '<fills count="5"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill>'
        . '<fill><patternFill patternType="solid"><fgColor rgb="FF' . $colors['head'] . '"/></patternFill></fill>'
        . '<fill><patternFill patternType="solid"><fgColor rgb="FF' . $colors['group'] . '"/></patternFill></fill>'
        . '<fill><patternFill patternType="solid"><fgColor rgb="FFEEF2EF"/></patternFill></fill></fills>'
        . '<borders count="2"><border><left/><right/><top/><bottom/><diagonal/></border>' . $border . '</borders>'
        . '<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
        . '<cellXfs count="10">'
        . '<xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>'
        . '<xf numFmtId="0" fontId="0" fillId="0" borderId="1" xfId="0" applyBorder="1"><alignment vertical="top" wrapText="1"/></xf>'
        . '<xf numFmtId="0" fontId="1" fillId="2" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1"><alignment vertical="center" wrapText="1"/></xf>'
        . '<xf numFmtId="0" fontId="2" fillId="3" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="center" vertical="center"/></xf>'
        . '<xf numFmtId="0" fontId="1" fillId="4" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1"/>'
        . '<xf numFmtId="0" fontId="3" fillId="0" borderId="0" xfId="0" applyFont="1"/>'
        . '<xf numFmtId="0" fontId="4" fillId="0" borderId="0" xfId="0" applyFont="1"/>'
        . '<xf numFmtId="0" fontId="1" fillId="0" borderId="0" xfId="0" applyFont="1"/>'
        . '<xf numFmtId="10" fontId="0" fillId="0" borderId="1" xfId="0" applyNumberFormat="1" applyBorder="1"><alignment vertical="top"/></xf>'
        . '<xf numFmtId="9" fontId="0" fillId="0" borderId="1" xfId="0" applyNumberFormat="1" applyBorder="1"><alignment vertical="center"/></xf>'
        . '</cellXfs></styleSheet>';

    $sheetName = trim(preg_replace('/[\\\\\/?*\[\]:]+/', ' ', html_entity_decode($sheetName, ENT_QUOTES, 'UTF-8'))) ?: 'Report';
    $sheetName = mb_substr($sheetName, 0, 31);

    $files = [
        '[Content_Types].xml' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/>'
            . '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
            . '<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
            . '<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/></Types>',
        '_rels/.rels' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>',
        'xl/workbook.xml' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            . '<sheets><sheet name="' . htmlspecialchars($sheetName, ENT_XML1 | ENT_QUOTES, 'UTF-8') . '" sheetId="1" r:id="rId1"/></sheets></workbook>',
        'xl/_rels/workbook.xml.rels' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>'
            . '<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/></Relationships>',
        'xl/styles.xml' => $stylesXml,
        'xl/worksheets/sheet1.xml' => $sheetXml,
    ];

    $tmp = tempnam(sys_get_temp_dir(), 'xlsx');
    $zip = new ZipArchive();
    if ($zip->open($tmp, ZipArchive::OVERWRITE) !== true) {
        throw new RuntimeException('Cannot build the Excel file');
    }
    foreach ($files as $name => $content) {
        $zip->addFromString($name, $content);
    }
    $zip->close();
    $bytes = (string) file_get_contents($tmp);
    @unlink($tmp);

    return $bytes;
}

function report_xlsx_text($text): string
{
    // characters XML 1.0 does not allow would make Excel refuse the file
    $text = preg_replace('/[^\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}]/u', '', (string) $text);

    return trim(preg_replace('/\s+/u', ' ', (string) $text));
}

/** 0 => A, 25 => Z, 26 => AA */
function report_xlsx_col(int $i): string
{
    $s = '';
    for (++$i; $i > 0; $i = intdiv($i - 1, 26)) {
        $s = chr(65 + ($i - 1) % 26) . $s;
    }

    return $s;
}
