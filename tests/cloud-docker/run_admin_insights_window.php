<?php
// Overdue and Due soon read only the enrolments that can be in the answer (the database applies the part of the due date rule it can). This checks
// that nothing is lost: on random enrolments with dates around today (boundaries, missing dates, a date before 1971, a course with days to complete
// and no first access), the report equals the rule applied to EVERY enrolment, for several day counts. INVENTED data only.
// Usage (DB_* set): php run_admin_insights_window.php
require __DIR__ . '/harness.php';

use Plugin\AdminInsights\Report\Compliance;
use Plugin\AdminInsights\Report\Reports;
use Plugin\AdminInsights\Scope\AdminScope;

wipe();
mt_srand(77);
$W = world('m', null);
set_tenant(null);
set_user($W['god'], ADMIN_GROUP_GODADMIN);
$today = strtotime(TODAY);
$day = function (int $offset, bool $time = true) use ($today) { return date('Y-m-d', $today + $offset * 86400) . ($time ? ' ' . sprintf('%02d:%02d:%02d', mt_rand(0, 23), mt_rand(0, 59), mt_rand(0, 59)) : ' 00:00:00'); };
$pick = function () use ($day) {
    $r = mt_rand(1, 100);
    if ($r <= 35) { return null; }
    if ($r <= 40) { return '1970-06-01 10:00:00'; }
    if ($r <= 55) { return $day(mt_rand(-2, 2)); }               // the edge: yesterday, today, tomorrow, at any time of day
    return $day(mt_rand(-45, 45));
};
$courses = [];
for ($i = 0; $i < 12; ++$i) {
    $courses[] = mkcourse('w', "c$i", null, ['date_end' => $pick(), 'valid_time' => [0, 0, 5, 10, 30][mt_rand(0, 4)]]);
}
$learners = [];
for ($i = 0; $i < 40; ++$i) { $learners[] = mkuser("wl$i", null, ['valid' => $i % 13 === 0 ? 0 : 1]); }
$n = 0;
foreach ($learners as $l) {
    foreach (array_rand(array_flip($courses), 6) as $c) {
        enrol($l, $c, null, ['status' => mt_rand(0, 2), 'waiting' => mt_rand(1, 20) === 1 ? 1 : 0, 'date_first_access' => $pick(), 'date_expire_validity' => $pick(), 'date_inscr' => '2026-01-01 00:00:00']);
        ++$n;
    }
}
$rows = Seed::all('SELECT cu.idUser, cu.idCourse, cu.status, cu.date_first_access, cu.date_expire_validity, c.date_end, c.valid_time FROM learning_courseuser cu JOIN learning_course c ON c.idCourse = cu.idCourse JOIN core_user u ON u.idst = cu.idUser'
    . " WHERE cu.waiting = 0 AND c.course_type <> 'assessment' AND c.status NOT IN (0, 4) AND u.valid = 1 AND cu.status IN (0, 1)");
$truth = function (bool $overdue, int $days) use ($rows) {
    $count = 0;
    foreach ($rows as $r) {
        if (!in_array((int)$r['status'], [0, 1], true)) { continue; }
        $due = Compliance::dueDate($r);
        if ($due === null) { continue; }
        $left = Compliance::daysBetween(TODAY, $due);
        if ($overdue ? ($left < 0 && -$left >= $days) : ($left >= 0 && $left <= $days)) { ++$count; }
    }

    return $count;
};
foreach ([['overdue', true], ['due_soon', false]] as [$report, $overdue]) {
    foreach ([0, 1, 2, 7, 30, 60] as $days) {
        check('admin insights / due window', "$report, days = $days: the report finds exactly the enrolments the rule gives for every enrolment", function () use ($report, $overdue, $days, $truth) {
            $res = (new Reports(new AdminScope()))->run($report, ['days' => $days, 'course' => 0, 'period' => 'this_month'], TODAY, 5000);
            $want = $truth($overdue, $days);

            return $res['total'] === $want && count($res['rows']) === min($want, 5000) ? true : "report {$res['total']}, rule $want";
        });
    }
}
check('admin insights / due window', 'the data has enough in it to mean something (enrolments, and some in each answer)', function () use ($n, $truth) {
    return $n > 200 && $truth(true, 0) > 10 && $truth(false, 30) > 10 ? true : json_encode([$n, $truth(true, 0), $truth(false, 30)]);
});
finish(__DIR__ . '/out/admin_insights_window_' . getDatabaseDriver() . '.json');
