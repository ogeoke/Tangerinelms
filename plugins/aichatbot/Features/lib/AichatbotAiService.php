<?php

use FormaLms\lib\Get;

defined('IN_FORMA') or exit('Direct access is forbidden');

define('AI_API_KEY', env('AI_API_KEY',''));
define('AI_MODEL', env('AI_MODEL','gpt-4o-mini'));
define('AI_ENDPOINT', env('AI_ENDPOINT',''));

class AichatbotAiService
{
    public static function getConfig(): array
    {
        return [
            'api_key'  => Get::sett('aichatbot_api_key', defined('AI_API_KEY') ? AI_API_KEY : ''),
            'endpoint' => Get::sett('aichatbot_api_endpoint', defined('AI_ENDPOINT') ? AI_ENDPOINT : ''),
            'model'    => Get::sett('aichatbot_model', defined('AI_MODEL') ? AI_MODEL : ''),
        ];
    }

    public static function call(string $prompt, string $systemPrompt = null, int $maxTokens = 256, float $temperature = 0.3): string
    {
        $config = self::getConfig();

        $apiKey   = $config['api_key'];
        $endpoint = $config['endpoint'];
        $model    = $config['model'];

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
            'max_tokens'  => $maxTokens
        ];

        $ch = curl_init($endpoint);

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
        $httpCode  = curl_getinfo($ch, CURLINFO_HTTP_CODE);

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
            'message'   => $message,
            'context'   => $context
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

}
