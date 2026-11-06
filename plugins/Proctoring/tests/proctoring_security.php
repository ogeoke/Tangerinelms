<?php
// Usage: php plugins/Proctoring/tests/proctoring_security.php
// Tests who may write and read the proctoring data of a test attempt, and that what reaches a query is a whole number or escaped text.
// No database and no browser: the queries are recorded and answered with prepared rows.

namespace {
define('IN_TANGERINE365', 1);
define('PROCTORING_TEST', 1);

$GLOBALS['queries'] = [];
$GLOBALS['answers'] = [];
$GLOBALS['cursor'] = [];
function sql_query($sql)
{
    $GLOBALS['queries'][] = $sql;
    foreach ($GLOBALS['answers'] as $pattern => $rows) {
        if (preg_match($pattern, $sql)) {
            $GLOBALS['cursor'][$sql] = $rows;

            return $sql;
        }
    }
    $GLOBALS['cursor'][$sql] = [];

    return $sql;
}
function sql_fetch_assoc($result)
{
    return array_shift($GLOBALS['cursor'][$result]) ?: false;
}
function sql_escape_string($text)
{
    return addslashes((string) $text);
}
function getTenantQuery($table, $alias = '')
{
    return ' AND ' . $alias . '.tenant_id IS NULL /*TENANT:' . $table . '*/';
}
class Model { public function __construct() {} }
}
namespace Tangerine365\db {
    class DbConn { public static function getInstance() { return new self(); } }
}
namespace {
    $failed = 0;
    $check = static function (string $name, bool $ok) use (&$failed): void {
        echo ($ok ? 'ok   ' : 'FAIL ') . $name . "\n";
        if (!$ok) {
            ++$failed;
        }
    };
    $given = static function (array $a): void {
        $GLOBALS['answers'] = $a;
        $GLOBALS['queries'] = [];
    };
    require __DIR__ . '/../Features/lib/ProctoringGuard.php';
    require __DIR__ . '/../Features/appLms/models/ProctoringModel.php';

    // the number of an attempt
    $check('track id: a whole number, as text or as a number, is kept', ProctoringGuard::trackId('12') === 12 && ProctoringGuard::trackId(7) === 7);
    $check('track id: anything else is 0 (a query is never built from it)', ProctoringGuard::trackId('12abc') === 0 && ProctoringGuard::trackId('../1') === 0 && ProctoringGuard::trackId("1; DROP TABLE x") === 0 && ProctoringGuard::trackId(-3) === ProctoringGuard::trackId(-3) && ProctoringGuard::trackId('-3') === 0 && ProctoringGuard::trackId(2.5) === 0 && ProctoringGuard::trackId(null) === 0 && ProctoringGuard::trackId([1]) === 0);

    // the learner's own attempt
    $given(['/^SELECT idUser FROM learning_testtrack WHERE idTrack = 9$/' => [['idUser' => '5']]]);
    $check('own attempt: yes for the learner who made it', ProctoringGuard::ownsTrack(9, 5) === true);
    $check('own attempt: no for another learner', ProctoringGuard::ownsTrack(9, 6) === false);
    $given([]);
    $check('own attempt: no for an attempt that does not exist, for nobody, and for a number that is not an attempt', ProctoringGuard::ownsTrack(9, 5) === false && ProctoringGuard::ownsTrack(9, 0) === false && ProctoringGuard::ownsTrack(0, 5) === false);

    // who may review
    $given(['/^SELECT tt\.idTrack FROM learning_testtrack tt JOIN core_user u/' => [['idTrack' => 9]]]);
    $check('review: an administrator may, inside the tenant of the learner', ProctoringGuard::canReview(9, 1, '/framework/level/godadmin') === true && strpos(end($GLOBALS['queries']), '/*TENANT:core_user*/') !== false);
    $check('review: a god administrator is not asked about a course', strpos(implode(' ', $GLOBALS['queries']), 'learning_courseuser') === false);
    $given(['/learning_courseuser cu ON cu\.idCourse = o\.idCourse AND cu\.idUser = 4 AND cu\.level >= 4/' => [['idTrack' => 9]]]);
    $check('review: a teacher of the course that holds the test may', ProctoringGuard::canReview(9, 4, '/framework/level/user') === true);
    $check('review: the teacher is found through the test of the attempt and the tenant', strpos(end($GLOBALS['queries']), "o.objectType = 'test' AND o.idResource = tt.idTest") !== false && strpos(end($GLOBALS['queries']), '/*TENANT:core_user*/') !== false);
    $given([]);
    $check('review: a student, or someone from outside the course, may not', ProctoringGuard::canReview(9, 8, '/framework/level/user') === false);
    $check('review: nobody, and no attempt, may not', ProctoringGuard::canReview(9, 0, '/framework/level/godadmin') === false && ProctoringGuard::canReview(0, 1, '/framework/level/godadmin') === false);
    $given(['/^SELECT idUser FROM learning_testtrack WHERE idTrack = 9$/' => [['idUser' => '5']]]);
    $check('read: the learner reads the violations of their own attempt, another student does not', ProctoringGuard::canRead(9, 5, '/framework/level/user') === true && ProctoringGuard::canRead(9, 6, '/framework/level/user') === false);

    // the model
    $model = new ProctoringModel();
    $given([]);
    $check('violation: a kind that is not in the list is refused and nothing is sent', $model->reportViolation('DROP_TABLE', 9) === false && $model->reportViolation("TAB_SWITCHED'; --", 9) === false && $GLOBALS['queries'] === []);
    $check('violation: an attempt that is not a whole number is refused and nothing is sent', $model->reportViolation('TAB_SWITCHED', '9 OR 1=1') === false && $model->reportViolation('TAB_SWITCHED', 0) === false && $GLOBALS['queries'] === []);
    $given([]);
    $check('violation: a good one is recorded with the time of the server, not the one sent', $model->reportViolation('TAB_SWITCHED', 9, '1999-01-01 00:00:00') === true && strpos(end($GLOBALS['queries']), "'1999-01-01") === false && strpos(end($GLOBALS['queries']), date('Y-m-d')) !== false);
    $check('violation: the request to clear the earlier violations is not obeyed', ($model->reportViolation('TAB_SWITCHED', 9, null, true) === true) && strpos(implode(' ', $GLOBALS['queries']), 'DELETE') === false);
    $given([]);
    $model->updateTestIdTrack('9', "x'; DROP TABLE y; --.mp4");
    $check('video path: the text is escaped and the attempt is a whole number', strpos(end($GLOBALS['queries']), "x\\'; DROP TABLE y; --.mp4") !== false && strpos(end($GLOBALS['queries']), 'WHERE idTrack=9') !== false);
    $given([]);
    $check('video path: an attempt that is not a number is refused', $model->updateTestIdTrack('9 OR 1=1', 'a.mp4') === false && $GLOBALS['queries'] === []);
    $given([]);
    $check('violations read: an attempt that is not a number reads nothing', $model->getViolations('9; DROP') === [] && $GLOBALS['queries'] === []);

    // the controller: every endpoint that writes or reads asks the guard first
    $src = file_get_contents(__DIR__ . '/../Features/appLms/controllers/ProctoringController.php');
    foreach (['saverecording' => 'ownTrack', 'reportviolation' => 'ownTrack', 'saveChunk' => 'ownTrack', 'saveChunkPath' => 'ownTrack', 'mergeRecordingChunks' => 'ownTrack', 'getViolations' => 'canRead'] as $method => $guard) {
        preg_match('/function ' . $method . '\([^)]*\)\s*\{(.*?)\n    (?:public|private) function /s', $src, $m);
        $check("controller: $method asks " . $guard . ' before it does anything', isset($m[1]) && strpos($m[1], $guard) !== false);
    }
    $check('controller: the video path lookup is not a page of its own (it is private)', strpos($src, 'private function getProctoringVideoPath') !== false);
    $check('controller: the folder of a chunk is made from a whole number', strpos($src, "\$_REQUEST['idTrack'] = \$this->ownTrack(") !== false);

    echo $failed === 0 ? "all proctoring security checks passed\n" : "$failed failed\n";
    exit($failed === 0 ? 0 : 1);
}
