<?php
declare(strict_types=1);

namespace Plugin\Tangerinelive\Features\Lib;

defined('IN_FORMA') or exit('Direct access is forbidden.');

/**
 * Real Microsoft Graph-backed Teams provider (Phase 2). Creates/updates/
 * deletes actual Teams online meetings via application permissions
 * (client-credentials OAuth + OnlineMeetings.ReadWrite.All), organized under
 * a resolved organizer (see OrganizerResolver) and a resolved tenant/config
 * (see ProviderConfigResolver — this class receives the already-resolved
 * config array and never touches tenancy/config storage directly).
 *
 * IMPORTANT — composite provider_meeting_id: Graph's onlineMeeting endpoints
 * are all rooted at /users/{organizerId}/onlineMeetings/{meetingId} — there
 * is no "get/update/delete by meeting id alone" endpoint, so the organizer
 * must be known on every subsequent call. ProviderInterface::deleteMeeting()
 * and ::getAttendance() only receive the provider_meeting_id string (by
 * design — Phase 2 explicitly says not to rebuild ProviderInterface), so the
 * organizer is encoded into provider_meeting_id itself as
 * "{organizerUpnOrId}::{graphOnlineMeetingId}" and parsed back out here. See
 * isLegacyFabricatedId()/parseCompositeId() for how this also lets us
 * reliably distinguish real Graph-created rows from Phase 1's fabricated
 * "teams-xxxxxxxxxxxx" rows (which are missing the "::" separator entirely
 * and are never sent to Graph).
 */
final class TeamsProvider implements ProviderInterface
{
    /** @var array<string, mixed> */
    private array $config;

    /** @var ?GraphHttpTransport */
    private $transport;

    /**
     * $transport defaults to null, meaning every MicrosoftGraphClient this
     * provider builds internally uses the real CurlGraphHttpTransport — the
     * same production behavior as before this parameter existed. Tests pass
     * a fake implementing GraphHttpTransport so the full create/update/
     * delete/getAttendance/testConnection flow can run against canned Graph
     * responses (Phase 2.1 §12/§15-17) — ProviderFactory never passes one,
     * so production is unaffected.
     */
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

    /**
     * True when $providerMeetingId is a genuine Graph-created composite id
     * ("{organizer}::{graphMeetingId}"), false for anything else — including
     * Phase 1's legacy fabricated "teams-xxxxxxxxxxxx" ids, empty strings, or
     * any other unrecognized shape. Public/static so callers outside this
     * class (the join UI, a future cleanup script) can make the same
     * real-vs-legacy distinction without instantiating a provider or risking
     * a Graph call.
     */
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
        // Both start and end are required — Microsoft Graph's onlineMeeting
        // create always expects both. No default/derived end time is
        // fabricated here (Phase 2.1 §15: "verify no fabricated fields are
        // introduced") — if the caller didn't supply one, meeting creation
        // fails with a clear message instead of silently picking a duration.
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
            // Legacy fabricated row (or empty id) — nothing real exists on Graph.
            // Do NOT silently create a real Teams meeting as a side effect of an
            // ordinary edit (Phase 2.1 §21): that would call Microsoft Graph, put
            // a real entry on someone's Teams calendar, and consume a real
            // organizer/meeting slot, all without the admin explicitly asking for
            // it. Surface a clear, actionable error instead — the admin can then
            // deliberately delete and recreate the meeting to get a real one.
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
        // Graph requires startDateTime and endDateTime together whenever either
        // changes. Only send them when BOTH are genuinely present in $data — never
        // derive/guess the other one (Phase 2.1 §15), since that would silently
        // change the meeting's real duration based on a fabricated value instead
        // of leaving whichever side wasn't submitted untouched on Graph.
        if (!empty($data['start_time']) && !empty($data['end_time'])) {
            $startDateTime = $this->toGraphDateTime($data['start_time']);
            $endDateTime = $this->toGraphDateTime($data['end_time']);
            if ($startDateTime !== null && $endDateTime !== null) {
                $payload['startDateTime'] = $startDateTime;
                $payload['endDateTime'] = $endDateTime;
            }
        }

        // Organizer is intentionally NOT re-resolved here — Graph forbids changing
        // the organizer after creation, and the organizer embedded in the existing
        // composite id is the one Graph actually knows this meeting by.
        $result = $client->patch('/users/' . rawurlencode($organizer) . '/onlineMeetings/' . rawurlencode($graphMeetingId), $payload);
        $this->assertSuccess($result, 'update', 200);

        return $this->mapOnlineMeetingResponse($result['body'], $organizer, 'update', $payload);
    }

    public function deleteMeeting(string $providerMeetingId): bool
    {
        $parsed = $this->parseCompositeId($providerMeetingId);
        if ($parsed === null) {
            // Legacy fabricated row: nothing real exists on Graph. Treat as a
            // successful delete so local cleanup can proceed without ever
            // sending a fake id to Microsoft — never risk deleting a real
            // meeting because a legacy id happened to collide.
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

        // 204 = deleted. 404 = already gone on Graph's side — treat as success,
        // consistent with ZoomProvider's existing 404-as-success convention.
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

    /**
     * Retrieves the Graph meetingAttendanceReports for a meeting. This is a
     * best-effort, currently-unwired capability (see the Phase 2 final
     * report, §17): no controller/UI path calls this yet, matching the
     * pre-Phase-2 stub state of every other provider's getAttendance(). It
     * is implemented against verified Graph documentation so wiring it up
     * later is a UI/controller task, not a Graph-integration task.
     *
     * Requires OnlineMeetingArtifact.Read.All, is organizer-only, and is
     * only populated once the meeting has ended.
     */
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

    /**
     * "Test Connection" for the admin settings UI (Phase 2 §12). See
     * ZoomProvider::testConnection() for the shared result shape this
     * mirrors. Checks, in order: credentials configured -> can authenticate
     * -> (if a default organizer is set) that organizer resolves as a real
     * Microsoft 365 user -> a Graph call as that organizer doesn't come back
     * 403 (a reasonable proxy for "required permissions appear usable",
     * since Graph app permissions can't be listed via a simple API call).
     */
    /**
     * Status vocabulary (Phase 2.1 §5): connected, authentication_failed,
     * organizer_not_found, application_access_policy_missing_or_insufficient_permissions,
     * configuration_missing, graph_unavailable, rate_limited, error (generic
     * fallback for anything not covered above). Never returns "connected"
     * on OAuth success alone — the default organizer (when configured) must
     * also resolve and its onlineMeetings endpoint must not be 403, so the
     * test actually reflects whether TangerineLive could create a meeting
     * for that organizer, not just whether the app can get a token.
     */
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

        // Organizer resolves — now check whether a Teams-specific call (onlineMeetings
        // list) for that organizer is usable, as a proxy for the OnlineMeetings.* and
        // application-access-policy requirements actually being satisfied.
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

    /** Maps a caught ProviderException from a Test Connection Graph call to a status. */
    private static function resultForClientException(ProviderException $e): array
    {
        $status = $e->getHttpStatus();
        if ($status === null) {
            return ['status' => 'graph_unavailable', 'message' => 'Network error while contacting Microsoft Graph.'];
        }

        return ['status' => 'error', 'message' => $e->getMessage()];
    }

    /**
     * Shared 429/5xx/403 classification for both Graph calls Test Connection
     * makes. 403 is intentionally NOT mapped here for the organizer lookup
     * (it needs a lookup-specific message distinguishing "not found" from
     * "denied"); callers still get 429/5xx mapped uniformly. Returns null
     * when the status isn't one of the codes this method handles.
     */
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

    /**
     * Composite id format: "{organizer}::{graphMeetingId}". Returns null for
     * anything that doesn't match this shape — including Phase 1's legacy
     * "teams-xxxxxxxxxxxx" fabricated ids and empty strings — so callers
     * never send an unrecognized id to Microsoft Graph.
     */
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

    /**
     * Turns a non-2xx/non-$expectedCode Graph response into a standardized
     * ProviderException with a status-aware, user-safe message, and logs a
     * sanitized failure event (status + Graph's machine-readable error code
     * only — never the raw response body).
     */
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

    /**
     * Converts a stored TangerineLive datetime (assumed UTC, per the rest of
     * this plugin's schema) into the ISO 8601 UTC format Graph expects. When
     * $fallbackStart is given and the input is empty, derives an end time 60
     * minutes after it, so a partial update always sends a valid pair.
     */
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
