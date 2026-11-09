<?php

namespace Plugin\KnowledgeAssistant\Core\Embedding;

use Plugin\KnowledgeAssistant\Core\Support\SqlRepository;

/**
 * Where the embeddings of every AI plugin are kept, by the hash of the text, the model and the size. A text that did not change
 * keeps its embedding, so it is never paid for twice; the plugins decide which of their texts need one.
 */
class EmbeddingStore extends SqlRepository
{
    public function store(string $hash, string $model, int $dimensions, string $packed): bool
    {
        if ($this->row('SELECT 1 AS found FROM aicore_embeddings WHERE content_hash = ' . $this->q($hash) . ' AND model = ' . $this->q($model) . ' AND dimensions = ' . $dimensions) !== null) {
            return true;
        }

        return (bool)sql_query('INSERT INTO aicore_embeddings (content_hash, model, dimensions, vector_data, created_at) VALUES ('
            . $this->q($hash) . ', ' . $this->q($model) . ', ' . $dimensions . ', ' . $this->q($packed) . ', ' . $this->now() . ')');
    }

    /**
     * @param string[] $hashes
     *
     * @return array hash => packed vector, for the hashes that have one
     */
    public function vectors(array $hashes, string $model, int $dimensions): array
    {
        $hashes = array_values(array_unique(array_filter(array_map('strval', $hashes), static function (string $h): bool {
            return (bool)preg_match('/^[a-f0-9]{64}$/i', $h);
        })));
        $found = [];
        foreach (array_chunk($hashes, 400) as $chunk) {
            foreach ($this->rows('SELECT content_hash, vector_data FROM aicore_embeddings WHERE model = ' . $this->q($model) . ' AND dimensions = ' . $dimensions
                . " AND content_hash IN ('" . implode("','", $chunk) . "')") as $row) {
                $found[(string)$row['content_hash']] = (string)$row['vector_data'];
            }
        }

        return $found;
    }

    /** removes the embeddings of another model or size */
    public function purgeOtherModels(string $model, int $dimensions): void
    {
        sql_query('DELETE FROM aicore_embeddings WHERE model <> ' . $this->q($model) . ' OR dimensions <> ' . $dimensions);
    }
}
