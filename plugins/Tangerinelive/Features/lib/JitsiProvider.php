<?php
declare(strict_types=1);

namespace Plugin\Tangerinelive\Features\Lib;

final class JitsiProvider implements ProviderInterface
{
    public function createMeeting(array $data): array
    {
        $title = trim((string) ($data['title'] ?? 'Meeting'));
        $providerMeetingId = $this->buildMeetingId($title);
        $providerUuid = $this->generateUuid();
        $password = $this->generatePassword();

        $domain = rtrim((string)\Tangerine365\lib\Get::sett('tangerinelive_jitsimeet_domain'), '/');
        $appId = trim((string)\Tangerine365\lib\Get::sett('tangerinelive_jitsimeet_app_id', ''));

        $isJaas = str_contains($domain, '8x8.vc');

        if ($isJaas) {
            $joinUrl = $domain . '/' . rawurlencode($appId) . '/' . rawurlencode($providerMeetingId);
        } else {
            $joinUrl = $domain . '/' . rawurlencode($providerMeetingId);
        }

        return $this->response($providerMeetingId, $providerUuid, $joinUrl, $password, $data, 'create');
    }

    public function updateMeeting(string $providerMeetingId, array $data): array
    {
        $providerMeetingId = trim($providerMeetingId);
        if ($providerMeetingId === '') {
            $providerMeetingId = $this->buildMeetingId((string) ($data['title'] ?? 'Meeting'));
        }

        $providerUuid = trim((string) ($data['provider_uuid'] ?? '')) ?: $this->generateUuid();
        $password = trim((string) ($data['meeting_password'] ?? $data['password'] ?? '')) ?: $this->generatePassword();

        $domain = rtrim((string)\Tangerine365\lib\Get::sett('tangerinelive_jitsimeet_domain'), '/');
        $appId = trim((string)\Tangerine365\lib\Get::sett('tangerinelive_jitsimeet_app_id', ''));

        $isJaas = str_contains($domain, '8x8.vc');

        if ($isJaas) {
            $joinUrl = $domain . '/' . rawurlencode($appId) . '/' . rawurlencode($providerMeetingId);
        } else {
            $joinUrl = $domain . '/' . rawurlencode($providerMeetingId);
        }

        return $this->response($providerMeetingId, $providerUuid, $joinUrl, $password, $data, 'update');
    }

    public function deleteMeeting(string $providerMeetingId): bool
    {
        return trim($providerMeetingId) !== '';
    }

    public function getAttendance(string $providerMeetingId): array
    {
        return [];
    }

    public function testConnection(?string $domainOverride = null): array
    {
        $domain = $domainOverride !== null
            ? rtrim($domainOverride, '/')
            : rtrim((string)\Tangerine365\lib\Get::sett('tangerinelive_jitsimeet_domain', ''), '/');
        if ($domain === '') {
            $domain = 'meet.jit.si';
        }
        $domain = preg_replace('#^https?://#i', '', $domain);
        $domain = trim((string)$domain, '/');

        if ($domain === '' || strpos($domain, ' ') !== false) {
            return ['status' => 'configuration_missing', 'message' => 'The configured Jitsi domain is not a valid hostname.'];
        }

        $code = $this->probeHttps($domain);
        if ($code === null) {
            return ['status' => 'error', 'message' => 'Could not reach "' . $domain . '". Verify the domain is correct and reachable from this server.'];
        }

        if ($code >= 200 && $code < 500) {
            return ['status' => 'connected', 'message' => 'Successfully reached "' . $domain . '" over HTTPS.'];
        }

        return ['status' => 'error', 'message' => '"' . $domain . '" responded with an unexpected server error (HTTP ' . $code . ').'];
    }

    private function probeHttps(string $domain): ?int
    {
        $code = $this->curlHead('https://' . $domain . '/');
        if ($code !== null && $code > 0) {
            return $code;
        }

        return $this->curlGet('https://' . $domain . '/');
    }

    private function curlHead(string $url): ?int
    {
        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, $url);
        curl_setopt($ch, CURLOPT_NOBODY, true);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_TIMEOUT, 6);
        curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
        curl_setopt($ch, CURLOPT_MAXREDIRS, 3);
        curl_exec($ch);
        $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        return $httpCode > 0 ? $httpCode : null;
    }

    private function curlGet(string $url): ?int
    {
        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, $url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_TIMEOUT, 6);
        curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
        curl_setopt($ch, CURLOPT_MAXREDIRS, 3);
        curl_exec($ch);
        $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        return $httpCode > 0 ? $httpCode : null;
    }

    private function response(string $providerMeetingId, string $providerUuid, string $joinUrl, string $password, array $data, string $action): array
    {
        return [
            'provider_meeting_id' => $providerMeetingId,
            'provider_uuid' => $providerUuid,
            'join_url' => $joinUrl,
            'password' => $password,
            'payload' => [
                'provider' => 'jitsimeet',
                'action' => $action,
                'meeting_id' => $providerMeetingId,
                'uuid' => $providerUuid,
                'join_url' => $joinUrl,
                'password' => $password,
                'request' => $data,
            ],
        ];
    }

    private function buildMeetingId(string $title): string
    {
        $slug = strtolower(trim($title));
        $slug = preg_replace('/[^a-z0-9]+/i', '-', $slug) ?: 'meeting';
        $slug = trim($slug, '-');

        try {
            $suffix = substr(bin2hex(random_bytes(4)), 0, 8);
        } catch (\Throwable $e) {
            $suffix = substr(uniqid('', true), -8);
        }

        return $slug . '-' . $suffix;
    }

    private function generateUuid(): string
    {
        try {
            $bytes = random_bytes(16);
        } catch (\Throwable $e) {
            return uniqid('jitsi-', true);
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

