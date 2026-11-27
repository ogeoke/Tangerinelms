<?php

/*
 * Tangerine365 - The E-Learning Suite
 *
 * Copyright (c) 2013-2026 (Tangerine365)
 * https://www.tangerinelms.com
 * License https://www.gnu.org/licenses/old-licenses/gpl-2.0.txt
 *
 * based on FORMA - The E-Learning Suite, Copyright (c) 2013-2023 (Forma), https://www.formalms.org
 * from docebo 4.0.5 CE 2008-2012 (c) docebo
 * License https://www.gnu.org/licenses/old-licenses/gpl-2.0.txt
 */

defined('IN_TANGERINE365') or exit('Direct access is forbidden.');

define('_HTML', 'html');
define('_CSV', 'csv');
define('_XLS', 'xls');

define('_CSV_SEPARATOR', ',');
define('_CSV_ENDLINE', "\r\n");

define('_REPORT_TABLE_STYLE', 'table-view');

/**
 * Prints the tables of a report as HTML (page and file), CSV or XLS (an HTML table Excel opens).
 *
 * CSV holds data only: one header row per table, no group-header row, no HTML, cells safe to open in a spreadsheet.
 * HTML and XLS carry the report's name (self::$title), the creation date and the brand colours.
 */
class ReportTablePrinter
{
    /** the report's name, printed above the table of the HTML and XLS output */
    public static $title = '';

    /** on-screen preview only: the most body rows a table shows (0 = all). Files never set it. */
    public static $previewLimit = 0;

    public $type;
    public $buffer;
    public $rowCounter;
    public $overflow;
    protected $tables = 0;
    protected $pendingGroup = null;
    /** column => label of a group cell over that one column only, from every group row above the CSV header */
    protected $singleLabels = [];
    protected $pendingGroupHtml = null;
    protected $tableRows = 0;

    public function __construct($type = _HTML, $overflow = false)
    {
        $this->type = $type;
        $this->buffer = '';
        $this->rowCounter = 0;
        $this->overflow = $overflow;

        $this->addReportHeader();
    }

    /** a CSV cell: plain text, safe from spreadsheet formulas, quoted when it has to be */
    public static function csvCell($value): string
    {
        if (is_array($value)) {
            $value = $value['value'] ?? '';
        }
        if (is_bool($value)) {
            $value = $value ? '1' : '0';
        }
        // a progress bar is its percentage in a spreadsheet
        if (preg_match('/role="progressbar"[^>]*aria-valuenow="([\d.]+)"|aria-valuenow="([\d.]+)"[^>]*role="progressbar"/s', (string) $value, $m)) {
            return ($m[1] !== '' ? $m[1] : $m[2]) . '%';
        }
        $value = preg_replace('#<br\s*/?>#i', ' ', (string) $value);
        $value = html_entity_decode(strip_tags($value), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $value = trim(preg_replace('/\s+/u', ' ', $value));
        // a cell starting with = + @ (or - and not a number) would run as a formula in a spreadsheet
        if ($value !== '' && (strpbrk($value[0], '=+@') !== false || preg_match('/^-[^\d.\s]/', $value))) {
            $value = "'" . $value;
        }
        if (preg_match('/[",\r\n]/', $value)) {
            $value = '"' . str_replace('"', '""', $value) . '"';
        }

        return $value;
    }

    protected function csvLine(array $cells): string
    {
        return implode(_CSV_SEPARATOR, array_map([self::class, 'csvCell'], $cells)) . _CSV_ENDLINE;
    }

    /** a header row whose cells say how many columns they span groups the row below it: CSV leaves it out */
    protected static function isGroupRow(array $head): bool
    {
        foreach ($head as $val) {
            if (is_array($val) && isset($val['colspan'])) {
                return true;
            }
        }

        return false;
    }

    /** a group row as CSV cells, when a table has no other header row */
    protected static function expandGroup(array $head): array
    {
        $cells = [];
        foreach ($head as $val) {
            $span = is_array($val) ? (int) ($val['colspan'] ?? 1) : 1;
            for ($i = 0; $i < $span; ++$i) {
                $cells[] = $i === 0 ? $val : '';
            }
        }

        return $cells;
    }

    /**
     * CSV has no group row, so a column whose name repeats ("Completed" under each category)
     * takes the name of its group: "Health - Completed".
     */
    protected static function nameRepeatedColumns(array $head, $group): array
    {
        if (!$group) {
            return $head;
        }
        $plain = fn ($v) => trim(html_entity_decode(strip_tags((string) (is_array($v) ? ($v['value'] ?? '') : $v)), ENT_QUOTES, 'UTF-8'));
        $groups = [];
        foreach ($group as $g) {
            for ($i = 0, $n = max(0, (int) (is_array($g) ? ($g['colspan'] ?? 1) : 1)); $i < $n; ++$i) {
                $groups[] = $plain($g);
            }
        }
        $counts = array_count_values(array_map($plain, $head));
        foreach (array_values($head) as $i => $cell) {
            $name = $plain($cell);
            if ($counts[$name] > 1 && ($groups[$i] ?? '') !== '') {
                $head[array_keys($head)[$i]] = $groups[$i] . ' - ' . $name;
            }
        }

        return $head;
    }

    /** a CSV table with only group rows still gets a header */
    protected function flushCsvGroup()
    {
        if ($this->type === _CSV && $this->pendingGroup !== null) {
            $this->buffer .= $this->csvLine(self::expandGroup($this->pendingGroup));
        }
        $this->pendingGroup = null;
        $this->singleLabels = [];
    }

    /**
     * A column labelled only in a group row (one cell spanning that one column, blank in the rows below) keeps its
     * label in the CSV, which has no group rows.
     */
    protected function rememberSingleLabels(array $group)
    {
        $col = 0;
        foreach ($group as $val) {
            $span = is_array($val) ? max(1, (int) ($val['colspan'] ?? 1)) : 1;
            $label = is_array($val) ? ($val['value'] ?? '') : $val;
            if ($span === 1 && trim(strip_tags((string) $label)) !== '') {
                $this->singleLabels[$col] = $label;
            }
            $col += $span;
        }
    }

    protected function fillBlankLabels(array $head): array
    {
        foreach (array_keys($head) as $i => $key) {
            $val = $head[$key];
            $label = is_array($val) ? ($val['value'] ?? '') : $val;
            if (trim(strip_tags((string) $label)) === '' && isset($this->singleLabels[$i])) {
                $head[$key] = $this->singleLabels[$i];
            }
        }

        return $head;
    }

    /** the brand colours as hex, for Excel which knows no CSS variables */
    protected static function brandColors(): array
    {
        $vars = [];
        if (class_exists('Layout') && method_exists('Layout', 'cssvariables')) {
            preg_match_all('/--([a-zA-Z0-9_-]+)\s*:\s*([^;]+);/', (string) Layout::cssvariables(false), $m, PREG_SET_ORDER);
            foreach ($m as $match) {
                $vars[$match[1]] = trim($match[2]);
            }
        }

        return [
            self::toHex($vars['color-primary'] ?? '', '#cd373c'),
            self::toHex($vars['color-primary-lighter'] ?? '', '#f5d7d8'),
        ];
    }

    protected static function toHex($color, $default): string
    {
        $color = trim((string) $color);
        if (preg_match('/^#[0-9a-f]{3}([0-9a-f]{3})?$/i', $color)) {
            return $color;
        }
        if (preg_match('/rgba?\((\d+),\s*(\d+),\s*(\d+)/', $color, $m)) {
            return sprintf('#%02x%02x%02x', $m[1], $m[2], $m[3]);
        }
        if (preg_match('/hsla?\(\s*([\d.]+)\s*,\s*([\d.]+)%\s*,\s*([\d.]+)%/', $color, $m)) {
            [$h, $sat, $l] = [fmod((float) $m[1], 360) / 60, $m[2] / 100, $m[3] / 100];
            $c = (1 - abs(2 * $l - 1)) * $sat;
            $x = $c * (1 - abs(fmod($h, 2) - 1));
            $rgb = [[$c, $x, 0], [$x, $c, 0], [0, $c, $x], [0, $x, $c], [$x, 0, $c], [$c, 0, $x]][min(5, (int) $h)];
            $mm = $l - $c / 2;

            return vsprintf('#%02x%02x%02x', array_map(fn ($v) => (int) round(($v + $mm) * 255), $rgb));
        }

        return $default;
    }

    public function addBreak()
    {
        switch ($this->type) {
            case _CSV:
                $this->buffer .= _CSV_ENDLINE;
                break;
            case _HTML:
            case _XLS:
                $this->buffer .= '<br />';
                break;
        }
    }

    public function addReportHeader()
    {
        $lang = Tangerine365Language::createInstance('report', 'framework');
        $date = date('d/m/Y H:i');
        $dateLabel = $lang->def('_CREATION_DATE');
        $title = htmlspecialchars((string) self::$title, ENT_QUOTES, 'UTF-8');

        switch ($this->type) {
            case _HTML:
                $logoUrl = Layout::getAppLogo('main') ?: Layout::getAppLogo('secondary');
                $logo = $logoUrl ? '<img src="' . str_replace('/cron/', '/', $logoUrl) . '" alt="" />' : '';
                $cssVars = (class_exists('Layout') && method_exists('Layout', 'cssvariables')) ? Layout::cssvariables(false) : '';
                $cssVars = preg_replace('/--[\w-]+:\s*;/', '', (string) $cssVars); // an unset colour falls back to the theme's
                $this->buffer .= '<meta charset="utf-8" /><style>' . $cssVars . '
.rpt-doc-head, .rpt-scroll { font-family: "Segoe UI", Inter, Arial, sans-serif; color: #1f2a24; }
.rpt-doc-head { display: flex; align-items: center; justify-content: space-between; gap: 16px; margin: 0 0 18px; padding-bottom: 14px; border-bottom: 2px solid var(--color-primary, #cd373c); }
.rpt-doc-head img { max-height: 46px; width: auto; }
.rpt-doc-head h1 { margin: 0; font-size: 20px; font-weight: 700; }
.rpt-doc-head p { margin: 2px 0 0; color: #6b7280; font-size: 12px; }
.rpt-scroll { overflow-x: auto; }
table.table-view { border-collapse: collapse; width: 100%; margin: 0 0 24px; font-size: 13px; background: #fff; }
table.table-view caption { caption-side: top; padding: 10px 0; text-align: left; font-size: 15px; font-weight: 600; color: #1f2a24; }
table.table-view th { padding: 9px 12px; border: 1px solid #e3e8e5; background: var(--color-primary-lighter, #f5d7d8); color: #1f2a24; font-weight: 600; text-align: left; white-space: nowrap; }
table.table-view tr.rpt-group th { background: var(--color-primary, #cd373c); color: #fff; text-align: center; }
table.table-view td { padding: 8px 12px; border: 1px solid #edf0ee; vertical-align: top; }
table.table-view tbody tr:nth-child(even) td { background: #f8faf9; }
table.table-view tbody tr:hover td { background: #f1f6f2; }
table.table-view tfoot td { background: #eef2ef; font-weight: 700; }
table.table-view td img { max-height: 18px; }
table.table-view .progress { height: 10px; min-width: 140px; margin: 4px 0; overflow: hidden; border-radius: 5px; background: #e9ecea; }
table.table-view .progress-bar { height: 100%; border-radius: 5px; background: var(--color-primary, #cd373c); }
table.table-view .progress-bar-success { background: #12b76a !important; }
table.table-view .progress-bar-warning { background: #f79009 !important; }
table.table-view .progress-bar-danger { background: #d92d20 !important; }
table.table-view .sr-only { position: absolute; width: 1px; height: 1px; overflow: hidden; clip: rect(0 0 0 0); }
</style><div class="rpt-doc-head">' . ($title !== '' ? '<div><h1>' . $title . '</h1>' : '<div>') . '<p>' . $dateLabel . ': ' . $date . '</p></div>' . $logo . '</div>';
                break;

            case _CSV:
                // data only: the date is in the file name
                break;

            case _XLS:
                [$primary] = self::brandColors();
                $this->buffer .= '<meta http-equiv="content-type" content="text/html; charset=utf-8" />'
                    . '<style>td, th { border: .5pt solid #c8d0cb; padding: 4px 8px; vertical-align: top; } th { font-weight: bold; text-align: left; } caption { font-weight: bold; text-align: left; }</style>'
                    . '<table>'
                    . ($title !== '' ? '<tr><td style="border:none; font-size:14pt; font-weight:bold; color:' . $primary . '">' . $title . '</td></tr>' : '')
                    . '<tr><td style="border:none; color:#6b7280">' . $dateLabel . ': ' . $date . '</td></tr></table><br />';
                break;
        }
    }

    public function openTable($caption = '', $summary = '')
    {
        ++$this->tables;
        switch ($this->type) {
            case _HTML:
                $this->buffer .= '<div class="rpt-scroll"><table class="' . _REPORT_TABLE_STYLE . '" summary="' . htmlspecialchars((string) $summary, ENT_QUOTES, 'UTF-8') . '">';
                if ($caption != '') {
                    $this->buffer .= '<caption>' . $caption . '</caption>';
                }
                break;

            case _CSV:
                // the first table starts at the header row; a later one after a blank line and its caption
                if ($this->tables > 1 || $this->buffer !== '') {
                    $this->buffer .= _CSV_ENDLINE . ($caption != '' ? $this->csvLine([$caption]) : '');
                }
                break;

            case _XLS:
                $this->buffer .= '<table summary="' . htmlspecialchars((string) $summary, ENT_QUOTES, 'UTF-8') . '">';
                if ($caption != '') {
                    $this->buffer .= '<caption>' . $caption . '</caption>';
                }
                break;
        }
    }

    public function closeTable()
    {
        switch ($this->type) {
            case _HTML:
                $this->buffer .= '</table></div>';
                if (self::$previewLimit > 0 && $this->tableRows > self::$previewLimit) {
                    $this->buffer .= '<p class="rr-preview-note" data-shown="' . self::$previewLimit . '" data-total="' . $this->tableRows . '">'
                        . 'Showing the first ' . number_format(self::$previewLimit) . ' of ' . number_format($this->tableRows) . ' rows. '
                        . 'Download the Excel or CSV file for the full report.</p>';
                }
                $this->tableRows = 0;
                break;
            case _XLS:
                $this->buffer .= '</table>';
                break;
        }
    }

    public function openHeader()
    {
        if ($this->type === _HTML || $this->type === _XLS) {
            $this->buffer .= '<thead>';
        }
    }

    public function closeHeader()
    {
        $this->flushCsvGroup();
        $this->flushHeaderGroup();
        if ($this->type === _HTML || $this->type === _XLS) {
            $this->buffer .= '</thead>';
        }
    }

    //bufferize a table header
    public function addHeader(&$head)
    {
        $group = self::isGroupRow($head);
        if ($this->type === _CSV) {
            if ($group) {
                $this->pendingGroup = $head;
                $this->rememberSingleLabels($head);
            } else {
                $this->buffer .= $this->csvLine(self::nameRepeatedColumns($this->fillBlankLabels($head), $this->pendingGroup));
                $this->pendingGroup = null;
                $this->singleLabels = [];
            }

            return;
        }
        if ($this->type !== _HTML && $this->type !== _XLS) {
            return;
        }
        if ($group) {
            // held back until the row below says how many columns there are: a group row covers them all
            $this->flushHeaderGroup();
            $this->pendingGroupHtml = $head;

            return;
        }
        $this->flushHeaderGroup(self::span($head));
        $this->buffer .= $this->headerRow($head, false);
    }

    /** how many columns a header row covers */
    protected static function span(array $head): int
    {
        $n = 0;
        foreach ($head as $val) {
            $n += is_array($val) && isset($val['colspan']) ? max(0, (int) $val['colspan']) : 1;
        }

        return $n;
    }

    /** prints the held group row, with an empty group cell over the columns it does not cover (an email tick box, say) */
    protected function flushHeaderGroup($width = 0)
    {
        if ($this->pendingGroupHtml === null) {
            return;
        }
        $head = $this->pendingGroupHtml;
        $this->pendingGroupHtml = null;
        $missing = $width - self::span($head);
        if ($missing > 0) {
            $head[] = ['colspan' => $missing, 'value' => ''];
        }
        $this->buffer .= $this->headerRow($head, true);
    }

    protected function headerRow(array $head, bool $group): string
    {
        if ($this->type === _XLS) {
            [$primary, $light] = self::brandColors();
        }
        $out = $this->type === _HTML ? '<tr' . ($group ? ' class="rpt-group"' : '') . '>' : '<tr>';
        foreach ($head as $val) {
            if (is_array($val) && isset($val['colspan']) && (int) $val['colspan'] < 1) {
                continue; // a group with no column under it
            }
            $span = is_array($val) && isset($val['colspan']) ? ' colspan="' . (int) $val['colspan'] . '"' : '';
            $text = is_array($val) ? ($val['value'] ?? '') : $val;
            if ($this->type === _HTML) {
                $out .= '<th' . (is_array($val) && isset($val['style']) ? ' class="' . $val['style'] . '"' : '') . $span
                    . '><div class="yui-dt-liner">' . $text . '</div></th>';
            } else {
                $out .= $group
                    ? '<th' . $span . ' style="background:' . $primary . '; color:#ffffff; text-align:center">' . $text . '</th>'
                    : '<th' . $span . ' style="background:' . $light . '">' . $text . '</th>';
            }
        }

        return $out . '</tr>';
    }

    //table body management

    public function openBody()
    {
        $this->flushHeaderGroup();
        if ($this->type === _HTML || $this->type === _XLS) {
            $this->buffer .= '<tbody>';
        }
    }

    public function closeBody()
    {
        if ($this->type === _HTML || $this->type === _XLS) {
            $this->buffer .= '</tbody>';
        }
    }

    //bufferize a table row
    public function addLine(&$line)
    {
        $this->flushHeaderGroup();
        ++$this->tableRows;
        if ($this->type === _HTML && self::$previewLimit > 0 && $this->tableRows > self::$previewLimit) {
            return; // counted, not drawn
        }
        switch ($this->type) {
            case _HTML:
                $this->buffer .= '<tr class="yui-dt-' . (++$this->rowCounter % 2 ? 'odd' : 'even') . '">';
                foreach ($line as $val) {
                    if (is_array($val)) {
                        $this->buffer .= '<td' . (isset($val['style']) ? ' class="' . $val['style'] . '"' : '') . '><div class="yui-dt-liner">' . ($val['value'] ?? '') . '</div></td>';
                    } else {
                        $this->buffer .= '<td><div class="yui-dt-liner">' . $val . '</div></td>';
                    }
                }
                $this->buffer .= '</tr>';
                break;

            case _CSV:
                $this->flushCsvGroup();
                $this->buffer .= $this->csvLine($line);
                break;

            case _XLS:
                ++$this->rowCounter;
                $this->buffer .= '<tr>';
                foreach ($line as $val) {
                    $this->buffer .= '<td>' . (is_array($val) ? ($val['value'] ?? '') : $val) . '</td>';
                }
                $this->buffer .= '</tr>';
                break;
        }
    }

    //bufferize table foot
    public function setFoot(&$line)
    {
        // a totals row whose first cell is blank says what it is
        $first = array_key_first($line);
        if ($first !== null && !is_array($line[$first]) && trim((string) $line[$first]) === '') {
            $line[$first] = 'Total';
        }
        switch ($this->type) {
            case _HTML:
            case _XLS:
                $this->buffer .= '<tfoot><tr>';
                foreach ($line as $val) {
                    if (is_array($val)) {
                        $this->buffer .= '<td' . (isset($val['colspan']) ? ' colspan="' . (int) $val['colspan'] . '"' : '') . ($this->type === _XLS ? ' style="font-weight:bold"' : '') . '>' . ($val['value'] ?? '') . '</td>';
                    } else {
                        $this->buffer .= '<td' . ($this->type === _XLS ? ' style="font-weight:bold"' : '') . '>' . $val . '</td>';
                    }
                }
                $this->buffer .= '</tr></tfoot>';
                break;

            case _CSV:
                $cells = [];
                foreach ($line as $val) {
                    $cells[] = $val;
                    for ($i = 1; is_array($val) && $i < (int) ($val['colspan'] ?? 1); ++$i) {
                        $cells[] = '';
                    }
                }
                $this->buffer .= $this->csvLine($cells);
                break;
        }
    }

    //return buffer content
    public function get()
    {
        return $this->buffer;
    }
}
