<?php
declare(strict_types=1);

namespace Plugin\Tangerinelive\Features\Lib;

final class TeamsProvider implements ProviderInterface
{
    public function createMeeting(array $data): array
    {
        $providerMeetingId = $this->buildMeetingId();
        $providerUuid = $this->generateUuid();
        $password = $this->generatePassword();
        $joinUrl = 'https://teams.microsoft.com/l/meetup-join/' . rawurlencode($providerMeetingId);

        return $this->response($providerMeetingId, $providerUuid, $joinUrl, $password, $data, 'create');
    }

    public function updateMeeting(string $providerMeetingId, array $data): array
    {
        $providerMeetingId = trim($providerMeetingId) ?: $this->buildMeetingId();
        $providerUuid = trim((string) ($data['provider_uuid'] ?? '')) ?: $this->generateUuid();
        $password = trim((string) ($data['meeting_password'] ?? $data['password'] ?? '')) ?: $this->generatePassword();
        $joinUrl = trim((string) ($data['join_url'] ?? '')) ?: 'https://teams.microsoft.com/l/meetup-join/' . rawurlencode($providerMeetingId);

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
                'provider' => 'msteams',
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
            return 'teams-' . substr(bin2hex(random_bytes(6)), 0, 12);
        } catch (\Throwable $e) {
            return 'teams-' . uniqid('', true);
        }
    }

    private function generateUuid(): string
    {
        try {
            $bytes = random_bytes(16);
        } catch (\Throwable $e) {
            return uniqid('teams-', true);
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

