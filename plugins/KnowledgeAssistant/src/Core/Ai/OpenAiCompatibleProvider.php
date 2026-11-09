<?php

namespace Plugin\KnowledgeAssistant\Core\Ai;

use Plugin\KnowledgeAssistant\Core\Support\Settings;

/**
 * Any service that speaks the OpenAI chat and embeddings format: hosted ones (Groq, Mistral, Together, DeepSeek, OpenRouter ...) and
 * models run on the customer's own machine (Ollama, LM Studio, vLLM, llama.cpp ...). The address comes from the settings and is
 * checked by EndpointGuard before anything is sent; a local model needs no key.
 *
 * The call is pinned to the address that was checked, and a key is only ever sent to that address.
 */
final class OpenAiCompatibleProvider extends HttpProvider implements EmbeddingProviderInterface
{
    /** most texts one embeddings call carries: local servers are slow with big batches */
    private const EMBED_BATCH = 64;

    private $name;
    private $baseUrl;
    private $allowPrivate;
    private $timeout;
    private $embeddingModel;
    private $checked;

    public function __construct(string $name, string $apiKey, string $model, string $baseUrl, bool $allowPrivate, int $timeout, string $embeddingModel = '')
    {
        parent::__construct($apiKey, $model);
        $this->name = $name;
        $this->baseUrl = $baseUrl;
        $this->allowPrivate = $allowPrivate;
        $this->timeout = max(10, min(600, $timeout));
        $this->embeddingModel = trim($embeddingModel);
    }

    protected function label(): string
    {
        return Presets::label($this->name);
    }

    /** there is no default: the model is whatever the service or the local server has */
    protected function defaultModel(): string
    {
        return '';
    }

    /** a key is optional (a local model has none) */
    public function isConfigured(): bool
    {
        return $this->model !== '' && $this->endpoint()['ok'];
    }

    protected function notConfiguredMessage(): string
    {
        if ($this->model === '') {
            return 'Enter the model name before testing the connection.';
        }
        $endpoint = $this->endpoint();

        return $endpoint['ok'] ? 'The provider is not configured.' : $endpoint['error'];
    }

    protected function timeout(): int
    {
        return $this->timeout;
    }

    protected function testTimeout(): int
    {
        // a local model may need a while to load before it answers the first time
        return min(120, $this->timeout);
    }

    protected function httpOptions(): array
    {
        $e = $this->endpoint();

        return $e['ok'] ? ['resolve' => [$e['host'] . ':' . $e['port'] . ':' . $e['ip']], 'allow_http' => !$e['secure']] : [];
    }

    /** local reasoning models write their thinking into the answer: take it out as it arrives */
    protected function streamFilter(): ?ThinkStripper
    {
        return new ThinkStripper();
    }

    protected function chatRequest(array $messages, int $maxTokens): array
    {
        return [$this->url('chat/completions'), $this->headers(), ['model' => $this->model, 'messages' => array_values($messages), 'temperature' => 0.1, 'max_tokens' => $maxTokens]];
    }

    protected function parseChat(array $decoded): array
    {
        $content = $decoded['choices'][0]['message']['content'] ?? '';
        if (is_array($content)) {
            $joined = '';
            foreach ($content as $part) {
                $joined .= is_array($part) ? (string)($part['text'] ?? '') : (string)$part;
            }
            $content = $joined;
        }
        // some local reasoning models write their thinking in the answer between <think> tags: it is not part of the answer
        $text = preg_replace('#<think>.*?</think>#si', '', (string)$content);
        $text = preg_replace('#^\s*<think>.*$#si', '', $text);
        $usage = (array)($decoded['usage'] ?? []);
        $tokens = isset($usage['total_tokens']) ? (int)$usage['total_tokens'] : (isset($usage['prompt_tokens']) || isset($usage['completion_tokens']) ? (int)($usage['prompt_tokens'] ?? 0) + (int)($usage['completion_tokens'] ?? 0) : null);

        return [trim($text), $tokens];
    }

    protected function errorInfo(array $decoded): array
    {
        $error = $decoded['error'] ?? [];
        if (is_string($error)) {
            // some local servers answer {"error": "model not found"}
            return ['', $error];
        }

        return [(string)($error['code'] ?? $error['type'] ?? ''), (string)($error['message'] ?? '')];
    }

    public function embed(array $texts, int $dimensions): array
    {
        if (!$this->isConfigured() || $this->embeddingModel === '') {
            throw new AiException('The AI provider is not configured.');
        }
        $texts = array_values($texts);
        if (!$texts) {
            return [];
        }
        $vectors = [];
        foreach (array_chunk($texts, self::EMBED_BATCH) as $batch) {
            // the size is not asked for: most of these services refuse the field. Vectors are compared by angle, so any size works.
            $decoded = $this->send($this->url('embeddings'), $this->headers(), ['model' => $this->embeddingModel, 'input' => $batch], 10, $this->timeout);
            $rows = [];
            foreach ((array)($decoded['data'] ?? []) as $item) {
                $rows[(int)($item['index'] ?? count($rows))] = array_map('floatval', (array)($item['embedding'] ?? []));
            }
            ksort($rows);
            $rows = array_values($rows);
            if (count($rows) !== count($batch) || in_array([], $rows, true)) {
                throw new AiException('The AI provider returned an incomplete response.');
            }
            foreach ($rows as $row) {
                $vectors[] = $row;
            }
        }

        return $vectors;
    }

    /** @return array the result of EndpointGuard::check for this provider's address, worked out once */
    private function endpoint(): array
    {
        return $this->checked ?? ($this->checked = EndpointGuard::check($this->baseUrl, $this->allowPrivate));
    }

    private function url(string $operation): string
    {
        $base = preg_replace('#/(chat/completions|embeddings)$#', '', $this->endpoint()['base']);

        return $base . '/' . $operation;
    }

    private function headers(): array
    {
        return $this->apiKey !== '' ? ['Authorization: Bearer ' . $this->apiKey] : [];
    }
}
