<?php

namespace Plugin\KnowledgeAssistant\Retrieval;

use Plugin\KnowledgeAssistant\Core\Embedding\HybridRanker;

/**
 * Keyword search plus search by meaning. If the meaning search finds nothing or is off, the result is exactly the
 * keyword search, as before.
 */
final class HybridKnowledgeRetriever implements KnowledgeRetrieverInterface
{
    private $keyword;
    private $semantic;

    public function __construct(?KnowledgeRetrieverInterface $keyword = null, ?KnowledgeRetrieverInterface $semantic = null)
    {
        $this->keyword = $keyword ?: new DatabaseKnowledgeRetriever();
        $this->semantic = $semantic ?: new SemanticKnowledgeRetriever();
    }

    public function search(string $query, int $userId, int $limit = 8): array
    {
        $keyword = $this->keyword->search($query, $userId, $limit);
        try {
            $semantic = $this->semantic->search($query, $userId, $limit);
        } catch (\Throwable $e) {
            $semantic = [];
        }

        return $semantic ? HybridRanker::fuse($keyword, $semantic, $limit) : $keyword;
    }
}
