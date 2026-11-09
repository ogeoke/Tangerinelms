<?php

namespace Plugin\KnowledgeAssistant\Core\Ai;

use Plugin\KnowledgeAssistant\Core\Usage\UsageMeter;

/**
 * The provider every AI plugin is handed when embeddings are available: chat and embeddings, both counted against the site's
 * monthly allowance. The embeddings come from the chat provider itself (OpenAI, Gemini, Azure OpenAI) or, when it cannot make
 * them (Claude), from the embeddings provider set in the Knowledge AI Assistant settings. The plugins use it exactly like the provider underneath.
 */
final class MeteredProvider extends MeteredChat implements EmbeddingProviderInterface
{
    private $embedder;

    public function __construct(AiProviderInterface $inner, UsageMeter $meter, string $plugin, ?EmbeddingProviderInterface $embedder = null)
    {
        parent::__construct($inner, $meter, $plugin);
        $this->embedder = $embedder ?? ($inner instanceof EmbeddingProviderInterface ? $inner : null);
    }

    public function embed(array $texts, int $dimensions): array
    {
        if ($this->embedder === null) {
            throw new AiException('This AI provider cannot make embeddings.');
        }
        $this->meter->assertWithinLimit();
        $vectors = $this->embedder->embed($texts, $dimensions);
        $this->meter->record($this->plugin, 'embedding', self::estimate($texts));

        return $vectors;
    }
}
