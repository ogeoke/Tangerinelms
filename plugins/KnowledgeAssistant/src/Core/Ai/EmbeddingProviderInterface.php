<?php

namespace Plugin\KnowledgeAssistant\Core\Ai;

/** A provider that can turn texts into embeddings (vectors that stand for their meaning). */
interface EmbeddingProviderInterface
{
    /**
     * @param string[] $texts
     *
     * @return float[][] one vector per text, in the same order
     *
     * @throws AiException
     */
    public function embed(array $texts, int $dimensions): array;
}
