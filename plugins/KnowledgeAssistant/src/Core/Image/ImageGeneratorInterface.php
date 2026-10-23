<?php

namespace Plugin\KnowledgeAssistant\Core\Image;

use Plugin\KnowledgeAssistant\Core\Ai\AiException;

/** Makes a picture from a written description. The picture comes back as bytes: nothing is fetched from an address the service names. */
interface ImageGeneratorInterface
{
    public function isConfigured(): bool;

    /**
     * @param string $prompt  what the picture shows
     * @param string $shape   'wide' (a lesson banner) or 'square'
     *
     * @throws AiException with a message that can be shown to the person who asked
     */
    public function generate(string $prompt, string $shape = 'wide'): GeneratedImage;
}
