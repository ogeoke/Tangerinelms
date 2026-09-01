<?php

defined('IN_FORMA') or exit('Direct access is forbidden.');

use Plugin\KnowledgeAssistant\Conversation\KnowledgeChatService;
use Plugin\KnowledgeAssistant\Repository\KnowledgeChatConversationRepository;
use Plugin\KnowledgeAssistant\Repository\KnowledgeChatMessageRepository;
use Plugin\KnowledgeAssistant\Suggestion\KnowledgeChatSuggestionService;
use Plugin\KnowledgeAssistant\Support\KnowledgeChatTimestamp;

class KnowledgeassistantLmsController extends LmsController
{
    public $name = 'knowledgeassistant';

    public function init()
    {
        \Plugin\KnowledgeAssistant\Plugin::bootstrap();
        $user = \FormaLms\lib\FormaUser::getCurrentUser();
        if (!$user->isLoggedIn() || $user->isAnonymous()
            || !\Plugin\KnowledgeAssistant\Support\Settings::enabled()
            || !checkPerm('view', true, 'knowledgeassistant')) {
            http_response_code(403);
            exit('Access denied.');
        }
        Util::get_css(\FormaLms\lib\Get::rel_path('base') . '/plugins/KnowledgeAssistant/assets/knowledgeassistant.css?v=' . (int)filemtime(_plugins_ . '/KnowledgeAssistant/assets/knowledgeassistant.css'), true, true);
        $assetBase = \FormaLms\lib\Get::rel_path('base') . '/plugins/KnowledgeAssistant/assets/';
        Util::get_js($assetBase . 'knowledgeassistant.js?v=' . (int)filemtime(_plugins_ . '/KnowledgeAssistant/assets/knowledgeassistant.js'), true, true, 'text/javascript', 'defer');
    }

    public function viewPath() { return _plugins_ . '/KnowledgeAssistant/Features/appLms/views'; }

    public function show()
    {
        $userId = $this->userId();
        $conversationId = max(0, (int)\FormaLms\lib\Get::req('conversation_id', DOTY_INT, 0));
        if ($conversationId === 0) {
            $conversationId = max(0, (int)\FormaLms\lib\Get::req('id', DOTY_INT, 0));
        }
        $conversations = new KnowledgeChatConversationRepository(); $messages = [];
        if ($conversationId && $conversations->owned($conversationId, $userId)) $messages = (new KnowledgeChatMessageRepository())->list($conversationId); else $conversationId = 0;
        $suggestions = $messages ? [] : (new KnowledgeChatSuggestionService())->getSuggestions(\FormaLms\lib\FormaUser::getCurrentUser(), 4);
        $this->render('show', ['conversations' => $conversations->listForUser($userId), 'conversationId' => $conversationId, 'messages' => $messages, 'suggestions' => $suggestions, 'authenticRequest' => \Util::getSignature(), 'askUrl' => 'index.php?r=lms/knowledgeassistant/ask', 'feedbackUrl' => 'index.php?r=lms/knowledgeassistant/feedback']);
    }

    public function suggestions()
    {
        \Util::checkSignature();
        $limit = max(1, min(4, (int)\FormaLms\lib\Get::req('limit', DOTY_INT, 3)));
        $items = (new KnowledgeChatSuggestionService())->getSuggestions(\FormaLms\lib\FormaUser::getCurrentUser(), $limit);
        $this->json(['success' => true, 'data' => ['suggestions' => $items]]);
    }

    public function widgetstate()
    {
        \Util::checkSignature();
        $userId = $this->userId();
        $conversationId = max(0, (int)\FormaLms\lib\Get::req('conversation_id', DOTY_INT, 0));
        if ($conversationId === 0) {
            $this->json(['success' => true, 'data' => ['conversation_id' => 0, 'messages' => []]]);
        }
        $conversation = (new KnowledgeChatConversationRepository())->owned($conversationId, $userId);
        if ($conversation === null) {
            $this->json(['success' => false, 'message' => 'Conversation not found.'], 404);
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
        \Util::checkSignature();
        $items = array_map(static function (array $conversation): array {
            $timestamp = KnowledgeChatTimestamp::format((string)($conversation['updated_at'] ?? ''));
            return [
                'id' => (int)$conversation['id'],
                'title' => (string)$conversation['title'],
                'updated_at_iso' => $timestamp['created_at_iso'],
                'updated_at_display' => $timestamp['date_label'] === 'Today'
                    ? $timestamp['created_at_display']
                    : $timestamp['date_label'],
                'updated_at_title' => $timestamp['created_at_title'],
            ];
        }, (new KnowledgeChatConversationRepository())->listForUser($this->userId(), 50));
        $this->json(['success' => true, 'data' => ['conversations' => $items]]);
    }

    public function ask()
    {
        \Util::checkSignature();
        try {
            $data = (new KnowledgeChatService())->ask($this->userId(), (string)($_POST['question'] ?? ''), !empty($_POST['conversation_id']) ? (int)$_POST['conversation_id'] : null);
            $this->json(['success' => true, 'data' => $data]);
        } catch (InvalidArgumentException $e) { $this->json(['success' => false, 'message' => $e->getMessage()], 422); }
        catch (Throwable $e) { $this->logError($e); $this->json(['success' => false, 'message' => 'The assistant could not answer right now. Please try again later.'], 503); }
    }

    public function delete()
    {
        \Util::checkSignature(); $ok = (new KnowledgeChatConversationRepository())->deleteOwned((int)($_POST['conversation_id'] ?? 0), $this->userId());
        $this->json(['success' => $ok]);
    }

    public function feedback()
    {
        \Util::checkSignature(); $messageId = (int)($_POST['message_id'] ?? 0); $rating = (int)($_POST['rating'] ?? 0); $userId = $this->userId();
        if (!in_array($rating, [-1, 1], true)) $this->json(['success' => false, 'message' => 'Invalid rating.'], 422);
        $sql = 'SELECT m.id FROM knowledge_chat_messages m JOIN knowledge_chat_conversations c ON c.id = m.conversation_id WHERE m.id = ' . $messageId . " AND m.role = 'assistant' AND c.user_id = " . $userId;
        $res = sql_query($sql); if (!$res || !sql_fetch_assoc($res)) $this->json(['success' => false, 'message' => 'Message not found.'], 404);
        sql_query('DELETE FROM knowledge_chat_feedback WHERE message_id = ' . $messageId . ' AND user_id = ' . $userId);
        $ok = sql_query('INSERT INTO knowledge_chat_feedback (message_id, user_id, rating, created_at) VALUES (' . $messageId . ', ' . $userId . ', ' . $rating . ', ' . sql_get_current_date() . ')');
        $this->json(['success' => (bool)$ok]);
    }

    private function userId(): int { $id = (int)\FormaLms\lib\FormaUser::getCurrentUser()->getIdSt(); if ($id <= 0) { http_response_code(401); exit('Authentication required.'); } return $id; }
    private function json(array $payload, int $status = 200): void { http_response_code($status); header('Content-Type: application/json; charset=utf-8'); echo json_encode($payload); exit; }
    private function logError(Throwable $e): void { sql_query("INSERT INTO knowledge_chat_events (event_type, user_id, details_json, created_at) VALUES ('provider_error', " . $this->userId() . ", '" . sql_escape_string(json_encode(['type' => get_class($e), 'message' => $e->getMessage()])) . "', " . sql_get_current_date() . ')'); }
}
