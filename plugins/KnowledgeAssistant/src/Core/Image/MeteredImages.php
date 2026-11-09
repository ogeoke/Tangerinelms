<?php

namespace Plugin\KnowledgeAssistant\Core\Image;

use Plugin\KnowledgeAssistant\Core\Usage\UsageMeter;

/** The picture maker every AI plugin is handed: it checks the site's monthly allowance first and counts what the picture cost after. */
final class MeteredImages implements ImageGeneratorInterface
{
    /** counted when the service does not say what a picture cost (a medium picture is about this many tokens) */
    public const ASSUMED_TOKENS = 4000;

    private $inner;
    private $meter;
    private $plugin;

    public function __construct(ImageGeneratorInterface $inner, UsageMeter $meter, string $plugin)
    {
        $this->inner = $inner;
        $this->meter = $meter;
        $this->plugin = $plugin;
    }

    public function isConfigured(): bool
    {
        return $this->inner->isConfigured();
    }

    public function generate(string $prompt, string $shape = 'wide'): GeneratedImage
    {
        $this->meter->assertWithinLimit();
        $image = $this->inner->generate($prompt, $shape);
        $this->meter->record($this->plugin, 'image', $image->tokens !== null && $image->tokens > 0 ? $image->tokens : self::ASSUMED_TOKENS);

        return $image;
    }
}
