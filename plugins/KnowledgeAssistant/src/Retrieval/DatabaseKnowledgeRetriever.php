<?php

namespace Plugin\KnowledgeAssistant\Retrieval;

use Plugin\KnowledgeRepository\KnowledgeService;
use Plugin\KnowledgeRepository\KnowledgeTenantScope;

final class DatabaseKnowledgeRetriever implements KnowledgeRetrieverInterface
{
    private $knowledge;

    public function __construct(?KnowledgeService $knowledge = null)
    {
        $this->knowledge = $knowledge ?: KnowledgeService::getInstance();
    }

    /**
     * Chunks the asking user may read: published knowledge of their tenant and published global knowledge,
     * filtered in SQL before anything reaches the model.
     */
    public function search(string $query, int $userId, int $limit = 8): array
    {
        if ($userId <= 0) return [];
        return KnowledgeTenantScope::asUser($userId, function () use ($query, $userId, $limit): array {
            return $this->searchAsUser($query, $userId, $limit);
        });
    }

    private function searchAsUser(string $query, int $userId, int $limit): array
    {
        $query = trim((string)preg_replace('/\s+/u', ' ', $query));
        if ($query === '' || $userId <= 0) return [];
        $limit = max(1, min(20, $limit));
        $terms = $this->terms($query);
        if (!$terms) return [];
        $full = $this->like($query);
        $match = [];
        $score = ["CASE WHEN kc.chunk_type = 'faq' AND LOWER(kc.title) = " . $this->q(mb_strtolower($query)) . ' THEN 40 ELSE 0 END', 'CASE WHEN LOWER(kc.title) = ' . $this->q(mb_strtolower($query)) . ' THEN 36 ELSE 0 END', 'CASE WHEN LOWER(kc.title) LIKE ' . $full . ' THEN 18 ELSE 0 END'];
        foreach ($terms as $term) {
            $like = $this->like($term);
            $match[] = '(LOWER(kc.title) LIKE ' . $like . ' OR LOWER(kc.content) LIKE ' . $like . ' OR LOWER(kc.metadata_json) LIKE ' . $like . ')';
            $score[] = 'CASE WHEN LOWER(kc.title) LIKE ' . $like . ' THEN 8 ELSE 0 END';
            $score[] = "CASE WHEN kc.chunk_type = 'faq' AND LOWER(kc.title) LIKE " . $like . ' THEN 8 ELSE 0 END';
            $score[] = 'CASE WHEN LOWER(kc.metadata_json) LIKE ' . $like . ' THEN 4 ELSE 0 END';
            $score[] = 'CASE WHEN LOWER(kc.content) LIKE ' . $like . ' THEN 2 ELSE 0 END';
        }
        $sql = 'SELECT kc.*, ki.title AS source_title, ki.type AS source_type, (' . implode(' + ', $score) . ') AS relevance '
            . 'FROM knowledge_chat_chunks kc JOIN knowledge_items ki ON ki.id = kc.knowledge_item_id '
            . 'WHERE ' . $this->knowledge->publicCondition('ki') . ' AND (' . implode(' OR ', $match) . ') '
            . 'ORDER BY relevance DESC, kc.sort_order ASC, kc.id ASC ' . sql_get_limit($limit * 3, 0, true);
        $result = sql_query($sql); $rows = []; $visible = [];
        if ($result) {
            while ($row = sql_fetch_assoc($result)) {
                $itemId = (int)$row['knowledge_item_id'];
                if (!array_key_exists($itemId, $visible)) $visible[$itemId] = $this->knowledge->getVisibleItem($itemId, false) !== null;
                if (!$visible[$itemId] || (float)$row['relevance'] <= 0) continue;
                $metadata = json_decode((string)$row['metadata_json'], true) ?: [];
                $rows[] = ['knowledge_item_id' => $itemId, 'content_id' => $row['content_id'] !== null ? (int)$row['content_id'] : null, 'faq_item_id' => $row['faq_item_id'] !== null ? (int)$row['faq_item_id'] : null, 'attachment_id' => $row['attachment_id'] !== null ? (int)$row['attachment_id'] : null, 'chunk_type' => $row['chunk_type'], 'title' => $row['title'], 'content' => $row['content'], 'score' => (float)$row['relevance'], 'source_title' => $row['source_title'], 'source_type' => $row['source_type'], 'source_url' => $metadata['source_url'] ?? ('index.php?r=lms/knowledgerepo/view&id=' . $itemId), 'section' => $metadata['section'] ?? $row['title'], 'filename' => $metadata['filename'] ?? null, 'extension' => $metadata['extension'] ?? null];
                if (count($rows) >= $limit) break;
            }
        }
        return $rows;
    }

    private function terms(string $query): array
    {
        $parts = preg_split('/[^\pL\pN+#.-]+/u', mb_strtolower($query), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $stop = ['a','an','and','are','can','do','for','from','how','i','in','is','it','my','of','on','the','to','what','where','with'];
        return array_slice(array_values(array_unique(array_filter($parts, static function ($term) use ($stop) { return mb_strlen($term) > 1 && !in_array($term, $stop, true); }))), 0, 10);
    }

    private function q(string $value): string { return "'" . sql_escape_string($value) . "'"; }
    private function like(string $value): string { return $this->q('%' . mb_strtolower($value) . '%'); }
}
