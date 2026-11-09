<?php

namespace Plugin\KnowledgeAssistant\Course\Memory;

use Plugin\KnowledgeAssistant\Core\Support\SqlRepository;
use Plugin\KnowledgeAssistant\Core\Support\Tenant;
use Plugin\KnowledgeAssistant\Core\Unanswered\QuestionCleaner;
use Plugin\KnowledgeAssistant\Course\Support\Settings;
use Plugin\KnowledgeAssistant\Repository\KnowledgeChatConversationRepository;
use Plugin\KnowledgeAssistant\Repository\KnowledgeChatMessageRepository;

/**
 * The learner's help in a course is a conversation of the Knowledge AI Assistant, kept in the assistant's own tables (knowledge_chat_conversations with
 * the course it belongs to, and knowledge_chat_messages) so that a follow-up ("and what about the lift?") is understood and the learner finds it again in
 * the same chat. It is the learner's own: kept for one learner and one course (in as many conversations as the platform allows,
 * knowledgeassistant_course_max_conversations, 10 by default), shown to that learner only. The administration never lists it. The learner archives a conversation to
 * make room for another; an administrator can delete it.
 *
 * It is kept for knowledgeassistant_course_memory_days days (30 by default; 0 = nothing is kept and every question stands alone), at most MAX_STORED messages in
 * one conversation. What is given to the AI with a new question is only the last TURNS exchanges, with personal details (e-mail addresses, web
 * addresses, telephone numbers, long numbers) taken out of what the learner wrote and the answers cut short. A refused question (a test), a practice quiz
 * and a failed answer are not kept.
 */
class ConversationMemory extends SqlRepository
{
    public const TURNS = 6;
    public const MAX_STORED = 40;
    public const MAX_QUESTION = 1000;
    public const MAX_ANSWER = 6000;
    /** what of an earlier answer goes to the AI as context */
    public const CONTEXT_ANSWER = 1200;
    public const MAX_CONVERSATIONS = 10;
    public const TITLE = 60;

    /** the status of the messages kept here (the assistant's own use others) */
    public const STATUS = 'course';

    public static function days(): int
    {
        return Settings::int('memory_days', 30, 0, 365);
    }

    public static function enabled(): bool
    {
        return self::days() > 0;
    }

    /** how many separate conversations one learner may keep in one course (knowledgeassistant_course_max_conversations) */
    public static function maxConversations(): int
    {
        return Settings::int('max_conversations', self::MAX_CONVERSATIONS, 1, 50);
    }

    /**
     * The learner's conversations in this course, the one used last first: id, title (the first question, shortened), updated (when), messages (how many).
     * Archived ones are not listed and make room for new ones.
     *
     * @return array[]
     */
    public function threads(int $userId, int $courseId): array
    {
        if (!self::enabled() || $userId <= 0 || $courseId <= 0) {
            return [];
        }
        $rows = $this->rows('SELECT c.id, c.title, c.updated_at, (SELECT COUNT(*) FROM knowledge_chat_messages m WHERE m.conversation_id = c.id) AS messages, (SELECT MAX(m.id) FROM knowledge_chat_messages m WHERE m.conversation_id = c.id) AS last_message FROM knowledge_chat_conversations c WHERE c.user_id = ' . $userId . ' AND c.course_id = ' . $courseId . ' AND ' . $this->site('c.') . ' AND c.archived_at IS NULL'
            . ' AND c.updated_at >= ' . $this->q(date('Y-m-d H:i:s', time() - self::days() * 86400)) . ' ORDER BY c.updated_at DESC, last_message DESC, c.id DESC');

        return array_map(static function (array $r): array {
            return ['id' => (int)$r['id'], 'title' => (string)$r['title'], 'updated' => (string)$r['updated_at'], 'messages' => (int)$r['messages']];
        }, $rows);
    }

    /** the conversation most recently used, or null when there is none */
    public function latest(int $userId, int $courseId): ?int
    {
        $all = $this->threads($userId, $courseId);

        return $all ? $all[0]['id'] : null;
    }

    /** true when this conversation exists, is this learner's own, in this course, and is not archived */
    public function owns(int $userId, int $courseId, int $threadId): bool
    {
        foreach ($this->threads($userId, $courseId) as $t) {
            if ($t['id'] === $threadId) {
                return true;
            }
        }

        return false;
    }

    /** @throws \RuntimeException when the learner already has as many conversations in this course as the platform allows */
    public function assertRoom(int $userId, int $courseId): void
    {
        $max = self::maxConversations();
        if (self::enabled() && count($this->threads($userId, $courseId)) >= $max) {
            throw new \RuntimeException('You already have ' . $max . ' conversations in this course. Archive one to start a new one.');
        }
    }

    /**
     * @return array[] the messages of one conversation in order, oldest first: role (user | assistant), text, sources. Only those not older than the days kept.
     */
    public function recent(int $userId, int $courseId, int $threadId, int $limit = self::MAX_STORED): array
    {
        if (!self::enabled() || $userId <= 0 || $courseId <= 0 || $threadId <= 0 || !$this->owns($userId, $courseId, $threadId)) {
            return [];
        }
        $rows = $this->rows('SELECT id, role, message, sources_json FROM knowledge_chat_messages WHERE conversation_id = ' . $threadId . ' AND created_at >= ' . $this->q(date('Y-m-d H:i:s', time() - self::days() * 86400)) . ' ORDER BY id DESC');
        $rows = array_slice($rows, 0, max(0, $limit));
        $out = [];
        foreach (array_reverse($rows) as $row) {
            $out[] = ['role' => (string)$row['role'] === 'assistant' ? 'assistant' : 'user', 'text' => (string)$row['message'], 'sources' => \Plugin\KnowledgeAssistant\Core\Support\JsonColumn::decode($row['sources_json'] ?? '')];
        }

        return $out;
    }

    /** @return array[] the last exchanges of one conversation, for the AI: role, content; always starting with a question of the learner */
    public function forModel(int $userId, int $courseId, int $threadId): array
    {
        $messages = $this->recent($userId, $courseId, $threadId, self::TURNS * 2);
        while ($messages && $messages[0]['role'] !== 'user') {
            array_shift($messages);
        }

        return array_map(function (array $m): array {
            $text = $m['role'] === 'user' ? QuestionCleaner::redact($m['text']) : $m['text'];

            return ['role' => $m['role'], 'content' => $this->shorten($text, self::CONTEXT_ANSWER)];
        }, $messages);
    }

    /**
     * Keeps a question and its answer in a conversation (a new one when $threadId is null). Nothing happens when the platform keeps no memory.
     *
     * @param array[] $sources the lessons the answer was made from (id, title), shown with the answer when the learner opens the conversation again
     *
     * @return int the conversation it was kept in, 0 when nothing was kept
     */
    public function remember(int $userId, int $courseId, ?int $threadId, string $question, string $answer, array $sources = []): int
    {
        if (!self::enabled() || $userId <= 0 || $courseId <= 0) {
            return 0;
        }
        $question = $this->shorten(trim(str_replace("\0", '', $question)), self::MAX_QUESTION);
        $answer = $this->shorten(trim(str_replace("\0", '', $answer)), self::MAX_ANSWER);
        if ($question === '' || $answer === '') {
            return 0;
        }
        if (random_int(1, 20) === 1) {
            $this->purge();
        }
        $conversations = new KnowledgeChatConversationRepository();
        $messages = new KnowledgeChatMessageRepository();
        if ($threadId === null) {
            $this->assertRoom($userId, $courseId);
            $threadId = $conversations->create($userId, $this->shorten(QuestionCleaner::redact($question), self::TITLE), $courseId, Tenant::currentId());
        } elseif (!$this->owns($userId, $courseId, $threadId)) {
            return 0;
        }
        $messages->add($threadId, 'user', $question, [], null, self::STATUS);
        $messages->add($threadId, 'assistant', $answer, $sources, null, self::STATUS);
        $conversations->touch($threadId);
        $keep = $this->rows('SELECT id FROM knowledge_chat_messages WHERE conversation_id = ' . $threadId . ' ORDER BY id DESC');
        if (count($keep) > self::MAX_STORED) {
            $oldest = (int)$keep[self::MAX_STORED - 1]['id'];
            sql_query('DELETE FROM knowledge_chat_feedback WHERE message_id IN (SELECT id FROM knowledge_chat_messages WHERE conversation_id = ' . $threadId . ' AND id < ' . $oldest . ')');
            sql_query('DELETE FROM knowledge_chat_messages WHERE conversation_id = ' . $threadId . ' AND id < ' . $oldest);
        }

        return $threadId;
    }

    /**
     * Deletes one conversation, or all of the learner's in this course when $threadId is null (the mobile app's "delete"; on the web the learner archives).
     *
     * @return int how many messages
     */
    public function clear(int $userId, int $courseId, ?int $threadId = null): int
    {
        if ($userId <= 0 || $courseId <= 0) {
            return 0;
        }
        $one = $threadId === null ? '' : ' AND id = ' . (int)$threadId;
        $ids = array_map('intval', array_column($this->rows('SELECT id FROM knowledge_chat_conversations WHERE user_id = ' . $userId . ' AND course_id = ' . $courseId . ' AND ' . $this->site() . $one), 'id'));

        return $this->deleteConversations($ids);
    }

    /** Deletes what is older than the days kept (and the conversations left empty); with no memory, every course conversation of this site. */
    public function purge(): int
    {
        $days = self::days();
        $old = $days <= 0 ? '' : ' AND updated_at < ' . $this->q(date('Y-m-d H:i:s', time() - $days * 86400));
        $ids = array_map('intval', array_column($this->rows('SELECT id FROM knowledge_chat_conversations WHERE course_id IS NOT NULL AND ' . $this->site() . $old), 'id'));

        return $this->deleteConversations($ids);
    }

    /**
     * The scheduled cleanup (see UnansweredStore::purgeAll for the rule): the platform's own conversations follow the platform's days, a tenant's are
     * never kept longer than a year.
     *
     * @return int how many messages were deleted
     */
    public function purgeAll(): int
    {
        $days = self::days();
        $cut = $this->q(date('Y-m-d H:i:s', time() - ($days > 0 ? $days : 365) * 86400));
        $old = $this->q(date('Y-m-d H:i:s', time() - 365 * 86400));
        $where = $days > 0 ? '(tenant_id IS NULL AND updated_at < ' . $cut . ') OR (tenant_id IS NOT NULL AND updated_at < ' . $old . ')' : 'tenant_id IS NULL OR updated_at < ' . $old;
        $ids = array_map('intval', array_column($this->rows('SELECT id FROM knowledge_chat_conversations WHERE course_id IS NOT NULL AND (' . $where . ')'), 'id'));
        // a conversation left without a message (a failed first answer) is no use to anyone
        $empty = array_map('intval', array_column($this->rows('SELECT c.id FROM knowledge_chat_conversations c WHERE c.course_id IS NOT NULL AND c.updated_at < ' . $this->q(date('Y-m-d H:i:s', time() - 86400)) . ' AND NOT EXISTS (SELECT 1 FROM knowledge_chat_messages m WHERE m.conversation_id = c.id)'), 'id'));

        return $this->deleteConversations(array_values(array_unique(array_merge($ids, $empty))));
    }

    /** @param int[] $ids @return int how many messages */
    private function deleteConversations(array $ids): int
    {
        $deleted = 0;
        foreach (array_chunk($ids, 200) as $chunk) {
            $list = implode(',', $chunk);
            sql_query('DELETE FROM knowledge_chat_feedback WHERE message_id IN (SELECT id FROM knowledge_chat_messages WHERE conversation_id IN (' . $list . '))');
            sql_query('DELETE FROM knowledge_chat_messages WHERE conversation_id IN (' . $list . ')');
            $deleted += (int)sql_affected_rows();
            sql_query('DELETE FROM knowledge_chat_events WHERE conversation_id IN (' . $list . ')');
            sql_query('DELETE FROM knowledge_chat_conversations WHERE id IN (' . $list . ')');
        }

        return $deleted;
    }

    private function shorten(string $text, int $max): string
    {
        $text = trim($text);

        return mb_strlen($text) > $max ? rtrim(mb_substr($text, 0, $max - 1)) . '…' : $text;
    }

    private function site(string $prefix = ''): string
    {
        $tenant = Tenant::currentId();

        return $tenant === null ? $prefix . 'tenant_id IS NULL' : $prefix . 'tenant_id = ' . $tenant;
    }
}
