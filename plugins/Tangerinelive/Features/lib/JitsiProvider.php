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

        $domain = rtrim((string)\FormaLms\lib\Get::sett('tangerinelive_jitsimeet_domain'), '/');
        $appId = trim((string)\FormaLms\lib\Get::sett('tangerinelive_jitsimeet_app_id', ''));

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

        $domain = rtrim((string)\FormaLms\lib\Get::sett('tangerinelive_jitsimeet_domain'), '/');
        $appId = trim((string)\FormaLms\lib\Get::sett('tangerinelive_jitsimeet_app_id', ''));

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

