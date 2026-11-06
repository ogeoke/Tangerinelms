<?php
declare(strict_types=1);

namespace Plugin\Tangerinelive\Features\Lib;

defined('IN_TANGERINE365') or exit('Direct access is forbidden.');

final class MicrosoftGraphClient
{
    private const GRAPH_BASE = 'https://graph.microsoft.com/v1.0';
    private const SCOPE = 'https://graph.microsoft.com/.default';
    private const MAX_RETRIES = 2;
    private const MAX_RETRY_WAIT_SECONDS = 5;
    private const REQUEST_TIMEOUT_SECONDS = 30;
    private const TOKEN_TIMEOUT_SECONDS = 15;

    private string $msTenantId;
    private string $clientId;
    private string $clientSecret;
    private string $cacheKey;
    private GraphHttpTransport $transport;

    public function __construct(string $msTenantId, string $clientId, string $clientSecret, ?GraphHttpTransport $transport = null)
    {
        $this->msTenantId = trim($msTenantId);
        $this->clientId = trim($clientId);
        $this->clientSecret = $clientSecret;
        $this->cacheKey = self::buildCacheKey($this->msTenantId, $this->clientId);
        $this->transport = $transport ?? new CurlGraphHttpTransport();
    }

    public static function buildCacheKey(string $msTenantId, string $clientId): string
    {
        return hash('sha256', 'msteams:' . trim($msTenantId) . ':' . trim($clientId));
    }

    public function isConfigured(): bool
    {
        return $this->msTenantId !== '' && $this->clientId !== '' && trim($this->clientSecret) !== '';
    }

    public function acquireAccessToken(): ?string
    {
        if (!$this->isConfigured()) {
            return null;
        }

        $cached = GraphTokenCache::get($this->cacheKey);
        if ($cached !== null) {
            return $cached;
        }

        $url = 'https://login.microsoftonline.com/' . rawurlencode($this->msTenantId) . '/oauth2/v2.0/token';
        $body = http_build_query([
            'client_id' => $this->clientId,
            'client_secret' => $this->clientSecret,
            'scope' => self::SCOPE,
            'grant_type' => 'client_credentials',
        ]);

        $result = $this->transport->send('POST', $url, ['Content-Type: application/x-www-form-urlencoded'], $body, self::TOKEN_TIMEOUT_SECONDS);

        if ($result === null) {
            $this->logEvent('graph.authentication.failed', ['reason' => 'network_error']);

            return null;
        }

        $code = $result['code'];
        $decoded = $result['body'] !== null ? json_decode($result['body'], true) : null;

        if ($code < 200 || $code >= 300 || !is_array($decoded) || empty($decoded['access_token'])) {
            $errorCode = is_array($decoded) && isset($decoded['error']) ? (string)$decoded['error'] : null;
            $this->logEvent('graph.authentication.failed', [
                'http_status' => $code,
                'graph_error_code' => $errorCode,
            ]);

            return null;
        }

        $accessToken = (string)$decoded['access_token'];
        $expiresIn = isset($decoded['expires_in']) ? (int)$decoded['expires_in'] : 3600;
        $expiresAt = time() + max(60, $expiresIn);

        GraphTokenCache::set($this->cacheKey, $accessToken, $expiresAt);
        $this->logEvent('graph.authentication.success', ['expires_in' => $expiresIn]);

        return $accessToken;
    }

    public function request(string $method, string $path, ?array $body = null): array
    {
        $token = $this->acquireAccessToken();
        if ($token === null) {
            throw new ProviderException('msteams', strtolower($method), null, 'Unable to authenticate with Microsoft Graph. Please verify the configured tenant ID, client ID and client secret.');
        }

        $url = self::GRAPH_BASE . $path;
        $payload = $body !== null ? json_encode($body) : null;

        $attempt = 0;
        while (true) {
            $result = $this->transport->send($method, $url, [
                'Authorization: Bearer ' . $token,
                'Content-Type: application/json',
            ], $payload, self::REQUEST_TIMEOUT_SECONDS);

            if ($result === null) {
                if ($attempt >= self::MAX_RETRIES) {
                    throw new ProviderException('msteams', strtolower($method), null, 'Network error while contacting Microsoft Graph.');
                }
                $attempt++;
                $this->wait(min(2 ** $attempt, self::MAX_RETRY_WAIT_SECONDS));
                continue;
            }

            $code = $result['code'];

            if (($code === 429 || $code >= 500) && $attempt < self::MAX_RETRIES) {
                $attempt++;
                $retryAfter = self::parseRetryAfter($result['headers']);
                $wait = $retryAfter !== null ? min($retryAfter, self::MAX_RETRY_WAIT_SECONDS) : min(2 ** $attempt, self::MAX_RETRY_WAIT_SECONDS);
                if ($code === 429) {
                    $this->logEvent('teams.rate_limit', ['retry_after' => $retryAfter, 'attempt' => $attempt]);
                }
                $this->wait($wait);
                continue;
            }

            $decoded = $result['body'] !== null ? json_decode($result['body'], true) : null;

            return [
                'code' => $code,
                'body' => is_array($decoded) ? $decoded : null,
            ];
        }
    }

    public function get(string $path): array
    {
        return $this->request('GET', $path);
    }

    public function post(string $path, array $body): array
    {
        return $this->request('POST', $path, $body);
    }

    public function patch(string $path, array $body): array
    {
        return $this->request('PATCH', $path, $body);
    }

    public function delete(string $path): array
    {
        return $this->request('DELETE', $path);
    }

    protected function wait(int $seconds): void
    {
        if ($seconds > 0) {
            sleep($seconds);
        }
    }

    public static function parseRetryAfter(array $headers): ?int
    {
        $value = $headers['retry-after'] ?? null;
        if ($value === null) {
            return null;
        }

        $value = trim($value);
        if ($value === '') {
            return null;
        }

        if (ctype_digit($value)) {
            return (int)$value;
        }

        $timestamp = strtotime($value);
        if ($timestamp === false) {
            return null;
        }

        return max(0, $timestamp - time());
    }

    private function logEvent(string $event, array $context = []): void
    {
        \ApplicationLogger::logError('Tangerinelive: ' . $event, array_merge([
            'component' => 'tangerinelive',
            'event' => $event,
        ], $context));
    }
}
