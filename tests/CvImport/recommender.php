<?php
// Usage: php tests/CvImport/recommender.php  — checks the course scoring (no database).
require_once __DIR__ . '/../../lib/CvImport/ProfileRecommender.php';
use Tangerine365\lib\CvImport\ProfileRecommender as R;

$courses = [
  ['idCourse' => 1, 'name' => 'Project Management Fundamentals', 'description' => '<p>Plan and deliver projects on time.</p>'],
  ['idCourse' => 2, 'name' => 'Credit Analysis and SME Lending', 'description' => 'Assess business cash flows and write credit proposals.'],
  ['idCourse' => 3, 'name' => 'Workplace Safety', 'description' => 'Fire and first aid basics.'],
  ['idCourse' => 4, 'name' => 'Advanced Excel for Financial Reporting', 'description' => 'PivotTables, XLOOKUP and dashboards.'],
  ['idCourse' => 5, 'name' => 'Anti-Money Laundering Awareness', 'description' => 'AML/CFT and customer due diligence for banking staff.'],
  ['idCourse' => 6, 'name' => 'Leadership Essentials', 'description' => 'Lead a team and manage performance.'],
];
$signals = [
  ['term' => 'Project Management', 'weight' => 3.0, 'source' => 'a skill you want to develop'],
  ['term' => 'Credit analysis', 'weight' => 3.0, 'source' => 'your learning interest'],
  ['term' => 'customer due diligence', 'weight' => 1.0, 'source' => 'your skills'],
  ['term' => 'Excel', 'weight' => 1.0, 'source' => 'your skills'],
];

$fail = 0;
$check = function ($ok, $msg) use (&$fail) { if (!$ok) { $fail++; echo "FAIL: $msg\n"; } };

$r = R::score($courses, $signals, [], 10);
$ids = array_map(function ($x) { return $x['course']['idCourse']; }, $r);
$check($ids[0] === 1 || $ids[0] === 2, 'a phrase match in the course name ranks first');
$check(!in_array(3, $ids, true), 'an unrelated course is not recommended');
$check(!in_array(6, $ids, true), 'a course with no matching term is not recommended');
$check(strpos($r[0]['reason'], 'Matches ') === 0, 'a reason is given');

$r2 = R::score($courses, $signals, [1], 10);
$check(!in_array(1, array_map(function ($x) { return $x['course']['idCourse']; }, $r2), true), 'enrolled courses are excluded');
$check(R::score($courses, [], [], 4) === [], 'no signals gives no recommendations');
$check(count(R::score($courses, $signals, [], 1)) === 1, 'the limit is respected');
$check(R::tokens('Analytics') === R::tokens('analytic'), 'plurals are matched');

echo $fail ? "$fail failure(s)\n" : "all recommender checks passed\n";
exit($fail ? 1 : 0);
