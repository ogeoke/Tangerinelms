<?php
/*
 * Attestation check against the configured database (CLI only; uses a throwaway course and learner and removes them).
 *   docker exec -i tangerine-web php plugins/Attestation/tests/lifecycle_check.php
 */
PHP_SAPI === 'cli' or exit;
ob_start(); // the session may start late, and refuses to once anything was printed
const CORE = true;
const IN_TANGERINE365 = true;
const _deeppath_ = '';
chdir(dirname(__DIR__, 3));
$_SERVER['HTTP_HOST'] = $_SERVER['HTTP_HOST'] ?? 'localhost';
require dirname(__DIR__, 3) . '/base.php';
require _base_ . '/lib/lib.bootstrap.php';
Boot::init(BOOT_HOOKS);
require_once _plugins_ . '/Attestation/Event.php';
use Plugin\Attestation\Attestation as A;

$fail = 0;
function ok($c, $m) { global $fail; echo ($c ? 'PASS ' : 'FAIL ') . $m . "\n"; $fail |= !$c; }
function status($c, $u) { return (int) (A::enrolment($c, $u)['status'] ?? -1); }

// ---- rules, no database
$a = ['active_since' => '2026-01-10 09:00:00', 'valid_from' => null, 'valid_months' => 0, 'renew_on' => null, 'min_version' => 1];
$open = ['status' => 1, 'date_complete' => null];
$yes = ['decision' => 'accepted', 'version' => 1, 'submitted_at' => '2026-01-31 10:00:00'];
$at = strtotime('2026-03-05');
ok(A::state($a, $open, null, false, $at) === 'pending', 'no answer: pending');
ok(A::state($a, ['status' => _CUS_END, 'date_complete' => '2026-01-09 00:00:00'], null, false, $at) === 'not_required', 'completed before it was switched on: not required');
ok(A::state(['active_since' => null] + $a, ['status' => _CUS_END, 'date_complete' => '2026-01-09 00:00:00'], null, false, $at) === 'pending', 'completed before, but completed learners are asked too: pending');
ok(A::state($a, ['status' => _CUS_END, 'date_complete' => '2026-01-11 00:00:00'], null, false, $at) === 'pending', 'completed afterwards: pending');
ok(A::state($a, $open, $yes, false, $at) === 'accepted', 'accepted');
ok(A::state(['min_version' => 2] + $a, $open, $yes, false, $at) === 'renew', 'new version that asks again');
ok(A::state(['valid_months' => 1] + $a, $open, $yes, false, $at) === 'expired', 'expired after its months');
ok(date('Y-m-d', A::validUntil(['valid_months' => 1] + $a, '2026-01-31 10:00:00')) === '2026-02-28', '31 January + 1 month is 28 February');
ok(A::state(['renew_on' => '2026-03-01'] + $a, $open, $yes, false, $at) === 'expired', 'expired on the renewal date');
ok(A::state(['renew_on' => '2026-01-15'] + $a, $open, $yes, false, $at) === 'accepted', 'accepted after the renewal date');
ok(A::state($a, $open, ['decision' => 'declined'] + $yes, false, $at) === 'declined' && A::state($a, $open, null, true, $at) === 'exempted', 'declined, exempted');
ok(A::nameMatches("OKORO  ada", 'Ada Okoro') && !A::nameMatches('Ada', 'Ada Okoro') && !A::nameMatches('', 'Ada Okoro'), 'full name comparison');
ok(strpos(A::cleanStatement('<p onclick="x()">Hi<script>alert(1)</script> <a href="javascript:x()">l</a></p>'), 'script') === false, 'statement loses scripts');

// ---- a course and a learner of our own
$now = date('Y-m-d H:i:s');
$template = A::rows('SELECT idCourse FROM %lms_course WHERE idCourse < 990000000 ORDER BY idCourse DESC LIMIT 1')[0] ?? exit("no course to copy\n");
$copy = static function (string $table, string $key, int $from, array $set): void {
    $row = A::rows("SELECT * FROM $table WHERE $key = $from")[0];
    $row = $set + $row;
    $row = array_filter($row, static fn ($v) => $v !== null);
    $values = array_map(static fn ($v) => "'" . sql_escape_string((string) $v) . "'", $row);
    $sql = "INSERT INTO $table (" . implode(',', array_keys($row)) . ') VALUES (' . implode(',', $values) . ')';
    // SQL Server refuses an id of our own in an identity column unless told otherwise
    $identity = isMssql() && A::rows("SELECT OBJECTPROPERTY(OBJECT_ID('$table'), 'TableHasIdentity') AS i")[0]['i'];
    sql_query($identity ? "SET IDENTITY_INSERT $table ON; $sql; SET IDENTITY_INSERT $table OFF" : $sql) or exit('copy failed: ' . sql_error() . "\n");
};
$c = 990000001;
$u = 990000002;
$u2 = 990000003;
$cleanup = static function () use ($c, $u, $u2): void {
    $ids = implode(',', array_map('intval', array_column(A::rows("SELECT id FROM attestation WHERE id_course = $c"), 'id'))) ?: '0';
    foreach (["attestation_exemption WHERE id_attestation IN ($ids)", "attestation_version WHERE id_attestation IN ($ids)", "attestation_submission WHERE id_course = $c",
        "attestation_hold WHERE id_course = $c", "attestation WHERE id_course = $c", "%lms_courseuser WHERE idCourse = $c", "%lms_course WHERE idCourse = $c",
        "%lms_statuschangelog WHERE idCourse = $c", "%adm_user WHERE idst IN ($u, $u2)"] as $what) {
        sql_query("DELETE FROM $what");
    }
    // completing a course also awards gamification points when that plugin is on
    foreach (A::rows("SELECT TABLE_NAME AS t FROM INFORMATION_SCHEMA.COLUMNS WHERE COLUMN_NAME = 'user_id' AND TABLE_NAME LIKE 'learning_gamification%'") as $row) {
        sql_query("DELETE FROM {$row['t']} WHERE user_id IN ($u, $u2)");
    }
};
$cleanup();
register_shutdown_function($cleanup);
$copy('learning_course', 'idCourse', (int) $template['idCourse'], ['idCourse' => $c, 'code' => 'ATT-CHECK', 'name' => 'Attestation check']);
$anyUser = (int) A::rows('SELECT MIN(idst) AS id FROM %adm_user')[0]['id'];
foreach ([$u, $u2] as $id) {
    $copy('core_user', 'idst', $anyUser, ['idst' => $id, 'userid' => "/att_check_$id", 'firstname' => 'Ada', 'lastname' => "O'Koro", 'email' => '']);
    sql_query("INSERT INTO %lms_courseuser (idUser, idCourse, level, status, waiting, date_inscr) VALUES ($id, $c, 3, 1, 0, '$now')") or exit(sql_error());
}

$data = ['type' => 'policy', 'placement' => 'start', 'title' => "Data policy – l'accord", 'statement' => '<p>I agree é ₦.</p>', 'response_type' => 'checkbox',
    'accept_label' => 'Accept', 'decline_label' => 'Decline', 'require_full_name' => 1, 'enabled' => 1, 'mandatory' => 1, 'block_progress' => 1,
    'block_completion' => 1, 'block_certificate' => 1, 'allow_resubmission' => 0, 'notify_decline' => 0, 'valid_from' => null, 'valid_months' => 0, 'renew_on' => null];
ok(A::validate($data) === [] && count(A::validate(['title' => '', 'statement' => '<p>&nbsp;</p>', 'renew_on' => '2026-02-31'] + $data)) === 3, 'validation');
$id = A::save($c, null, $data, false, $u2);
$one = A::find($id, $c);
ok($id > 0 && $one['title'] === $data['title'] && $one['statement'] === $data['statement'] && (int) $one['version'] === 1, 'created, text stored exactly');
ok(abs(strtotime($one['active_since']) - strtotime(A::rows('SELECT NOW() AS t')[0]['t'])) < 60, "switched-on time uses the database's clock, like date_complete");
ok(A::find($id, $c + 1) === null, 'not reachable from another course');

$mine = A::forLearner($c, $u);
ok(count($mine) === 1 && A::blocksProgress(A::nextDue($mine)), 'learner must answer before the course opens');
sql_query("UPDATE %lms_courseuser SET level = 6 WHERE idCourse = $c AND idUser = $u2");
ok(A::forLearner($c, $u2) === [], 'a teacher is not asked');
sql_query("UPDATE %lms_courseuser SET level = 3 WHERE idCourse = $c AND idUser = $u2");

// ---- completion is held on every route (libraries loaded only here: the plugin must bring what it needs itself)
require_once _lms_ . '/lib/lib.coursecompletion.php';
require_once _lms_ . '/lib/lib.stats.php';
require_once _lms_ . '/lib/lib.subscribe.php';
ok(!CourseCompletion::completeCourse($u, $c) && status($c, $u) === 1, 'completion held');
$announced = null;
Events::listen('lms.course_user.updated', static function ($e) use (&$announced) { $announced = $e['new_data']['status'] ?? null; });
saveTrackStatusChange($u, $c, _CUS_END);
ok(status($c, $u) === 1 && (int) $announced === 1, 'held completion is not announced as completed');
(new CourseSubscribe_Manager())->updateUserStatusInCourse([$u, $u2], $c, _CUS_END);
ok(status($c, $u) === 1 && status($c, $u2) === 1, 'bulk completion held too');
ok(A::blocksCertificate($c, $u), 'certificate held');

// ---- answering
$hash = $one['content_hash'];
ok(A::submit($c, $id, $u, 'accepted', str_repeat('0', 64), true, "Ada O'Koro") !== '', 'changed wording refused');
ok(A::submit($c, $id, $u, 'accepted', $hash, false, "Ada O'Koro") !== '', 'unticked box refused');
ok(A::submit($c, $id, $u, 'accepted', $hash, true, 'Ada') !== '', 'wrong name refused');
ok(A::submit($c, $id, $u, 'declined', $hash, false, '') === '' && status($c, $u) === 1, 'decline recorded, still held');
ok(A::submit($c, $id, $u, 'accepted', $hash, true, "ada o'koro") === '' && status($c, $u) === _CUS_END, 'accepting completes the held course');
ok(A::submit($c, $id, $u, 'accepted', $hash, true, "ada o'koro") !== '', 'no second acceptance unless allowed');
$history = A::history($id, $u);
ok(count($history) === 2 && $history[0]['full_name'] === "Ada O'Koro" && $history[0]['statement'] === $data['statement'] && $history[0]['ip_address'] === null, 'both answers kept with the wording; no IP by default');

// ---- exemption releases the other learner
ok(A::exempt($one, $u2, 'x', $anyUser) !== '' && A::exempt($one, $u2, 'On long-term leave', $anyUser) === '', 'exemption needs a reason');
ok(status($c, $u2) === _CUS_END, 'exemption completes the held course');

// ---- versions
A::save($c, $one, ['title' => 'Data policy 2'] + $data, true, $u2);
$two = A::find($id, $c);
ok((int) $two['version'] === 2 && (int) $two['min_version'] === 2 && A::history($id, $u)[0]['title'] === $data['title'], 'changed wording is version 2; the old record is untouched');
$mine = A::forLearner($c, $u);
ok($mine[0]['state'] === 'renew' && !A::blocksProgress($mine[0]) && !A::blocksCertificate($c, $u), 'a completed learner is asked again without losing anything');
A::save($c, $two, ['title' => 'Data policy 2b'] + $data, false, $u2);
ok((int) A::find($id, $c)['version'] === 2, 'nobody answered version 2: it is corrected in place');
ok(!A::delete($two), 'an answered attestation cannot be deleted');
$idEnd = A::save($c, null, ['placement' => 'end'] + $data, false, $u2);
ok(A::find($idEnd, $c)['block_progress'] == 0, 'an end attestation never blocks access');
ok(A::delete(A::find($idEnd, $c)) && A::find($idEnd, $c) === null, 'an unanswered one can');

// ---- learners who completed the course before the attestation was switched on
sql_query("UPDATE %lms_courseuser SET date_complete = '2020-01-01 00:00:00' WHERE idCourse = $c");
$late = ['title' => 'Late', 'placement' => 'end', 'block_progress' => 0] + $data;
$idLate = A::save($c, null, $late, false, $u2);
$prompted = static fn () => in_array($idLate, array_map('intval', array_column(A::toPrompt($u), 'id')), true);
ok(!$prompted(), 'not asked when the option is off');
A::save($c, A::find($idLate, $c), ['ask_completed' => 1] + $late, false, $u2);
ok($prompted() && status($c, $u) === _CUS_END, 'asked after the option is ticked on a live attestation; completion kept');
A::save($c, A::find($idLate, $c), ['ask_completed' => 1, 'valid_from' => date('Y-m-d', strtotime('+2 days'))] + $late, false, $u2);
ok(!$prompted(), 'not before the effective date');
A::save($c, A::find($idLate, $c), $late, false, $u2);
ok(!$prompted(), 'no longer asked after the option is cleared');
A::save($c, A::find($idLate, $c), ['ask_completed' => 1] + $late, false, $u2);
sql_query("UPDATE %adm_user SET email = 'att-check@example.test', valid = 1 WHERE idst = $u");
sql_query("UPDATE %adm_user SET valid = 1 WHERE idst = $u2");
ok(A::emailCompleted(A::find($idLate, $c)) === [1, 1], 'completed learners are emailed; one without an address is counted as not sent');
ok(A::emailCompleted(['enabled' => 0] + A::find($idLate, $c)) === [0, 0], 'no email while it is switched off');
$hash3 = A::find($idLate, $c)['content_hash'];
ok(A::submit($c, $idLate, $u, 'accepted', $hash3, true, "Ada O'Koro") === '' && !$prompted(), 'the prompt goes once they accept');
ok(A::emailCompleted(A::find($idLate, $c)) === [0, 1], 'nor are they emailed again');

// ---- downloads
require_once _lms_ . '/lib/lib.xlsx.php';
require_once _lms_ . '/admin/modules/report/report_pdf.php';
$now2 = A::find($id, $c);
$table = A::learnersTable($now2, [['name' => '<b>=1+1</b>'] + A::learners($now2)[0]] + A::learners($now2));
ok(substr_count($table, '<tr>') === 3 && strpos($table, '&lt;b&gt;=1+1') !== false && strpos($table, 'On long-term leave') !== false, 'learners table: every learner, escaped, with the exemption reason');
$zip = new ZipArchive();
file_put_contents($tmp = tempnam(sys_get_temp_dir(), 'att'), report_html_to_xlsx($table, $now2['title']));
$sheet = $zip->open($tmp) === true ? (string) $zip->getFromName('xl/worksheets/sheet1.xml') : '';
unlink($tmp);
ok(strpos($sheet, 'On long-term leave') !== false && strpos($sheet, '<f>') === false, 'Excel file has the rows and no formula');
ok(strncmp((string) ReportPdf::fromHtml($table, $now2['title'], false), '%PDF', 4) === 0, 'learners PDF');
ok(strncmp(A::recordPdf(A::history($id, $u)), '%PDF', 4) === 0, 'record PDF');

echo $fail ? "\nFAILED\n" : "\nAll checks passed\n";
exit($fail);
