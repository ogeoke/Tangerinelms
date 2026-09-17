<?php
declare(strict_types=1);

namespace Plugin\Tangerinelive\Features\Lib;

final class TeamsProvider implements ProviderInterface
{
    /**
     * Microsoft Teams integration is not implemented yet: there is no real call to the
     * Microsoft Graph API here. Previously this method fabricated a fake join URL and IDs,
     * which would silently create a non-functional "Teams meeting" that users could never
     * actually join. Until real Graph integration is built (see Phase 2/3), refuse to create
     * Teams meetings rather than returning fabricated data.
     */
    public function createMeeting(array $data): array
    {
        throw new ProviderException('msteams', 'create', null, 'Microsoft Teams meetings are not available yet. Please choose a different provider.');
    }

    public function updateMeeting(string $providerMeetingId, array $data): array
    {
        throw new ProviderException('msteams', 'update', null, 'Microsoft Teams meetings are not available yet. Please choose a different provider.');
    }

    public function deleteMeeting(string $providerMeetingId): bool
    {
        return trim($providerMeetingId) !== '';
    }

    public function getAttendance(string $providerMeetingId): array
    {
        return [];
    }
}

