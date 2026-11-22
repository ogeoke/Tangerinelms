<?php

/*
 * Proctoring
 *
 * Copyright (c) 2024 (Zercom Systems)
 * https://zercomsystems.com/
 * License https://www.gnu.org/licenses/old-licenses/gpl-2.0.txt
 */

defined('IN_TANGERINE365') or exit('Direct access is forbidden.');

require_once _plugins_ . '/Tangerinelive/Features/lib/ProviderFactory.php';

use Tangerine365\lib\Get;
use Tangerine365\lib\Helpers\HelperTool;
use Tangerine365\lib\Interfaces\Accessible;
use Tangerine365\lib\Mailer\Handlers\MailTemplateHandler;
use Plugin\Tangerinelive\Features\Lib\ProviderFactory;
use Plugin\Tangerinelive\Features\Lib\ProviderException;
use Plugin\Tangerinelive\Features\Lib\ProviderConfigResolver;

class TangerineliveLms extends Model implements Accessible
{
    public const PROVIDER_JITSI = 'jitsimeet';
    public const PROVIDER_ZOOM = 'zoom';
    public const PROVIDER_MSTEAMS = 'msteams';

    protected $acl_man;
    protected $db;
    protected $mailer;

    public function __construct()
    {
        parent::__construct();
        $this->db = \Tangerine365\db\DbConn::getInstance();
        $this->acl_man = \Tangerine365\lib\Tangerine365::getAclManager();
        $this->mailer = Tangerine365\lib\Mailer\Tangerine365Mailer::getInstance();
    }

    public function getProvidersCatalog(bool $onlyEnabled = false, ?string $includeProvider = null, ?int $userId = null)
    {
        $providers = [
            self::PROVIDER_JITSI => 'Jitsi Meet',
            self::PROVIDER_ZOOM => 'Zoom',
            self::PROVIDER_MSTEAMS => 'Microsoft Teams',
        ];

        if (!$onlyEnabled) {
            return $providers;
        }

        if ($userId === null) {
            $currentUser = \Tangerine365\lib\Tangerine365User::getCurrentUser();
            $userId = $currentUser ? (int)$currentUser->getIdST() : 0;
        }

        $enabledProviders = [];
        foreach ($providers as $providerKey => $providerLabel) {
            if ($this->isProviderEnabled($providerKey, $userId)) {
                $enabledProviders[$providerKey] = $providerLabel;
            }
        }

        $includeProvider = strtolower(trim((string)$includeProvider));
        if ($includeProvider !== '' && isset($providers[$includeProvider]) && !isset($enabledProviders[$includeProvider])) {
            $enabledProviders[$includeProvider] = $providers[$includeProvider] . ' (disabled)';
        }

        return $enabledProviders;
    }

    public function getDefaultProvider(): string
    {
        $defaultProvider = strtolower(trim((string)Get::sett('tangerinelive_default_provider', self::PROVIDER_JITSI)));
        $enabledProviders = $this->getProvidersCatalog(true);

        if (isset($enabledProviders[$defaultProvider])) {
            return $defaultProvider;
        }

        if (!empty($enabledProviders)) {
            $providerKeys = array_keys($enabledProviders);
            return (string)$providerKeys[0];
        }

        return self::PROVIDER_JITSI;
    }

    public function getFormattedProviderName(string $provider): string
    {
        $provider = strtolower(trim($provider));
        $providers = [
            self::PROVIDER_JITSI => 'Jitsi Meet',
            self::PROVIDER_ZOOM => 'Zoom',
            self::PROVIDER_MSTEAMS => 'Microsoft Teams',
        ];

        return isset($providers[$provider]) ? $providers[$provider] : ucfirst($provider);
    }
    protected function isProviderEnabled(string $provider, ?int $userId = null): bool
    {
        $provider = strtolower(trim($provider));

        switch ($provider) {
            case self::PROVIDER_ZOOM:
                $config = ProviderConfigResolver::resolve('zoom', $userId);

                return !empty($config['enabled'])
                    && trim((string)($config['client_id'] ?? '')) !== ''
                    && trim((string)($config['client_secret'] ?? '')) !== '';
            case self::PROVIDER_MSTEAMS:
                $config = ProviderConfigResolver::resolve('msteams', $userId);

                return !empty($config['enabled'])
                    && trim((string)($config['ms_tenant_id'] ?? '')) !== ''
                    && trim((string)($config['client_id'] ?? '')) !== ''
                    && trim((string)($config['client_secret'] ?? '')) !== '';
            case self::PROVIDER_JITSI:
            default:
                return $this->isSettingEnabled('tangerinelive_jitsimeet_enabled', 'on');
        }
    }

    protected function isSettingEnabled(string $settingName, string $defaultValue = 'off'): bool
    {
        $rawValue = strtolower(trim((string)Get::sett($settingName, $defaultValue)));
        return in_array($rawValue, ['1', 'on', 'true', 'yes'], true);
    }

    public function getStatusClasses()
    {
        return [
            'scheduled' => 'warning',
            'live' => 'success',
            'ended' => 'secondary',
            'cancelled' => 'danger',
        ];
    }

    public function getStatusCatalog()
    {
        return [
            'scheduled' => 'Scheduled',
            'live' => 'Live',
            'ended' => 'Ended',
            'cancelled' => 'Cancelled',
        ];
    }

    public function getMeetingTypesCatalog()
    {
        return [
            'general' => 'General',
            'course' => 'Course',
        ];
    }

    public function getAccessModesCatalog()
    {
        return [
            'organization' => 'Organization',
            'course_enrollment' => 'Course Enrollment',
            'restricted_participants' => 'Restricted Participants',
        ];
    }

    public function getTimezonesCatalog()
    {
        $timezones = [];
        foreach (\DateTimeZone::listIdentifiers() as $timezone) {
            $timezones[$timezone] = $timezone;
        }

        return $timezones;
    }

    public function getManageableCoursesCatalog()
    {
        $user = \Tangerine365\lib\Tangerine365User::getCurrentUser();
        if (!$user) {
            return [];
        }

        $query = 'SELECT c.idCourse, c.code, c.name FROM %lms_course AS c WHERE 1';

        if ($user->getUserLevelId() != ADMIN_GROUP_GODADMIN) {
            $allowedCourses = $this->resolveAdminCourses((int)$user->getIdST());
            if (empty($allowedCourses)) {
                return [];
            }
            $query .= ' AND c.idCourse IN (' . implode(',', $allowedCourses) . ')';
        }

        $query .= ' ORDER BY c.name ASC';
        $result = sql_query($query);
        if (!$result) {
            return [];
        }

        $courses = [];
        while ($row = sql_fetch_assoc($result)) {
            $id = (int)$row['idCourse'];
            $code = isset($row['code']) ? trim((string)$row['code']) : '';
            $name = isset($row['name']) ? trim((string)$row['name']) : '';
            $label = $code !== '' ? ($code . ' - ' . $name) : $name;
            $courses[$id] = $label;
        }

        return $courses;
    }

    public function getMeetingById($meetingId)
    {
        $meetingId = (int)$meetingId;
        if ($meetingId <= 0) {
            return null;
        }

        $query = 'SELECT * FROM %lms_tangerinelive_meeting WHERE id = ' . $meetingId;
        $result = sql_query($query);
        if (!$result) {
            return null;
        }

        $row = sql_fetch_assoc($result);
        if (!$row) {
            return null;
        }

        return $this->formatMeetingRow($row);
    }

    public function getMeetingByProviderMeetingId($providerMeetingId)
    {
        $providerMeetingId = trim((string)$providerMeetingId);
        if ($providerMeetingId === '') {
            return null;
        }

        $query = 'SELECT * FROM %lms_tangerinelive_meeting WHERE provider_meeting_id = ' . $this->sqlValue($providerMeetingId);
        $result = sql_query($query);
        if (!$result) {
            return null;
        }

        $row = sql_fetch_assoc($result);
        if (!$row) {
            return null;
        }

        return $this->formatMeetingRow($row);
    }

    protected function formatMeetingRow(array $row)
    {
        $row = $this->syncMeetingStatusOnLoad($row);

        return [
            'id' => (int)$row['id'],
            'creator_id' => isset($row['creator_id']) ? (int)$row['creator_id'] : 0,
            'title' => isset($row['title']) ? (string)$row['title'] : '',
            'description' => isset($row['description']) ? (string)$row['description'] : '',
            'provider' => isset($row['provider']) ? (string)$row['provider'] : self::PROVIDER_JITSI,
            'provider_meeting_id' => isset($row['provider_meeting_id']) ? (string)$row['provider_meeting_id'] : '',
            'provider_uuid' => isset($row['provider_uuid']) ? (string)$row['provider_uuid'] : '',
            'course_id' => isset($row['course_id']) ? (int)$row['course_id'] : 0,
            'meeting_type' => isset($row['meeting_type']) ? (string)$row['meeting_type'] : 'general',
            'access_mode' => isset($row['access_mode']) ? (string)$row['access_mode'] : 'organization',
            'status' => isset($row['status']) ? (string)$row['status'] : 'scheduled',
            'timezone' => isset($row['timezone']) ? (string)$row['timezone'] : 'UTC',
            'start_time' => isset($row['start_time']) ? (string)$row['start_time'] : '',
            'end_time' => isset($row['end_time']) ? (string)$row['end_time'] : '',
            'provider_meeting_url' => isset($row['provider_meeting_url']) ? (string)$row['provider_meeting_url'] : '',
            'meeting_password' => isset($row['meeting_password']) ? (string)$row['meeting_password'] : '',
            'scheduled_duration_minutes' => isset($row['scheduled_duration_minutes']) ? (int)$row['scheduled_duration_minutes'] : 0,
            'tenant_id' => isset($row['tenant_id']) ? (int)$row['tenant_id'] : 0,
        ];
    }

    protected function syncMeetingStatusOnLoad(array $row): array
    {
        $meetingId = isset($row['id']) ? (int) $row['id'] : 0;
        if ($meetingId <= 0) {
            return $row;
        }

        $currentStatus = strtolower(trim((string) ($row['status'] ?? 'scheduled')));
        if ($currentStatus === 'cancelled') {
            return $row;
        }

        $startTimeRaw = trim((string) ($row['start_time'] ?? ''));
        if ($startTimeRaw === '') {
            return $row;
        }

        try {
            $utc = new \DateTimeZone('UTC');
            $now = new \DateTime('now', $utc);
            $meetingStart = new \DateTime($startTimeRaw, $utc);

            $meetingEnd = null;
            $endTimeRaw = trim((string) ($row['end_time'] ?? ''));
            if ($endTimeRaw !== '') {
                $meetingEnd = new \DateTime($endTimeRaw, $utc);
            } else {
                $duration = isset($row['scheduled_duration_minutes']) ? (int) $row['scheduled_duration_minutes'] : 0;
                if ($duration > 0) {
                    $meetingEnd = (clone $meetingStart)->modify('+' . $duration . ' minutes');
                }
            }

            if ($now < $meetingStart) {
                $newStatus = 'scheduled';
            } elseif ($meetingEnd instanceof \DateTime && $now >= $meetingEnd) {
                $newStatus = 'ended';
            } else {
                $newStatus = 'live';
            }
        } catch (\Throwable $e) {
            return $row;
        }

        if ($newStatus !== $currentStatus) {
            if ($this->updateMeetingStatus($meetingId, $newStatus)) {
                $row['status'] = $newStatus;
            }
        }

        return $row;
    }

    protected function updateMeetingStatus(int $meetingId, string $status): bool
    {
        $meetingId = (int) $meetingId;
        $status = strtolower(trim($status));

        if ($meetingId <= 0 || $status === '') {
            return false;
        }

        $query = 'UPDATE %lms_tangerinelive_meeting SET status = ' . $this->sqlValue($status) . ' WHERE id = ' . $meetingId;
        return (bool) sql_query($query);
    }

    public function saveMeeting(array $data): array
    {
        $currentUser = \Tangerine365\lib\Tangerine365User::getCurrentUser();
        if (!$currentUser) {
            return [
                'success' => false,
                'message' => 'Unable to resolve the current user.',
            ];
        }

        $meetingId = isset($data['id']) ? (int)$data['id'] : 0;
        $existingMeeting = null;
        if ($meetingId > 0) {
            $existingMeeting = $this->getMeetingById($meetingId);
            if (empty($existingMeeting)) {
                return [
                    'success' => false,
                    'message' => 'Meeting not found.',
                ];
            }
        }

        $normalized = $this->normalizeMeetingData($data, $existingMeeting);
        if ($normalized['title'] === '') {
            return [
                'success' => false,
                'message' => 'Meeting title is required.',
            ];
        }

        if ($normalized['start_time'] === '') {
            return [
                'success' => false,
                'message' => 'Start time is required.',
            ];
        }

        $currentUserId = (int)$currentUser->getIdST();
        $meetingCreatorId = $existingMeeting ? (int)$existingMeeting['creator_id'] : $currentUserId;

        if (!$existingMeeting) {
            $duplicate = $this->findRecentDuplicateMeeting($currentUserId, $normalized['provider'], $normalized['title'], $normalized['start_time']);
            if ($duplicate !== null) {
                return [
                    'success' => true,
                    'message' => 'Meeting created.',
                    'meeting_id' => (int)$duplicate['id'],
                    'meeting' => $duplicate,
                ];
            }
        }

        try {
            $providerResponse = $this->syncProviderMeeting($normalized, $existingMeeting, $meetingCreatorId);
        } catch (ProviderException $e) {
            \ApplicationLogger::logError('Tangerinelive: provider meeting sync failed.', [
                'component' => 'tangerinelive',
                'operation' => $e->getOperation(),
                'provider' => $e->getProvider(),
                'http_status' => $e->getHttpStatus(),
                'meeting_id' => $meetingId,
                'user_id' => $currentUserId,
            ]);

            return [
                'success' => false,
                'message' => $e->getMessage(),
            ];
        } catch (\Throwable $e) {
            \ApplicationLogger::logError('Tangerinelive: unexpected error while syncing meeting with provider.', [
                'component' => 'tangerinelive',
                'meeting_id' => $meetingId,
                'user_id' => $currentUserId,
                'exception' => $e,
            ]);

            return [
                'success' => false,
                'message' => 'Unable to sync meeting with the video conference provider.',
            ];
        }

        if (empty($providerResponse['provider_meeting_id'])) {
            return [
                'success' => false,
                'message' => 'Unable to generate provider meeting data.',
            ];
        }

        $record = [
            'provider' => $normalized['provider'],
            'provider_meeting_id' => $providerResponse['provider_meeting_id'],
            'provider_uuid' => $providerResponse['provider_uuid'],
            'course_id' => $normalized['course_id'] > 0 ? $normalized['course_id'] : null,
            'creator_id' => $meetingCreatorId,
            'title' => $normalized['title'],
            'description' => $normalized['description'] !== '' ? $normalized['description'] : null,
            'meeting_type' => $normalized['meeting_type'],
            'access_mode' => $normalized['access_mode'],
            'status' => $normalized['status'],
            'timezone' => $normalized['timezone'],
            'start_time' => $normalized['start_time'],
            'end_time' => $normalized['end_time'] !== '' ? $normalized['end_time'] : null,
            'scheduled_duration_minutes' => $normalized['scheduled_duration_minutes'] > 0 ? $normalized['scheduled_duration_minutes'] : null,
            'provider_meeting_url' => $providerResponse['join_url'] !== '' ? $providerResponse['join_url'] : null,
            'meeting_password' => $providerResponse['password'] !== '' ? $providerResponse['password'] : null,
        ];

        if ($existingMeeting) {
            $updated = $this->updateMeetingRow($meetingId, $record);
            if (!$updated) {
                \ApplicationLogger::logError('Tangerinelive: local update failed after provider sync succeeded; local record may be out of sync with provider.', [
                    'component' => 'tangerinelive',
                    'meeting_id' => $meetingId,
                    'provider' => $normalized['provider'],
                    'provider_meeting_id' => $providerResponse['provider_meeting_id'],
                    'user_id' => $currentUserId,
                ]);

                return [
                    'success' => false,
                    'message' => 'Unable to update meeting.',
                ];
            }

            return [
                'success' => true,
                'message' => 'Meeting updated.',
                'meeting_id' => $meetingId,
                'meeting' => $this->getMeetingById($meetingId),
            ];
        }

        $newMeetingId = $this->insertMeetingRow($record);
        if ($newMeetingId <= 0) {
            try {
                $provider = ProviderFactory::make($normalized['provider'], $record['creator_id']);
                $compensated = $provider->deleteMeeting((string)$providerResponse['provider_meeting_id']);
                \ApplicationLogger::logError('Tangerinelive: local insert failed after provider create succeeded; compensating delete attempted.', [
                    'component' => 'tangerinelive',
                    'provider' => $normalized['provider'],
                    'provider_meeting_id' => $providerResponse['provider_meeting_id'],
                    'user_id' => $currentUserId,
                    'compensating_delete_succeeded' => $compensated,
                ]);
            } catch (\Throwable $e) {
                \ApplicationLogger::logError('Tangerinelive: local insert failed and compensating delete also failed; an orphan meeting may exist on the provider side.', [
                    'component' => 'tangerinelive',
                    'provider' => $normalized['provider'],
                    'provider_meeting_id' => $providerResponse['provider_meeting_id'],
                    'user_id' => $currentUserId,
                    'exception' => $e,
                ]);
            }

            return [
                'success' => false,
                'message' => 'Unable to create meeting.',
            ];
        }

        return [
            'success' => true,
            'message' => 'Meeting created.',
            'meeting_id' => $newMeetingId,
            'meeting' => $this->getMeetingById($newMeetingId),
        ];
    }

    protected function normalizeMeetingData(array $data, ?array $existingMeeting = null): array
    {
        $providers = $this->getProvidersCatalog(true, isset($existingMeeting['provider']) ? (string)$existingMeeting['provider'] : null);
        $meetingTypes = $this->getMeetingTypesCatalog();
        $statusCatalog = $this->getStatusCatalog();
        $timezones = $this->getTimezonesCatalog();

        $provider = strtolower(trim((string)($data['provider'] ?? $this->getDefaultProvider())));
        if (!isset($providers[$provider])) {
            if (!empty($existingMeeting['provider']) && isset($providers[(string)$existingMeeting['provider']])) {
                $provider = (string)$existingMeeting['provider'];
            } else {
                $provider = $this->getDefaultProvider();
            }
        }

        $meetingType = strtolower(trim((string)($data['meeting_type'] ?? 'general')));
        if (!isset($meetingTypes[$meetingType])) {
            $meetingType = 'general';
        }

        $status = strtolower(trim((string)($data['status'] ?? 'scheduled')));
        if (!isset($statusCatalog[$status])) {
            $status = 'scheduled';
        }

        $timezone = trim((string)($data['timezone'] ?? 'UTC'));
        if ($timezone === '' || !isset($timezones[$timezone])) {
            $timezone = 'UTC';
        }

        $start = $this->normalizeDateTimeValue(isset($data['start_time']) ? (string)$data['start_time'] : '', $timezone);
        $end = $this->normalizeDateTimeValue(isset($data['end_time']) ? (string)$data['end_time'] : '', $timezone);

        $duration = 0;
        if ($start !== '' && $end !== '') {
            $ts = strtotime($start);
            $te = strtotime($end);
            if ($ts !== false && $te !== false && $te > $ts) {
                $duration = (int)floor(($te - $ts) / 60);
            }
        }

        return [
            'title' => trim((string)($data['title'] ?? '')),
            'description' => trim((string)($data['description'] ?? '')),
            'provider' => $provider,
            'course_id' => isset($data['course_id']) ? (int)$data['course_id'] : 0,
            'meeting_type' => $meetingType,
            'access_mode' => trim((string)($data['access_mode'] ?? 'organization')) ?: 'organization',
            'status' => $status,
            'timezone' => $timezone,
            'start_time' => $start,
            'end_time' => $end,
            'scheduled_duration_minutes' => $duration,
        ];
    }

    protected function normalizeDateTimeValue($value, string $timezone = 'UTC'): string
    {
        $value = trim((string)$value);
        if ($value === '') {
            return '';
        }

        if ($this->hasExplicitTimezoneOffset($value)) {
            try {
                $dateTime = new \DateTime($value);
                $dateTime->setTimezone(new \DateTimeZone('UTC'));
                return $dateTime->format('Y-m-d H:i:s');
            } catch (\Throwable $e) {
                // fall through to format-based parsing
            }
        }

        $formats = [
            'Y-m-d\TH:i',
            'Y-m-d\TH:i:s',
            'Y-m-d H:i:s',
            'Y-m-d H:i',
        ];

        foreach ($formats as $format) {
            $dateTime = \DateTime::createFromFormat($format, $value, new \DateTimeZone($timezone));
            if ($dateTime instanceof \DateTimeInterface) {
                $dateTime->setTimezone(new \DateTimeZone('UTC'));
                return $dateTime->format('Y-m-d H:i:s');
            }
        }

        try {
            $tz = new \DateTimeZone($timezone);
            $dt = new \DateTime($value, $tz);
            $dt->setTimezone(new \DateTimeZone('UTC'));
            return $dt->format('Y-m-d H:i:s');
        } catch (\Throwable $e) {
            // fallback to strtotime
        }

        $timestamp = strtotime($value);
        if ($timestamp !== false) {
            $dt = new \DateTime('@' . $timestamp, new \DateTimeZone('UTC'));
            return $dt->format('Y-m-d H:i:s');
        }

        return '';
    }

    public function formatMeetingDateTimeForInput(string $dateTime, string $displayTimezone = 'UTC'): string
    {
        $dateTime = trim($dateTime);
        if ($dateTime === '') {
            return '';
        }

        try {
            $dt = new \DateTime($dateTime, new \DateTimeZone('UTC'));
            $dt->setTimezone(new \DateTimeZone($displayTimezone));
            return $dt->format('Y-m-d\TH:i');
        } catch (\Throwable $e) {
            // fallback
        }

        $timestamp = strtotime($dateTime);
        if ($timestamp === false || $timestamp < 0) {
            return $dateTime;
        }

        return gmdate('Y-m-d\TH:i', $timestamp);
    }

    protected function hasExplicitTimezoneOffset(string $value): bool
    {
        return (bool) preg_match('/(?:Z|[+-]\d{2}:?\d{2})$/', trim($value));
    }

    protected function syncProviderMeeting(array $normalized, ?array $existingMeeting = null, int $creatorId = 0): array
    {
        $provider = ProviderFactory::make($normalized['provider'], $creatorId);
        $normalized['creator_id'] = $creatorId;

        if (!empty($existingMeeting) && isset($existingMeeting['provider']) && $existingMeeting['provider'] !== $normalized['provider']) {
            $previousProvider = ProviderFactory::make((string)$existingMeeting['provider'], $creatorId);
            if (!empty($existingMeeting['provider_meeting_id'])) {
                $previousProvider->deleteMeeting((string)$existingMeeting['provider_meeting_id']);
            }

            return $provider->createMeeting(array_merge($existingMeeting, $normalized));
        }

        if (!empty($existingMeeting) && !empty($existingMeeting['provider_meeting_id'])) {
            return $provider->updateMeeting((string)$existingMeeting['provider_meeting_id'], array_merge($existingMeeting, $normalized));
        }

        return $provider->createMeeting($normalized);
    }

    protected function findRecentDuplicateMeeting(int $creatorId, string $provider, string $title, string $startTime, int $windowSeconds = 15): ?array
    {
        if ($creatorId <= 0 || $title === '' || $startTime === '') {
            return null;
        }

        $cutoff = date('Y-m-d H:i:s', time() - max(1, $windowSeconds));

        $query = 'SELECT * FROM %lms_tangerinelive_meeting WHERE creator_id = ' . $creatorId
            . ' AND provider = ' . $this->sqlValue($provider)
            . ' AND title = ' . $this->sqlValue($title)
            . ' AND start_time = ' . $this->sqlValue($startTime)
            . ' AND created_at >= ' . $this->sqlValue($cutoff)
            . ' ORDER BY created_at DESC';

        $result = sql_query($query);
        if (!$result) {
            return null;
        }

        $row = sql_fetch_assoc($result);
        if (!$row) {
            return null;
        }

        return $this->formatMeetingRow($row);
    }

    protected function insertMeetingRow(array $record)
    {
        $query = 'INSERT INTO %lms_tangerinelive_meeting ('
            . 'provider, provider_meeting_id, provider_uuid, course_id, creator_id, title, description, meeting_type, access_mode, status, timezone, start_time, end_time, scheduled_duration_minutes, provider_meeting_url, meeting_password'
            . ') VALUES ('
            . $this->sqlValue($record['provider']) . ', '
            . $this->sqlValue($record['provider_meeting_id']) . ', '
            . $this->sqlValue($record['provider_uuid']) . ', '
            . $this->sqlValue($record['course_id']) . ', '
            . $this->sqlValue($record['creator_id']) . ', '
            . $this->sqlValue($record['title']) . ', '
            . $this->sqlValue($record['description']) . ', '
            . $this->sqlValue($record['meeting_type']) . ', '
            . $this->sqlValue($record['access_mode']) . ', '
            . $this->sqlValue($record['status']) . ', '
            . $this->sqlValue($record['timezone']) . ', '
            . $this->sqlValue($record['start_time']) . ', '
            . $this->sqlValue($record['end_time']) . ', '
            . $this->sqlValue($record['scheduled_duration_minutes']) . ', '
            . $this->sqlValue($record['provider_meeting_url']) . ', '
            . $this->sqlValue($record['meeting_password'])
            . ')';

        $result = sql_query($query);
        if (!$result) {
            return 0;
        }

        $newMeetingId = (int)sql_insert_id();

        updateTenantIdAfterInsert('learning_tangerinelive_meeting', $newMeetingId);

        return $newMeetingId;
    }

    protected function updateMeetingRow($meetingId, array $record)
    {
        $meetingId = (int)$meetingId;
        if ($meetingId <= 0) {
            return false;
        }

        $query = 'UPDATE %lms_tangerinelive_meeting SET '
            . 'provider = ' . $this->sqlValue($record['provider']) . ', '
            . 'provider_meeting_id = ' . $this->sqlValue($record['provider_meeting_id']) . ', '
            . 'provider_uuid = ' . $this->sqlValue($record['provider_uuid']) . ', '
            . 'course_id = ' . $this->sqlValue($record['course_id']) . ', '
            . 'title = ' . $this->sqlValue($record['title']) . ', '
            . 'description = ' . $this->sqlValue($record['description']) . ', '
            . 'meeting_type = ' . $this->sqlValue($record['meeting_type']) . ', '
            . 'access_mode = ' . $this->sqlValue($record['access_mode']) . ', '
            . 'status = ' . $this->sqlValue($record['status']) . ', '
            . 'timezone = ' . $this->sqlValue($record['timezone']) . ', '
            . 'start_time = ' . $this->sqlValue($record['start_time']) . ', '
            . 'end_time = ' . $this->sqlValue($record['end_time']) . ', '
            . 'scheduled_duration_minutes = ' . $this->sqlValue($record['scheduled_duration_minutes']) . ', '
            . 'provider_meeting_url = ' . $this->sqlValue($record['provider_meeting_url']) . ', '
            . 'meeting_password = ' . $this->sqlValue($record['meeting_password'])
            . ' WHERE id = ' . $meetingId;

        return (bool)sql_query($query);
    }

    public function deleteMeeting(int $meetingId): array
    {
        $meetingId = (int) $meetingId;
        if ($meetingId <= 0) {
            return [
                'success' => false,
                'message' => 'Invalid meeting ID.',
            ];
        }

        $meeting = $this->getMeetingById($meetingId);
        if (empty($meeting)) {
            return [
                'success' => false,
                'message' => 'Meeting not found.',
            ];
        }

        if (!empty($meeting['provider_meeting_id'])) {
            try {
                $provider = ProviderFactory::make((string) $meeting['provider'], (int) ($meeting['creator_id'] ?? 0));
                $providerDeleted = $provider->deleteMeeting((string) $meeting['provider_meeting_id']);

                if (!$providerDeleted) {
                    \ApplicationLogger::logError('Tangerinelive: provider meeting deletion failed.', [
                        'component' => 'tangerinelive',
                        'meeting_id' => $meetingId,
                        'provider' => $meeting['provider'],
                        'provider_meeting_id' => $meeting['provider_meeting_id'],
                    ]);

                    return [
                        'success' => false,
                        'message' => 'Unable to delete meeting from provider.',
                    ];
                }
            } catch (\Throwable $e) {
                \ApplicationLogger::logError('Tangerinelive: unexpected error while deleting meeting from provider.', [
                    'component' => 'tangerinelive',
                    'meeting_id' => $meetingId,
                    'provider' => $meeting['provider'],
                    'provider_meeting_id' => $meeting['provider_meeting_id'],
                    'exception' => $e,
                ]);

                return [
                    'success' => false,
                    'message' => 'Unable to delete meeting from provider.',
                ];
            }
        }

        $attendanceQuery = 'DELETE FROM %lms_tangerinelive_meeting_attendance WHERE meeting_id = ' . $meetingId;
        sql_query($attendanceQuery);

        // Delete meeting access records
        $accessQuery = 'DELETE FROM %lms_tangerinelive_meeting_access WHERE meeting_id = ' . $meetingId;
        sql_query($accessQuery);

        // Delete meeting record
        $meetingQuery = 'DELETE FROM %lms_tangerinelive_meeting WHERE id = ' . $meetingId;
        $result = (bool) sql_query($meetingQuery);

        if (!$result) {
            \ApplicationLogger::logError('Tangerinelive: local meeting deletion failed after provider deletion succeeded; retry should succeed.', [
                'component' => 'tangerinelive',
                'meeting_id' => $meetingId,
            ]);

            return [
                'success' => false,
                'message' => 'Unable to delete meeting from database.',
            ];
        }

        return [
            'success' => true,
            'message' => 'Meeting deleted successfully.',
        ];
    }

    /**
     * Cancel a meeting: end/remove it on the provider side (so it can no longer be joined)
     * while keeping the local record (unlike deleteMeeting()) for history/audit purposes.
     */
    public function cancelMeeting(int $meetingId): array
    {
        $meetingId = (int) $meetingId;
        if ($meetingId <= 0) {
            return [
                'success' => false,
                'message' => 'Invalid meeting ID.',
            ];
        }

        $meeting = $this->getMeetingById($meetingId);
        if (empty($meeting)) {
            return [
                'success' => false,
                'message' => 'Meeting not found.',
            ];
        }

        $status = strtolower(trim((string) $meeting['status']));
        if (!in_array($status, ['scheduled', 'live'], true)) {
            return [
                'success' => false,
                'message' => 'Only upcoming or live meetings can be cancelled.',
            ];
        }

        if (!empty($meeting['provider_meeting_id'])) {
            try {
                $provider = ProviderFactory::make((string) $meeting['provider'], (int) ($meeting['creator_id'] ?? 0));
                $providerCancelled = $provider->deleteMeeting((string) $meeting['provider_meeting_id']);

                if (!$providerCancelled) {
                    \ApplicationLogger::logError('Tangerinelive: provider meeting cancellation failed.', [
                        'component' => 'tangerinelive',
                        'meeting_id' => $meetingId,
                        'provider' => $meeting['provider'],
                        'provider_meeting_id' => $meeting['provider_meeting_id'],
                    ]);

                    return [
                        'success' => false,
                        'message' => 'Unable to cancel meeting with the video conference provider.',
                    ];
                }
            } catch (\Throwable $e) {
                \ApplicationLogger::logError('Tangerinelive: unexpected error while cancelling meeting with provider.', [
                    'component' => 'tangerinelive',
                    'meeting_id' => $meetingId,
                    'provider' => $meeting['provider'],
                    'provider_meeting_id' => $meeting['provider_meeting_id'],
                    'exception' => $e,
                ]);

                return [
                    'success' => false,
                    'message' => 'Unable to cancel meeting with the video conference provider.',
                ];
            }
        }

        $query = 'UPDATE %lms_tangerinelive_meeting SET status = ' . $this->sqlValue('cancelled')
            . ', cancelled_at = ' . $this->sqlValue(gmdate('Y-m-d H:i:s'))
            . ' WHERE id = ' . $meetingId;
        $updated = (bool) sql_query($query);

        if (!$updated) {
            \ApplicationLogger::logError('Tangerinelive: local cancellation failed after provider cancellation succeeded; retry should succeed.', [
                'component' => 'tangerinelive',
                'meeting_id' => $meetingId,
            ]);

            return [
                'success' => false,
                'message' => 'Unable to cancel meeting.',
            ];
        }

        return [
            'success' => true,
            'message' => 'Meeting cancelled successfully.',
        ];
    }

    public function generateMeetingJoinUrl(string $providerMeetingId): string
    {
        $providerMeetingId = trim((string)$providerMeetingId);
        if ($providerMeetingId === '') {
            return '';
        }

        return \Tangerine365\lib\Get::site_url() . 'appLms/index.php?r=lms/tangerinelive/join&m=' . urlencode($providerMeetingId);
    }

    public function generateJitsiMeetJwtToken($isModerator = false, $room = '*', array $userInfo = []): string
    {
        $appId = trim((string)Get::sett('tangerinelive_jitsimeet_app_id', ''));
        $keyId = trim((string)Get::sett('tangerinelive_jitsimeet_api_key_id', ''));
        $privateKey = trim((string)Get::sett('tangerinelive_jitsimeet_app_secret', ''));
        $recording_enabled = true;
        $live_streaming_enabled = true;
        $transcription_enabled = false;
        $outbound_enabled = false;

        if ($appId === '' || $keyId === '' || $privateKey === '') {
            return '';
        }

        if (empty($userInfo)) {
            $currentUser = \Tangerine365\lib\Tangerine365User::getCurrentUser();
            if (!$currentUser) {
                return '';
            }

            $fullName = trim((string)$currentUser->getFullName());
            $defaultAvatar = \Tangerine365\lib\Get::abs_path('base') . "templates/standard/images/standard/default-avatar.png";
            $userInfo = [
                'id' => (string)$currentUser->getIdST(),
                'name' => $fullName !== '' ? $fullName : (string)$this->acl_man->relativeId($currentUser->getUserId()),
                'avatar' => $currentUser->hasAvatar() ? (string)$currentUser->getAvatar() : $defaultAvatar,
                'email' => (string)$currentUser->getEmail(),
            ];
        }

        $room = trim((string)$room);
        if ($room === '') {
            $room = '*';
        }

        $currentTime = time();
        $payload = [
            'iss' => 'chat',
            'aud' => 'jitsi',
            'iat' => $currentTime,
            'exp' => $currentTime + 3600,
            'nbf' => $currentTime,
            'room' => $room,
            'sub' => $appId,
            'context' => [
                'user' => [
                    'id' => isset($userInfo['id']) ? (string)$userInfo['id'] : '',
                    'name' => isset($userInfo['name']) ? (string)$userInfo['name'] : '',
                    'avatar' => isset($userInfo['avatar']) ? (string)$userInfo['avatar'] : '',
                    'email' => isset($userInfo['email']) ? (string)$userInfo['email'] : '',
                    'moderator' => (bool)$isModerator,
                ],
                'features' => [
                    'recording' => $recording_enabled ? "true" : "false",
                    'livestreaming' => $live_streaming_enabled ? "true" : "false",
                    'transcription' => $transcription_enabled ? "true" : "false",
                    'outbound-call' => $outbound_enabled ? "true" : "false"
                ],
                'room' => [
                    'regex' => false,
                ],
            ],
        ];

        try {
            return \Firebase\JWT\JWT::encode($payload, $privateKey, 'RS256', $keyId);
        } catch (\Throwable $e) {
            return '';
        }
    }

    protected function sqlValue($value)
    {
        if ($value === null) {
            return 'NULL';
        }

        if (is_bool($value)) {
            return $value ? '1' : '0';
        }

        if (is_int($value) || is_float($value)) {
            return (string)$value;
        }

        $value = trim((string)$value);
        if ($value === '') {
            return 'NULL';
        }

        return "'" . sanitizeData($value) . "'";
    }

    protected function resolveAdminCourses($idst)
    {
        $idst = (int)$idst;
        if ($idst <= 0) {
            return [];
        }

        require_once _base_ . '/lib/lib.preference.php';
        $adminManager = new AdminPreference();
        $adminCourses = $adminManager->getAdminCourse($idst);

        if (isset($adminCourses['course'][0])) {
            return [];
        }

        if (isset($adminCourses['course'][-1])) {
            require_once _lms_ . '/lib/lib.catalogue.php';
            $catMan = new Catalogue_Manager();
            $userCatalogue = $catMan->getUserAllCatalogueId($idst);

            if (count($userCatalogue) > 0) {
                $courses = [0];
                foreach ($userCatalogue as $idCat) {
                    $catalogueCourse = &$catMan->getCatalogueCourse($idCat, true);
                    $courses = array_merge($courses, $catalogueCourse);
                }

                foreach ($courses as $idCourse) {
                    if ((int)$idCourse !== 0) {
                        $adminCourses['course'][(int)$idCourse] = (int)$idCourse;
                    }
                }
            } elseif (Tangerine365\lib\Get::sett('on_catalogue_empty', 'off') === 'on') {
                return [];
            }
        } else {
            $courseList = array_values($adminCourses['course']);

            if (!empty($adminCourses['coursepath'])) {
                require_once _lms_ . '/lib/lib.coursepath.php';
                $pathMan = new CoursePath_Manager();
                $coursePathCourse = &$pathMan->getAllCourses($adminCourses['coursepath']);
                $courseList = array_merge($courseList, $coursePathCourse);
            }

            if (!empty($adminCourses['catalogue'])) {
                require_once _lms_ . '/lib/lib.catalogue.php';
                $catMan = new Catalogue_Manager();
                foreach ($adminCourses['catalogue'] as $idCat) {
                    $catalogueCourse = &$catMan->getCatalogueCourse($idCat, true);
                    $courseList = array_merge($courseList, $catalogueCourse);
                }
            }

            foreach ($courseList as $idCourse) {
                $adminCourses['course'][(int)$idCourse] = (int)$idCourse;
            }
        }

        return array_values(array_unique(array_map('intval', array_values($adminCourses['course']))));
    }

    public function getMeetingsList(array $filters = [])
    {
        $q = isset($filters['q']) ? trim((string)$filters['q']) : '';
        $provider = isset($filters['provider']) ? trim((string)$filters['provider']) : '';
        $courseIdFilter = isset($filters['course_id']) ? (int)$filters['course_id'] : 0;
        $status = isset($filters['status']) ? trim((string)$filters['status']) : '';
        $page = isset($filters['page']) ? max(1, (int)$filters['page']) : 1;
        $perPage = isset($filters['per_page']) ? max(1, (int)$filters['per_page']) : 10;

        $where = [];
        if ($q !== '') {
            $escaped = sanitizeData('%' . $q . '%');
            $where[] = "m.title LIKE '" . $escaped . "'";
        }

        if ($provider !== '') {
            $where[] = 'm.provider = ' . $this->sqlValue($provider);
        }

        // Optional filter for meetings related to a specific course
        if ($courseIdFilter > 0) {
            $where[] = 'm.course_id = ' . $this->sqlValue($courseIdFilter);
        }

        if ($status !== '') {
            // status in DB stored in lowercase in many places; allow case-insensitive match
            $where[] = 'LOWER(m.status) = ' . $this->sqlValue(strtolower($status));
        }

        // only the current tenant's meetings (main site: untenanted ones)
        $tenantScope = getTenantQuery('%lms_tangerinelive_meeting', 'm');
        if ($tenantScope !== '') {
            $where[] = '1 = 1' . $tenantScope;
        }

        $whereSql = '';
        if (!empty($where)) {
            $whereSql = ' WHERE ' . implode(' AND ', $where);
        }

        $items = [];

        // Determine which user to check access for. Allow override via filters['user_id'].
        $currentUser = \Tangerine365\lib\Tangerine365User::getCurrentUser();
        $currentUserId = isset($filters['user_id']) && (int)$filters['user_id'] > 0
            ? (int)$filters['user_id']
            : ($currentUser ? (int)$currentUser->getIdST() : 0);

        // Fetch all meeting ids that match basic filters so we can apply access checks in PHP
        $idsQuery = 'SELECT m.id FROM %lms_tangerinelive_meeting AS m' . $whereSql . ' ORDER BY m.start_time DESC';
        $idsRes = sql_query($idsQuery);
        $filteredIds = [];
        if ($idsRes) {
            while ($idRow = sql_fetch_assoc($idsRes)) {
                $mid = isset($idRow['id']) ? (int)$idRow['id'] : 0;
                if ($mid <= 0) {
                    continue;
                }

                // keep only meetings accessible to current user
                if ($this->canAccessMeeting($mid, $currentUserId)) {
                    $filteredIds[] = $mid;
                }
            }
        }

        $total = count($filteredIds);

        $offset = ($page - 1) * $perPage;

        // If there are no accessible meetings, return empty result early
        if ($total === 0) {
            $pagination = [
                'total' => 0,
                'per_page' => $perPage,
                'current_page' => $page,
                'total_pages' => 0,
            ];

            return ['items' => [], 'pagination' => $pagination];
        }

        // Slice the IDs for the requested page
        $pageIds = array_slice($filteredIds, $offset, $perPage);

        // Build query to fetch meeting rows for page ids
        $providers = $this->getProvidersCatalog();
        $itemsQuery = 'SELECT m.*, COUNT(a.id) AS attendees
            FROM %lms_tangerinelive_meeting AS m
            LEFT JOIN %lms_tangerinelive_meeting_attendance AS a ON a.meeting_id = m.id'
            . ' WHERE m.id IN (' . implode(',', array_map('intval', $pageIds)) . ')'
            . ' GROUP BY m.id'
            . ' ORDER BY m.start_time DESC';

        $result = sql_query($itemsQuery);
        if (!$result) {
            $pagination = [
                'total' => $total,
                'per_page' => $perPage,
                'current_page' => $page,
                'total_pages' => $total > 0 ? (int)ceil($total / $perPage) : 0,
            ];

            return ['items' => [], 'pagination' => $pagination];
        }

        while ($row = sql_fetch_assoc($result)) {
            $providerKey = isset($row['provider']) ? (string)$row['provider'] : '';
            $statusLabel = isset($row['status']) ? (string)$row['status'] : 'scheduled';
            $meetingType = isset($row['meeting_type']) ? ucfirst((string)$row['meeting_type']) : 'General';
            $meetingTimezone = isset($row['timezone']) ? (string)$row['timezone'] : 'UTC';
            $providerMeetingId = isset($row['provider_meeting_id']) ? (string)$row['provider_meeting_id'] : '';

            $accessMode = isset($row['access_mode']) ? (string)$row['access_mode'] : 'organization';
            $accessLabelMap = [
                'course_enrollment' => 'Course Enrollment',
                'restricted_participants' => 'Restricted Participants',
                'organization' => 'Organization',
            ];

            $items[] = [
                'id' => (int)$row['id'],
                'title' => isset($row['title']) ? (string)$row['title'] : '',
                'description' => isset($row['description']) ? (string)$row['description'] : '',
                'provider' => isset($providers[$providerKey]) ? $providers[$providerKey] : ucfirst($providerKey),
                'provider_key' => $providerKey,
                'type' => $meetingType,
                'status' => $statusLabel,
                'start' => $this->formatMeetingDate(isset($row['start_time']) ? $row['start_time'] : null, $meetingTimezone),
                'duration' => $this->formatDurationAsHumanReadable(isset($row['scheduled_duration_minutes']) ? (int)$row['scheduled_duration_minutes'] : 0),
                'access' => isset($accessLabelMap[$accessMode]) ? $accessLabelMap[$accessMode] : ucfirst(str_replace('_', ' ', $accessMode)),
                'join_url' => $this->generateMeetingJoinUrl($providerMeetingId),
                'attendees' => (int)$row['attendees'],
                'creator_id' => isset($row['creator_id']) ? (int)$row['creator_id'] : 0,
            ];
        }

        $pagination = [
            'total' => $total,
            'per_page' => $perPage,
            'current_page' => $page,
            'total_pages' => $total > 0 ? (int)ceil($total / $perPage) : 0,
        ];

        return ['items' => $items, 'pagination' => $pagination];
    }

    public function getMeetingAccessList($meetingId): array
    {
        $meetingId = (int)$meetingId;
        if ($meetingId <= 0) {
            return [];
        }

        $query = 'SELECT access_idst, access_type, created_by, created_at FROM %lms_tangerinelive_meeting_access WHERE meeting_id = ' . $meetingId . ' ORDER BY created_at DESC';
        $result = sql_query($query);
        if (!$result) {
            return [];
        }

        $records = [];
        while ($row = sql_fetch_assoc($result)) {
            $idst = isset($row['access_idst']) ? (int)$row['access_idst'] : 0;
            $accessType = $this->normalizeAccessType((string)($row['access_type'] ?? 'user'));

            $records[] = [
                'user_id' => $idst,
                'access_type' => $accessType,
                'access_type_label' => $this->getAccessTypeLabel($accessType),
                'label' => $this->resolveAccessLabel($idst, $accessType),
                'created_by' => isset($row['created_by']) ? (int)$row['created_by'] : 0,
                'created_at' => isset($row['created_at']) ? (string)$row['created_at'] : '',
            ];
        }

        return $records;
    }

    public function canAccessMeeting(int $meetingId, ?int $userId = null, bool $allowCreator = true, bool $allowSuperAdmin = true): bool
    {
        $meeting = $this->getMeetingById($meetingId);
        if (empty($meeting)) {
            return false;
        }

        $currentUser = null;

        if ($userId === null) {
            $currentUser = \Tangerine365\lib\Tangerine365User::getCurrentUser();
            $userId = $currentUser ? (int)$currentUser->getIdST() : 0;
            $arrst = $currentUser ? $currentUser->getArrSt() : [];
        } else {
            $userId = (int)$userId;
            $user = $this->acl_man->getUser($userId, null);
            if (empty($user) || empty($user['userid'])) {
                return false;
            }
            $currentUser = new \Tangerine365\lib\Tangerine365User($user['userid']);
            $arrst = $currentUser->getArrSt();
        }

        if ($userId <= 0) {
            return false;
        }

        if ($allowCreator && $userId === (int)$meeting['creator_id']) {
            return true;
        }

        if ($allowSuperAdmin && $currentUser && $this->superAdminReachesMeeting($meeting, $currentUser, $userId)) {
            return true;
        }

        $accessList = $this->getAccessList((int)$meeting['id']);
        if (!empty($accessList)) {
            $arrst = array_map('strval', $arrst);
            $accessList = array_map('strval', $accessList);

            return !empty(array_intersect($arrst, $accessList));
        }

        $accessMode = strtolower(trim((string)($meeting['access_mode'] ?? 'organization')));
        switch ($accessMode) {
            case 'course_enrollment':
                $courseId = (int)($meeting['course_id'] ?? 0);
                return $courseId > 0 && $this->userIsEnrolledInCourse($userId, $courseId);

            case 'restricted_participants':
                return false;

            case 'organization':
            default:
                return $this->isMeetingTenantAccessible($meeting, $userId);
        }
    }

    protected function isMeetingTenantAccessible(array $meeting, int $userId): bool
    {
        if (!isCloudInstance()) {
            return true;
        }

        // a meeting belongs to the tenant that created it; main-site meetings (no tenant) only to main-site users
        $meetingTenantId = isset($meeting['tenant_id']) ? (int)$meeting['tenant_id'] : 0;
        $userTenantId = (int)\TenantContext::getTenantIdForUser($userId);

        return $userTenantId === $meetingTenantId;
    }

    public function canManageMeeting(int $meetingId, ?int $userId = null): bool
    {
        $meeting = $this->getMeetingById($meetingId);
        if (empty($meeting)) {
            return false;
        }

        if ($userId === null) {
            $currentUser = \Tangerine365\lib\Tangerine365User::getCurrentUser();
            $userId = $currentUser ? (int)$currentUser->getIdST() : 0;
        } else {
            $userId = (int)$userId;
        }

        if ($userId <= 0) {
            return false;
        }

        if ($userId === (int)$meeting['creator_id']) {
            return true;
        }

        return $this->superAdminReachesMeeting($meeting, \Tangerine365\lib\Tangerine365User::getCurrentUser(), $userId);
    }

    /**
     * A Super Administrator may open and manage the meetings of their own tenant; only the base Super Administrator
     * (no tenant, or a designated 1Gov Super Administrator in the platform scope) reaches every tenant's meetings.
     */
    protected function superAdminReachesMeeting(array $meeting, \Tangerine365\lib\Tangerine365User $user, int $userId): bool
    {
        return $user->isSuperAdmin() && (!$user->isTenantUser() || $this->isMeetingTenantAccessible($meeting, $userId));
    }

    protected function userIsEnrolledInCourse(int $userId, int $courseId): bool
    {
        if ($userId <= 0 || $courseId <= 0) {
            return false;
        }

        require_once _lms_ . '/lib/lib.course_managment.php';
        $courseMan = new Man_Course();
        $userCourses = $courseMan->getUserCourses($userId);

        return is_array($userCourses) && isset($userCourses[$courseId]);
    }

    public function addMeetingAccess($meetingId, $userId, $createdBy = 0, $accessType = 'user'): bool
    {
        $meetingId = (int)$meetingId;
        $userId = (int)$userId;
        $createdBy = (int)$createdBy;
        $accessType = $this->normalizeAccessType((string)$accessType);
        if ($meetingId <= 0 || $userId <= 0) {
            return false;
        }

        $query = 'INSERT INTO %lms_tangerinelive_meeting_access (meeting_id, access_idst, access_type, created_by) VALUES ('
            . $meetingId . ', ' . $userId . ', ' . $this->sqlValue($accessType) . ', ' . $createdBy . ')';

        return (bool)sql_query($query);
    }

    public function removeMeetingAccess($meetingId, $userId, $accessType = 'user'): bool
    {
        $meetingId = (int)$meetingId;
        $userId = (int)$userId;
        $accessType = $this->normalizeAccessType((string)$accessType);
        if ($meetingId <= 0 || $userId <= 0) {
            return false;
        }

        $query = 'DELETE FROM %lms_tangerinelive_meeting_access WHERE meeting_id = ' . $meetingId . ' AND access_idst = ' . $userId . ' AND access_type = ' . $this->sqlValue($accessType);
        return (bool)sql_query($query);
    }

    public function removeBulkParticipants($meetingId, array $participantIds): array
    {
        $meetingId = (int)$meetingId;
        if ($meetingId <= 0) {
            return [
                'success' => false,
                'message' => 'Invalid meeting ID.',
                'removed_count' => 0,
            ];
        }

        if (empty($participantIds)) {
            return [
                'success' => false,
                'message' => 'No participants provided.',
                'removed_count' => 0,
            ];
        }

        // Filter and validate participant IDs
        $validIds = [];
        foreach ($participantIds as $id) {
            $id = (int)$id;
            if ($id > 0) {
                $validIds[] = $id;
            }
        }

        if (empty($validIds)) {
            return [
                'success' => false,
                'message' => 'No valid participant IDs provided.',
                'removed_count' => 0,
            ];
        }

        // Remove duplicates and maintain array values
        $validIds = array_values(array_unique($validIds));

        // Build the DELETE query
        $idList = implode(',', $validIds);
        $query = 'DELETE FROM %lms_tangerinelive_meeting_access WHERE meeting_id = ' . $meetingId . ' AND access_idst IN (' . $idList . ')';

        $result = sql_query($query);
        if (!$result) {
            return [
                'success' => false,
                'message' => 'Failed to remove participants from the meeting.',
                'removed_count' => 0,
            ];
        }

        // Get the number of affected rows
        $affectedRows = sql_affected_rows();

        return [
            'success' => true,
            'message' => 'Participants removed successfully.',
            'removed_count' => (int)$affectedRows,
        ];
    }

    public function getMeetingAttendance($meetingId): array
    {
        $meetingId = (int)$meetingId;
        if ($meetingId <= 0) {
            return [];
        }

        $query = 'SELECT user_id, provider_participant_id, role, joined_at, left_at, total_duration_minutes, created_at FROM %lms_tangerinelive_meeting_attendance WHERE meeting_id = ' . $meetingId . ' ORDER BY joined_at DESC';
        $result = sql_query($query);
        if (!$result) {
            return [];
        }

        $attendance = [];
        while ($row = sql_fetch_assoc($result)) {
            $uid = isset($row['user_id']) ? (int)$row['user_id'] : 0;
            $user = null;
            try {
                $user = $this->acl_man->getUser($uid, null);
            } catch (\Throwable $e) {
                $user = null;
            }

            $label = $user ? ($user['firstname'] . ' ' . $user['lastname']) : ('#' . $uid);

            $attendance[] = [
                'user_id' => $uid,
                'user_label' => $label,
                'provider_participant_id' => $row['provider_participant_id'] ?? '',
                'role' => $row['role'] ?? '',
                'joined_at' => $row['joined_at'] ?? '',
                'left_at' => $row['left_at'] ?? '',
                'total_duration_minutes' => isset($row['total_duration_minutes']) ? (int)$row['total_duration_minutes'] : 0,
                'created_at' => $row['created_at'] ?? '',
            ];
        }

        return $attendance;
    }

    /**
     * URL of the official provider logo asset (shared with the admin provider-config UI).
     */
    public function getProviderIconUrl(string $provider): string
    {
        $provider = strtolower(trim($provider));
        $files = [
            self::PROVIDER_JITSI => 'jitsi.svg',
            self::PROVIDER_ZOOM => 'zoom.svg',
            self::PROVIDER_MSTEAMS => 'microsoft-teams.svg',
        ];

        $file = $files[$provider] ?? null;
        if ($file === null) {
            return '';
        }

        return \Tangerine365\lib\Get::rel_path('base')
            . '/plugins/Tangerinelive/Features/appLms/admin/views/tangerinelive/images/providers/' . $file;
    }

    /**
     * Aggregate stats for the Attendance tab (Total Attendees / Avg Duration / First Joined / Last Left).
     * Pure aggregation over an already-fetched getMeetingAttendance() result — no additional query.
     */
    public function summarizeAttendance(array $attendance): array
    {
        $summary = [
            'total_attendees' => count($attendance),
            'avg_duration_minutes' => 0,
            'first_joined_at' => null,
            'first_joined_label' => null,
            'last_left_at' => null,
            'last_left_label' => null,
        ];

        if (empty($attendance)) {
            return $summary;
        }

        $durationSum = 0;
        $durationCount = 0;

        foreach ($attendance as $row) {
            $joinedAt = (string)($row['joined_at'] ?? '');
            if ($joinedAt !== '' && ($summary['first_joined_at'] === null || $joinedAt < $summary['first_joined_at'])) {
                $summary['first_joined_at'] = $joinedAt;
                $summary['first_joined_label'] = $row['user_label'] ?? '';
            }

            $leftAt = (string)($row['left_at'] ?? '');
            if ($leftAt !== '' && ($summary['last_left_at'] === null || $leftAt > $summary['last_left_at'])) {
                $summary['last_left_at'] = $leftAt;
                $summary['last_left_label'] = $row['user_label'] ?? '';
            }

            if (isset($row['total_duration_minutes']) && (int)$row['total_duration_minutes'] > 0) {
                $durationSum += (int)$row['total_duration_minutes'];
                $durationCount++;
            }
        }

        if ($durationCount > 0) {
            $summary['avg_duration_minutes'] = (int)round($durationSum / $durationCount);
        }

        return $summary;
    }

    public function getMeetingsSummary()
    {
        $summary = [
            'totalMeetings' => 0,
            'liveSessions' => 0,
            'upcoming' => 0,
            'participants' => 0,
        ];

        $scope = getTenantQuery('%lms_tangerinelive_meeting', 'm');

        $totals = sql_query('SELECT COUNT(*) AS cnt FROM %lms_tangerinelive_meeting AS m WHERE 1 = 1' . $scope);
        if ($totals && ($row = sql_fetch_assoc($totals))) {
            $summary['totalMeetings'] = (int)$row['cnt'];
        }

        $live = sql_query("SELECT COUNT(*) AS cnt FROM %lms_tangerinelive_meeting AS m WHERE m.status = 'live'" . $scope);
        if ($live && ($row = sql_fetch_assoc($live))) {
            $summary['liveSessions'] = (int)$row['cnt'];
        }

        $upcoming = sql_query("SELECT COUNT(*) AS cnt FROM %lms_tangerinelive_meeting AS m WHERE m.status = 'scheduled'" . $scope);
        if ($upcoming && ($row = sql_fetch_assoc($upcoming))) {
            $summary['upcoming'] = (int)$row['cnt'];
        }

        $participants = sql_query('SELECT COUNT(DISTINCT a.user_id) AS cnt FROM %lms_tangerinelive_meeting_attendance AS a'
            . ' JOIN %lms_tangerinelive_meeting AS m ON m.id = a.meeting_id WHERE 1 = 1' . $scope);
        if ($participants && ($row = sql_fetch_assoc($participants))) {
            $summary['participants'] = (int)$row['cnt'];
        }

        return $summary;
    }

    protected function formatMeetingDate($dateTime, string $displayTimezone = 'UTC')
    {
        if (empty($dateTime)) {
            return '-';
        }

        try {
            $dt = new \DateTime((string)$dateTime, new \DateTimeZone('UTC'));
            $dt->setTimezone(new \DateTimeZone($displayTimezone));
            return $dt->format('d M Y • g:i A');
        } catch (\Throwable $e) {
            // fallback
        }

        $timestamp = strtotime((string)$dateTime);
        if ($timestamp === false || $timestamp < 0) {
            return (string)$dateTime;
        }

        return date('d M Y • g:i A', $timestamp);
    }

    public function formatMeetingDateTime(string $dateTime, string $displayTimezone = 'UTC'): string
    {
        return $this->formatMeetingDate($dateTime, $displayTimezone);
    }

    public function formatMeetingTime(string $dateTime, string $displayTimezone = 'UTC'): string
    {
        if (empty($dateTime)) {
            return '-';
        }

        try {
            $dt = new \DateTime((string)$dateTime, new \DateTimeZone('UTC'));
            $dt->setTimezone(new \DateTimeZone($displayTimezone));
            return $dt->format('g:i A');
        } catch (\Throwable $e) {
            // fallback
        }

        $timestamp = strtotime((string)$dateTime);
        if ($timestamp === false || $timestamp < 0) {
            return (string)$dateTime;
        }

        return date('g:i A', $timestamp);
    }

    public function formatDurationAsHumanReadable(int $minutes): string
    {
        $minutes = (int)$minutes;
        if ($minutes <= 0) {
            return '0 minutes';
        }

        $hours = (int)floor($minutes / 60);
        $mins = $minutes % 60;

        $parts = [];
        if ($hours > 0) {
            $parts[] = $hours . ' ' . ($hours === 1 ? 'hour' : 'hours');
        }

        if ($mins > 0) {
            $parts[] = $mins . ' ' . ($mins === 1 ? 'minute' : 'minutes');
        }

        return implode(' ', $parts);
    }

    protected function normalizeAccessType(string $accessType): string
    {
        $accessType = strtolower(trim($accessType));
        $allowedTypes = ['user', 'group', 'orgchart', 'fncrole'];

        return in_array($accessType, $allowedTypes, true) ? $accessType : 'user';
    }

    protected function getAccessTypeLabel(string $accessType): string
    {
        switch ($this->normalizeAccessType($accessType)) {
            case 'group':
                return 'Group';
            case 'orgchart':
                return 'Org Chart';
            case 'fncrole':
                return 'Role';
            case 'user':
            default:
                return 'User';
        }
    }

    protected function resolveAccessLabel(int $idst, string $accessType): string
    {
        $idst = (int)$idst;
        if ($idst <= 0) {
            return '#0';
        }

        $accessType = $this->normalizeAccessType($accessType);

        switch ($accessType) {
            case 'group':
                return $this->resolveGroupLabel($idst);
            case 'orgchart':
                return $this->resolveOrgChartLabel($idst);
            case 'fncrole':
                return $this->resolveFunctionalRoleLabel($idst);
            case 'user':
            default:
                return $this->resolveUserLabel($idst);
        }
    }

    protected function resolveUserLabel(int $idst): string
    {
        try {
            $user = $this->acl_man->getUser($idst, null);
        } catch (\Throwable $e) {
            $user = null;
        }

        if (is_array($user)) {
            $firstName = trim((string)($user['firstname'] ?? ''));
            $lastName = trim((string)($user['lastname'] ?? ''));
            $label = trim($firstName . ' ' . $lastName);
            if ($label !== '') {
                return $label;
            }

            if (!empty($user['userid'])) {
                return (string)$user['userid'];
            }

            if (!empty($user['email'])) {
                return (string)$user['email'];
            }
        }

        return '#' . $idst;
    }

    protected function resolveGroupLabel(int $idst): string
    {
        try {
            $group = $this->acl_man->getGroup($idst, null);
        } catch (\Throwable $e) {
            $group = false;
        }

        if (is_array($group)) {
            $groupId = trim((string)($group[1] ?? ''));
            if ($groupId !== '') {
                $relativeId = $this->acl_man->relativeId($groupId);
                if ($relativeId !== '') {
                    return $relativeId;
                }
            }
        }

        return '#' . $idst;
    }

    protected function resolveOrgChartLabel(int $idst): string
    {
        try {
            $group = $this->acl_man->getGroup($idst, null);
        } catch (\Throwable $e) {
            $group = false;
        }

        if (is_array($group)) {
            $groupId = trim((string)($group[1] ?? ''));
            if ($groupId !== '') {
                $orgNodeId = $this->extractOrgChartNodeId($groupId);
                if ($orgNodeId > 0) {
                    $query = 'SELECT t1.code, t2.translation'
                        . ' FROM %adm_org_chart_tree AS t1'
                        . ' LEFT JOIN %adm_org_chart AS t2'
                        . ' ON (t1.idOrg = t2.id_dir AND t2.lang_code = ' . $this->sqlValue(\Lang::get()) . ')'
                        . ' WHERE t1.idOrg = ' . $orgNodeId;
                    $result = sql_query($query);
                    if ($result && ($row = sql_fetch_assoc($result))) {
                        $code = trim((string)($row['code'] ?? ''));
                        $translation = trim((string)($row['translation'] ?? ''));
                        $label = $translation !== '' ? $translation : '';
                        if ($code !== '') {
                            $label = $label;
                        }

                        $label = trim($label);
                        if ($label !== '') {
                            return $label;
                        }
                    }
                }

                $relativeId = $this->acl_man->relativeId($groupId);
                if ($relativeId !== '') {
                    return $relativeId;
                }
            }
        }

        return '#' . $idst;
    }

    protected function extractOrgChartNodeId(string $groupId): int
    {
        $groupId = trim($groupId);
        if ($groupId === '') {
            return 0;
        }

        if (preg_match('~^/(?:ocd_|oc_)(\d+)$~', $groupId, $matches)) {
            return (int)$matches[1];
        }

        return 0;
    }

    protected function resolveFunctionalRoleLabel(int $idst): string
    {
        require_once _adm_ . '/models/FunctionalrolesAdm.php';
        $functionalRoleModel = new FunctionalrolesAdm();

        try {
            $roleName = $functionalRoleModel->getFunctionalRoleName($idst);
        } catch (\Throwable $e) {
            $roleName = '';
        }

        if (trim($roleName) !== '') {
            return $roleName;
        }

        try {
            $group = $this->acl_man->getGroup($idst, null);
        } catch (\Throwable $e) {
            $group = false;
        }

        if (is_array($group)) {
            $description = trim((string)($group['description'] ?? ''));
            if ($description !== '') {
                return $description;
            }

            $groupId = trim((string)($group['groupid'] ?? ''));
            if ($groupId !== '') {
                $relativeId = $this->acl_man->relativeId($groupId);
                if ($relativeId !== '') {
                    return $relativeId;
                }
            }
        }

        return '#' . $idst;
    }

    public function accessList($meeting_id)
    {
        $meetingId = (int)$meeting_id;
        if ($meetingId <= 0) {
            return [];
        }

        $query = 'SELECT access_idst FROM %lms_tangerinelive_meeting_access WHERE meeting_id = ' . $meetingId;
        $result = sql_query($query);
        if (!$result) {
            return [];
        }

        $records = [];
        while ($row = sql_fetch_assoc($result)) {
            $idst = isset($row['access_idst']) ? (int)$row['access_idst'] : 0;
            if ($idst > 0) {
                $records[] = $idst;
            }
        }

        return $records;
    }

    protected function normalizeAccessSelection($selection): array
    {
        $normalized = [
            'user' => [],
            'group' => [],
            'orgchart' => [],
            'fncrole' => [],
        ];

        if (!is_array($selection)) {
            return $normalized;
        }

        $hasTypedBuckets = false;
        foreach (array_keys($normalized) as $bucketName) {
            if (array_key_exists($bucketName, $selection)) {
                $hasTypedBuckets = true;
                break;
            }
        }

        if ($hasTypedBuckets) {
            foreach ($normalized as $bucketName => $values) {
                if (!isset($selection[$bucketName]) || !is_array($selection[$bucketName])) {
                    continue;
                }

                foreach ($selection[$bucketName] as $idst) {
                    $idst = (int)$idst;
                    if ($idst > 0) {
                        $normalized[$bucketName][] = $idst;
                    }
                }
            }
        } else {
            foreach ($selection as $idst) {
                $idst = (int)$idst;
                if ($idst > 0) {
                    $normalized['user'][] = $idst;
                }
            }
        }

        foreach ($normalized as $bucketName => $values) {
            $normalized[$bucketName] = array_values(array_unique($values));
        }

        return $normalized;
    }

    protected function getCurrentAccessSelection($meetingId): array
    {
        $meetingId = (int)$meetingId;
        $selection = [
            'user' => [],
            'group' => [],
            'orgchart' => [],
            'fncrole' => [],
        ];

        if ($meetingId <= 0) {
            return $selection;
        }

        $query = 'SELECT access_idst, access_type FROM %lms_tangerinelive_meeting_access WHERE meeting_id = ' . $meetingId;
        $result = sql_query($query);
        if (!$result) {
            return $selection;
        }

        while ($row = sql_fetch_assoc($result)) {
            $idst = isset($row['access_idst']) ? (int)$row['access_idst'] : 0;
            if ($idst <= 0) {
                continue;
            }

            $accessType = $this->normalizeAccessType((string)($row['access_type'] ?? 'user'));
            $selection[$accessType][] = $idst;
        }

        foreach ($selection as $bucketName => $values) {
            $selection[$bucketName] = array_values(array_unique($values));
        }

        return $selection;
    }

    protected function getMeetings($meetingId): array
    {
        $meeting = $this->getMeetingById($meetingId);
        if (empty($meeting) || !is_array($meeting)) {
            return [];
        }

        $startTime = isset($meeting['start_time']) ? trim((string)$meeting['start_time']) : '';
        $timezone = isset($meeting['timezone']) && $meeting['timezone'] !== '' ? (string)$meeting['timezone'] : 'UTC';

        $meetingDate = '';
        $meetingTime = '';
        if ($startTime !== '') {
            try {
                $dt = new \DateTime($startTime, new \DateTimeZone('UTC'));
                $dt->setTimezone(new \DateTimeZone($timezone));
                $meetingDate = $dt->format('Y-m-d');
                $meetingTime = $dt->format('H:i');
            } catch (\Throwable $e) {
                $timestamp = strtotime($startTime);
                if ($timestamp !== false) {
                    $meetingDate = date('Y-m-d', $timestamp);
                    $meetingTime = date('H:i', $timestamp);
                }
            }
        }

        $providerMeetingId = isset($meeting['provider_meeting_id']) ? (string)$meeting['provider_meeting_id'] : '';
        $meetingLink = isset($meeting['provider_meeting_url']) ? (string)$meeting['provider_meeting_url'] : '';

        if ($meetingLink === '' && $providerMeetingId !== '') {
            $meetingLink = $this->generateMeetingJoinUrl($providerMeetingId);
        }

        return [
            'meeting_date' => $meetingDate,
            'meeting_time' => $meetingTime,
            'meeting_id' => $providerMeetingId !== '' ? $providerMeetingId : (string)$meeting['id'],
            'meeting_link' => $meetingLink,
        ];
    }

    public function updateAccessList($meetingId, $newSelection)
    {
        $meetingId = (int)$meetingId;

        if ($meetingId <= 0) {
            return false;
        }

        $newSelection = $this->normalizeAccessSelection($newSelection);
        $oldSelection = $this->getCurrentAccessSelection($meetingId);

        $currentUser = \Tangerine365\lib\Tangerine365User::getCurrentUser();
        $createdBy = $currentUser ? (int)$currentUser->getIdSt() : 0;

        $sendNotification = false;

        $meetingInfo = null;

        if ($sendNotification) {
            $meetingInfo = $this->getMeetings($meetingId);
        }

        $re = true;

        // Ensure removed access types are also processed
        $allAccessTypes = array_unique(
            array_merge(
                array_keys($newSelection),
                array_keys($oldSelection)
            )
        );

        // Optional transaction support
        $db = \Tangerine365\db\DbConn::getInstance();
        $db->start_transaction();

        try {

            foreach ($allAccessTypes as $accessType) {

                $newUsers = isset($newSelection[$accessType]) && is_array($newSelection[$accessType])
                    ? $newSelection[$accessType]
                    : [];

                $oldUsers = isset($oldSelection[$accessType]) && is_array($oldSelection[$accessType])
                    ? $oldSelection[$accessType]
                    : [];

                $addUsers = array_values(array_diff($newUsers, $oldUsers));
                $delUsers = array_values(array_diff($oldUsers, $newUsers));

                // Add new access
                foreach ($addUsers as $idst) {

                    $result = $this->addMeetingAccess(
                        $meetingId,
                        (int)$idst,
                        $createdBy,
                        $accessType
                    );

                    if (!$result) {
                        $re = false;
                        throw new Exception('Failed to add meeting access.');
                    }

                    // Send notification if enabled
                    if ($accessType === 'user' && $sendNotification) {

                        $user = $this->acl_man->getUser($idst, null);
                        if (!empty($user)) {
                            $templateCode = 'VIDEO_CONFERENCE_ASSIGN';
                            $mailTemplateHandler = new MailTemplateHandler();
                            $templateDet = $mailTemplateHandler->getTemplate($templateCode);
                            $tmpbody = '';
                            $subject = 'Invitation to Video Conferencing Meeting';
                            $sender = null;

                            if (!empty($templateDet)) {
                                $tmpbody = $templateDet['body'];
                                $subject = $templateDet['subject'];
                            }

                            $bodyElArray = [
                                'userid' => $this->acl_man->relativeId($user['userid']),
                                'firstname' => $user['firstname'],
                                'lastname' => $user['lastname'],
                                'date' => $meetingInfo['meeting_date'] ?? '',
                                'time' => $meetingInfo['meeting_time'] ?? '',
                                'meeting_id' => $meetingInfo['meeting_id'] ?? '',
                                'meeting_link' => $meetingInfo['meeting_link'] ?? '',
                            ];

                            $body = HelperTool::shortCodeReplacer($tmpbody, $bodyElArray);

                            $recipients = [
                                $idst => $user['email']
                            ];

                            $this->mailer->SendMail(
                                $recipients,
                                $subject,
                                $body,
                                $sender
                            );
                        }
                    }
                }

                // Remove deleted access
                foreach ($delUsers as $idst) {

                    $result = $this->removeMeetingAccess(
                        $meetingId,
                        (int)$idst,
                        $accessType
                    );

                    if (!$result) {
                        $re = false;
                        throw new Exception('Failed to remove meeting access.');
                    }
                }
            }

            $db->commit();

        } catch (Exception $e) {

            $db->rollback();

            // Optional debug log
            // logDebugData([
            //     'meeting_id' => $meetingId,
            //     'error' => $e->getMessage()
            // ], 'updateAccessList', true);

            return false;
        }

        return $re;
    }

    public function getAccessList($resourceId): array
    {
        return $this->accessList($resourceId);
    }

    public function setAccessList($resourceId, array $selection): bool
    {
        $result = $this->updateAccessList($resourceId, $selection);
        return $result == true;
    }

    /**
     * Record when a user joins the meeting
     * Preserves original joined_at on rejoin, tracks sessions separately
     *
     * @param int $meetingId
     * @param int $userId
     * @param string $timestamp ISO 8601 timestamp
     * @param string $participantId Provider participant ID
     * @return bool
     */
    public function recordUserJoined(int $meetingId, int $userId, string $timestamp = '', string $participantId = ''): bool
    {
        if ($meetingId <= 0 || $userId <= 0) {
            return false;
        }

        $joinedAt = $this->normalizeAttendanceTimestampForMeeting($meetingId, $timestamp);
        $nowInMeetingTimezone = $this->normalizeAttendanceTimestampForMeeting($meetingId);
        // Check if attendance record already exists
        $checkQuery = 'SELECT id, joined_at, left_at FROM %lms_tangerinelive_meeting_attendance 
                       WHERE meeting_id = ' . (int)$meetingId . ' AND user_id = ' . (int)$userId;
        $checkRes = sql_query($checkQuery);
        $attendanceRecord = null;

        if ($checkRes && $row = sql_fetch_assoc($checkRes)) {
            $attendanceRecord = [
                'id' => (int)$row['id'],
                'joined_at' => $row['joined_at'],
                'left_at' => $row['left_at']
            ];
        }

        if ($attendanceRecord) {
            // User already has an attendance record

            // Check if this is a rejoin (left_at is set)
            if (!empty($attendanceRecord['left_at'])) {
                // This is a rejoin - create a new session record
                $sessionNumber = $this->getNextSessionNumber($meetingId, $userId);
                $this->createJoinSession($meetingId, $userId, $sessionNumber, $joinedAt, $participantId, $nowInMeetingTimezone);

                // Update attendance record but preserve original joined_at, clear left_at
                $updateQuery = 'UPDATE %lms_tangerinelive_meeting_attendance 
                                SET left_at = NULL, 
                                    provider_participant_id = ' . $this->sqlValue($participantId) . ',
                                    updated_at = ' . $this->sqlValue($nowInMeetingTimezone) . '
                                WHERE id = ' . $attendanceRecord['id'];
                return (bool)sql_query($updateQuery);
            } else {
                // First join, just update participant ID
                $updateQuery = 'UPDATE %lms_tangerinelive_meeting_attendance 
                                SET provider_participant_id = ' . $this->sqlValue($participantId) . ',
                                    updated_at = ' . $this->sqlValue($nowInMeetingTimezone) . '
                                WHERE id = ' . $attendanceRecord['id'];
                return (bool)sql_query($updateQuery);
            }
        } else {
            // Create new attendance record (first join)
            $insertQuery = 'INSERT INTO %lms_tangerinelive_meeting_attendance 
                            (meeting_id, user_id, provider_participant_id, joined_at, created_at, updated_at)
                            VALUES (' . (int)$meetingId . ', ' . (int)$userId . ', ' . $this->sqlValue($participantId) . ', 
                                    ' . $this->sqlValue($joinedAt) . ',
                                    ' . $this->sqlValue($nowInMeetingTimezone) . ', ' . $this->sqlValue($nowInMeetingTimezone) . ')';

            if (sql_query($insertQuery)) {
                // Create first session record
                $this->createJoinSession($meetingId, $userId, 1, $joinedAt, $participantId, $nowInMeetingTimezone);
                return true;
            }

            return false;
        }
    }

    /**
     * Get the next session number for a user in a meeting
     *
     * @param int $meetingId
     * @param int $userId
     * @return int
     */
    protected function getNextSessionNumber(int $meetingId, int $userId): int
    {
        $query = 'SELECT MAX(session_number) as max_session FROM %lms_tangerinelive_meeting_sessions 
                  WHERE meeting_id = ' . (int)$meetingId . ' AND user_id = ' . (int)$userId;
        $result = sql_query($query);

        if ($result && $row = sql_fetch_assoc($result)) {
            $maxSession = isset($row['max_session']) ? (int)$row['max_session'] : 0;
            return $maxSession + 1;
        }

        return 1;
    }

    /**
     * Create a new join session record
     *
     * @param int $meetingId
     * @param int $userId
     * @param int $sessionNumber
     * @param string $joinedAt
     * @param string $participantId
     * @param string $nowInMeetingTimezone
     * @return bool
     */
    protected function createJoinSession(int $meetingId, int $userId, int $sessionNumber, string $joinedAt, string $participantId, string $nowInMeetingTimezone): bool
    {
        $query = 'INSERT INTO %lms_tangerinelive_meeting_sessions 
                  (meeting_id, user_id, session_number, provider_participant_id, joined_at, created_at, updated_at)
                  VALUES (' . (int)$meetingId . ', ' . (int)$userId . ', ' . (int)$sessionNumber . ', '
                  . $this->sqlValue($participantId) . ', '
                  . $this->sqlValue($joinedAt) . ', '
                  . $this->sqlValue($nowInMeetingTimezone) . ', '
                  . $this->sqlValue($nowInMeetingTimezone) . ')';

        return (bool)sql_query($query);
    }

    protected function normalizeAttendanceTimestampForMeeting(int $meetingId, string $timestamp = ''): string
    {
        try {
            if ($timestamp !== '') {
                $dt = new \DateTimeImmutable($timestamp);
            } else {
                $dt = new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
            }
        } catch (\Throwable $e) {
            $dt = new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
        }

        return $dt->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s');
    }

    /**
     * Record when a user leaves the meeting
     * Updates session record and recalculates total duration
     *
     * @param int $meetingId
     * @param int $userId
     * @param string $timestamp ISO 8601 timestamp
     * @param string $participantId Provider participant ID
     * @return bool
     */
    public function recordUserLeft(int $meetingId, int $userId, string $timestamp = '', string $participantId = ''): bool
    {
        if ($meetingId <= 0 || $userId <= 0) {
            return false;
        }

        $leftAt = $this->normalizeAttendanceTimestampForMeeting($meetingId, $timestamp);
        $nowInMeetingTimezone = $this->normalizeAttendanceTimestampForMeeting($meetingId);

        // Get the current session (most recent session without left_at)
        $sessionQuery = 'SELECT id, joined_at FROM %lms_tangerinelive_meeting_sessions 
                         WHERE meeting_id = ' . (int)$meetingId . ' AND user_id = ' . (int)$userId . ' 
                         AND left_at IS NULL
                         ORDER BY session_number DESC LIMIT 1';
        $sessionRes = sql_query($sessionQuery);
        $sessionId = 0;
        $joinedAt = null;

        if ($sessionRes && $row = sql_fetch_assoc($sessionRes)) {
            $sessionId = (int)$row['id'];
            $joinedAt = $row['joined_at'];
        }

        // Calculate session duration
        $sessionDuration = 0;
        if (!empty($joinedAt)) {
            $joinedTime = strtotime($joinedAt);
            $leftTime = strtotime($leftAt);

            if ($joinedTime && $leftTime && $leftTime >= $joinedTime) {
                $sessionDuration = (int)(($leftTime - $joinedTime) / 60);
            }
        }

        // Update the session record
        if ($sessionId > 0) {
            $updateSessionQuery = 'UPDATE %lms_tangerinelive_meeting_sessions 
                                   SET left_at = ' . $this->sqlValue($leftAt) . ',
                                       duration_minutes = ' . (int)$sessionDuration . ',
                                       updated_at = ' . $this->sqlValue($nowInMeetingTimezone) . '
                                   WHERE id = ' . $sessionId;
            sql_query($updateSessionQuery);
        }

        // Get the attendance record
        $attendanceQuery = 'SELECT id, joined_at FROM %lms_tangerinelive_meeting_attendance 
                            WHERE meeting_id = ' . (int)$meetingId . ' AND user_id = ' . (int)$userId;
        $attendanceRes = sql_query($attendanceQuery);

        if (!$attendanceRes) {
            // If no attendance record exists, create one with left timestamp
            $insertQuery = 'INSERT INTO %lms_tangerinelive_meeting_attendance 
                            (meeting_id, user_id, provider_participant_id, left_at, created_at, updated_at)
                            VALUES (' . (int)$meetingId . ', ' . (int)$userId . ', ' . $this->sqlValue($participantId) . ', 
                                    ' . $this->sqlValue($leftAt) . ',
                                    ' . $this->sqlValue($nowInMeetingTimezone) . ', ' . $this->sqlValue($nowInMeetingTimezone) . ')';
            return (bool)sql_query($insertQuery);
        }

        $attendanceRow = sql_fetch_assoc($attendanceRes);
        $attendanceId = (int)($attendanceRow['id'] ?? 0);
        $attendanceJoinedAt = $attendanceRow['joined_at'] ?? null;

        if ($attendanceId <= 0) {
            // If no record exists, create one with left timestamp
            $insertQuery = 'INSERT INTO %lms_tangerinelive_meeting_attendance 
                            (meeting_id, user_id, provider_participant_id, left_at, created_at, updated_at)
                            VALUES (' . (int)$meetingId . ', ' . (int)$userId . ', ' . $this->sqlValue($participantId) . ', 
                                    ' . $this->sqlValue($leftAt) . ',
                                    ' . $this->sqlValue($nowInMeetingTimezone) . ', ' . $this->sqlValue($nowInMeetingTimezone) . ')';
            return (bool)sql_query($insertQuery);
        }

        // Calculate total duration across all sessions
        $totalDurationQuery = 'SELECT COALESCE(SUM(duration_minutes), 0) as total_duration 
                               FROM %lms_tangerinelive_meeting_sessions 
                               WHERE meeting_id = ' . (int)$meetingId . ' AND user_id = ' . (int)$userId . ' 
                               AND left_at IS NOT NULL';
        $totalRes = sql_query($totalDurationQuery);
        $totalMinutes = 0;

        if ($totalRes && $totalRow = sql_fetch_assoc($totalRes)) {
            $totalMinutes = (int)($totalRow['total_duration'] ?? 0);
        }

        // Update the attendance record with left_at, total duration and participant id
        $updateQuery = 'UPDATE %lms_tangerinelive_meeting_attendance 
                        SET left_at = ' . $this->sqlValue($leftAt) . ', 
                            total_duration_minutes = ' . (int)$totalMinutes . ',
                            provider_participant_id = ' . $this->sqlValue($participantId) . ',
                            updated_at = ' . $this->sqlValue($nowInMeetingTimezone) . '
                        WHERE id = ' . $attendanceId;

        return (bool)sql_query($updateQuery);
    }

    /**
     * Get all session records for a user in a meeting
     *
     * @param int $meetingId
     * @param int $userId
     * @return array
     */
    public function getUserSessionHistory(int $meetingId, int $userId): array
    {
        $meetingId = (int)$meetingId;
        $userId = (int)$userId;

        if ($meetingId <= 0 || $userId <= 0) {
            return [];
        }

        $query = 'SELECT id, session_number, provider_participant_id, joined_at, left_at, duration_minutes, created_at 
                  FROM %lms_tangerinelive_meeting_sessions 
                  WHERE meeting_id = ' . $meetingId . ' AND user_id = ' . $userId . '
                  ORDER BY session_number ASC';

        $result = sql_query($query);
        if (!$result) {
            return [];
        }

        $sessions = [];
        while ($row = sql_fetch_assoc($result)) {
            $sessions[] = [
                'id' => (int)$row['id'],
                'session_number' => (int)$row['session_number'],
                'provider_participant_id' => $row['provider_participant_id'] ?? '',
                'joined_at' => $row['joined_at'] ?? '',
                'left_at' => $row['left_at'] ?? null,
                'duration_minutes' => (int)($row['duration_minutes'] ?? 0),
                'created_at' => $row['created_at'] ?? '',
            ];
        }

        return $sessions;
    }

    /**
     * Get current active session for a user (session without left_at)
     *
     * @param int $meetingId
     * @param int $userId
     * @return array|null
     */
    public function getCurrentUserSession(int $meetingId, int $userId): ?array
    {
        $meetingId = (int)$meetingId;
        $userId = (int)$userId;

        if ($meetingId <= 0 || $userId <= 0) {
            return null;
        }

        $query = 'SELECT id, session_number, provider_participant_id, joined_at, duration_minutes, created_at 
                  FROM %lms_tangerinelive_meeting_sessions 
                  WHERE meeting_id = ' . $meetingId . ' AND user_id = ' . $userId . ' 
                  AND left_at IS NULL
                  ORDER BY session_number DESC LIMIT 1';

        $result = sql_query($query);
        if (!$result || !($row = sql_fetch_assoc($result))) {
            return null;
        }

        return [
            'id' => (int)$row['id'],
            'session_number' => (int)$row['session_number'],
            'provider_participant_id' => $row['provider_participant_id'] ?? '',
            'joined_at' => $row['joined_at'] ?? '',
            'duration_minutes' => (int)($row['duration_minutes'] ?? 0),
            'created_at' => $row['created_at'] ?? '',
        ];
    }

    /**
     * Check if user is on a rejoin (session_number > 1)
     *
     * @param int $meetingId
     * @param int $userId
     * @return bool
     */
    public function isUserRejoin(int $meetingId, int $userId): bool
    {
        $currentSession = $this->getCurrentUserSession($meetingId, $userId);
        return $currentSession && (int)$currentSession['session_number'] > 1;
    }

    /**
     * Get session statistics for reporting
     *
     * @param int $meetingId
     * @param int $userId
     * @return array
     */
    public function getUserSessionStats(int $meetingId, int $userId): array
    {
        $meetingId = (int)$meetingId;
        $userId = (int)$userId;

        if ($meetingId <= 0 || $userId <= 0) {
            return [
                'total_joins' => 0,
                'total_duration_minutes' => 0,
                'completed_sessions' => 0,
                'ongoing_sessions' => 0,
            ];
        }

        $query = 'SELECT 
                    COUNT(id) as total_sessions,
                    SUM(CASE WHEN left_at IS NOT NULL THEN 1 ELSE 0 END) as completed,
                    SUM(CASE WHEN left_at IS NULL THEN 1 ELSE 0 END) as ongoing,
                    COALESCE(SUM(CASE WHEN left_at IS NOT NULL THEN duration_minutes ELSE 0 END), 0) as total_duration
                  FROM %lms_tangerinelive_meeting_sessions 
                  WHERE meeting_id = ' . $meetingId . ' AND user_id = ' . $userId;

        $result = sql_query($query);
        if (!$result || !($row = sql_fetch_assoc($result))) {
            return [
                'total_joins' => 0,
                'total_duration_minutes' => 0,
                'completed_sessions' => 0,
                'ongoing_sessions' => 0,
            ];
        }

        return [
            'total_joins' => (int)($row['total_sessions'] ?? 0),
            'total_duration_minutes' => (int)($row['total_duration'] ?? 0),
            'completed_sessions' => (int)($row['completed'] ?? 0),
            'ongoing_sessions' => (int)($row['ongoing'] ?? 0),
        ];
    }

}
