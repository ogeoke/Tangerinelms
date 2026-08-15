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

    private static function isSystemCapabilityQuestion(string $query): bool
    {
        $query = strtolower($query);

        $patterns = [
            'what can you do',
            'how do you work',
            'what are your features',
            'are you using the internet',
            'do you use the internet',
            'can you access the internet',
            'external website',
            'how does this ai work',
            'what is your role',
            'who are you',
            'what are you'
        ];

        foreach ($patterns as $pattern) {
            if (str_contains($query, $pattern)) {
                return true;
            }
        }

        return false;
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

    private static function getSystemCapabilityChunks(): array
    {
        $systemId = self::getSystemDocumentId();

        $res = sql_query("
        SELECT id, content, metadata, source_type
        FROM ai_chunks
        WHERE source_type = 'document'
        AND source_id = " . (int)$systemId
        );

        $results = [];

        while ($row = sql_fetch_assoc($res)) {
            $results[] = [
                'id' => $row['id'],
                'content' => $row['content'],
                'metadata' => json_decode($row['metadata'], true),
                'source_type' => 'document',
                'score' => 1.0
            ];
        }

        return $results;
    }

    public static function searchSimilarChunks(string $query, int $topK = 5): array
    {
        $normalizedQuery = strtolower(trim($query));

        if (self::isSystemCapabilityQuestion($query)) {
            return self::getSystemCapabilityChunks();
        }

        $exactFaq = self::exactFaqMatch($normalizedQuery);
        if (!empty($exactFaq)) {
            return $exactFaq;
        }

        $faqResults = self::semanticSearchBySource($query, 'faq', 0.80, $topK);
        if (!empty($faqResults)) {
            return $faqResults;
        }
        return self::semanticSearchBySource($query, 'document', 0.72, $topK);
    }

    private static function exactFaqMatch(string $normalizedQuery): array
    {
        $res = sql_query("
            SELECT id, question, answer
            FROM ai_faqs
            WHERE status = 'published'
        ");

        while ($row = sql_fetch_assoc($res)) {

            if (strtolower(trim($row['question'])) === $normalizedQuery) {

                return [[
                    'id' => 'faq_' . $row['id'],
                    'content' => $row['answer'],
                    'metadata' => [
                        'title' => 'FAQ',
                        'question' => $row['question']
                    ],
                    'source_type' => 'faq',
                    'score' => 1.0
                ]];
            }
        }

        return [];
    }

    private static function semanticSearchBySource(
        string $query,
        string $sourceType,
        float  $threshold = 0.85,
        int    $topK = 5
    ): array
    {

        $queryEmbedding = self::generateEmbedding($query);

        if (!$queryEmbedding) {
            self::logError('Embedding failed — using keyword fallback');
            return self::keywordSearch($query, $topK, $sourceType);
        }

        $results = [];

        $systemId = self::getSystemDocumentId();

        $res = sql_query("
            SELECT id, content, embedding, metadata, source_type
            FROM ai_chunks
            WHERE embedding IS NOT NULL
            AND source_type = '" . sanitizeData($sourceType) . "'
            AND source_id != " . (int)$systemId . "
        ");

        while ($row = sql_fetch_assoc($res)) {

            $chunkEmbedding = json_decode($row['embedding'], true);

            if (!$chunkEmbedding || count($chunkEmbedding) !== 1536) {
                continue;
            }

            $score = self::cosineSimilarity($queryEmbedding, $chunkEmbedding);

            if ($score < $threshold) {
                continue;
            }

            $results[] = [
                'id' => $row['id'],
                'content' => $row['content'],
                'metadata' => json_decode($row['metadata'], true),
                'source_type' => $row['source_type'],
                'score' => $score
            ];
        }

        usort($results, fn($a, $b) => $b['score'] <=> $a['score']);

        return array_slice($results, 0, $topK);
    }

    private static function keywordSearch(string $query, int $topK, string $sourceType = null): array
    {
        $safeQuery = sanitizeData($query);

        $sql = "
        SELECT id, content, metadata, source_type
        FROM ai_chunks
        WHERE content LIKE '%$safeQuery%'
        ";

        if ($sourceType) {
            $sql .= " AND source_type = '" . sanitizeData($sourceType) . "'";
        }

        $sql .= " LIMIT $topK";

        $res = sql_query($sql);

        $results = [];

        while ($row = sql_fetch_assoc($res)) {
            $results[] = [
                'id' => $row['id'],
                'content' => $row['content'],
                'metadata' => json_decode($row['metadata'], true),
                'source_type' => $row['source_type'],
                'score' => 0.5
            ];
        }

        return $results;
    }

    private static function getSystemDocumentId(): ?int
    {
        $row = sql_fetch_assoc(sql_query("
            SELECT id FROM ai_documents 
            WHERE type = 'system'
            LIMIT 1
        "));

        return $row ? (int)$row['id'] : null;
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

        if (!is_array($embedding) || count($embedding) !== 1536) {
            self::logError('Embedding dimension mismatch', [
                'expected' => 1536,
                'actual' => is_array($embedding) ? count($embedding) : 'invalid'
            ]);
            return null;
        }

        return $embedding;
    }

    private static function cosineSimilarity(array $a, array $b): float
    {
        $dot = 0.0;
        $normA = 0.0;
        $normB = 0.0;

        $length = min(count($a), count($b));

        for ($i = 0; $i < $length; $i++) {
            $dot += $a[$i] * $b[$i];
            $normA += $a[$i] * $a[$i];
            $normB += $b[$i] * $b[$i];
        }

        if ($normA == 0 || $normB == 0) {
            return 0;
        }

        return $dot / (sqrt($normA) * sqrt($normB));
    }

    public static function logError(string $message, $context = null): void
    {
        $logDir = _base_ . '/files/logs';

        if (!is_dir($logDir)) {
            mkdir($logDir, 0777, true);
        }

        file_put_contents(
            $logDir . '/aichatbot.log',
            json_encode(
                [
                    'timestamp' => date('Y-m-d H:i:s'),
                    'message'   => $message,
                    'context'   => $context,
                ],
                JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE
            ) . PHP_EOL . PHP_EOL,
            FILE_APPEND | LOCK_EX
        );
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
