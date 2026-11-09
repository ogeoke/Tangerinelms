<?php

/*
 * FORMA - The E-Learning Suite
 *
 * Copyright (c) 2013-2023 (Forma)
 * https://www.formalms.org
 * License https://www.gnu.org/licenses/old-licenses/gpl-2.0.txt
 */

use Tangerine365\lib\Tangerine365User;
use Plugin\KnowledgeAssistant\Course\Service\CourseAssistantService;

defined('IN_TANGERINE365') or exit('Direct access is forbidden.');

require_once _base_ . '/api/lib/lib.api.php';

/**
 * Course Assistant API for mobile applications (learners only).
 *
 * A thin adapter over the same CourseAssistantService the web panel uses: nothing about reading a course, finding the answer, refusing test
 * questions or writing the AI request is repeated here. The service decides if the learner is enrolled, so a course id the learner does not
 * have gives an error and no data. There is no administrator side on mobile: the Course Creator, the questions the assistant could not
 * answer, the usage screen and the AI settings stay in the LMS.
 *
 * Routes (module "course-assistant" -> class Course_assistant_API); GET or POST both work, POST is the intended one:
 *   /api/course-assistant/status   params: course_id         what the assistant can do in this course
 *   /api/course-assistant/ask      params: course_id, question?, mode?   (mode: auto | ask | summary | quiz; question is needed for auto and ask)
 *   /api/course-assistant/history  params: course_id         what this learner said so far in this course (their own conversation, if the platform keeps it)
 *   /api/course-assistant/clear    params: course_id         POST only: the learner starts a new conversation, and what was kept is deleted
 *
 * Every answer is one complete reply (no streaming). Errors are {success:false, message, error:{code}} with the HTTP status in the table
 * of mapRuntimeError(); the message is safe to show to the learner.
 */
class Course_assistant_API extends API
{
    public const MODES = ['auto', 'ask', 'summary', 'quiz'];
    public const MAX_QUESTION_LENGTH = 1000;

    public function __construct()
    {
        parent::__construct();
        $this->needAuthentication = true;
        // api/rest.php's bootstrap does not load the LMS permission helpers (see api.knowledge-ai.php)
        require_once _lms_ . '/lib/lib.permission.php';
        $plugin = _plugins_ . '/KnowledgeAssistant/Plugin.php';
        if (is_file($plugin)) {
            require_once $plugin;
        }
    }

    /** 404 unless the plugin (and the Knowledge AI Assistant, which it needs) is active. */
    public function call($name, $params)
    {
        if (!$this->pluginAvailable()) {
            return $this->unavailable();
        }

        return parent::call($name, $params);
    }

    public function checkAuthentication($code, $idst, $userid, $module = '')
    {
        if (!$this->pluginAvailable()) {
            return $this->unavailable();
        }

        return parent::checkAuthentication($code, $idst, $userid, $module);
    }

    private function pluginAvailable(): bool
    {
        return class_exists('Plugin\\KnowledgeAssistant\\Plugin', false) && \Plugin\KnowledgeAssistant\Plugin::aiAvailable() && \Plugin\KnowledgeAssistant\Course\Support\Settings::enabled();
    }

    private function unavailable(): array
    {
        http_response_code(404);

        return ['success' => false, 'message' => 'The Course Assistant is not available on this instance.', 'error' => ['code' => 'PLUGIN_UNAVAILABLE']];
    }

    // ------------------------------------------------------------------ status

    /** Route: /api/course-assistant/status (param: course_id). What the assistant can read and do in this course. */
    public function status($params)
    {
        $courseId = $this->courseId($params);
        if ($courseId <= 0) {
            return $this->fail(422, 'Missing course reference.', 'INVALID_REQUEST');
        }
        try {
            $status = (new CourseAssistantService())->status($this->currentUserId(), $courseId);

            return ['success' => true, 'message' => 'Status fetched successfully', 'data' => [
                'enabled' => true,
                'course_id' => $courseId,
                'course' => (string)$status['course'],
                'readable' => (bool)$status['readable'],
                'lessons' => array_values(array_map(static function (array $lesson): array {
                    return ['id' => (int)$lesson['id'], 'title' => (string)$lesson['title'], 'readable' => (bool)$lesson['readable']];
                }, (array)$status['lessons'])),
                'modes' => self::MODES,
                'max_question_length' => self::MAX_QUESTION_LENGTH,
                'supports_streaming' => false,
                'memory' => \Plugin\KnowledgeAssistant\Course\Memory\ConversationMemory::enabled(),
                'memory_days' => \Plugin\KnowledgeAssistant\Course\Memory\ConversationMemory::days(),
                'max_conversations' => \Plugin\KnowledgeAssistant\Course\Memory\ConversationMemory::maxConversations(),
                'privacy_url' => \Plugin\KnowledgeAssistant\Core\Support\Settings::privacyUrl(),
            ]];
        } catch (\Throwable $e) {
            return $this->failure($e, 'status');
        }
    }

    // ------------------------------------------------------------------ ask

    /**
     * Route: /api/course-assistant/ask (params: course_id, question?, mode?).
     * data: mode (what was done: ask, summary, quiz or refused), answer (text), sources ([{id, title}] lessons the answer used, for opening the
     * lesson in the app), quiz ([{question, options[4], answer (0-3), explanation}], practice only, never recorded; empty unless mode is quiz).
     */
    public function ask($params)
    {
        $courseId = $this->courseId($params);
        if ($courseId <= 0) {
            return $this->fail(422, 'Missing course reference.', 'INVALID_REQUEST');
        }
        $mode = strtolower(trim((string)($params['mode'] ?? 'auto')));
        $question = is_scalar($params['question'] ?? null) ? (string)$params['question'] : '';
        try {
            $result = (new CourseAssistantService())->ask($this->currentUserId(), $courseId, $question, $mode === '' ? 'auto' : $mode, null, $this->conversation($params));

            return ['success' => true, 'message' => 'Answer fetched successfully', 'data' => [
                'course_id' => $courseId,
                'conversation_id' => $result['conversation_id'] ?? null,
                'mode' => (string)$result['mode'],
                'answer' => (string)$result['answer'],
                'readable' => (bool)$result['readable'],
                'sources' => array_values(array_map(static function (array $source): array {
                    return ['id' => (int)$source['id'], 'title' => (string)$source['title']];
                }, (array)$result['sources'])),
                'quiz' => array_values((array)$result['quiz']),
            ]];
        } catch (\Throwable $e) {
            return $this->failure($e, 'ask');
        }
    }

    // ------------------------------------------------------------------ the conversation

    /** Route: /api/course-assistant/history (param: course_id). The learner's own conversation in this course: enabled (does the platform keep it), days, messages ([{role: user|assistant, text}], oldest first). */
    public function history($params)
    {
        $courseId = $this->courseId($params);
        if ($courseId <= 0) {
            return $this->fail(422, 'Missing course reference.', 'INVALID_REQUEST');
        }
        try {
            return ['success' => true, 'message' => 'Conversation fetched successfully', 'data' => (new CourseAssistantService())->history($this->currentUserId(), $courseId, $this->conversation($params)) + ['course_id' => $courseId]];
        } catch (\Throwable $e) {
            return $this->failure($e, 'history');
        }
    }

    /** Route: /api/course-assistant/conversations (param: course_id). The learner's conversations in this course, the one used last first: enabled, days, max_conversations, conversations ([{id, title, updated, messages}]). */
    public function conversations($params)
    {
        $courseId = $this->courseId($params);
        if ($courseId <= 0) {
            return $this->fail(422, 'Missing course reference.', 'INVALID_REQUEST');
        }
        try {
            return ['success' => true, 'message' => 'Conversations fetched successfully', 'data' => (new CourseAssistantService())->conversations($this->currentUserId(), $courseId) + ['course_id' => $courseId]];
        } catch (\Throwable $e) {
            return $this->failure($e, 'conversations');
        }
    }

    /** Route: POST /api/course-assistant/clear (params: course_id, conversation_id?). Deletes that conversation, or all of this learner's in this course when none is named. */
    public function clear($params)
    {
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
            return $this->fail(405, 'Use POST to start a new conversation.', 'METHOD_NOT_ALLOWED');
        }
        $courseId = $this->courseId($params);
        if ($courseId <= 0) {
            return $this->fail(422, 'Missing course reference.', 'INVALID_REQUEST');
        }
        try {
            return ['success' => true, 'message' => 'The conversation was deleted', 'data' => ['course_id' => $courseId, 'deleted' => (new CourseAssistantService())->clearHistory($this->currentUserId(), $courseId, $this->conversation($params))]];
        } catch (\Throwable $e) {
            return $this->failure($e, 'clear');
        }
    }

    // ------------------------------------------------------------------ helpers

    /** conversation_id: a number = that conversation, "new" = start a new one, absent = the one used last */
    private function conversation($params): ?int
    {
        $value = is_array($params) ? ($params['conversation_id'] ?? null) : null;
        if (is_string($value) && strtolower($value) === 'new') {
            return 0;
        }

        return is_scalar($value) && ctype_digit((string)$value) && (int)$value > 0 ? (int)$value : null;
    }

    private function courseId($params): int
    {
        $value = is_array($params) ? ($params['course_id'] ?? ($params[0] ?? null)) : null;

        return is_scalar($value) && ctype_digit((string)$value) ? (int)$value : 0;
    }

    /** The authenticated user's id, established purely from the validated API token - never from client-supplied input. */
    private function currentUserId(): int
    {
        return (int)Tangerine365User::getCurrentUser()->getIdSt();
    }

    private function fail(int $status, string $message, string $code): array
    {
        http_response_code($status);

        return ['success' => false, 'message' => $message, 'error' => ['code' => $code]];
    }

    private function failure(\Throwable $e, string $operation): array
    {
        if ($e instanceof \InvalidArgumentException) {
            return $this->fail(422, $e->getMessage(), 'INVALID_REQUEST');
        }
        if ($e instanceof \Plugin\KnowledgeAssistant\Core\Ai\AiException) {
            // the AI provider itself failed (unreachable, over the site's allowance, rate limited by the provider)
            $limited = stripos($e->getMessage(), 'rate limit') !== false;

            return $this->fail($limited ? 429 : 503, $e->getMessage(), $limited ? 'RATE_LIMITED' : 'AI_PROVIDER_UNAVAILABLE');
        }
        if ($e instanceof \RuntimeException) {
            [$status, $code] = self::mapRuntimeError($e->getMessage());

            return $this->fail($status, $e->getMessage(), $code);
        }
        $this->logUnexpectedError($e, $operation);

        return $this->fail(503, 'The course help could not answer right now. Please try again later.', 'AI_PROVIDER_UNAVAILABLE');
    }

    /**
     * The service explains a refusal in words, so the app is given a code it can act on. The text is the service's own (a test checks that each
     * one still exists in it); anything not listed is a conflict that carries the service's message.
     *
     * @return array [HTTP status, error code]
     */
    public static function mapRuntimeError(string $message): array
    {
        $exact = [
            'Too many questions were sent. Please wait a moment and try again.' => [429, 'RATE_LIMITED'],
            'You are not enrolled in this course.' => [403, 'NOT_ENROLLED'],
            'The course help is currently unavailable.' => [503, 'ASSISTANT_UNAVAILABLE'],
            'The Knowledge Assistant has not been configured yet.' => [503, 'AI_PROVIDER_UNAVAILABLE'],
            'The assistant could not answer right now.' => [503, 'AI_PROVIDER_UNAVAILABLE'],
            'I could not write a quiz this time. Please try again.' => [503, 'QUIZ_UNAVAILABLE'],
            'I cannot read that lesson, only its title.' => [409, 'NOT_READABLE'],
            \Plugin\KnowledgeAssistant\Core\Limit\LearnerBudget::MESSAGE => [429, 'DAILY_LIMIT'],
            \Plugin\KnowledgeAssistant\Course\Service\CourseAssistantService::NO_CONVERSATION => [404, 'CONVERSATION_NOT_FOUND'],
        ];
        if (isset($exact[$message])) {
            return $exact[$message];
        }
        if (strpos($message, 'You already have ') === 0) {
            return [409, 'CONVERSATION_LIMIT'];
        }
        if (strpos($message, 'You have reached the limit of ') === 0) {
            // the hour and the day limits of one learner (the minute one is listed above)
            return [429, 'RATE_LIMITED'];
        }
        if (strpos($message, 'I can only see the lesson titles of this course') === 0) {
            return [409, 'NOT_READABLE'];
        }

        return [409, 'REQUEST_CONFLICT'];
    }

    /** Never shows the learner the cause of an unexpected failure; it goes to the application log. */
    private function logUnexpectedError(\Throwable $e, string $operation): void
    {
        require_once _base_ . '/lib/logging/ApplicationLogger.php';
        \ApplicationLogger::logError('Course Assistant API request failed.', [
            'component' => 'courseassistant',
            'operation' => $operation,
            'exception' => $e,
        ]);
    }
}
