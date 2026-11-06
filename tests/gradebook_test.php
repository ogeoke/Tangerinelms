<?php
// Usage: php tests/gradebook_test.php
// Tests the grade book (course report): the saving of the order of the lines (run with a fake database), that the icons and headings have a description,
// and the faults that were found while clicking through the pages (wrong argument of the round and recalculate icons, the misspelt status, the wrong
// property of "show to user", the windows of the violations made many times, and so on). No database and no browser.

namespace {
$root = dirname(__DIR__);
$failed = 0;
$check = static function (string $name, bool $ok, string $detail = '') use (&$failed): void {
    echo ($ok ? 'ok   ' : 'FAIL ') . $name . ($ok || $detail === '' ? '' : ' (' . $detail . ')') . "\n";
    if (!$ok) {
        ++$failed;
    }
};
$read = static function (string $path) use ($root): string { return (string) file_get_contents($root . '/' . $path); };

$controller = $read('appLms/controllers/CoursereportLmsController.php');
$overview = $read('appLms/views/coursereport/overview.html.twig');
$details = $read('appLms/views/coursereport/details.html.twig');
$question = $read('appLms/views/coursereport/testquestion.html.twig');
$js = $read('appLms/views/coursereport/js/coursereport.js');
$model = $read('appLms/models/ReportLms.php');

// ---- the order of the lines is saved: the places the lines had are given again in the new order
    $GLOBALS['sql'] = [];
    $GLOBALS['rows'] = [];
    function sql_query($q)
    {
        $GLOBALS['sql'][] = $q;

        return $q;
    }
    function sql_fetch_assoc($q)
    {
        return array_shift($GLOBALS['rows']) ?: false;
    }
    preg_match('/public function saveOrder\(\)\s*\{.*?\n    \}\n/s', $controller, $m);
    $source = $m[0] ?? '';
    class FakeAuditLog { const RESULT_SUCCESS = 'success'; const RESULT_FAILED = 'failed'; }
    class_alias('FakeAuditLog', 'Tangerine365LmsAuditLogStub');
    $source = str_replace('\\Tangerine365\\lib\\Audit\\AuditLog::', 'FakeAuditLog::', $source);
    eval('class FakeGradebook { public $idCourse = 7622; public $json; public $audits = []; function _auditGradebook($a, $s, $t, $e = []) { $this->audits[] = [$t, $e["result"] ?? null]; } function checkPermStub() {} ' . str_replace("checkPerm('mod', true, \$this->_mvc_name);", '', $source) . ' }');
    $json = new class { public function encode($v) { return json_encode($v); } };
    $run = static function (array $order, array $rows) use ($json) {
        $GLOBALS['sql'] = [];
        $GLOBALS['rows'] = $rows;
        $_POST = ['order' => $order];
        $g = new FakeGradebook();
        $g->json = $json;
        ob_start();
        $g->saveOrder();

        return [json_decode(ob_get_clean(), true), $g->audits, $GLOBALS['sql']];
    };
    [$answer, $audits, $sql] = $run(['3504', '3503', '3505'], [['id_report' => '3503', 'sequence' => '1'], ['id_report' => '3504', 'sequence' => '2'], ['id_report' => '3505', 'sequence' => '3']]);
    $updates = array_values(array_filter($sql, static function ($q) { return strpos($q, 'UPDATE') === 0; }));
    $check('order: the places 1, 2, 3 are given again to 3504, 3503, 3505', ($answer['status'] ?? 0) === 200 && count($updates) === 3 && strpos($updates[0], 'sequence = 1 WHERE id_report = 3504') !== false && strpos($updates[1], 'sequence = 2 WHERE id_report = 3503') !== false && strpos($updates[2], 'sequence = 3 WHERE id_report = 3505') !== false);
    $check('order: only the lines of this course are touched (the course is in every query)', count(array_filter($sql, static function ($q) { return strpos($q, 'id_course = 7622') === false; })) === 0);
    $check('order: the change is recorded in the audit log', ($audits[0][0] ?? '') === 'gradebook.reordered' && ($audits[0][1] ?? '') === 'success');
    [$answer, , $sql] = $run(['3504', '9999'], [['id_report' => '3504', 'sequence' => '2']]);
    $check('order: a line that is not of this course makes it refuse, and nothing is changed', ($answer['status'] ?? 0) === 500 && count(array_filter($sql, static function ($q) { return strpos($q, 'UPDATE') === 0; })) === 0);
    [$answer, , $sql] = $run(['3504; DROP TABLE x', '-1', 'abc', '3503'], [['id_report' => '3503', 'sequence' => '1']]);
    $check('order: anything that is not a whole number is dropped before it reaches a query', ($answer['status'] ?? 0) === 200 && strpos(implode(' ', $sql), 'DROP') === false && strpos(implode(' ', $sql), 'IN (3503)') !== false);
    [$answer, , $sql] = $run([], []);
    $check('order: an empty list does nothing', ($answer['status'] ?? 0) === 500 && $sql === []);

$check('order: the action asks for the permission to change the grade book', preg_match('/function saveOrder\(\)\s*\{\s*checkPerm\(\'mod\'/s', $controller) === 1);
$check('visibility in the detail tab: asks for the permission and a line of this course', preg_match('/function setVisibleInDetail\(\)\s*\{\s*checkPerm\(\'mod\'.*?id_course = /s', $controller) === 1);
$check('the grade book needs the course functions in every action (a blank page without them)', preg_match('/function init\(\).*?lib\.course\.php/s', $controller) === 1);

// ---- every heading and icon has a description
$check('overview: every heading has a description', substr_count($overview, '<th title=') >= 12 && strpos($overview, 'title="{{ hint.final }}"') !== false && strpos($overview, 'title="{{ hint.detail }}"') !== false);
$check('overview: the yes and no marks, the checkbox and the action icons have a description', substr_count($overview, 'title="Yes:') >= 2 && substr_count($overview, 'title="No:') >= 2 && strpos($overview, 'Show this activity as a column in the Detail tab') !== false && strpos($overview, 'title="{{ tip }}"') !== false);
$check('overview: the pencil says something different for a test and for an activity', strpos($overview, "test.type == 'test' ? actionHint.edit_test : actionHint.edit_activity") !== false);
$check('overview: no DataTable (it had 16 columns for 17 and broke the page)', strpos($overview, 'DataTable') === false);
$check('details: the three icons of the final score say what they do', substr_count($details, 'title="Round the final scores') === 1 && substr_count($details, 'title="Calculate the final scores again') === 1 && substr_count($details, 'title="Type the final score of each learner by hand"') === 1);
$check('details: the export button, the search and the filters have a description', strpos($details, 'title="Download the grade book') !== false && strpos($details, 'title="Show the learners that match') !== false && strpos($details, 'title="Show the learners of one level') !== false);
$check('questions of a test: the new look, with the right answer marked', strpos($question, 'gb-question') !== false && strpos($question, 'title="The right answer"') !== false);

// ---- faults found by clicking
$check('round and recalculate icons: the filter goes in the sixth place of loadUserData (it went in the fourth, as the edition)', preg_match('/var recountTable = function \(filter\).*?testData,\s*false,\s*null,\s*null,\s*filter,/s', $js) === 1);
$check('round and recalculate icons: the teacher is asked first', substr_count($js, 'window.confirm(_question)') === 1);
$check('detail tab: the icons are drawn again after the table is filled', strpos($js, 'lucide.createIcons()') !== false);
$check('detail tab: the edition filter shows only when there are editions', strpos($js, 'Object.keys(_editions).length > 0') !== false);
$check('detail tab: the window of the violations is made once and the click is bound once', strpos($js, "!document.getElementById('proctoringSummaryDiv')") !== false && strpos($js, "off('click.gbviolations')") !== false);
$check('detail tab: the order of the lines is saved when one is dragged', strpos($js, 'lms/coursereport/saveOrder') !== false);
$check('test scores page: the misspelt status "not_comlete" is gone', strpos($controller, "!= 'not_comlete'") === false && strpos($controller, "['not_complete', 'doing']") !== false);
$check('detail tab: the camera only for a proctored test that has an attempt', strpos($controller, 'isProctoringEnabledForTest($info_report->getIdSource())') !== false && strpos($controller, '$attemptTrack > 0') !== false);
$check('detail tab: the recording is the one of the proctored test, not of the first test of the course', strpos($controller, 'reset($tests_score)') === false && strpos($controller, '$videoTrack') !== false);
$check('charts: no fatal error when the chart library is not installed', preg_match('/function showchart\(\).*?is_file\(_base_ \. \'\/appCore\/addons\/pchart\/pChart\/pData\.class\'\)/s', $controller) === 1);

$check('test report of a learner: asks for the permission first', preg_match('/function testreport\(\)\s*\{\s*\/\/[^\n]*\n\s*checkPerm\(\'view\'/', $controller) === 1);
$check('test report of a learner: the numbers are whole numbers before the query and the names are escaped', strpos($controller, "(int) Tangerine365\\lib\\Get::gReq('idTrack')") !== false && strpos($controller, "(int) Tangerine365\\lib\\Get::gReq('idTest')") !== false && strpos($controller, "htmlspecialchars((string) Tangerine365\\lib\\Get::gReq('testName')") !== false);
$check('a report that does not exist (a wrong address) goes back to the grade book instead of a fatal error', strpos($controller, 'if (empty($info_report)) {') !== false);
$check('the pages behind the grade book load the style sheet of the grade book', substr_count($controller, '$this->gradebookCss();') >= 2);

// "show to user" of an activity answered with the value of "use for final"
preg_match('/public function isShowToUserToString\(\)\s*\{(.*?)\}/s', $model, $mm);
$check('show to user: answered from showToUser, not from useForFinal', isset($mm[1]) && strpos($mm[1], 'useForFinal') === false && strpos($mm[1], 'showToUser') !== false);
eval('class FakeReport { public $showToUser; public $useForFinal; public function isShowToUserToString() {' . ($mm[1] ?? '') . '} }');
$r = new FakeReport();
$r->showToUser = false;
$r->useForFinal = true;
$check('show to user: false stays false when use for final is true', $r->isShowToUserToString() === 'false');
$r->showToUser = true;
$r->useForFinal = false;
$check('show to user: true stays true when use for final is false', $r->isShowToUserToString() === 'true');

$css = $read('appLms/views/coursereport/css/coursereport.css');
$check('style: the words of a table are not broken in the middle (the old rule broke "Test" into "Tes t")', strpos($css, 'word-break: normal !important') !== false);
$check('style: the colours are the ones of the LMS (var(--color-primary)), no new colours for the buttons', strpos($css, '.gb-export { display: inline-flex; align-items: center; gap: 8px; padding: 9px 16px; border-radius: 8px; background: var(--color-primary)') !== false);

echo $failed === 0 ? "all grade book checks passed\n" : "$failed failed\n";
exit($failed === 0 ? 0 : 1);
}
