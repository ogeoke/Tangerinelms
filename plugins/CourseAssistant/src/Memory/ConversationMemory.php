<?php

namespace Plugin\CourseAssistant\Memory;

use Plugin\AiCore\Support\SqlRepository;
use Plugin\AiCore\Support\Tenant;
use Plugin\AiCore\Unanswered\QuestionCleaner;
use Plugin\CourseAssistant\Support\Settings;

/**
 * What the Course Assistant remembers of a conversation, so that a follow-up ("and what about the lift?") is understood. It is the learner's own:
 * kept for one learner and one course, shown to that learner only (never to an administrator, and never in any report), with personal details
 * (e-mail addresses, web addresses, telephone numbers, long numbers) already taken out of it. The learner can start again at any time, which deletes it.
 *
 * It is kept for courseassistant_memory_days days (30 by default; 0 = nothing is kept and every question stands alone), at most MAX_STORED messages for
 * one learner in one course, and only the last TURNS exchanges are given to the AI with a new question. A refused question (a test), a practice quiz
 * and a failed answer are not kept.
 */
class ConversationMemory extends SqlRepository
{
    public const TURNS = 6;
    public const MAX_STORED = 40;
    public const MAX_QUESTION = 600;
    public const MAX_ANSWER = 1200;

    public static function days(): int
    {
        return Settings::int('memory_days', 30, 0, 365);
    }

    public static function enabled(): bool
    {
        return self::days() > 0;
    }

    /**
     * @return array[] the messages in order, oldest first: role (user | assistant), text. Only those not older than the days kept.
     */
    public function recent(int $userId, int $courseId, int $limit = self::MAX_STORED): array
    {
        if (!self::enabled() || $userId <= 0 || $courseId <= 0) {
            return [];
        }
        $rows = $this->rows('SELECT id, role, content FROM courseassistant_memory WHERE user_id = ' . $userId . ' AND course_id = ' . $courseId . ' AND ' . $this->site() . ' AND created_at >= ' . $this->q(date('Y-m-d H:i:s', time() - self::days() * 86400)) . ' ORDER BY id DESC');
        $rows = array_slice($rows, 0, max(0, $limit));
        $out = [];
        foreach (array_reverse($rows) as $row) {
            $out[] = ['role' => (string)$row['role'] === 'assistant' ? 'assistant' : 'user', 'text' => (string)$row['content']];
        }

        return $out;
    }

    /** @return array[] the last exchanges, for the AI: role, content; always starting with a question of the learner */
    public function forModel(int $userId, int $courseId): array
    {
        $messages = $this->recent($userId, $courseId, self::TURNS * 2);
        while ($messages && $messages[0]['role'] !== 'user') {
            array_shift($messages);
        }

        return array_map(static function (array $m): array {
            return ['role' => $m['role'], 'content' => $m['text']];
        }, $messages);
    }

    /** Keeps a question and its answer. Nothing happens when the platform keeps no memory. */
    public function remember(int $userId, int $courseId, string $question, string $answer): void
    {
        if (!self::enabled() || $userId <= 0 || $courseId <= 0) {
            return;
        }
        $question = $this->shorten(QuestionCleaner::redact($question), self::MAX_QUESTION);
        $answer = $this->shorten(trim(str_replace("\0", '', $answer)), self::MAX_ANSWER);
        if ($question === '' || $answer === '') {
            return;
        }
        if (random_int(1, 20) === 1) {
            $this->purge();
        }
        $tenant = Tenant::currentId();
        foreach ([['user', $question], ['assistant', $answer]] as [$role, $text]) {
            sql_query('INSERT INTO courseassistant_memory (user_id, course_id, tenant_id, role, content, created_at) VALUES (' . $userId . ', ' . $courseId . ', ' . ($tenant === null ? 'NULL' : $tenant) . ', ' . $this->q($role) . ', ' . $this->q($text) . ', ' . $this->now() . ')');
        }
        $keep = $this->rows('SELECT id FROM courseassistant_memory WHERE user_id = ' . $userId . ' AND course_id = ' . $courseId . ' AND ' . $this->site() . ' ORDER BY id DESC');
        if (count($keep) > self::MAX_STORED) {
            $oldest = (int)$keep[self::MAX_STORED - 1]['id'];
            sql_query('DELETE FROM courseassistant_memory WHERE user_id = ' . $userId . ' AND course_id = ' . $courseId . ' AND ' . $this->site() . ' AND id < ' . $oldest);
        }
    }

    /** The learner starts again: everything kept for this learner in this course is deleted. @return int how many messages */
    public function clear(int $userId, int $courseId): int
    {
        if ($userId <= 0 || $courseId <= 0) {
            return 0;
        }
        sql_query('DELETE FROM courseassistant_memory WHERE user_id = ' . $userId . ' AND course_id = ' . $courseId . ' AND ' . $this->site());

        return (int)sql_affected_rows();
    }

    /** Deletes what is older than the days kept; with no memory, everything of this site. */
    public function purge(): int
    {
        $days = self::days();
        if ($days <= 0) {
            sql_query('DELETE FROM courseassistant_memory WHERE ' . $this->site());
        } else {
            sql_query('DELETE FROM courseassistant_memory WHERE ' . $this->site() . ' AND created_at < ' . $this->q(date('Y-m-d H:i:s', time() - $days * 86400)));
        }

        return (int)sql_affected_rows();
    }

    private function shorten(string $text, int $max): string
    {
        $text = trim($text);

        return mb_strlen($text) > $max ? rtrim(mb_substr($text, 0, $max - 1)) . '…' : $text;
    }

    private function site(): string
    {
        $tenant = Tenant::currentId();

        return $tenant === null ? 'tenant_id IS NULL' : 'tenant_id = ' . $tenant;
    }
}
