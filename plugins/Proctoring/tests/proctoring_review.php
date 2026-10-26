<?php
// Usage: php plugins/Proctoring/tests/proctoring_review.php
// Tests what happens when an attempt has many violations: flag or fail at the limit chosen in the settings, a decision written once,
// a cleared flag stays cleared, only a flag (never a failure) can be cleared. No database: the queries are recorded and answered with prepared rows.

namespace {
define('PROCTORING_TEST', 1);

$GLOBALS['queries'] = [];
$GLOBALS['answers'] = [];
$GLOBALS['cursor'] = [];
$GLOBALS['affected'] = 1;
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
function sql_affected_rows()
{
    return $GLOBALS['affected'];
}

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
$inserts = static function (): int {
    return count(array_filter($GLOBALS['queries'], static function ($q) { return strpos($q, 'INSERT INTO proctoring_review') === 0; }));
};

require __DIR__ . '/../Features/lib/ProctoringReview.php';

// the settings are cleaned
$check('action: fail is kept, anything else is flag', ProctoringReview::cleanAction('fail') === 'fail' && ProctoringReview::cleanAction('FAIL') === 'flag' && ProctoringReview::cleanAction('x') === 'flag' && ProctoringReview::cleanAction(null) === 'flag');
$check('limit: a whole number from 0 to 1000', ProctoringReview::cleanLimit('10') === 10 && ProctoringReview::cleanLimit(5) === 5 && ProctoringReview::cleanLimit('5000') === 1000 && ProctoringReview::cleanLimit('0') === 0);
$check('limit: anything else is 0 (nothing happens by itself)', ProctoringReview::cleanLimit('-3') === 0 && ProctoringReview::cleanLimit('abc') === 0 && ProctoringReview::cleanLimit('1; DROP') === 0 && ProctoringReview::cleanLimit(null) === 0 && ProctoringReview::cleanLimit([3]) === 0);
$check('settings: without the framework the default is flag at 10', ProctoringReview::settings() === ['action' => 'flag', 'limit' => 10]);

// risk
$check('risk: no violations is none', ProctoringReview::risk(0, 10) === 'none');
$check('risk: below half of the limit is none, half is medium, the limit is high', ProctoringReview::risk(4, 10) === 'none' && ProctoringReview::risk(5, 10) === 'medium' && ProctoringReview::risk(9, 10) === 'medium' && ProctoringReview::risk(10, 10) === 'high' && ProctoringReview::risk(25, 10) === 'high');
$check('risk: without a limit 5 is medium and 10 is high', ProctoringReview::risk(4, 0) === 'none' && ProctoringReview::risk(5, 0) === 'medium' && ProctoringReview::risk(10, 0) === 'high');

// the decision at the limit
$given(['/^SELECT COUNT/' => [['n' => '4']]]);
$r = ProctoringReview::evaluate(9, 'fail', 10);
$check('evaluate: below the limit nothing is decided and the test goes on', $r['status'] === null && $r['terminate'] === false && $r['count'] === 4 && $inserts() === 0);
$given(['/^SELECT COUNT/' => [['n' => '10']]]);
$r = ProctoringReview::evaluate(9, 'flag', 10);
$check('evaluate: at the limit with flag the attempt is flagged and the test goes on', $r['status'] === 'flagged' && $r['terminate'] === false && $inserts() === 1);
$given(['/^SELECT COUNT/' => [['n' => '10']]]);
$r = ProctoringReview::evaluate(9, 'fail', 10);
$check('evaluate: at the limit with fail the attempt is failed and the test must end', $r['status'] === 'failed' && $r['terminate'] === true && $inserts() === 1);
$given(['/^SELECT COUNT/' => [['n' => '14']], '/^SELECT status FROM proctoring_review/' => [['status' => 'failed']]]);
$r = ProctoringReview::evaluate(9, 'fail', 10);
$check('evaluate: a decision is written once (a later violation only updates the count)', $inserts() === 0 && $r['status'] === 'failed' && $r['terminate'] === true && strpos(implode(' ', $GLOBALS['queries']), 'UPDATE proctoring_review SET violations = 14') !== false);
$given(['/^SELECT COUNT/' => [['n' => '14']], '/^SELECT status FROM proctoring_review/' => [['status' => 'cleared']]]);
$r = ProctoringReview::evaluate(9, 'fail', 10);
$check('evaluate: a cleared flag stays cleared, nothing is written and the test is not ended', $r['status'] === 'cleared' && $r['terminate'] === false && $inserts() === 0 && strpos(implode(' ', $GLOBALS['queries']), 'UPDATE') === false);
$given(['/^SELECT COUNT/' => [['n' => '99']]]);
$r = ProctoringReview::evaluate(9, 'fail', 0);
$check('evaluate: limit 0 never decides anything', $r['status'] === null && $r['terminate'] === false && $inserts() === 0);
$given([]);
$r = ProctoringReview::evaluate(0, 'fail', 10);
$check('evaluate: not an attempt, nothing is sent', $r['terminate'] === false && $GLOBALS['queries'] === []);

// the result of the test
$given(['/^SELECT status FROM proctoring_review WHERE testtrack_id = 9$/' => [['status' => 'failed']]]);
$check('isFailed: yes for a failed attempt', ProctoringReview::isFailed(9) === true);
$given(['/^SELECT status FROM proctoring_review WHERE testtrack_id = 9$/' => [['status' => 'flagged']]]);
$check('isFailed: no for a flagged one (it keeps its score)', ProctoringReview::isFailed(9) === false);
$given([]);
$check('isFailed: no for an attempt without a decision, and for no attempt', ProctoringReview::isFailed(9) === false && ProctoringReview::isFailed(0) === false);

// clearing
$given([]);
$GLOBALS['affected'] = 1;
$check('clear: a flag is cleared and only a flag', ProctoringReview::clear(9, 3) === true && strpos(end($GLOBALS['queries']), "AND status = 'flagged'") !== false);
$GLOBALS['affected'] = 0;
$check('clear: a failure (or nothing) is not cleared', ProctoringReview::clear(9, 3) === false);
$given([]);
$check('clear: nobody and no attempt do nothing', ProctoringReview::clear(9, 0) === false && ProctoringReview::clear(0, 3) === false && $GLOBALS['queries'] === []);

// the wiring
$ctl = file_get_contents(__DIR__ . '/../Features/appLms/controllers/ProctoringController.php');
$check('controller: a reported violation is evaluated against the limit and the answer carries terminate', strpos($ctl, 'ProctoringReview::evaluate') !== false && strpos($ctl, "'terminate' =>") !== false);
$test = file_get_contents(__DIR__ . '/../../../appLms/modules/test/do.test.php');
$check('test result: a failed attempt counts as failed whatever the answers were', strpos($test, 'isFailedByProctoring') !== false && strpos($test, "\$next_status = 'failed'") !== false);
$adm = file_get_contents(__DIR__ . '/../Features/appLms/admin/controllers/ProctoringAlmsController.php');
$check('admin: clearing a flag needs a POST and the right to review the attempt', strpos($adm, "REQUEST_METHOD'] === 'POST'") !== false && strpos($adm, 'ProctoringGuard::canReview') !== false);

echo $failed === 0 ? "all proctoring review checks passed\n" : "$failed failed\n";
exit($failed === 0 ? 0 : 1);
}
