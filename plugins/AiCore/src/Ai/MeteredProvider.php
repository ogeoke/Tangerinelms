<?php

namespace Plugin\AiCore\Ai;

use Plugin\AiCore\Usage\UsageMeter;

/**
 * The provider every AI plugin is handed: it checks the site's monthly allowance before a call and counts the tokens after it.
 * The plugins use it exactly like the provider underneath.
 */
final class MeteredProvider implements AiProviderInterface, EmbeddingProviderInterface
{
    private $inner;
    private $meter;
    private $plugin;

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

    public function embed(array $texts, int $dimensions): array
    {
        if (!$this->inner instanceof EmbeddingProviderInterface) {
            throw new AiException('This AI provider cannot make embeddings.');
        }
        $this->meter->assertWithinLimit();
        $vectors = $this->inner->embed($texts, $dimensions);
        $this->meter->record($this->plugin, 'embedding', self::estimate($texts));

        return $vectors;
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
