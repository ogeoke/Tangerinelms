<?php

namespace Plugin\KnowledgeAssistant\Core\Ai;

use Plugin\KnowledgeAssistant\Core\Support\Settings;

/**
 * OpenAI models served by the customer's own Azure OpenAI resource: chat and embeddings. The "model" setting is the name of the
 * chat deployment, the embedding model setting the name of the embeddings deployment, and the endpoint is the resource's address.
 */
final class AzureOpenAiProvider extends HttpProvider implements EmbeddingProviderInterface
{
    /** only the address of an Azure resource is accepted, so the key can never be sent to another host */
    private const ENDPOINT = '#^https://[a-z0-9][a-z0-9-]{0,62}\.(openai\.azure\.com|cognitiveservices\.azure\.com|services\.ai\.azure\.com|openai\.azure\.us|openai\.azure\.cn)/?$#i';

    private $endpoint;
    private $apiVersion;

    public function __construct(string $apiKey, string $deployment, string $endpoint = '', string $apiVersion = '')
    {
        parent::__construct($apiKey, $deployment);
        $endpoint = rtrim(trim($endpoint), '/');
        $this->endpoint = preg_match(self::ENDPOINT, $endpoint) ? $endpoint : '';
        $this->apiVersion = trim($apiVersion) ?: '2024-10-21';
    }

    public static function validEndpoint(string $endpoint): bool
    {
        return (bool)preg_match(self::ENDPOINT, rtrim(trim($endpoint), '/'));
    }

    public function isConfigured(): bool
    {
        return $this->endpoint !== '' && parent::isConfigured();
    }

    protected function label(): string
    {
        return 'Azure OpenAI';
    }

    /** there is no default: the deployment is named by the customer */
    protected function defaultModel(): string
    {
        return '';
    }

    protected function chatRequest(array $messages, int $maxTokens): array
    {
        $payload = ['messages' => array_values($messages), 'max_completion_tokens' => $maxTokens];
        // the reasoning models (o-series, gpt-5) accept the default temperature only
        if (!preg_match('/^(o\d|gpt-5)/i', $this->model)) {
            $payload['temperature'] = 0.1;
        }

        return [$this->url($this->model, 'chat/completions'), ['api-key: ' . $this->apiKey], $payload];
    }

    protected function streamRequest(array $messages, int $maxTokens): array
    {
        [$url, $headers, $payload] = parent::streamRequest($messages, $maxTokens);
        // the last event carries the token count (API versions from 2024-09 on understand this)
        if ($this->apiVersion >= '2024-09') {
            $payload['stream_options'] = ['include_usage' => true];
        }

        return [$url, $headers, $payload];
    }

    protected function parseChat(array $decoded): array
    {
        $tokens = isset($decoded['usage']['total_tokens']) ? (int)$decoded['usage']['total_tokens'] : null;

        return [(string)($decoded['choices'][0]['message']['content'] ?? ''), $tokens];
    }

    protected function declined(array $decoded): bool
    {
        return in_array($decoded['choices'][0]['finish_reason'] ?? '', ['content_filter'], true) || !empty($decoded['choices'][0]['message']['refusal']);
    }

    protected function errorInfo(array $decoded): array
    {
        $error = (array)($decoded['error'] ?? []);

        return [(string)($error['code'] ?? ''), (string)($error['message'] ?? '')];
    }

    public function embed(array $texts, int $dimensions): array
    {
        if (!$this->isConfigured()) {
            throw new AiException('The AI provider is not configured.');
        }
        $texts = array_values($texts);
        if (!$texts) {
            return [];
        }
        $deployment = Settings::embeddingModelFor('azure_openai');
        $payload = ['input' => $texts];
        // only the text-embedding-3 models can return shorter vectors
        if (stripos($deployment, 'embedding-3') !== false && $dimensions > 0) {
            $payload['dimensions'] = $dimensions;
        }
        $decoded = $this->send($this->url($deployment, 'embeddings'), ['api-key: ' . $this->apiKey], $payload, 10, 60);
        $vectors = [];
        foreach ((array)($decoded['data'] ?? []) as $item) {
            $vectors[(int)($item['index'] ?? count($vectors))] = array_map('floatval', (array)($item['embedding'] ?? []));
        }
        ksort($vectors);
        $vectors = array_values($vectors);
        if (count($vectors) !== count($texts) || in_array([], $vectors, true)) {
            throw new AiException('The AI provider returned an incomplete response.');
        }

        return $vectors;
    }

    private function url(string $deployment, string $operation): string
    {
        return $this->endpoint . '/openai/deployments/' . rawurlencode($deployment) . '/' . $operation . '?api-version=' . rawurlencode($this->apiVersion);
    }
}
