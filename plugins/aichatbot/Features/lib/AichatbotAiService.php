<?php

use FormaLms\lib\Get;

defined('IN_FORMA') or exit('Direct access is forbidden');

class AichatbotAiService
{
    protected static $debug = false;

    public static function getConfig(): array
    {
        return [
            'api_key' => Get::sett('aichatbot_api_key', env('AI_API_KEY')),
            'endpoint' => Get::sett('aichatbot_api_endpoint', env('AI_ENDPOINT')),
            'model' => Get::sett('aichatbot_model', env('AI_MODEL')),
        ];
    }

    public static function call(string $prompt, string $systemPrompt = null, int $maxTokens = 256, float $temperature = 0.3): string
    {
        $config = self::getConfig();

        $apiKey = $config['api_key'];
        $endpoint = $config['endpoint'];
        $model = $config['model'];

        if (!$apiKey || !$endpoint || !$model) {
            self::logError('AI configuration incomplete', $config);
            return '';
        }

        $payload = [
            'model' => $model,
            'messages' => [
                [
                    'role' => 'system',
                    'content' => $systemPrompt ?: 'You are a helpful AI assistant.'
                ],
                [
                    'role' => 'user',
                    'content' => $prompt
                ]
            ],
            'temperature' => $temperature,
            'max_tokens' => $maxTokens
        ];

        $chatUrl = self::getChatUrl();
        $ch = curl_init($chatUrl);

        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST => true,
            CURLOPT_HTTPHEADER => [
                'Content-Type: application/json',
                'Authorization: Bearer ' . $apiKey
            ],
            CURLOPT_POSTFIELDS => json_encode($payload),
            CURLOPT_TIMEOUT => 20
        ]);

        $response = curl_exec($ch);
        $curlError = curl_error($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);

        // 🔍 Always log raw response
        self::logError('RAW AI RESPONSE', [
            'http_code' => $httpCode,
            'response' => $response
        ]);

        if ($curlError) {
            self::logError('cURL Error: ' . $curlError);
            curl_close($ch);
            return '';
        }

        if ($httpCode !== 200) {
            self::logError('HTTP Error: ' . $httpCode, $response);
            curl_close($ch);
            return '';
        }

        curl_close($ch);

        $decoded = json_decode($response, true);

        if (json_last_error() !== JSON_ERROR_NONE) {
            self::logError('JSON Decode Error: ' . json_last_error_msg(), $response);
            return '';
        }

        if (isset($decoded['error'])) {
            self::logError('API Error', $decoded['error']);
            return '';
        }

        if (!isset($decoded['choices'][0]['message']['content'])) {
            self::logError('Unexpected API structure', $decoded);
            return '';
        }

        return trim(trim($decoded['choices'][0]['message']['content']), "\"'");
    }

    public static function logError(string $message, $context = null): void
    {
        $logDir = _base_ . '/files/logs';

        if (!is_dir($logDir)) {
            mkdir($logDir, 0777, true);
        }

        $logFile = $logDir . '/aichatbot.log';

        $entry = [
            'timestamp' => date('Y-m-d H:i:s'),
            'message' => $message,
            'context' => $context
        ];

        file_put_contents(
            $logFile,
            json_encode($entry, JSON_UNESCAPED_SLASHES) . PHP_EOL,
            FILE_APPEND
        );
    }

    public static function testConnection(): bool
    {
        $response = self::call(
            'Reply with OK',
            'You are a health check service.',
            5,
            0
        );

        return trim(strtoupper($response)) === 'OK';
    }

    public static function generateEmbedding(string $text): ?array
    {
        $config = self::getConfig();

        $apiKey = $config['api_key'];
        $endpoint = rtrim($config['endpoint'], '/');
        $model = 'text-embedding-ada-002';

        if (!$apiKey || !$endpoint) {
            self::logError('Embedding configuration incomplete');
            return null;
        }

        $payload = [
            'model' => $model,
            'input' => $text
        ];

        $ch = curl_init(self::getEmbeddingUrl());

        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST => true,
            CURLOPT_HTTPHEADER => [
                'Content-Type: application/json',
                'Authorization: Bearer ' . $apiKey
            ],
            CURLOPT_POSTFIELDS => json_encode($payload),
            CURLOPT_TIMEOUT => 30
        ]);

        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);

        if (curl_errno($ch) || $httpCode !== 200) {
            self::logError('Embedding API error', $response);
            curl_close($ch);
            return null;
        }

        curl_close($ch);

        $decoded = json_decode($response, true);

        if (!isset($decoded['data'][0]['embedding'])) {
            self::logError('Embedding structure invalid', $decoded);
            return null;
        }

        $embedding = $decoded['data'][0]['embedding'];

        // 🔒 Dimension enforcement
        if (!is_array($embedding) || count($embedding) !== 1536) {
            self::logError('Embedding dimension mismatch', [
                'expected' => 1536,
                'actual' => is_array($embedding) ? count($embedding) : 'invalid'
            ]);
            return null;
        }

        return $embedding;
    }


    private static function getBaseUrl(): string
    {
        return rtrim(self::getConfig()['endpoint'], '/');
    }

    private static function getChatUrl(): string
    {
        return self::getBaseUrl() . '/chat/completions';
    }

    private static function getEmbeddingUrl(): string
    {
        return self::getBaseUrl() . '/embeddings';
    }

    public static function searchSimilarChunks(string $query, int $topK = 5): array
    {
        $queryEmbedding = self::generateEmbedding($query);

        // 🔁 FALLBACK IF EMBEDDING FAILS
        if (!$queryEmbedding) {
            self::logError('Embedding failed — using keyword fallback');

            return self::keywordSearch($query, $topK);
        }

        $results = [];

        $res = sql_query("
        SELECT id, content, embedding, metadata
        FROM ai_chunks
        WHERE embedding IS NOT NULL
    ");

        while ($row = sql_fetch_assoc($res)) {

            $chunkEmbedding = json_decode($row['embedding'], true);

            if (!$chunkEmbedding || count($chunkEmbedding) !== 1536) {
                continue;
            }

            $score = self::cosineSimilarity($queryEmbedding, $chunkEmbedding);

            $results[] = [
                'id' => $row['id'],
                'content' => $row['content'],
                'metadata' => json_decode($row['metadata'], true),
                'score' => $score
            ];
        }

        usort($results, fn($a, $b) => $b['score'] <=> $a['score']);

        if (empty($results)) {
            self::logError('No semantic results — using keyword fallback');
            return self::keywordSearch($query, $topK);
        }

        return array_slice($results, 0, $topK);
    }

    private static function keywordSearch(string $query, int $topK): array
    {
        $safeQuery = sanitizeData($query);

        $res = sql_query("
        SELECT id, content, metadata
        FROM ai_chunks
        WHERE content LIKE '%$safeQuery%'
        LIMIT $topK
    ");

        $results = [];

        while ($row = sql_fetch_assoc($res)) {
            $results[] = [
                'id' => $row['id'],
                'content' => $row['content'],
                'metadata' => json_decode($row['metadata'], true),
                'score' => 0.5
            ];
        }

        return $results;
    }

    private static function cosineSimilarity(array $a, array $b): float
    {
        $dotProduct = 0.0;
        $normA = 0.0;
        $normB = 0.0;

        $length = min(count($a), count($b));

        for ($i = 0; $i < $length; $i++) {
            $dotProduct += $a[$i] * $b[$i];
            $normA += $a[$i] * $a[$i];
            $normB += $b[$i] * $b[$i];
        }

        if ($normA == 0 || $normB == 0) {
            return 0;
        }

        return $dotProduct / (sqrt($normA) * sqrt($normB));
    }


    public static function debug()
    {
        if (self::$debug) {
            ini_set('display_errors', 1);
            ini_set('display_startup_errors', 1);
            error_reporting(E_ALL);
        }
    }

}
