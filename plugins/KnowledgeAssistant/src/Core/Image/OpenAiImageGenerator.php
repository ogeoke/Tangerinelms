<?php

namespace Plugin\KnowledgeAssistant\Core\Image;

use Plugin\KnowledgeAssistant\Core\Ai\AiException;
use Plugin\KnowledgeAssistant\Core\Ai\EndpointGuard;
use Plugin\KnowledgeAssistant\Core\Ai\Http;

/**
 * Pictures from OpenAI (gpt-image-1-mini, gpt-image-1, dall-e-3 ...) or from any service that speaks the same /images/generations format. With no address
 * set the call goes to OpenAI; an address set by the platform administrator is checked by EndpointGuard first, as for local models.
 * Only a picture sent back inside the answer (base64) is used: an address in the answer is never followed.
 */
final class OpenAiImageGenerator implements ImageGeneratorInterface
{
    public const MAX_BYTES = 12000000;
    private const OPENAI = 'https://api.openai.com/v1';
    private const QUALITIES = ['low', 'medium', 'high'];

    private $apiKey;
    private $model;
    private $quality;
    private $baseUrl;
    private $allowPrivate;
    private $timeout;

    public function __construct(string $apiKey, string $model, string $quality = 'low', string $baseUrl = '', bool $allowPrivate = false, int $timeout = 120)
    {
        $this->apiKey = trim($apiKey);
        $this->model = trim($model) ?: 'gpt-image-1-mini';
        $this->quality = in_array($quality, self::QUALITIES, true) ? $quality : 'low';
        $this->baseUrl = trim($baseUrl);
        $this->allowPrivate = $allowPrivate;
        $this->timeout = max(20, min(600, $timeout));
    }

    public function isConfigured(): bool
    {
        return $this->baseUrl === '' ? $this->apiKey !== '' : $this->endpoint()['ok'];
    }

    public function generate(string $prompt, string $shape = 'wide'): GeneratedImage
    {
        $prompt = trim($prompt);
        if ($prompt === '') {
            throw new AiException('Describe the picture first.');
        }
        $url = self::OPENAI;
        $options = [];
        if ($this->baseUrl !== '') {
            $endpoint = $this->endpoint();
            if (!$endpoint['ok']) {
                throw new AiException($endpoint['error']);
            }
            $url = $endpoint['base'];
            $options = ['resolve' => [$endpoint['host'] . ':' . $endpoint['port'] . ':' . $endpoint['ip']], 'allow_http' => !$endpoint['secure']];
        } elseif ($this->apiKey === '') {
            throw new AiException('The AI picture service has not been configured yet. Ask an administrator to enter the key in the Knowledge Assistant settings.');
        }
        $headers = $this->apiKey !== '' ? ['Authorization: Bearer ' . $this->apiKey] : [];
        $reply = Http::postJson($url . '/images/generations', $headers, $this->payload($prompt, $shape), 10, $this->timeout, $options);
        if ($reply['body'] === false || $reply['status'] === 0) {
            Http::logFailure('picture', $url . '/images/generations', (int)$reply['status'], (int)$reply['errno'], (string)$reply['error']);
            throw new AiException($reply['errno'] === 28 ? 'The picture service did not answer in time. Please try again.' : 'The picture service could not be reached.');
        }
        $decoded = json_decode((string)$reply['body'], true);
        if ($reply['status'] < 200 || $reply['status'] >= 300 || !is_array($decoded)) {
            throw new AiException(self::explain($reply['status'], is_array($decoded) ? $decoded : []));
        }

        return $this->read($decoded);
    }

    /** the request: wide for a lesson banner, as small as the service allows to keep the cost down */
    public function payload(string $prompt, string $shape): array
    {
        $model = strtolower($this->model);
        if (strpos($model, 'dall-e-3') === 0) {
            return ['model' => $this->model, 'prompt' => $prompt, 'n' => 1, 'size' => $shape === 'wide' ? '1792x1024' : '1024x1024', 'quality' => 'standard', 'response_format' => 'b64_json'];
        }
        if (strpos($model, 'dall-e') === 0) {
            return ['model' => $this->model, 'prompt' => $prompt, 'n' => 1, 'size' => '1024x1024', 'response_format' => 'b64_json'];
        }

        return ['model' => $this->model, 'prompt' => $prompt, 'n' => 1, 'size' => $shape === 'wide' ? '1536x1024' : '1024x1024', 'quality' => $this->quality, 'output_format' => 'jpeg', 'output_compression' => 80];
    }

    private function read(array $decoded): GeneratedImage
    {
        $b64 = (string)($decoded['data'][0]['b64_json'] ?? '');
        if ($b64 === '') {
            throw new AiException('The picture service sent no picture.');
        }
        if (strlen($b64) > self::MAX_BYTES * 1.4) {
            throw new AiException('The picture the service sent is too big.');
        }
        $bytes = base64_decode($b64, true);
        $info = $bytes === false || $bytes === '' || strlen($bytes) > self::MAX_BYTES ? false : @getimagesizefromstring($bytes);
        $mime = is_array($info) ? (string)($info['mime'] ?? '') : '';
        if (!in_array($mime, ['image/png', 'image/jpeg', 'image/webp'], true)) {
            throw new AiException('The picture service sent something that is not a picture.');
        }
        $usage = (array)($decoded['usage'] ?? []);

        return new GeneratedImage($bytes, $mime, isset($usage['total_tokens']) ? (int)$usage['total_tokens'] : null);
    }

    public static function explain(int $status, array $decoded): string
    {
        $code = strtolower((string)($decoded['error']['code'] ?? ''));
        $message = strtolower((string)($decoded['error']['message'] ?? ''));
        if (strpos($code, 'moderation') !== false || strpos($code, 'content_policy') !== false || strpos($message, 'safety') !== false || strpos($message, 'content policy') !== false) {
            return 'The picture service would not make a picture from that description. Change the description and try again.';
        }
        if ($status === 401 || $status === 403) {
            return $status === 403 && (strpos($message, 'verif') !== false || strpos($message, 'organization') !== false)
                ? 'The picture service does not allow this account to make pictures yet (OpenAI may need the organisation to be verified).'
                : 'The key was refused by the picture service.';
        }
        if ($status === 404 || strpos($message, 'model') !== false) {
            return 'The picture model is not available to this account. Ask an administrator to check the picture model in the Knowledge Assistant settings.';
        }
        if ($status === 429) {
            return strpos($code . $message, 'quota') !== false || strpos($message, 'billing') !== false ? 'The picture service refused because of quota or billing limits.' : 'The picture service is busy. Please try again in a minute.';
        }

        return 'The picture service returned an error. Please try again later.';
    }

    private function endpoint(): array
    {
        return EndpointGuard::check($this->baseUrl, $this->allowPrivate);
    }
}
