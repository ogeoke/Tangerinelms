<?php
// Included by course_creator.php: the checks for the optional export of a course draft as a SCORM package, which works only
// when the SCORM Converter plugin is installed. Uses the helpers and fakes defined there.

use Plugin\CourseCreator\Draft\DraftRepository;
use Plugin\CourseCreator\Export\ScormExport;

$exportDraft = [
    'title' => 'Safe handling', 'description' => "This course teaches lifting <b>safely</b>.\n\nIt takes an hour.", 'objectives' => ['Identify risks', 'Lift with <care>', 'Use aids'],
    'modules' => [
        ['title' => 'Why', 'lessons' => [['title' => 'The cost', 'summary' => '', 'body' => "## Cost\n\nInjuries are **expensive**.\n\n- Time\n- Money"], ['title' => 'Not written', 'summary' => '', 'body' => '']]],
        ['title' => 'How', 'lessons' => [['title' => 'Steps <1>', 'summary' => '', 'body' => 'Bend your <script>alert(1)</script> knees.']]],
    ],
    'brief' => 'x', 'audience' => '', 'level' => 'beginner', 'material' => 'SOURCE MATERIAL THAT MUST NOT LEAVE',
];

// --- the course as the converter wants it
$course = ScormExport::course($exportDraft);
check('scorm: the title and the modules keep their order', $course['title'] === 'Safe handling' && array_column($course['modules'], 'title') === ['Why', 'How'] && array_column($course['modules'][0]['lessons'], 'title') === ['The cost', 'Not written']);
check('scorm: the introduction holds the description and the objectives, escaped', strpos($course['intro']['html'], '<p>This course teaches lifting &lt;b&gt;safely&lt;/b&gt;.</p><p>It takes an hour.</p>') !== false && strpos($course['intro']['html'], '<li>Lift with &lt;care&gt;</li>') !== false && $course['intro']['title'] === 'About this course');
check('scorm: lesson text becomes html with headings, bold and lists', strpos($course['modules'][0]['lessons'][0]['html'], '<h3>Cost</h3><p>Injuries are <strong>expensive</strong>.</p><ul><li>Time</li><li>Money</li></ul>') !== false);
check('scorm: a lesson with no text has no html, so the converter leaves it out', $course['modules'][0]['lessons'][1]['html'] === '');
check('scorm: markup typed in a lesson is escaped before it leaves', strpos(json_encode($course), '<script') === false && strpos($course['modules'][1]['lessons'][0]['html'], '&lt;script&gt;') !== false);
check('scorm: the source material never leaves with the course', strpos(json_encode($course), 'SOURCE MATERIAL') === false);

// --- the optional link
$GLOBALS['scormThere'] = false;
$GLOBALS['scormCalls'] = [];
[$service, $provider, $drafts, $limiter, $written] = build();
$provider->reply = $planJson;
$draftId = $service->draftCourse(3, str_repeat('word ', 10), '', 'beginner', 2, 2, '');
$drafts->rows[$draftId]['content'] = $exportDraft;
check('scorm: without the converter the service says so', $service->scormAvailable() === false);
check('scorm: and the export is refused, nothing is called', throws(function () use ($service, $draftId) { $service->exportScorm(3, $draftId, '1.2'); }, RuntimeException::class, 'not installed') && $GLOBALS['scormCalls'] === []);
$GLOBALS['scormThere'] = true;
check('scorm: with the converter the service says so', $service->scormAvailable() === true);
$GLOBALS['audit'] = [];
$made = $service->exportScorm(3, $draftId, '2004');
check('scorm: a draft that is still being edited can be exported, with its edits', $made['lessons'] === 3 && count($GLOBALS['scormCalls']) === 1 && $GLOBALS['scormCalls'][0][0]['title'] === 'Safe handling' && $GLOBALS['scormCalls'][0][2] === 3);
check('scorm: the version is passed on, and anything else becomes 1.2', $GLOBALS['scormCalls'][0][1] === '2004' && (function () use ($service, $draftId) { $service->exportScorm(3, $draftId, 'evil'); return end($GLOBALS['scormCalls'])[1] === '1.2'; })());
$audited = end($GLOBALS['audit'])[1];
check('scorm: the export is audited with counts and no text', $audited['event_type'] === 'course_creator.scorm_exported' && $audited['context']['Lessons'] === '3' && $audited['context']['Left out'] === '1' && strpos(json_encode($audited), 'Injuries') === false);
check('scorm: the export changes nothing in the course or the draft', $written->count() === 0 && $drafts->rows[$draftId]['status'] === 'draft' && $drafts->rows[$draftId]['course_id'] === 0);
check('scorm: another administrator cannot export the draft', throws(function () use ($service, $draftId) { $service->exportScorm(4, $draftId, '1.2'); }, RuntimeException::class, 'not found'));
$qid = $drafts->save(7, 'questions', 3, ['questions' => []], []);
check('scorm: only a course draft can be exported', throws(function () use ($service, $qid) { $service->exportScorm(3, $qid, '1.2'); }, InvalidArgumentException::class, 'Only a course draft'));
$drafts->rows[$draftId]['status'] = 'discarded';
check('scorm: a discarded draft cannot', throws(function () use ($service, $draftId) { $service->exportScorm(3, $draftId, '1.2'); }, InvalidArgumentException::class));
$drafts->rows[$draftId]['status'] = 'used';
$drafts->rows[$draftId]['course_id'] = 88;
$calls = count($GLOBALS['scormCalls']);
$service->exportScorm(3, $draftId, '1.2');
check('scorm: a draft that has already become a course can be exported too', count($GLOBALS['scormCalls']) === $calls + 1);
$drafts->rows[$draftId]['course_id'] = 99;
check('scorm: but not when the course is not one the administrator may use', throws(function () use ($service, $draftId) { $service->exportScorm(3, $draftId, '1.2'); }, RuntimeException::class, 'not found'));

// --- the real link to the plugin, with a stand-in plugin folder
$pluginsDir = sys_get_temp_dir() . '/cc_plugins_' . getmypid() . '_' . bin2hex(random_bytes(3));
mkdir($pluginsDir, 0777, true);
define('_plugins_', $pluginsDir);
$export = new ScormExport();
check('scorm: with no converter folder the default check says no', $export->available() === false && throws(function () use ($export, $exportDraft) { $export->export($exportDraft, 3, '1.2'); }, RuntimeException::class, 'not installed'));
mkdir("$pluginsDir/ScormConverter", 0777, true);
file_put_contents("$pluginsDir/ScormConverter/Plugin.php", '<?php namespace Plugin\ScormConverter; final class Api { public static $on = true; public static $calls = []; public static function available(): bool { return self::$on; } public static function storeCourse(array $course, string $version, int $userId): array { self::$calls[] = [$course, $version, $userId]; return ["token" => str_repeat("b", 32), "url" => "x", "lessons" => 1, "skipped" => [], "bytes" => 1]; } }');
$export = new ScormExport();
check('scorm: with the converter folder present the default check loads it and says yes', $export->available() === true);
$result = $export->export($exportDraft, 3, '2004');
check('scorm: the export goes through the converter\'s door with the course, the version and the administrator', $result['lessons'] === 1 && \Plugin\ScormConverter\Api::$calls[0][1] === '2004' && \Plugin\ScormConverter\Api::$calls[0][2] === 3 && \Plugin\ScormConverter\Api::$calls[0][0]['title'] === 'Safe handling');
\Plugin\ScormConverter\Api::$on = false;
check('scorm: when the converter says it is off, it is not available', (new ScormExport())->available() === false);

// --- the screens
$scormCourseDraft = ['id' => 6, 'course_id' => 0, 'kind' => 'course', 'status' => 'draft', 'created_at' => 'now', 'course' => ['name' => 'C'], 'sources' => ['pasted' => false], 'content' => $exportDraft];
$withScorm = renderView('course', ['token' => 'tok', 'draft' => $scormCourseDraft, 'scorm' => true]);
$withoutScorm = renderView('course', ['token' => 'tok', 'draft' => $scormCourseDraft, 'scorm' => false]);
check('view: the edit page offers the export when the converter is there', strpos($withScorm, 'name="export"') !== false && strpos($withScorm, 'name="scorm_version"') !== false);
check('view: and does not when it is not', strpos($withoutScorm, 'export') === false && strpos($withoutScorm, 'SCORM') === false);
check('view: the export button sits in the same form as the edits, so the edits are saved first', strpos($withScorm, 'name="export"') > strpos($withScorm, 'id="cc-courseform"') && strpos($withScorm, 'name="export"') < strpos($withScorm, '</form>'));
check('view: the first button of the form is still the plain Save, so Enter never calls the AI or exports', strpos($withScorm, 'aria-hidden="true">Save</button>') < strpos($withScorm, 'name="export"') && strpos($withScorm, 'aria-hidden="true">Save</button>') < strpos($withScorm, 'name="write"'));
$made = renderView('draft', ['token' => 'tok', 'scorm' => true, 'draft' => ['course_id' => 88, 'status' => 'used'] + $scormCourseDraft]);
check('view: a made course offers the export as its own small form with the token', strpos($made, 'alms/coursecreator/exportscorm') !== false && strpos($made, 'value="tok"') !== false && strpos($made, 'name="id" value="6"') !== false);
check('view: a made course without the converter does not', strpos(renderView('draft', ['token' => 'tok', 'scorm' => false, 'draft' => ['course_id' => 88, 'status' => 'used'] + $scormCourseDraft]), 'exportscorm') === false);
check('view: a questions draft never offers it', strpos(renderView('draft', ['token' => 'tok', 'scorm' => true, 'draft' => ['id' => 4, 'course_id' => 7, 'kind' => 'questions', 'status' => 'draft', 'created_at' => 'now', 'course' => ['name' => 'C'], 'sources' => [], 'content' => ['questions' => []]]]), 'exportscorm') === false);

// --- the controller
$ctl = (string)file_get_contents(__DIR__ . '/../Features/appLms/admin/controllers/CoursecreatorAlmsController.php');
check('controller: exportscorm needs a posted token first', preg_match('/function exportscorm\(\)\s*\{\s*\$this->post\(\);/', $ctl) === 1);
check('controller: the export is offered only when the converter is there and the administrator may open its pages', strpos($ctl, "checkPerm('view', true, 'scormconverter', 'lms')") !== false && strpos($ctl, 'scormAvailable()') !== false && preg_match('/function exportAndGo.*?scormOffered\(\).*?exportScorm/s', $ctl) === 1);
check('controller: the address from the other plugin is followed only if it is exactly the converter\'s result page', strpos($ctl, 'alms\\/scormconverter\\/result&token=[a-f0-9]{32}$') !== false);
check('controller: saving with the export button saves the edits before exporting', preg_match('/function savecourse\(\)(?:(?!exportAndGo).)*?->saveCourse\(.*?isset\(\$_POST\[.export.\]\).*?exportAndGo/s', $ctl) === 1);

// --- the plugins stay independent
$mentions = [];
foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator((string)realpath(__DIR__ . '/..'), FilesystemIterator::SKIP_DOTS)) as $file) {
    $path = str_replace('\\', '/', $file->getPathname());
    if ($file->isFile() && substr($path, -4) === '.php' && strpos($path, '/tests/') === false && stripos((string)file_get_contents($path), 'ScormConverter') !== false) {
        $mentions[] = basename($path);
    }
}
sort($mentions);
check('plugin: only the export file and the controller\'s address check know the converter exists', $mentions === ['CoursecreatorAlmsController.php', 'ScormExport.php'], implode(', ', $mentions));
check('plugin: the manifest requires the Knowledge AI Assistant only, and lists the SCORM Converter as optional so the plugin manager shows the link without ever blocking on it', (function () { $deps = (array)simplexml_load_file(__DIR__ . '/../manifest.xml')->dependencies->dependency; $required = []; $optional = []; foreach (simplexml_load_file(__DIR__ . '/../manifest.xml')->dependencies->dependency as $d) { if ((string)$d->required === 'true') { $required[] = (string)$d->name; } else { $optional[] = (string)$d->name; } } return [$required, $optional]; })() === [['KnowledgeAssistant'], ['ScormConverter']]);
