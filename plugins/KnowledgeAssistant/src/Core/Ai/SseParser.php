<?php

namespace Plugin\KnowledgeAssistant\Core\Ai;

/**
 * Reads a server-sent events stream (text/event-stream) as it arrives in pieces of any size: a piece may end in the middle of a
 * line, of a line ending or of a multi-byte character. Pure, no network.
 */
final class SseParser
{
    private $buffer = '';
    private $event = '';
    private $data = [];

    /** @return array[] the events completed by this piece: ['event' => name or '', 'data' => text] */
    public function feed(string $piece): array
    {
        $this->buffer .= $piece;
        // a lone CR at the end may be the first half of CR LF: wait for the next piece
        $hold = substr($this->buffer, -1) === "\r" ? "\r" : '';
        $text = $hold === '' ? $this->buffer : substr($this->buffer, 0, -1);
        $text = str_replace(["\r\n", "\r"], "\n", $text);
        $lastBreak = strrpos($text, "\n");
        if ($lastBreak === false) {
            $this->buffer = $text . $hold;

            return [];
        }
        $this->buffer = substr($text, $lastBreak + 1) . $hold;
        $events = [];
        // the text up to the last line break, without that break itself: every piece of it is a whole line
        foreach (explode("\n", substr($text, 0, $lastBreak)) as $line) {
            $event = $this->line($line);
            if ($event !== null) {
                $events[] = $event;
            }
        }

        return $events;
    }

    /** At the end of the stream: an event the server did not close with a blank line is still an event. */
    public function finish(): array
    {
        $events = [];
        if ($this->buffer !== '') {
            $event = $this->line(str_replace("\r", '', $this->buffer));
            $this->buffer = '';
            if ($event !== null) {
                $events[] = $event;
            }
        }
        $event = $this->dispatch();
        if ($event !== null) {
            $events[] = $event;
        }

        return $events;
    }

    private function line(string $line): ?array
    {
        if ($line === '') {
            return $this->dispatch();
        }
        if ($line[0] === ':') {
            return null; // a comment, used by servers to keep the connection alive
        }
        $colon = strpos($line, ':');
        $field = $colon === false ? $line : substr($line, 0, $colon);
        $value = $colon === false ? '' : substr($line, $colon + 1);
        if ($value !== '' && $value[0] === ' ') {
            $value = substr($value, 1);
        }
        if ($field === 'event') {
            $this->event = $value;
        } elseif ($field === 'data') {
            $this->data[] = $value;
        }

        return null;
    }

    private function dispatch(): ?array
    {
        if (!$this->data) {
            $this->event = '';

            return null;
        }
        $event = ['event' => $this->event, 'data' => implode("\n", $this->data)];
        $this->event = '';
        $this->data = [];

        return $event;
    }
}
