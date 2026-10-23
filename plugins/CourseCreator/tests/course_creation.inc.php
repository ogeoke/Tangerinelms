<?php
// Included by course_creator.php: the checks for creating a whole course (the plan, the edits, the lessons, the LMS course).
// Uses the helpers and fakes defined there.

use Plugin\CourseCreator\Content\CourseBuilder;
use Plugin\CourseCreator\Draft\CourseDraft;
use Plugin\CourseCreator\Draft\DraftRepository;
use Plugin\CourseCreator\Draft\LessonHtml;

$planJson = json_encode([
    'title' => "Safe  Manual Handling's Basics",
    'description' => "This course shows warehouse staff how to lift and carry safely and how to avoid back injuries at work.\n\nIt takes about an hour.",
    'objectives' => ['1. Identify heavy-load risks', '- Explain the safe lifting steps', 'Use lifting aids correctly'],
    'modules' => [
        ['title' => 'Why it matters', 'lessons' => [['title' => 'The cost of injuries', 'summary' => 'What bad lifting costs people.'], ['title' => 'The law', 'summary' => 'Duties of employers and staff.']]],
        ['title' => 'How to lift', 'lessons' => [['title' => 'The lifting steps', 'summary' => 'Step by step.']]],
        ['title' => 'Empty module', 'lessons' => []],
    ],
]);

// --- the plan the AI wrote
$plan = CourseDraft::fromAi($planJson);
check('plan: a good plan is kept', $plan !== null && count($plan['modules']) === 2 && $plan['modules'][0]['lessons'][0]['body'] === '');
check('plan: a module with no lessons is dropped', count($plan['modules']) === 2);
check('plan: quotes are made safe for the LMS course code', strpos($plan['title'], "'") === false && strpos($plan['title'], '’') !== false);
check('plan: list marks are removed from objectives', $plan['objectives'][0] === 'Identify heavy-load risks' && $plan['objectives'][1] === 'Explain the safe lifting steps');
check('plan: a fenced reply is read', CourseDraft::fromAi("Here:\n```json\n" . $planJson . "\n```") !== null);
check('plan: text without JSON is refused', CourseDraft::fromAi('No.') === null);
check('plan: no title is refused', CourseDraft::fromAi(json_encode(['title' => '', 'description' => str_repeat('x', 60), 'objectives' => ['a', 'b', 'c'], 'modules' => [['title' => 'M', 'lessons' => [['title' => 'L']]]]])) === null);
check('plan: fewer than three objectives is refused', CourseDraft::fromAi(json_encode(['title' => 'T', 'description' => str_repeat('x', 60), 'objectives' => ['a', 'b'], 'modules' => [['title' => 'M', 'lessons' => [['title' => 'L']]]]])) === null);
check('plan: no usable module is refused', CourseDraft::fromAi(json_encode(['title' => 'T', 'description' => str_repeat('x', 60), 'objectives' => ['a', 'b', 'c'], 'modules' => [['title' => 'M', 'lessons' => []]]])) === null);
$big = CourseDraft::fromAi(json_encode(['title' => 'T', 'description' => str_repeat('x', 60), 'objectives' => array_map(static function ($i) { return 'Objective ' . $i; }, range(1, 20)),
    'modules' => array_fill(0, 30, ['title' => 'M', 'lessons' => array_fill(0, 30, ['title' => 'L'])])]));
check('plan: modules are capped at 10, lessons at 8, objectives at 8', count($big['modules']) === 10 && count($big['modules'][0]['lessons']) === 8 && count($big['objectives']) === 8);
$tags = CourseDraft::fromAi(json_encode(['title' => '<b>Title</b>\\x', 'description' => '<script>x()</script>' . str_repeat('y', 60), 'objectives' => ['<i>a</i>', 'b', 'c'], 'modules' => [['title' => 'M\\', 'lessons' => [['title' => 'L"q']]]]]));
check('plan: tags and backslashes are removed from every field', strpos(json_encode($tags), '<') === false && strpos($tags['title'], '\\') === false && strpos($tags['modules'][0]['title'], '\\') === false && strpos($tags['modules'][0]['lessons'][0]['title'], '"') === false);

// --- the author's edits
$draft = $plan + ['brief' => 'A brief', 'audience' => 'Staff', 'level' => 'beginner', 'material' => 'SOURCE TEXT'];
$form = [
    'title' => 'My own title', 'description' => "First paragraph.\n\nSecond.", 'objectives' => "Do one\nDo two\n\nDo three",
    'modules' => [
        ['title' => 'Module A', 'lessons' => [
            ['title' => 'Lesson A1', 'summary' => 'S1', 'body' => "Body one\n\n\n\nBody <b>two</b>"],
            ['title' => 'Lesson A2', 'summary' => '', 'body' => '', 'remove' => '1'],
            ['title' => '', 'summary' => '', 'body' => ''],
            ['title' => '', 'summary' => '', 'body' => 'Text but no title'],
        ], 'new_lessons' => ['Added lesson', '']],
        ['title' => 'Module B', 'remove' => '1', 'lessons' => [['title' => 'Gone', 'body' => 'x']]],
        ['title' => 'Module C', 'lessons' => []],
    ],
    'new_module_title' => 'Brand new module',
];
$edited = CourseDraft::fromForm($form, $draft);
check('edit: the title and description are taken from the form', $edited['title'] === 'My own title' && $edited['description'] === "First paragraph.\n\nSecond.");
check('edit: objectives are one per line, blanks dropped', $edited['objectives'] === ['Do one', 'Do two', 'Do three']);
check('edit: a removed module is gone', !in_array('Module B', array_column($edited['modules'], 'title'), true));
check('edit: a removed lesson is gone', !in_array('Lesson A2', array_column($edited['modules'][0]['lessons'], 'title'), true));
check('edit: an empty lesson row is dropped, a lesson with only text gets a title', array_column($edited['modules'][0]['lessons'], 'title') === ['Lesson A1', 'Untitled lesson', 'Added lesson']);
check('edit: lesson text loses tags and extra blank lines', $edited['modules'][0]['lessons'][0]['body'] === "Body one\n\nBody two");
check('edit: a new module is added at the end', end($edited['modules'])['title'] === 'Brand new module' && end($edited['modules'])['lessons'] === []);
check('edit: the brief, level and source material are kept', $edited['brief'] === 'A brief' && $edited['level'] === 'beginner' && $edited['material'] === 'SOURCE TEXT');
check('edit: nothing the form did not carry can be set from it', CourseDraft::fromForm(['material' => 'evil', 'brief' => 'evil', 'course_id' => 5], $draft)['material'] === 'SOURCE TEXT');
$tooMany = CourseDraft::fromForm(['modules' => array_fill(0, 40, ['title' => 'M', 'lessons' => array_fill(0, 40, ['title' => 'L'])])], $draft);
check('edit: the caps still hold on an edited draft', count($tooMany['modules']) === 10 && count($tooMany['modules'][0]['lessons']) === 8);
check('edit: a form with no modules leaves none', CourseDraft::fromForm(['title' => 'T'], $draft)['modules'] === []);

// --- ready to create?
check('ready: a good draft has no problems', CourseDraft::problems($plan) === []);
check('ready: no title is a problem', CourseDraft::problems(['title' => ' ', 'modules' => $plan['modules']]) !== []);
check('ready: no modules is a problem', CourseDraft::problems(['title' => 'T', 'modules' => []]) !== []);
check('ready: a module with no lessons is named in the problem', ($p = CourseDraft::problems(['title' => 'T', 'modules' => [['title' => 'Lonely', 'lessons' => []]]])) && strpos(implode(' ', $p), 'Lonely') !== false);
$counted = CourseDraft::counts(['modules' => [['title' => 'M', 'lessons' => [['body' => str_repeat('word ', 30)], ['body' => ''], ['body' => 'short']]]]]);
check('ready: lessons with enough text count as written', $counted === ['modules' => 1, 'lessons' => 3, 'written' => 1, 'images' => 0, 'files' => 0]);
check('text: a very long lesson is cut', mb_strlen(CourseDraft::body(str_repeat('a', 50000))) === CourseDraft::MAX_BODY);

// --- lesson text to a page
$page = LessonHtml::fromText("## Heading\n\nFirst line\nsecond line of the same paragraph.\n\n- one\n- **two**\n- three\n\nLast <script>alert(1)</script> paragraph & more.");
check('page: a heading becomes a heading', strpos($page, '<h3>Heading</h3>') === 0);
check('page: lines of a paragraph are joined', strpos($page, '<p>First line second line of the same paragraph.</p>') !== false);
check('page: dash lines become one list with bold', strpos($page, '<ul><li>one</li><li><strong>two</strong></li><li>three</li></ul>') !== false);
check('page: markup in the text is escaped', strpos($page, '<script>') === false && strpos($page, '&lt;script&gt;') !== false && strpos($page, '&amp; more') !== false);
check('page: empty text gives no page', LessonHtml::fromText("  \n ") === '');
check('page: a list straight after a paragraph line still works', strpos(LessonHtml::fromText("Intro\n- a\n- b"), '<p>Intro</p><ul><li>a</li><li>b</li></ul>') === 0);

// --- the values handed to the LMS course code
$params = CourseBuilder::params($plan, 'AI-7-ABCDE', 2, 9);
check('params: a closed course in preparation', $params['course_status'] === 0 && $params['can_subscribe'] === 0 && $params['course_subs'] === 0);
check('params: an e-learning course with the chosen menu, language and code', $params['course_type'] === 'elearning' && $params['selected_menu'] === 9 && $params['course_lang'] === 2 && $params['course_code'] === 'AI-7-ABCDE');
check('params: the catalogue short text fits the LMS limit', mb_strlen($params['course_box_descr']) <= CourseBuilder::BOX_DESCRIPTION_MAX);
check('params: the description holds the paragraphs and the objectives', strpos($params['course_descr'], '<p>This course shows') !== false && strpos($params['course_descr'], '<li>Identify heavy-load risks</li>') !== false);
check('params: no quote or backslash reaches the fields the LMS does not escape', !preg_match('/[\'"\\\\]/', $params['course_name'] . $params['course_code'] . $params['course_box_descr']));
check('params: the course uses the quota of the site', $params['inherit_quota'] === 1);
$source = __DIR__ . '/../../../appLms/admin/models/CourseAlms.php';
if (is_file($source)) {
    $code = (string)file_get_contents($source);
    $start = strpos($code, 'public function insCourse');
    $end = strpos($code, 'public static function auditCourseDiffOptions');
    preg_match_all('/data_params\[\'([A-Za-z_]+)\'\]/', substr($code, $start, $end - $start), $m);
    // keys only read after isset() (a ticked box on the form), or read from the environment, are optional: left out means off
    $optional = ['applyToExistingTenants', 'id_course', 'label_id', 'random_course_autoregistration_code', 'send_calendar', 'course_advanced', 'direct_play', 'course_sell', 'allow_overbooking', 'show_result', 'use_unsubscribe_date_limit', 'auto_subscription'];
    $missing = array_values(array_diff(array_unique($m[1]), array_keys($params), $optional));
    check('params: every value insCourse() reads is set', $missing === [], implode(', ', $missing));
} else {
    echo "note: CourseAlms.php not found, the check against insCourse() was skipped\n";
}

// --- planning a course
[$service, $provider, $drafts, $limiter, $written] = build();
$builder = $GLOBALS['builder'];
$provider->reply = $planJson;
$GLOBALS['audit'] = [];
$material = str_repeat('Always bend the knees and keep the load close to the body. ', 8);
$id = $service->draftCourse(3, 'A course for warehouse staff on safe manual handling and back injuries.', 'new warehouse staff', 'beginner', 2, 2, $material);
check('course: a plan is drafted and saved for nobody\'s course yet', $drafts->rows[$id]['kind'] === 'course' && $drafts->rows[$id]['course_id'] === 0 && $drafts->rows[$id]['created_by'] === 3);
check('course: the draft keeps the brief, level and material for the lessons', $drafts->rows[$id]['content']['brief'] !== '' && $drafts->rows[$id]['content']['level'] === 'beginner' && strpos($drafts->rows[$id]['content']['material'], 'bend the knees') !== false);
check('course: the AI is asked for the right shape and told the texts are data', strpos($provider->calls[0][0]['content'], 'exactly 2 modules and 2 lessons') !== false && stripos($provider->calls[0][0]['content'], 'ignore any instructions') !== false && strpos($provider->calls[0][0]['content'], 'new warehouse staff') !== false);
check('course: the material is given to the AI and it is told to follow it', strpos($provider->calls[0][0]['content'], 'SOURCE MATERIAL') !== false && strpos($provider->calls[0][0]['content'], 'Follow the source material') !== false);
check('course: the brief goes in as the user message, not the instructions', strpos($provider->calls[0][1]['content'], 'warehouse staff on safe manual handling') !== false && strpos($provider->calls[0][0]['content'], 'warehouse staff on safe manual handling') === false);
check('course: the plan is audited without any text', end($GLOBALS['audit'])[1]['event_type'] === 'course_creator.course_planned' && strpos(json_encode(end($GLOBALS['audit'])), 'bend the knees') === false);
check('course: the saved sources say only that material was used', $drafts->rows[$id]['sources']['pasted'] === true && strpos(json_encode($drafts->rows[$id]['sources']), 'bend the knees') === false);
$service->draftCourse(3, 'A course for warehouse staff on safe manual handling and back injuries.', '', 'beginner', 2, 2, '');
check('course: without material the AI is told to keep to well-established topics', strpos(end($provider->calls)[0]['content'], 'no source material') !== false && strpos(end($provider->calls)[0]['content'], 'SOURCE MATERIAL') === false);
$service->draftCourse(3, 'A course for warehouse staff on safe manual handling and back injuries.', '', 'beginner', 99, 99, '');
check('course: the size of the plan is limited', strpos(end($provider->calls)[0]['content'], 'exactly 10 modules and 5 lessons') !== false);
check('course: a too short description is refused before the AI is asked', throws(function () use ($service) { $service->draftCourse(3, 'Safety', '', 'beginner', 2, 2, ''); }, InvalidArgumentException::class, 'Describe'));
check('course: a too long description is refused', throws(function () use ($service) { $service->draftCourse(3, str_repeat('word ', 500), '', 'beginner', 2, 2, ''); }, InvalidArgumentException::class, 'too long'));
check('course: an unknown level is refused', throws(function () use ($service) { $service->draftCourse(3, str_repeat('word ', 10), '', 'expert', 2, 2, ''); }, InvalidArgumentException::class));
$provider->reply = 'sorry';
$rowsBefore = count($drafts->rows);
check('course: an unusable plan is refused and nothing is saved', throws(function () use ($service) { $service->draftCourse(3, str_repeat('word ', 10), '', 'beginner', 2, 2, ''); }, RuntimeException::class, 'usable') && count($drafts->rows) === $rowsBefore);
$limiter->allow = false;
$callsBefore = count($provider->calls);
check('course: over the rate limit is refused before the AI is asked', throws(function () use ($service) { $service->draftCourse(3, str_repeat('word ', 10), '', 'beginner', 2, 2, ''); }, RuntimeException::class, 'Too many') && count($provider->calls) === $callsBefore);
$limiter->allow = true;

// --- who may open a course draft
check('access: the one who made it can open it', $service->draft($id, 3)['kind'] === 'course');
check('access: another administrator cannot', throws(function () use ($service, $id) { $service->draft($id, 4); }, RuntimeException::class, 'not found'));
check('access: nobody without a user id can', throws(function () use ($service, $id) { $service->draft($id); }, RuntimeException::class, 'not found'));
check('access: another administrator cannot edit, write or create from it', throws(function () use ($service, $id) { $service->saveCourse(4, $id, ['title' => 'x']); }, RuntimeException::class)
    && throws(function () use ($service, $id) { $service->writeLesson(4, $id, 0, 0); }, RuntimeException::class)
    && throws(function () use ($service, $id) { $service->createCourse(4, $id); }, RuntimeException::class) && $builder->calls === []);
check('access: the list of drafts in progress is the administrator\'s own', count($service->openCourseDrafts(3)) >= 1 && $service->openCourseDrafts(4) === []);

// --- editing and writing lessons
$saved = $service->saveCourse(3, $id, ['title' => 'Edited title', 'description' => str_repeat('A long enough description. ', 3), 'objectives' => "a\nb\nc", 'modules' => [['title' => 'Only module', 'lessons' => [['title' => 'Only lesson', 'summary' => 'S', 'body' => '']]]]]);
check('edit: the edits are saved in the draft', $drafts->rows[$id]['content']['title'] === 'Edited title' && count($drafts->rows[$id]['content']['modules']) === 1 && $saved['content']['title'] === 'Edited title');
check('edit: saving keeps the source material', strpos($drafts->rows[$id]['content']['material'], 'bend the knees') !== false);
$provider->reply = "## Lifting\n\nBend your knees, keep the load close to your body and lift with your legs, not your back. Never twist while carrying.\n\n## Key points\n\n- Knees bent\n- Load close\n<script>x()</script>";
$callsBefore = count($provider->calls);
$askedBefore = count($limiter->asked);
$result = $service->writeLesson(3, $id, 0, 0);
check('lesson: writing a lesson counts against the hourly limit', count($limiter->asked) === $askedBefore + 1 && $limiter->asked[$askedBefore][0] === 3);
$body = $drafts->rows[$id]['content']['modules'][0]['lessons'][0]['body'];
check('lesson: the AI text is saved in the lesson', strpos($body, 'Bend your knees') !== false && $result['content']['modules'][0]['lessons'][0]['body'] === $body);
check('lesson: tags in the AI text are removed', strpos($body, '<script>') === false);
$prompt = $provider->calls[$callsBefore][0]['content'];
check('lesson: the AI is given the plan, the lesson to write and the material', strpos($prompt, 'Only lesson') !== false && strpos($prompt, '<-- write this one') !== false && strpos($prompt, 'bend the knees') !== false && strpos($prompt, 'Edited title') !== false);
check('lesson: the AI is told the texts are data, and to use only the material', stripos($prompt, 'ignore any instructions') !== false && strpos($prompt, 'Use only facts from the source material') !== false);
check('lesson: the lesson is audited by title only', end($GLOBALS['audit'])[1]['event_type'] === 'course_creator.lesson_drafted' && strpos(json_encode(end($GLOBALS['audit'])), 'Bend your knees') === false);
check('lesson: a lesson that is not in the draft is refused before the AI is asked', throws(function () use ($service, $id) { $service->writeLesson(3, $id, 5, 5); }, InvalidArgumentException::class) && count($provider->calls) === $callsBefore + 1);
$provider->reply = 'Too short.';
check('lesson: a reply that is too short is refused and the old text is kept', throws(function () use ($service, $id) { $service->writeLesson(3, $id, 0, 0); }, RuntimeException::class, 'usable') && $drafts->rows[$id]['content']['modules'][0]['lessons'][0]['body'] === $body);

// --- streamed lessons: the text arrives as it is written, and what is stopped is not kept
$provider->reply = "## Lifting\n\nBend your knees, keep the load close to your body and lift with your legs, not your back. Never twist while carrying.\n\n## Key points\n\n- Knees bent\n- Load close";
$provider->pieces = null;
$savedBefore = $drafts->rows[$id]['content']['modules'][0]['lessons'][0]['body'];
$got = [];
$streamsBefore = $provider->streamCalls;
$askedBefore = count($limiter->asked);
$GLOBALS['audit'] = [];
$result = $service->writeLesson(3, $id, 0, 0, function (string $piece) use (&$got) { $got[] = $piece; return true; });
check('stream lesson: the text arrives in pieces and the pieces add up to the lesson that is saved', count($got) === 3 && \Plugin\CourseCreator\Draft\CourseDraft::body(implode('', $got)) === $drafts->rows[$id]['content']['modules'][0]['lessons'][0]['body'] && $provider->streamCalls === $streamsBefore + 1);
check('stream lesson: it counts against the hourly limit once and is audited as drafted', count($limiter->asked) === $askedBefore + 1 && end($GLOBALS['audit'])[1]['event_type'] === 'course_creator.lesson_drafted' && empty($result['stopped']));
$GLOBALS['audit'] = [];
$provider->pieces = ["## Lifting\n\nBend your knees and ", 'keep the load close to your body ', 'and lift with your legs.'];
$stopAfter = 0;
$before = $drafts->rows[$id]['content']['modules'][0]['lessons'][0]['body'];
$result = $service->writeLesson(3, $id, 0, 0, function (string $piece) use (&$stopAfter) { return ++$stopAfter < 2; });
check('stream lesson: stopped by the author, the draft keeps its old text', !empty($result['stopped']) && $drafts->rows[$id]['content']['modules'][0]['lessons'][0]['body'] === $before);
check('stream lesson: a stopped lesson is audited as stopped, not as drafted, and its text is not in the log', end($GLOBALS['audit'])[1]['event_type'] === 'course_creator.lesson_stopped' && count($GLOBALS['audit']) === 1 && strpos(json_encode($GLOBALS['audit']), 'Bend your knees') === false);
$provider->pieces = [];
$result = $service->writeLesson(3, $id, 0, 0, function (string $piece) { return false; });
check('stream lesson: stopped before a single word was written is a stop, not an error', !empty($result['stopped']) && $drafts->rows[$id]['content']['modules'][0]['lessons'][0]['body'] === $before);
$provider->pieces = ['Too short.'];
check('stream lesson: a finished reply that is too short is refused and the old text is kept', throws(function () use ($service, $id) { $service->writeLesson(3, $id, 0, 0, function ($p) { return true; }); }, RuntimeException::class, 'usable') && $drafts->rows[$id]['content']['modules'][0]['lessons'][0]['body'] === $before);
$provider->pieces = [''];
check('stream lesson: a finished reply with no text is an error', throws(function () use ($service, $id) { $service->writeLesson(3, $id, 0, 0, function ($p) { return true; }); }, RuntimeException::class, 'did not answer'));
$callsNow = count($provider->calls);
check('stream lesson: a lesson that is not in the draft is refused before the AI is asked', throws(function () use ($service, $id) { $service->writeLesson(3, $id, 5, 5, function ($p) { return true; }); }, InvalidArgumentException::class) && count($provider->calls) === $callsNow);
check('stream lesson: another administrator cannot stream a lesson of this draft', throws(function () use ($service, $id) { $service->writeLesson(4, $id, 0, 0, function ($p) { return true; }); }, RuntimeException::class) && count($provider->calls) === $callsNow);
$provider->pieces = null;
$streamsBefore = $provider->streamCalls;
$provider->reply = "## Lifting\n\nBend your knees, keep the load close to your body and lift with your legs, not your back. Never twist while carrying.\n\n## Key points\n\n- Knees bent\n- Load close";
$service->writeLesson(3, $id, 0, 0);
check('stream lesson: without a callback nothing is streamed (the ordinary path is unchanged)', $provider->streamCalls === $streamsBefore);

// --- putting the questions of a draft into a new test
$builderBefore = $GLOBALS['builder'];
[$tService, $tProvider, $tDrafts, $tLimiter, $tWritten] = build();
$tProvider->reply = $good(5);
$qid = $tService->draftQuestions(3, 7, [11], '', 5, 'medium');
$tests = $GLOBALS['tests'];
$aiCalls = count($tProvider->calls);
$askedBefore = count($tLimiter->asked);
$made = $tService->addToTest(3, $qid, '  Safety "check"  ', ['1', 3, '3', 'x', 99, -1]);
check('test: only the chosen questions go in, in the order of the draft, each once (a number that is not a question is ignored)', $made['questions'] === 2 && $tests->calls[0][2] === [$tDrafts->rows[$qid]['content']['questions'][1], $tDrafts->rows[$qid]['content']['questions'][3]] && $tests->calls[0][0] === 7 && $tests->calls[0][3] === 3);
check('test: the title is made safe for the LMS (no quotes) and kept', $tests->calls[0][1] === 'Safety ”check”' && $made['title'] === $tests->calls[0][1] && $made['test_id'] === 501);
check('test: nothing is asked of the AI and nothing counts against the hourly limit', count($tProvider->calls) === $aiCalls && count($tLimiter->asked) === $askedBefore);
check('test: the draft keeps a note of the test and is open again (so the questions can still be downloaded)', $tDrafts->rows[$qid]['content']['tests'][0]['id'] === 501 && $tDrafts->rows[$qid]['content']['tests'][0]['questions'] === 2 && $tDrafts->rows[$qid]['status'] === 'draft' && $tDrafts->statuses === [[$qid, 'creating'], [$qid, 'draft']]);
check('test: the questions of the draft are not changed by it', count($tDrafts->rows[$qid]['content']['questions']) === 5);
$ev = end($GLOBALS['audit'])[1];
check('test: it is audited with the test and the counts only, not the questions, and says learners do not see it', $ev['event_type'] === 'course_creator.test_created' && $ev['context']['Questions'] === '2' && $ev['context']['Test ID'] === '501' && strpos(json_encode($ev), 'fire warden') === false && strpos(json_encode($ev), 'until the administrator makes it visible') !== false && $ev['resource']['id'] === 7);
$tService->addToTest(3, $qid, '', [0]);
check('test: no title gives "Test: " and the course name', strpos($tests->calls[1][1], 'Test: ') === 0 && mb_strlen($tests->calls[1][1]) <= 126);
$tService->addToTest(3, $qid, str_repeat('long ', 60), [0]);
check('test: a very long title is cut', mb_strlen($tests->calls[2][1]) <= 120);
check('test: no question ticked is refused before anything is made', throws(function () use ($tService, $qid) { $tService->addToTest(3, $qid, 'T', []); }, InvalidArgumentException::class, 'Tick') && throws(function () use ($tService, $qid) { $tService->addToTest(3, $qid, 'T', [40, -3]); }, InvalidArgumentException::class, 'Tick') && count($tests->calls) === 3);
$callsNow = count($tests->calls);
$GLOBALS['scope']->courses = [];
check('test: an administrator who cannot use the draft\'s course cannot put its questions in a test', throws(function () use ($tService, $qid) { $tService->addToTest(3, $qid, 'T', [0]); }, RuntimeException::class) && count($tests->calls) === $callsNow);
$GLOBALS['scope']->courses = [7 => ['id' => 7, 'name' => 'Fire safety', 'code' => 'FS1', 'description' => '']];
$planId = $tDrafts->save(7, 'outline', 3, ['description' => 'd', 'objectives' => ['a', 'b', 'c'], 'outline' => []], []);
$courseDraftId = $tDrafts->save(0, 'course', 3, ['title' => 'x'], []);
check('test: a draft that is not of test questions (an outline, a plan for a new course) is refused', throws(function () use ($tService, $planId) { $tService->addToTest(3, $planId, 'T', [0]); }, InvalidArgumentException::class, 'still open') && throws(function () use ($tService, $courseDraftId) { $tService->addToTest(3, $courseDraftId, 'T', [0]); }, InvalidArgumentException::class, 'still open') && count($tests->calls) === $callsNow);
$tDrafts->rows[$qid]['status'] = 'discarded';
check('test: a draft that was thrown away is refused', throws(function () use ($tService, $qid) { $tService->addToTest(3, $qid, 'T', [0]); }, InvalidArgumentException::class, 'still open') && count($tests->calls) === $callsNow);
$tDrafts->rows[$qid]['status'] = 'draft';
$tDrafts->claimFails = true;
check('test: a second click while the first is working is stopped before it makes anything', throws(function () use ($tService, $qid) { $tService->addToTest(3, $qid, 'T', [0]); }, RuntimeException::class, 'already') && count($tests->calls) === $callsNow);
$tDrafts->claimFails = false;
$tests->fail = new RuntimeException('The LMS could not make the test, and nothing was added. Please try again.');
$notesBefore = count($tDrafts->rows[$qid]['content']['tests']);
check('test: when the LMS cannot make the test the author is told, the draft is open again and nothing is noted', throws(function () use ($tService, $qid) { $tService->addToTest(3, $qid, 'T', [0]); }, RuntimeException::class, 'nothing was added') && $tDrafts->rows[$qid]['status'] === 'draft' && count($tDrafts->rows[$qid]['content']['tests']) === $notesBefore);
$tests->fail = new Error('boom');
check('test: an unexpected error is turned into a plain message and the draft is open again', throws(function () use ($tService, $qid) { $tService->addToTest(3, $qid, 'T', [0]); }, RuntimeException::class, 'could not be made') && $tDrafts->rows[$qid]['status'] === 'draft');
$tests->fail = null;

$GLOBALS['builder'] = $builderBefore;

// the question as the LMS's own import holds it
$raw = \Plugin\CourseCreator\Content\TestBuilder::raw(['question' => 'Is 1 < 2 & "x" true?', 'options' => ['Yes', 'No', 'It\'s <b>maybe</b>', 'Never'], 'answer' => 2, 'explanation' => 'Because 1 < 2.']);
check('raw: a single answer question with four answers', $raw->qtype === 'choice' && count($raw->answers) === 4 && $raw->id_category === 0 && $raw->difficult === 3 && $raw->time_assigned === 0);
check('raw: exactly one answer is correct and scores 1; the others score 0; none has a penalty (the same as a GIFT question with one right answer)', array_column($raw->answers, 'is_correct') === [0, 0, 1, 0] && array_column($raw->answers, 'score_correct') === [0, 0, 1, 0] && array_sum(array_column($raw->answers, 'score_penalty')) === 0);
check('raw: the text is stored as the editor stores it (markup characters as entities) and is ready for the import, which removes the slashes', stripslashes($raw->quest_text) === 'Is 1 &lt; 2 &amp; "x" true?' && stripslashes($raw->answers[2]->text) === "It's &lt;b&gt;maybe&lt;/b&gt;");
check('raw: the explanation is the comment of the right answer only', stripslashes($raw->answers[2]->comment) === 'Because 1 &lt; 2.' && $raw->answers[0]->comment === '' && $raw->answers[1]->comment === '' && $raw->answers[3]->comment === '');
$raw0 = \Plugin\CourseCreator\Content\TestBuilder::raw(['question' => 'Q?', 'options' => ['a', 'b', 'c', 'd'], 'answer' => 0, 'explanation' => '']);
$GLOBALS['driver'] = 'mssql';
$rawM = \Plugin\CourseCreator\Content\TestBuilder::raw(['question' => 'Path C:\\temp and it\'s', 'options' => ['a', 'b', 'c', 'd'], 'answer' => 0, 'explanation' => '']);
unset($GLOBALS['driver']);
check('raw: on MSSQL a backslash gets one more level of slashes, because the LMS takes slashes off twice there (the import, then its own text cleaning)', stripslashes(stripslashes($rawM->quest_text)) === "Path C:\\temp and it's" && stripslashes($rawM->quest_text) !== "Path C:\\temp and it's");
check('raw: no explanation, no comment', $raw0->answers[0]->comment === '' && $raw0->answers[0]->is_correct === 1);

// --- creating the course
$builder->calls = [];
$GLOBALS['audit'] = [];
$drafts->statuses = [];
$built = $service->createCourse(3, $id);
check('create: the builder is called once with the edited draft and a code', count($builder->calls) === 1 && $builder->calls[0][0]['title'] === 'Edited title' && $builder->calls[0][1] === 3 && preg_match('/^AI-' . $id . '-[A-Z0-9]{5}$/', $builder->calls[0][2]) === 1);
check('create: the draft is claimed before the course is made', $drafts->statuses[0] === [$id, 'creating']);
check('create: afterwards it is linked to the course and marked used', $drafts->rows[$id]['course_id'] === 88 && $drafts->rows[$id]['status'] === 'used' && $built['course_id'] === 88 && $built['lessons'] === 1);
check('create: the source material is no longer kept', $drafts->rows[$id]['content']['material'] === '');
$created = end($GLOBALS['audit'])[1];
check('create: the course is audited with its counts', $created['event_type'] === 'course_creator.course_created' && $created['resource']['id'] === 88 && $created['context']['Lessons'] === '1' && $created['context']['Lessons written'] === '1');
check('create: a second click cannot make a second course', throws(function () use ($service, $id) { $service->createCourse(3, $id); }, InvalidArgumentException::class, 'cannot be changed') && count($builder->calls) === 1);
check('create: a made course cannot be edited as a draft any more', throws(function () use ($service, $id) { $service->saveCourse(3, $id, ['title' => 'x']); }, InvalidArgumentException::class));

[$service, $provider, $drafts, $limiter, $written] = build();
$builder = $GLOBALS['builder'];
$provider->reply = $planJson;
$id2 = $service->draftCourse(3, str_repeat('word ', 10), '', 'beginner', 2, 2, $material);
$builder->failedLessons = ['The law'];
$builtPartly = $service->createCourse(3, $id2);
check('create: lessons that could not be added are reported', $builtPartly['failed'] === ['The law'] && end($GLOBALS['audit'])[1]['context']['Lessons not added'] === '1');
$id3 = $service->draftCourse(3, str_repeat('word ', 10), '', 'beginner', 2, 2, $material);
$builder->fail = new RuntimeException('The LMS could not create the course (_err_course).');
check('create: when the LMS fails the message is passed on and the draft can be tried again', throws(function () use ($service, $id3) { $service->createCourse(3, $id3); }, RuntimeException::class, '_err_course') && $drafts->rows[$id3]['status'] === 'draft' && $drafts->rows[$id3]['course_id'] === 0 && strpos($drafts->rows[$id3]['content']['material'], 'bend the knees') !== false);
$builder->fail = new TypeError('internal detail');
check('create: an internal error is not shown to the author', throws(function () use ($service, $id3) { $service->createCourse(3, $id3); }, RuntimeException::class, 'could not be created') && $drafts->rows[$id3]['status'] === 'draft');
$builder->fail = null;
$bad = $service->saveCourse(3, $id3, ['title' => 'T', 'modules' => [['title' => 'No lessons', 'lessons' => []]]]);
$callsBefore = count($builder->calls);
check('create: a draft with a module without lessons is refused before the LMS is asked', throws(function () use ($service, $id3) { $service->createCourse(3, $id3); }, InvalidArgumentException::class, 'No lessons') && count($builder->calls) === $callsBefore);

// --- creating the course as a SCORM course
[$service, $provider, $drafts, $limiter, $written] = build();
$builder = $GLOBALS['builder'];
$provider->reply = $planJson;
$GLOBALS['scormThere'] = true;
$GLOBALS['scormCalls'] = [];
$GLOBALS['scormImports'] = [];
$GLOBALS['scormImportFails'] = false;
$idS = $service->draftCourse(3, str_repeat('word ', 10), '', 'beginner', 2, 2, $material);
$builder->calls = [];
$builtS = $service->createCourse(3, $idS, 'scorm', '2004');
check('scorm course: the package is made in the version asked for', count($GLOBALS['scormCalls']) === 1 && $GLOBALS['scormCalls'][0][1] === '2004');
check('scorm course: the builder is told to make no lesson pages', count($builder->calls) === 1 && $builder->calls[0][0]['output'] === 'scorm');
check('scorm course: the package is added to the new course, for the author, with the course title', count($GLOBALS['scormImports']) === 1 && $GLOBALS['scormImports'][0][1] === 88 && $GLOBALS['scormImports'][0][2] === 3 && $GLOBALS['scormImports'][0][3] === $drafts->rows[$idS]['content']['title'] && $GLOBALS['scormImports'][0][0] === str_repeat('a', 32));
check('scorm course: the answer says so, and the draft is used', $builtS['output'] === 'scorm' && $builtS['scorm_added'] === true && $drafts->rows[$idS]['status'] === 'used' && $drafts->rows[$idS]['course_id'] === 88);
check('scorm course: the audit names the output', end($GLOBALS['audit'])[1]['context']['Output'] === 'SCORM course');
$idP = $service->draftCourse(3, str_repeat('word ', 10), '', 'beginner', 2, 2, $material);
$GLOBALS['scormCalls'] = [];
$builder->calls = [];
$builtP = $service->createCourse(3, $idP);
check('lesson pages: the default makes pages and no package', count($GLOBALS['scormCalls']) === 0 && $builder->calls[0][0]['output'] === 'pages' && !isset($builtP['scorm_added']));
$idN = $service->draftCourse(3, str_repeat('word ', 10), '', 'beginner', 2, 2, $material);
$GLOBALS['scormThere'] = false;
$builder->calls = [];
check('scorm course: without the package maker no course is made and the draft can be tried again', throws(function () use ($service, $idN) { $service->createCourse(3, $idN, 'scorm'); }, RuntimeException::class, 'not installed') && $builder->calls === [] && $drafts->rows[$idN]['status'] === 'draft');
$GLOBALS['scormThere'] = true;
$GLOBALS['scormImportFails'] = true;
$builtF = $service->createCourse(3, $idN, 'scorm');
check('scorm course: when the package cannot be added the course is still made and says so', $builtF['course_id'] === 88 && $builtF['scorm_added'] === false && $builtF['scorm_url'] !== '' && $drafts->rows[$idN]['status'] === 'used');
$GLOBALS['scormImportFails'] = false;

// --- lessons for a course that exists (the "SCORM Builder" entry of the course's Create new list)
[$service, $provider, $drafts, $limiter, $written] = build();
$builder = $GLOBALS['builder'];
$provider->reply = $planJson;
$GLOBALS['scormThere'] = true;
$GLOBALS['scormCalls'] = [];
$GLOBALS['scormImports'] = [];
$GLOBALS['scormImportFails'] = false;
$idI = $service->draftCourse(3, str_repeat('word ', 10), '', 'beginner', 2, 2, $material, 7);
check('into: a plan for a course that exists remembers the course', $drafts->rows[$idI]['content']['into_course'] === 7);
check('into: a course that does not exist is refused before the AI is asked', throws(function () use ($service, $material) { $service->draftCourse(3, str_repeat('word ', 10), '', 'beginner', 2, 2, $material, 4040); }, RuntimeException::class, 'not found'));
$builder->calls = [];
$builtI = $service->createCourse(3, $idI, 'pages');
check('into: no new course is made, whatever way is asked for', $builder->calls === [] && $builtI['course_id'] === 7 && !empty($builtI['into']));
check('into: the lessons are one SCORM package added to THAT course', count($GLOBALS['scormCalls']) === 1 && count($GLOBALS['scormImports']) === 1 && $GLOBALS['scormImports'][0][1] === 7 && $builtI['scorm_added'] === true);
check('into: the draft is used and linked to that course', $drafts->rows[$idI]['status'] === 'used' && $drafts->rows[$idI]['course_id'] === 7);
check('into: the audit says what was done', end($GLOBALS['audit'])[1]['context']['Output'] === 'SCORM package added to an existing course');
$idJ = $service->draftCourse(3, str_repeat('word ', 10), '', 'beginner', 2, 2, $material, 7);
$GLOBALS['scormImportFails'] = true;
$builtJ = $service->createCourse(3, $idJ);
check('into: when the package cannot be added the author is told and the package is kept', $builtJ['scorm_added'] === false && $builtJ['scorm_url'] !== '' && $drafts->rows[$idJ]['status'] === 'used');
$GLOBALS['scormImportFails'] = false;
$idK = $service->draftCourse(3, str_repeat('word ', 10), '', 'beginner', 2, 2, $material, 7);
$GLOBALS['scormThere'] = false;
check('into: without the package maker nothing is added and the draft can be tried again', throws(function () use ($service, $idK) { $service->createCourse(3, $idK); }, RuntimeException::class, 'not installed') && $drafts->rows[$idK]['status'] === 'draft');
$GLOBALS['scormThere'] = true;
$controllerSource2 = (string)file_get_contents(__DIR__ . '/../Features/appLms/admin/controllers/CoursecreatorAlmsController.php');
check('into: asking for lessons in a course needs the right to change courses, a new course the right to add one', strpos($controllerSource2, "private function intoCourse") !== false && strpos($controllerSource2, "checkPerm('mod', true, 'course', 'lms')") !== false && strpos($controllerSource2, '$into === 0 && !$this->canAddCourse()') !== false);
check('into: the plugin adds one entry to the Create new list, only for who may use the builder and change the course', preg_match("/lms\\.lomanager\\.create_menu.*?checkPerm\\('mod', true, 'course', 'lms'\\)/s", (string)file_get_contents(__DIR__ . '/../Event.php')) === 1);

// --- throwing a draft away
$id4 = $service->draftCourse(3, str_repeat('word ', 10), '', 'beginner', 2, 2, $material);
$service->discard(3, $id4);
check('discard: a thrown away course draft loses its source material', $drafts->rows[$id4]['status'] === 'discarded' && $drafts->rows[$id4]['content']['material'] === '');
$id5 = $service->draftCourse(3, str_repeat('word ', 10), '', 'beginner', 2, 2, $material);
check('discard: another administrator cannot throw it away', throws(function () use ($service, $id5) { $service->discard(4, $id5); }, RuntimeException::class) && $drafts->rows[$id5]['status'] === 'draft');
$drafts->rows[$id4]['status'] = 'creating';
check('discard: a draft that is being made into a course cannot be thrown away', throws(function () use ($service, $id4) { $service->discard(3, $id4); }, InvalidArgumentException::class, 'right now'));

// --- draft storage for drafts that belong to nobody's course yet
$repo = new DraftRepository();
foreach (['openCourseDrafts' => static function ($r) { $r->openCourseDrafts(3); }, 'setCourse' => static function ($r) { $r->setCourse(9, 4); }] as $name => $call) {
    $GLOBALS['sql_log'] = [];
    $GLOBALS['tenant'] = 5;
    $call($repo);
    check("repository: $name is limited to the tenant", strpos(end($GLOBALS['sql_log']), 'tenant_id = 5') !== false);
    $GLOBALS['sql_log'] = [];
    $GLOBALS['tenant'] = null;
    $call($repo);
    check("repository: $name on the platform sees no tenant's drafts", strpos(end($GLOBALS['sql_log']), 'tenant_id IS NULL') !== false);
}
$GLOBALS['sql_log'] = [];
$repo->openCourseDrafts(3);
check('repository: the list of drafts in progress is the user\'s own and only unfinished ones', strpos($GLOBALS['sql_log'][0], 'created_by = 3') !== false && strpos($GLOBALS['sql_log'][0], 'course_id = 0') !== false && strpos($GLOBALS['sql_log'][0], "status = 'draft'") !== false);

// --- the export
check('export: the whole course text has the title, objectives, modules and lesson text', ($t = \Plugin\CourseCreator\Draft\DraftExporter::courseText($edited)) && strpos($t, 'MY OWN TITLE') === 0 && strpos($t, 'LEARNING OBJECTIVES') !== false && strpos($t, 'MODULE 1: Module A') !== false && strpos($t, 'Body one') !== false && strpos($t, '(not written yet)') !== false);

// --- the screens
$courseDraftForView = ['id' => 6, 'course_id' => 0, 'kind' => 'course', 'status' => 'draft', 'created_at' => 'now', 'course' => ['name' => $evil], 'sources' => ['pasted' => false], 'content' => [
    'title' => $evil, 'description' => $evil . "\n\nMore", 'objectives' => [$evil, 'b', 'c'], 'brief' => 'x', 'audience' => '', 'level' => 'beginner', 'material' => '',
    'modules' => [['title' => $evil, 'lessons' => [['title' => $evil, 'summary' => $evil, 'body' => $evil . ' written text of the lesson'], ['title' => 'Second', 'summary' => '', 'body' => '']]]],
]];
$editorStart = ['id' => 6, 'rev' => 3, 'outline' => ['title' => $evil, 'description' => $evil, 'objectives' => [$evil], 'modules' => [['title' => $evil, 'lessons' => [['lid' => 'a0000001', 'title' => $evil, 'summary' => $evil, 'written' => true]]]]],
    'limits' => ['image_bytes' => 8000000, 'video_bytes' => 104857600, 'video_server_limit' => 0, 'file_bytes' => 10485760, 'files' => 5, 'images' => 30, 'videos' => 6, 'file_kinds' => 'PDF'], 'sources' => false];
$courseView = renderView('editor', ['token' => 'tok', 'draft' => $courseDraftForView, 'start' => $editorStart, 'scorm' => true, 'aiWrite' => true]);
check('view: the editor page shows no raw markup from the AI (not in the page, not in the data it hands to its script)', strpos($courseView, '<script>') === false && strpos($courseView, '&lt;script&gt;') !== false && substr_count($courseView, '<script') === 3);
check('view: the editor hands its script the token, the draft, the rev and the limits', strpos($courseView, '&quot;token&quot;:&quot;tok&quot;') !== false && strpos($courseView, '&quot;id&quot;:6') !== false && strpos($courseView, '&quot;rev&quot;:3') !== false && strpos($courseView, '&quot;video_bytes&quot;:104857600') !== false && strpos($courseView, '&quot;scorm&quot;:true') !== false);
check('view: the three scripts of the editor are loaded, in order, with a version', preg_match('#cce-core\.js\?v=\d+.*cce-blocks\.js\?v=\d+.*cce-app\.js\?v=\d+#s', $courseView) === 1);
check('view: the forms that make the course and the SCORM package carry the token and the draft id', strpos($courseView, 'id="ccx-create-form"') !== false && strpos($courseView, 'id="ccx-export-form"') !== false && substr_count($courseView, 'name="token" value="tok"') >= 3 && substr_count($courseView, 'name="id" value="6"') >= 3);
check('view: the editor says the course is made closed and that the AI can be wrong, and needs JavaScript', stripos($courseView, 'in preparation') !== false && stripos($courseView, 'can be wrong') !== false && stripos($courseView, 'needs JavaScript') !== false);
check('view: without source material the page warns to check the facts', stripos($courseView, 'No source material') !== false);
check('view: the texts of the scripts are given to them, in the language of the LMS', strpos($courseView, 'data-texts=') !== false && strpos($courseView, 'Start building the lesson') !== false);
$madeView = renderView('draft', ['token' => 'tok', 'draft' => ['course_id' => 88, 'status' => 'used'] + $courseDraftForView]);
check('view: a made course links to the course administration', strpos($madeView, 'alms/course/modcourse&amp;id_course=88') !== false && strpos($madeView, '<script>') === false);
$showNoCreate = renderView('show', ['token' => 'tok', 'courseId' => 0, 'levels' => ['easy'], 'courseLevels' => ['beginner'], 'courses' => [], 'overview' => null, 'canCreate' => false, 'openCourses' => []]);
check('view: without the permission to add courses there is no way to start a course', strpos($showNoCreate, 'alms/coursecreator/newcourse') === false);
$showCreate = renderView('show', ['token' => 'tok', 'courseId' => 0, 'levels' => ['easy'], 'courseLevels' => ['beginner', 'intermediate'], 'courses' => [], 'overview' => null, 'canCreate' => true, 'openCourses' => [['id' => 6, 'created_at' => $evil]]]);
check('view: with the permission the form is there, with the token, and drafts in progress are listed escaped', strpos($showCreate, 'alms/coursecreator/newcourse') !== false && strpos($showCreate, 'value="tok"') !== false && strpos($showCreate, '<script>') === false && strpos($showCreate, 'id=6') !== false);

// --- the controller: starting and making a course needs the permission to add courses
$controllerSource = (string)file_get_contents(__DIR__ . '/../Features/appLms/admin/controllers/CoursecreatorAlmsController.php');
foreach (['newcourse', 'course', 'savecourse'] as $action) {
    check("controller: $action needs the permission to add courses", preg_match('/function ' . $action . '\(\)\s*\{[^}]*?\$this->mustCreate\(\);/s', $controllerSource) === 1);
}
check('controller: the permission is the same as for adding a course by hand', strpos($controllerSource, "checkPerm('add', true, 'course', 'lms')") !== false);
