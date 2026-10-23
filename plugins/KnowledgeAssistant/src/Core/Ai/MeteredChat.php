<?php

namespace Plugin\KnowledgeAssistant\Core\Ai;

use Plugin\KnowledgeAssistant\Core\Usage\UsageMeter;

/**
 * The chat half of the provider every AI plugin is handed: it checks the site's monthly allowance before a call and counts the
 * tokens after it. A provider that cannot make embeddings is handed out as this class alone, so an AI plugin that asks
 * "can it embed?" (instanceof EmbeddingProviderInterface) gets an honest answer.
 */
abstract class MeteredChat implements AiProviderInterface, StreamingProviderInterface
{
    protected $inner;
    protected $meter;
    protected $plugin;

    public function __construct(AiProviderInterface $inner, UsageMeter $meter, string $plugin)
    {
        $this->inner = $inner;
        $this->meter = $meter;
        $this->plugin = $plugin;
    }

    public function isConfigured(): bool
    {
        return $this->inner->isConfigured();
    }

    public function testConnection(): array
    {
        return $this->inner->testConnection();
    }

    public function generateResponse(array $messages, array $options = []): AiResponse
    {
        $this->meter->assertWithinLimit();
        $response = $this->inner->generateResponse($messages, $options);
        // when the provider does not say, about 4 characters make a token
        $tokens = $response->tokenUsage ?? self::estimate(array_map(static function ($m): string {
            return (string)($m['content'] ?? '');
        }, $messages)) + self::estimate([$response->text]);
        $this->meter->record($this->plugin, 'chat', (int)$tokens);

        return $response;
    }

    /**
     * The answer piece by piece, counted against the allowance like any other. A provider that cannot stream gives its whole answer as
     * one piece, so a caller has one way to ask. Whatever was written before a failure or a stop is counted too.
     */
    public function streamResponse(array $messages, array $options, callable $onDelta): AiResponse
    {
        if (!$this->inner instanceof StreamingProviderInterface) {
            $response = $this->generateResponse($messages, $options);
            $onDelta($response->text);

            return $response;
        }
        $this->meter->assertWithinLimit();
        $received = '';
        $count = function () use ($messages, &$received): int {
            return self::estimate(array_map(static function ($m): string {
                return (string)($m['content'] ?? '');
            }, $messages)) + self::estimate([$received]);
        };
        try {
            $response = $this->inner->streamResponse($messages, $options, function (string $piece) use (&$received, $onDelta) {
                $received .= $piece;

                return $onDelta($piece);
            });
        } catch (\Throwable $e) {
            if ($received !== '') {
                $this->meter->record($this->plugin, 'chat', $count());
            }
            throw $e;
        }
        $this->meter->record($this->plugin, 'chat', (int)($response->tokenUsage ?? $count()));

        return $response;
    }

    /** @param string[] $texts */
    public static function estimate(array $texts): int
    {
        $characters = 0;
        foreach ($texts as $text) {
            $characters += mb_strlen((string)$text, 'UTF-8');
        }

        return (int)ceil($characters / 4);
    }
}
