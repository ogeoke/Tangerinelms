<?php

namespace Plugin\KnowledgeAssistant\Indexing;

interface KnowledgeFileTextExtractorInterface
{
    public function supports(array $attachment): bool;

    public function extract(array $attachment): string;
}
