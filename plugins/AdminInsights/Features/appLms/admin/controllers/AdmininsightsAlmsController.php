<?php

defined('IN_TANGERINE365') or exit('Direct access is forbidden');

use Plugin\AdminInsights\Report\Catalogue;
use Plugin\AdminInsights\Service\InsightsService;

/**
 * The Admin Insights screen: ask a question in plain words, or pick a ready-made report. The AI only chooses the report; the report
 * runs inside the administrator's own scope (their learners, their courses, their tenant). Nothing here changes any data.
 */
class AdmininsightsAlmsController extends AlmsController
{
    public const mod_name = 'admininsights';

    protected $model;

    public function init()
    {
        \Plugin\AdminInsights\Plugin::bootstrap();
        if (!\Plugin\AdminInsights\Plugin::isAvailable()) {
            http_response_code(403);
            exit('Access denied.');
        }
        if (!checkPerm('view', true, self::mod_name, 'lms')) {
            \Plugin\KnowledgeAssistant\Core\Audit\AiAudit::denied('Admin Insights Denied', 'admin_insights.access_denied', 'view', 'no_permission', ['admin_insights', null, 'Admin Insights', 'Admin Insights']);
            http_response_code(403);
            exit('Access denied.');
        }
        $this->model = new AdmininsightsAlms();
    }

    public function viewPath()
    {
        return _plugins_ . '/AdminInsights/Features/appLms/admin/views';
    }

    public function show()
    {
        // ?report=id opens the screen with that report chosen (from the home page of Reports)
        $asked = (string)($_GET['report'] ?? '');
        $this->screen(Catalogue::has($asked) ? ['preselect' => $asked] : []);
    }

    /** A question in words. */
    public function ask()
    {
        $this->post();
        $question = (string)($_POST['question'] ?? '');
        $this->guarded($question, function (InsightsService $service) use ($question) {
            return $service->ask($this->userId(), $question);
        });
    }

    /** A report chosen from the list, or a course chosen after a question that matched several. */
    public function run()
    {
        $this->post();
        $this->guarded('', function (InsightsService $service) {
            return $service->run($this->userId(), (string)($_POST['report'] ?? ''), $this->options());
        });
    }

    public function download()
    {
        $this->post();
        try {
            [$name, $csv] = (new InsightsService())->csv($this->userId(), (string)($_POST['report'] ?? ''), $this->options());
        } catch (\InvalidArgumentException | \RuntimeException $e) {
            $this->screen(['error' => $e->getMessage()]);

            return;
        } catch (\Throwable $e) {
            $this->logError($e);
            $this->screen(['error' => 'The report could not be downloaded right now. Please try again later.']);

            return;
        }
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $name . '"');
        header('X-Content-Type-Options: nosniff');
        echo $csv;
        exit;
    }

    private function guarded(string $question, callable $work): void
    {
        try {
            $outcome = $work(new InsightsService());
            $this->screen(['outcome' => $outcome, 'question' => $question]);
        } catch (\InvalidArgumentException | \RuntimeException $e) {
            if ($e instanceof \Plugin\KnowledgeAssistant\Core\Ai\AiException || stripos($e->getMessage(), 'Too many') === 0) {
                (new InsightsService())->auditFailure($e, $question === '' ? 'run' : 'ask');
            }
            // plain messages written for the administrator: no question, name or data in them
            $this->screen(['error' => $e->getMessage(), 'question' => $question]);
        } catch (\Throwable $e) {
            $this->logError($e);
            (new InsightsService())->auditFailure($e, $question === '' ? 'run' : 'ask');
            $this->screen(['error' => 'The question could not be answered right now. Please try again later, or pick a report below.', 'question' => $question]);
        }
    }

    private function screen(array $extra): void
    {
        $service = new InsightsService();
        $this->render('show', $extra + [
            'token' => $this->token(), 'catalogue' => Catalogue::REPORTS, 'periods' => Catalogue::PERIODS, 'courses' => $this->safely(function () use ($service) {
                return $service->courses();
            }, []), 'aiReady' => $service->aiReady(), 'outcome' => null, 'error' => '', 'question' => '', 'maxQuestion' => InsightsService::MAX_QUESTION,
        ]);
    }

    /** the report options the form sends: a course id, a number of days, a period */
    private function options(): array
    {
        return ['course' => (int)($_POST['course'] ?? 0), 'days' => $_POST['days'] ?? null, 'period' => (string)($_POST['period'] ?? '')];
    }

    private function safely(callable $work, $fallback)
    {
        try {
            return $work();
        } catch (\Throwable $e) {
            $this->logError($e);

            return $fallback;
        }
    }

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
        if (empty($_SESSION['admininsights_token'])) {
            $_SESSION['admininsights_token'] = bin2hex(random_bytes(16));
        }

        return (string)$_SESSION['admininsights_token'];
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

    /** only the kind of error is written, never the question or any data */
    private function logError(\Throwable $e): void
    {
        if (class_exists('Log')) {
            \Log::add('Admin Insights error: ' . get_class($e));
        }
    }
}
