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
$check('result page: status and figures are in a card with tiles, and the card is closed', strpos($test, 'tr-card tr-final') !== false && substr_count($test, 'tr-final-summary') === 2 && strpos($test, "add('</div></div>', 'content');   // the card") !== false);

echo $failed === 0 ? "all proctoring flow checks passed\n" : "$failed failed\n";
exit($failed === 0 ? 0 : 1);
