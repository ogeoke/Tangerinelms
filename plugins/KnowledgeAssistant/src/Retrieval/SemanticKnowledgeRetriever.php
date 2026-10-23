<?php

namespace Plugin\KnowledgeAssistant\Retrieval;

use Plugin\KnowledgeAssistant\Core\Embedding\EmbeddingCodec;
use Plugin\KnowledgeAssistant\Core\Embedding\HybridRanker;

use Plugin\KnowledgeAssistant\Core\Ai\ProviderFactory;
use Plugin\KnowledgeAssistant\Core\Ai\EmbeddingProviderInterface;
use Plugin\KnowledgeAssistant\Repository\KnowledgeChatEmbeddingRepository;
use Plugin\KnowledgeAssistant\Core\Support\Settings as AiSettings;
use Plugin\KnowledgeRepository\KnowledgeService;

/**
 * Finds chunks by meaning: the question is turned into an embedding and compared with the stored embeddings of the
 * chunks, so "how do I get my money back" finds "Refund policy". Returns nothing (and the keyword search carries on
 * alone) when the feature is off, the provider cannot make embeddings, nothing is embedded yet, or the provider fails.
 */
final class SemanticKnowledgeRetriever implements KnowledgeRetrieverInterface
{
    private $knowledge;
    private $embeddings;
    private $providers;

    public function __construct(?KnowledgeService $knowledge = null, ?KnowledgeChatEmbeddingRepository $embeddings = null, ?ProviderFactory $providers = null)
    {
        $this->knowledge = $knowledge ?: KnowledgeService::getInstance();
        $this->embeddings = $embeddings ?: new KnowledgeChatEmbeddingRepository();
        $this->providers = $providers ?: new ProviderFactory('knowledgeassistant');
    }

    public function search(string $query, int $userId, int $limit = 8): array
    {
        $query = trim((string)preg_replace('/\s+/u', ' ', $query));
        if ($query === '' || $userId <= 0 || !AiSettings::semanticEnabled()) {
            return [];
        }
        try {
            $provider = $this->providers->create();
            if (!$provider instanceof EmbeddingProviderInterface || !$provider->isConfigured()) {
                return [];
            }
            $vectors = $provider->embed([$query], AiSettings::embeddingDimensions());
        } catch (\Throwable $e) {
            return [];
        }
        $question = $vectors[0] ?? [];
        if (!$question) {
            return [];
        }

        $floor = AiSettings::int('semantic_floor', 25, 0, 90) / 100;
        $ceiling = AiSettings::int('semantic_ceiling', 60, 10, 100) / 100;
        $limit = max(1, min(20, $limit));
        $scored = [];
        foreach ($this->embeddings->candidates(AiSettings::embeddingModel(), AiSettings::embeddingDimensions(), $this->knowledge->publicCondition('ki'), AiSettings::int('semantic_max_chunks', 20000, 100, 100000)) as $row) {
            $cosine = EmbeddingCodec::cosine($question, EmbeddingCodec::unpack((string)$row['vector_data']));
            if ($cosine > $floor) {
                $scored[(int)$row['id']] = $cosine;
            }
        }
        if (!$scored) {
            return [];
        }
        arsort($scored);
        $best = array_slice($scored, 0, $limit * 3, true);

        $chunks = $this->embeddings->chunks(array_keys($best));
        $visible = [];
        $rows = [];
        foreach ($best as $chunkId => $cosine) {
            $row = $chunks[$chunkId] ?? null;
            if ($row === null) {
                continue;
            }
            $itemId = (int)$row['knowledge_item_id'];
            if (!array_key_exists($itemId, $visible)) {
                $visible[$itemId] = $this->knowledge->getVisibleItem($itemId, false) !== null;
            }
            if (!$visible[$itemId]) {
                continue;
            }
            $metadata = \Plugin\KnowledgeAssistant\Core\Support\JsonColumn::decode($row['metadata_json']);
            $rows[] = [
                'knowledge_item_id' => $itemId,
                'content_id' => $row['content_id'] !== null ? (int)$row['content_id'] : null,
                'faq_item_id' => $row['faq_item_id'] !== null ? (int)$row['faq_item_id'] : null,
                'attachment_id' => $row['attachment_id'] !== null ? (int)$row['attachment_id'] : null,
                'chunk_type' => $row['chunk_type'],
                'title' => $row['title'],
                'content' => $row['content'],
                'score' => HybridRanker::semanticScore($cosine, $floor, $ceiling),
                'cosine' => round($cosine, 4),
                'source_title' => $row['source_title'],
                'source_type' => $row['source_type'],
                'source_url' => $metadata['source_url'] ?? ('index.php?r=lms/knowledgerepo/view&id=' . $itemId),
                'section' => $metadata['section'] ?? $row['title'],
                'filename' => $metadata['filename'] ?? null,
                'extension' => $metadata['extension'] ?? null,
            ];
            if (count($rows) >= $limit) {
                break;
            }
        }

        return $rows;
    }
}
