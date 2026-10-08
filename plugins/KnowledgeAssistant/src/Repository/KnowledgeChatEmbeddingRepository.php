<?php

namespace Plugin\KnowledgeAssistant\Repository;

/**
 * Embeddings of the indexed chunks. They are kept by the hash of the chunk text (not by chunk id): the index is rebuilt by
 * deleting and re-inserting chunks, and a chunk whose text did not change keeps its embedding and costs nothing again.
 */
final class KnowledgeChatEmbeddingRepository extends SqlRepository
{
    /**
     * Chunks that have no embedding yet for this model, one per distinct text.
     *
     * @return array rows: content_hash, title, content
     */
    public function missing(string $model, int $dimensions, int $limit, ?int $itemId = null): array
    {
        $rows = $this->rows('SELECT kc.content_hash, kc.title, kc.content FROM knowledge_chat_chunks kc WHERE NOT EXISTS ('
            . 'SELECT 1 FROM knowledge_chat_embeddings e WHERE e.content_hash = kc.content_hash AND e.model = ' . $this->q($model) . ' AND e.dimensions = ' . $dimensions . ')'
            . ($itemId !== null ? ' AND kc.knowledge_item_id = ' . $itemId : '')
            . ' ORDER BY kc.id ASC ' . sql_get_limit(max(1, $limit) * 2, 0, true));
        $unique = [];
        foreach ($rows as $row) {
            $unique[$row['content_hash']] = $row;
            if (count($unique) >= $limit) {
                break;
            }
        }

        return array_values($unique);
    }

    public function store(string $hash, string $model, int $dimensions, string $packed): bool
    {
        if ($this->row('SELECT 1 AS found FROM knowledge_chat_embeddings WHERE content_hash = ' . $this->q($hash) . ' AND model = ' . $this->q($model) . ' AND dimensions = ' . $dimensions) !== null) {
            return true;
        }

        return (bool)sql_query('INSERT INTO knowledge_chat_embeddings (content_hash, model, dimensions, vector_data, created_at) VALUES ('
            . $this->q($hash) . ', ' . $this->q($model) . ', ' . $dimensions . ', ' . $this->q($packed) . ', ' . $this->now() . ')');
    }

    /**
     * Removes embeddings of texts that are no longer indexed, and those of another model or size.
     */
    public function purge(string $model, int $dimensions): void
    {
        sql_query('DELETE FROM knowledge_chat_embeddings WHERE model <> ' . $this->q($model) . ' OR dimensions <> ' . $dimensions
            . ' OR NOT EXISTS (SELECT 1 FROM knowledge_chat_chunks kc WHERE kc.content_hash = knowledge_chat_embeddings.content_hash)');
    }

    /**
     * @return array chunks (distinct texts indexed), embedded (of those, with an embedding for this model)
     */
    public function stats(string $model, int $dimensions): array
    {
        $chunks = $this->row('SELECT COUNT(DISTINCT content_hash) AS total FROM knowledge_chat_chunks');
        $embedded = $this->row('SELECT COUNT(DISTINCT kc.content_hash) AS total FROM knowledge_chat_chunks kc JOIN knowledge_chat_embeddings e ON e.content_hash = kc.content_hash'
            . ' AND e.model = ' . $this->q($model) . ' AND e.dimensions = ' . $dimensions);

        return ['chunks' => (int)($chunks['total'] ?? 0), 'embedded' => (int)($embedded['total'] ?? 0)];
    }

    /**
     * The stored vectors of the chunks of items the public can see (the learner's own access is checked on the best matches).
     *
     * @return array rows: id, knowledge_item_id, vector_data
     */
    public function candidates(string $model, int $dimensions, string $itemCondition, int $limit): array
    {
        return $this->rows('SELECT kc.id, kc.knowledge_item_id, e.vector_data FROM knowledge_chat_chunks kc'
            . ' JOIN knowledge_items ki ON ki.id = kc.knowledge_item_id'
            . ' JOIN knowledge_chat_embeddings e ON e.content_hash = kc.content_hash AND e.model = ' . $this->q($model) . ' AND e.dimensions = ' . $dimensions
            . ' WHERE ' . $itemCondition . ' ORDER BY kc.id ASC ' . sql_get_limit($limit, 0, true));
    }

    /**
     * @param int[] $ids chunk ids
     *
     * @return array chunk id => row (the chunk and its item title and type)
     */
    public function chunks(array $ids): array
    {
        $ids = array_values(array_filter(array_map('intval', $ids), static function ($id) { return $id > 0; }));
        if (!$ids) {
            return [];
        }
        $byId = [];
        foreach ($this->rows('SELECT kc.*, ki.title AS source_title, ki.type AS source_type FROM knowledge_chat_chunks kc JOIN knowledge_items ki ON ki.id = kc.knowledge_item_id WHERE kc.id IN (' . implode(',', $ids) . ')') as $row) {
            $byId[(int)$row['id']] = $row;
        }

        return $byId;
    }
}
