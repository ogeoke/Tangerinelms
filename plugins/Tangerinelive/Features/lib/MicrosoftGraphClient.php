<?php
declare(strict_types=1);

namespace Plugin\Tangerinelive\Features\Lib;

defined('IN_FORMA') or exit('Direct access is forbidden.');

/**
 * Small Microsoft Graph HTTP client: OAuth2 client-credentials authentication
 * plus a GET/POST/PATCH/DELETE request() helper with bounded retries. This is
 * deliberately NOT the official microsoft-graph SDK — that pulls in a large
 * dependency tree for a handful of endpoints this plugin actually calls, and
 * this client follows the exact same cURL-based approach ZoomProvider already
 * uses (see httpRequestWithCode() there), consistent with the rest of the
 * plugin's provider architecture.
 *
 * Auth: OAuth2 client-credentials grant against
 * https://login.microsoftonline.com/{tenant}/oauth2/v2.0/token with
 * scope=https://graph.microsoft.com/.default (verified against Microsoft's
 * current Graph documentation — see the Phase 2 final report for sources).
 *
 * TeamsProvider owns interpreting Graph responses into TangerineLive's
 * meeting shape; this class only knows how to authenticate and move bytes.
 */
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

    /**
     * $transport defaults to CurlGraphHttpTransport (the real network
     * implementation) so every production call site is unaffected; pass a
     * fake implementing GraphHttpTransport in tests to get deterministic
     * Graph responses without a live network call (Phase 2.1 §12/§13).
     */
    public function __construct(string $msTenantId, string $clientId, string $clientSecret, ?GraphHttpTransport $transport = null)
    {
        $this->msTenantId = trim($msTenantId);
        $this->clientId = trim($clientId);
        $this->clientSecret = $clientSecret;
        $this->cacheKey = self::buildCacheKey($this->msTenantId, $this->clientId);
        $this->transport = $transport ?? new CurlGraphHttpTransport();
    }

    /**
     * The GraphTokenCache key for a given (tenant, client) identity. Public
     * so callers that need to invalidate a cached token without building a
     * full client — e.g. the admin model, after saving new Teams
     * credentials (Phase 2.1 §6) — can compute the same key.
     *
     * Deliberately excludes the client secret: a cached token is scoped to
     * "this app acting in this tenant" (tenant + client id), not to which
     * secret was used to obtain it — the secret only proves who's asking at
     * *acquisition* time. Whoever saves new credentials must explicitly
     * forget this key so a just-rotated secret doesn't silently keep using
     * an old, still-valid token obtained under the previous secret.
     */
    public static function buildCacheKey(string $msTenantId, string $clientId): string
    {
        return hash('sha256', 'msteams:' . trim($msTenantId) . ':' . trim($clientId));
    }

    public function isConfigured(): bool
    {
        return $this->msTenantId !== '' && $this->clientId !== '' && trim($this->clientSecret) !== '';
    }

    /**
     * Returns a valid access token, from cache when possible. Returns null
     * (rather than throwing) on any authentication failure so callers can
     * decide how to surface it — request() below turns a null token into a
     * ProviderException.
     */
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
            // Graph/AAD token errors carry a non-secret machine-readable "error" code
            // (e.g. invalid_client, unauthorized_client) — safe to log; never log the
            // request body (contains the client secret) or the raw response.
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

    /**
     * Performs a Graph API call. $path is relative to the v1.0 base
     * (e.g. "/users/{id}/onlineMeetings"). Returns ['code' => int, 'body' =>
     * array|null] on any HTTP response (including 4xx/5xx — callers decide
     * what's fatal). Throws ProviderException only for conditions the caller
     * cannot recover from by inspecting the response: no token, or a
     * network-level failure after retries are exhausted.
     */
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

            // 429 / 5xx are transient — retry (bounded) respecting Retry-After.
            // 400/401/403/404 are not retried: they won't succeed on retry and
            // retrying 401 risks hammering Graph with a bad token.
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

    /** Extracted for testability — bounded sleep, capped by MAX_RETRY_WAIT_SECONDS callers. */
    protected function wait(int $seconds): void
    {
        if ($seconds > 0) {
            sleep($seconds);
        }
    }

    /**
     * Parses a Retry-After header value, which per RFC 7231/9110 may be
     * either an integer number of seconds or an HTTP-date. Returns null if
     * absent or unparseable.
     */
    /** Public/static so this can be unit-tested directly without a live HTTP call. */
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

    /**
     * Logs a sanitized event via the standard ApplicationLogger. NEVER pass
     * client secrets, access tokens, Authorization headers, or complete Graph
     * responses here — only status codes and non-secret Graph error codes.
     */
    private function logEvent(string $event, array $context = []): void
    {
        \ApplicationLogger::logError('Tangerinelive: ' . $event, array_merge([
            'component' => 'tangerinelive',
            'event' => $event,
        ], $context));
    }
}
