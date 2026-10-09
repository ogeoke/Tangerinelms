<?php

defined('IN_FORMA') or exit('Direct access is forbidden.');

use Plugin\CourseAssistant\Service\CourseAssistantService;

class CourseassistantLmsController extends LmsController
{
    public $name = 'courseassistant';

    public function init()
    {
        \Plugin\CourseAssistant\Plugin::bootstrap();
        $user = \FormaLms\lib\FormaUser::getCurrentUser();
        if (!\Plugin\CourseAssistant\Plugin::isAvailable() || !$user->isLoggedIn() || $user->isAnonymous()) {
            http_response_code(403);
            exit('Access denied.');
        }
    }

    public function viewPath()
    {
        return _plugins_ . '/CourseAssistant/Features/appLms/views';
    }

    public function status()
    {
        try {
            $data = (new CourseAssistantService())->status($this->userId(), $this->courseId());
            $this->json(['success' => true, 'data' => $data]);
        } catch (RuntimeException $e) {
            $this->json(['success' => false, 'message' => $e->getMessage()], 409);
        } catch (Throwable $e) {
            $this->logError($e);
            $this->json(['success' => false, 'message' => 'The course help could not load right now.'], 503);
        }
    }

    public function ask()
    {
        try {
            $data = (new CourseAssistantService())->ask($this->userId(), $this->courseId(), (string)($_POST['question'] ?? ''), (string)($_POST['mode'] ?? 'auto'));
            $this->json(['success' => true, 'data' => $data]);
        } catch (InvalidArgumentException $e) {
            $this->json(['success' => false, 'message' => $e->getMessage()], 422);
        } catch (RuntimeException $e) {
            $this->json(['success' => false, 'message' => $e->getMessage()], 409);
        } catch (Throwable $e) {
            $this->logError($e);
            $this->json(['success' => false, 'message' => 'The course help could not answer right now. Please try again later.'], 503);
        }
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

    /** the course comes from the request, so the service checks the learner is enrolled in it before reading anything */
    private function courseId(): int
    {
        return max(0, (int)\FormaLms\lib\Get::req('course_id', DOTY_INT, 0));
    }

    private function json(array $payload, int $status = 200): void
    {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode($payload);
        exit;
    }

    private function logError(Throwable $e): void
    {
        sql_query("INSERT INTO knowledge_chat_events (event_type, user_id, details_json, created_at) VALUES ('course_help_error', " . $this->userId() . ", '" . sql_escape_string(json_encode(['type' => get_class($e), 'message' => $e->getMessage()])) . "', " . sql_get_current_date() . ')');
    }
}
