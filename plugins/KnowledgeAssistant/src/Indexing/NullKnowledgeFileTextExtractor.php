<?php

namespace Plugin\KnowledgeAssistant\Indexing;

final class NullKnowledgeFileTextExtractor implements KnowledgeFileTextExtractorInterface
{
    public function supports(array $attachment): bool { return false; }
    public function extract(array $attachment): string { return ''; }
}
