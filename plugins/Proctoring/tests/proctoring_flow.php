<?php
// Usage: php plugins/Proctoring/tests/proctoring_flow.php
// Guards against the faults found when a proctored test was taken: the end of the recording being reported many times (the test submitted many times, the
// voice repeating "Recording stopped", a blank result page), slow pages while the video uploads, the dead buttons of the score page and the unclickable
// checkboxes. These read the source files: the real flow needs a browser with a camera.

$root = dirname(__DIR__, 3);
$failed = 0;
$check = static function (string $name, bool $ok) use (&$failed): void {
    echo ($ok ? 'ok   ' : 'FAIL ') . $name . "\n";
    if (!$ok) {
        ++$failed;
    }
};
$read = static function (string $path) use ($root): string {
    return (string) file_get_contents($root . '/' . $path);
};

$js = $read('plugins/Proctoring/proctoring.js');
$check('script: one listener for the messages of the recording window, not one inside another', substr_count($js, 'addEventListener("message"') === 1);
$check('script: the end of the test is sent once (a guard, set again only when saving fails)', strpos($js, 'if (testSubmittedWithRecording) { return; }') !== false && substr_count($js, 'testSubmittedWithRecording = false;') >= 2);
$check('script: the violation checks are started once', strpos($js, 'if (proctoringViolationsStarted) { return; }') !== false);

$ctl = $read('plugins/Proctoring/Features/appLms/controllers/ProctoringController.php');
preg_match('/function saveChunkPath\(\)\s*\{(.*?)\n    \}/s', $ctl, $m);
$check('server: the path of a recording is stored once per attempt and recording', isset($m[1]) && strpos($m[1], 'SELECT id FROM core_chunk_path WHERE idTrack') !== false && strpos($m[1], 'INSERT INTO core_chunk_path') !== false);
preg_match('/function userId\(\)[^{]*\{(.*?)\n    \}/s', $ctl, $m);
$check('server: the session is let go once the user is known, so an upload does not make the next page wait', isset($m[1]) && strpos($m[1], 'releaseSession()') !== false && strpos($ctl, 'SessionManager::getInstance()->getSession()->save()') !== false);

$test = $read('appLms/modules/test/test.php');
preg_match('/function modassignpoint\(\)(.*?)\nfunction importquest/s', $test, $m);
$body = $m[1] ?? '';
$check('score page: the form is closed in both branches (open, it took in the required fields of the layout and could not be submitted)', substr_count($body, "'</form>'") >= 2);

$css = $read('templates/standard/static/style_override.css');
$check('test page: the real checkbox and radio are put over the box that is drawn', strpos($css, '.test_answer_space .answer_question .input-wrapper input[type="checkbox"],') !== false && preg_match('/\.input-wrapper input\[type="radio"\] \{\s*position: absolute !important;\s*top: -3px;\s*left: 30px;\s*width: 20px !important;/', $css) === 1);
foreach (['lms', 'lms_user'] as $layout) {
    $check("layout $layout: the stylesheet address changes every day, so a returning learner gets new rules", strpos($read('templates/standard/layout/' . $layout . '.html.twig'), 'style_override.css?v={{ Template_getVersion() }}.{{ "now"|date("Ymd") }}') !== false);
}

$viewer = $read('plugins/Proctoring/proctoring-viewer.html');
$check('preview window: it never shows the recorded screen (it is on the screen and would film itself); only the camera', strpos($viewer, 'getElementById("proctoringPlayer").srcObject = stream') === false && strpos($viewer, 'new MediaStream(cameraStream.getVideoTracks())') !== false);
$test = $read('appLms/modules/test/do.test.php');
$check('result page: status and figures are in a card with tiles, and the card is closed', strpos($test, 'tr-card tr-final') !== false && substr_count($test, 'tr-final-summary') === 3 && strpos($test, "add('</div></div>', 'content');   // the card") !== false);

// an attempt that was submitted already, asked for again (reload of the result page, Back and Next): its saved result is shown, not an error and a blank page
$GLOBALS['page'] = new class { public $html = ''; public function add($h, $where) { $this->html .= $h; } };
class Lang404 { public function def($k) { return ['_TEST_TOTAL_SCORE' => 'Total score:', '_TEST_REQUIREDSCORE_RESULT' => 'Pass Mark:', '_TEST_FAILED' => 'Not passed', '_TEST_COMPLETED' => 'Test completed', '_TEST_INFO' => 'Info', '_TEST_END_BACKTOLESSON' => 'OK'][$k] ?? $k; } }
class Form { public static function openForm() { return '<form>'; } public static function closeForm() { return '</form>'; } public static function getButton($a, $b, $c) { return '<button>' . $c . '</button>'; } }
class Util { public static function str_replace_once($a, $b, $c) { return $c; } }
function getTitleArea($t) { return '<h1>' . $t . '</h1>'; }
preg_match('/function showSavedResultIfComplete\(.*?\n}\n/s', $test, $fn);
eval($fn[0]);
$obj = (object) ['back_url' => 'index.php'];
$info = ['title' => 'T', 'point_required' => 80, 'point_type' => 0, 'show_score' => 1];
$shown = showSavedResultIfComplete($obj, $info, ['score_status' => 'valid', 'score' => 3], new Lang404());
$check('saved result: a complete attempt shows its status, score and pass mark and a way back', $shown === true && strpos($GLOBALS['page']->html, 'is-failed') !== false && strpos($GLOBALS['page']->html, 'Not passed') !== false && strpos($GLOBALS['page']->html, '>3<') !== false && strpos($GLOBALS['page']->html, '>80<') !== false && strpos($GLOBALS['page']->html, 'already submitted') !== false && strpos($GLOBALS['page']->html, '<button>OK</button>') !== false);
$GLOBALS['page']->html = '';
$check('saved result: an attempt that is not complete is left to the usual error, nothing is shown', showSavedResultIfComplete($obj, $info, ['score_status' => 'doing', 'score' => 0], new Lang404()) === false && $GLOBALS['page']->html === '');
$GLOBALS['page']->html = '';
showSavedResultIfComplete($obj, $info, ['score_status' => 'passed', 'score' => 90], new Lang404());
$check('saved result: a passed attempt is shown as passed', strpos($GLOBALS['page']->html, 'is-passed') !== false && strpos($GLOBALS['page']->html, 'is-failed') === false);
$check('saved result: used where a finished attempt is asked to play and to show its result again', substr_count($test, 'showSavedResultIfComplete(') === 3);

echo $failed === 0 ? "all proctoring flow checks passed\n" : "$failed failed\n";
exit($failed === 0 ? 0 : 1);
