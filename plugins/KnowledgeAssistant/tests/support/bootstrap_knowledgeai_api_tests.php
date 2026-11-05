<?php

/**
 * Shared bootstrap for Knowledge_ai_API tests. Consistent with this repo's
 * existing testing precedent (see plugins/Tangerinelive/tests/support), the
 * classes under test call app-global functions/classes (checkPerm(),
 * Tangerine365User, Settings, the KnowledgeAssistant plugin's own services) that
 * only exist inside a full FormaLMS request. This file provides minimal,
 * deterministic stand-ins so api/lib/api.knowledge-ai.php can be exercised
 * in a bare PHPUnit process.
 *
 * The real api/lib/lib.api.php (the API base class Knowledge_ai_API
 * extends) IS required for real below - it only declares a class, it does
 * not touch the database or session at declaration time, and every test
 * constructs Knowledge_ai_API via ReflectionClass::newInstanceWithoutConstructor()
 * specifically so the real (DB-touching) constructor never runs.
 *
 * All controllable behavior lives on KnowledgeAiTestState. Call
 * KnowledgeAiTestState::reset() in setUp() so tests don't leak state into
 * each other.
 */

namespace {

if (!defined('IN_TANGERINE365')) {
    define('IN_TANGERINE365', true);
}
if (!defined('_base_')) {
    define('_base_', dirname(__DIR__, 4));
}
if (!defined('_plugins_')) {
    define('_plugins_', _base_ . '/plugins');
}

/**
 * Knowledge_ai_API legitimately calls http_response_code() to set real HTTP
 * statuses (404/403/422/...), exactly like the sibling Knowledge_API class
 * already does in production. Under a real web SAPI that's harmless. Under
 * PHP's CLI SAPI, ANY prior stdout output - including PHPUnit's own "."
 * progress output between tests - makes the CLI runtime treat "headers" as
 * already sent, so http_response_code() raises a warning. PHPUnit's default
 * error handler turns that warning into a test failure, which would fail
 * tests for a CLI-only quirk that says nothing about whether the class
 * under test is correct. This handler suppresses only that one specific,
 * benign warning; every other warning/error/notice still surfaces normally.
 */
set_error_handler(static function (int $errno, string $errstr) {
    if ($errno === E_WARNING && strpos($errstr, 'http_response_code(): Cannot set response code - headers already sent') === 0) {
        return true;
    }

    return false;
}, E_WARNING);

final class KnowledgeAiTestState
{
    public static bool $pluginActive = true;
    public static bool $settingsEnabled = true;
    public static bool $permission = true;
    public static int $currentUserId = 4242;

    /** 'success' | 'invalid' | 'rate_limited' | 'provider_down' | 'provider_rate_limited' | 'not_configured' */
    public static string $chatBehavior = 'success';
    /** Records the $userId Knowledge_ai_API actually passed into KnowledgeChatService::ask(), for asserting it is never client-controlled. */
    public static ?int $lastAskUserId = null;
    public static ?int $lastAskConversationId = null;

    /** @var array<int, array{id:int,title:string,user_id:int,archived_at:?string,created_at:string,updated_at:string}> */
    public static array $conversations = [];
    /** @var array<int, array<int, array{id:int,role:string,message:string,sources:array,created_at:string}>> */
    public static array $messagesByConversation = [];

    public static function reset(): void
    {
        self::$pluginActive = true;
        self::$settingsEnabled = true;
        self::$permission = true;
        self::$currentUserId = 4242;
        self::$chatBehavior = 'success';
        self::$lastAskUserId = null;
        self::$lastAskConversationId = null;
        self::$conversations = [
            123 => ['id' => 123, 'title' => 'Leave policy questions', 'user_id' => 4242, 'archived_at' => null, 'created_at' => '2026-09-19 10:00:00', 'updated_at' => '2026-09-19 16:30:00'],
            999 => ['id' => 999, 'title' => "Another user's chat", 'user_id' => 7000, 'archived_at' => null, 'created_at' => '2026-09-19 10:00:00', 'updated_at' => '2026-09-19 10:00:00'],
        ];
        self::$messagesByConversation = [
            123 => [
                ['id' => 1, 'role' => 'user', 'message' => 'What is the leave policy?', 'sources' => [], 'created_at' => '2026-09-19 16:29:00'],
                ['id' => 2, 'role' => 'assistant', 'message' => 'Employees are entitled to...', 'sources' => [['id' => 25, 'title' => 'Employee Handbook', 'type' => 'PDF', 'section' => 'Leave', 'url' => 'index.php?r=lms/knowledgerepo/view&id=25', 'score' => 18.0]], 'created_at' => '2026-09-19 16:30:00'],
            ],
        ];
    }
}
KnowledgeAiTestState::reset();

if (!function_exists('checkPerm')) {
    function checkPerm($token, $return_value = false, $module = false, $platform = false)
    {
        return KnowledgeAiTestState::$permission;
    }
}

} // end namespace {}

namespace Tangerine365\lib {
    final class Tangerine365User
    {
        public static function getCurrentUser(): self
        {
            return new self();
        }

        public function getIdSt(): int
        {
            return \KnowledgeAiTestState::$currentUserId;
        }

        public function matchUserRole($roleid): bool
        {
            return \KnowledgeAiTestState::$permission;
        }
    }
}

namespace Plugin\KnowledgeAssistant\Support {
    final class Settings
    {
        public static function enabled(): bool
        {
            return \KnowledgeAiTestState::$settingsEnabled;
        }
    }

    final class KnowledgeChatTimestamp
    {
        public static function format(string $createdAt): array
        {
            $timestamp = strtotime($createdAt) ?: time();

            return [
                'created_at' => $createdAt,
                'created_at_iso' => date(DATE_ATOM, $timestamp),
                'created_at_display' => date('g:i A', $timestamp),
                'created_at_title' => date('M j, Y \a\t g:i A', $timestamp),
                'date_key' => date('Y-m-d', $timestamp),
                'date_label' => 'Today',
            ];
        }
    }
}

namespace Plugin\KnowledgeAssistant {
    final class Plugin
    {
        public static function isAvailable(): bool
        {
            return \KnowledgeAiTestState::$pluginActive;
        }
    }
}

namespace Plugin\KnowledgeAssistant\Ai {
    final class KnowledgeAiException extends \RuntimeException
    {
    }
}

namespace Plugin\KnowledgeAssistant\Conversation {
    /** Stands in for the real orchestrator. Records the userId it was called with so tests can assert the API layer never trusts client-supplied identity. */
    final class KnowledgeChatService
    {
        public function ask(int $userId, string $question, ?int $conversationId = null): array
        {
            \KnowledgeAiTestState::$lastAskUserId = $userId;
            \KnowledgeAiTestState::$lastAskConversationId = $conversationId;

            switch (\KnowledgeAiTestState::$chatBehavior) {
                case 'invalid':
                    throw new \InvalidArgumentException('Your question is too long.');
                case 'rate_limited':
                    throw new \RuntimeException('Too many questions were sent. Please wait a moment and try again.');
                case 'not_configured':
                    throw new \RuntimeException('The Knowledge Assistant has not been configured yet.');
                case 'provider_down':
                    throw new \Plugin\KnowledgeAssistant\Ai\KnowledgeAiException('The AI provider could not be reached.');
                case 'provider_rate_limited':
                    throw new \Plugin\KnowledgeAssistant\Ai\KnowledgeAiException('The AI provider rate limit was reached.');
            }

            $resolvedConversationId = $conversationId ?? 555;

            return [
                'conversation_id' => $resolvedConversationId,
                'conversation_title' => $question,
                'sources' => [['id' => 25, 'title' => 'Employee Handbook', 'type' => 'PDF', 'section' => 'Leave', 'url' => 'index.php?r=lms/knowledgerepo/view&id=25', 'score' => 18.0]],
                'related' => [],
                'confidence' => 'high',
                'follow_ups' => ['What about sick leave?'],
                'assistant_message' => [
                    'id' => 456,
                    'role' => 'assistant',
                    'message' => 'Employees are entitled to 20 days.',
                    'created_at_iso' => '2026-09-19T16:30:00+01:00',
                ],
            ];
        }
    }

    /** Mirrors the real service: owner-only archive, matching the plugin's actual "delete = archive, not permanent" behavior for end users. */
    final class KnowledgeChatConversationService
    {
        public function archiveOwned(int $conversationId, int $userId): void
        {
            $conversation = \KnowledgeAiTestState::$conversations[$conversationId] ?? null;
            if ($conversation === null || (int)$conversation['user_id'] !== $userId) {
                throw new \RuntimeException('Conversation not found.');
            }
            if ($conversation['archived_at'] !== null) {
                throw new \RuntimeException('Conversation is already archived.');
            }
            \KnowledgeAiTestState::$conversations[$conversationId]['archived_at'] = '2026-09-19 17:00:00';
        }

        public function restoreOwned(int $conversationId, int $userId): void
        {
            $conversation = \KnowledgeAiTestState::$conversations[$conversationId] ?? null;
            if ($conversation === null || (int)$conversation['user_id'] !== $userId) {
                throw new \RuntimeException('Conversation not found.');
            }
            if ($conversation['archived_at'] === null) {
                throw new \RuntimeException('Conversation is not archived.');
            }
            \KnowledgeAiTestState::$conversations[$conversationId]['archived_at'] = null;
        }

        public function renameOwned(int $conversationId, int $userId, string $title): array
        {
            $title = trim($title);
            if ($title === '') {
                throw new \InvalidArgumentException('Chat title is required.');
            }
            if (mb_strlen($title) > 150) {
                throw new \InvalidArgumentException('Chat title must be 150 characters or fewer.');
            }
            $conversation = \KnowledgeAiTestState::$conversations[$conversationId] ?? null;
            if ($conversation === null || (int)$conversation['user_id'] !== $userId) {
                throw new \RuntimeException('Conversation not found.');
            }
            \KnowledgeAiTestState::$conversations[$conversationId]['title'] = $title;

            return ['conversation_id' => $conversationId, 'title' => $title];
        }
    }
}

namespace Plugin\KnowledgeAssistant\Repository {
    final class KnowledgeChatConversationRepository
    {
        public function owned(int $id, int $userId): ?array
        {
            $conversation = \KnowledgeAiTestState::$conversations[$id] ?? null;

            return ($conversation !== null && (int)$conversation['user_id'] === $userId) ? $conversation : null;
        }

        public function listActiveForUserPaged(int $userId, int $limit, int $offset): array
        {
            $rows = array_values(array_filter(\KnowledgeAiTestState::$conversations, static function (array $c) use ($userId): bool {
                return (int)$c['user_id'] === $userId && $c['archived_at'] === null;
            }));

            return array_slice($rows, $offset, $limit);
        }

        public function countActiveForUser(int $userId): int
        {
            return count(array_filter(\KnowledgeAiTestState::$conversations, static function (array $c) use ($userId): bool {
                return (int)$c['user_id'] === $userId && $c['archived_at'] === null;
            }));
        }

        public function listArchivedForUserPaged(int $userId, int $limit, int $offset): array
        {
            $rows = array_values(array_filter(\KnowledgeAiTestState::$conversations, static function (array $c) use ($userId): bool {
                return (int)$c['user_id'] === $userId && $c['archived_at'] !== null;
            }));

            return array_slice($rows, $offset, $limit);
        }

        public function countArchivedForUser(int $userId): int
        {
            return count(array_filter(\KnowledgeAiTestState::$conversations, static function (array $c) use ($userId): bool {
                return (int)$c['user_id'] === $userId && $c['archived_at'] !== null;
            }));
        }
    }

    final class KnowledgeChatMessageRepository
    {
        public function list(int $conversationId): array
        {
            return \KnowledgeAiTestState::$messagesByConversation[$conversationId] ?? [];
        }

        public function history(int $conversationId, int $limit): array
        {
            return array_slice($this->list($conversationId), -$limit);
        }
    }
}

namespace {
    // lib.rest.php defines _REST_PARAM_NAME and friends, which the real
    // API::populateParams() (called via Knowledge_ai_API::call()) reads.
    // In production api/rest.php always requires this before dispatching;
    // here nothing else would.
    require_once _base_ . '/api/lib/lib.rest.php';
    require_once _base_ . '/api/lib/api.knowledge-ai.php';

    /** Builds a Knowledge_ai_API instance without running its real (DB-touching) constructor. */
    function knowledgeai_test_api(): \Knowledge_ai_API
    {
        return (new \ReflectionClass(\Knowledge_ai_API::class))->newInstanceWithoutConstructor();
    }
}
