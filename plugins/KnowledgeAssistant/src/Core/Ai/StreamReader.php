<?php

namespace Plugin\KnowledgeAssistant\Core\Ai;

/**
 * Reads one streamed answer: sends the request, feeds what arrives to the event parser, hands each piece of text on, and adds up the
 * result. The provider only says how one event of its stream is read (the $read callable).
 */
final class StreamReader
{
    /**
     * @param callable      $read    fn(string $event, array $data): array{text?:string, tokens?:?int, error?:string, done?:bool, declined?:bool}
     * @param callable      $onDelta fn(string $text): mixed, false stops the answer
     * @param ThinkStripper $strip   takes the thinking out of the text, when the model writes it into the answer
     */
    public static function read(string $url, array $headers, array $payload, int $connectTimeout, int $timeout, array $options, callable $read, callable $onDelta, ?ThinkStripper $strip = null): AiResponse
    {
        $parser = new SseParser();
        $text = '';
        $tokens = null;
        $declined = false;
        $stopped = false;
        $failure = null;
        $done = false;

        $handle = function (array $events) use (&$text, &$tokens, &$declined, &$stopped, &$failure, &$done, $read, $onDelta, $strip): bool {
            foreach ($events as $event) {
                if ($done) {
                    return true;
                }
                if (trim($event['data']) === '[DONE]') {
                    $done = true;

                    return true;
                }
                $data = json_decode($event['data'], true);
                if (!is_array($data)) {
                    continue;
                }
                $r = $read($event['event'], $data);
                if (!empty($r['error'])) {
                    $failure = (string)$r['error'];

                    return false;
                }
                if (isset($r['tokens'])) {
                    $tokens = (int)$r['tokens'];
                }
                $declined = $declined || !empty($r['declined']);
                $piece = (string)($r['text'] ?? '');
                if ($piece !== '' && $strip !== null) {
                    $piece = $strip->feed($piece);
                }
                if ($piece !== '') {
                    $text .= $piece;
                    if ($onDelta($piece) === false) {
                        $stopped = true;

                        return false;
                    }
                }
                if (!empty($r['done'])) {
                    $done = true;

                    return true;
                }
            }

            return true;
        };

        $reply = Http::postStream($url, $headers, $payload, $connectTimeout, $timeout, $options, function (string $piece) use ($parser, $handle): bool {
            return $handle($parser->feed($piece));
        });
        if ($failure === null && !$stopped && !$reply['aborted']) {
            $handle($parser->finish());
        }
        if ($strip !== null && $failure === null) {
            $rest = $strip->finish();
            if ($rest !== '') {
                $text .= $rest;
                if (!$stopped && $onDelta($rest) === false) {
                    $stopped = true;
                }
            }
        }

        if ($failure !== null) {
            throw new AiException($text === '' ? 'The AI provider returned an error.' : 'The AI provider stopped before it finished.');
        }
        if (!$stopped && ($reply['status'] === 0 || $reply['errno'] !== 0)) {
            Http::logFailure('streamed answer', $url, (int)$reply['status'], (int)$reply['errno'], (string)$reply['error']);
        }
        if (!$stopped && ($reply['status'] < 200 || $reply['status'] >= 300)) {
            throw new AiException($reply['status'] === 429 ? 'The AI provider rate limit was reached.' : ($reply['status'] === 0 ? 'The AI provider could not be reached.' : 'The AI provider returned an error.'));
        }
        if (!$stopped && ($reply['errno'] !== 0 || $reply['error'] !== '')) {
            throw new AiException($text === '' ? 'The AI provider could not be reached.' : 'The AI provider stopped before it finished.');
        }
        $text = trim($text);
        if ($text === '' && !$stopped) {
            throw new AiException($declined ? 'The AI provider declined the request.' : 'The AI provider returned an empty response.');
        }

        return new AiResponse($text, $tokens, $stopped);
    }

    /** What an OpenAI-style stream (OpenAI, Azure OpenAI, and the compatible services) says in one event. */
    public static function readOpenAiStyle(string $event, array $data): array
    {
        if (isset($data['error'])) {
            return ['error' => is_array($data['error']) ? (string)($data['error']['message'] ?? 'error') : (string)$data['error']];
        }
        $out = [];
        $choice = (array)($data['choices'][0] ?? []);
        $content = $choice['delta']['content'] ?? '';
        if (is_array($content)) {
            $joined = '';
            foreach ($content as $part) {
                $joined .= is_array($part) ? (string)($part['text'] ?? '') : (string)$part;
            }
            $content = $joined;
        }
        if ((string)$content !== '') {
            $out['text'] = (string)$content;
        }
        if (isset($data['usage']['total_tokens'])) {
            $out['tokens'] = (int)$data['usage']['total_tokens'];
        } elseif (isset($data['usage']['prompt_tokens']) || isset($data['usage']['completion_tokens'])) {
            $out['tokens'] = (int)($data['usage']['prompt_tokens'] ?? 0) + (int)($data['usage']['completion_tokens'] ?? 0);
        }
        if (($choice['finish_reason'] ?? '') === 'content_filter' || !empty($choice['delta']['refusal'])) {
            $out['declined'] = true;
        }

        return $out;
    }
}
