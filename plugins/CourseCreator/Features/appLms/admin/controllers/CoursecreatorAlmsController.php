<?php

defined('IN_FORMA') or exit('Direct access is forbidden');

use Plugin\CourseCreator\Draft\DraftExporter;
use Plugin\CourseCreator\Draft\DraftRepository;
use Plugin\CourseCreator\Service\CourseCreatorService;

/**
 * The Course Creator screen for administrators: pick a course, choose the lessons (or paste text), ask for test questions or a
 * description, then review, download, use or discard the drafts. A draft is never put into a test automatically.
 */
class CoursecreatorAlmsController extends AlmsController
{
    public const mod_name = 'coursecreator';

    protected $model;

    public function init()
    {
        \Plugin\CourseCreator\Plugin::bootstrap();
        if (!\Plugin\CourseCreator\Plugin::isAvailable() || !checkPerm('view', true, self::mod_name, 'lms')) {
            http_response_code(403);
            exit('Access denied.');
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
        $courseId = (int)\FormaLms\lib\Get::req('course_id', DOTY_INT, 0);
        $params = ['courses' => (new \Plugin\CourseCreator\Content\CourseScope())->courses(), 'overview' => null, 'token' => $this->token(), 'courseId' => $courseId, 'levels' => array_keys(CourseCreatorService::LEVELS)];
        if ($courseId > 0) {
            try {
                $params['overview'] = (new CourseCreatorService())->overview($courseId);
            } catch (\RuntimeException $e) {
                UIFeedback::error($this->e($e->getMessage()));
            }
        }
        $this->flash();
        $this->render('show', $params);
    }

    public function questions()
    {
        $this->post();
        $courseId = (int)\FormaLms\lib\Get::req('course_id', DOTY_INT, 0);
        $this->run($courseId, function (CourseCreatorService $service, int $userId) use ($courseId) {
            return $service->draftQuestions($userId, $courseId, $this->lessonIds(), (string)($_POST['pasted'] ?? ''), (int)($_POST['count'] ?? 5), (string)($_POST['level'] ?? 'medium'));
        });
    }

    public function outline()
    {
        $this->post();
        $courseId = (int)\FormaLms\lib\Get::req('course_id', DOTY_INT, 0);
        $this->run($courseId, function (CourseCreatorService $service, int $userId) use ($courseId) {
            return $service->draftOutline($userId, $courseId, $this->lessonIds(), (string)($_POST['pasted'] ?? ''));
        });
    }

    public function draft()
    {
        try {
            $draft = (new CourseCreatorService())->draft((int)\FormaLms\lib\Get::req('id', DOTY_INT, 0));
        } catch (\RuntimeException $e) {
            $this->redirect('show', ['error' => $e->getMessage()]);
        }
        $this->flash();
        $this->render('draft', ['draft' => $draft, 'token' => $this->token()]);
    }

    public function download()
    {
        try {
            $draft = (new CourseCreatorService())->draft((int)\FormaLms\lib\Get::req('id', DOTY_INT, 0));
        } catch (\RuntimeException $e) {
            http_response_code(404);
            exit('Not found.');
        }
        $format = \FormaLms\lib\Get::req('format', DOTY_ALPHANUM, 'txt');
        if ($draft['kind'] === DraftRepository::KIND_QUESTIONS) {
            $csv = $format === 'csv';
            $body = $csv ? DraftExporter::questionsCsv($draft['content']['questions']) : DraftExporter::questionsText($draft['content']['questions']);
            $name = 'questions-' . $draft['id'] . ($csv ? '.csv' : '.txt');
        } else {
            $body = DraftExporter::outlineText($draft['content']);
            $name = 'description-' . $draft['id'] . '.txt';
            $csv = false;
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
        $id = (int)\FormaLms\lib\Get::req('id', DOTY_INT, 0);
        try {
            (new CourseCreatorService())->useDescription($this->userId(), $id, !empty($_POST['with_objectives']));
            $this->redirect('draft', ['id' => $id, 'ok' => 'The course description was replaced with this draft.']);
        } catch (\InvalidArgumentException | \RuntimeException $e) {
            $this->redirect('draft', ['id' => $id, 'error' => $e->getMessage()]);
        }
    }

    public function discard()
    {
        $this->post();
        $id = (int)\FormaLms\lib\Get::req('id', DOTY_INT, 0);
        try {
            $service = new CourseCreatorService();
            $courseId = $service->draft($id)['course_id'];
            $service->discard($this->userId(), $id);
            $this->redirect('show', ['course_id' => $courseId, 'ok' => 'The draft was discarded.']);
        } catch (\RuntimeException $e) {
            $this->redirect('show', ['error' => $e->getMessage()]);
        }
    }

    /** Runs a drafting request and goes to the new draft, or back to the course with the reason. */
    private function run(int $courseId, callable $draft): void
    {
        try {
            $id = $draft(new CourseCreatorService(), $this->userId());
            $this->redirect('draft', ['id' => $id, 'ok' => 'The draft is ready. Read it carefully before you use it.']);
        } catch (\Plugin\AiCore\Ai\AiException | \InvalidArgumentException | \RuntimeException $e) {
            $this->redirect('show', ['course_id' => $courseId, 'error' => $e->getMessage()]);
        } catch (\Throwable $e) {
            \FormaLms\lib\Audit\AuditLog::record('Course Creator Error', ['summary' => 'The AI draft failed', 'event_type' => 'course_creator.error', 'category' => 'course', 'result' => 'failed', 'context' => ['Error' => get_class($e)]]);
            $this->redirect('show', ['course_id' => $courseId, 'error' => 'The draft could not be made right now. Please try again later.']);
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
        $id = (int)\FormaLms\lib\FormaUser::getCurrentUser()->getIdSt();
        if ($id <= 0) {
            http_response_code(401);
            exit('Authentication required.');
        }

        return $id;
    }

    private function redirect(string $action, array $query = []): void
    {
        $_SESSION['coursecreator_flash'] = array_intersect_key($query, ['ok' => 1, 'error' => 1]);
        unset($query['ok'], $query['error']);
        Util::jump_to('index.php?r=alms/coursecreator/' . $action . ($query ? '&' . http_build_query($query) : ''));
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

    private function e($value): string
    {
        return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
    }
}
