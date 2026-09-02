<?php

namespace Plugin\KnowledgeAssistant\Ai;

final class OpenAiKnowledgeProvider implements KnowledgeAiProviderInterface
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

    public function generateResponse(array $messages, array $options = []): KnowledgeAiResponse
    {
        if (!$this->isConfigured()) throw new KnowledgeAiException('The AI provider is not configured.');
        if (!function_exists('curl_init')) throw new KnowledgeAiException('The server HTTP client is unavailable.');
        $payload = ['model' => $this->model, 'messages' => $messages, 'temperature' => 0.1, 'max_tokens' => max(100, min(4000, (int)($options['max_tokens'] ?? 700)))];
        $curl = curl_init('https://api.openai.com/v1/chat/completions');
        curl_setopt_array($curl, [CURLOPT_POST => true, CURLOPT_RETURNTRANSFER => true, CURLOPT_CONNECTTIMEOUT => 10, CURLOPT_TIMEOUT => 45, CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . $this->apiKey, 'Content-Type: application/json'], CURLOPT_POSTFIELDS => json_encode($payload)]);
        $body = curl_exec($curl); $error = curl_error($curl); $status = (int)curl_getinfo($curl, CURLINFO_HTTP_CODE); curl_close($curl);
        if ($body === false || $error !== '') throw new KnowledgeAiException('The AI provider could not be reached.');
        $decoded = json_decode($body, true);
        if ($status < 200 || $status >= 300 || !is_array($decoded)) throw new KnowledgeAiException($status === 429 ? 'The AI provider rate limit was reached.' : 'The AI provider returned an error.');
        $text = trim((string)($decoded['choices'][0]['message']['content'] ?? ''));
        if ($text === '') throw new KnowledgeAiException('The AI provider returned an empty response.');
        return new KnowledgeAiResponse($text, isset($decoded['usage']['total_tokens']) ? (int)$decoded['usage']['total_tokens'] : null);
    }
}
