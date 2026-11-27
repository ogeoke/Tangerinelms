<?php
// Usage: php tests/Reports/analytics_math.php
// Tests the arithmetic of Report > Learner engagement, Course effectiveness and Skills gap (no database).

define('IN_TANGERINE365', 1);
define('_CUS_BEGIN', 1);
define('_CUS_END', 2);
$lmsStub = sys_get_temp_dir() . '/rpt_lms_' . getmypid();
@mkdir($lmsStub . '/lib', 0777, true);
file_put_contents($lmsStub . '/lib/lib.subscribe.php', '<?php');
define('_lms_', $lmsStub);
date_default_timezone_set('Europe/London'); // the clocks go back on 2026-10-25

require_once __DIR__ . '/../../appLms/lib/lib.compliance.php';
require_once __DIR__ . '/../../appLms/lib/lib.analytics.php';

$fail = 0;
$check = function ($ok, $msg) use (&$fail) { if (!$ok) { $fail++; echo "FAIL: $msg\n"; } };
$today = strtotime('2026-10-08');

// ---- filters ---------------------------------------------------------------------------------------------
$check(AnalyticsMath::period('180') === 180 && AnalyticsMath::period(365) === 365, 'a listed period is kept');
$check(AnalyticsMath::period(45) === 90 && AnalyticsMath::period('x') === 90 && AnalyticsMath::period(null) === 90, 'any other period becomes 90 days');
$check(AnalyticsMath::periodStart(30, $today) === '2026-09-09', 'a 30 day period that ends today starts 29 days back');
$check(AnalyticsMath::periodStart(1, $today) === '2026-10-08', 'a 1 day period is today');
$check(AnalyticsMath::periodStart(30, strtotime('2026-10-28')) === '2026-09-29', 'the period start is a calendar day even when the clocks changed in between');
$check(AnalyticsMath::cleanDate('2026-10-01 13:45:00') === '2026-10-01', 'a date time becomes a date');
$check(AnalyticsMath::cleanDate('0000-00-00 00:00:00') === null && AnalyticsMath::cleanDate('') === null && AnalyticsMath::cleanDate(null) === null, 'empty and zero dates are no date');
$check(AnalyticsMath::cleanDate('1900-01-01') === null && AnalyticsMath::cleanDate('2026-02-30') === null, '1900-01-01 and impossible dates are no date');
$check(AnalyticsMath::cleanDate(new DateTime('2026-03-04 10:00')) === '2026-03-04', 'a DateTime from the driver is accepted');
$check(AnalyticsMath::rate(1, 3) === 33.3 && AnalyticsMath::rate(0, 0) === 0 && AnalyticsMath::rate(5, 5) === 100.0, 'rates have one decimal and never divide by zero');

// ---- login recency ---------------------------------------------------------------------------------------
$b = AnalyticsMath::loginBuckets([
    '2026-10-08' => 1, '2026-10-01' => 2,          // today, exactly 7 days ago
    '2026-09-30' => 4, '2026-09-08' => 8,          // 8 days ago, exactly 30 days ago
    '2026-09-07' => 16, '2026-07-10' => 32,        // 31 days ago, exactly 90 days ago
    '2026-07-09' => 64, '2020-01-01' => 128,       // 91 days ago, long ago
    '' => 256, '0000-00-00' => 512, '2026-10-20' => 1024, // never, never, in the future
], $today);
$check($b['d7'] === 1 + 2 + 1024, 'up to 7 days (today, exactly 7 days, a clock in the future)');
$check($b['d30'] === 4 + 8, '8 to 30 days');
$check($b['d90'] === 16 + 32, '31 to 90 days');
$check($b['older'] === 64 + 128, 'more than 90 days');
$check($b['never'] === 256 + 512, 'empty and zero dates are "never"');

// the clocks go back on 2026-10-25: 7 calendar days before 2026-11-01 is 2026-10-25, whatever the hours
$b = AnalyticsMath::loginBuckets(['2026-10-25' => 1, '2026-10-24' => 1], strtotime('2026-11-01'));
$check($b['d7'] === 1 && $b['d30'] === 1, 'recency counts calendar days across the clock change');

$s = AnalyticsMath::engagementSummary(['d7' => 5, 'd30' => 3, 'd90' => 2, 'older' => 4, 'never' => 7], 8, 36000);
$check($s['active'] === 8 && $s['inactive'] === 6 && $s['never'] === 7, 'inactive = no login for more than 30 days, never logged in is separate');
$check($s['avg_hours'] === 1.3, 'average learning hours per active learner (36000 s / 8 = 1.25 h)');
$check(AnalyticsMath::engagementSummary(['d7' => 0, 'd30' => 0, 'd90' => 0, 'older' => 0, 'never' => 0], 0, 100)['avg_hours'] === 0, 'no active learner, no average');

// ---- sessions per week, weekday, hour --------------------------------------------------------------------
// 2026-10-08 is a Thursday
$check(AnalyticsMath::monday('2026-10-08') === '2026-10-05' && AnalyticsMath::monday('2026-10-05') === '2026-10-05' && AnalyticsMath::monday('2026-10-11') === '2026-10-05', 'weeks start on Monday (Sunday belongs to the week before)');
$check(AnalyticsMath::monday('2026-10-26') === '2026-10-26', 'Monday after the clock change is still Monday');
$weeks = AnalyticsMath::sessionsPerWeek(['2026-10-05' => 3, '2026-10-11' => 4, '2026-10-12' => 5, '2026-09-20' => 99, '2026-10-30' => 99], '2026-10-01', '2026-10-21');
$check(array_keys($weeks) === ['2026-09-28', '2026-10-05', '2026-10-12', '2026-10-19'], 'every week of the period is listed, including empty ones');
$check(array_values($weeks) === [0, 7, 5, 0], 'sessions are added to their week; days outside the period are ignored');
$weeks = AnalyticsMath::sessionsPerWeek([], '2026-10-24', '2026-11-02');
$check(array_keys($weeks) === ['2026-10-19', '2026-10-26', '2026-11-02'], 'weeks are listed correctly across the clock change');
$wd = AnalyticsMath::weekdayTotals(['2026-10-05' => 2, '2026-10-12' => 3, '2026-10-11' => 7, '2026-10-08' => 1, '' => 50]);
$check($wd === [5, 0, 0, 1, 0, 0, 7], 'weekday totals, Monday first, Sunday last');
$h = AnalyticsMath::hourTotals([9 => 4, '9' => 1, 23 => 2, 0 => 1, 24 => 50, -1 => 50, '' => 50]);
$check(count($h) === 24 && $h[9] === 1 && $h[23] === 2 && $h[0] === 1 && array_sum($h) === 4, 'hour totals, hours outside 0-23 ignored');
$h = AnalyticsMath::hourTotals(['9' => 4, '09' => 1, '10' => 2]);
$check($h[9] === 5 && $h[10] === 2, 'hours given as text are added up');

// ---- overdue learners with no recent activity ------------------------------------------------------------
$row = function ($id, $days, $over = []) {
    return $over + ['idUser' => $id, 'userid' => 'u' . $id, 'name' => 'Name ' . $id, 'course' => 'C', 'days_overdue' => $days, 'state' => 'overdue'];
};
$out = AnalyticsMath::overdueIdleLearners([
    $row(1, 10), $row(1, 40),                 // idle 45 days, two overdue courses
    $row(2, 5),                               // active 3 days ago: left out
    $row(3, 90),                              // never active
    $row(4, 20),                              // idle exactly 30 days: still recent enough
    $row(5, 20),                              // idle 31 days
    $row(6, 100, ['state' => 'due_soon']),    // not overdue: left out
], [1 => '2026-08-24', 2 => '2026-10-05', 3 => null, 4 => '2026-09-08', 5 => '2026-09-07 08:00:00'], $today);
$check(array_column($out, 'idUser') === [3, 1, 5], 'overdue learners idle for more than 30 days or never active, longest overdue first');
$check($out[1]['courses'] === 2 && $out[1]['max_days_overdue'] === 40 && $out[1]['idle_days'] === 45, 'courses overdue, longest overdue and days idle');
$check($out[0]['idle_days'] === null && $out[0]['last_activity'] === null, 'a learner who was never active has no idle days');
$check(AnalyticsMath::lastActivity('2026-09-01 10:00:00', '2026-09-20') === '2026-09-20' && AnalyticsMath::lastActivity(null, '0000-00-00') === null
    && AnalyticsMath::lastActivity('2026-09-01', null) === '2026-09-01', 'last activity is the later of last login and last session');

// ---- course effectiveness --------------------------------------------------------------------------------
$m = AnalyticsMath::courseMetrics(['enrolled' => 40, 'started' => 30, 'completed' => 12, 'score_sum' => 900, 'score_n' => 12, 'days_sum' => 150, 'days_n' => 10, 'certificates' => 9,
    'tests' => ['passed' => 15, 'failed' => 5, 'attempts' => 36, 'learners' => 12]]);
$check($m['start_rate'] === 75.0 && $m['completion_rate'] === 30.0, 'start and completion rates are of the enrolments');
$check($m['avg_days'] === 15.0 && $m['avg_score'] === 75.0, 'average days to complete and average score');
$check($m['test_pass_rate'] === 75.0 && $m['attempts'] === 36 && $m['attempts_per_learner'] === 3.0 && $m['certificates'] === 9, 'test pass rate, attempts, attempts per learner, certificates');
$m = AnalyticsMath::courseMetrics(['enrolled' => 0, 'started' => 0, 'completed' => 0, 'score_sum' => 0, 'score_n' => 0, 'days_sum' => 0, 'days_n' => 0, 'certificates' => 0]);
$check($m['completion_rate'] === 0 && $m['avg_days'] === null && $m['avg_score'] === null && $m['test_pass_rate'] === null && $m['attempts_per_learner'] === null, 'a course with nothing has no averages and no division by zero');

list($sum, $n) = AnalyticsMath::daysToComplete([['2026-03-01', '2026-03-11', 2], ['2026-10-20', '2026-10-30', 1], ['2026-05-01', '2026-04-01', 5], ['2026-05-01', '0000-00-00', 3], [null, '2026-05-01', 1]]);
$check($sum === 30 && $n === 3, 'days to complete: calendar days, weighted by enrolments; completion before enrolment and missing dates left out (got ' . "$sum/$n" . ')');
list($sum) = AnalyticsMath::daysToComplete([['2026-10-24', '2026-10-26', 1]]);
$check($sum === 2, 'two calendar days across the clock change are 2 days, not 1');

$t = AnalyticsMath::testsByCourse([
    '1_10' => ['scores' => [], 'attempts' => 3, 'passed' => 1, 'failed' => 1],
    '2_10' => ['scores' => [], 'attempts' => 1, 'passed' => 1, 'failed' => 0],
    '3_10' => ['scores' => [], 'attempts' => 0, 'passed' => 0, 'failed' => 0],
    '1_11' => ['scores' => [], 'attempts' => 2, 'passed' => 0, 'failed' => 1],
]);
$check($t[10] === ['passed' => 2, 'failed' => 1, 'attempts' => 4, 'learners' => 2] && $t[11]['learners'] === 1, 'test results added up per course');

$mk = function ($name, $enrolled, $completed) {
    return ['name' => $name, 'enrolled' => $enrolled, 'completed' => $completed, 'started' => $completed,
        'completion_rate' => AnalyticsMath::rate($completed, $enrolled)];
};
$sorted = AnalyticsMath::sortNeedsAttention([
    $mk('Best', 20, 18), $mk('Tiny none', 2, 0), $mk('Worst', 30, 3), $mk('Tie big', 40, 20), $mk('Tie small', 10, 5), $mk('Tiny done', 3, 3), $mk('Empty', 0, 0),
]);
$check(array_column($sorted, 'name') === ['Worst', 'Tie big', 'Tie small', 'Best', 'Tiny done', 'Tiny none', 'Empty'],
    'lowest completion rate first, bigger course first on a tie, courses with under 5 enrolments last (got ' . implode(',', array_column($sorted, 'name')) . ')');
$check(array_column(AnalyticsMath::lowestCompletion($sorted, 2), 'name') === ['Worst', 'Tie big'], 'the chart shows the lowest rates of courses with enough enrolments');
$check(array_column(AnalyticsMath::lowestCompletion(AnalyticsMath::sortNeedsAttention([$mk('Tiny', 2, 1), $mk('Empty', 0, 0)])), 'name') === ['Tiny'], 'with no big course the chart falls back to the small ones, never an empty course');
$f = AnalyticsMath::funnel([$mk('A', 20, 10) , $mk('B', 30, 5)]);
$check($f['enrolled'] === 50 && $f['started'] === 15 && $f['completed'] === 15 && $f['completion_rate'] === 30.0, 'the funnel adds the courses up');

// ---- skills ----------------------------------------------------------------------------------------------
$check(AnalyticsMath::tokens('Project Management') === ['project', 'management'], 'skill words are lower case');
$check(AnalyticsMath::tokens('Projects  &  the Management of Risk') === ['project', 'management', 'risk'], 'plural s and filler words are ignored');
$check(AnalyticsMath::tokens('C++') === ['c++'] && AnalyticsMath::tokens('C#') === ['c#'] && AnalyticsMath::tokens('R') === ['r'], 'C++, C# and R are skills of their own');
$check(AnalyticsMath::tokens('Class') === ['class'], 'a word ending in ss keeps it');
$check(AnalyticsMath::tokens('<p>Learn <b>Excel</b> &amp; Word</p>') === ['learn', 'excel', 'word'], 'HTML in a course description is ignored');
$check(AnalyticsMath::tokens('Ünïcode Skills') === ['ünïcode', 'skill'], 'accented letters are kept');

$courses = [
    1 => 'Project Management Fundamentals <p>Plan projects and manage risk</p>',
    2 => 'Advanced Excel',
    3 => 'Leadership Essentials. Management of people.',
    4 => 'Learning C++ and C# from scratch',
];
$rows = [
    ['skill_name' => 'Project management', 'skill_level' => 'Beginner', 'want' => 1, 'n' => 3],
    ['skill_name' => 'project-management', 'skill_level' => 'beginner', 'want' => 0, 'n' => 1],
    ['skill_name' => 'Project Management', 'skill_level' => 'Expert', 'want' => 0, 'n' => 2],
    ['skill_name' => 'Negotiation', 'skill_level' => 'intermediate', 'want' => 1, 'n' => 5],
    ['skill_name' => 'Excel', 'skill_level' => 'advanced', 'want' => 0, 'n' => 4],
    ['skill_name' => 'Team leadership', 'skill_level' => 'intermediate', 'want' => 1, 'n' => 1],
    ['skill_name' => 'C++', 'skill_level' => 'intermediate', 'want' => 1, 'n' => 2],
    ['skill_name' => 'R', 'skill_level' => 'intermediate', 'want' => 1, 'n' => 1],
    ['skill_name' => '  ', 'skill_level' => 'intermediate', 'want' => 1, 'n' => 9],
];
$gap = AnalyticsMath::skillsGap($rows, $courses);
$by = [];
foreach ($gap as $g) { $by[$g['skill']] = $g; }
$check(!isset($by['']) && count($gap) === 6, 'an empty skill name is left out and spellings of one skill are joined (got ' . count($gap) . ' skills)');
$check($by['Project management']['wanted'] === 3 && $by['Project management']['have'] === 6, 'wanted and have, spellings joined');
$check($by['Project management']['levels'] === ['beginner' => 4, 'expert' => 2], 'learners by level, level spellings joined');
$check($by['Project management']['courses'] === 1 && !$by['Project management']['no_course'], 'a skill matches a course by words in any order, in its name or description');
$check($by['Negotiation']['courses'] === 0 && $by['Negotiation']['no_course'] === true, 'a skill without a matching course is flagged');
$check($by['Excel']['courses'] === 1, 'one matching course');
$check($by['Team leadership']['courses'] === 0, 'all words of the skill must be in the course (leadership + team, not just one)');
$check($by['C++']['courses'] === 1, 'C++ matches the course that mentions C++');
$check($by['R']['no_course'] === true, 'R does not match every course with an r in it');
$check(array_column($gap, 'skill') === ['Negotiation', 'Project management', 'C++', 'R', 'Team leadership', 'Excel'],
    'most wanted first, then skills with fewer courses (got ' . implode(',', array_column($gap, 'skill')) . ')');
$check(AnalyticsMath::skillsGap([], $courses) === [], 'no skills, no rows');
$check(AnalyticsMath::skillsGap($rows, [])[0]['courses'] === 0, 'an empty catalogue matches nothing');
$spell = AnalyticsMath::skillsGap([
    ['skill_name' => 'excel', 'skill_level' => 'a', 'want' => 0, 'n' => 1],
    ['skill_name' => 'EXCEL', 'skill_level' => 'a', 'want' => 0, 'n' => 3],
], []);
$check($spell[0]['skill'] === 'EXCEL', 'the skill is shown the way most learners wrote it');

// ---- export ----------------------------------------------------------------------------------------------
$check(AnalyticsMath::safeCell('=1+1') === "'=1+1" && AnalyticsMath::safeCell('@x') === "'@x" && AnalyticsMath::safeCell('-cmd') === "'-cmd", 'a text that starts like a formula is neutralised');
$check(AnalyticsMath::safeCell('-5') === '-5' && AnalyticsMath::safeCell(-5) === -5 && AnalyticsMath::safeCell('Excel') === 'Excel' && AnalyticsMath::safeCell('') === '' && AnalyticsMath::safeCell(null) === null, 'numbers and normal text are left alone');
$csv = AnalyticsMath::toCsv(['Skill', 'Wanted'], [['=cmd|calc', 3], ['A "quoted", skill', 1]]);
$check(strpos($csv, "'=cmd|calc") !== false && strpos($csv, '"A ""quoted"", skill"') !== false, 'CSV neutralises formulas and quotes properly');
$html = AnalyticsMath::toHtmlTable('Skills <gap>', ['Skill'], [['<script>x</script>'], ['=1+1']]);
$check(strpos($html, '<script>') === false && strpos($html, '&lt;script&gt;') !== false && strpos($html, '&#039;=1+1') !== false && strpos($html, '&lt;gap&gt;') !== false, 'the Excel table is escaped and formulas neutralised');
$check(substr_count($html, '<tr>') === 4 && strpos($html, '</tr></thead><tbody>') !== false, 'the Excel table has a header and one row per line');

// ---- days overdue (calendar days, also across a clock change) ---------------------------------------------
$check(ComplianceRules::daysBetween(strtotime('2026-10-24'), strtotime('2026-10-26')) === 2, 'overdue since 24 Oct, today 26 Oct (clocks went back on the 25th): 2 days');
$check(ComplianceRules::daysBetween(strtotime('2026-03-27'), strtotime('2026-03-30')) === 3, 'overdue across the spring clock change: 3 days');
$check(ComplianceRules::daysBetween(strtotime('2026-10-07'), strtotime('2026-10-08')) === 1, 'due yesterday is 1 day overdue');
$check(ComplianceRules::daysBetween(strtotime('2026-10-08'), strtotime('2026-10-08')) === 0, 'due today is not overdue');

echo $fail ? "$fail failure(s)\n" : "all analytics checks passed\n";
exit($fail ? 1 : 0);
