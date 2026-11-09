<?php

namespace Plugin\KnowledgeAssistant\Core\Ai;

final class AiResponse
{
    public $text;
    public $tokenUsage;
    /** true when the reader stopped the answer before it was finished (a streamed answer only) */
    public $stopped;

    public function __construct(string $text, ?int $tokenUsage = null, bool $stopped = false)
    {
        $this->text = $text;
        $this->tokenUsage = $tokenUsage;
        $this->stopped = $stopped;
    }
}
