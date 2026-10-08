<?php

namespace Plugin\KnowledgeAssistant\Ai;

/** A provider that can turn texts into embeddings (vectors that stand for their meaning). */
interface KnowledgeEmbeddingProviderInterface
{
    /**
     * @param string[] $texts
     *
     * @return float[][] one vector per text, in the same order
     *
     * @throws KnowledgeAiException
     */
    public function embed(array $texts, int $dimensions): array;
}
