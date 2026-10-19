<?php

namespace Plugin\KnowledgeAssistant\Core\Ai;

use Plugin\KnowledgeAssistant\Core\Support\Settings;

/** Google Gemini, through the Generative Language API: chat and embeddings. */
final class GeminiProvider extends HttpProvider implements EmbeddingProviderInterface
{
    private const BASE = 'https://generativelanguage.googleapis.com/v1beta/models/';

    /** most texts one embeddings call may carry */
    private const EMBED_BATCH = 100;

    /** the smallest size the embeddings model returns; a smaller one is cut from a larger vector */
    private const MIN_DIMENSIONS = 128;

    protected function label(): string
    {
        return 'Google Gemini';
    }

    protected function defaultModel(): string
    {
        return 'gemini-2.5-flash';
    }

    protected function chatRequest(array $messages, int $maxTokens): array
    {
        [$system, $turns] = self::turns($messages);
        $contents = [];
        foreach ($turns as $turn) {
            $contents[] = ['role' => $turn['role'] === 'assistant' ? 'model' : 'user', 'parts' => [['text' => $turn['content']]]];
        }
        $payload = ['contents' => $contents, 'generationConfig' => ['temperature' => 0.1, 'maxOutputTokens' => $maxTokens]];
        if ($system !== '') {
            $payload['systemInstruction'] = ['parts' => [['text' => $system]]];
        }

        return [self::BASE . rawurlencode(self::modelName($this->model)) . ':generateContent', $this->headers(), $payload];
    }

    protected function parseChat(array $decoded): array
    {
        $text = '';
        foreach ((array)($decoded['candidates'][0]['content']['parts'] ?? []) as $part) {
            // a part marked as a thought is the model's reasoning, not the answer
            if (is_array($part) && empty($part['thought']) && isset($part['text'])) {
                $text .= (string)$part['text'];
            }
        }
        $tokens = isset($decoded['usageMetadata']['totalTokenCount']) ? (int)$decoded['usageMetadata']['totalTokenCount'] : null;

        return [$text, $tokens];
    }

    /** the streaming address, and no "stream" field: the address says it */
    protected function streamRequest(array $messages, int $maxTokens): array
    {
        [$url, $headers, $payload] = $this->chatRequest($messages, $maxTokens);

        return [str_replace(':generateContent', ':streamGenerateContent?alt=sse', $url), $headers, $payload];
    }

    /** each event of a Gemini stream is a complete answer object holding the next piece of text */
    protected function readStreamEvent(string $event, array $data): array
    {
        if (isset($data['error'])) {
            return ['error' => (string)($data['error']['message'] ?? 'error')];
        }
        [$text, $tokens] = $this->parseChat($data);
        $out = [];
        if ($text !== '') {
            $out['text'] = $text;
        }
        if ($tokens !== null) {
            $out['tokens'] = $tokens;
        }
        if ($this->declined($data)) {
            $out['declined'] = true;
        }

        return $out;
    }

    protected function declined(array $decoded): bool
    {
        return isset($decoded['promptFeedback']['blockReason']) || in_array($decoded['candidates'][0]['finishReason'] ?? '', ['SAFETY', 'PROHIBITED_CONTENT', 'BLOCKLIST', 'RECITATION'], true);
    }

    protected function errorInfo(array $decoded): array
    {
        $error = (array)($decoded['error'] ?? []);

        return [(string)($error['status'] ?? ''), (string)($error['message'] ?? '')];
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
        $model = self::modelName(Settings::embeddingModelFor('gemini'));
        $vectors = [];
        foreach (array_chunk($texts, self::EMBED_BATCH) as $batch) {
            $requests = [];
            foreach ($batch as $text) {
                $requests[] = ['model' => 'models/' . $model, 'content' => ['parts' => [['text' => (string)$text]]], 'outputDimensionality' => max(self::MIN_DIMENSIONS, $dimensions)];
            }
            $decoded = $this->send(self::BASE . rawurlencode($model) . ':batchEmbedContents', $this->headers(), ['requests' => $requests], 10, 60);
            $rows = (array)($decoded['embeddings'] ?? []);
            if (count($rows) !== count($batch)) {
                throw new AiException('The AI provider returned an incomplete response.');
            }
            foreach ($rows as $row) {
                $vector = array_map('floatval', (array)($row['values'] ?? []));
                if (!$vector) {
                    throw new AiException('The AI provider returned an incomplete response.');
                }
                // a shorter vector is the start of the longer one (the model is trained for that); comparing by angle needs no more
                $vectors[] = $dimensions > 0 && count($vector) > $dimensions ? array_slice($vector, 0, $dimensions) : $vector;
            }
        }

        return $vectors;
    }

    private function headers(): array
    {
        return ['x-goog-api-key: ' . $this->apiKey];
    }

    private static function modelName(string $model): string
    {
        return preg_replace('#^models/#', '', trim($model));
    }
}
