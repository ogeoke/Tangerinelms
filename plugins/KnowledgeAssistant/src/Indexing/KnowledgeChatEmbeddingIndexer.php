<?php

namespace Plugin\KnowledgeAssistant\Indexing;

use Plugin\KnowledgeAssistant\Core\Ai\ProviderFactory;
use Plugin\KnowledgeAssistant\Core\Ai\EmbeddingProviderInterface;
use Plugin\KnowledgeAssistant\Repository\KnowledgeChatEmbeddingRepository;
use Plugin\KnowledgeAssistant\Core\Embedding\EmbeddingCodec;
use Plugin\KnowledgeAssistant\Core\Support\Settings as AiSettings;

/**
 * Makes the embeddings of the indexed chunks that do not have one yet. Best effort: a failure never stops the indexing,
 * the chunks are simply found by keywords until the next run. A run stops after a time budget, so a large index is
 * finished by running it again (the Rebuild index button, or the next reindex of an item).
 */
final class KnowledgeChatEmbeddingIndexer
{
    /** texts per request to the provider */
    private const BATCH = 48;

    /** longest text sent for one chunk (characters) */
    private const MAX_TEXT = 6000;

    private $embeddings;
    private $providers;

    public function __construct(?KnowledgeChatEmbeddingRepository $embeddings = null, ?ProviderFactory $providers = null)
    {
        $this->embeddings = $embeddings ?: new KnowledgeChatEmbeddingRepository();
        $this->providers = $providers ?: new ProviderFactory('knowledgeassistant');
    }

    /**
     * @param float    $seconds time budget of this run
     * @param int|null $itemId  only the chunks of this knowledge item
     *
     * @return array embedded (made in this run), status (ok, off, not_configured, failed), chunks, total_embedded, pending
     */
    public function embedMissing(float $seconds = 20.0, ?int $itemId = null): array
    {
        $model = AiSettings::embeddingModel();
        $dimensions = AiSettings::embeddingDimensions();
        $result = ['embedded' => 0, 'status' => 'ok'];
        if (!AiSettings::semanticEnabled()) {
            $result['status'] = 'off';
        } else {
            try {
                $provider = $this->providers->create();
                if (!$provider instanceof EmbeddingProviderInterface || !$provider->isConfigured()) {
                    $result['status'] = 'not_configured';
                } else {
                    $result['embedded'] = $this->run($provider, $model, $dimensions, $seconds, $itemId);
                }
            } catch (\Throwable $e) {
                $result['status'] = 'failed';
            }
        }
        $stats = $this->embeddings->stats($model, $dimensions);

        return $result + ['chunks' => $stats['chunks'], 'total_embedded' => $stats['embedded'], 'pending' => max(0, $stats['chunks'] - $stats['embedded'])];
    }

    /**
     * Forgets the embeddings of texts that are gone, and those of another model or size.
     */
    public function purge(): void
    {
        $this->embeddings->purge(AiSettings::embeddingModel(), AiSettings::embeddingDimensions());
    }

    private function run(EmbeddingProviderInterface $provider, string $model, int $dimensions, float $seconds, ?int $itemId): int
    {
        $deadline = microtime(true) + $seconds;
        $embedded = 0;
        do {
            $batch = $this->embeddings->missing($model, $dimensions, self::BATCH, $itemId);
            if (!$batch) {
                break;
            }
            $texts = array_map(static function (array $row): string {
                return mb_substr(trim($row['title'] . "\n" . $row['content']), 0, self::MAX_TEXT) ?: ' ';
            }, $batch);
            $vectors = $provider->embed($texts, $dimensions);
            $stored = 0;
            foreach ($batch as $i => $row) {
                if (!empty($vectors[$i]) && $this->embeddings->store((string)$row['content_hash'], $model, $dimensions, EmbeddingCodec::pack($vectors[$i]))) {
                    ++$stored;
                }
            }
            $embedded += $stored;
            if ($stored === 0) {
                break;
            }
        } while (microtime(true) < $deadline);

        return $embedded;
    }
}
