<?php

defined('IN_TANGERINE365') or exit('Direct access is forbidden.');

use Plugin\KnowledgeAssistant\Course\Service\CourseAssistantService;

class KnowledgecourseLmsController extends LmsController
{
    public $name = 'knowledgecourse';

    public function init()
    {
        \Plugin\KnowledgeAssistant\Plugin::bootstrap();
        $user = \Tangerine365\lib\Tangerine365User::getCurrentUser();
        if (!\Plugin\KnowledgeAssistant\Plugin::aiAvailable() || !\Plugin\KnowledgeAssistant\Course\Support\Settings::enabled() || !\Plugin\KnowledgeAssistant\Core\Support\Settings::enabled()
            || !$user->isLoggedIn() || $user->isAnonymous()) {
            http_response_code(403);
            exit('Access denied.');
        }
    }

    public function viewPath()
    {
        return _plugins_ . '/KnowledgeAssistant/Features/appLms/views';
    }

    public function status()
    {
        try {
            $data = (new CourseAssistantService())->status($this->userId(), $this->courseId());
            $this->json(['success' => true, 'data' => $data]);
        } catch (RuntimeException $e) {
            $this->json(['success' => false, 'message' => \Plugin\KnowledgeAssistant\Core\Support\Text::message($e->getMessage())], 409);
        } catch (Throwable $e) {
            $this->logError($e);
            $this->json(['success' => false, 'message' => \Plugin\KnowledgeAssistant\Core\Support\Text::t('The course help could not load right now.')], 503);
        }
    }

    /** What the learner said so far in this course (the learner's own memory of it), for the panel. */
    public function history()
    {
        try {
            $this->json(['success' => true, 'data' => (new CourseAssistantService())->history($this->userId(), $this->courseId(), $this->conversation($_GET))]);
        } catch (RuntimeException $e) {
            $this->json(['success' => false, 'message' => \Plugin\KnowledgeAssistant\Core\Support\Text::message($e->getMessage())], 409);
        } catch (Throwable $e) {
            $this->logError($e);
            $this->json(['success' => false, 'message' => \Plugin\KnowledgeAssistant\Core\Support\Text::t('The conversation could not load right now.')], 503);
        }
    }

    public function ask()
    {
        // stream=1: the answer arrives piece by piece as server-sent events, when the site allows it; otherwise the whole answer, as ever.
        // A quiz is never streamed: it is data, not text.
        $mode = (string)($_POST['mode'] ?? 'auto');
        $emitter = !empty($_POST['stream']) && $mode !== 'quiz' && \Plugin\KnowledgeAssistant\Core\Support\Settings::streamingEnabled() ? new \Plugin\KnowledgeAssistant\Core\Stream\SseEmitter() : null;
        try {
            $data = (new CourseAssistantService())->ask($this->userId(), $this->courseId(), (string)($_POST['question'] ?? ''), $mode, $emitter === null ? null : static function (string $text) use ($emitter) {
                return $emitter->send('delta', ['text' => $text]);
            }, $this->conversation($_POST));
            $this->respond($emitter, 'done', ['success' => true, 'data' => $data]);
        } catch (InvalidArgumentException $e) {
            $this->respond($emitter, 'error', ['success' => false, 'message' => \Plugin\KnowledgeAssistant\Core\Support\Text::message($e->getMessage())], 422);
        } catch (RuntimeException $e) {
            $this->audit($e, $mode);
            $this->respond($emitter, 'error', ['success' => false, 'message' => \Plugin\KnowledgeAssistant\Core\Support\Text::message($e->getMessage())], 409);
        } catch (Throwable $e) {
            $this->logError($e);
            $this->audit($e, $mode);
            $this->respond($emitter, 'error', ['success' => false, 'message' => \Plugin\KnowledgeAssistant\Core\Support\Text::t('The course help could not answer right now. Please try again later.')], 503);
        }
    }

    /**
     * Ends the request. A stream that has started ends with an event; before anything was sent, the answer is an ordinary one, with its
     * status code, so a failed request looks the same whether or not the browser asked for a stream.
     */
    private function respond(?\Plugin\KnowledgeAssistant\Core\Stream\SseEmitter $emitter, string $event, array $payload, int $status = 200): void
    {
        if ($emitter !== null && ($emitter->started() || $event === 'done')) {
            $emitter->send($event, $payload);
            exit;
        }
        $this->json($payload, $status);
    }

    /** conversation_id: a number = that conversation, "new" = a new one, nothing = the one used last */
    private function conversation(array $source): ?int
    {
        $value = $source['conversation_id'] ?? null;
        if ($value === 'new') {
            return 0;
        }

        return is_scalar($value) && ctype_digit((string)$value) && (int)$value > 0 ? (int)$value : null;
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

    /** the course comes from the request, so the service checks the learner is enrolled in it before reading anything */
    private function courseId(): int
    {
        return max(0, (int)\Tangerine365\lib\Get::req('course_id', DOTY_INT, 0));
    }

    private function json(array $payload, int $status = 200): void
    {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode($payload);
        exit;
    }

    /** an AI request of the course help (a question, a practice quiz, a summary) that failed or was refused by a limit: the kind and the reason as a code, never what was asked or answered */
    private function audit(Throwable $e, string $mode): void
    {
        if ($e instanceof \Plugin\KnowledgeAssistant\Core\Ai\AiException || stripos($e->getMessage(), 'Too many') === 0 || !($e instanceof RuntimeException)) {
            \Plugin\KnowledgeAssistant\Core\Audit\AiAudit::failed('Course Help Request Failed', 'course_help.request_failed', in_array($mode, ['quiz', 'summary'], true) ? $mode : 'chat', $e, [], ['course', $this->courseId() ?: null, 'Course help', 'Course']);
        }
    }

    private function logError(Throwable $e): void
    {
        sql_query("INSERT INTO knowledge_chat_events (event_type, user_id, details_json, created_at) VALUES ('course_help_error', " . $this->userId() . ", '" . sql_escape_string(json_encode(['type' => get_class($e), 'message' => \Plugin\KnowledgeAssistant\Core\Support\Text::message($e->getMessage())])) . "', " . sql_get_current_date() . ')');
    }
}
