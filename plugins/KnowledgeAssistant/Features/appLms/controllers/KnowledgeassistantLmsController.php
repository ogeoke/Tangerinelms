<?php

defined('IN_TANGERINE365') or exit('Direct access is forbidden.');

use Plugin\KnowledgeAssistant\Conversation\KnowledgeChatService;
use Plugin\KnowledgeAssistant\Conversation\KnowledgeChatConversationService;
use Plugin\KnowledgeAssistant\Repository\KnowledgeChatConversationRepository;
use Plugin\KnowledgeAssistant\Repository\KnowledgeChatMessageRepository;
use Plugin\KnowledgeAssistant\Suggestion\KnowledgeChatSuggestionService;
use Plugin\KnowledgeAssistant\Support\KnowledgeChatTimestamp;

class KnowledgeassistantLmsController extends LmsController
{
    public $name = 'knowledgeassistant';

    /** the actions the help panel inside a course uses too */
    private const COURSE_ACTIONS = ['widgetstate', 'widgetconversations', 'archive', 'restore', 'rename', 'feedback'];

    public function init()
    {
        \Plugin\KnowledgeAssistant\Plugin::bootstrap();
        $user = \Tangerine365\lib\Tangerine365User::getCurrentUser();
        // the panel inside a course lists, opens, renames and archives the learner's help conversations of that course through these same actions, which need no Knowledge Repository
        $courseHelp = in_array(basename((string)($_GET['r'] ?? '')), self::COURSE_ACTIONS, true)
            && \Plugin\KnowledgeAssistant\Plugin::aiAvailable() && \Plugin\KnowledgeAssistant\Course\Support\Settings::enabled()
            && $user->isLoggedIn() && !$user->isAnonymous();
        if (!$courseHelp && !\Plugin\KnowledgeAssistant\Plugin::repositoryAvailable()) {
            http_response_code(404);
            exit('Knowledge Assistant is not available on this instance.');
        }
        if (!$courseHelp && (!$user->isLoggedIn() || $user->isAnonymous()
            || !\Plugin\KnowledgeAssistant\Support\Settings::enabled()
            || !checkPerm('view', true, 'knowledgeassistant'))) {
            http_response_code(403);
            exit('Access denied.');
        }
        Util::get_css(\Tangerine365\lib\Get::rel_path('base') . '/plugins/KnowledgeAssistant/assets/knowledgeassistant.css?v=' . (int)filemtime(_plugins_ . '/KnowledgeAssistant/assets/knowledgeassistant.css'), true, true);
        $assetBase = \Tangerine365\lib\Get::rel_path('base') . '/plugins/KnowledgeAssistant/assets/';
        Util::get_js($assetBase . 'knowledgeassistant.js?v=' . (int)filemtime(_plugins_ . '/KnowledgeAssistant/assets/knowledgeassistant.js'), true, true, 'text/javascript', 'defer');
    }

    public function viewPath()
    {
        return _plugins_ . '/KnowledgeAssistant/Features/appLms/views';
    }

    public function show()
    {
        $userId = $this->userId();
        $conversationId = max(0, (int)\Tangerine365\lib\Get::req('conversation_id', DOTY_INT, 0));
        if ($conversationId === 0) {
            $conversationId = max(0, (int)\Tangerine365\lib\Get::req('id', DOTY_INT, 0));
        }
        $conversations = new KnowledgeChatConversationRepository();
        $messages = [];
        $isArchived = false;
        $conversation = $conversationId ? $conversations->owned($conversationId, $userId) : null;
        if ($conversation !== null) {
            $isArchived = $conversation['archived_at'] !== null;
            $messages = (new KnowledgeChatMessageRepository())->list($conversationId);
        } else {
            $conversationId = 0;
        }
        $suggestions = $messages ? [] : (new KnowledgeChatSuggestionService())->getSuggestions(\Tangerine365\lib\Tangerine365User::getCurrentUser(), 4);
        $conversationService = new KnowledgeChatConversationService();
        $this->render('show', ['conversations' => $conversationService->activeForUser($userId), 'archivedConversations' => $conversationService->archivedForUser($userId), 'conversationId' => $conversationId, 'isArchived' => $isArchived, 'messages' => $messages, 'suggestions' => $suggestions, 'authenticRequest' => \Util::getSignature(), 'askUrl' => 'index.php?r=lms/knowledgeassistant/ask', 'archiveUrl' => 'index.php?r=lms/knowledgeassistant/archive', 'restoreUrl' => 'index.php?r=lms/knowledgeassistant/restore', 'renameUrl' => 'index.php?r=lms/knowledgeassistant/rename', 'suggestionsUrl' => 'index.php?r=lms/knowledgeassistant/suggestions', 'feedbackUrl' => 'index.php?r=lms/knowledgeassistant/feedback']);
    }

    public function suggestions()
    {
        $limit = max(1, min(4, (int)\Tangerine365\lib\Get::req('limit', DOTY_INT, 3)));
        $items = (new KnowledgeChatSuggestionService())->getSuggestions(\Tangerine365\lib\Tangerine365User::getCurrentUser(), $limit);
        // the first starter is about the learner's own learning
        if (\Plugin\KnowledgeAssistant\Support\Settings::get('personal_enabled', 'on') !== 'off') {
            array_unshift($items, ['question' => 'What is due for me soon?', 'knowledge_item_id' => 0, 'source_type' => 'personal', 'faq_item_id' => null]);
            $items = array_slice($items, 0, $limit);
        }
        $this->json(['success' => true, 'data' => ['suggestions' => $items]]);
    }

    public function widgetstate()
    {
        $userId = $this->userId();
        $conversationId = max(0, (int)\Tangerine365\lib\Get::req('conversation_id', DOTY_INT, 0));
        if ($conversationId === 0) {
            $this->json(['success' => true, 'data' => ['conversation_id' => 0, 'messages' => []]]);
        }
        $conversation = (new KnowledgeChatConversationRepository())->owned($conversationId, $userId);
        if ($conversation === null) {
            $this->json(['success' => false, 'message' => \Plugin\KnowledgeAssistant\Core\Support\Text::t('Conversation not found.')], 404);
        }
        if ($conversation['archived_at'] !== null) {
            $this->json(['success' => false, 'message' => \Plugin\KnowledgeAssistant\Core\Support\Text::t('This conversation is archived. Restore it before continuing.')], 409);
        }
        $messages = (new KnowledgeChatMessageRepository())->list($conversationId);
        $normalized = array_map(static function (array $message): array {
            return array_merge([
                'id' => (int)$message['id'],
                'role' => (string)$message['role'],
                'message' => (string)$message['message'],
                'sources' => $message['sources'] ?? [],
            ], KnowledgeChatTimestamp::format((string)($message['created_at'] ?? '')));
        }, $messages);
        $this->json(['success' => true, 'data' => ['conversation_id' => $conversationId, 'title' => (string)$conversation['title'], 'messages' => $normalized]]);
    }

    public function widgetconversations()
    {
        $archived = (string)\Tangerine365\lib\Get::req('status', DOTY_STRING, 'active') === 'archived';
        $courseId = max(0, (int)\Tangerine365\lib\Get::req('course_id', DOTY_INT, 0));
        $service = new KnowledgeChatConversationService();
        $items = array_map(static function (array $conversation): array {
            $timestamp = KnowledgeChatTimestamp::format((string)(($conversation['archived_at'] ?? null) ?: ($conversation['updated_at'] ?? '')));
            return [
                'id' => (int)$conversation['id'],
                'title' => (string)$conversation['title'],
                'updated_at_iso' => $timestamp['created_at_iso'],
                'updated_at_display' => $timestamp['date_label'] === 'Today'
                    ? $timestamp['created_at_display']
                    : $timestamp['date_label'],
                'updated_at_title' => $timestamp['created_at_title'],
                'archived' => $conversation['archived_at'] !== null,
            ];
        }, $courseId > 0
            ? (new KnowledgeChatConversationRepository())->listForCourse($this->userId(), $courseId, $archived, 50)
            : ($archived ? $service->archivedForUser($this->userId(), 50) : $service->activeForUser($this->userId(), 50)));
        $this->json(['success' => true, 'data' => ['status' => $archived ? 'archived' : 'active', 'conversations' => $items]]);
    }

    /** a question to the Knowledge Assistant that failed or was refused by a limit: the reason as a code, never the question or the answer */
    private function auditAsk(Throwable $e): void
    {
        if ($e instanceof \Plugin\KnowledgeAssistant\Core\Ai\AiException || stripos($e->getMessage(), 'Too many') === 0 || !($e instanceof RuntimeException)) {
            \Plugin\KnowledgeAssistant\Core\Audit\AiAudit::failed('Knowledge Assistant Request Failed', 'knowledge_assistant.request_failed', 'chat', $e, [], ['knowledge_assistant', null, 'Knowledge Assistant', 'Knowledge AI Assistant']);
        }
    }

    public function ask()
    {
        // stream=1: the answer arrives piece by piece as server-sent events, when the site allows it; otherwise the whole answer, as ever
        $emitter = !empty($_POST['stream']) && \Plugin\KnowledgeAssistant\Core\Support\Settings::streamingEnabled() ? new \Plugin\KnowledgeAssistant\Core\Stream\SseEmitter() : null;
        try {
            $data = (new KnowledgeChatService())->ask($this->userId(), (string)($_POST['question'] ?? ''), !empty($_POST['conversation_id']) ? (int)$_POST['conversation_id'] : null, $emitter === null ? null : static function (string $text) use ($emitter) {
                return $emitter->send('delta', ['text' => $text]);
            });
            $this->respond($emitter, 'done', ['success' => true, 'data' => $data]);
        } catch (InvalidArgumentException $e) {
            $this->respond($emitter, 'error', ['success' => false, 'message' => \Plugin\KnowledgeAssistant\Core\Support\Text::message($e->getMessage())], 422);
        } catch (RuntimeException $e) {
            $this->auditAsk($e);
            $this->respond($emitter, 'error', ['success' => false, 'message' => \Plugin\KnowledgeAssistant\Core\Support\Text::message($e->getMessage())], 409);
        } catch (Throwable $e) {
            $this->logError($e);
            $this->auditAsk($e);
            $this->respond($emitter, 'error', ['success' => false, 'message' => \Plugin\KnowledgeAssistant\Core\Support\Text::t('The assistant could not answer right now. Please try again later.')], 503);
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

    public function delete()
    {
        http_response_code(403);
        $this->json(['success' => false, 'message' => \Plugin\KnowledgeAssistant\Core\Support\Text::t('Permanent conversation deletion is restricted to authorized administrators.')], 403);
    }

    public function archive()
    {
        try {
            (new KnowledgeChatConversationService())->archiveOwned((int)($_POST['conversation_id'] ?? 0), $this->userId());
            $this->json(['success' => true, 'message' => \Plugin\KnowledgeAssistant\Core\Support\Text::t('Conversation archived.')]);
        } catch (RuntimeException $e) {
            $this->json(['success' => false, 'message' => \Plugin\KnowledgeAssistant\Core\Support\Text::message($e->getMessage())], $e->getMessage() === 'Conversation not found.' ? 403 : 409);
        }
    }

    public function restore()
    {
        try {
            (new KnowledgeChatConversationService())->restoreOwned((int)($_POST['conversation_id'] ?? 0), $this->userId());
            $this->json(['success' => true, 'message' => \Plugin\KnowledgeAssistant\Core\Support\Text::t('Conversation restored.')]);
        } catch (RuntimeException $e) {
            $this->json(['success' => false, 'message' => \Plugin\KnowledgeAssistant\Core\Support\Text::message($e->getMessage())], $e->getMessage() === 'Conversation not found.' ? 403 : 409);
        }
    }

    public function rename()
    {
        try {
            $data = (new KnowledgeChatConversationService())->renameOwned((int)($_POST['conversation_id'] ?? 0), $this->userId(), (string)($_POST['title'] ?? ''));
            $this->json(['success' => true, 'message' => \Plugin\KnowledgeAssistant\Core\Support\Text::t('Chat renamed.'), 'data' => $data]);
        } catch (InvalidArgumentException $e) {
            $this->json(['success' => false, 'message' => \Plugin\KnowledgeAssistant\Core\Support\Text::message($e->getMessage())], 422);
        } catch (RuntimeException $e) {
            $this->json(['success' => false, 'message' => \Plugin\KnowledgeAssistant\Core\Support\Text::message($e->getMessage())], $e->getMessage() === 'Conversation not found.' ? 403 : 409);
        }
    }

    public function feedback()
    {
        $messageId = (int)($_POST['message_id'] ?? 0);
        $rating = (int)($_POST['rating'] ?? 0);
        $userId = $this->userId();
        if (!in_array($rating, [-1, 1], true)) $this->json(['success' => false, 'message' => \Plugin\KnowledgeAssistant\Core\Support\Text::t('Invalid rating.')], 422);
        $sql = 'SELECT m.id FROM knowledge_chat_messages m JOIN knowledge_chat_conversations c ON c.id = m.conversation_id WHERE m.id = ' . $messageId . " AND m.role = 'assistant' AND c.user_id = " . $userId;
        $res = sql_query($sql);
        if (!$res || !sql_fetch_assoc($res)) $this->json(['success' => false, 'message' => \Plugin\KnowledgeAssistant\Core\Support\Text::t('Message not found.')], 404);
        sql_query('DELETE FROM knowledge_chat_feedback WHERE message_id = ' . $messageId . ' AND user_id = ' . $userId);
        $ok = sql_query('INSERT INTO knowledge_chat_feedback (message_id, user_id, rating, created_at) VALUES (' . $messageId . ', ' . $userId . ', ' . $rating . ', ' . sql_get_current_date() . ')');
        $this->json(['success' => (bool)$ok]);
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

    private function json(array $payload, int $status = 200): void
    {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode($payload);
        exit;
    }

    private function logError(Throwable $e): void
    {
        sql_query("INSERT INTO knowledge_chat_events (event_type, user_id, details_json, created_at) VALUES ('provider_error', " . $this->userId() . ", '" . sql_escape_string(json_encode(['type' => get_class($e), 'message' => \Plugin\KnowledgeAssistant\Core\Support\Text::message($e->getMessage())])) . "', " . sql_get_current_date() . ')');
    }
}
