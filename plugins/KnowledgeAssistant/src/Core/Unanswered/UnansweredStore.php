<?php

namespace Plugin\KnowledgeAssistant\Core\Unanswered;

use Plugin\KnowledgeAssistant\Core\Support\Settings;
use Plugin\KnowledgeAssistant\Core\Support\SqlRepository;
use Plugin\KnowledgeAssistant\Core\Support\Tenant;

/**
 * The questions learners asked that an AI feature could not answer from its material, kept so that someone can write the answer. It is the
 * shared place the two plugins meet in: the Course Assistant writes here, the Course Creator reads from here, and neither knows about the other.
 *
 * What is kept: the question text with personal details taken out (QuestionCleaner), the course, how many times it was asked and when. Never
 * who asked. It is kept only when the site has set a number of days (knowledgeassistant_unanswered_days; 0, the default, keeps nothing), and what is older
 * is deleted. A tenant's questions are its own.
 */
class UnansweredStore extends SqlRepository
{
    public const OPEN = 'open';
    public const DRAFTED = 'drafted';
    public const DISMISSED = 'dismissed';
    /** most questions kept for one course: when there are more, the one not asked for the longest time goes */
    public const PER_COURSE = 300;

    /** @return int days the questions are kept; 0 = they are not kept */
    public static function days(): int
    {
        return Settings::int('unanswered_days', 0, 0, 365);
    }

    /** @return bool true when the question was kept (or counted again) */
    public function record(string $plugin, int $courseId, string $question): bool
    {
        $days = self::days();
        if ($days <= 0 || $courseId <= 0) {
            return false;
        }
        $cleaned = QuestionCleaner::clean($question);
        if ($cleaned === null) {
            return false;
        }
        if (random_int(1, 20) === 1) {
            $this->purge();
        }
        $key = QuestionCleaner::key($cleaned);
        $where = ' WHERE course_id = ' . $courseId . ' AND question_key = ' . $this->q($key) . ' AND ' . $this->site();
        $row = $this->row('SELECT id FROM aicore_unanswered' . $where . ' ORDER BY id DESC');
        if ($row !== null) {
            return (bool)sql_query('UPDATE aicore_unanswered SET times = times + 1, last_seen = ' . $this->now() . ' WHERE id = ' . (int)$row['id']);
        }
        $count = $this->row('SELECT COUNT(*) AS total FROM aicore_unanswered WHERE course_id = ' . $courseId . ' AND ' . $this->site());
        if ((int)($count['total'] ?? 0) >= self::PER_COURSE) {
            $oldest = $this->row('SELECT id FROM aicore_unanswered WHERE course_id = ' . $courseId . ' AND ' . $this->site() . ' ORDER BY last_seen ASC, id ASC');
            if ($oldest !== null) {
                sql_query('DELETE FROM aicore_unanswered WHERE id = ' . (int)$oldest['id']);
            }
        }
        $tenant = Tenant::currentId();

        return (bool)sql_query('INSERT INTO aicore_unanswered (tenant_id, plugin, course_id, question_key, question, times, status, draft_id, first_seen, last_seen) VALUES ('
            . ($tenant === null ? 'NULL' : $tenant) . ', ' . $this->q(mb_substr($plugin, 0, 40)) . ', ' . $courseId . ', ' . $this->q($key) . ', ' . $this->q($cleaned) . ', 1, ' . $this->q(self::OPEN) . ', NULL, ' . $this->now() . ', ' . $this->now() . ')');
    }

    /**
     * @return array[] id, question, times, last_seen, status: the questions of a course for this site, the most asked first
     */
    public function forCourse(int $courseId, string $status = self::OPEN, int $limit = 100): array
    {
        $rows = $this->rows('SELECT id, question, times, last_seen, status, draft_id FROM aicore_unanswered WHERE course_id = ' . $courseId . ' AND status = ' . $this->q($status) . ' AND ' . $this->site() . ' ORDER BY times DESC, last_seen DESC, id ASC');
        $out = [];
        foreach (array_slice($rows, 0, max(1, $limit)) as $row) {
            $out[] = ['id' => (int)$row['id'], 'question' => (string)$row['question'], 'times' => (int)$row['times'], 'last_seen' => (string)$row['last_seen'], 'status' => (string)$row['status'], 'draft_id' => $row['draft_id'] === null ? null : (int)$row['draft_id']];
        }

        return $out;
    }

    /** @return int how many questions of the course are waiting (open) */
    public function countOpen(int $courseId): int
    {
        $row = $this->row('SELECT COUNT(*) AS total FROM aicore_unanswered WHERE course_id = ' . $courseId . ' AND status = ' . $this->q(self::OPEN) . ' AND ' . $this->site());

        return (int)($row['total'] ?? 0);
    }

    /**
     * @param int[] $ids
     *
     * @return array[] the open questions among these ids that belong to the course and this site, in the order of the ids; others are left out
     */
    public function open(int $courseId, array $ids): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));
        if (!$ids) {
            return [];
        }
        $found = [];
        foreach ($this->rows('SELECT id, question, times FROM aicore_unanswered WHERE course_id = ' . $courseId . ' AND status = ' . $this->q(self::OPEN) . ' AND ' . $this->site() . ' AND id IN (' . implode(',', $ids) . ')') as $row) {
            $found[(int)$row['id']] = ['id' => (int)$row['id'], 'question' => (string)$row['question'], 'times' => (int)$row['times']];
        }
        $out = [];
        foreach ($ids as $id) {
            if (isset($found[$id])) {
                $out[] = $found[$id];
            }
        }

        return $out;
    }

    /**
     * @param int[] $ids
     *
     * @return int how many were changed (only questions of this course and site)
     */
    public function mark(int $courseId, array $ids, string $status, ?int $draftId = null): int
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));
        if (!$ids || !in_array($status, [self::DRAFTED, self::DISMISSED, self::OPEN], true)) {
            return 0;
        }
        sql_query('UPDATE aicore_unanswered SET status = ' . $this->q($status) . ', draft_id = ' . ($draftId === null ? 'NULL' : $draftId) . ' WHERE course_id = ' . $courseId . ' AND ' . $this->site() . ' AND id IN (' . implode(',', $ids) . ')');

        return (int)sql_affected_rows();
    }

    /** Puts the questions that were drafted into the given draft back among the waiting ones (the draft was thrown away). @return int how many */
    public function release(int $courseId, int $draftId): int
    {
        sql_query('UPDATE aicore_unanswered SET status = ' . $this->q(self::OPEN) . ', draft_id = NULL WHERE course_id = ' . $courseId . ' AND ' . $this->site() . ' AND draft_id = ' . $draftId . ' AND status = ' . $this->q(self::DRAFTED));

        return (int)sql_affected_rows();
    }

    /** Deletes what is older than the days the site keeps questions; with 0 days, everything of this site. */
    public function purge(): int
    {
        $days = self::days();
        if ($days <= 0) {
            sql_query('DELETE FROM aicore_unanswered WHERE ' . $this->site());
        } else {
            sql_query('DELETE FROM aicore_unanswered WHERE ' . $this->site() . ' AND last_seen < ' . $this->q(date('Y-m-d H:i:s', time() - $days * 86400)));
        }

        return (int)sql_affected_rows();
    }

    /**
     * The scheduled cleanup: the platform's own questions follow the platform's days (none kept when it keeps none); a tenant's follow the tenant's days when
     * that tenant is using the assistant, and in any case nothing is kept longer than a year, which is the most any site can choose.
     *
     * @return int how many were deleted
     */
    public function purgeAll(): int
    {
        $days = self::days();
        sql_query('DELETE FROM aicore_unanswered WHERE tenant_id IS NULL' . ($days > 0 ? ' AND last_seen < ' . $this->q(date('Y-m-d H:i:s', time() - $days * 86400)) : ''));
        $deleted = (int)sql_affected_rows();
        sql_query('DELETE FROM aicore_unanswered WHERE tenant_id IS NOT NULL AND last_seen < ' . $this->q(date('Y-m-d H:i:s', time() - 365 * 86400)));

        return $deleted + (int)sql_affected_rows();
    }

    private function site(): string
    {
        $tenant = Tenant::currentId();

        return $tenant === null ? 'tenant_id IS NULL' : 'tenant_id = ' . $tenant;
    }
}
