<?php

namespace Plugin\KnowledgeAssistant\Core\Ai;

/** A provider that can hand over its answer piece by piece while it is being written. */
interface StreamingProviderInterface
{
    /**
     * @param callable $onDelta fn(string $text): mixed, called with each new piece of the answer; returning false stops the answer
     *                          (the reader has gone away), and what has been written so far is returned with ->stopped set
     *
     * @throws AiException when the provider cannot be reached or fails, before or during the answer
     */
    public function streamResponse(array $messages, array $options, callable $onDelta): AiResponse;
}
