<?php

namespace Plugin\KnowledgeAssistant\Core\Ai;

final class OpenAiProvider implements AiProviderInterface, EmbeddingProviderInterface, StreamingProviderInterface
{
    private $apiKey;
    private $model;

    public function __construct(string $apiKey, string $model)
    {
        $this->apiKey = trim($apiKey);
        $this->model = trim($model) ?: 'gpt-4.1-mini';
    }

    public function isConfigured(): bool
    {
        return $this->apiKey !== '';
    }

    public function testConnection(): array
    {
        if (!$this->isConfigured()) return $this->testResult(false, 'configuration_missing', 'Configure an API key before testing the connection.');
        if (!function_exists('curl_init')) return $this->testResult(false, 'failed', 'The server HTTP client is unavailable.', ['error' => 'PHP cURL extension is unavailable.']);
        $payload = ['model' => $this->model, 'messages' => [['role' => 'system', 'content' => 'You are performing a connectivity test.'], ['role' => 'user', 'content' => 'Reply with OK.']], 'temperature' => 0, 'max_tokens' => 8];
        $curl = curl_init('https://api.openai.com/v1/chat/completions');
        curl_setopt_array($curl, [CURLOPT_POST => true, CURLOPT_RETURNTRANSFER => true, CURLOPT_CONNECTTIMEOUT => 5, CURLOPT_TIMEOUT => 15, CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . $this->apiKey, 'Content-Type: application/json'], CURLOPT_POSTFIELDS => json_encode($payload)]);
        $body = curl_exec($curl);
        $error = curl_error($curl);
        $errno = curl_errno($curl);
        $status = (int)curl_getinfo($curl, CURLINFO_HTTP_CODE);
        curl_close($curl);
        if ($body === false || $error !== '') {
            Http::logFailure('connection test', 'https://api.openai.com/v1/chat/completions', $status, $errno, $error);
            return $this->testResult(false, 'failed', $errno === 28 ? 'The provider did not respond before the request timed out.' : 'The application could not reach the AI provider.', ['http_status' => $status, 'curl_errno' => $errno, 'error' => $error]);
        }
        $decoded = json_decode((string)$body, true);
        if ($status >= 200 && $status < 300 && trim((string)($decoded['choices'][0]['message']['content'] ?? '')) !== '') return $this->testResult(true, 'connected', 'Connection successful.', ['http_status' => $status]);
        $providerCode = (string)($decoded['error']['code'] ?? '');
        $providerMessage = (string)($decoded['error']['message'] ?? '');
        if ($status === 401 || $status === 403) $message = 'The API key was rejected by the provider.';
        elseif ($status === 404 || stripos($providerMessage, 'model') !== false) $message = 'The configured model is unavailable or inaccessible.';
        elseif ($status === 429 && (stripos($providerCode, 'quota') !== false || stripos($providerMessage, 'quota') !== false || stripos($providerMessage, 'billing') !== false)) $message = 'The provider rejected the request because of quota or billing limits.';
        elseif ($status === 429) $message = 'The provider rate limit was reached.';
        else $message = 'The AI provider returned an error.';
        return $this->testResult(false, 'failed', $message, ['http_status' => $status, 'provider_code' => $providerCode, 'error' => $providerMessage]);
    }

    private function testResult(bool $success, string $status, string $message, array $diagnostic = []): array
    {
        return ['success' => $success, 'status' => $status, 'provider' => 'OpenAI', 'model' => $this->model, 'message' => $message, 'diagnostic' => $diagnostic];
    }

    public function generateResponse(array $messages, array $options = []): AiResponse
    {
        if (!$this->isConfigured()) throw new AiException('The AI provider is not configured.');
        if (!function_exists('curl_init')) throw new AiException('The server HTTP client is unavailable.');
        $payload = ['model' => $this->model, 'messages' => $messages, 'temperature' => 0.1, 'max_tokens' => max(100, min(4000, (int)($options['max_tokens'] ?? 700)))];
        $curl = curl_init('https://api.openai.com/v1/chat/completions');
        curl_setopt_array($curl, [CURLOPT_POST => true, CURLOPT_RETURNTRANSFER => true, CURLOPT_CONNECTTIMEOUT => 10, CURLOPT_TIMEOUT => 45, CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . $this->apiKey, 'Content-Type: application/json'], CURLOPT_POSTFIELDS => json_encode($payload)]);
        $body = curl_exec($curl);
        $error = curl_error($curl);
        $errno = curl_errno($curl);
        $status = (int)curl_getinfo($curl, CURLINFO_HTTP_CODE);
        curl_close($curl);
        if ($body === false || $error !== '') {
            Http::logFailure('chat', 'https://api.openai.com/v1/chat/completions', $status, $errno, $error);

            throw new AiException('The AI provider could not be reached.');
        }
        $decoded = json_decode($body, true);
        if ($status < 200 || $status >= 300 || !is_array($decoded)) throw new AiException($status === 429 ? 'The AI provider rate limit was reached.' : 'The AI provider returned an error.');
        $text = trim((string)($decoded['choices'][0]['message']['content'] ?? ''));
        if ($text === '') throw new AiException('The AI provider returned an empty response.');
        return new AiResponse($text, isset($decoded['usage']['total_tokens']) ? (int)$decoded['usage']['total_tokens'] : null);
    }

    public function streamResponse(array $messages, array $options, callable $onDelta): AiResponse
    {
        if (!$this->isConfigured()) throw new AiException('The AI provider is not configured.');
        $payload = ['model' => $this->model, 'messages' => $messages, 'temperature' => 0.1, 'max_tokens' => max(100, min(4000, (int)($options['max_tokens'] ?? 700))), 'stream' => true, 'stream_options' => ['include_usage' => true]];

        return StreamReader::read('https://api.openai.com/v1/chat/completions', ['Authorization: Bearer ' . $this->apiKey], $payload, 10, 120, [], [StreamReader::class, 'readOpenAiStyle'], $onDelta);
    }

    public function embed(array $texts, int $dimensions): array
    {
        if (!$this->isConfigured()) throw new AiException('The AI provider is not configured.');
        if (!function_exists('curl_init')) throw new AiException('The server HTTP client is unavailable.');
        $texts = array_values($texts);
        if (!$texts) return [];
        $model = \Plugin\KnowledgeAssistant\Core\Support\Settings::embeddingModel();
        $payload = ['model' => $model, 'input' => $texts];
        // only the text-embedding-3 models can return shorter vectors
        if (strpos($model, 'text-embedding-3') === 0 && $dimensions > 0) $payload['dimensions'] = $dimensions;
        $curl = curl_init('https://api.openai.com/v1/embeddings');
        curl_setopt_array($curl, [CURLOPT_POST => true, CURLOPT_RETURNTRANSFER => true, CURLOPT_CONNECTTIMEOUT => 10, CURLOPT_TIMEOUT => 60, CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . $this->apiKey, 'Content-Type: application/json'], CURLOPT_POSTFIELDS => json_encode($payload)]);
        $body = curl_exec($curl);
        $error = curl_error($curl);
        $errno = curl_errno($curl);
        $status = (int)curl_getinfo($curl, CURLINFO_HTTP_CODE);
        curl_close($curl);
        if ($body === false || $error !== '') {
            Http::logFailure('embeddings', 'https://api.openai.com/v1/embeddings', $status, $errno, $error);

            throw new AiException('The AI provider could not be reached.');
        }
        $decoded = json_decode($body, true);
        if ($status < 200 || $status >= 300 || !is_array($decoded) || !isset($decoded['data'])) throw new AiException($status === 429 ? 'The AI provider rate limit was reached.' : 'The AI provider returned an error.');
        $vectors = [];
        foreach ($decoded['data'] as $item) {
            $vectors[(int)($item['index'] ?? count($vectors))] = array_map('floatval', (array)($item['embedding'] ?? []));
        }
        ksort($vectors);
        $vectors = array_values($vectors);
        if (count($vectors) !== count($texts) || in_array([], $vectors, true)) throw new AiException('The AI provider returned an incomplete response.');
        return $vectors;
    }
}
