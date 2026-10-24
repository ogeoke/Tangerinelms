<?php

namespace Plugin\CourseCreator\Draft;

use Plugin\KnowledgeAssistant\Core\Support\SqlRepository;
use Plugin\KnowledgeAssistant\Core\Support\Tenant;

/**
 * The drafts the AI wrote, kept so the author can come back to them. Every read and write is limited to the current tenant
 * (the platform site sees only its own drafts, a tenant only its own), whatever id is asked for.
 */
class DraftRepository extends SqlRepository
{
    public const KIND_QUESTIONS = 'questions';
    public const KIND_OUTLINE = 'outline';
    public const KIND_COURSE = 'course';
    public const KIND_FAQS = 'faqs';
    public const STATUS_DRAFT = 'draft';
    public const STATUS_USED = 'used';
    public const STATUS_DISCARDED = 'discarded';
    /** a course is being made from the draft right now; a second request must not make another */
    public const STATUS_CREATING = 'creating';

    public function save(int $courseId, string $kind, int $userId, array $content, array $sources): int
    {
        $tenant = Tenant::currentId();
        $ok = sql_query('INSERT INTO coursecreator_drafts (tenant_id, course_id, kind, status, created_by, content_json, sources_json, created_at) VALUES ('
            . ($tenant === null ? 'NULL' : $tenant) . ', ' . $courseId . ', ' . $this->q($kind) . ', ' . $this->q(self::STATUS_DRAFT) . ', ' . $userId . ', '
            . $this->qJson($content, JSON_UNESCAPED_UNICODE) . ', ' . $this->qJson($sources, JSON_UNESCAPED_UNICODE) . ', ' . $this->now() . ')');
        if (!$ok) {
            throw new \RuntimeException('The draft could not be saved.');
        }

        return (int)sql_insert_id();
    }

    /** @return array|null id, course_id, kind, status, created_by, content, sources, created_at */
    public function find(int $id): ?array
    {
        $row = $this->row('SELECT id, course_id, kind, status, created_by, content_json, sources_json, created_at FROM coursecreator_drafts WHERE id = ' . $id . $this->tenantCondition());

        return $row === null ? null : $this->decode($row);
    }

    /** @return array[] newest first, without the content */
    public function forCourse(int $courseId, int $limit = 30): array
    {
        $rows = $this->rows('SELECT id, kind, status, created_by, created_at FROM coursecreator_drafts WHERE course_id = ' . $courseId . $this->tenantCondition() . ' ORDER BY id DESC');

        return array_slice($rows, 0, $limit);
    }

    /**
     * The course drafts whose lessons were added to this course as a SCORM item, newest first, with their content: how an item of the course is linked back to the
     * lessons that made it.
     *
     * @return array[] id, course_id, kind, status, created_by, created_at, content, sources
     */
    public function usedCourseDrafts(int $courseId): array
    {
        $rows = $this->rows('SELECT id, course_id, kind, status, created_by, content_json, sources_json, created_at FROM coursecreator_drafts WHERE course_id = ' . $courseId
            . ' AND kind = ' . $this->q(self::KIND_COURSE) . ' AND status = ' . $this->q(self::STATUS_USED) . $this->tenantCondition() . ' ORDER BY id DESC');

        return array_map(function (array $row): array {
            return $this->decode($row);
        }, $rows);
    }

    /** @return array[] the administrator's own course drafts that have not become a course yet, newest first, without the content */
    public function openCourseDrafts(int $userId, int $limit = 20): array
    {
        $rows = $this->rows('SELECT id, kind, status, created_by, created_at FROM coursecreator_drafts WHERE course_id = 0 AND kind = ' . $this->q(self::KIND_COURSE)
            . ' AND created_by = ' . $userId . ' AND status = ' . $this->q(self::STATUS_DRAFT) . $this->tenantCondition() . ' ORDER BY id DESC');

        return array_slice($rows, 0, $limit);
    }

    /** Links a draft to the course made from it. */
    public function setCourse(int $id, int $courseId): bool
    {
        return (bool)sql_query('UPDATE coursecreator_drafts SET course_id = ' . $courseId . ', updated_at = ' . $this->now() . ' WHERE id = ' . $id . $this->tenantCondition());
    }

    /** Changes the status only if it is still $from, and says whether this call was the one that changed it (so two clicks cannot both go on). */
    public function claim(int $id, string $from, string $to): bool
    {
        sql_query('UPDATE coursecreator_drafts SET status = ' . $this->q($to) . ', updated_at = ' . $this->now() . ' WHERE id = ' . $id . ' AND status = ' . $this->q($from) . $this->tenantCondition());

        return (int)sql_affected_rows() === 1;
    }

    public function setStatus(int $id, string $status): bool
    {
        return (bool)sql_query('UPDATE coursecreator_drafts SET status = ' . $this->q($status) . ', updated_at = ' . $this->now() . ' WHERE id = ' . $id . $this->tenantCondition());
    }

    public function updateContent(int $id, array $content): bool
    {
        return (bool)sql_query('UPDATE coursecreator_drafts SET content_json = ' . $this->qJson($content, JSON_UNESCAPED_UNICODE) . ', updated_at = ' . $this->now() . ' WHERE id = ' . $id . $this->tenantCondition());
    }

    private function tenantCondition(): string
    {
        $tenant = Tenant::currentId();

        return $tenant === null ? ' AND tenant_id IS NULL' : ' AND tenant_id = ' . $tenant;
    }

    private function decode(array $row): array
    {
        return [
            'id' => (int)$row['id'], 'course_id' => (int)$row['course_id'], 'kind' => (string)$row['kind'], 'status' => (string)$row['status'],
            'created_by' => (int)$row['created_by'], 'created_at' => (string)$row['created_at'],
            'content' => \Plugin\KnowledgeAssistant\Core\Support\JsonColumn::decode($row['content_json']),
            'sources' => \Plugin\KnowledgeAssistant\Core\Support\JsonColumn::decode($row['sources_json'] ?? ''),
        ];
    }
}
