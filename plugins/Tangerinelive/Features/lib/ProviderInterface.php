<?php
declare(strict_types=1);

namespace Plugin\Tangerinelive\Features\Lib;

interface ProviderInterface
{
    public function createMeeting(array $data): array;

    public function updateMeeting(string $providerMeetingId, array $data): array;

    public function deleteMeeting(string $providerMeetingId): bool;

    public function getAttendance(string $providerMeetingId): array;
}

