<?php
// Usage: php tests/Reports/insights.php
// Tests the summary tiles and charts that the PDF and Excel exports get from the rendered report table.

define('IN_TANGERINE365', 1);
class Lang { public static function t($k, $m = '', $a = [], $b = false, $d = '') { return $d !== '' ? $d : $k; } }
require_once __DIR__ . '/../../appLms/admin/modules/report/report_insights.php';

$fail = 0;
$check = function ($ok, $msg) use (&$fail) { if (!$ok) { $fail++; echo "FAIL: $msg\n"; } };

$table = function (array $rows, $head = ['Name', 'Score', 'Status'], $extra = '') {
    $h = '<table class="table-view"><thead><tr><th>' . implode('</th><th>', $head) . '</th></tr></thead><tbody>';
    foreach ($rows as $r) {
        $h .= '<tr><td>' . implode('</td><td>', $r) . '</td></tr>';
    }

    return $h . '</tbody>' . $extra . '</table>';
};
$tileOf = function ($result, $label) {
    foreach ($result['tiles'] as $t) {
        if (strpos($t[0], $label) === 0) { return $t; }
    }

    return null;
};

// ---- placeholder cells ---------------------------------------------------------------------------------------------
$r = ReportInsights::fromHtml($table([['A', '45%', 'Done'], ['B', '-', 'Done'], ['C', '55%', 'Open'], ['D', '', 'Open']]));
$t = $tileOf($r, 'Score');
$check($t !== null && $t[1] === '50%', 'a Score column with "-" and blank cells still gets its average (50%)');
$check($t !== null && strpos($t[2], 'min 45') !== false && strpos($t[2], 'max 55') !== false, 'with the right min and max');
$r = ReportInsights::fromHtml($table([['A', '10', 'x'], ['B', 'N/A', 'x'], ['C', 'n.d.', 'x'], ['D', '–', 'x'], ['E', '30', 'x']]));
$t = $tileOf($r, 'Score');
$check($t !== null && $t[1] === '20', 'N/A, n.d. and a dash all count as "no value"');
$r = ReportInsights::fromHtml($table([['A', '-', 'x'], ['B', '-', 'x'], ['C', '-', 'x']]));
$check($tileOf($r, 'Score') === null, 'a column of only "-" has no average');
$r = ReportInsights::fromHtml($table([['A', 'Done', 'x'], ['B', 'Done', 'x'], ['C', 'Open', 'x'], ['D', '-', 'x'], ['E', '-', 'x']], ['Name', 'Status', 'Other']));
$chart = null;
foreach ($r['charts'] as $c) { if ($c['title'] === 'Status') { $chart = $c; } }
$check($chart !== null && $chart['labels'] === ['Done', 'Open'] && $chart['values'] === [2, 1], 'a "-" is not counted as a category in a chart');

// ---- ordinary numbers --------------------------------------------------------------------------------------------------------
$r = ReportInsights::fromHtml($table([['A', '1,234', 'x'], ['B', '2,500.5', 'x']]));
$t = $tileOf($r, 'Score');
$check($t !== null && $t[1] === '1867.3', 'thousands separators are read (1,234 and 2,500.5)');
$r = ReportInsights::fromHtml($table([['A', '0', 'x'], ['B', '0', 'x'], ['C', '0', 'x']]));
$check($tileOf($r, 'Score') !== null && $tileOf($r, 'Score')[1] === '0', 'a column of zeros averages to 0 without errors');
$r = ReportInsights::fromHtml($table([['A', '-5', 'x'], ['B', '5', 'x']]));
$check($tileOf($r, 'Score')[1] === '0', 'negative numbers are read');

// ---- tables that should give no summary -------------------------------------------------------------------------------------------
$check(ReportInsights::fromHtml($table([])) === null, 'no rows: no summary');
$check(ReportInsights::fromHtml($table([['A', '1', 'x']])) === null, 'one row: no summary');
$check(ReportInsights::fromHtml('<p>no table</p>') === null, 'no table: no summary');
$check(ReportInsights::fromHtml('') === null, 'empty html: no summary');
$grouped = '<table><thead><tr><th colspan="2">Group</th><th>X</th></tr></thead><tbody><tr><td>a</td><td>1</td><td>2</td></tr><tr><td>b</td><td>3</td><td>4</td></tr></tbody></table>';
$check(ReportInsights::fromHtml($grouped) === null, 'only a grouped (colspan) header: the columns cannot be named, so no summary');
$twoRows = '<table><thead><tr><th colspan="2">Users</th><th>Score</th></tr><tr><th>Name</th><th>Status</th><th></th></tr></thead>'
    . '<tbody><tr><td>a</td><td>Done</td><td>10</td></tr><tr><td>b</td><td>Open</td><td>30</td></tr><tr><td>c</td><td>Done</td><td>20</td></tr></tbody></table>';
$r = ReportInsights::fromHtml($twoRows);
$t = $r ? $tileOf($r, 'Score') : null;
$check($r !== null && $r['rows'] === 3, 'a group row over a named row: the named row is the header');
$check($t !== null && $t[1] === '20', 'a column named only in the group row keeps that name (Score average 20)');
$repeated = '<table><thead><tr><th></th><th colspan="2">Enrolled</th><th colspan="2">Completed</th></tr><tr><th>Course</th><th>Num.</th><th>Perc.</th><th>Num.</th><th>Perc.</th></tr></thead>'
    . '<tbody><tr><td>a</td><td>1</td><td>10%</td><td>2</td><td>50%</td></tr><tr><td>b</td><td>3</td><td>30%</td><td>4</td><td>70%</td></tr></tbody></table>';
$r = ReportInsights::fromHtml($repeated);
$check($r !== null && $tileOf($r, 'Completed - Perc.') !== null && $tileOf($r, 'Enrolled - Perc.') !== null, 'a name repeated under several groups takes its group name');

// ---- the footer is not data ------------------------------------------------------------------------------------------------------------
$r = ReportInsights::fromHtml($table([['A', '10', 'x'], ['B', '20', 'x']], ['Name', 'Score', 'Status'], '<tfoot><tr><td>Total</td><td>9999</td><td></td></tr></tfoot>'));
$check($r !== null && $r['rows'] === 2 && $tileOf($r, 'Score')[1] === '15', 'a total row in the footer is not counted as data');

// ---- text in the cells -------------------------------------------------------------------------------------------------------------------
$r = ReportInsights::fromHtml($table([['<b>A</b>', '1', '<script>alert(1)</script>'], ['B', '2', '<script>alert(1)</script>']]));
$labels = [];
foreach ($r['charts'] as $c) { $labels = array_merge($labels, $c['labels']); }
$check($r !== null && !empty($labels) && !preg_match('/[<>]/', implode('', $labels)) && !preg_match('/[<>]/', json_encode($r['tiles'])), 'markup in a cell never reaches a chart label or a tile as markup');

echo $fail ? "$fail failure(s)\n" : "all report insights checks passed\n";
exit($fail ? 1 : 0);
