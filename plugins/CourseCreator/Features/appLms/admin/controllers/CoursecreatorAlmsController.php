<?php

defined('IN_TANGERINE365') or exit('Direct access is forbidden');

use Plugin\CourseCreator\Draft\DraftExporter;
use Plugin\CourseCreator\Draft\DraftRepository;
use Plugin\CourseCreator\Service\CourseCreatorService;
use Plugin\CourseCreator\Service\LessonEditor;
use Plugin\CourseCreator\Service\RevisionConflict;

/**
 * The Course Creator screen for administrators: pick a course, choose the lessons (or paste text), ask for test questions or a
 * description, then review, download, use or discard the drafts. Or ask for a whole new course: the AI plans it, the author
 * edits the plan and the lesson texts, and creates the course (closed, in preparation) when it is right. A draft is never put
 * into a test automatically.
 */
class CoursecreatorAlmsController extends AlmsController
{
    public const mod_name = 'coursecreator';

    protected $model;

    public function init()
    {
        \Plugin\CourseCreator\Plugin::bootstrap();
        if (!\Plugin\CourseCreator\Plugin::isAvailable()) {
            http_response_code(403);
            exit('Access denied.');
        }
        if (!checkPerm('view', true, self::mod_name, 'lms')) {
            $this->deny('view');
        }
        $this->model = new CoursecreatorAlms();
    }

    public function viewPath()
    {
        return _plugins_ . '/CourseCreator/Features/appLms/admin/views';
    }

    /** The start page: the course list; with a course, its lessons and drafts. */
    public function show()
    {
        $courseId = (int)\Tangerine365\lib\Get::req('course_id', DOTY_INT, 0);
        $service = new CourseCreatorService();
        $section = (string)\Tangerine365\lib\Get::req('section', DOTY_ALPHANUM, '');
        $params = [
            'section' => in_array($section, ['questions', 'faqs'], true) ? $section : '',
            'testId' => (int)\Tangerine365\lib\Get::req('test_id', DOTY_INT, 0),
            'faqId' => (int)\Tangerine365\lib\Get::req('faq_id', DOTY_INT, 0),
            'overview' => null, 'token' => $this->token(), 'courseId' => $courseId,
            'levels' => array_keys(CourseCreatorService::LEVELS), 'courseLevels' => CourseCreatorService::COURSE_LEVELS,
            'unanswered' => null, 'canCreate' => $this->canCreate(), 'openCourses' => $this->canCreate() ? $service->openCourseDrafts($this->userId()) : [],
            'into' => 0, 'intoName' => '',
            // opened from the SCORM Builder entry of a course: first a choice (an AI SCORM course or an AI test), then the page of the choice ('course' = the planner)
            'mode' => (string)\Tangerine365\lib\Get::req('mode', DOTY_ALPHANUM, '') === 'course' ? 'course' : '',
        ];
        // opened from "SCORM Builder" in the Create new list of a course: the lessons are for that course
        $into = $courseId > 0 ? 0 : $this->intoCourse((int)\Tangerine365\lib\Get::req('into', DOTY_INT, 0));
        if ($into > 0) {
            try {
                $params['into'] = $into;
                $params['intoName'] = (string)$service->overview($into)['course']['name'];
            } catch (\RuntimeException $e) {
                $params['into'] = 0;
                UIFeedback::error($this->e($this->t($e->getMessage())));
            }
        }
        if ($courseId > 0) {
            try {
                $params['overview'] = $service->overview($courseId);
                $params['unanswered'] = $service->unansweredQuestions($courseId);
            } catch (\RuntimeException $e) {
                UIFeedback::error($this->e($this->t($e->getMessage())));
            }
        }
        $this->flash();
        $this->render('show', $params);
    }

    public function questions()
    {
        $this->post();
        $courseId = (int)\Tangerine365\lib\Get::req('course_id', DOTY_INT, 0);
        $this->run($courseId, 'draft', function (CourseCreatorService $service, int $userId) use ($courseId) {
            return $service->draftQuestions($userId, $courseId, $this->lessonIds(), (string)($_POST['pasted'] ?? ''), (int)($_POST['count'] ?? 5), (string)($_POST['level'] ?? 'medium'), (int)($_POST['test_id'] ?? 0), is_array($_POST['types'] ?? null) ? array_values(array_filter($_POST['types'], 'is_string')) : []);
        }, 'questions');
    }

    /** Asks the AI to plan a whole new course. */
    public function newcourse()
    {
        $this->post();
        $this->mustCreate();
        $into = $this->intoCourse((int)($_POST['into_course'] ?? 0));
        if ($into === 0 && !$this->canAddCourse()) {
            $this->deny('create');
        }
        $this->run($into, 'course', function (CourseCreatorService $service, int $userId) use ($into) {
            return $service->draftCourse($userId, (string)($_POST['brief'] ?? ''), (string)($_POST['audience'] ?? ''), (string)($_POST['level'] ?? 'intermediate'), (int)($_POST['modules'] ?? 3), (int)($_POST['lessons'] ?? 3), (string)($_POST['material'] ?? ''), $into, !empty($_POST['lock']));
        }, 'course_plan');
    }

    /** The edit page of a course draft: every title and text can be changed, lessons written by the AI one at a time. */
    public function course()
    {
        $this->mustCreate();
        $id = (int)\Tangerine365\lib\Get::req('id', DOTY_INT, 0);
        try {
            $draft = (new CourseCreatorService())->draft($id, $this->userId());
        } catch (\RuntimeException $e) {
            $this->redirect('show', ['error' => $this->t($e->getMessage())]);
        }
        if ($draft['kind'] !== DraftRepository::KIND_COURSE) {
            $this->redirect('draft', ['id' => $id]);
        }
        if ($draft['course_id'] > 0 || $draft['status'] !== DraftRepository::STATUS_DRAFT) {
            $this->redirect('draft', ['id' => $id]);
        }
        $this->flash();
        try {
            $start = (new LessonEditor())->open($this->userId(), $id);
        } catch (\RuntimeException | \InvalidArgumentException $e) {
            $this->redirect('show', ['error' => $this->t($e->getMessage())]);
        }
        $this->render('editor', ['draft' => $draft, 'start' => $start, 'token' => $this->token(), 'scorm' => $this->scormOffered(), 'aiWrite' => true, 'streaming' => \Plugin\KnowledgeAssistant\Core\Support\Settings::streamingEnabled()]);
    }

    /** What every call of the editor answers: JSON, with a status that says whether it worked, a conflict (409) or a request that cannot be done (422). */
    private function editorCall(callable $call): void
    {
        try {
            $payload = $call();
            http_response_code(200);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['ok' => true] + $payload, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
        } catch (RevisionConflict $e) {
            http_response_code(409);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['ok' => false, 'conflict' => true, 'message' => $this->t($e->getMessage())]);
        } catch (\Plugin\KnowledgeAssistant\Core\Ai\AiException | \InvalidArgumentException | \RuntimeException $e) {
            http_response_code(422);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['ok' => false, 'message' => $this->t($e->getMessage())], JSON_UNESCAPED_UNICODE);
        } catch (\Throwable $e) {
            $this->logFailure($e, 'editor');
            http_response_code(503);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['ok' => false, 'message' => $this->t('That could not be done right now. Please try again later.')], JSON_UNESCAPED_UNICODE);
        }
        exit;
    }

    /** One lesson for the editor: its blocks, its media and what its blocks still need. */
    public function editorlesson()
    {
        $this->mustCreate();
        $this->editorCall(function (): array {
            return ['lesson' => (new LessonEditor())->lesson($this->userId(), (int)\Tangerine365\lib\Get::req('id', DOTY_INT, 0), (string)\Tangerine365\lib\Get::req('lid', DOTY_ALPHANUM, ''))];
        });
    }

    /**
     * Saves what the editor changed: one lesson (what=lesson) or the outline (what=outline). The rev says which version of the draft the editor saw.
     * What is saved travels as one field, "payload": the data as JSON, written in base64. The LMS filters every value of a request (it takes tags out and
     * puts backslashes before quotes), which would spoil the text of a lesson; base64 passes through that filter as it is.
     */
    public function editorsave()
    {
        $this->post();
        $this->mustCreate();
        $this->editorCall(function (): array {
            $id = (int)\Tangerine365\lib\Get::req('id', DOTY_INT, 0);
            $rev = isset($_POST['rev']) && is_numeric($_POST['rev']) ? (int)$_POST['rev'] : -1;
            $data = $this->postedPayload();
            $editor = new LessonEditor();
            if (($_POST['what'] ?? '') === 'outline') {
                return $editor->saveOutline($this->userId(), $id, $rev, $data);
            }
            if (($_POST['what'] ?? '') === 'lesson') {
                $title = isset($data['title']) && is_string($data['title']) ? $data['title'] : null;
                $summary = isset($data['summary']) && is_string($data['summary']) ? $data['summary'] : null;

                return ['lesson' => $editor->saveLesson($this->userId(), $id, $rev, (string)($data['lid'] ?? ''), $title, $summary, is_array($data['blocks'] ?? null) ? $data['blocks'] : [])];
            }

            throw new \InvalidArgumentException($this->t('That request was not understood.'));
        });
    }

    /** the "payload" field of a request: JSON in base64, at most 2 MB (see editorsave) */
    private function postedPayload(): array
    {
        $raw = (string)($_POST['payload'] ?? '');
        $json = strlen($raw) <= 2800000 ? base64_decode($raw, true) : false;
        $data = $json === false ? null : json_decode($json, true);
        if (!is_array($data)) {
            throw new \InvalidArgumentException($this->t('What the editor sent could not be read. Reload the page and try again.'));
        }

        return $data;
    }

    /** A picture, a video or a file added to a lesson (one file in $_FILES['file']). */
    public function editorupload()
    {
        $this->post();
        $this->mustCreate();
        @set_time_limit(300);
        $this->editorCall(function (): array {
            $upload = is_array($_FILES['file'] ?? null) ? $_FILES['file'] : ['error' => UPLOAD_ERR_NO_FILE];
            if (is_array($upload['error'] ?? null)) {
                throw new \InvalidArgumentException($this->t('Send one file at a time.'));
            }
            if (($upload['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_OK && empty($upload['tmp_name'])) {
                throw new \InvalidArgumentException($this->t('No file was sent.'));
            }
            if (($upload['error'] ?? 0) === UPLOAD_ERR_OK && !is_uploaded_file((string)$upload['tmp_name'])) {
                throw new \InvalidArgumentException($this->t('The file could not be received. Please try again.'));
            }

            return ['media' => (new LessonEditor())->upload($this->userId(), (int)\Tangerine365\lib\Get::req('id', DOTY_INT, 0), (string)($_POST['lid'] ?? ''), (string)($_POST['kind'] ?? ''), $upload)];
        });
    }

    /** A picture made with AI from the author's description, added to a lesson of the draft like an uploaded one. */
    public function editorpicture()
    {
        $this->post();
        $this->mustCreate();
        @set_time_limit(180);
        $this->editorCall(function (): array {
            return ['media' => (new LessonEditor())->generatePicture($this->userId(), (int)\Tangerine365\lib\Get::req('id', DOTY_INT, 0), (string)($_POST['lid'] ?? ''), (string)($_POST['subject'] ?? ''))];
        });
    }

    /** A picture, video or file of the author's own draft, for the editor (never at a public address). A video can be played and skipped through. */
    public function editormedia()
    {
        $this->mustCreate();
        try {
            $media = (new LessonEditor())->media($this->userId(), (int)\Tangerine365\lib\Get::req('id', DOTY_INT, 0), (string)\Tangerine365\lib\Get::req('kind', DOTY_ALPHANUM, ''), (string)\Tangerine365\lib\Get::req('k', DOTY_ALPHANUM, ''));
        } catch (\RuntimeException | \InvalidArgumentException $e) {
            $media = null;
        }
        if ($media === null) {
            http_response_code(404);
            exit('Not found.');
        }
        header('X-Content-Type-Options: nosniff');
        header('Cache-Control: private, max-age=300');
        header('Content-Type: ' . $media['mime']);
        if (isset($media['bytes'])) {
            if ($media['mime'] !== 'image/jpeg') {
                header('Content-Disposition: attachment; filename="' . preg_replace('/[^A-Za-z0-9._-]+/', '_', (string)$media['name']) . '"');
            }
            header('Content-Length: ' . strlen($media['bytes']));
            echo $media['bytes'];
            exit;
        }
        $size = (int)filesize($media['path']);
        $start = 0;
        $end = $size - 1;
        header('Accept-Ranges: bytes');
        if (preg_match('/^bytes=(\d*)-(\d*)$/', (string)($_SERVER['HTTP_RANGE'] ?? ''), $m) && ($m[1] !== '' || $m[2] !== '')) {
            $start = $m[1] === '' ? max(0, $size - (int)$m[2]) : (int)$m[1];
            $end = $m[1] === '' || $m[2] === '' ? $size - 1 : min((int)$m[2], $size - 1);
            if ($start > $end || $start >= $size) {
                http_response_code(416);
                header('Content-Range: bytes */' . $size);
                exit;
            }
            http_response_code(206);
            header('Content-Range: bytes ' . $start . '-' . $end . '/' . $size);
        }
        header('Content-Length: ' . ($end - $start + 1));
        $handle = fopen($media['path'], 'rb');
        fseek($handle, $start);
        $left = $end - $start + 1;
        while ($left > 0 && !feof($handle)) {
            $chunk = fread($handle, min(262144, $left));
            if ($chunk === false || $chunk === '') {
                break;
            }
            echo $chunk;
            $left -= strlen($chunk);
            flush();
        }
        fclose($handle);
        exit;
    }

    /** The page a lesson's saved blocks make, to show in the editor as a learner would see it. */
    public function editorpreview()
    {
        $this->mustCreate();
        $id = (int)\Tangerine365\lib\Get::req('id', DOTY_INT, 0);
        try {
            $body = (new LessonEditor())->preview($this->userId(), $id, (string)\Tangerine365\lib\Get::req('lid', DOTY_ALPHANUM, ''), static function (string $kind, string $key) use ($id): ?string {
                return 'index.php?r=alms/coursecreator/editormedia&id=' . $id . '&kind=' . rawurlencode($kind) . '&k=' . rawurlencode($key);
            });
        } catch (\RuntimeException | \InvalidArgumentException $e) {
            http_response_code(404);
            exit('Not found.');
        }
        header('Content-Type: text/html; charset=utf-8');
        header('X-Content-Type-Options: nosniff');
        // the preview is the lesson only: its own styles and the author's own media, and the two video sites; nothing else may load or run
        header("Content-Security-Policy: default-src 'none'; img-src 'self'; media-src 'self'; style-src 'unsafe-inline'; frame-src https://www.youtube-nocookie.com https://player.vimeo.com; base-uri 'none'; form-action 'none'");
        echo '<!doctype html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>' . $this->e($this->t('Preview')) . '</title>'
            . '<style>body{margin:0;padding:28px 22px;background:#fff;font-family:system-ui,-apple-system,"Segoe UI",Roboto,sans-serif}</style></head><body>'
            . ($body !== '' ? $body : '<p style="color:#6b756f;text-align:center;margin-top:60px">' . $this->e($this->t('Nothing to show yet. Add a block and fill it in.')) . '</p>') . '</body></html>';
        exit;
    }

    /** Makes the course from the draft (closed, in preparation); the editor has already saved everything. */
    /**
     * Opens the lessons of a SCORM item of a course again (the Edit lessons button of the importer page of the item): a copy of the lessons becomes a new draft in the
     * editor. The item in the course is not changed until the author presses Update there.
     */
    public function reopen()
    {
        $this->mustCreate();
        $course = $this->intoCourse((int)\Tangerine365\lib\Get::req('into', DOTY_INT, 0));
        $item = (int)\Tangerine365\lib\Get::req('item', DOTY_INT, 0);
        if ($course <= 0 || $item <= 0) {
            $this->redirect('show', ['error' => $this->t('That item could not be opened.')]);
        }
        try {
            $id = (new CourseCreatorService())->reopenItem($this->userId(), $course, $item);
            $this->redirect('course', ['id' => $id, 'ok' => $this->t('The lessons are open. Nothing changes in the course until you press Update the item in the course.')]);
        } catch (\Plugin\KnowledgeAssistant\Core\Ai\AiException | \InvalidArgumentException | \RuntimeException $e) {
            $this->redirect('show', ['into' => $course, 'error' => $this->t($e->getMessage())]);
        } catch (\Throwable $e) {
            $this->logFailure($e, 'item_reopen');
            $this->redirect('show', ['into' => $course, 'error' => $this->t('That could not be done right now. Please try again later.')]);
        }
    }

    public function editorcreate()
    {
        $this->post();
        $this->mustCreate();
        $id = (int)\Tangerine365\lib\Get::req('id', DOTY_INT, 0);
        try {
            $into = (int)((new CourseCreatorService())->draft($id, $this->userId())['content']['into_course'] ?? 0);
        } catch (\RuntimeException $e) {
            $into = 0;
        }
        // lessons for a course that exists need the right to change courses; a new course needs the right to add one
        if (($into > 0 && !checkPerm('mod', true, 'course', 'lms')) || ($into === 0 && !$this->canAddCourse())) {
            $this->deny('create');
        }
        try {
            $output = (string)\Tangerine365\lib\Get::req('as', DOTY_ALPHANUM, 'scorm') === 'pages' ? 'pages' : 'scorm';
            $built = (new CourseCreatorService())->createCourse($this->userId(), $id, $output, (string)\Tangerine365\lib\Get::req('scorm_version', DOTY_MIXED, '1.2'));
            if (!empty($built['into']) && !empty($built['scorm_added'])) {
                // lessons added to a course that exists: back to the learning objects of the course, with the message shown there (as the built-in object types do)
                \Tangerine365\lib\Session\SessionManager::getInstance()->getSession()->set('cc_flash', $this->createdMessage($built));
                \Util::jump_to('index.php?r=lms/lomanager/show');
            }
            $this->redirect('draft', ['id' => $id, 'ok' => $this->createdMessage($built)]);
        } catch (\Plugin\KnowledgeAssistant\Core\Ai\AiException | \InvalidArgumentException | \RuntimeException $e) {
            $this->problem($e, 'course_create', 0);
            $this->redirect('course', ['id' => $id, 'error' => $this->t($e->getMessage())]);
        } catch (\Throwable $e) {
            $this->logFailure($e, 'course_create');
            $this->redirect('course', ['id' => $id, 'error' => $this->t('That could not be done right now. Your changes were saved. Please try again later.')]);
        }
    }

    /** Makes a SCORM package of the draft and goes to the converter's page for it. */
    public function editorexport()
    {
        $this->post();
        $this->mustCreate();
        $id = (int)\Tangerine365\lib\Get::req('id', DOTY_INT, 0);
        try {
            $this->exportAndGo(new CourseCreatorService(), $id);
        } catch (\InvalidArgumentException | \RuntimeException $e) {
            $this->redirect('course', ['id' => $id, 'error' => $this->t($e->getMessage())]);
        }
    }

    /** the message after a course was made from a draft */
    /** a learning object is hidden from learners only while Content Approval is on and has not approved it: say so when that plugin is on */
    private function approvalNote(): string
    {
        try {
            $plugin = new \PluginManager('Contentapproval');

            return $plugin::is_plugin_active('Contentapproval') ? ' ' . $this->t('Content Approval is on, so a super administrator must approve it before learners see it.') : '';
        } catch (\Throwable $e) {
            return '';
        }
    }

    private function createdMessage(array $built): string
    {
        if (!empty($built['into'])) {
            if (!empty($built['replaced']) && !empty($built['scorm_added'])) {
                return $this->t('The item in the course was updated with your changes. Learners who played it before begin the updated lessons from the start.');
            }

            return $built['scorm_added']
                ? $this->t('The lessons were added to the course as a SCORM package. You will find it at the end of the list, and you can move it with the other objects.')
                : $this->t('The SCORM package could not be added to the course yet. It is kept on the SCORM page, where you can download it or add it to the course again.');
        }
        if (($built['output'] ?? '') === 'scorm') {
            return $this->t('The course was created in preparation status, closed to learners.')
                . ' ' . ($built['scorm_added']
                    ? $this->t('Its lessons are one SCORM package in the course, tracked by the LMS like any SCORM package.')
                    : $this->t('The SCORM package could not be added to the course yet. It is kept on the SCORM page, where you can download it or add it to the course again.'));
        }

        return $this->t('The course was created in preparation status, closed to learners.')
            . ($built['failed'] ? ' ' . $this->t('These lessons could not be added: {lessons}.', ['{lessons}' => implode(', ', $built['failed'])]) : '')
            . (!empty($built['images_failed']) ? ' ' . $this->t('{n} picture(s) could not be added; add them in the course administration.', ['{n}' => (int)$built['images_failed']]) : '')
            . (!empty($built['files_failed']) ? ' ' . $this->t('{n} file(s) could not be added; add them in the course administration.', ['{n}' => (int)$built['files_failed']]) : '');
    }

    /**
     * Writes one lesson with the AI, as the editor's "Write with AI" asks (the editor has saved its changes first). The text appears as it is written when
     * the site allows streaming; the lesson's blocks are replaced by the text, except what is not text (pictures, videos and the like), which stays.
     */
    public function editorwrite()
    {
        $this->post();
        $this->mustCreate();
        $id = (int)\Tangerine365\lib\Get::req('id', DOTY_INT, 0);
        $emitter = \Plugin\KnowledgeAssistant\Core\Support\Settings::streamingEnabled() ? new \Plugin\KnowledgeAssistant\Core\Stream\SseEmitter() : null;
        try {
            $service = new CourseCreatorService();
            $lid = (string)($_POST['lid'] ?? '');
            $at = \Plugin\CourseCreator\Draft\Editor::find($service->draft($id, $this->userId())['content'], $lid);
            if ($at === null) {
                throw new \InvalidArgumentException('That lesson is not in the draft.');
            }
            $draft = $service->writeLesson($this->userId(), $id, $at[0], $at[1], $emitter === null ? null : static function (string $text) use ($emitter) {
                return $emitter->send('delta', ['text' => $text]);
            });
            if (!empty($draft['stopped'])) {
                $this->respond($emitter, 'done', ['success' => true, 'stopped' => true]);
            }
            $this->respond($emitter, 'done', ['success' => true, 'stopped' => false, 'lesson' => (new LessonEditor())->lesson($this->userId(), $id, $lid)]);
        } catch (\Plugin\KnowledgeAssistant\Core\Ai\AiException | \InvalidArgumentException | \RuntimeException $e) {
            $this->problem($e, 'lesson', 0);
            $this->respond($emitter, 'error', ['success' => false, 'message' => $this->t($e->getMessage())], 422);
        } catch (\Throwable $e) {
            $this->logFailure($e, 'lesson');
            $this->respond($emitter, 'error', ['success' => false, 'message' => $this->t('The lesson could not be written right now. Your changes were saved. Please try again later.')], 503);
        }
    }

    /**
     * Writes one lesson with the AI and shows it as it is written (server-sent events), when the site allows streaming. The edits on the page
     * are saved first, as the Write button of the form does. The page asks for this with a script; without the script the form button still works.
     * A failure before the first word is an ordinary JSON error; a stopped lesson is not saved.
     */
    public function streamlesson()
    {
        $this->post();
        $this->mustCreate();
        $id = (int)\Tangerine365\lib\Get::req('id', DOTY_INT, 0);
        $emitter = \Plugin\KnowledgeAssistant\Core\Support\Settings::streamingEnabled() ? new \Plugin\KnowledgeAssistant\Core\Stream\SseEmitter() : null;
        try {
            if (!preg_match('/^(\d+)-(\d+)$/', (string)($_POST['write'] ?? ''), $m)) {
                throw new \InvalidArgumentException('That lesson is not in the draft.');
            }
            $service = new CourseCreatorService();
            $service->saveCourse($this->userId(), $id, $_POST);
            $draft = $service->writeLesson($this->userId(), $id, (int)$m[1], (int)$m[2], $emitter === null ? null : static function (string $text) use ($emitter) {
                return $emitter->send('delta', ['text' => $text]);
            });
            if (!empty($draft['stopped'])) {
                $this->respond($emitter, 'done', ['success' => true, 'stopped' => true]);
            }
            $this->respond($emitter, 'done', ['success' => true, 'stopped' => false, 'body' => (string)$draft['content']['modules'][(int)$m[1]]['lessons'][(int)$m[2]]['body']]);
        } catch (\Plugin\KnowledgeAssistant\Core\Ai\AiException | \InvalidArgumentException | \RuntimeException $e) {
            $this->problem($e, 'lesson', 0);
            $this->respond($emitter, 'error', ['success' => false, 'message' => $e->getMessage()], 422);
        } catch (\Throwable $e) {
            $this->logFailure($e, 'lesson');
            $this->respond($emitter, 'error', ['success' => false, 'message' => 'The lesson could not be written right now. Your changes were saved. Please try again later.'], 503);
        }
    }

    /**
     * Makes one picture of the draft and answers with JSON, for the page's script that makes the pictures of a lesson one after the other and shows each as it
     * is ready (the edits on the page are saved first, as with the buttons). Without the script the buttons work as before.
     */
    public function makepicture()
    {
        $this->post();
        $this->mustCreate();
        $id = (int)\Tangerine365\lib\Get::req('id', DOTY_INT, 0);
        try {
            if (!preg_match('/^(\d+)-(\d+)-(\d+)$/', (string)($_POST['slot'] ?? ''), $m)) {
                throw new \InvalidArgumentException('That picture is not in the draft.');
            }
            if (!isset($_POST['modules']) || !is_array($_POST['modules'])) {
                // saving what the page sent replaces the draft's lessons: a request without them must not be taken for an empty course
                throw new \InvalidArgumentException('The page did not send the course. Reload the page and try again.');
            }
            @set_time_limit(120);
            $service = new CourseCreatorService();
            $service->saveCourse($this->userId(), $id, $_POST);
            $picture = $service->makeImage($this->userId(), $id, (int)$m[1], (int)$m[2], (int)$m[3]);
            $this->respond(null, 'done', ['success' => true, 'picture' => ['key' => (string)$picture['key'], 'alt' => (string)$picture['alt'], 'subject' => (string)$picture['subject'], 'source' => (string)$picture['source']]]);
        } catch (\Plugin\KnowledgeAssistant\Core\Ai\AiException | \InvalidArgumentException | \RuntimeException $e) {
            $this->problem($e, 'image', 0);
            $this->respond(null, 'error', ['success' => false, 'message' => $e->getMessage()], 422);
        } catch (\Throwable $e) {
            $this->logFailure($e, 'image');
            $this->respond(null, 'error', ['success' => false, 'message' => 'The picture could not be made right now. Your changes were saved. Please try again later.'], 503);
        }
    }

    /** Ends a streamed request with an event; a request that never started a stream gets an ordinary JSON answer with its status. */
    private function respond(?\Plugin\KnowledgeAssistant\Core\Stream\SseEmitter $emitter, string $event, array $payload, int $status = 200): void
    {
        if ($emitter !== null && ($emitter->started() || $event === 'done')) {
            $emitter->send($event, $payload);
            exit;
        }
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode($payload);
        exit;
    }

    /** Saves the edits; with "write" also asks the AI for one lesson, with "create" also makes the course, with "export" also makes a SCORM package. */
    public function savecourse()
    {
        $this->post();
        $this->mustCreate();
        $id = (int)\Tangerine365\lib\Get::req('id', DOTY_INT, 0);
        $service = new CourseCreatorService();
        try {
            $service->saveCourse($this->userId(), $id, $_POST);
            if (isset($_POST['create'])) {
                $built = $service->createCourse($this->userId(), $id);
                $this->redirect('draft', ['id' => $id, 'ok' => $this->createdMessage($built)]);
            }
            if (isset($_POST['export'])) {
                $this->exportAndGo($service, $id);
            }
            foreach (['image_make' => $this->t('The picture was made. Look at it, and change it if you want a different one.'), 'image_upload' => $this->t('The picture was uploaded.'), 'image_remove' => $this->t('The picture was removed.'),
                'image_add' => $this->t('A place for a picture was added. Say what it should show, then make the picture or upload your own.'), 'image_plan' => $this->t('Places for pictures were added, one for each section. Check what each should show, then make the pictures.'),
                'image_make_empty' => null] as $button => $done) {
                if (isset($_POST[$button]) && preg_match('/^(\d+)-(\d+)(?:-(\d+))?$/', (string)$_POST[$button], $m)) {
                    $message = $this->lessonImage($service, $id, $button, (int)$m[1], (int)$m[2], isset($m[3]) ? (int)$m[3] : 0) ?? $done;
                    $this->redirect('course', ['id' => $id, 'ok' => $message, 'anchor' => 'l' . $m[1] . '-' . $m[2]]);
                }
            }
            foreach (['file_upload' => $this->t('The file was attached. Learners will download it from the course.'), 'file_remove' => $this->t('The file was removed.')] as $button => $done) {
                if (isset($_POST[$button]) && preg_match('/^(\d+)-(\d+)(?:-(\d+))?$/', (string)$_POST[$button], $m)) {
                    $this->lessonFile($service, $id, $button, (int)$m[1], (int)$m[2], isset($m[3]) ? (int)$m[3] : 0);
                    $this->redirect('course', ['id' => $id, 'ok' => $done, 'anchor' => 'l' . $m[1] . '-' . $m[2]]);
                }
            }
            if (isset($_POST['write']) && preg_match('/^(\d+)-(\d+)$/', (string)$_POST['write'], $m)) {
                $service->writeLesson($this->userId(), $id, (int)$m[1], (int)$m[2]);
                $this->redirect('course', ['id' => $id, 'ok' => $this->t('The lesson was written. Read it and change what you need.'), 'anchor' => 'l' . $m[1] . '-' . $m[2]]);
            }
            $this->redirect('course', ['id' => $id, 'ok' => $this->t('Your changes were saved.')]);
        } catch (\Plugin\KnowledgeAssistant\Core\Ai\AiException | \InvalidArgumentException | \RuntimeException $e) {
            $this->problem($e, $this->saveFeature(), 0);
            $this->redirect('course', ['id' => $id, 'error' => $this->t($e->getMessage())]);
        } catch (\Throwable $e) {
            $this->logFailure($e, $this->saveFeature());
            $this->redirect('course', ['id' => $id, 'error' => $this->t('That could not be done right now. Your changes were saved if you pressed Save. Please try again later.')]);
        }
    }

    public function draft()
    {
        try {
            $draft = (new CourseCreatorService())->draft((int)\Tangerine365\lib\Get::req('id', DOTY_INT, 0), $this->userId());
        } catch (\RuntimeException $e) {
            $this->redirect('show', ['error' => $this->t($e->getMessage())]);
        }
        if ($draft['kind'] === DraftRepository::KIND_COURSE && $draft['course_id'] === 0 && $draft['status'] === DraftRepository::STATUS_DRAFT) {
            $this->redirect('course', ['id' => $draft['id']]);
        }
        $this->flash();
        $canAddToTest = (bool)checkPerm('mod', true, 'course', 'lms');
        if ($draft['kind'] === DraftRepository::KIND_QUESTIONS && $draft['status'] === DraftRepository::STATUS_DRAFT && $draft['course_id'] > 0 && $canAddToTest) {
            $this->render('testbuilder', ['draft' => $draft, 'token' => $this->token()]);

            return;
        }
        $this->render('draft', ['draft' => $draft, 'token' => $this->token(), 'scorm' => $this->scormOffered(), 'canAddToTest' => $canAddToTest]);
    }

    /** Keeps the author's edits of the questions of a draft (the test builder saves as the author works). */
    public function testsave()
    {
        $this->post();
        if (!checkPerm('mod', true, 'course', 'lms')) {
            $this->deny('test');
        }
        $this->editorCall(function (): array {
            $id = (int)\Tangerine365\lib\Get::req('id', DOTY_INT, 0);
            $data = $this->postedPayload();

            return (new CourseCreatorService())->saveQuestions($this->userId(), $id, $data['questions'] ?? [], is_string($data['title'] ?? null) ? $data['title'] : '', $data['options'] ?? []);
        });
    }

    /**
     * Puts the chosen questions of a draft into a new test of the draft's course. Needs the permission to change courses. The test is made hidden;
     * the administrator sets its options and makes it visible in the course, as for any test.
     */
    public function addtotest()
    {
        $this->post();
        if (!checkPerm('mod', true, 'course', 'lms')) {
            $this->deny('test');
        }
        $id = (int)\Tangerine365\lib\Get::req('id', DOTY_INT, 0);
        try {
            $built = (new CourseCreatorService())->addToTest($this->userId(), $id, (string)($_POST['title'] ?? ''), is_array($_POST['q'] ?? null) ? $_POST['q'] : []);
            if (!empty($built['appended'])) {
                $this->redirect('draft', ['id' => $id, 'ok' => $built['questions'] === 1
                    ? $this->t('1 question was added to the test "{title}". Open the test to check it.', ['{title}' => $built['title']])
                    : $this->t('{n} questions were added to the test "{title}". Open the test to check them.', ['{title}' => $built['title'], '{n}' => $built['questions']])]);
            }
            // a new test: back to the learning objects of the course, with the message shown there (as the built-in object types do)
            $made = $built['questions'] === 1
                ? $this->t('The test "{title}" was made in the course with 1 question. Open it in the course to set its options and check the questions.', ['{title}' => $built['title']]) . $this->approvalNote()
                : $this->t('The test "{title}" was made in the course with {n} questions. Open it in the course to set its options and check the questions.', ['{title}' => $built['title'], '{n}' => $built['questions']]) . $this->approvalNote();
            \Tangerine365\lib\Session\SessionManager::getInstance()->getSession()->set('cc_flash', $made);
            \Util::jump_to('index.php?r=lms/lomanager/show');
        } catch (\Plugin\KnowledgeAssistant\Core\Ai\AiException | \InvalidArgumentException | \RuntimeException $e) {
            $this->problem($e, 'test', 0);
            $this->redirect('draft', ['id' => $id, 'error' => $this->t($e->getMessage())]);
        } catch (\Throwable $e) {
            $this->logFailure($e, 'test');
            $this->redirect('draft', ['id' => $id, 'error' => $this->t('The test could not be made right now. Nothing was added. Please try again later.')]);
        }
    }

    /** Drafts FAQ answers for the ticked questions learners asked that the Course Assistant could not answer. */
    public function faqs()
    {
        $this->post();
        $courseId = (int)\Tangerine365\lib\Get::req('course_id', DOTY_INT, 0);
        try {
            $id = (new CourseCreatorService())->draftFaqs($this->userId(), $courseId, is_array($_POST['q'] ?? null) ? $_POST['q'] : [], (int)($_POST['faq_id'] ?? 0));
            $this->redirect('draft', ['id' => $id, 'ok' => $this->t('The FAQ answers are ready. Read them carefully before you use them.')]);
        } catch (\Plugin\KnowledgeAssistant\Core\Ai\AiException | \InvalidArgumentException | \RuntimeException $e) {
            $this->problem($e, 'faqs', $courseId);
            $this->redirect('show', ['course_id' => $courseId, 'error' => $this->t($e->getMessage())]);
        } catch (\Throwable $e) {
            $this->logFailure($e, 'faqs');
            $this->redirect('show', ['course_id' => $courseId, 'error' => $this->t('The FAQ answers could not be drafted right now. Please try again later.')]);
        }
    }

    /** Sets the ticked questions aside, for good. */
    public function dismissquestions()
    {
        $this->post();
        $courseId = (int)\Tangerine365\lib\Get::req('course_id', DOTY_INT, 0);
        try {
            $n = (new CourseCreatorService())->dismissQuestions($this->userId(), $courseId, is_array($_POST['q'] ?? null) ? $_POST['q'] : []);
            $this->redirect('show', ['course_id' => $courseId, 'ok' => $n === 1 ? $this->t('1 question was set aside.') : $this->t('{n} questions were set aside.', ['{n}' => $n])]);
        } catch (\InvalidArgumentException | \RuntimeException $e) {
            $this->redirect('show', ['course_id' => $courseId, 'error' => $this->t($e->getMessage())]);
        } catch (\Throwable $e) {
            $this->logFailure($e, 'dismiss');
            $this->redirect('show', ['course_id' => $courseId, 'error' => $this->t('That could not be done right now. Please try again later.')]);
        }
    }

    /**
     * Puts the chosen answers of an FAQ draft into a new FAQ of the draft's course. Needs the permission to change courses. The FAQ is made hidden;
     * the administrator reads it and makes it visible in the course.
     */
    public function addtofaq()
    {
        $this->post();
        if (!checkPerm('mod', true, 'course', 'lms')) {
            $this->deny('faq');
        }
        $id = (int)\Tangerine365\lib\Get::req('id', DOTY_INT, 0);
        try {
            $built = (new CourseCreatorService())->addToFaq($this->userId(), $id, (string)($_POST['title'] ?? ''), is_array($_POST['f'] ?? null) ? $_POST['f'] : []);
            if (!empty($built['appended'])) {
                $this->redirect('draft', ['id' => $id, 'ok' => $built['items'] === 1
                    ? $this->t('1 question was added to the FAQ "{title}". Open the FAQ to read it.', ['{title}' => $built['title']])
                    : $this->t('{n} questions were added to the FAQ "{title}". Open the FAQ to read them.', ['{title}' => $built['title'], '{n}' => $built['items']])]);
            }
            $this->redirect('draft', ['id' => $id, 'ok' => $built['items'] === 1
                ? $this->t('The FAQ "{title}" was made in the course with 1 question. Open it in the course and read the answers.', ['{title}' => $built['title']]) . $this->approvalNote()
                : $this->t('The FAQ "{title}" was made in the course with {n} questions. Open it in the course and read the answers.', ['{title}' => $built['title'], '{n}' => $built['items']]) . $this->approvalNote()]);
        } catch (\Plugin\KnowledgeAssistant\Core\Ai\AiException | \InvalidArgumentException | \RuntimeException $e) {
            $this->problem($e, 'faq', 0);
            $this->redirect('draft', ['id' => $id, 'error' => $this->t($e->getMessage())]);
        } catch (\Throwable $e) {
            $this->logFailure($e, 'faq');
            $this->redirect('draft', ['id' => $id, 'error' => $this->t('The FAQ could not be made right now. Nothing was added. Please try again later.')]);
        }
    }

    /** Exports a course draft (one that has already become a course, or any other) as a SCORM package. */
    public function exportscorm()
    {
        $this->post();
        $id = (int)\Tangerine365\lib\Get::req('id', DOTY_INT, 0);
        try {
            $this->exportAndGo(new CourseCreatorService(), $id);
        } catch (\InvalidArgumentException | \RuntimeException $e) {
            $this->redirect('draft', ['id' => $id, 'error' => $this->t($e->getMessage())]);
        }
    }

    /** Attaches a file to a lesson, or takes one off (the edits on the page were saved just before). */
    private function lessonFile(CourseCreatorService $service, int $id, string $button, int $module, int $lesson, int $index): void
    {
        $userId = $this->userId();
        if ($button === 'file_remove') {
            $service->removeFile($userId, $id, $module, $lesson, $index);

            return;
        }
        $file = $_FILES['lesson_file'] ?? null;
        $slot = $module . '-' . $lesson;
        $service->attachFile($userId, $id, $module, $lesson, [
            'name' => (string)($file['name'][$slot] ?? ''), 'tmp_name' => (string)($file['tmp_name'][$slot] ?? ''), 'size' => (int)($file['size'][$slot] ?? 0), 'error' => (int)($file['error'][$slot] ?? UPLOAD_ERR_NO_FILE),
        ]);
    }

    /** A file attached to a lesson, sent back to the author who owns the draft as a download (never shown inside the page). */
    public function file()
    {
        $this->mustCreate();
        $found = null;
        try {
            $found = (new CourseCreatorService())->fileBytes($this->userId(), (int)\Tangerine365\lib\Get::req('id', DOTY_INT, 0), (string)($_GET['k'] ?? ''));
        } catch (\RuntimeException $e) {
            $found = null;
        }
        if ($found === null) {
            http_response_code(404);
            exit('Not found.');
        }
        header('Content-Type: ' . \Plugin\CourseCreator\Attachment\AttachmentPolicy::downloadType((string)pathinfo($found['file'], PATHINFO_EXTENSION)));
        header('Content-Disposition: attachment; filename="' . preg_replace('/[^A-Za-z0-9._() -]/', '_', $found['file']) . '"');
        header('Content-Length: ' . strlen($found['bytes']));
        header('X-Content-Type-Options: nosniff');
        header('Cache-Control: private, no-store');
        echo $found['bytes'];
        exit;
    }

    /**
     * Adds, makes, uploads or removes the pictures of one lesson (the edits on the page were saved just before).
     *
     * @return string|null what to tell the author, when it is more than the usual
     */
    private function lessonImage(CourseCreatorService $service, int $id, string $button, int $module, int $lesson, int $index): ?string
    {
        $userId = $this->userId();
        switch ($button) {
            case 'image_add':
                $service->addImageSlot($userId, $id, $module, $lesson);

                return null;
            case 'image_plan':
                $added = $service->planImageSlots($userId, $id, $module, $lesson);
                if ($added === 0) {
                    throw new \InvalidArgumentException('Every section of this lesson has a place for a picture already, or the lesson has all the pictures it can have.');
                }

                return null;
            case 'image_make':
                $service->makeImage($userId, $id, $module, $lesson, $index);

                return null;
            case 'image_make_empty':
                // each picture takes a while: a few are made in one request, and the request is allowed the time
                @set_time_limit(300);
                $made = $service->makeEmptyImages($userId, $id, $module, $lesson);

                $text = $made['made'] === 1 ? $this->t('1 picture was made.') : $this->t('{n} pictures were made.', ['{n}' => $made['made']]);
                if ($made['left'] > 0) {
                    $text .= ' ' . ($made['error'] !== ''
                        ? $this->t('{n} still to make ({reason}).', ['{n}' => $made['left'], '{reason}' => $this->t($made['error'])])
                        : $this->t('{n} still to make: press the button again for the next ones.', ['{n}' => $made['left']]));
                }

                return $text;
            case 'image_remove':
                $service->removeImage($userId, $id, $module, $lesson, $index);

                return null;
        }
        $slot = $module . '-' . $lesson . '-' . $index;
        $file = $_FILES['image_file'] ?? null;
        $error = (int)($file['error'][$slot] ?? UPLOAD_ERR_NO_FILE);
        if ($error === UPLOAD_ERR_NO_FILE) {
            throw new \InvalidArgumentException('Choose a picture file first.');
        }
        $temp = (string)($file['tmp_name'][$slot] ?? '');
        if ($error !== UPLOAD_ERR_OK || $temp === '' || !is_uploaded_file($temp) || (int)($file['size'][$slot] ?? 0) > \Plugin\CourseCreator\Image\ImageProcessor::MAX_INPUT_BYTES) {
            throw new \InvalidArgumentException('The picture could not be uploaded. Use a PNG, JPEG or WebP file of up to ' . (int)(\Plugin\CourseCreator\Image\ImageProcessor::MAX_INPUT_BYTES / 1000000) . ' MB.');
        }
        $service->uploadImage($userId, $id, $module, $lesson, $index, (string)file_get_contents($temp));

        return null;
    }

    /** Shows a picture of a draft to the administrator who owns the draft. */
    public function image()
    {
        $this->mustCreate();
        $bytes = null;
        try {
            $bytes = (new CourseCreatorService())->imageBytes($this->userId(), (int)\Tangerine365\lib\Get::req('id', DOTY_INT, 0), (string)($_GET['k'] ?? ''));
        } catch (\RuntimeException $e) {
            $bytes = null;
        }
        if ($bytes === null) {
            http_response_code(404);
            exit('Not found.');
        }
        header('Content-Type: image/jpeg');
        header('Content-Length: ' . strlen($bytes));
        header('X-Content-Type-Options: nosniff');
        header('Cache-Control: private, max-age=300');
        echo $bytes;
        exit;
    }

    /**
     * Makes the package and sends the administrator to the SCORM Converter's page for it. The address comes from the other
     * plugin, so it is only followed if it is exactly the converter's result page for a package.
     */
    private function exportAndGo(CourseCreatorService $service, int $id): void
    {
        if (!$this->scormOffered()) {
            throw new \RuntimeException('The SCORM converter is not available to you.');
        }
        $made = $service->exportScorm($this->userId(), $id, (string)($_POST['scorm_version'] ?? '1.2'));
        if (!preg_match('/^index\.php\?r=alms\/scormconverter\/result&token=[a-f0-9]{32}$/', (string)$made['url'])) {
            throw new \RuntimeException('The SCORM package was made but its page could not be opened.');
        }
        Util::jump_to($made['url']);
    }

    /** The export is offered only when the SCORM Converter is installed and active, and the administrator may open its pages. */
    private function scormOffered(): bool
    {
        return (new CourseCreatorService())->scormAvailable() && checkPerm('view', true, 'coursecreator', 'lms');
    }

    public function download()
    {
        try {
            $draft = (new CourseCreatorService())->draft((int)\Tangerine365\lib\Get::req('id', DOTY_INT, 0), $this->userId());
        } catch (\RuntimeException $e) {
            http_response_code(404);
            exit('Not found.');
        }
        $format = \Tangerine365\lib\Get::req('format', DOTY_ALPHANUM, 'txt');
        $csv = false;
        if ($draft['kind'] === DraftRepository::KIND_QUESTIONS) {
            $csv = $format === 'csv';
            $body = $csv ? DraftExporter::questionsCsv(\Plugin\CourseCreator\Test\Questions::ofDraft($draft['content'])) : DraftExporter::questionsText(\Plugin\CourseCreator\Test\Questions::ofDraft($draft['content']));
            $name = 'questions-' . $draft['id'] . ($csv ? '.csv' : '.txt');
        } elseif ($draft['kind'] === DraftRepository::KIND_FAQS) {
            $body = DraftExporter::faqsText($draft['content']['faqs']);
            $name = 'faqs-' . $draft['id'] . '.txt';
        } elseif ($draft['kind'] === DraftRepository::KIND_COURSE) {
            $body = DraftExporter::courseText($draft['content']);
            $name = 'course-' . $draft['id'] . '.txt';
        } else {
            $body = DraftExporter::outlineText($draft['content']);
            $name = 'description-' . $draft['id'] . '.txt';
        }
        header('Content-Type: ' . ($csv ? 'text/csv' : 'text/plain') . '; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $name . '"');
        header('X-Content-Type-Options: nosniff');
        echo $body;
        exit;
    }

    public function apply()
    {
        $this->post();
        $id = (int)\Tangerine365\lib\Get::req('id', DOTY_INT, 0);
        try {
            (new CourseCreatorService())->useDescription($this->userId(), $id, !empty($_POST['with_objectives']));
            $this->redirect('draft', ['id' => $id, 'ok' => $this->t('The course description was replaced with this draft.')]);
        } catch (\InvalidArgumentException | \RuntimeException $e) {
            $this->redirect('draft', ['id' => $id, 'error' => $this->t($e->getMessage())]);
        }
    }

    public function discard()
    {
        $this->post();
        $id = (int)\Tangerine365\lib\Get::req('id', DOTY_INT, 0);
        try {
            $service = new CourseCreatorService();
            $draft = $service->draft($id, $this->userId());
            $courseId = $draft['course_id'];
            $into = (int)($draft['content']['into_course'] ?? 0);
            $service->discard($this->userId(), $id);
            if ($courseId <= 0 && $into > 0) {
                // a draft of lessons for a course that exists: back to the planner of that course
                $this->redirect('show', ['into' => $into, 'mode' => 'course', 'ok' => $this->t('The draft was deleted.')]);
            }
            $this->redirect('show', ['course_id' => $courseId, 'ok' => $this->t('The draft was discarded.')]);
        } catch (\InvalidArgumentException | \RuntimeException $e) {
            $this->redirect('show', ['error' => $this->t($e->getMessage())]);
        }
    }

    /** Runs a drafting request and goes to the new draft, or back with the reason. */
    private function run(int $courseId, string $next, callable $draft, string $feature = 'draft'): void
    {
        try {
            $id = $draft(new CourseCreatorService(), $this->userId());
            $this->redirect($next, ['id' => $id, 'ok' => $this->t('The draft is ready. Read it carefully before you use it.')]);
        } catch (\Plugin\KnowledgeAssistant\Core\Ai\AiException | \InvalidArgumentException | \RuntimeException $e) {
            $this->problem($e, $feature, $courseId);
            $this->redirect('show', $this->failedAt($next, $courseId) + ['error' => $this->t($e->getMessage())]);
        } catch (\Throwable $e) {
            $this->logFailure($e, $feature);
            $this->redirect('show', $this->failedAt($next, $courseId) + ['error' => $this->t('The draft could not be made right now. Please try again later.')]);
        }
    }

    /** Where a failed drafting request goes back to: the planner of a SCORM course stays on the planner (of its course, when it was opened from one); the questions go back to the course's AI help. */
    private function failedAt(string $next, int $courseId): array
    {
        if ($next === 'course') {
            return ['mode' => 'course'] + ($courseId > 0 ? ['into' => $courseId] : []);
        }

        return ['course_id' => $courseId];
    }

    /** An unexpected failure: recorded with the kind of error and the feature, never its message. */
    private function logFailure(\Throwable $e, string $feature = ''): void
    {
        \Plugin\KnowledgeAssistant\Core\Audit\AiAudit::record('Course Creator Error', 'The AI draft failed', 'course_creator.error', 'course', ['course_creator', null, 'Course Creator', 'Course Creator'], ['Error' => get_class($e), 'Feature' => $feature], 'failed');
    }

    /** A request the AI or a limit refused or failed is recorded with the reason as a code; the author's own mistakes (an empty box, a bad file) are not. */
    private function problem(\Throwable $e, string $feature, int $courseId): void
    {
        if ($e instanceof \Plugin\KnowledgeAssistant\Core\Ai\AiException || stripos($e->getMessage(), 'Too many') === 0) {
            (new CourseCreatorService())->auditFailure($e, $feature, $courseId);
        }
    }

    /** what the button pressed on the course edit page asks for */
    private function saveFeature(): string
    {
        foreach (['image_make' => 'image', 'image_make_empty' => 'image', 'file_upload' => 'file', 'file_remove' => 'file', 'write' => 'lesson', 'create' => 'course_create', 'export' => 'scorm_export'] as $button => $feature) {
            if (isset($_POST[$button])) {
                return $feature;
            }
        }

        return 'save';
    }

    /** a request without the permission the screen needs is recorded, then refused */
    private function deny(string $feature): void
    {
        \Plugin\KnowledgeAssistant\Core\Audit\AiAudit::denied('Course Creator Denied', 'course_creator.access_denied', $feature, 'no_permission', ['course_creator', null, 'Course Creator', 'Course Creator']);
        http_response_code(403);
        exit('Access denied.');
    }

    /** Making a new course needs the same permission as adding a course by hand. */
    /** The builder is for whoever may add a course, or change a course (a teacher building lessons for a course that exists); a NEW course still needs the right to add one (see mustAddCourse). */
    private function canCreate(): bool
    {
        return $this->canAddCourse() || (bool)checkPerm('mod', true, 'course', 'lms');
    }

    private function canAddCourse(): bool
    {
        return (bool)checkPerm('add', true, 'course', 'lms');
    }

    /** the course the lessons are for (0 = a new course): only a course the person may change */
    private function intoCourse(int $courseId): int
    {
        if ($courseId <= 0) {
            return 0;
        }
        if (!checkPerm('mod', true, 'course', 'lms')) {
            $this->deny('create');
        }

        return $courseId;
    }

    private function mustCreate(): void
    {
        if (!$this->canCreate()) {
            $this->deny('create');
        }
    }

    /** A request that changes something must be a POST from the screen that holds the session token. */
    private function post(): void
    {
        $token = (string)($_POST['token'] ?? '');
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST' || $token === '' || !hash_equals($this->token(), $token)) {
            http_response_code(400);
            exit('Invalid request. Go back and try again.');
        }
    }

    private function token(): string
    {
        if (empty($_SESSION['coursecreator_token'])) {
            $_SESSION['coursecreator_token'] = bin2hex(random_bytes(16));
        }

        return (string)$_SESSION['coursecreator_token'];
    }

    private function lessonIds(): array
    {
        return array_map('intval', is_array($_POST['lessons'] ?? null) ? $_POST['lessons'] : []);
    }

    private function userId(): int
    {
        $id = (int)\Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt();
        if ($id <= 0) {
            http_response_code(401);
            exit('Authentication required.');
        }

        return $id;
    }

    private function redirect(string $action, array $query = []): void
    {
        $_SESSION['coursecreator_flash'] = array_intersect_key($query, ['ok' => 1, 'error' => 1]);
        $anchor = isset($query['anchor']) ? '#' . preg_replace('/[^a-z0-9-]/i', '', (string)$query['anchor']) : '';
        unset($query['ok'], $query['error'], $query['anchor']);
        Util::jump_to('index.php?r=alms/coursecreator/' . $action . ($query ? '&' . http_build_query($query) : '') . $anchor);
    }

    private function flash(): void
    {
        $flash = $_SESSION['coursecreator_flash'] ?? [];
        unset($_SESSION['coursecreator_flash']);
        if (!empty($flash['ok'])) {
            UIFeedback::info($this->e($flash['ok']));
        }
        if (!empty($flash['error'])) {
            UIFeedback::error($this->e($flash['error']));
        }
    }

    /** a text of this screen, in the language of the LMS; a message a service threw (English) is translated too */
    private function t(string $text, array $subs = []): string
    {
        $out = \Plugin\KnowledgeAssistant\Core\Support\Text::message($text, 'coursecreator');

        return $subs ? strtr($out, array_map('strval', $subs)) : $out;
    }

    private function e($value): string
    {
        return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
    }
}
