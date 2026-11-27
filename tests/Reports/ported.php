<?php

// Usage: php tests/Reports/ported.php
// Tests the pure parts of the report code taken over from the report analytics branch (no database): the SQL text literal
// of saved names, the attachments of the "report ready" email, the due dates and states of the due-date columns and the
// certificate status.

define('IN_TANGERINE365', 1);
$tmp = sys_get_temp_dir() . '/rt_ported_' . getmypid();
@mkdir($tmp . '/lib', 0777, true);
file_put_contents($tmp . '/lib/lib.subscribe.php', '<?php const _CUS_SUBSCRIBED = 0; const _CUS_BEGIN = 1; const _CUS_END = 2;');
define('_lms_', $tmp);

$GLOBALS['mssql'] = false;
function isMssql() { return $GLOBALS['mssql']; }
function sql_escape_string($s) { return addslashes($s); }
class Lang { public static function t($k, $m = '', $a = [], $b = false, $d = '') { return $d !== '' ? $d : $k; } }

require_once __DIR__ . '/../../appLms/lib/lib.report.php';
require_once __DIR__ . '/../../appLms/lib/lib.reportqueue.php';
require_once __DIR__ . '/../../appLms/lib/lib.compliance.php';
require_once __DIR__ . '/../../appLms/lib/lib.reportstats.php';

$fail = 0;
$check = function ($ok, $msg) use (&$fail) { if (!$ok) { $fail++; echo "FAIL: $msg\n"; } };

// ---- saved names reach the query as a quoted literal ----------------------------------------------------------------
$check(report_sql_escape("O'Brien's team") === "O\\'Brien\\'s team", 'MySQL: a quote in a report name is escaped');
$GLOBALS['mssql'] = true;
$check(report_sql_escape("O'Brien's team") === "O''Brien''s team", 'MSSQL: a quote in a report name is doubled');
$check(report_queue_escape("a'b") === "a''b", 'MSSQL: the queue escapes the same way');
$GLOBALS['mssql'] = false;

// ---- which files go in the "report ready" email ---------------------------------------------------------------------
$MB = 1048576;
[$attach, $left] = report_queue_pick_attachments(['csv' => 8 * $MB, 'xls' => 6 * $MB, 'html' => 30 * $MB, 'pdf' => 1 * $MB], 10 * $MB);
$check($attach === ['csv', 'pdf'] && $left === ['xls', 'html'], 'files are attached in order while they fit: ' . json_encode([$attach, $left]));
[$attach, $left] = report_queue_pick_attachments(['csv' => $MB, 'xls' => $MB, 'html' => $MB, 'pdf' => $MB], 10 * $MB);
$check($attach === ['csv', 'xls', 'pdf', 'html'] && $left === [], 'small files are all attached');
[$attach, $left] = report_queue_pick_attachments(['csv' => 0, 'xls' => 2 * $MB], 10 * $MB);
$check($attach === ['xls'] && $left === [], 'an empty or missing file is neither attached nor reported as too big');
[$attach, $left] = report_queue_pick_attachments(['csv' => 11 * $MB], 10 * $MB);
$check($attach === [] && $left === ['csv'], 'a file over the limit is left out');

// ---- due dates and states -------------------------------------------------------------------------------------------
$today = strtotime('2026-06-15');
$day = function ($d) { return strtotime($d); };
$check(ComplianceRules::dueDate([]) === null, 'no expiry, end date or days to complete: no due date');
$check(ComplianceRules::dueDate(['date_expire_validity' => '2026-07-01 10:00:00', 'date_end' => '2026-06-20']) === $day('2026-06-20'), 'the earliest date wins, at the start of the day');
$check(ComplianceRules::dueDate(['valid_time' => 10, 'date_first_access' => '2026-06-01 09:00:00']) === $day('2026-06-11'), 'first access + days to complete');
$check(ComplianceRules::dueDate(['valid_time' => 10, 'date_first_access' => null]) === null, 'days to complete without a first access: no due date');
$check(ComplianceRules::dueDate(['date_expire_validity' => '0000-00-00 00:00:00', 'date_end' => '1900-01-01']) === null, 'zero dates are ignored');
$check(ComplianceRules::state(_CUS_END, $day('2026-01-01'), $today) === ComplianceRules::STATE_COMPLETED, 'a completed course is never overdue');
$check(ComplianceRules::state(_CUS_BEGIN, $day('2026-06-14'), $today) === ComplianceRules::STATE_OVERDUE, 'due yesterday: overdue');
$check(ComplianceRules::state(_CUS_BEGIN, $day('2026-06-15'), $today) === ComplianceRules::STATE_DUE_SOON, 'due today: due soon, not overdue');
$check(ComplianceRules::state(_CUS_BEGIN, $day('2026-07-15'), $today) === ComplianceRules::STATE_IN_PROGRESS, 'due in a month and started: in progress');
$check(ComplianceRules::state(_CUS_SUBSCRIBED, null, $today) === ComplianceRules::STATE_NOT_STARTED, 'no due date and not started');
$check(isset(ComplianceRules::states()[ComplianceRules::STATE_OVERDUE]), 'every state has a label');
$check(ComplianceRules::daysBetween($day('2026-06-10 23:00'), $day('2026-06-15 01:00')) === 5, 'days are counted by calendar day');
$check(ComplianceRules::daysBetween($day('2026-06-15'), $day('2026-06-10')) === -5, 'an earlier date gives a negative count');

// ---- certificates ---------------------------------------------------------------------------------------------------
$check(ReportStats::certificateStatus(null, null, $today) === ReportStats::CERT_NONE, 'no certificate');
$check(ReportStats::certificateStatus($day('2026-01-01'), null, $today) === ReportStats::CERT_VALID, 'no expiry: valid');
$check(ReportStats::certificateStatus($day('2026-01-01'), $day('2026-06-14'), $today) === ReportStats::CERT_EXPIRED, 'expired yesterday');
$check(ReportStats::certificateStatus($day('2026-01-01'), $day('2026-08-01'), $today) === ReportStats::CERT_EXPIRING, 'expires within 90 days');
$check(ReportStats::certificateStatus($day('2026-01-01'), $day('2027-06-01'), $today) === ReportStats::CERT_VALID, 'expires later: valid');
$check(ReportStats::average([]) === '' && ReportStats::average([1, 2, 4]) === 2.3, 'average of nothing is empty; otherwise rounded');

array_map('unlink', glob($tmp . '/lib/*'));
@rmdir($tmp . '/lib');
@rmdir($tmp);

echo $fail ? "$fail ported report check(s) failed\n" : "all ported report checks passed\n";
exit($fail ? 1 : 0);
