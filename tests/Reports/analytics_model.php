<?php
// Usage: php tests/Reports/analytics_model.php
// Runs AnalyticsAlms against a fake database layer: no real SQL runs, but it checks that the model asks the right
// questions (per engine, within the admin scope) and turns the canned answers into the right figures.

define('IN_TANGERINE365', 1);
define('_CUS_SUBSCRIBED', 0);
define('_CUS_BEGIN', 1);
define('_CUS_END', 2);
define('CST_AVAILABLE', 1);
define('CST_EFFECTIVE', 2);
date_default_timezone_set('Europe/London');

// a copy of the real files under stand-in folders, so the model finds _lms_ and _adm_ like the LMS does
$root = sys_get_temp_dir() . '/rpt_model_' . getmypid();
$real = __DIR__ . '/../../appLms';
foreach (['admin/models/AnalyticsAlms.php', 'lib/lib.compliance.php', 'lib/lib.analytics.php', 'lib/lib.reportstats.php'] as $file) {
    @mkdir(dirname("$root/lms/$file"), 0777, true);
    copy("$real/$file", "$root/lms/$file");
}
file_put_contents("$root/lms/lib/lib.subscribe.php", '<?php');
@mkdir("$root/adm/models", 0777, true);
file_put_contents("$root/adm/models/DashboardAdm.php", '<?php class DashboardAdm { function getUsersFilter() { return $GLOBALS["usersFilter"]; } function getCoursesFilter() { return $GLOBALS["coursesFilter"]; } }');
define('_lms_', "$root/lms");
define('_adm_', "$root/adm");

class Model { public function __construct() {} }
class Lang { public static function t($key, $module = '', $a = [], $b = false, $default = '') { return $default !== '' ? $default : $key; } public static function get() { return 'english'; } }

$GLOBALS['mssql'] = false;
$GLOBALS['usersFilter'] = false;
$GLOBALS['coursesFilter'] = false;
$GLOBALS['skillsTable'] = true;
$GLOBALS['queries'] = [];
$GLOBALS['answers'] = [];
function isMssql() { return $GLOBALS['mssql']; }
function getTenantQuery($table, $prefix = '') { return ''; }
function sql_column_exists($table, $column) { return $table === 'core_user_skill' ? $GLOBALS['skillsTable'] : true; }
function sql_query($query)
{
    $GLOBALS['queries'][] = $query;
    foreach ($GLOBALS['answers'] as $pattern => $rows) {
        if (strpos($query, $pattern) !== false) {
            return new ArrayIterator($rows);
        }
    }

    return new ArrayIterator([]);
}
function sql_fetch_row($res) { $row = $res->current(); $res->next(); return $row === null ? null : array_values($row); }
function sql_fetch_assoc($res) { $row = $res->current(); $res->next(); return $row === null ? null : $row; }

require_once _lms_ . '/admin/models/AnalyticsAlms.php';

$fail = 0;
$check = function ($ok, $msg) use (&$fail) { if (!$ok) { $fail++; echo "FAIL: $msg\n"; } };
$asked = function ($needle) { return count(array_filter($GLOBALS['queries'], function ($q) use ($needle) { return strpos($q, $needle) !== false; })); };
$reset = function ($mssql = false, $users = false) {
    $GLOBALS['mssql'] = $mssql;
    $GLOBALS['usersFilter'] = $users;
    $GLOBALS['queries'] = [];
};
$today = strtotime('today');
$ago = function ($days) use ($today) { return date('Y-m-d', strtotime("-$days days", $today)); };

$GLOBALS['answers'] = [
    'CAST(u.lastenter AS DATE)' => [[$ago(2), 5], [$ago(20), 3], [$ago(60), 2], [$ago(200), 4], [null, 6], ['0000-00-00', 1]],
    'GROUP BY CAST(enterTime AS DATE)' => [[$ago(1), 4], [$ago(2), 6]],
    'GROUP BY HOUR(enterTime)' => [[9, 3], [14, 7]],
    'GROUP BY DATEPART(hour, enterTime)' => [[9, 3], [14, 7]],
    'COUNT(DISTINCT idUser)' => [[4]],
    'SUM(UNIX_TIMESTAMP' => [[7200]],
    'SELECT idst, lastenter FROM' => [[11, $ago(100)], [12, $ago(1)], [13, null]],
    'SELECT idUser, MAX(enterTime)' => [[11, $ago(90) . ' 10:00:00'], [13, '0000-00-00 00:00:00']],
];
// overdue enrolments: user 11 (two courses), 12 (active), 13 (never active)
$row = function ($id, $userid, $course, $daysAgo) use ($ago) {
    return ['idUser' => $id, 'userid' => '/' . $userid, 'firstname' => 'F' . $id, 'lastname' => 'L' . $id, 'idCourse' => $id * 10, 'code' => '', 'name' => $course,
        'status' => 0, 'date_inscr' => $ago(200), 'date_first_access' => null, 'date_complete' => null, 'date_expire_validity' => $ago($daysAgo), 'score_given' => null,
        'date_end' => null, 'valid_time' => 0];
};
$GLOBALS['answers']['SELECT cu.idUser, u.userid, u.firstname'] = [$row(11, 'ann', 'A', 40), $row(11, 'ann', 'B', 10), $row(12, 'bob', 'C', 5), $row(13, 'cy', 'D', 3)];

// ---- engagement, MySQL ---------------------------------------------------------------------------------
$reset();
$model = new AnalyticsAlms();
$e = $model->getEngagement(30, 0);
$check($e['logins'] === ['d7' => 5, 'd30' => 3, 'd90' => 2, 'older' => 4, 'never' => 7], 'engagement: logins by recency, null and zero dates are "never"');
$check($e['summary']['active'] === 4 && $e['summary']['inactive'] === 6 && $e['summary']['never'] === 7 && $e['summary']['avg_hours'] === 0.5, 'engagement: tiles (7200 s over 4 learners = 0.5 h)');
$check($e['sessions'] === 10 && array_sum($e['weeks']) === 10, 'engagement: sessions counted per week');
$check($e['hours'][9] === 3 && $e['hours'][14] === 7 && array_sum($e['hours']) === 10, 'engagement: sessions by hour');
$check($e['from'] === $ago(29), 'engagement: a 30 day period starts 29 days ago');
$check(array_column($e['idle'], 'idUser') === [11, 13], 'engagement: overdue and quiet learners are listed (12 was active yesterday)');
$check($e['idle'][0]['courses'] === 2 && $e['idle'][0]['max_days_overdue'] === 40 && $e['idle'][0]['idle_days'] === 90, 'engagement: learner 11 is idle since the last session, not the older login');
$check($e['idle'][1]['idle_days'] === null, 'engagement: learner 13 was never active');
$check($asked('HOUR(enterTime)') >= 1 && $asked('DATEPART') === 0, 'MySQL: the hour is HOUR()');
$check($asked("enterTime >= '" . $ago(29) . "'") >= 3, 'the period start is a plain Y-m-d literal on every session query');

// ---- engagement, MSSQL ---------------------------------------------------------------------------------
$reset(true);
$model = new AnalyticsAlms();
$e = $model->getEngagement(30, 0);
$check($asked('DATEPART(hour, enterTime)') >= 1 && $asked('HOUR(') === 0, 'MSSQL: the hour is DATEPART(hour, ...)');
$check($e['hours'][14] === 7, 'MSSQL: hours read the same');
foreach (['DATE_FORMAT', 'WEEKDAY(', 'DAYOFWEEK(', 'YEARWEEK(', 'FROM_UNIXTIME(', 'DATEDIFF(', 'IFNULL(', 'NOW()', 'LIMIT '] as $banned) {
    $check($asked($banned) === 0, "no $banned in any query");
}
$check($asked('UNIX_TIMESTAMP') === 1 && $asked('SUM(UNIX_TIMESTAMP') === 1, 'UNIX_TIMESTAMP only inside SUM');

// ---- the department and the admin scope -----------------------------------------------------------------
$reset(false, [5, 6]);
$model = new AnalyticsAlms();
$model->getEngagement(90, 0);
$check($asked('u.idst IN (5,6)') >= 3, 'a sub-admin only sees their users in every engagement query');
$check($asked('JOIN %adm_org_chart_tree d') === 0, 'no department filter, no department join');
$reset(false, []);
$model = new AnalyticsAlms();
$e = $model->getEngagement(90, 0);
$check($asked('AND 1 = 0') >= 3, 'a sub-admin without users sees nothing');
$reset();
$model = new AnalyticsAlms();
$model->getEngagement(90, 7);
$check($asked('d.idOrg = 7') >= 3, 'the department filter reaches the login and session queries');

// ---- course effectiveness ---------------------------------------------------------------------------------
$GLOBALS['answers'] = [
    'SELECT cu.idCourse, COUNT(*),' => [[10, 20, 15, 10, 800, 10], [20, 3, 0, 0, 0, 0], [30, 40, 30, 4, 100, 4]],
    'SELECT idCourse, code, name FROM' => [[10, 'C10', 'Ten'], [20, '', 'Twenty'], [30, '', 'Thirty']],
    'CAST(cu.date_inscr AS DATE)' => [[10, '2026-01-01', '2026-01-11', 6], [10, '2026-01-01', '2026-01-21', 4], [30, '2026-02-01', '2026-02-03', 4]],
    'JOIN %lms_certificate_assign ca' => [[10, 9], [30, 1]],
    'SELECT DISTINCT cu.idUser' => [[1], [2], [3]],
    'FROM %lms_testtrack tt' => [[1, 10, '80', '0', 'passed', 2], [2, 10, '40', '0', 'not_passed', 3], [3, 10, null, null, 'not_passed', 1], [1, 30, '60', '0', 'passed', 1]],
];
$reset(false, [1, 2, 3]);
$model = new AnalyticsAlms();
$r = $model->getCourseEffectiveness(180, 0, 0);
$by = [];
foreach ($r['courses'] as $c) { $by[$c['idCourse']] = $c; }
$check(array_column($r['courses'], 'idCourse') === [30, 10, 20], 'courses: lowest completion first (10% before 50%), the 3-enrolment course last');
$check($by[10]['name'] === '[C10] Ten' && $by[10]['enrolled'] === 20 && $by[10]['completion_rate'] === 50.0 && $by[10]['start_rate'] === 75.0, 'courses: counts and rates');
$check($by[10]['avg_days'] === 14.0 && $by[10]['avg_score'] === 80.0 && $by[10]['certificates'] === 9, 'courses: average days (6x10 + 4x20)/10 = 14, score 800/10, certificates');
$check($by[10]['test_pass_rate'] === 33.3 && $by[10]['attempts'] === 6 && $by[10]['attempts_per_learner'] === 2.0, 'courses: test results (1 passed, 2 failed; 6 attempts by 3 learners)');
$check($by[20]['avg_days'] === null && $by[20]['avg_score'] === null && $by[20]['test_pass_rate'] === null, 'courses: no completion, no averages');
$check($r['funnel']['enrolled'] === 63 && $r['funnel']['completed'] === 14, 'courses: the funnel adds up');
$check($asked('GROUP BY cu.idCourse, c.') === 0 && $asked('GROUP BY cu.idCourse') >= 2, 'courses: grouped by the course id only (no text column in a GROUP BY)');
$check($asked("cu.date_inscr >= '" . $ago(179) . "'") >= 3, 'courses: the period filters on the enrolment date, as a Y-m-d literal');
$check($asked('cu.idUser IN (1,2,3)') >= 3, 'courses: sub-admin scope');
$check($asked('SELECT DISTINCT cu.idUser') === 1, 'courses: tests are limited to the learners in scope when there is a scope');
$reset();
$model = new AnalyticsAlms();
$model->getCourseEffectiveness(90, 0, 0);
$check($asked('SELECT DISTINCT cu.idUser') === 0, 'courses: with no scope the tests are not limited to a user list');
$reset();
$model = new AnalyticsAlms();
$model->getCourseEffectiveness(90, 0, 10);
$check($asked('AND cu.idCourse = 10') >= 3, 'courses: the course filter');
$GLOBALS['answers'] = [];
$reset();
$model = new AnalyticsAlms();
$r = $model->getCourseEffectiveness(90, 0, 0);
$check($r['courses'] === [] && $r['funnel']['enrolled'] === 0 && $asked('testtrack') === 0, 'courses: no enrolment, no courses, no further queries');

// ---- skills ----------------------------------------------------------------------------------------------
$GLOBALS['answers'] = [
    'GROUP BY s.skill_name' => [['Excel', 'advanced', '1', 3], ['excel', 'beginner', 0, 2], ['Negotiation', 'intermediate', 1, 4]],
    'COUNT(DISTINCT s.user_idst)' => [[8]],
    'FROM %lms_course c WHERE c.status IN (1, 2)' => [[1, 'Excel for work', 'Spreadsheets'], [2, 'Writing', 'Clear emails']],
];
$reset();
$model = new AnalyticsAlms();
$check($model->skillsAvailable() === true, 'skills: the table is found');
$g = $model->getSkillsGap(0);
$check($g['learners'] === 8 && $g['catalogue'] === 2 && count($g['skills']) === 2, 'skills: learners, catalogue and skills (spellings joined)');
$check($g['skills'][0]['skill'] === 'Negotiation' && $g['skills'][0]['no_course'] === true && $g['skills'][1]['skill'] === 'Excel' && $g['skills'][1]['courses'] === 1, 'skills: matched against the catalogue');
$check($g['skills'][1]['wanted'] === 3 && $g['skills'][1]['have'] === 5, 'skills: a BIT/tinyint "1" counts as wanted');
$GLOBALS['skillsTable'] = false;
$check($model->skillsAvailable() === false, 'skills: a missing table is reported');
$GLOBALS['skillsTable'] = true;

// ---- overdue enrolments ----------------------------------------------------------------------------------
$GLOBALS['answers'] = ['SELECT cu.idUser, u.userid, u.firstname' => [$row(11, 'ann', 'A', 40), $row(14, 'dee', 'E', -5)]];
$reset();
$model = new AnalyticsAlms();
$idle = $model->getOverdueIdleLearners(0);
$check(count($idle) === 1 && $idle[0]['idUser'] === 11 && $idle[0]['max_days_overdue'] === 40, 'overdue: days in calendar days (40); a course due in 5 days is not overdue');
$q = implode("\n", $GLOBALS['queries']);
$check(strpos($q, 'cu.status IN (0, 1)') !== false, 'overdue: completed enrolments are not read');

echo $fail ? "$fail failure(s)\n" : "all analytics model checks passed\n";
exit($fail ? 1 : 0);
