<?php

namespace Plugin\KnowledgeAssistant\Core\Ai;

/**
 * Takes the <think>...</think> text of local reasoning models out of an answer that arrives in pieces: a tag may be cut between two
 * pieces, so the end of a piece that could be the start of a tag is held back until the next one shows what it is.
 */
final class ThinkStripper
{
    private const OPEN = '<think>';
    private const CLOSE = '</think>';

    private $buffer = '';
    private $inside = false;
    private $trimStart = true;

    /** @return string the part of this piece that belongs to the answer (may be empty) */
    public function feed(string $piece): string
    {
        $this->buffer .= $piece;
        $out = '';
        while ($this->buffer !== '') {
            $tag = $this->inside ? self::CLOSE : self::OPEN;
            $at = stripos($this->buffer, $tag);
            if ($at !== false) {
                if (!$this->inside) {
                    $out .= substr($this->buffer, 0, $at);
                }
                $this->buffer = substr($this->buffer, $at + strlen($tag));
                $this->inside = !$this->inside;
                $this->trimStart = true;
                continue;
            }
            $keep = self::partialTag($this->buffer, $tag);
            if (!$this->inside) {
                $out .= substr($this->buffer, 0, strlen($this->buffer) - $keep);
            }
            $this->buffer = $keep > 0 ? substr($this->buffer, -$keep) : '';
            break;
        }

        return $this->trim($out);
    }

    /** @return string what was held back and is not a tag after all (nothing, if the answer ended inside the thinking) */
    public function finish(): string
    {
        $rest = $this->inside ? '' : $this->buffer;
        $this->buffer = '';

        return $this->trim($rest);
    }

    private function trim(string $text): string
    {
        if ($this->trimStart && $text !== '') {
            $text = ltrim($text);
            $this->trimStart = $text === '';
        }

        return $text;
    }

    /** the length of the longest end of $text that is the beginning of $tag */
    private static function partialTag(string $text, string $tag): int
    {
        for ($n = min(strlen($tag) - 1, strlen($text)); $n > 0; $n--) {
            if (strncasecmp(substr($text, -$n), $tag, $n) === 0) {
                return $n;
            }
        }

        return 0;
    }
}
