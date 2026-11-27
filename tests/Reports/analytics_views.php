<?php
// Usage: php tests/Reports/analytics_views.php
// Renders the three analytics pages with stand-in data (no database, no browser) and checks that nothing from a learner,
// a course or a CV reaches the page unescaped, that the chart data is valid JSON, and that no PHP notice is raised.

define('IN_TANGERINE365', 1);
define('_CUS_BEGIN', 1);
define('_CUS_END', 2);
$lmsStub = sys_get_temp_dir() . '/rpt_lms_' . getmypid();
@mkdir($lmsStub . '/lib', 0777, true);
file_put_contents($lmsStub . '/lib/lib.subscribe.php', '<?php');
define('_lms_', $lmsStub);
date_default_timezone_set('Europe/London');

class Lang { public static function t($key, $module = '', $a = [], $b = false, $default = '') { return strtr($default !== '' ? $default : $key, $a); } }
class Util { public static $scripts = []; public static function get_js($js) { self::$scripts[] = $js; } }
file_put_contents($lmsStub . '/get.php', '<?php namespace Tangerine365\lib; class Get { public static function rel_path($what) { return ".."; } }');
require_once $lmsStub . '/get.php';

require_once __DIR__ . '/../../appLms/lib/lib.compliance.php';
require_once __DIR__ . '/../../appLms/lib/lib.analytics.php';

set_error_handler(function ($no, $str, $file, $line) { throw new ErrorException("$str ($file:$line)", 0, $no, $file, $line); });

$fail = 0;
$check = function ($ok, $msg) use (&$fail) { if (!$ok) { $fail++; echo "FAIL: $msg\n"; } };
$render = function ($view, array $vars) {
    extract($vars);
    ob_start();
    try {
        include __DIR__ . '/../../appLms/admin/views/analytics/' . $view . '.php';
    } finally {
        $html = ob_get_clean();
    }

    return $html;
};
/** the chart data of the page: the JSON between "var charts = " and ";" */
$chartJson = function ($html) {
    return preg_match('/var charts = (.*?);\n/s', $html, $m) ? json_decode($m[1], true) : null;
};
$evil = '<script>alert(1)</script>';
$evil2 = '"><img src=x onerror=alert(2)>';
$periods = [30 => 'Last 30 days', 90 => 'Last 90 days'];
$filter = ['days' => 90, 'idOrg' => 0, 'idCourse' => 0];
$departments = [5 => 'Sales ' . $evil];

// ---- engagement ------------------------------------------------------------------------------------------
$html = $render('engagement', [
    'filter' => $filter, 'periods' => $periods, 'departments' => $departments, 'inactive_days' => 30,
    'data' => ['from' => '2026-07-11', 'to' => '2026-10-08', 'summary' => ['active' => 7, 'inactive' => 3, 'never' => 2, 'avg_hours' => 1.5],
        'logins' => ['d7' => 4, 'd30' => 3, 'd90' => 2, 'older' => 1, 'never' => 2],
        'weeks' => ['2026-10-05' => 3, '2026-10-12' => 4], 'weekdays' => [1, 2, 3, 4, 5, 6, 7], 'hours' => array_fill(0, 24, 1)],
    'idle' => [['idUser' => 1, 'userid' => $evil, 'name' => $evil2, 'courses' => 2, 'max_days_overdue' => 40, 'last_activity' => null, 'idle_days' => null],
        ['idUser' => 2, 'userid' => 'b', 'name' => '', 'courses' => 1, 'max_days_overdue' => 3, 'last_activity' => '2026-08-01', 'idle_days' => 68]],
    'idle_total' => 2,
]);
$check(strpos($html, $evil) === false && strpos($html, $evil2) === false, 'engagement: user names are escaped');
$check(strpos($html, 'Sales &lt;script&gt;') !== false, 'engagement: the department name is escaped');
$check(substr_count($html, '<script>') === 1, 'engagement: only the chart script is a script');
$charts = $chartJson($html);
$check(is_array($charts) && count($charts) === 4 && $charts[0]['datasets'][0]['data'] === [4, 3, 2, 1, 2], 'engagement: four charts with valid JSON, logins in order');
$check(strpos($html, 'Never') !== false && strpos($html, 'Never logged in') !== false, 'engagement: a learner who never learned shows "Never"');
$check(Util::$scripts !== [] && strpos(Util::$scripts[0], 'chart.js-master/Chart.min.js') !== false, 'engagement: Chart.js is loaded');
$check(substr_count($html, '<canvas') === 4, 'engagement: a canvas for each chart');

// ---- engagement with nothing -----------------------------------------------------------------------------
$html = $render('engagement', [
    'filter' => $filter, 'periods' => $periods, 'departments' => [], 'inactive_days' => 30,
    'data' => ['from' => '2026-07-11', 'to' => '2026-10-08', 'summary' => ['active' => 0, 'inactive' => 0, 'never' => 0, 'avg_hours' => 0],
        'logins' => ['d7' => 0, 'd30' => 0, 'd90' => 0, 'older' => 0, 'never' => 0], 'weeks' => ['2026-10-05' => 0], 'weekdays' => array_fill(0, 7, 0), 'hours' => array_fill(0, 24, 0)],
    'idle' => [], 'idle_total' => 0,
]);
$check(strpos($html, '<canvas') === false && strpos($html, 'Nothing to show') !== false && strpos($html, 'No overdue learner has gone quiet') !== false, 'engagement: empty data shows messages, no empty charts');

// ---- effectiveness ---------------------------------------------------------------------------------------
$course = function ($name, $over = []) {
    return $over + ['idCourse' => 1, 'name' => $name, 'enrolled' => 10, 'started' => 8, 'completed' => 3, 'start_rate' => 80.0, 'completion_rate' => 30.0,
        'avg_days' => 12.5, 'avg_score' => null, 'test_pass_rate' => 66.7, 'attempts' => 9, 'attempts_per_learner' => 1.5, 'certificates' => 2];
};
$rows = [$course($evil), $course('Small', ['enrolled' => 2, 'started' => 1, 'completed' => 0, 'completion_rate' => 0.0, 'attempts' => 0, 'test_pass_rate' => null, 'avg_days' => null])];
$html = $render('effectiveness', [
    'filter' => $filter + [], 'periods' => $periods, 'departments' => $departments, 'course_options' => [7 => $evil2], 'min_enrolled' => 5,
    'data' => ['from' => '2026-07-11', 'to' => '2026-10-08', 'courses' => $rows, 'funnel' => AnalyticsMath::funnel($rows)],
    'courses' => $rows, 'courses_total' => 2, 'lowest' => AnalyticsMath::lowestCompletion($rows),
]);
$check(strpos($html, $evil) === false && strpos($html, $evil2) === false, 'effectiveness: course names are escaped');
$charts = $chartJson($html);
$check(is_array($charts) && count($charts) === 2 && $charts[0]['datasets'][0]['data'] === [12, 9, 3] && $charts[1]['labels'] === [$evil], 'effectiveness: funnel and lowest completion data; a hostile name survives as plain JSON data');
$check(strpos($html, '<script>alert') === false && strpos($html, '</script><script>alert') === false && substr_count($html, '</script>') === 1, 'effectiveness: the JSON cannot close the script tag');
$check(strpos($html, 'bg-danger') !== false, 'effectiveness: a course below 50% (with enough enrolments) is marked');
$check(substr_count($html, 'bg-danger') === 1, 'effectiveness: a small course is not marked');

// ---- skills ----------------------------------------------------------------------------------------------
$skills = AnalyticsMath::skillsGap([
    ['skill_name' => $evil, 'skill_level' => $evil2, 'want' => 1, 'n' => 3],
    ['skill_name' => 'Negotiation', 'skill_level' => 'advanced', 'want' => 1, 'n' => 2],
    ['skill_name' => 'Excel', 'skill_level' => 'advanced', 'want' => 0, 'n' => 2],
], [1 => 'Excel basics']);
$html = $render('skills', [
    'filter' => $filter, 'departments' => $departments, 'available' => true,
    'data' => ['learners' => 5, 'skills' => $skills, 'catalogue' => 1], 'skills' => $skills,
]);
$check(strpos($html, $evil) === false && strpos($html, $evil2) === false, 'skills: skill names and levels from a CV are escaped');
$charts = $chartJson($html);
$check(is_array($charts) && count($charts) === 1 && count($charts[0]['datasets']) === 2 && count($charts[0]['labels']) === 2, 'skills: the chart shows the wanted skills (2) against their courses');
$check(strpos($html, 'No course') !== false, 'skills: a wanted skill without a course is flagged');
$check(strpos($html, 'Learners who want to develop it') !== false && strpos($html, 'name="days"') === false, 'skills: no period filter on this page');

$html = $render('skills', ['filter' => $filter, 'departments' => [], 'available' => false, 'data' => ['learners' => 0, 'skills' => [], 'catalogue' => 0], 'skills' => []]);
$check(strpos($html, 'not available yet') !== false && strpos($html, '<canvas') === false && strpos($html, '<table') === false, 'skills: a friendly message when the skills table is missing');

echo $fail ? "$fail failure(s)\n" : "all analytics view checks passed\n";
exit($fail ? 1 : 0);
