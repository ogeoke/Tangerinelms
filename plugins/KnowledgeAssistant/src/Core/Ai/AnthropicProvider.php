<?php

namespace Plugin\KnowledgeAssistant\Core\Ai;

/**
 * Claude, through the Messages API. Chat only: Anthropic has no embeddings, so search by meaning uses the embeddings provider set in
 * Knowledge AI Assistant (see ProviderFactory).
 *
 * No temperature and no thinking setting are sent: the current Claude models fix or refuse them, and the model's own defaults are
 * right for a grounded answer. Any thinking the model does comes back in blocks of its own, which are not part of the answer.
 */
final class AnthropicProvider extends HttpProvider
{
    private const URL = 'https://api.anthropic.com/v1/messages';
    private const VERSION = '2023-06-01';

    protected function label(): string
    {
        return 'Anthropic (Claude)';
    }

    protected function defaultModel(): string
    {
        return 'claude-haiku-5-5';
    }

    protected function chatRequest(array $messages, int $maxTokens): array
    {
        [$system, $turns] = self::turns($messages);
        $payload = ['model' => $this->model, 'max_tokens' => $maxTokens, 'messages' => $turns];
        if ($system !== '') {
            $payload['system'] = $system;
        }

        return [self::URL, ['x-api-key: ' . $this->apiKey, 'anthropic-version: ' . self::VERSION], $payload];
    }

    protected function parseChat(array $decoded): array
    {
        $text = '';
        foreach ((array)($decoded['content'] ?? []) as $block) {
            if (is_array($block) && ($block['type'] ?? '') === 'text') {
                $text .= (string)($block['text'] ?? '');
            }
        }
        $usage = (array)($decoded['usage'] ?? []);
        $tokens = isset($usage['input_tokens']) || isset($usage['output_tokens']) ? (int)($usage['input_tokens'] ?? 0) + (int)($usage['output_tokens'] ?? 0) : null;

        return [$text, $tokens];
    }

    private $streamIn;
    private $streamOut;

    protected function resetStream(): void
    {
        $this->streamIn = $this->streamOut = null;
    }

    /** the events of a Claude stream: message_start, content_block_delta (text_delta), message_delta, message_stop, error, ping */
    protected function readStreamEvent(string $event, array $data): array
    {
        switch ($data['type'] ?? $event) {
            case 'message_start':
                $usage = (array)($data['message']['usage'] ?? []);
                $this->streamIn = (int)($usage['input_tokens'] ?? 0);
                $this->streamOut = (int)($usage['output_tokens'] ?? 0);

                return ['tokens' => $this->streamIn + $this->streamOut];
            case 'content_block_delta':
                // thinking_delta and the like are the model's reasoning, not the answer
                return ($data['delta']['type'] ?? '') === 'text_delta' ? ['text' => (string)($data['delta']['text'] ?? '')] : [];
            case 'message_delta':
                $out = [];
                if (isset($data['usage']['output_tokens'])) {
                    $this->streamOut = (int)$data['usage']['output_tokens'];
                    $out['tokens'] = (int)$this->streamIn + $this->streamOut;
                }
                if (($data['delta']['stop_reason'] ?? '') === 'refusal') {
                    $out['declined'] = true;
                }

                return $out;
            case 'message_stop':
                return ['done' => true];
            case 'error':
                return ['error' => (string)($data['error']['message'] ?? 'error')];
        }

        return [];
    }

    protected function declined(array $decoded): bool
    {
        return ($decoded['stop_reason'] ?? '') === 'refusal';
    }

    protected function errorInfo(array $decoded): array
    {
        $error = (array)($decoded['error'] ?? []);

        return [(string)($error['type'] ?? ''), (string)($error['message'] ?? '')];
    }
}
