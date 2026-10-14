<?php
// Usage (DB_* set): php run_admin_insights.php out/admin_<driver>.json
require __DIR__ . '/harness.php';

use Plugin\AdminInsights\Report\Reports;
use Plugin\AdminInsights\Scope\AdminScope;

wipe();
$W = ['m' => world('m', null), 'a' => world('a', 1), 'b' => world('b', 2)];
// context: which site the signed-in administrator is on
$contexts = [
    'main site' => [null, 'm'],
    'tenant 1' => [1, 'a'],
    'tenant 2' => [2, 'b'],
];
$GODLEVEL = ADMIN_GROUP_GODADMIN;
$ADMLEVEL = ADMIN_GROUP_ADMIN;

function run_report(string $report, array $params): array
{
    return (new Reports(new AdminScope()))->run($report, $params + ['days' => 0, 'course' => 0, 'period' => 'this_month'], TODAY, 500);
}
function learners_in(array $res): array
{
    $out = [];
    foreach ($res['rows'] as $row) {
        $out[] = $row[0];
    }
    sort($out);

    return $out;
}
function same($a, $b): bool
{
    return json_encode($a) === json_encode($b);
}
/** a row set as sorted "learner|course|x" lines, so order does not matter */
function lines(array $res, array $cols): array
{
    $out = array_map(function ($r) use ($cols) {
        return implode('|', array_map(function ($c) use ($r) { return $r[$c]; }, $cols));
    }, $res['rows']);
    sort($out);

    return $out;
}

foreach ($contexts as $label => [$tenant, $p]) {
    $w = $W[$p];
    $other = array_values(array_diff(array_keys($W), [$p]));
    $L = fn(string $k) => "L$k";
    // display names as the reports print them: "Pl1 Tester (pl1)", course "Course p-c1 (p-c1)"
    $lrn = fn(string $u) => ucfirst("$p$u") . " Tester ($p$u)";
    $crs = fn(string $c) => "Course $p-$c ($p-$c)";

    foreach (['god' => [$w['god'], $GODLEVEL], 'limited admin' => [$w['adm'], $ADMLEVEL]] as $who => [$idst, $level]) {
        $isGod = $who === 'god';
        $area = "$label / $who";
        set_tenant($tenant);
        set_user($idst, $level);

        // ---- every report runs (no SQL error) and shows nothing from another site
        $cases = [
            ['overdue', ['days' => 0]], ['due_soon', ['days' => 14]], ['not_started', ['days' => 30]], ['expiring', ['days' => 14]], ['inactive', ['days' => 60]],
            ['never_logged_in', []], ['completions', ['period' => 'this_month']], ['enrolments', ['period' => 'this_month']], ['completion_rate', []],
        ];
        $got = [];
        foreach ($cases as [$report, $params]) {
            check($area, "report $report", function () use ($report, $params, $other, &$got) {
                $res = run_report($report, $params);
                $got[$report] = $res;
                $text = json_encode($res['rows']);
                foreach ($other as $q) {
                    if (preg_match('/\(' . $q . '(god|adm|l\d|R|peer\d)\)/', $text) || strpos($text, "Course $q-") !== false) {
                        return "shows data of site '$q'";
                    }
                }

                return true;
            });
        }

        // ---- hand counts
        check($area, 'overdue = hand count', function () use ($got, $isGod, $lrn, $crs) {
            $want = ["{$lrn('l1')}|{$crs('c1')}|2026-10-01|13", "{$lrn('l1')}|{$crs('c2')}|2026-09-20|24", "{$lrn('l2')}|{$crs('c2')}|2026-09-20|24", "{$lrn('l1')}|{$crs('c5')}|2026-09-11|33"];
            if ($isGod) {
                $want[] = "{$lrn('l3')}|{$crs('c1')}|2026-09-01|43";
                $want[] = "{$lrn('l1')}|{$crs('c3')}|2026-09-01|43";
            }
            sort($want);
            $have = lines($got['overdue'], [0, 1, 2, 3]);

            return same($have, $want) ? true : 'have ' . json_encode($have) . ' want ' . json_encode($want);
        });
        check($area, 'due_soon = hand count', function () use ($got, $lrn, $crs) {
            $have = lines($got['due_soon'], [0, 1, 2, 3]);
            $want = ["{$lrn('l2')}|{$crs('c5')}|2026-10-20|6"];

            return same($have, $want) ? true : 'have ' . json_encode($have);
        });
        check($area, 'not_started = hand count', function () use ($got, $isGod, $lrn, $crs, $p) {
            $want = ["{$lrn('l2')}|{$crs('c1')}|2026-08-01 00:00:00|74"];
            $want = array_map(fn($x) => str_replace(' 00:00:00', '', $x), $want);
            if ($isGod) {
                $want[] = ucfirst($p) . "R Tester ({$p}R)|" . "Course $p-rB ($p-rB)|2026-09-01|43";
            }
            sort($want);
            $have = array_map(fn($x) => str_replace(' 00:00:00', '', $x), lines($got['not_started'], [0, 1, 2, 3]));

            return same($have, $want) ? true : 'have ' . json_encode($have) . ' want ' . json_encode($want);
        });
        check($area, 'expiring = hand count', function () use ($got, $lrn, $crs) {
            $have = lines($got['expiring'], [0, 1, 2, 3]);
            $want = ["{$lrn('l5')}|{$crs('c1')}|2026-10-20|6"];

            return same($have, $want) ? true : 'have ' . json_encode($have);
        });
        check($area, 'inactive = hand count', function () use ($got, $isGod, $lrn) {
            $want = [$lrn('l1') . '|2026-06-01|135'];
            if ($isGod) {
                $want[] = $lrn('l3') . '|2026-01-01|286';
            }
            sort($want);
            $have = lines($got['inactive'], [0, 1, 2]);

            return same($have, $want) ? true : 'have ' . json_encode($have) . ' want ' . json_encode($want);
        });
        check($area, 'never_logged_in = hand count (guest account left out)', function () use ($got, $isGod, $lrn) {
            $want = [$lrn('l5')];
            if ($isGod) {
                $want[] = $lrn('l6');
            }
            sort($want);
            $have = lines($got['never_logged_in'], [0]);

            return same($have, $want) ? true : 'have ' . json_encode($have) . ' want ' . json_encode($want);
        });
        check($area, 'completions = hand count', function () use ($got, $isGod, $crs) {
            $want = [$crs('c1') . '|1'];
            if ($isGod) {
                $want[] = $crs('c3') . '|1';
            }
            sort($want);
            $have = lines($got['completions'], [0, 1]);

            return same($have, $want) ? true : 'have ' . json_encode($have) . ' want ' . json_encode($want);
        });
        check($area, 'enrolments = hand count', function () use ($got, $isGod, $crs) {
            $want = [$crs('c1') . '|1'];
            if ($isGod) {
                $want[] = $crs('c3') . '|1';
            }
            sort($want);
            $have = lines($got['enrolments'], [0, 1]);

            return same($have, $want) ? true : 'have ' . json_encode($have) . ' want ' . json_encode($want);
        });
        check($area, 'completion_rate = hand count', function () use ($got, $isGod, $crs, $p) {
            $want = [$crs('c1') . '|' . ($isGod ? 4 : 3) . '|1', $crs('c2') . '|2|0', $crs('c5') . '|2|0'];
            if ($isGod) {
                $want[] = $crs('c3') . '|2|1';
                $want[] = "Course $p-rh ($p-rh)|4|0";
                $want[] = "Course $p-rB ($p-rB)|1|0";
                $want[] = "Course $p-rPeer ($p-rPeer)|3|3";
            }
            sort($want);
            $have = lines($got['completion_rate'], [0, 1, 2]);

            return same($have, $want) ? true : 'have ' . json_encode($have) . ' want ' . json_encode($want);
        });

        // ---- scope itself
        check($area, 'course list = administrator\'s courses', function () use ($w, $isGod) {
            $ids = array_column((new AdminScope())->courseList(), 'id');
            sort($ids);
            if ($isGod) {
                return true; // the god administrator's list is checked by the reports above
            }
            $want = [$w['c1'], $w['c2'], $w['c5']];
            sort($want);

            return same($ids, $want) ? true : 'have ' . json_encode($ids) . ' want ' . json_encode($want);
        });
    }
}
// an administrator with no learners and no courses assigned sees nothing, and nothing fails
set_tenant(null);
$zero = mkuser('zeroadm', null);
set_user($zero, ADMIN_GROUP_ADMIN);
foreach (['overdue', 'due_soon', 'not_started', 'expiring', 'inactive', 'never_logged_in', 'completions', 'enrolments', 'completion_rate'] as $report) {
    check('administrator with nothing assigned', "report $report", function () use ($report) {
        $res = run_report($report, ['days' => 1, 'period' => 'this_year']);

        return $res['rows'] === [] ? true : 'shows ' . count($res['rows']) . ' rows';
    });
}
// a failed query is really caught by this harness (negative control)
check('harness control', 'a bad query is reported as SQLERR', function () {
    sql_query('SELECT nothing FROM no_such_table_xyz');

    return true;
});
$last = array_pop($GLOBALS['results']);
$GLOBALS['results'][] = ['area' => 'harness control', 'name' => 'a bad query is reported as SQLERR', 'status' => $last['status'] === 'SQLERR' ? 'ok' : 'WRONG', 'detail' => $last['status'] === 'SQLERR' ? '' : 'a failed query was not noticed'];
finish(__DIR__ . '/out/admin_' . getDatabaseDriver() . '.json');
