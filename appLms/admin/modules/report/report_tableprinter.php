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

class ReportTablePrinter
{
    public $type;
    public $buffer;
    public $rowCounter;
    public $overflow;

    protected function formatCsvValue($value)
    {
        if ($value === null) {
            $value = '';
        }

        if (is_bool($value)) {
            $value = $value ? '1' : '0';
        }

        if (is_array($value)) {
            $value = isset($value['value']) ? $value['value'] : '';
        }

        $value = (string) $value;
        $value = str_replace('"', '""', $value);

        return '"' . $value . '"';
    }

    public function __construct($type = _HTML, $overflow = false)
    {
        $this->type = $type;

        $buffer = '';
        switch ($type) {
            case _HTML:
            case _CSV:
            case _XLS:
            default: $buffer = ''; break;
        }

        $this->buffer = $buffer;
        $this->rowCounter = 0;
        $this->overflow = $overflow;

        $this->addReportHeader();
    }

    public function addBreak()
    {
        switch ($this->type) {
            case _HTML:
                $this->buffer .= '<br /><br />';
             break;

            case _CSV:
                $this->buffer .= _CSV_ENDLINE . _CSV_ENDLINE;
             break;

            case _XLS:
                $this->buffer .= '<br /><br />';
             break;

            default:   break;
        }
    }

    function getCssVarsWithDefaults($filePath, $defaults = []) {
    $vars = $defaults;

    if (!file_exists($filePath)) {
        return $vars;
    }

    $css = file_get_contents($filePath);
    preg_match_all('/--([a-zA-Z0-9_-]+)\s*:\s*([^;]+);/', $css, $matches, PREG_SET_ORDER);

    foreach ($matches as $match) {
        $name  = trim($match[1]);
        $value = trim($match[2]);

        // Validate
        if ($value !== '' && preg_match('/^(#([a-fA-F0-9]{3}|[a-fA-F0-9]{6})|(rgb|hsl)a?\([^)]*\)|[a-zA-Z]+)$/', $value)) {
            $vars[$name] = $value;
        }
    }

    return $vars;
}

public function rgbaToHex($rgba) {
    if (preg_match('/rgba?\((\d+),\s*(\d+),\s*(\d+)(?:,\s*[\d.]+)?\)/', $rgba, $m)) {
        $r = intval($m[1]);
        $g = intval($m[2]);
        $b = intval($m[3]);
        return sprintf("#%02x%02x%02x", $r, $g, $b);
    }
    return $rgba; // fallback if not rgba
}


    public function addReportHeader()
    {
        $lang = Tangerine365Language::createInstance('report', 'framework');
        $date = date('d/m/Y h:i:s');
        $temp = $lang->def('_CREATION_DATE');
        $content_html = '<b>' . $temp . '</b>: ' . $date;
        $content_csv = $temp . ': ' . $date;
        $logoImage = '';
         // Try to get main logo first
                $logoUrl = Layout::getAppLogo('main');

                // If main is missing/empty, try secondary
                if (!$logoUrl) {
                    $logoUrl = Layout::getAppLogo('secondary');
                }

                // If still empty, try favicon (tiny but better than nothing)
                if (!$logoUrl) {
                    $logoUrl = Layout::getAppLogo('favicon');
                }
                if ($logoUrl) {
                    // Remove /cron/ from the URL
                    $logoUrl = str_replace('/cron/', '/', $logoUrl);
                    $logoImage = '<img src="' . $logoUrl . '" alt="Company Logo" />';
                }
                $cssVars = '';
                if (class_exists('Layout') && method_exists('Layout', 'cssvariables')) {
                    $cssVars = Layout::cssvariables(false);
                }
        switch ($this->type) {
            // case _HTML :
            //         $head = '<head><meta http-equiv="content-type" content="text/html; charset=utf-8"></head>';
            //         $this->buffer .= $head . '<p id="report_info">' . $content_html . '</p><br />';

            //     break;
            case _HTML :
                if ($logoUrl) {
                   $logoImage = '<img src="' . $logoUrl . '" alt="Company Logo" />';
                }
                $head = '<head>
                    <meta http-equiv="content-type" content="text/html; charset=utf-8">
                    <style>
                    // :root {
                    // }
                    ' . $cssVars . '
                    body {
                        font-family: "Segoe UI", Arial, sans-serif;
                        font-size: 12px;
                        color: #333;
                        margin: 40px;
                        background: #fff;
                    }

                     /* Logo */
                    .report-logo {
                        text-align: center;
                        margin-bottom: 20px;
                    }
                    .report-logo img {
                        max-height: 60px;   /* scale nicely */
                        width: auto;
                    }

                    /* Report Title */
                    .report-title {
                        font-size: 22px;
                        font-weight: 600;
                        color: #000100;
                        text-align: center;
                        margin: 0;
                        text-transform: uppercase;
                        letter-spacing: 1px;
                    }

                    /* Sub info (creation date) */
                    #report_info {
                        font-size: 11px;
                        color: #888;
                        text-align: center;
                        margin: 5px 0 25px 0;
                    }

                    /* Table */
                    table.table-view {
                        border-collapse: collapse;
                        width: 100%;
                        margin: 20px 0;
                        font-size: 12px;
                        box-shadow: 0 2px 6px rgba(0,0,0,0.05);
                    }

                    table.table-view caption {
                        font-size: 16px;
                        font-weight: 600;
                        color: #001000;
                        text-align: center;
                        margin-bottom: 15px;
                    }

                    /* Header */
                    /* First header row */
                    table.table-view thead tr:first-child th {
                        background: var(--color-primary, hsl(100, 36%, 29%));
                        color: #fff;
                    }

                    /* Second header row */
                    table.table-view thead tr:nth-child(2) th {
    background: var(--color-primary-light, hsl(100, 36%, 29%, 0.2));
}

table.table-view thead tr:nth-child(2) th > div:empty {
    background: none;
}


                    // table.table-view thead tr:nth-child(2) th {
                    //     background: var(--color-primary-light, hsl(100, 36%, 29%, 0.2));
                    // }
                    table.table-view th {
                // background: var(--color-primary, linear-gradient(135deg, #34495e, #2c3e50));
                color: #010101;
                padding: 10px;
                text-align: center;   /* center headers */
                border: 1px solid #ddd;
                font-size: 12px;
            }

            /* Cells */
            table.table-view td {
                border: 1px solid #e1e1e1;
                padding: 8px 12px;
                font-size: 12px;
                vertical-align: top;
            }

            /* Row striping */
            table.table-view tr:nth-child(even) td {
                background-color: #f9f9f9;
            }

            /* Hover effect */
            table.table-view tr:hover td {
                background-color: #f1f7fd;
            }

            /* Footer (if used) */
            tfoot td {
                font-weight: bold;
                background: #f4f4f4;
            }
            </style>
        </head>';

        // Pretty header
        $this->buffer .= $head .
        '<div class="report-logo">
        '.$logoImage.'
</div><p id="report_info"><b>' . $temp . ':</b> ' . $date . '</p>';
    break;


            case _CSV:
                $this->buffer .= $content_csv . _CSV_ENDLINE . _CSV_ENDLINE;
             break;

            case _XLS:
                $head = '<head><meta http-equiv="content-type" content="text/html; charset=utf-8"></head>';
                $this->buffer .= $head . '<style>' .
                    'td, th { border:solid 1px black; } ' .
                    '</style><table><tr><td>' . $content_html . '</td></tr></table><br /><br />';
             break;

            default:   break;
        }
    }

    public function openTable($caption = '', $summary = '')
    {
        switch ($this->type) {
            case _HTML:
                if ($this->overflow) {
                    $this->buffer .= '<div style="overflow:auto; padding:1px;">';
                }
                $this->buffer .= '<div class="yui-dt">'
                    . '<table class="' . _REPORT_TABLE_STYLE . '" summary="' . $summary . '">';
                if ($caption != '') {
                    $this->buffer .= '<caption>' . $caption . '</caption>';
                }
             break;

            case _CSV:
                $this->buffer .= _CSV_ENDLINE . $caption . _CSV_ENDLINE;
             break;

            case _XLS:
                //$this->buffer .= '<table>';
                $this->buffer .= '<table summary="' . $summary . '">';
                if ($caption != '') {
                    $this->buffer .= '<caption>' . $caption . '</caption>';
                }
             break;

            default:   break;
        }
    }

    public function closeTable()
    {
        switch ($this->type) {
            case _HTML:
                $this->buffer .= '</table>'
                    . '</div>';
                if ($this->overflow) {
                    $this->buffer .= '</div>';
                }
             break;

            case _CSV:
             break;

            case _XLS:
                $this->buffer .= '</table>';
             break;

            default:   break;
        }
    }

    public function openHeader()
    {
        switch ($this->type) {
            case _HTML:
                $this->buffer .= '<thead>';
             break;

            case _CSV:
                $this->buffer .= '';
             break;

            case _XLS:
                $this->buffer .= '<thead>';
             break;

            default:   break;
        }
    }

    public function closeHeader()
    {
        switch ($this->type) {
            case _HTML:
                $this->buffer .= '</thead>';
             break;

            case _CSV:
             break;

            case _XLS:
                $this->buffer .= '</thead>';
             break;

            default:   break;
        }
    }

    //bufferize a table header
    public function addHeader(&$head)
    {
        switch ($this->type) {
            case _HTML:
                $this->buffer .= '<tr>';
                foreach ($head as $val) {
                    if (is_array($val)) {
                        $this->buffer .= '<th' . (isset($val['style']) ? ' class="' . $val['style'] . '"' : '')
                            . (isset($val['colspan']) ? ' colspan="' . $val['colspan'] . '"' : '')
                            //.(isset($val['rowspan']) ? ' rowspan="'.$val['rowspan'].'"' : '').
                            . '>'
                            . '<div class="yui-dt-liner">'
                            . $val['value']
                            . '</div>'
                            . '</th>';
                    } else {
                        $this->buffer .= '<th>'
                            . '<div class="yui-dt-liner">'
                            . $val
                            . '</div>'
                            . '</th>';
                    }
                }
                $this->buffer .= '</tr>';
             break;

            case _CSV:
                $temp = [];
                foreach ($head as $val) {
                    if (is_array($val)) {
                        $temp[] = $val['value'];
                        if (isset($val['colspan'])) {
                            for ($i = 1; $i < $val['colspan']; ++$i) {
                                $temp[] = '';
                            }
                        }
                    } else {
                        $temp[] = $val;
                    }
                }
                $this->buffer .= implode(_CSV_SEPARATOR, $temp) . _CSV_ENDLINE;
             break;

            case _XLS:
                $cssString = '';
                if (class_exists('Layout') && method_exists('Layout', 'cssvariables')) {
                    $cssString = Layout::cssvariables(false);
                }

                $matches = [];
                preg_match_all('/--([a-zA-Z0-9_-]+)\s*:\s*([^;]+);/', $cssString, $matches, PREG_SET_ORDER);

                $vars = [];
                foreach ($matches as $match) {
                    $vars[$match[1]] = trim($match[2]);
                }
                $primary = $this->rgbaToHex($vars['color-primary'] ?? 'rgba(74, 118, 74, 1)');
                $primaryLight = $this->rgbaToHex($vars['color-primary-light'] ?? 'rgba(164, 197, 164, 1)');
// echo json_encode($head);
                $this->buffer .= '<tr>';
                 $thIndex = 0;
                $total = count($head);
                foreach ($head as $val) {
                    if (is_array($val)) {
                        $this->buffer .= '<th colspan="' . $val['colspan'] .  '" bgcolor="' . $primary. '">' . $val['value'] . '</th>';
                    } else {
                        $this->buffer .= '<th bgcolor="' . $primaryLight .'">' . $val . '</th>';
                    }
                     $thIndex++;
                }
                 $this->buffer .= '</tr>';
             break;

            default:   break;
        }
    }

    //table body management

    public function openBody()
    {
        switch ($this->type) {
            case _HTML:
                $this->buffer .= '<tbody>';
             break;

            case _CSV:
             break;

            case _XLS:
                $this->buffer .= '<tbody>';
             break;

            default:   break;
        }
    }

    public function closeBody()
    {
        switch ($this->type) {
            case _HTML:
                $this->buffer .= '</tbody>';
             break;

            case _CSV:
             break;

            case _XLS:
                $this->buffer .= '</tbody>';
             break;

            default:   break;
        }
    }

    //bufferize a table row
    public function addLine(&$line)
    {
        switch ($this->type) {
            case _HTML:
                $this->buffer .= '<tr class="yui-dt-' . (++$this->rowCounter % 2 ? 'odd' : 'even') . '">';
                foreach ($line as $val) {
                    if (is_array($val)) {
                        $this->buffer .= '<td' . (isset($val['style']) ? ' class="' . $val['style'] . '"' : '') . '><div class="yui-dt-liner">' . (isset($val['value']) ? $val['value'] : '') . '</div></td>';
                    } else {
                        $this->buffer .= '<td><div class="yui-dt-liner">' . $val . '</div></td>';
                    }
                }
                $this->buffer .= '</tr>';
             break;

//            case _CSV:
//                $arr = [];
//                foreach ($line as $val) {
//                    $arr[] = (is_array($val) ? (isset($val['value']) ? $val['value'] : '') : $val);
//                }
//                $this->buffer .= implode(_CSV_SEPARATOR, $arr) . _CSV_ENDLINE;
//             break;

             case _CSV:
                 $arr = [];
                 foreach ($line as $val) {
                     $v = is_array($val) ? ($val['value'] ?? '') : $val;
                     $v = str_replace('"', '""', $v);
                     if (strpos($v, ',') !== false || strpos($v, '"') !== false || strpos($v, "\n") !== false) {
                         $v = '"' . $v . '"';
                     }
                     $arr[] = $v;
                 }
                 $this->buffer .= implode(_CSV_SEPARATOR, $arr) . _CSV_ENDLINE;
              break;


            case _XLS:
                $this->buffer .= '<tr class="row' . (++$this->rowCounter % 2 ? '' : '-col') . '">';
                foreach ($line as $val) {
                    if (is_array($val)) {
                        $this->buffer .= '<td>' . (isset($val['value']) ? $val['value'] : '') . '</td>';
                    } else {
                        $this->buffer .= '<td>' . $val . '</td>';
                    }
                }
                $this->buffer .= '</tr>';
             break;

            default:   break;
        }
    }

    //bufferize table foot
    public function setFoot(&$line)
    {
        switch ($this->type) {
            case _HTML:
                $this->buffer .= '<tfoot><tr>';
                foreach ($line as $val) {
                    if (is_array($val)) {
                        $this->buffer .= '<td colspan="' . $val['colspan'] . '"><div class="yui-dt-liner">' . $val['value'] . '</div></td>';
                    } else {
                        $this->buffer .= '<td><div class="yui-dt-liner">' . $val . '</div></td>';
                    }
                }
                $this->buffer .= '</tr></tfoot>';
             break;

//            case _CSV:
//                $temp = [];
//                foreach ($line as $val) {
//                    if (is_array($val)) {
//                        $temp[] = $val['value'];
//                        if (isset($val['colspan'])) {
//                            for ($i = 1; $i < $val['colspan']; ++$i) {
//                                $temp[] = '';
//                            }
//                        }
//                    } else {
//                        $temp[] = $val;
//                    }
//                }
//                $this->buffer .= implode(_CSV_SEPARATOR, $temp);
//             break;

             case _CSV:
                 $temp = [];
                 foreach ($line as $val) {
                     $v = is_array($val) ? ($val['value'] ?? '') : $val;
                     $v = str_replace('"', '""', $v);
                     if (strpos($v, ',') !== false || strpos($v, '"') !== false || strpos($v, "\n") !== false) {
                         $v = '"' . $v . '"';
                     }
                     $temp[] = $v;

                     if (is_array($val) && isset($val['colspan'])) {
                         for ($i = 1; $i < $val['colspan']; ++$i) {
                             $temp[] = '';
                         }
                     }
                 }
                 $this->buffer .= implode(_CSV_SEPARATOR, $temp);
              break;


            case _XLS:
                $this->buffer .= '<tfoot><tr>';
                foreach ($line as $val) {
                    if (is_array($val)) {
                        $this->buffer .= '<td colspan="' . $val['colspan'] . '">' . $val['value'] . '</td>';
                    } else {
                        $this->buffer .= '<td>' . $val . '</td>';
                    }
                }
                $this->buffer .= '</tr></tfoot>';
             break;

            default:   break;
        }
    }

    //return buffer content
    public function get()
    {
        return $this->buffer;
    }
}
