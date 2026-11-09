<?php

namespace Plugin\KnowledgeAssistant\Core\Image;

/** A picture the AI made: the file's bytes, its type (image/png, image/jpeg or image/webp) and the tokens the service said it cost (null when it did not say). */
final class GeneratedImage
{
    public $bytes;
    public $mime;
    public $tokens;

    public function __construct(string $bytes, string $mime, ?int $tokens = null)
    {
        $this->bytes = $bytes;
        $this->mime = $mime;
        $this->tokens = $tokens;
    }
}
