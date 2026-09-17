<?php
declare(strict_types=1);

namespace Plugin\Tangerinelive\Features\Lib;

final class ZoomProvider implements ProviderInterface
{
    /** @var null|string */
    private $accessToken = null;

    /** @var int Unix timestamp */
    private $accessTokenExpiresAt = 0;

    /**
     * Resolved provider config (see ProviderConfigResolver). Empty by default
     * so `new ZoomProvider()` with no arguments still behaves safely (reads
     * as "not configured") rather than fataling — ProviderFactory::make()
     * always passes a resolved config in normal operation.
     *
     * @var array<string, mixed>
     */
    private $config;

    public function __construct(array $config = [])
    {
        $this->config = $config;
    }

     public function createMeeting(array $data): array
    {
        // Zoom must be explicitly configured; no stub fallback
        if (!$this->isZoomConfigured()) {
            throw new ProviderException('zoom', 'create', null, 'Zoom is not configured. Please set the Account ID, Client ID and Client Secret in Tangerine Live settings.');
        }

        $token = $this->getAccessToken();
        if (empty($token)) {
            throw new ProviderException('zoom', 'create', null, 'Unable to authenticate with Zoom. Please verify the configured Server-to-Server OAuth credentials.');
        }

        // Prepare Zoom API payload
        $topic = trim((string)($data['title'] ?? 'Meeting')) ?: 'Meeting';
        $duration = isset($data['scheduled_duration_minutes']) ? (int)$data['scheduled_duration_minutes'] : 0;
        $startTime = '';
        if (!empty($data['start_time'])) {
            try {
                $dt = new \DateTime($data['start_time'], new \DateTimeZone('UTC'));
                $startTime = $dt->format('Y-m-d\TH:i:s\Z');
            } catch (\Throwable $e) {
                $startTime = '';
            }
        }

        $payload = [
            'topic' => $topic,
            'type' => !empty($startTime) ? 2 : 1, // scheduled if start_time provided
            'start_time' => $startTime ?: null,
            'duration' => $duration > 0 ? $duration : null,
            'timezone' => 'UTC',
            'password' => trim((string)($data['meeting_password'] ?? '')) ?: null,
            'settings' => [
                'join_before_host' => false,
                'mute_upon_entry' => true,
            ],
        ];

        $userId = $this->getZoomUserId();
        $url = 'https://api.zoom.us/v2/users/' . rawurlencode($userId) . '/meetings';

        $result = $this->httpRequestWithCode('POST', $url, [
            'Authorization: Bearer ' . $token,
            'Content-Type: application/json',
        ], json_encode($payload));

        if ($result === null) {
            throw new ProviderException('zoom', 'create', null, 'Zoom meeting creation failed: network error while contacting Zoom.');
        }

        $httpCode = (int)$result['code'];
        if ($httpCode < 200 || $httpCode >= 300 || $result['body'] === null) {
            throw new ProviderException('zoom', 'create', $httpCode, 'Zoom meeting creation failed with HTTP status ' . $httpCode . '.');
        }

        $decoded = json_decode($result['body'], true);
        if (!is_array($decoded) || empty($decoded['id'])) {
            throw new ProviderException('zoom', 'create', $httpCode, 'Zoom meeting creation returned an unexpected response.');
        }

        $providerMeetingId = (string)($decoded['id']);
        $providerUuid = (string)($decoded['uuid'] ?? '');
        $joinUrl = (string)($decoded['join_url'] ?? ($decoded['start_url'] ?? ''));
        $password = (string)($decoded['password'] ?? ($payload['password'] ?? ''));

        return [
            'provider_meeting_id' => $providerMeetingId,
            'provider_uuid' => $providerUuid,
            'join_url' => $joinUrl,
            'password' => $password,
            'payload' => [
                'provider' => 'zoom',
                'action' => 'create',
                'request' => $payload,
                'response' => $decoded,
            ],
        ];
    }

    public function updateMeeting(string $providerMeetingId, array $data): array
    {
        if (!$this->isZoomConfigured()) {
            throw new ProviderException('zoom', 'update', null, 'Zoom is not configured. Please set the Account ID, Client ID and Client Secret in Tangerine Live settings.');
        }

        $providerMeetingId = trim($providerMeetingId);
        if ($providerMeetingId === '') {
            return $this->createMeeting($data);
        }

        // Zoom returns numeric meeting IDs; if we don't have a numeric id, fallback
        if (!ctype_digit($providerMeetingId)) {
            throw new ProviderException('zoom', 'update', null, 'Unable to update Zoom meeting: unexpected meeting id format.');
        }

        $token = $this->getAccessToken();
        if (empty($token)) {
            throw new ProviderException('zoom', 'update', null, 'Unable to authenticate with Zoom. Please verify the configured Server-to-Server OAuth credentials.');
        }

        $payload = [];
        if (isset($data['title'])) {
            $payload['topic'] = $data['title'];
        }
        if (!empty($data['start_time'])) {
            try {
                $dt = new \DateTime($data['start_time'], new \DateTimeZone('UTC'));
                $payload['start_time'] = $dt->format('Y-m-d\TH:i:s\Z');
                $payload['type'] = 2;
            } catch (\Throwable $e) {
                // ignore
            }
        }
        if (isset($data['scheduled_duration_minutes'])) {
            $payload['duration'] = (int)$data['scheduled_duration_minutes'];
        }
        if (isset($data['meeting_password'])) {
            $payload['password'] = $data['meeting_password'];
        }

        $url = 'https://api.zoom.us/v2/meetings/' . rawurlencode($providerMeetingId);
        $patchResult = $this->httpRequestWithCode('PATCH', $url, [
            'Authorization: Bearer ' . $token,
            'Content-Type: application/json',
        ], json_encode($payload));

        if ($patchResult === null) {
            throw new ProviderException('zoom', 'update', null, 'Zoom meeting update failed: network error while contacting Zoom.');
        }
        $patchCode = (int)$patchResult['code'];
        if ($patchCode < 200 || $patchCode >= 300) {
            throw new ProviderException('zoom', 'update', $patchCode, 'Zoom meeting update failed with HTTP status ' . $patchCode . '.');
        }

        // Fetch updated meeting
        $getResult = $this->httpRequestWithCode('GET', $url, [
            'Authorization: Bearer ' . $token,
            'Content-Type: application/json',
        ]);

        if ($getResult === null) {
            throw new ProviderException('zoom', 'update', null, 'Zoom meeting was updated but the updated details could not be retrieved (network error).');
        }
        $getCode = (int)$getResult['code'];
        if ($getCode < 200 || $getCode >= 300 || $getResult['body'] === null) {
            throw new ProviderException('zoom', 'update', $getCode, 'Zoom meeting was updated but the updated details could not be retrieved (HTTP ' . $getCode . ').');
        }

        $decoded = json_decode($getResult['body'], true);
        if (!is_array($decoded) || empty($decoded['id'])) {
            throw new ProviderException('zoom', 'update', $getCode, 'Zoom meeting update returned an unexpected response.');
        }

        return [
            'provider_meeting_id' => (string)$decoded['id'],
            'provider_uuid' => (string)($decoded['uuid'] ?? ''),
            'join_url' => (string)($decoded['join_url'] ?? ($decoded['start_url'] ?? '')),
            'password' => (string)($decoded['password'] ?? ''),
            'payload' => [
                'provider' => 'zoom',
                'action' => 'update',
                'request' => $payload,
                'response' => $decoded,
            ],
        ];
    }

    public function deleteMeeting(string $providerMeetingId): bool
    {
        if (!$this->isZoomConfigured()) {
            return false;
        }

        $providerMeetingId = trim($providerMeetingId);
        if ($providerMeetingId === '' || !ctype_digit($providerMeetingId)) {
            return false;
        }

        $token = $this->getAccessToken();
        if (empty($token)) {
            return false;
        }

        $url = 'https://api.zoom.us/v2/meetings/' . rawurlencode($providerMeetingId);
        // Use a request helper that returns HTTP status so we can treat 404 (not found)
        // as a successful delete (meeting already removed on provider side).
        $resp = $this->httpRequestWithCode('DELETE', $url, [
            'Authorization: Bearer ' . $token,
        ]);

        if ($resp === null) {
            // network / curl error
            return false;
        }

        $code = isset($resp['code']) ? (int)$resp['code'] : 0;

        // If meeting does not exist on Zoom anymore, allow local deletion
        if ($code === 404) {
            return true;
        }

        // Success codes (200-299) -> deletion succeeded
        return $code >= 200 && $code < 300;
    }

    public function getAttendance(string $providerMeetingId): array
    {
        // Implementing participant reports is out of scope for now — keep stub
        return [];
    }

    /**
     * "Test Connection" for the admin settings UI (Phase 2 §12). Not part of
     * ProviderInterface — deliberately a plain public method both
     * ZoomProvider and TeamsProvider implement with the same result shape
     * (['status' => ..., 'message' => ...]) so the admin controller can call
     * either uniformly without a shared interface change.
     *
     * Tests the config this instance was constructed with (the admin form's
     * current, possibly-unsaved values), not whatever is currently persisted.
     */
    /**
     * Status vocabulary matches TeamsProvider::testConnection() (Phase 2.1
     * §5), so the admin UI can render both uniformly: connected,
     * authentication_failed, configuration_missing, rate_limited,
     * graph_unavailable (network/5xx — kept for symmetry even though Zoom
     * isn't "Graph"), error (generic fallback).
     */
    public function testConnection(): array
    {
        if (!$this->isZoomConfigured()) {
            return ['status' => 'configuration_missing', 'message' => 'Zoom is not enabled, or the Account ID, Client ID and Client Secret are not all set.'];
        }

        $token = $this->getAccessToken();
        if (empty($token)) {
            return ['status' => 'authentication_failed', 'message' => 'Authentication with Zoom failed. Verify the Account ID, Client ID and Client Secret.'];
        }

        $result = $this->httpRequestWithCode('GET', 'https://api.zoom.us/v2/users/me', [
            'Authorization: Bearer ' . $token,
        ]);

        if ($result === null) {
            return ['status' => 'graph_unavailable', 'message' => 'Network error while contacting Zoom.'];
        }

        $code = (int)$result['code'];
        if ($code >= 200 && $code < 300) {
            return ['status' => 'connected', 'message' => 'Connected to Zoom successfully.'];
        }
        if ($code === 401) {
            return ['status' => 'authentication_failed', 'message' => 'Zoom rejected the credentials (401 Unauthorized).'];
        }
        if ($code === 403) {
            return ['status' => 'application_access_policy_missing_or_insufficient_permissions', 'message' => 'Zoom denied this request (403 Forbidden). Check the Server-to-Server OAuth app\'s scopes.'];
        }
        if ($code === 429) {
            return ['status' => 'rate_limited', 'message' => 'Zoom rate limit exceeded. Please try again shortly.'];
        }
        if ($code >= 500) {
            return ['status' => 'graph_unavailable', 'message' => 'Zoom is currently unavailable. Please try again shortly.'];
        }

        return ['status' => 'error', 'message' => 'Zoom returned an unexpected response (HTTP ' . $code . ').'];
    }

    private function isZoomConfigured(): bool
    {
        $clientId = trim((string)($this->config['client_id'] ?? ''));
        $clientSecret = trim((string)($this->config['client_secret'] ?? ''));

        return !empty($this->config['enabled']) && $clientId !== '' && $clientSecret !== '';
    }

    private function getZoomUserId(): string
    {
        return 'me';
    }

    /**
     * Retrieve OAuth token using Zoom Server-to-Server OAuth (account_credentials grant) if possible.
     * Returns access token string or null on failure.
     */
    private function getAccessToken(): ?string
    {
        // Simple in-memory cache for this request
        if (!empty($this->accessToken) && time() < $this->accessTokenExpiresAt - 30) {
            return $this->accessToken;
        }

        $clientId = trim((string)($this->config['client_id'] ?? ''));
        $clientSecret = trim((string)($this->config['client_secret'] ?? ''));
        $accountId = trim((string)($this->config['account_id'] ?? ''));

        if ($clientId === '' || $clientSecret === '') {
            return null;
        }

        $url = 'https://zoom.us/oauth/token?grant_type=account_credentials';
        if ($accountId !== '') {
            $url .= '&account_id=' . rawurlencode($accountId);
        }

        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, $url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_USERPWD, $clientId . ':' . $clientSecret);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, '');
        curl_setopt($ch, CURLOPT_HTTPHEADER, [
            'Accept: application/json',
        ]);
        curl_setopt($ch, CURLOPT_TIMEOUT, 10);
        $resp = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($resp === false || $httpCode < 200 || $httpCode >= 300) {
            return null;
        }

        $decoded = json_decode($resp, true);
        if (!is_array($decoded) || empty($decoded['access_token'])) {
            return null;
        }

        $this->accessToken = (string)$decoded['access_token'];
        $expiresIn = isset($decoded['expires_in']) ? (int)$decoded['expires_in'] : 3600;
        $this->accessTokenExpiresAt = time() + max(60, $expiresIn);

        return $this->accessToken;
    }

    /**
     * HTTP helper using cURL that returns both response body and HTTP code so
     * callers can distinguish 404 (not found) from other error codes.
     * Returns array: ['body' => string|null, 'code' => int] or null on catastrophic failure.
     */
    private function httpRequestWithCode(string $method, string $url, array $headers = [], $body = null): ?array
    {
        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, $url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_CUSTOMREQUEST, strtoupper($method));
        if (!empty($headers)) {
            curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
        }
        if ($body !== null) {
            curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
        }

        curl_setopt($ch, CURLOPT_TIMEOUT, 30);

        $resp = curl_exec($ch);

        $curlError = curl_error($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        // If curl_exec returned false and no HTTP code available, treat as failure
        if ($resp === false && ($httpCode === 0 || $httpCode === null)) {
            return null;
        }

        return [
            'body' => $resp === false ? null : $resp,
            'code' => (int)$httpCode,
        ];
    }

    private function response(string $providerMeetingId, string $providerUuid, string $joinUrl, string $password, array $data, string $action): array
    {
        return [
            'provider_meeting_id' => $providerMeetingId,
            'provider_uuid' => $providerUuid,
            'join_url' => $joinUrl,
            'password' => $password,
            'payload' => [
                'provider' => 'zoom',
                'action' => $action,
                'meeting_id' => $providerMeetingId,
                'uuid' => $providerUuid,
                'join_url' => $joinUrl,
                'password' => $password,
                'request' => $data,
            ],
        ];
    }

    private function buildMeetingId(): string
    {
        try {
            return 'zoom-' . substr(bin2hex(random_bytes(6)), 0, 12);
        } catch (\Throwable $e) {
            return 'zoom-' . uniqid('', true);
        }
    }

    private function generateUuid(): string
    {
        try {
            $bytes = random_bytes(16);
        } catch (\Throwable $e) {
            return uniqid('zoom-', true);
        }

        $bytes[6] = chr((ord($bytes[6]) & 0x0f) | 0x40);
        $bytes[8] = chr((ord($bytes[8]) & 0x3f) | 0x80);

        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($bytes), 4));
    }

    private function generatePassword(int $length = 10): string
    {
        $alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnopqrstuvwxyz23456789';
        $max = strlen($alphabet) - 1;
        $password = '';

        for ($i = 0; $i < $length; $i++) {
            try {
                $password .= $alphabet[random_int(0, $max)];
            } catch (\Throwable $e) {
                $password .= $alphabet[$i % ($max + 1)];
            }
        }

        return $password;
    }
}

