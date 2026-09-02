<?php

namespace Plugin\KnowledgeAssistant\Ai;

final class KnowledgeAiResponse
{
    public $text;
    public $tokenUsage;

    public function __construct(string $text, ?int $tokenUsage = null)
    {
        $this->text = $text;
        $this->tokenUsage = $tokenUsage;
    }
}
