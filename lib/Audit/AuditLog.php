<?php

namespace Tangerine365\lib\Audit;

/*
 * Tangerine365 - The E-Learning Suite
 *
 * Copyright (c) 2024 (Tangerine365)
 * https://www.tangerine365.com
 * License https://www.gnu.org/licenses/old-licenses/gpl-2.0.txt
 */

/**
 * Builds consistent activity audit events and dispatches them through the
 * existing `core.logger.activitylog` event (handled by the Tangerine365Logger
 * plugin when it is active).
 *
 * Every event keeps the legacy human readable `details` string (so old
 * consumers keep working) and adds structured `metadata` stored in the
 * existing core_auditlogs.metadata column:
 *
 *   {
 *     "schema": 1,
 *     "summary": "Course information updated",
 *     "result": "success|failed|denied",
 *     "resource": {"type": "course", "label": "Course", "id": "7622", "name": "...", "code": "..."},
 *     "related": [{"type": "user", "label": "User", "id": "12", "name": "jdoe"}],
 *     "related_total": 1,
 *     "changes": {"description": {"label": "Description", "old": "...", "new": "..."}},
 *     "context": {"Course Type": "elearning"},
 *     "outcomes": [{"key": "failed", "label": "Failed Users", "total": 2, "truncated": false,
 *                   "items": [{"type": "user", "label": "User", "id": "12030", "username": "peter", "reason": "subscription_failed"},
 *                             {"type": "user", "label": "User", "username": "unknownuser", "reason": "user_not_found"}]}]
 *   }
 *
 * "outcomes" groups the items of a bulk operation by result. An item without "id" could not be
 * resolved (e.g. an unknown username); no placeholder id is ever stored.
 *
 * Auditing is best effort: nothing in this class may break the business
 * operation that is being audited.
 */
final class AuditLog
{
    public const SCHEMA_VERSION = 1;

    public const RESULT_SUCCESS = 'success';
    public const RESULT_FAILED = 'failed';
    public const RESULT_DENIED = 'denied';
    /** some items succeeded and some failed (bulk operations); severity "warning" */
    public const RESULT_PARTIAL = 'partial';

    /**
     * Readable text for per-item outcome reason codes stored in "outcomes".
     */
    public const REASONS = [
        'already_enrolled' => 'Already enrolled',
        'user_not_found' => 'User not found',
        'invalid_csv_row' => 'Invalid CSV row (no username)',
        'subscription_failed' => 'Subscription failed',
        'subscription_limit_reached' => 'Administrator subscription limit reached',
        'unsubscription_failed' => 'Unsubscription failed',
        'not_enrolled' => 'Was not enrolled',
    ];

    public const REDACTED = '[redacted]';

    public const MAX_VALUE_LENGTH = 300;
    public const MAX_SUMMARY_LENGTH = 500;
    public const MAX_CHANGES = 60;
    public const MAX_RELATED = 50;
    public const MAX_DETAILS_LENGTH = 20000;
    public const MAX_METADATA_LENGTH = 30000;

    /**
     * Key names that must never have their value persisted. Matched against a
     * normalised (lower-case, non-alphanumerics folded to "_") key.
     */
    private const SENSITIVE_PATTERNS = [
        '/passw(or)?d/',                 // password, passwd, ldap_bind_password, password_confirm
        '/(^|_)(pass|pwd|pin)$/',        // pass, user_pwd (but not pass_min_char policy settings)
        '/(^|_)(pass|pwd)_?(confirm|confirmation|repeat|again|new|old)/',
        '/secret/',                      // sso_secret, client_secret, app_secret, totp_secret
        '/token$/',                      // sso_token, access_token, refresh_token (not max_tokens)
        '/(^|_)tokens?_(value|hash|key)/',
        '/api_?key/',                    // aichatbot_api_key, apikey
        '/(private|signing|encryption|access|secret)_?key/',
        '/(^|_)(otp|totp|hotp|mfa|2fa)(_|$)/',
        '/(^|_)(otp|totp)_?code/',
        '/(^|_)(authorization|bearer)(_|$)/',
        '/(^|_)auth_?code$/',            // rest_auth_code
        '/(^|_)(cookie|cookies|session|sessid|phpsessid|session_id)(_|$)/',
        '/(^|_)(security|autoregistration|activation|verification|reset|recovery)_?code$/',
        '/(^|_)salt$/',
        '/credential/',
        '/(^|_)(db|database)_(pass|user|host|password)/',
    ];

    /**
     * Fields that only track system bookkeeping. A change limited to these is
     * not an auditable edit (e.g. login updating lastenter).
     */
    public const TRACKING_FIELDS = [
        'lastenter', 'last_login_ip', 'updated_at', 'used_space', 'last_activity', 'lastaccess', 'last_access',
    ];

    /**
     * Records a successful/failed/denied activity event.
     *
     * @param string $action human readable action name shown in the Activity Logs list
     * @param array  $event  optional keys:
     *                       - resource   array  primary affected resource (see resource()/course()/user())
     *                       - related    array  list of secondary resources (users, courses...)
     *                       - related_total int total related items when the list was truncated
     *                       - related_label string label for the related list in the description
     *                       - changes    array  output of diff() or ['field' => ['old' => .., 'new' => ..]]
     *                       - context    array  extra label => value pairs (non sensitive)
     *                       - outcomes   array  [['key' => .., 'label' => .., 'items' => resource[], 'total' => int]]
     *                                           items per group are capped; total and truncated are kept
     *                       - summary    string one line description, defaults to the action
     *                       - result     string success|failed|denied
     *                       - severity   string overrides the severity derived from result
     *                       - event_type string machine readable type, e.g. course.updated
     *                       - category   string e.g. course, user, enrollment, settings
     *                       - details    string legacy description; generated when omitted
     *                       - userid     string actor fallback when no user is logged in (login failures)
     *                       - page_url   string
     */
    public static function record(string $action, array $event = []): bool
    {
        try {
            // a missing Events class (minimal CLI bootstraps) surfaces as an Error caught below
            $payload = self::buildPayload($action, $event);
            $payload['debuginfo'] = debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 3);
            \Events::trigger('core.logger.activitylog', $payload);

            return true;
        } catch (\Throwable $e) {
            return false;
        }
    }

    /**
     * Builds the event payload consumed by the core.logger.activitylog listener.
     * Pure function (no I/O) so it can be unit tested.
     */
    public static function buildPayload(string $action, array $event = []): array
    {
        $result = self::normaliseResult($event['result'] ?? self::RESULT_SUCCESS);
        $resource = !empty($event['resource']) && is_array($event['resource']) ? self::cleanResource($event['resource']) : null;
        // buildPayload is the single place the related list is capped
        $inputRelated = is_array($event['related'] ?? null) ? $event['related'] : [];
        $related = [];
        foreach (array_slice($inputRelated, 0, self::MAX_RELATED) as $item) {
            if (is_array($item) && ($clean = self::cleanResource($item))) {
                $related[] = $clean;
            }
        }
        $relatedTotal = max(count($related), (int)($event['related_total'] ?? count($inputRelated)));
        $changes = self::cleanChanges(is_array($event['changes'] ?? null) ? $event['changes'] : []);
        $context = array_filter(self::sanitize(is_array($event['context'] ?? null) ? $event['context'] : []), static function ($value) {
            return $value !== null && $value !== '' && $value !== [];
        });
        // encodeMetadata() never drops the summary, so it must be bounded here
        $summary = self::truncate(trim((string)($event['summary'] ?? $action)), self::MAX_SUMMARY_LENGTH);

        $metadata = ['schema' => self::SCHEMA_VERSION, 'summary' => $summary, 'result' => $result];
        if ($resource) {
            $metadata['resource'] = $resource;
        }
        if ($related) {
            $metadata['related'] = $related;
            $metadata['related_total'] = $relatedTotal;
            if (!empty($event['related_label'])) {
                $metadata['related_label'] = (string)$event['related_label'];
            }
        }
        if ($changes) {
            $metadata['changes'] = $changes;
        }
        if ($context) {
            $metadata['context'] = $context;
        }
        if ($outcomes = self::cleanOutcomes(is_array($event['outcomes'] ?? null) ? $event['outcomes'] : [])) {
            $metadata['outcomes'] = $outcomes;
        }

        $details =isset($event['details']) ? (string)$event['details'] : self::describe($metadata);

        $payload = [
            'action' => $action,
            'details' => self::truncate($details, self::MAX_DETAILS_LENGTH),
            'page_url' => (string)($event['page_url'] ?? ($_SERVER['HTTP_REFERER'] ?? '')),
            'severity' => (string)($event['severity'] ?? self::severityFor($result)),
            'event_type' => (string)($event['event_type'] ?? ''),
            'category' => (string)($event['category'] ?? ($resource['type'] ?? '')),
            'metadata' => self::encodeMetadata($metadata),
        ];
        if (isset($event['userid']) && $event['userid'] !== '') {
            $payload['userid'] = self::truncate((string)$event['userid'], 255);
        }

        return $payload;
    }

    /**
     * Human readable, legacy-compatible description (lines separated by <br>).
     */
    public static function describe(array $metadata): string
    {
        $lines = [($metadata['summary'] ?? '') !== '' ? $metadata['summary'] : 'Activity recorded'];
        if (!empty($metadata['result']) && $metadata['result'] !== self::RESULT_SUCCESS) {
            $lines[] = 'Result: ' . ucfirst($metadata['result']);
        }
        foreach (self::resourceFields($metadata['resource'] ?? []) as $field) {
            $lines[] = $field['label'] . ': ' . $field['value'];
        }
        foreach ($metadata['context'] ?? [] as $label => $value) {
            $lines[] = $label . ': ' . self::scalarToString($value);
        }
        if (!empty($metadata['related'])) {
            $label = $metadata['related_label'] ?? 'Related';
            $total = (int)($metadata['related_total'] ?? count($metadata['related']));
            $lines[] = $label . ' (' . $total . '):';
            foreach ($metadata['related'] as $item) {
                $lines[] = '- ' . self::resourceInline($item);
            }
            if ($total > count($metadata['related'])) {
                $lines[] = '- … and ' . ($total - count($metadata['related'])) . ' more';
            }
        }
        foreach ($metadata['outcomes'] ?? [] as $group) {
            $names = array_map([self::class, 'outcomeItemInline'], $group['items'] ?? []);
            $more = (int)($group['total'] ?? 0) - count($names);
            $lines[] = ($group['label'] ?? 'Items') . ' (' . (int)($group['total'] ?? 0) . '): '
                . ($names ? implode('; ', $names) . ($more > 0 ? '; … and ' . $more . ' more' : '') : 'None');
        }
        if (!empty($metadata['changes'])) {
            $lines[] = 'Fields Edited: ' . implode(', ', array_keys($metadata['changes']));
            $lines[] = 'Changes:';
            foreach ($metadata['changes'] as $field => $change) {
                $lines[] = ($change['label'] ?? $field) . ': ' . self::quote($change['old'] ?? null) . ' → ' . self::quote($change['new'] ?? null);
            }
        }

        return implode('<br>', $lines);
    }

    /**
     * Builds a resource descriptor.
     */
    public static function resource(string $type, $id = null, $name = null, array $extra = []): array
    {
        $resource = ['type' => $type, 'label' => $extra['label'] ?? ucwords(str_replace(['_', '.'], ' ', $type))];
        unset($extra['label']);
        if ($id !== null && $id !== '' && $id !== false) {
            $resource['id'] = (string)$id;
        }
        if ($name !== null && $name !== '' && $name !== false) {
            $resource['name'] = (string)$name;
        }

        return $resource + $extra;
    }

    /**
     * Course descriptor from data already available in the business operation.
     *
     * @param int        $idCourse
     * @param array|null $info     learning_course row (Tangerine365Course::getAllInfo()) or ['code' => .., 'name' => ..]
     */
    public static function course($idCourse, ?array $info = null): array
    {
        $info = $info ?: [];
        $extra = [];
        if (isset($info['code']) && $info['code'] !== '') {
            $extra['code'] = (string)$info['code'];
        }

        return self::resource('course', (int)$idCourse ?: ($info['idCourse'] ?? null), $info['name'] ?? null, $extra);
    }

    /**
     * User descriptor. Uses the supplied row when available, otherwise performs
     * a single lookup through the ACL manager (only for single-user events).
     *
     * @param int        $idst
     * @param array|null $info core_user row as returned by Tangerine365ACLManager::getUser()
     */
    public static function user($idst, ?array $info = null, bool $includeEmail = true): array
    {
        if ($info === null && (int)$idst > 0) {
            try {
                $info = \Tangerine365\lib\Tangerine365::getAclManager()->getUser((int)$idst, false) ?: null;
            } catch (\Throwable $e) {
                $info = null;
            }
        }
        $info = $info ?: [];
        // getUser() rows are fetched with FETCH_BOTH (MySQLi and MSSQL drivers), so column names are always present
        $userid = $info['userid'] ?? '';
        $first = $info['firstname'] ?? '';
        $last = $info['lastname'] ?? '';
        $email = $info['email'] ?? '';

        $extra = [];
        $username = ltrim((string)$userid, '/');
        if ($username !== '') {
            $extra['username'] = $username;
        }
        $fullName = trim($first . ' ' . $last);
        if ($includeEmail && $email !== '') {
            $extra['email'] = (string)$email;
        }

        return self::resource('user', (int)$idst ?: null, $fullName !== '' ? $fullName : ($username !== '' ? $username : null), $extra);
    }

    /**
     * Records a learning object event, adding the current course (taken from the
     * already loaded course descriptor, no query) when the action happens inside a course.
     */
    public static function recordLearningObject(string $action, string $summary, string $eventType, string $objectType, $id, $title = null, array $event = []): bool
    {
        $extra = ['label' => 'Learning Object', 'object_type' => $objectType];
        $title = $title !== null ? trim(stripslashes((string)$title)) : null;
        $event += [
            'summary' => $summary,
            'event_type' => $eventType,
            'category' => 'learning_object',
            'resource' => self::resource('learning_object', $id, $title !== '' ? $title : null, $extra),
        ];
        if (!isset($event['related']) && ($course = self::currentCourse())) {
            $event['related'] = [$course];
            $event['related_label'] = 'Course';
        }

        return self::record($action, $event);
    }

    /**
     * Course the user is currently working in, from the loaded course descriptor.
     */
    public static function currentCourse(): ?array
    {
        try {
            $descriptor = $GLOBALS['course_descriptor'] ?? null;
            if (is_object($descriptor) && method_exists($descriptor, 'getValue')) {
                $id = (int)$descriptor->getValue('idCourse');
                if ($id > 0) {
                    return self::course($id, ['code' => (string)$descriptor->getValue('code'), 'name' => (string)$descriptor->getValue('name')]);
                }
            }
            $id = (int)\Tangerine365\lib\Session\SessionManager::getInstance()->getSession()->get('idCourse');

            return $id > 0 ? self::course($id) : null;
        } catch (\Throwable $e) {
            return null;
        }
    }

    /**
     * Light-weight user list for bulk events (no lookups). buildPayload() caps it.
     *
     * @param array $idsts     user ids
     * @param array $usernames usernames aligned with $idsts
     */
    public static function users(array $idsts, array $usernames = []): array
    {
        $list = [];
        $usernames = array_values($usernames);
        foreach (array_values($idsts) as $i => $idst) {
            $username = isset($usernames[$i]) ? ltrim((string)$usernames[$i], '/') : '';
            $list[] = self::resource('user', (int)$idst, $username !== '' ? $username : null);
        }

        return $list;
    }

    /**
     * Computes the changed fields between two snapshots.
     *
     * @param array $old
     * @param array $new
     * @param array $options fields (whitelist), ignore (blacklist), labels (field => label),
     *                       values (field => [raw => label]), sensitive (extra sensitive fields),
     *                       html (fields holding html that should be compared/displayed as text)
     *
     * @return array field => ['label' => .., 'old' => .., 'new' => .., 'redacted' => bool]
     */
    public static function diff(array $old, array $new, array $options = []): array
    {
        $fields = $options['fields'] ?? array_unique(array_merge(array_keys($old), array_keys($new)));
        $ignore = array_merge(self::TRACKING_FIELDS, $options['ignore'] ?? []);
        $labels = $options['labels'] ?? [];
        $values = $options['values'] ?? [];
        $sensitive = $options['sensitive'] ?? [];
        $html = $options['html'] ?? [];

        $changes = [];
        foreach ($fields as $field) {
            if (is_int($field) || in_array($field, $ignore, true)) {
                continue;
            }
            // only compare fields present on both sides: absent on one side means "not loaded"
            if (!array_key_exists($field, $old) || !array_key_exists($field, $new)) {
                continue;
            }
            $before = $old[$field];
            $after = $new[$field];
            if (is_array($before) || is_array($after) || is_object($before) || is_object($after)) {
                continue;
            }
            if (in_array($field, $html, true)) {
                $before = self::htmlToText($before);
                $after = self::htmlToText($after);
            }
            if (self::sameValue($before, $after)) {
                continue;
            }
            $label = $labels[$field] ?? self::labelFor((string)$field);
            if (in_array($field, $sensitive, true) || self::isSensitiveKey((string)$field)) {
                $changes[$field] = ['label' => $label, 'old' => self::REDACTED, 'new' => self::REDACTED, 'redacted' => true];
                continue;
            }
            $changes[$field] = [
                'label' => $label,
                'old' => self::displayValue($before, $values[$field] ?? null),
                'new' => self::displayValue($after, $values[$field] ?? null),
            ];
        }

        return $changes;
    }

    public static function isSensitiveKey(string $key): bool
    {
        $normalised = trim(preg_replace('/[^a-z0-9]+/', '_', strtolower(preg_replace('/(?<=[a-z0-9])(?=[A-Z])/', '_', $key))), '_');
        if ($normalised === '') {
            return false;
        }
        foreach (self::SENSITIVE_PATTERNS as $pattern) {
            if (preg_match($pattern, $normalised)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Recursively redacts sensitive keys.
     */
    public static function sanitize($data, int $depth = 0)
    {
        if (!is_array($data)) {
            return is_string($data) ? self::truncate($data, self::MAX_VALUE_LENGTH * 4) : $data;
        }
        if ($depth > 6) {
            return [];
        }
        $clean = [];
        foreach ($data as $key => $value) {
            if (is_string($key) && self::isSensitiveKey($key)) {
                $clean[$key] = self::REDACTED;
                continue;
            }
            if (is_object($value)) {
                continue;
            }
            $clean[$key] = self::sanitize($value, $depth + 1);
        }

        return $clean;
    }

    public static function labelFor(string $field): string
    {
        $known = [
            'idCourse' => 'Course ID', 'idCategory' => 'Category', 'code' => 'Code', 'name' => 'Name',
            'box_description' => 'Box Description', 'description' => 'Description', 'lang_code' => 'Language',
            'status' => 'Status', 'subscribe_method' => 'Subscription Method', 'can_subscribe' => 'Subscription Open',
            'prize' => 'Price', 'selling' => 'For Sale', 'course_type' => 'Course Type', 'date_begin' => 'Start Date',
            'date_end' => 'End Date', 'sub_start_date' => 'Subscription Start Date', 'sub_end_date' => 'Subscription End Date',
            'max_num_subscribe' => 'Max Enrollments', 'min_num_subscribe' => 'Min Enrollments', 'mediumTime' => 'Average Time',
            'valid_time' => 'Validity (days)', 'policy_point' => 'Points Policy', 'point_to_all' => 'Points to All',
            'is_default_course' => 'Default Course', 'enable_recommendation' => 'Recommendations Enabled',
            'img_course' => 'Course Logo', 'imgSponsor' => 'Sponsor Logo', 'linkSponsor' => 'Sponsor Link',
            'course_quota' => 'Disk Quota', 'credits' => 'Credits', 'firstname' => 'First Name', 'lastname' => 'Last Name',
            'userid' => 'Username', 'email' => 'Email', 'valid' => 'Active', 'force_change' => 'Force Password Change',
            'pwd_expire_at' => 'Password Expiry', 'pass' => 'Password', 'level' => 'Level', 'date_complete' => 'Completion Date',
            'date_begin_validity' => 'Validity Start', 'date_expire_validity' => 'Validity End',
        ];
        if (isset($known[$field])) {
            return $known[$field];
        }

        return ucwords(trim(str_replace('_', ' ', preg_replace('/(?<=[a-z])(?=[A-Z])/', ' ', $field))));
    }

    public static function severityFor(string $result): string
    {
        switch ($result) {
            case self::RESULT_FAILED:
                return 'error';
            case self::RESULT_DENIED:
            case self::RESULT_PARTIAL:
                return 'warning';
            default:
                return 'success';
        }
    }

    public static function encodeMetadata(array $metadata): string
    {
        $flags = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE;
        $json = json_encode($metadata, $flags);
        if ($json !== false && strlen($json) <= self::MAX_METADATA_LENGTH) {
            return $json;
        }
        // too big: keep which fields changed but drop their values, then trim lists
        if (!empty($metadata['changes'])) {
            foreach ($metadata['changes'] as $field => $change) {
                $metadata['changes'][$field] = ['label' => $change['label'] ?? $field, 'old' => '…', 'new' => '…', 'truncated' => true];
            }
        }
        if (!empty($metadata['related'])) {
            $metadata['related'] = array_slice($metadata['related'], 0, 10);
        }
        $metadata = self::trimOutcomes($metadata, 10);
        $json = json_encode($metadata, $flags);
        if ($json !== false && strlen($json) <= self::MAX_METADATA_LENGTH) {
            return $json;
        }
        // keep each outcome group's label/total/truncated flag before giving up on the rest
        $metadata = self::trimOutcomes($metadata, 0);
        $json = json_encode($metadata, $flags);
        if ($json !== false && strlen($json) <= self::MAX_METADATA_LENGTH) {
            return $json;
        }
        unset($metadata['changes'], $metadata['related'], $metadata['context']);

        return (string)json_encode($metadata, $flags);
    }

    private static function cleanResource(array $resource): ?array
    {
        if (empty($resource['type'])) {
            return null;
        }
        $clean = [];
        foreach ($resource as $key => $value) {
            if (!is_string($key) || is_array($value) || is_object($value) || $value === null || $value === '') {
                continue;
            }
            $clean[$key] = self::isSensitiveKey($key) ? self::REDACTED : self::truncate((string)$value, self::MAX_VALUE_LENGTH);
        }

        return $clean;
    }

    /**
     * Outcome groups: items capped at MAX_RELATED per group, real total kept, truncation flagged.
     */
    private static function cleanOutcomes(array $outcomes): array
    {
        $clean = [];
        foreach ($outcomes as $group) {
            if (!is_array($group) || empty($group['label'])) {
                continue;
            }
            $input = is_array($group['items'] ?? null) ? $group['items'] : [];
            $items = [];
            foreach (array_slice($input, 0, self::MAX_RELATED) as $item) {
                if (is_array($item) && ($cleanItem = self::cleanResource($item))) {
                    $items[] = $cleanItem;
                }
            }
            $total = max(count($items), (int)($group['total'] ?? count($input)));
            $clean[] = [
                'key' => (string)($group['key'] ?? ''),
                'label' => (string)$group['label'],
                'total' => $total,
                'truncated' => $total > count($items),
                'items' => $items,
            ];
        }

        return $clean;
    }

    private static function trimOutcomes(array $metadata, int $perGroup): array
    {
        foreach ($metadata['outcomes'] ?? [] as $i => $group) {
            if (count($group['items'] ?? []) > $perGroup) {
                $metadata['outcomes'][$i]['items'] = array_slice($group['items'], 0, $perGroup);
                $metadata['outcomes'][$i]['truncated'] = true;
            }
        }

        return $metadata;
    }

    /**
     * One-line form of an outcome item, e.g. "John Doe (jdoe, #11840) — Already enrolled"
     * or "unknownuser (no LMS user) — User not found"; an item "error" is appended to the reason.
     */
    public static function outcomeItemInline(array $item): string
    {
        $username = (string)($item['username'] ?? '');
        $name = (string)($item['name'] ?? '');
        $who = $name !== '' && $name !== $username ? $name : ($username !== '' ? $username : '(empty)');
        $ids = [];
        if ($name !== '' && $name !== $username && $username !== '') {
            $ids[] = $username;
        }
        $ids[] = isset($item['id']) ? '#' . $item['id'] : 'no LMS user';
        $reason = isset($item['reason']) ? self::reasonLabel((string)$item['reason']) : '';
        if (isset($item['error']) && $item['error'] !== '') {
            $reason .= ($reason !== '' ? ': ' : '') . $item['error'];
        }

        return $who . ' (' . implode(', ', $ids) . ')' . ($reason !== '' ? ' — ' . $reason : '');
    }

    public static function reasonLabel(string $code): string
    {
        return self::REASONS[$code] ?? ucfirst(str_replace('_', ' ', $code));
    }

    private static function cleanChanges(array $changes): array
    {
        $clean = [];
        foreach (array_slice($changes, 0, self::MAX_CHANGES, true) as $field => $change) {
            if (!is_array($change)) {
                continue;
            }
            $field = (string)$field;
            $redacted = !empty($change['redacted']) || self::isSensitiveKey($field);
            $clean[$field] = [
                'label' => (string)($change['label'] ?? self::labelFor($field)),
                'old' => $redacted ? self::REDACTED : self::displayValue($change['old'] ?? null),
                'new' => $redacted ? self::REDACTED : self::displayValue($change['new'] ?? null),
            ];
            if ($redacted) {
                $clean[$field]['redacted'] = true;
            }
        }

        return $clean;
    }

    /**
     * Ordered label/value pairs describing a resource (name first, id last).
     * Shared by the stored description and the logger UI/exports.
     */
    public static function resourceFields(array $resource): array
    {
        $label = (string)($resource['label'] ?? 'Resource');
        $fields = [];
        if (isset($resource['name'])) {
            $fields[] = ['label' => $label, 'value' => (string)$resource['name']];
        }
        foreach ($resource as $key => $value) {
            if (in_array($key, ['type', 'label', 'name', 'id'], true) || is_array($value)) {
                continue;
            }
            $fields[] = [
                'label' => $label . ' ' . self::labelFor((string)$key),
                'value' => self::isSensitiveKey((string)$key) ? self::REDACTED : (string)$value,
            ];
        }
        if (isset($resource['id'])) {
            $fields[] = ['label' => $label . ' ID', 'value' => (string)$resource['id']];
        }

        return $fields;
    }

    /**
     * One-line form, e.g. "Course: Excel (EXCEL-ADV) #7622".
     */
    public static function resourceInline(array $resource): string
    {
        $parts = [];
        if (isset($resource['name'])) {
            $parts[] = (string)$resource['name'];
        }
        if (isset($resource['username']) && $resource['username'] !== ($resource['name'] ?? null)) {
            $parts[] = '@' . $resource['username'];
        }
        if (isset($resource['code'])) {
            $parts[] = '(' . $resource['code'] . ')';
        }
        if (isset($resource['id'])) {
            $parts[] = '#' . $resource['id'];
        }

        return (string)($resource['label'] ?? 'Item') . ': ' . ($parts ? implode(' ', $parts) : '—');
    }

    private static function normaliseResult($result): string
    {
        $result = strtolower((string)$result);

        return in_array($result, [self::RESULT_SUCCESS, self::RESULT_FAILED, self::RESULT_DENIED, self::RESULT_PARTIAL], true) ? $result : self::RESULT_SUCCESS;
    }

    private static function sameValue($a, $b): bool
    {
        $a = $a === null ? '' : trim((string)$a);
        $b = $b === null ? '' : trim((string)$b);
        if ($a === $b) {
            return true;
        }
        // "0000-00-00" and empty dates are both "no date"
        $emptyDates = ['', '0000-00-00', '0000-00-00 00:00:00'];
        if (in_array($a, $emptyDates, true) && in_array($b, $emptyDates, true)) {
            return true;
        }
        if (is_numeric($a) && is_numeric($b)) {
            return (float)$a === (float)$b;
        }

        return false;
    }

    private static function displayValue($value, ?array $map = null): ?string
    {
        if ($value === null) {
            return null;
        }
        if (is_bool($value)) {
            $value = $value ? '1' : '0';
        }
        if (!is_scalar($value)) {
            return null;
        }
        $value = trim((string)$value);
        if ($map !== null && array_key_exists($value, $map)) {
            return (string)$map[$value];
        }

        return self::truncate($value, self::MAX_VALUE_LENGTH);
    }

    private static function htmlToText($value): string
    {
        $text = html_entity_decode(strip_tags(str_ireplace(['<br>', '<br/>', '<br />', '</p>'], ' ', (string)$value)), ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return trim(preg_replace('/\s+/u', ' ', $text));
    }

    public static function quote($value): string
    {
        if ($value === null || $value === '') {
            return '(empty)';
        }

        return $value === self::REDACTED ? self::REDACTED : '"' . $value . '"';
    }

    public static function scalarToString($value): string
    {
        if (is_array($value)) {
            return implode(', ', array_map([self::class, 'scalarToString'], $value));
        }
        if (is_bool($value)) {
            return $value ? 'Yes' : 'No';
        }

        return (string)$value;
    }

    private static function truncate(string $value, int $length): string
    {
        // character count, not display width: mb_strimwidth() would halve the limit for CJK text
        return mb_strlen($value, 'UTF-8') > $length ? mb_substr($value, 0, $length - 1, 'UTF-8') . '…' : $value;
    }
}
