<?php

namespace Plugin\KnowledgeAssistant\Course\Index;

use Plugin\KnowledgeAssistant\Core\Support\SqlRepository;

/** The pieces of each course, kept in knowledge_course_chunks, and the signature that tells when a course changed. */
class CourseIndexRepository extends SqlRepository
{
    public function state(int $courseId): ?array
    {
        $row = $this->row('SELECT course_id, signature, summary_json FROM knowledge_course_index WHERE course_id = ' . $courseId . $this->tenant('knowledge_course_index'));
        if ($row === null) {
            return null;
        }
        $row['summary'] = \Plugin\KnowledgeAssistant\Core\Support\JsonColumn::decode($row['summary_json']);

        return $row;
    }

    /**
     * @param array $chunks each: source_id, source_title, source_type, title, content, sort_order
     */
    public function replace(int $courseId, ?int $tenantId, string $signature, array $summary, array $chunks): void
    {
        $tenant = $tenantId === null ? 'NULL' : (string)$tenantId;
        sql_query('DELETE FROM knowledge_course_chunks WHERE course_id = ' . $courseId);
        sql_query('DELETE FROM knowledge_course_index WHERE course_id = ' . $courseId);
        foreach ($chunks as $chunk) {
            sql_query('INSERT INTO knowledge_course_chunks (course_id, tenant_id, source_id, source_title, source_type, title, content, content_hash, sort_order, created_at) VALUES ('
                . $courseId . ', ' . $tenant . ', ' . (int)$chunk['source_id'] . ', ' . $this->q(mb_substr((string)$chunk['source_title'], 0, 255)) . ', ' . $this->q((string)$chunk['source_type']) . ', '
                . $this->q(mb_substr((string)$chunk['title'], 0, 255)) . ', ' . $this->q((string)$chunk['content']) . ', ' . $this->q(hash('sha256', $chunk['title'] . "\n" . $chunk['content'])) . ', '
                . (int)$chunk['sort_order'] . ', ' . $this->now() . ')');
        }
        sql_query('INSERT INTO knowledge_course_index (course_id, tenant_id, signature, summary_json, indexed_at) VALUES ('
            . $courseId . ', ' . $tenant . ', ' . $this->q($signature) . ', ' . $this->qJson($summary, 0) . ', ' . $this->now() . ')');
    }

    /** @return array rows in reading order */
    public function chunks(int $courseId): array
    {
        return $this->rows('SELECT id, source_id, source_title, source_type, title, content, content_hash, sort_order FROM knowledge_course_chunks WHERE course_id = ' . $courseId
            . $this->tenant('knowledge_course_chunks') . ' ORDER BY source_id ASC, sort_order ASC, id ASC');
    }

    /** @return array rows: content_hash, title, content (one per distinct text with no embedding yet) */
    public function missingEmbeddings(int $courseId, string $model, int $dimensions, int $limit): array
    {
        $rows = $this->rows('SELECT c.content_hash, c.title, c.content FROM knowledge_course_chunks c WHERE c.course_id = ' . $courseId . ' AND NOT EXISTS ('
            . 'SELECT 1 FROM aicore_embeddings e WHERE e.content_hash = c.content_hash AND e.model = ' . $this->q($model) . ' AND e.dimensions = ' . $dimensions . ') ORDER BY c.id ASC '
            . sql_get_limit(max(1, $limit) * 2, 0, true));
        $unique = [];
        foreach ($rows as $row) {
            $unique[$row['content_hash']] = $row;
            if (count($unique) >= $limit) {
                break;
            }
        }

        return array_values($unique);
    }

    /** @return array content_hash => packed vector, for the pieces of this course */
    public function vectors(int $courseId, string $model, int $dimensions): array
    {
        $vectors = [];
        foreach ($this->rows('SELECT DISTINCT c.content_hash, e.vector_data FROM knowledge_course_chunks c JOIN aicore_embeddings e ON e.content_hash = c.content_hash AND e.model = '
            . $this->q($model) . ' AND e.dimensions = ' . $dimensions . ' WHERE c.course_id = ' . $courseId) as $row) {
            $vectors[(string)$row['content_hash']] = (string)$row['vector_data'];
        }

        return $vectors;
    }

    /** the tenant condition for the plugin's own tables (nothing on a single-tenant installation) */
    private function tenant(string $table): string
    {
        return function_exists('getTenantQuery') ? getTenantQuery($table, '') : '';
    }
}
