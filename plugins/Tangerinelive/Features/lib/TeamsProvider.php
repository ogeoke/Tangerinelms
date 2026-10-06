<?php
declare(strict_types=1);

namespace Plugin\Tangerinelive\Features\Lib;

defined('IN_TANGERINE365') or exit('Direct access is forbidden.');

final class TeamsProvider implements ProviderInterface
{
    /** @var array<string, mixed> */
    private array $config;

    /** @var ?GraphHttpTransport */
    private $transport;

    public function __construct(array $config = [], ?GraphHttpTransport $transport = null)
    {
        $this->config = $config;
        $this->transport = $transport;
    }

    /** Single place every MicrosoftGraphClient this provider uses gets built, so the injected transport (if any) always flows through. */
    private function buildClient(): MicrosoftGraphClient
    {
        return new MicrosoftGraphClient(
            (string)($this->config['ms_tenant_id'] ?? ''),
            (string)($this->config['client_id'] ?? ''),
            (string)($this->config['client_secret'] ?? ''),
            $this->transport
        );
    }

    public static function isRealMeetingId(string $providerMeetingId): bool
    {
        $providerMeetingId = trim($providerMeetingId);
        if ($providerMeetingId === '' || strpos($providerMeetingId, '::') === false) {
            return false;
        }

        [$organizer, $graphMeetingId] = explode('::', $providerMeetingId, 2);

        return trim($organizer) !== '' && trim($graphMeetingId) !== '';
    }

    public function createMeeting(array $data): array
    {
        $client = $this->requireConfiguredClient('create');

        $organizer = OrganizerResolver::resolve($client, $this->config, (int)($data['creator_id'] ?? 0));

        $subject = trim((string)($data['title'] ?? 'Meeting')) ?: 'Meeting';
        $startDateTime = $this->toGraphDateTime($data['start_time'] ?? '');
        $endDateTime = $this->toGraphDateTime($data['end_time'] ?? '');

        if ($startDateTime === null || $endDateTime === null) {
            throw new ProviderException('msteams', 'create', null, 'Unable to create Microsoft Teams meeting: both a start time and an end time are required.');
        }

        $payload = [
            'subject' => $subject,
            'startDateTime' => $startDateTime,
            'endDateTime' => $endDateTime,
        ];

        $result = $client->post('/users/' . rawurlencode($organizer) . '/onlineMeetings', $payload);
        $this->assertSuccess($result, 'create', 201);

        return $this->mapOnlineMeetingResponse($result['body'], $organizer, 'create', $payload);
    }

    public function updateMeeting(string $providerMeetingId, array $data): array
    {
        $parsed = $this->parseCompositeId($providerMeetingId);
        if ($parsed === null) {
            throw new ProviderException(
                'msteams',
                'update',
                null,
                'This meeting was created before Microsoft Teams integration was enabled and has no real Microsoft Teams meeting behind it, so it cannot be updated. Delete it and create a new Microsoft Teams meeting instead.'
            );
        }

        [$organizer, $graphMeetingId] = $parsed;
        $client = $this->requireConfiguredClient('update');

        $payload = [];
        if (isset($data['title'])) {
            $payload['subject'] = (string)$data['title'];
        }
        if (!empty($data['start_time']) && !empty($data['end_time'])) {
            $startDateTime = $this->toGraphDateTime($data['start_time']);
            $endDateTime = $this->toGraphDateTime($data['end_time']);
            if ($startDateTime !== null && $endDateTime !== null) {
                $payload['startDateTime'] = $startDateTime;
                $payload['endDateTime'] = $endDateTime;
            }
        }

        $result = $client->patch('/users/' . rawurlencode($organizer) . '/onlineMeetings/' . rawurlencode($graphMeetingId), $payload);
        $this->assertSuccess($result, 'update', 200);

        return $this->mapOnlineMeetingResponse($result['body'], $organizer, 'update', $payload);
    }

    public function deleteMeeting(string $providerMeetingId): bool
    {
        $parsed = $this->parseCompositeId($providerMeetingId);
        if ($parsed === null) {
            return trim($providerMeetingId) !== '';
        }

        [$organizer, $graphMeetingId] = $parsed;

        if (!$this->isConfigured()) {
            return false;
        }

        $client = $this->buildClient();

        try {
            $result = $client->delete('/users/' . rawurlencode($organizer) . '/onlineMeetings/' . rawurlencode($graphMeetingId));
        } catch (ProviderException $e) {
            \ApplicationLogger::logError('Tangerinelive: Teams meeting delete failed.', [
                'component' => 'tangerinelive',
                'event' => 'teams.meeting.delete.failed',
                'http_status' => $e->getHttpStatus(),
            ]);

            return false;
        }

        $code = $result['code'];

        if ($code === 204 || $code === 404) {
            \ApplicationLogger::logError('Tangerinelive: Teams meeting delete succeeded.', [
                'component' => 'tangerinelive',
                'event' => 'teams.meeting.delete.success',
                'http_status' => $code,
            ]);

            return true;
        }

        \ApplicationLogger::logError('Tangerinelive: Teams meeting delete failed.', [
            'component' => 'tangerinelive',
            'event' => 'teams.meeting.delete.failed',
            'http_status' => $code,
            'graph_error_code' => $this->extractGraphErrorCode($result['body']),
        ]);

        return false;
    }

    public function getAttendance(string $providerMeetingId): array
    {
        $parsed = $this->parseCompositeId($providerMeetingId);
        if ($parsed === null || !$this->isConfigured()) {
            return [];
        }

        [$organizer, $graphMeetingId] = $parsed;

        $client = $this->buildClient();

        try {
            $result = $client->get('/users/' . rawurlencode($organizer) . '/onlineMeetings/' . rawurlencode($graphMeetingId) . '/attendanceReports');
        } catch (ProviderException $e) {
            return [];
        }

        if ($result['code'] !== 200 || empty($result['body']['value']) || !is_array($result['body']['value'])) {
            return [];
        }

        $reports = [];
        foreach ($result['body']['value'] as $report) {
            if (!is_array($report)) {
                continue;
            }
            $reports[] = [
                'report_id' => (string)($report['id'] ?? ''),
                'total_participant_count' => (int)($report['totalParticipantCount'] ?? 0),
                'meeting_start_datetime' => (string)($report['meetingStartDateTime'] ?? ''),
                'meeting_end_datetime' => (string)($report['meetingEndDateTime'] ?? ''),
            ];
        }

        return $reports;
    }

    private function isConfigured(): bool
    {
        return !empty($this->config['enabled'])
            && trim((string)($this->config['ms_tenant_id'] ?? '')) !== ''
            && trim((string)($this->config['client_id'] ?? '')) !== ''
            && trim((string)($this->config['client_secret'] ?? '')) !== '';
    }

    public function testConnection(): array
    {
        if (!$this->isConfigured()) {
            return ['status' => 'configuration_missing', 'message' => 'Microsoft Teams is not enabled, or the Tenant ID, Client ID and Client Secret are not all set.'];
        }

        $client = $this->buildClient();

        $token = $client->acquireAccessToken();
        if ($token === null) {
            return ['status' => 'authentication_failed', 'message' => 'Authentication with Microsoft Graph failed. Verify the Tenant ID, Client ID and Client Secret, and that admin consent has been granted for the application.'];
        }

        $defaultOrganizer = trim((string)($this->config['default_organizer'] ?? ''));
        if ($defaultOrganizer === '') {
            return ['status' => 'connected', 'message' => 'Authenticated with Microsoft Graph successfully. No default organizer is set, so organizer resolution could not be fully verified — instructor-email resolution will still be attempted per meeting.'];
        }

        try {
            $result = $client->get('/users/' . rawurlencode($defaultOrganizer) . '?$select=id,userPrincipalName');
        } catch (ProviderException $e) {
            return self::resultForClientException($e);
        }

        $organizerCheck = self::resultForHttpStatus($result['code'], 'organizer lookup');
        if ($organizerCheck !== null) {
            return $organizerCheck;
        }
        if ($result['code'] === 404) {
            return ['status' => 'organizer_not_found', 'message' => 'Authenticated with Microsoft Graph, but the default organizer "' . $defaultOrganizer . '" was not found in this Microsoft 365 tenant.'];
        }
        if ($result['code'] === 403) {
            return ['status' => 'application_access_policy_missing_or_insufficient_permissions', 'message' => 'Microsoft Graph denied the request for the default organizer (403). Verify the User.Read.All permission is granted, or that an application access policy covers this organizer.'];
        }
        if ($result['code'] !== 200) {
            return ['status' => 'error', 'message' => 'Microsoft Graph returned an unexpected response while checking the default organizer (HTTP ' . $result['code'] . ').'];
        }

        try {
            $meetingsCheck = $client->get('/users/' . rawurlencode($defaultOrganizer) . '/onlineMeetings?$top=1');
        } catch (ProviderException $e) {
            return self::resultForClientException($e);
        }

        $meetingsStatusCheck = self::resultForHttpStatus($meetingsCheck['code'], 'onlineMeetings check');
        if ($meetingsStatusCheck !== null) {
            return $meetingsStatusCheck;
        }
        if ($meetingsCheck['code'] === 403) {
            return ['status' => 'application_access_policy_missing_or_insufficient_permissions', 'message' => 'The default organizer was found, but Microsoft Graph denied access to their online meetings (403). The application access policy required for OnlineMeetings.ReadWrite.All may not be granted to this organizer yet.'];
        }

        return ['status' => 'connected', 'message' => 'Connected to Microsoft Graph successfully. Default organizer "' . $defaultOrganizer . '" resolved and appears usable.'];
    }

    private static function resultForClientException(ProviderException $e): array
    {
        $status = $e->getHttpStatus();
        if ($status === null) {
            return ['status' => 'graph_unavailable', 'message' => 'Network error while contacting Microsoft Graph.'];
        }

        return ['status' => 'error', 'message' => $e->getMessage()];
    }

    private static function resultForHttpStatus(int $code, string $context): ?array
    {
        if ($code === 429) {
            return ['status' => 'rate_limited', 'message' => 'Microsoft Graph rate limit exceeded while checking the ' . $context . '. Please try again shortly.'];
        }
        if ($code >= 500) {
            return ['status' => 'graph_unavailable', 'message' => 'Microsoft Graph is currently unavailable (checking the ' . $context . ').'];
        }
        if ($code === 401) {
            return ['status' => 'authentication_failed', 'message' => 'Authentication with Microsoft Graph failed or expired while checking the ' . $context . '.'];
        }

        return null;
    }

    private function requireConfiguredClient(string $operation): MicrosoftGraphClient
    {
        if (!$this->isConfigured()) {
            throw new ProviderException('msteams', $operation, null, 'Microsoft Teams is not configured. Please set the Microsoft Tenant ID, Client ID and Client Secret in Tangerine Live settings.');
        }

        return $this->buildClient();
    }

    private function parseCompositeId(string $providerMeetingId): ?array
    {
        if (!self::isRealMeetingId($providerMeetingId)) {
            return null;
        }

        [$organizer, $graphMeetingId] = explode('::', trim($providerMeetingId), 2);

        return [trim($organizer), trim($graphMeetingId)];
    }

    private function mapOnlineMeetingResponse(?array $body, string $organizer, string $action, array $requestPayload): array
    {
        if ($body === null || empty($body['id']) || empty($body['joinWebUrl'])) {
            throw new ProviderException('msteams', $action, null, 'Microsoft Teams meeting ' . $action . ' returned an unexpected response.');
        }

        $graphMeetingId = (string)$body['id'];
        $compositeId = $organizer . '::' . $graphMeetingId;

        \ApplicationLogger::logError('Tangerinelive: Teams meeting ' . $action . ' succeeded.', [
            'component' => 'tangerinelive',
            'event' => 'teams.meeting.' . $action . '.success',
        ]);

        return [
            'provider_meeting_id' => $compositeId,
            'provider_uuid' => $organizer,
            'join_url' => (string)$body['joinWebUrl'],
            'password' => '',
            'payload' => [
                'provider' => 'msteams',
                'action' => $action,
                'request' => $requestPayload,
                'graph_meeting_id' => $graphMeetingId,
                'organizer' => $organizer,
            ],
        ];
    }

    private function assertSuccess(array $result, string $operation, int $expectedCode): void
    {
        $code = $result['code'];
        if ($code === $expectedCode || ($code >= 200 && $code < 300)) {
            return;
        }

        $graphErrorCode = $this->extractGraphErrorCode($result['body']);

        \ApplicationLogger::logError('Tangerinelive: Teams meeting ' . $operation . ' failed.', [
            'component' => 'tangerinelive',
            'event' => 'teams.meeting.' . $operation . '.failed',
            'http_status' => $code,
            'graph_error_code' => $graphErrorCode,
        ]);

        $message = $this->messageForStatus($code, $operation, $graphErrorCode);

        throw new ProviderException('msteams', $operation, $code, $message);
    }

    private function messageForStatus(int $code, string $operation, ?string $graphErrorCode): string
    {
        switch (true) {
            case $code === 400:
                return 'Microsoft Teams rejected the meeting request as invalid' . ($graphErrorCode ? ' (' . $graphErrorCode . ')' : '') . '.';
            case $code === 401:
                return 'Authentication with Microsoft Graph failed or expired. Please verify the configured credentials.';
            case $code === 403:
                return 'Microsoft Graph denied this operation. The organizer may not be covered by the required application access policy, or a permission is missing.';
            case $code === 404:
                return 'The Microsoft Teams meeting could not be found. It may have already been deleted.';
            case $code === 429:
                return 'Microsoft Graph rate limit exceeded. Please try again shortly.';
            case $code >= 500:
                return 'Microsoft Graph is currently unavailable. Please try again shortly.';
            default:
                return 'Microsoft Teams meeting ' . $operation . ' failed with HTTP status ' . $code . '.';
        }
    }

    private function extractGraphErrorCode(?array $body): ?string
    {
        return is_array($body) && isset($body['error']['code']) ? (string)$body['error']['code'] : null;
    }

    private function toGraphDateTime(string $value): ?string
    {
        $value = trim($value);
        if ($value === '') {
            return null;
        }

        try {
            $dt = new \DateTime($value, new \DateTimeZone('UTC'));

            return $dt->format('Y-m-d\TH:i:s\Z');
        } catch (\Throwable $e) {
            return null;
        }
    }
}
