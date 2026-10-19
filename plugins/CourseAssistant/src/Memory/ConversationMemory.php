<?php

namespace Plugin\CourseAssistant\Memory;

use Plugin\KnowledgeAssistant\Core\Support\SqlRepository;
use Plugin\KnowledgeAssistant\Core\Support\Tenant;
use Plugin\KnowledgeAssistant\Core\Unanswered\QuestionCleaner;
use Plugin\CourseAssistant\Support\Settings;

/**
 * What the Course Assistant remembers of a conversation, so that a follow-up ("and what about the lift?") is understood. It is the learner's own:
 * kept for one learner and one course (in as many separate conversations as the platform allows, courseassistant_max_conversations, 10 by default), shown to that learner only (never to an administrator, and never in any report), with personal details
 * (e-mail addresses, web addresses, telephone numbers, long numbers) already taken out of it. The learner can start a new conversation, or delete one, at any time.
 *
 * It is kept for courseassistant_memory_days days (30 by default; 0 = nothing is kept and every question stands alone), at most MAX_STORED messages in
 * one conversation, and only the last TURNS exchanges are given to the AI with a new question. A refused question (a test), a practice quiz
 * and a failed answer are not kept.
 */
class ConversationMemory extends SqlRepository
{
    public const TURNS = 6;
    public const MAX_STORED = 40;
    public const MAX_QUESTION = 600;
    public const MAX_ANSWER = 1200;
    public const MAX_CONVERSATIONS = 10;
    public const TITLE = 60;

    public static function days(): int
    {
        return Settings::int('memory_days', 30, 0, 365);
    }

    public static function enabled(): bool
    {
        return self::days() > 0;
    }

    /** how many separate conversations one learner may keep in one course (courseassistant_max_conversations) */
    public static function maxConversations(): int
    {
        return Settings::int('max_conversations', self::MAX_CONVERSATIONS, 1, 50);
    }

    /**
     * The learner's conversations in this course, the one used last first: id, title (the first question, shortened), updated (when), messages (how many).
     *
     * @return array[]
     */
    public function threads(int $userId, int $courseId): array
    {
        if (!self::enabled() || $userId <= 0 || $courseId <= 0) {
            return [];
        }
        $rows = $this->rows('SELECT t.id, t.title, t.updated_at, (SELECT COUNT(*) FROM courseassistant_memory m WHERE m.thread_id = t.id) AS messages, (SELECT MAX(m.id) FROM courseassistant_memory m WHERE m.thread_id = t.id) AS last_message FROM courseassistant_threads t WHERE t.user_id = ' . $userId . ' AND t.course_id = ' . $courseId . ' AND ' . $this->site('t.')
            . ' AND t.updated_at >= ' . $this->q(date('Y-m-d H:i:s', time() - self::days() * 86400)) . ' ORDER BY t.updated_at DESC, last_message DESC, t.id DESC');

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

    /** true when this conversation exists and is this learner's own, in this course */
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
            throw new \RuntimeException('You already have ' . $max . ' conversations in this course. Delete one to start a new one.');
        }
    }

    /**
     * @return array[] the messages of one conversation in order, oldest first: role (user | assistant), text. Only those not older than the days kept.
     */
    public function recent(int $userId, int $courseId, int $threadId, int $limit = self::MAX_STORED): array
    {
        if (!self::enabled() || $userId <= 0 || $courseId <= 0 || $threadId <= 0 || !$this->owns($userId, $courseId, $threadId)) {
            return [];
        }
        $rows = $this->rows('SELECT id, role, content FROM courseassistant_memory WHERE thread_id = ' . $threadId . ' AND user_id = ' . $userId . ' AND ' . $this->site() . ' AND created_at >= ' . $this->q(date('Y-m-d H:i:s', time() - self::days() * 86400)) . ' ORDER BY id DESC');
        $rows = array_slice($rows, 0, max(0, $limit));
        $out = [];
        foreach (array_reverse($rows) as $row) {
            $out[] = ['role' => (string)$row['role'] === 'assistant' ? 'assistant' : 'user', 'text' => (string)$row['content']];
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

        return array_map(static function (array $m): array {
            return ['role' => $m['role'], 'content' => $m['text']];
        }, $messages);
    }

    /**
     * Keeps a question and its answer in a conversation (a new one when $threadId is null). Nothing happens when the platform keeps no memory.
     *
     * @return int the conversation it was kept in, 0 when nothing was kept
     */
    public function remember(int $userId, int $courseId, ?int $threadId, string $question, string $answer): int
    {
        if (!self::enabled() || $userId <= 0 || $courseId <= 0) {
            return 0;
        }
        $question = $this->shorten(QuestionCleaner::redact($question), self::MAX_QUESTION);
        $answer = $this->shorten(trim(str_replace("\0", '', $answer)), self::MAX_ANSWER);
        if ($question === '' || $answer === '') {
            return 0;
        }
        if (random_int(1, 20) === 1) {
            $this->purge();
        }
        $tenant = Tenant::currentId();
        if ($threadId === null) {
            $this->assertRoom($userId, $courseId);
            sql_query('INSERT INTO courseassistant_threads (user_id, course_id, tenant_id, title, created_at, updated_at) VALUES (' . $userId . ', ' . $courseId . ', ' . ($tenant === null ? 'NULL' : $tenant) . ', ' . $this->q($this->shorten($question, self::TITLE)) . ', ' . $this->now() . ', ' . $this->now() . ')');
            $threadId = (int)sql_insert_id();
        } elseif (!$this->owns($userId, $courseId, $threadId)) {
            return 0;
        }
        foreach ([['user', $question], ['assistant', $answer]] as [$role, $text]) {
            sql_query('INSERT INTO courseassistant_memory (user_id, course_id, tenant_id, thread_id, role, content, created_at) VALUES (' . $userId . ', ' . $courseId . ', ' . ($tenant === null ? 'NULL' : $tenant) . ', ' . $threadId . ', ' . $this->q($role) . ', ' . $this->q($text) . ', ' . $this->now() . ')');
        }
        sql_query('UPDATE courseassistant_threads SET updated_at = ' . $this->now() . ' WHERE id = ' . $threadId . ' AND user_id = ' . $userId);
        $keep = $this->rows('SELECT id FROM courseassistant_memory WHERE thread_id = ' . $threadId . ' ORDER BY id DESC');
        if (count($keep) > self::MAX_STORED) {
            $oldest = (int)$keep[self::MAX_STORED - 1]['id'];
            sql_query('DELETE FROM courseassistant_memory WHERE thread_id = ' . $threadId . ' AND id < ' . $oldest);
        }

        return $threadId;
    }

    /**
     * The learner deletes one conversation, or all of theirs in this course when $threadId is null.
     *
     * @return int how many messages
     */
    public function clear(int $userId, int $courseId, ?int $threadId = null): int
    {
        if ($userId <= 0 || $courseId <= 0) {
            return 0;
        }
        $one = $threadId === null ? '' : ' AND thread_id = ' . (int)$threadId;
        sql_query('DELETE FROM courseassistant_memory WHERE user_id = ' . $userId . ' AND course_id = ' . $courseId . ' AND ' . $this->site() . $one);
        $deleted = (int)sql_affected_rows();
        sql_query('DELETE FROM courseassistant_threads WHERE user_id = ' . $userId . ' AND course_id = ' . $courseId . ' AND ' . $this->site() . ($threadId === null ? '' : ' AND id = ' . (int)$threadId));

        return $deleted;
    }

    /** Deletes what is older than the days kept (and the conversations left empty); with no memory, everything of this site. */
    public function purge(): int
    {
        $days = self::days();
        if ($days <= 0) {
            sql_query('DELETE FROM courseassistant_memory WHERE ' . $this->site());
            $deleted = (int)sql_affected_rows();
            sql_query('DELETE FROM courseassistant_threads WHERE ' . $this->site());

            return $deleted;
        }
        sql_query('DELETE FROM courseassistant_memory WHERE ' . $this->site() . ' AND created_at < ' . $this->q(date('Y-m-d H:i:s', time() - $days * 86400)));
        $deleted = (int)sql_affected_rows();
        sql_query('DELETE FROM courseassistant_threads WHERE ' . $this->site() . ' AND updated_at < ' . $this->q(date('Y-m-d H:i:s', time() - $days * 86400)));
        sql_query('DELETE FROM courseassistant_threads WHERE ' . $this->site() . ' AND NOT EXISTS (SELECT 1 FROM courseassistant_memory m WHERE m.thread_id = courseassistant_threads.id)');

        return $deleted;
    }

    /**
     * The scheduled cleanup (see UnansweredStore::purgeAll for the rule): the platform's own conversations follow the platform's days, a tenant's are
     * never kept longer than a year. Conversations left empty are removed too.
     *
     * @return int how many messages were deleted
     */
    public function purgeAll(): int
    {
        $days = self::days();
        $cut = $this->q(date('Y-m-d H:i:s', time() - ($days > 0 ? $days : 365) * 86400));
        $old = $this->q(date('Y-m-d H:i:s', time() - 365 * 86400));
        sql_query('DELETE FROM courseassistant_memory WHERE ' . ($days > 0 ? '(tenant_id IS NULL AND created_at < ' . $cut . ') OR (tenant_id IS NOT NULL AND created_at < ' . $old . ')' : 'tenant_id IS NULL OR created_at < ' . $old));
        $deleted = (int)sql_affected_rows();
        sql_query('DELETE FROM courseassistant_threads WHERE NOT EXISTS (SELECT 1 FROM courseassistant_memory m WHERE m.thread_id = courseassistant_threads.id) AND updated_at < ' . $this->q(date('Y-m-d H:i:s', time() - 86400)));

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
