<?php

/*
 * Tangerine365 - The E-Learning Suite
 *
 * Copyright (c) 2013-2026 (Tangerine365)
 * https://www.tangerinelms.com
 * License https://www.gnu.org/licenses/old-licenses/gpl-2.0.txt
 *
 * based on FORMA - The E-Learning Suite, Copyright (c) 2013-2023 (Forma), https://www.formalms.org
 */

use Tangerine365\lib\Tangerine365User;
use Plugin\KnowledgeAssistant\Conversation\KnowledgeChatConversationService;
use Plugin\KnowledgeAssistant\Conversation\KnowledgeChatService;
use Plugin\KnowledgeAssistant\Repository\KnowledgeChatConversationRepository;
use Plugin\KnowledgeAssistant\Repository\KnowledgeChatMessageRepository;
use Plugin\KnowledgeAssistant\Support\KnowledgeChatTimestamp;
use Plugin\KnowledgeAssistant\Support\Settings;

defined('IN_TANGERINE365') or exit('Direct access is forbidden.');

require_once _base_ . '/api/lib/lib.api.php';

/**
 * Knowledge AI Assistant API for mobile applications.
 *
 * This module is a thin adapter: every endpoint delegates to the same
 * KnowledgeAssistant plugin services used by the web chat widget
 * (KnowledgeChatService, KnowledgeChatConversationService, the chat
 * repositories). No retrieval, prompting, or persistence logic is
 * duplicated here.
 *
 * Routes (module "knowledge-ai" -> class Knowledge_ai_API, per the
 * hyphen-to-underscore normalization in API::Execute()). Every route is its
 * own method rather than one dispatched by HTTP verb, matching how the
 * existing web widget (KnowledgeassistantLmsController) names a distinct
 * action per route (ask/archive/restore/rename) instead of branching on
 * verb - GET or POST both work on every route below, since the LMS/mobile
 * clients here mostly only reliably send POST:
 *   GET|POST /api/knowledge-ai/config              availability + capability flags
 *   GET|POST /api/knowledge-ai/chat                 send a message (params: message, conversation_id?)
 *   GET|POST /api/knowledge-ai/conversations        paginated list for the authenticated user (params: page?, per_page?)
 *   GET|POST /api/knowledge-ai/getconversation      conversation + messages (param: conversation_id)
 *   GET|POST /api/knowledge-ai/deleteconversation   archives the conversation (param: conversation_id; soft delete, see note below)
 *   GET|POST /api/knowledge-ai/renameconversation   renames a conversation (params: conversation_id, title)
 *   GET|POST /api/knowledge-ai/archivedconversations paginated archived list for the authenticated user (params: page?, per_page?)
 *   GET|POST /api/knowledge-ai/restoreconversation  un-archives a conversation (param: conversation_id)
 *
 * "Delete" note: the existing plugin does not let end users permanently
 * delete a conversation (KnowledgeassistantLmsController::delete() returns
 * 403 for everyone but administrators). To stay consistent with that
 * intentional restriction, deleteconversation here reuses
 * KnowledgeChatConversationService::archiveOwned() - the same "delete my
 * chat" action the web widget exposes - rather than introducing a new
 * permanent-delete capability for owners that does not exist on web.
 */
class Knowledge_ai_API extends API
{
    public function __construct()
    {
        parent::__construct();
        $this->needAuthentication = true;
        // api/rest.php's bootstrap does not load the LMS permission helpers the
        // way a normal appLms request does (see api.course.php for the same
        // requirement) - checkPerm() is undefined here otherwise.
        require_once _lms_ . '/lib/lib.permission.php';
        $plugin = _plugins_ . '/KnowledgeAssistant/Plugin.php';
        if (!is_file($plugin)) {
            return;
        }
        require_once $plugin;
    }

    /** Every route is gated the same way: 404 unless the plugin (and its KnowledgeRepository dependency) is active. */
    public function call($name, $params)
    {
        if (!$this->pluginAvailable()) {
            http_response_code(404);

            return ['success' => false, 'message' => 'Knowledge Assistant is not available on this instance.', 'error' => ['code' => 'PLUGIN_UNAVAILABLE']];
        }

        return parent::call($name, $params);
    }

    public function checkAuthentication($code, $idst, $userid, $module = '')
    {
        if (!$this->pluginAvailable()) {
            http_response_code(404);

            return ['success' => false, 'message' => 'Knowledge Assistant is not available on this instance.', 'error' => ['code' => 'PLUGIN_UNAVAILABLE']];
        }

        return parent::checkAuthentication($code, $idst, $userid, $module);
    }

    private function pluginAvailable(): bool
    {
        return class_exists('Plugin\\KnowledgeAssistant\\Plugin', false)
            && \Plugin\KnowledgeAssistant\Plugin::isAvailable();
    }

    /** True when the authenticated user is actually allowed to use the assistant (feature flag + LMS permission). */
    private function userCanUseAssistant(): bool
    {
        return Settings::enabled()
            && Tangerine365User::getCurrentUser()->matchUserRole('/lms/course/public/knowledgeassistant/view');
    }

    // ------------------------------------------------------------------ config

    /** Route: GET /api/knowledge-ai/config. Never returns provider/API-key/prompt details. */
    public function config($params)
    {
        try {
            return [
                'success' => true,
                'message' => 'Configuration fetched successfully',
                'data' => [
                    'enabled' => $this->userCanUseAssistant(),
                    'assistant_name' => 'Knowledge AI Assistant',
                    'welcome_message' => 'How can I help you today?',
                    'supports_streaming' => false,
                    'supports_conversations' => true,
                    'max_message_length' => 2000,
                ],
            ];
        } catch (\Throwable $e) {
            http_response_code(500);
            $this->logUnexpectedError($e, 'config');

            return ['success' => false, 'message' => 'An unexpected error occurred. Please try again later.', 'error' => ['code' => 'SERVER_ERROR']];
        }
    }

    // ------------------------------------------------------------------ chat

    /** Route: POST /api/knowledge-ai/chat (params: message, conversation_id?). */
    public function chat($params)
    {
        if (!$this->userCanUseAssistant()) {
            http_response_code(403);

            return ['success' => false, 'message' => 'The Knowledge Assistant is not available to your account.', 'error' => ['code' => 'ASSISTANT_UNAVAILABLE']];
        }

        $message = trim((string)($params['message'] ?? ''));
        if ($message === '') {
            http_response_code(422);

            return ['success' => false, 'message' => 'Please enter a message.', 'error' => ['code' => 'EMPTY_MESSAGE']];
        }

        $conversationId = $this->toPositiveIntOrNull($params['conversation_id'] ?? null);

        try {
            $userId = $this->currentUserId();
            $result = (new KnowledgeChatService())->ask($userId, $message, $conversationId);
            $assistant = $result['assistant_message'];

            return [
                'success' => true,
                'message' => 'Message sent successfully',
                'data' => [
                    'conversation_id' => (int)$result['conversation_id'],
                    'conversation_title' => (string)$result['conversation_title'],
                    'message_id' => (int)$assistant['id'],
                    'role' => (string)($assistant['role'] ?: 'assistant'),
                    'message' => (string)$assistant['message'],
                    'created_at' => (string)($assistant['created_at_iso'] ?? ''),
                    'confidence' => $result['confidence'] ?? null,
                    'sources' => $this->mapSources($result['sources'] ?? []),
                    'related' => $this->mapSources($result['related'] ?? []),
                    'follow_ups' => array_values($result['follow_ups'] ?? []),
                ],
            ];
        } catch (\InvalidArgumentException $e) {
            http_response_code(422);

            return ['success' => false, 'message' => $e->getMessage(), 'error' => ['code' => 'INVALID_MESSAGE']];
        } catch (\Plugin\KnowledgeAssistant\Ai\KnowledgeAiException $e) {
            // KnowledgeAiException extends RuntimeException, so this must be caught
            // ahead of the generic RuntimeException branch below. It always means
            // "the AI provider itself failed" (unreachable, bad response, rate
            // limited by the provider) - never a conversation/state conflict.
            $providerRateLimited = stripos($e->getMessage(), 'rate limit') !== false;
            http_response_code($providerRateLimited ? 429 : 503);

            return ['success' => false, 'message' => $e->getMessage(), 'error' => ['code' => $providerRateLimited ? 'RATE_LIMITED' : 'AI_PROVIDER_UNAVAILABLE']];
        } catch (\RuntimeException $e) {
            [$status, $code] = $this->mapRuntimeError($e->getMessage());
            http_response_code($status);

            return ['success' => false, 'message' => $e->getMessage(), 'error' => ['code' => $code]];
        } catch (\Throwable $e) {
            http_response_code(503);
            $this->logUnexpectedError($e, 'chat');

            return ['success' => false, 'message' => 'The assistant could not answer right now. Please try again later.', 'error' => ['code' => 'AI_PROVIDER_UNAVAILABLE']];
        }
    }

    // ------------------------------------------------------------------ conversations
    //
    // Three separate routes rather than one method branching on HTTP verb.
    // The existing web widget (KnowledgeassistantLmsController) never
    // dispatches by verb either - ask/archive/restore/rename are all plain
    // POST actions identified by their own route name - and mobile/LMS
    // clients here mostly only reliably send POST. Every method below
    // accepts its parameters (conversation_id, page, per_page) regardless
    // of whether they arrive via query string or POST/JSON body, so GET or
    // POST both work; POST is the intended primary usage.

    /** Route: /api/knowledge-ai/conversations (params: page?, per_page?). Paginated list for the authenticated user. */
    public function conversations($params)
    {
        if (!$this->userCanUseAssistant()) {
            http_response_code(403);

            return ['success' => false, 'message' => 'The Knowledge Assistant is not available to your account.', 'error' => ['code' => 'ASSISTANT_UNAVAILABLE']];
        }

        return $this->conversationList($params);
    }

    /** Route: /api/knowledge-ai/getconversation (param: conversation_id). Conversation + its messages, chronological order. */
    public function getconversation($params)
    {
        if (!$this->userCanUseAssistant()) {
            http_response_code(403);

            return ['success' => false, 'message' => 'The Knowledge Assistant is not available to your account.', 'error' => ['code' => 'ASSISTANT_UNAVAILABLE']];
        }

        $conversationId = $this->resolveConversationId($params);
        if ($conversationId <= 0) {
            http_response_code(422);

            return ['success' => false, 'message' => 'Missing conversation reference.', 'error' => ['code' => 'INVALID_REQUEST']];
        }

        return $this->conversationDetail($conversationId);
    }

    /**
     * Route: /api/knowledge-ai/deleteconversation (param: conversation_id).
     * Reuses KnowledgeChatConversationService::archiveOwned() - see the
     * class docblock for why this is archive, not a hard delete.
     */
    public function deleteconversation($params)
    {
        if (!$this->userCanUseAssistant()) {
            http_response_code(403);

            return ['success' => false, 'message' => 'The Knowledge Assistant is not available to your account.', 'error' => ['code' => 'ASSISTANT_UNAVAILABLE']];
        }

        $conversationId = $this->resolveConversationId($params);
        if ($conversationId <= 0) {
            http_response_code(422);

            return ['success' => false, 'message' => 'Missing conversation reference.', 'error' => ['code' => 'INVALID_REQUEST']];
        }

        return $this->archiveConversationOwned($conversationId);
    }

    /** Route: /api/knowledge-ai/renameconversation (params: conversation_id, title). Reuses KnowledgeChatConversationService::renameOwned(). */
    public function renameconversation($params)
    {
        if (!$this->userCanUseAssistant()) {
            http_response_code(403);

            return ['success' => false, 'message' => 'The Knowledge Assistant is not available to your account.', 'error' => ['code' => 'ASSISTANT_UNAVAILABLE']];
        }

        $conversationId = $this->resolveConversationId($params);
        if ($conversationId <= 0) {
            http_response_code(422);

            return ['success' => false, 'message' => 'Missing conversation reference.', 'error' => ['code' => 'INVALID_REQUEST']];
        }

        try {
            $data = (new KnowledgeChatConversationService())->renameOwned($conversationId, $this->currentUserId(), (string)($params['title'] ?? ''));

            return [
                'success' => true,
                'message' => 'Conversation renamed successfully',
                'data' => ['conversation_id' => (int)$data['conversation_id'], 'title' => (string)$data['title']],
            ];
        } catch (\InvalidArgumentException $e) {
            http_response_code(422);

            return ['success' => false, 'message' => $e->getMessage(), 'error' => ['code' => 'INVALID_TITLE']];
        } catch (\RuntimeException $e) {
            $notFound = $e->getMessage() === 'Conversation not found.';
            http_response_code($notFound ? 404 : 409);

            return ['success' => false, 'message' => $e->getMessage(), 'error' => ['code' => $notFound ? 'CONVERSATION_NOT_FOUND' : 'CONVERSATION_CONFLICT']];
        } catch (\Throwable $e) {
            http_response_code(500);
            $this->logUnexpectedError($e, 'rename_conversation');

            return ['success' => false, 'message' => 'An unexpected error occurred. Please try again later.', 'error' => ['code' => 'SERVER_ERROR']];
        }
    }

    /** Route: /api/knowledge-ai/archivedconversations (params: page?, per_page?). Paginated archived list for the authenticated user. */
    public function archivedconversations($params)
    {
        if (!$this->userCanUseAssistant()) {
            http_response_code(403);

            return ['success' => false, 'message' => 'The Knowledge Assistant is not available to your account.', 'error' => ['code' => 'ASSISTANT_UNAVAILABLE']];
        }

        return $this->conversationList($params, true);
    }

    /** Route: /api/knowledge-ai/restoreconversation (param: conversation_id). Reuses KnowledgeChatConversationService::restoreOwned(). */
    public function restoreconversation($params)
    {
        if (!$this->userCanUseAssistant()) {
            http_response_code(403);

            return ['success' => false, 'message' => 'The Knowledge Assistant is not available to your account.', 'error' => ['code' => 'ASSISTANT_UNAVAILABLE']];
        }

        $conversationId = $this->resolveConversationId($params);
        if ($conversationId <= 0) {
            http_response_code(422);

            return ['success' => false, 'message' => 'Missing conversation reference.', 'error' => ['code' => 'INVALID_REQUEST']];
        }

        try {
            (new KnowledgeChatConversationService())->restoreOwned($conversationId, $this->currentUserId());

            return [
                'success' => true,
                'message' => 'Conversation restored successfully',
                'data' => ['conversation_id' => $conversationId],
            ];
        } catch (\RuntimeException $e) {
            $notFound = $e->getMessage() === 'Conversation not found.';
            http_response_code($notFound ? 404 : 409);

            return ['success' => false, 'message' => $e->getMessage(), 'error' => ['code' => $notFound ? 'CONVERSATION_NOT_FOUND' : 'CONVERSATION_CONFLICT']];
        } catch (\Throwable $e) {
            http_response_code(500);
            $this->logUnexpectedError($e, 'restore_conversation');

            return ['success' => false, 'message' => 'An unexpected error occurred. Please try again later.', 'error' => ['code' => 'SERVER_ERROR']];
        }
    }

    private function conversationList(array $params, bool $archived = false): array
    {
        try {
            $userId = $this->currentUserId();
            $page = max(1, (int)($params['page'] ?? 1));
            $perPage = max(1, min(50, (int)($params['per_page'] ?? 20)));
            $offset = ($page - 1) * $perPage;

            $repository = new KnowledgeChatConversationRepository();
            $messages = new KnowledgeChatMessageRepository();
            if ($archived) {
                $rows = $repository->listArchivedForUserPaged($userId, $perPage, $offset);
                $total = $repository->countArchivedForUser($userId);
            } else {
                $rows = $repository->listActiveForUserPaged($userId, $perPage, $offset);
                $total = $repository->countActiveForUser($userId);
            }

            $items = array_map(static function (array $conversation) use ($messages): array {
                $last = $messages->history((int)$conversation['id'], 1);
                $lastMessage = $last ? (string)end($last)['message'] : '';
                $timestamp = KnowledgeChatTimestamp::format((string)($conversation['updated_at'] ?? $conversation['created_at']));

                return [
                    'id' => (int)$conversation['id'],
                    'title' => (string)$conversation['title'],
                    'last_message' => $lastMessage,
                    'updated_at' => (string)($timestamp['created_at_iso'] ?? ''),
                ];
            }, $rows);

            return [
                'success' => true,
                'message' => 'Conversations fetched successfully',
                'data' => [
                    'items' => $items,
                    'pagination' => ['page' => $page, 'per_page' => $perPage, 'total' => $total],
                ],
            ];
        } catch (\Throwable $e) {
            http_response_code(500);
            $this->logUnexpectedError($e, 'conversation_list');

            return ['success' => false, 'message' => 'An unexpected error occurred. Please try again later.', 'error' => ['code' => 'SERVER_ERROR']];
        }
    }

    private function conversationDetail(int $conversationId): array
    {
        try {
            $userId = $this->currentUserId();
            $repository = new KnowledgeChatConversationRepository();
            $conversation = $repository->owned($conversationId, $userId);
            if ($conversation === null) {
                http_response_code(404);

                return ['success' => false, 'message' => 'Conversation not found.', 'error' => ['code' => 'CONVERSATION_NOT_FOUND']];
            }

            $messages = (new KnowledgeChatMessageRepository())->list($conversationId);
            $normalized = array_map(function (array $message): array {
                $timestamp = KnowledgeChatTimestamp::format((string)($message['created_at'] ?? ''));

                return [
                    'id' => (int)$message['id'],
                    'role' => (string)$message['role'],
                    'message' => (string)$message['message'],
                    'created_at' => (string)($timestamp['created_at_iso'] ?? ''),
                    'sources' => $this->mapSources($message['sources'] ?? []),
                ];
            }, $messages);

            return [
                'success' => true,
                'message' => 'Conversation fetched successfully',
                'data' => [
                    'id' => (int)$conversation['id'],
                    'title' => (string)$conversation['title'],
                    'archived' => $conversation['archived_at'] !== null,
                    'messages' => $normalized,
                ],
            ];
        } catch (\Throwable $e) {
            http_response_code(500);
            $this->logUnexpectedError($e, 'conversation_detail');

            return ['success' => false, 'message' => 'An unexpected error occurred. Please try again later.', 'error' => ['code' => 'SERVER_ERROR']];
        }
    }

    /** Reuses KnowledgeChatConversationService::archiveOwned() - see the class docblock for why this is archive, not a hard delete. */
    private function archiveConversationOwned(int $conversationId): array
    {
        try {
            $userId = $this->currentUserId();
            (new KnowledgeChatConversationService())->archiveOwned($conversationId, $userId);

            return [
                'success' => true,
                'message' => 'Conversation deleted successfully',
                'data' => ['conversation_id' => $conversationId],
            ];
        } catch (\RuntimeException $e) {
            $notFound = $e->getMessage() === 'Conversation not found.';
            http_response_code($notFound ? 404 : 409);

            return ['success' => false, 'message' => $e->getMessage(), 'error' => ['code' => $notFound ? 'CONVERSATION_NOT_FOUND' : 'CONVERSATION_CONFLICT']];
        } catch (\Throwable $e) {
            http_response_code(500);
            $this->logUnexpectedError($e, 'delete_conversation');

            return ['success' => false, 'message' => 'An unexpected error occurred. Please try again later.', 'error' => ['code' => 'SERVER_ERROR']];
        }
    }

    // ------------------------------------------------------------------ internals

    /**
     * Records the real exception server-side (never sent to the client -
     * responses only ever carry the generic message + error code). Mirrors
     * the exact logging convention this plugin already uses elsewhere
     * (see plugins/KnowledgeAssistant/Event.php).
     */
    private function logUnexpectedError(\Throwable $e, string $operation): void
    {
        require_once _base_ . '/lib/logging/ApplicationLogger.php';
        \ApplicationLogger::logError('Knowledge Assistant API request failed.', [
            'component' => 'knowledgeassistant',
            'operation' => $operation,
            'exception' => $e,
        ]);
    }

    /** The authenticated user's id, established purely from the validated API token - never from client-supplied input. */
    private function currentUserId(): int
    {
        return (int)Tangerine365User::getCurrentUser()->getIdSt();
    }

    /** A path segment (/conversations/{id}) or a conversation_id query/body param - never trusted beyond identifying which row to look up under the current user's ownership. */
    private function resolveConversationId(array $params): int
    {
        if (isset($params[0]) && ctype_digit((string)$params[0])) {
            return (int)$params[0];
        }
        if (isset($params['conversation_id']) && ctype_digit((string)$params['conversation_id'])) {
            return (int)$params['conversation_id'];
        }

        return 0;
    }

    private function toPositiveIntOrNull($value): ?int
    {
        if ($value === null || $value === '') {
            return null;
        }
        $value = (int)$value;

        return $value > 0 ? $value : null;
    }

    private function mapSources(array $sources): array
    {
        return array_values(array_map(static function (array $source): array {
            return [
                'id' => (int)($source['id'] ?? 0),
                'title' => (string)($source['title'] ?? ''),
                'type' => (string)($source['type'] ?? ''),
                'section' => (string)($source['section'] ?? ''),
                'url' => (string)($source['url'] ?? ''),
            ];
        }, $sources));
    }

    /**
     * KnowledgeChatService signals distinct failure modes only through
     * RuntimeException messages (no dedicated exception subclasses exist
     * to catch on). This mirrors that same message-based mapping the web
     * controller already relies on (e.g. "Conversation not found." -> a
     * specific status there too), just translated to HTTP status + a
     * stable machine-readable code for mobile.
     *
     * @return array{0:int,1:string}
     */
    private function mapRuntimeError(string $message): array
    {
        switch ($message) {
            case 'Too many questions were sent. Please wait a moment and try again.':
                return [429, 'RATE_LIMITED'];
            case 'Conversation not found.':
                return [404, 'CONVERSATION_NOT_FOUND'];
            case 'This conversation is archived. Restore it before continuing.':
                return [409, 'CONVERSATION_ARCHIVED'];
            case 'The Knowledge Assistant is currently unavailable.':
                return [503, 'ASSISTANT_UNAVAILABLE'];
            case 'The Knowledge Assistant has not been configured yet.':
                return [503, 'AI_PROVIDER_UNAVAILABLE'];
            default:
                return [409, 'REQUEST_CONFLICT'];
        }
    }
}
