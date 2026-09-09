<?php

namespace Plugin\KnowledgeAssistant\Retrieval;

interface KnowledgeRetrieverInterface
{
    public function search(string $query, int $userId, int $limit = 8): array;
}
