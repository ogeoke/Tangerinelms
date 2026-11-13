<?php

defined('IN_TANGERINE365') or exit('Direct access is forbidden.');

/**
 * The learner's Gov ECMS training tasks (one row of learning_ecms_task per ticket), kept up to date by the ECMS webhook.
 *
 * Handling an event twice has the same result as handling it once (a closed task stays closed, enrolling is skipped for someone
 * already enrolled), which is what makes the repeated deliveries of the webhook safe.
 * A course recommended through PMS enrols the learner; a learner who has never signed in to the LMS is enrolled at their first sign-in.
 *
 * Starting a course opens the task with the learner's own 1Gov token. Progress goes through learning_ecms_outbox: it is sent at once when
 * the learner is signed in, otherwise by cron/cron.ecms_sync.php with the gov_lms service credential, so ECMS being down never stops a learner.
 * All of this is off until ECMS_API_URL is set.
 */
class EcmsTask
{
    private const CLOSED_EVENT = 'training_task.closed';
    private const STATUS_EVENT = 'training_task.status_changed';
    private const STATUSES = ['not_started', 'in_progress', 'assessment', 'completed', 'withdrawn'];
    private const OUTCOMES = ['completed', 'withdrawn'];
    private const SIGNATURE_MAX_AGE = 300;
    private const STUDENT_LEVEL = 3;
    /** a learner ECMS will not open a task for (no ECMS account, or the ministry has no training workflow): the LMS carries on without ECMS */
    private const UNAVAILABLE = 'unavailable';
    private const LEARNER_TIMEOUT = 4;
    private const SERVICE_TIMEOUT = 15;
    private const SYNC_BATCH = 200;
    private const RECONCILE_BATCH = 100;
    private const RECONCILE_AFTER_SECONDS = 3600;
    private const DELIVERY_KEEP_SECONDS = 2592000;
    private const LEARNER_REFRESH_SECONDS = 86400;
    private const NOTES = [
        'assessment' => 'Final test started in Gov Knowledge',
        'completed' => 'Course completed in Gov Knowledge',
        'withdrawn' => 'Unenrolled from the course in Gov Knowledge',
    ];

    private static $serviceToken = null;

    public static function enabled(): bool
    {
        return (string) \EnvUtil::getEnv('ECMS_API_URL') !== '';
    }

    /** a learner opening a course: opens their ECMS task if they have none, then sends anything waiting. Never stops the learner. */
    public static function courseEntered(int $idUser, int $idCourse, int $userStatus, int $level): void
    {
        try {
            if (!self::enabled() || $level !== self::STUDENT_LEVEL || !in_array($userStatus, [_CUS_SUBSCRIBED, _CUS_BEGIN], true)) {
                return;
            }
            $token = static::learnerToken($idUser);
            if ($token !== null) {
                self::openIfNeeded($idUser, $idCourse, $token);
                self::flush($idUser, $idCourse, $token);
            }
        } catch (\Throwable $e) {
            static::log('course entry: ' . $e->getMessage());
        }
    }

    /** at sign-in: opens the tasks of progress that happened while the learner had none (e.g. completed by classroom attendance) */
    public static function openPending(int $idUser, string $token): void
    {
        if (!self::enabled()) {
            return;
        }
        $courses = [];
        $res = sql_query('SELECT DISTINCT id_course FROM %lms_ecms_outbox WHERE failed_at IS NULL AND id_user = ' . $idUser);
        while ($res && ($row = sql_fetch_assoc($res))) {
            $courses[] = (int) $row['id_course'];
        }
        foreach ($courses as $idCourse) {
            self::openIfNeeded($idUser, $idCourse, $token);
            self::flush($idUser, $idCourse, $token);
        }
    }

    /** a change of the learner's progress: queued, and sent at once when the learner themselves is signed in */
    public static function progress(int $idUser, int $idCourse, string $status, ?int $score = null): void
    {
        try {
            if (!self::enabled()) {
                return;
            }
            $task = self::latestTask($idUser, $idCourse);
            // no task to withdraw; a closed task takes no more changes; repeated events change nothing
            if ((!$task && $status === 'withdrawn') || ($task && (int) $task['is_closed'] === 1) || ($task && $task['status'] === $status)) {
                return;
            }
            $pending = self::fetch('SELECT id FROM %lms_ecms_outbox WHERE failed_at IS NULL AND id_user = ' . $idUser . ' AND id_course = ' . $idCourse . " AND status = '" . sql_escape_string($status) . "'");
            if ($pending) {
                return;
            }
            sql_query('INSERT INTO %lms_ecms_outbox (id_user, id_course, status, score, occurred_at) VALUES (' . $idUser . ', ' . $idCourse . ", '" . sql_escape_string($status) . "', "
                . ($score === null ? 'NULL' : $score) . ", '" . gmdate('Y-m-d\TH:i:s\Z') . "')");

            $token = static::learnerToken($idUser);
            if ($token !== null) {
                self::flush($idUser, $idCourse, $token);
            }
        } catch (\Throwable $e) {
            static::log('progress: ' . $e->getMessage());
        }
    }

    /** the learner starting the course's final test (the test marked as the end of the course) */
    public static function assessmentStarted(int $idUser, int $idCourse, int $idTest): void
    {
        try {
            if (!self::enabled() || $idCourse <= 0) {
                return;
            }
            $task = self::latestTask($idUser, $idCourse);
            $isFinal = $task && $task['status'] === 'in_progress'
                && self::fetch('SELECT idOrg FROM %lms_organization WHERE idCourse = ' . $idCourse . " AND objectType = 'test' AND isTerminator = 1 AND idResource = " . $idTest);
            if ($isFinal) {
                self::progress($idUser, $idCourse, 'assessment');
            }
        } catch (\Throwable $e) {
            static::log('assessment: ' . $e->getMessage());
        }
    }

    /**
     * Whether ECMS still has to confirm this enrolment before its certificate is issued.
     * Enrolments ECMS has never known about (completed before the integration, or ECMS will not take this learner) are not held.
     */
    public static function holdsCertificate(int $idUser, int $idCourse): bool
    {
        if (!self::enabled()) {
            return false;
        }
        if (self::fetch('SELECT id FROM %lms_ecms_outbox WHERE failed_at IS NULL AND id_user = ' . $idUser . ' AND id_course = ' . $idCourse)) {
            return true;
        }
        $task = self::latestTask($idUser, $idCourse);
        if (!$task || $task['status'] === self::UNAVAILABLE) {
            return false;
        }

        return !((int) $task['is_closed'] === 1 && $task['status'] === 'completed');
    }

    public static function deliveryHandled(string $deliveryId): bool
    {
        return $deliveryId !== '' && (bool) self::fetch("SELECT delivery_id FROM %lms_ecms_delivery WHERE delivery_id = '" . sql_escape_string($deliveryId) . "'");
    }

    public static function rememberDelivery(string $deliveryId): void
    {
        if ($deliveryId === '') {
            return;
        }
        try {
            sql_query("INSERT INTO %lms_ecms_delivery (delivery_id, received_at) VALUES ('" . sql_escape_string($deliveryId) . "', '" . date('Y-m-d H:i:s') . "')");
        } catch (\Throwable $e) {
            // two copies arriving together: the first one is remembered, and handling an event twice is safe
        }
    }

    /** @return array the courses recommended through PMS that the learner has not started */
    public static function recommendationsFor(int $idUser): array
    {
        if (!self::enabled()) {
            return [];
        }
        $items = [];
        $res = sql_query('SELECT t.id_course, t.recommended_by, t.recommendation_reason, c.name FROM %lms_ecms_task t JOIN %lms_course c ON c.idCourse = t.id_course'
            . ' WHERE t.id_user = ' . $idUser . " AND t.is_closed = 0 AND t.status = 'not_started' AND t.recommended_by <> '' ORDER BY t.id DESC");
        while ($res && ($row = sql_fetch_assoc($res))) {
            $items[] = $row;
        }

        return $items;
    }

    /** at sign-in: keeps the learner's department, grade level and job title, from ECMS until the SSO carries them */
    public static function refreshLearnerDetails(int $idUser, string $email, string $token, array $ssoUser): void
    {
        if (!self::enabled()) {
            return;
        }
        $grade = $ssoUser['grade_level'] ?? ($ssoUser['gradeLevel'] ?? null);
        if (!empty($ssoUser['department']) && !empty($grade)) {
            $staff = ['department' => $ssoUser['department'], 'grade_level' => $grade, 'job_title' => $ssoUser['job_title'] ?? ($ssoUser['jobTitle'] ?? '')];
        } else {
            $known = self::fetch('SELECT updated_at FROM %lms_ecms_learner WHERE id_user = ' . $idUser);
            if ($known && strtotime((string) $known['updated_at']) > time() - self::LEARNER_REFRESH_SECONDS) {
                return;
            }
            [$code, $data] = static::ecms('GET', '/api/v1/staff', null, $token, 0, $email);
            $staff = $code === 200 ? self::firstStaff($data) : null;
            // the list starts with the caller; anything else is not this learner
            if (!$staff || (isset($staff['email']) && strcasecmp((string) $staff['email'], trim($email)) !== 0)) {
                return;
            }
        }

        $values = [];
        foreach (['department', 'grade_level', 'job_title'] as $field) {
            $value = is_scalar($staff[$field] ?? null) ? substr(trim((string) $staff[$field]), 0, 255) : '';
            $values[$field] = sql_escape_string($value);
        }
        $now = date('Y-m-d H:i:s');
        sql_query(self::fetch('SELECT id_user FROM %lms_ecms_learner WHERE id_user = ' . $idUser)
            ? "UPDATE %lms_ecms_learner SET department = '{$values['department']}', grade_level = '{$values['grade_level']}', job_title = '{$values['job_title']}', updated_at = '$now' WHERE id_user = $idUser"
            : "INSERT INTO %lms_ecms_learner (id_user, department, grade_level, job_title, updated_at) VALUES ($idUser, '{$values['department']}', '{$values['grade_level']}', '{$values['job_title']}', '$now')");
    }

    private static function firstStaff(array $data): ?array
    {
        if (array_key_exists('department', $data)) {
            return $data;
        }
        foreach ([$data, $data['staff'] ?? null, $data['items'] ?? null] as $list) {
            if (is_array($list) && isset($list[0]) && is_array($list[0])) {
                return $list[0];
            }
        }

        return null;
    }

    /** cron: sends the queue with the service credential, then re-reads open tasks in case a webhook was missed */
    public static function sync(): void
    {
        if (!self::enabled()) {
            return;
        }
        sql_query("DELETE FROM %lms_ecms_delivery WHERE received_at < '" . date('Y-m-d H:i:s', time() - self::DELIVERY_KEEP_SECONDS) . "'");
        $enrolments = [];
        $res = sql_query('SELECT id_user, id_course, MIN(id) AS first_id FROM %lms_ecms_outbox WHERE failed_at IS NULL GROUP BY id_user, id_course ORDER BY first_id LIMIT ' . self::SYNC_BATCH);
        while ($res && ($row = sql_fetch_assoc($res))) {
            $enrolments[] = $row;
        }
        foreach ($enrolments as $row) {
            if (!self::flush((int) $row['id_user'], (int) $row['id_course'], null)) {
                return;
            }
        }

        $before = date('Y-m-d H:i:s', time() - self::RECONCILE_AFTER_SECONDS);
        $tasks = [];
        // a new PMS recommendation is read straight away: the webhook does not carry its reason
        $res = sql_query("SELECT ticket_id, id_org, id_course, learner_email, recommended_by, recommendation_reason FROM %lms_ecms_task WHERE is_closed = 0"
            . " AND (updated_at < '$before' OR (recommended_by <> '' AND recommendation_reason IS NULL)) ORDER BY updated_at LIMIT " . self::RECONCILE_BATCH);
        while ($res && ($row = sql_fetch_assoc($res))) {
            $tasks[] = $row;
        }
        foreach ($tasks as $task) {
            if (!self::reconcile($task)) {
                return;
            }
        }
    }

    /** @return bool false when ECMS cannot be reached, so the caller stops trying for now */
    private static function reconcile(array $task): bool
    {
        [$code, $data] = static::ecms('GET', '/api/v1/training-tasks/' . rawurlencode($task['ticket_id']), null, null, (int) $task['id_org'], $task['learner_email']);
        if ($code === 0) {
            return false;
        }
        if ($code === 200 && !empty($data['is_closed'])) {
            self::handle([
                'event' => self::CLOSED_EVENT,
                'ticket_id' => $task['ticket_id'],
                'course_id' => $task['id_course'],
                'learner' => ['email' => $task['learner_email']],
                'outcome' => $data['outcome'] ?? '',
                'occurred_at' => $data['closed_at'] ?? '',
            ]);

            return true;
        }
        $set = $code === 200 && in_array($data['status'] ?? '', self::STATUSES, true) ? ", status = '" . sql_escape_string($data['status']) . "'" : '';
        if ($code === 200 && (string) $task['recommended_by'] !== '' && $task['recommendation_reason'] === null) {
            $set .= ", recommendation_reason = '" . sql_escape_string(self::recommendationReason((string) ($data['description'] ?? ''))) . "'";
        }
        sql_query("UPDATE %lms_ecms_task SET updated_at = '" . date('Y-m-d H:i:s') . "'$set WHERE ticket_id = '" . sql_escape_string($task['ticket_id']) . "'");

        return true;
    }

    /** ECMS puts its own lines (course, link, enrolment) first in a task's description; the text given by PMS follows a blank line */
    private static function recommendationReason(string $description): string
    {
        $parts = preg_split('/\R\R/', trim($description), 2);

        return count($parts) === 2 ? substr(trim($parts[1]), 0, 2000) : '';
    }

    private static function openIfNeeded(int $idUser, int $idCourse, string $token): void
    {
        $task = self::latestTask($idUser, $idCourse);
        if ($task) {
            $closed = (int) $task['is_closed'] === 1;
            // already open and moving, or withdrawn by a manager (not for the LMS to undo). A task closed as completed means a retake: a new task.
            if ((!$closed && $task['status'] !== 'not_started') || ($closed && $task['status'] === 'withdrawn')) {
                return;
            }
        }

        $user = self::fetch('SELECT email, tenant_id FROM %adm_user WHERE idst = ' . $idUser);
        $course = self::fetch('SELECT name, description, date_end FROM %lms_course WHERE idCourse = ' . $idCourse);
        $tenant = $user ? self::fetch('SELECT domain FROM core_domain_configs WHERE orgId = ' . (int) $user['tenant_id']) : false;
        if (!$user || !$course || !$tenant) {
            return;
        }

        $enrolment = self::fetch('SELECT id FROM %lms_courseuser WHERE idUser = ' . $idUser . ' AND idCourse = ' . $idCourse);
        $enrolmentId = $enrolment ? (string) $enrolment['id'] : $idUser . '-' . $idCourse;
        $body = [
            'course_id' => (string) $idCourse,
            'course_title' => substr((string) $course['name'], 0, 200),
            'course_url' => static::courseUrl((string) $tenant['domain'], $idCourse),
            'enrolment_id' => $enrolmentId,
            'status' => 'in_progress',
            // ECMS keeps the course details in about 1 KB
            'description' => substr(trim(strip_tags((string) $course['description'])), 0, 400),
        ];
        if (preg_match('/^\d{4}-\d{2}-\d{2}/', (string) $course['date_end'], $date) && strpos((string) $course['date_end'], '0000') !== 0) {
            $body['due_date'] = $date[0];
        }

        [$code, $data] = static::ecms('POST', '/api/v1/training-tasks', $body, $token, (int) $user['tenant_id'], (string) $user['email']);
        $email = strtolower(trim((string) $user['email']));
        if ($code === 200 || $code === 201) {
            $ticket = (string) ($data['ticket_id'] ?? '');
            if ($ticket !== '') {
                $status = in_array($data['status'] ?? '', self::STATUSES, true) ? $data['status'] : 'in_progress';
                $exists = (bool) self::fetch("SELECT id FROM %lms_ecms_task WHERE ticket_id = '" . sql_escape_string($ticket) . "'");
                self::save($ticket, $exists, (int) $user['tenant_id'], $idUser, $idCourse, $email, $status, false, '', ['enrolment_id' => $enrolmentId]);
            }
        } elseif ($code === 403 || $code === 422) {
            self::markUnavailable($idUser, $idCourse, (int) $user['tenant_id'], $email);
        }
    }

    /** remembers that ECMS will not take this learner, so their certificate is not held; the next course entry tries again */
    private static function markUnavailable(int $idUser, int $idCourse, int $idOrg, string $email): void
    {
        $ticket = 'none-' . $idUser . '-' . $idCourse;
        if (!self::fetch("SELECT id FROM %lms_ecms_task WHERE ticket_id = '$ticket'")) {
            self::save($ticket, false, $idOrg, $idUser, $idCourse, $email, self::UNAVAILABLE, true, '', []);
        }
        sql_query('DELETE FROM %lms_ecms_outbox WHERE id_user = ' . $idUser . ' AND id_course = ' . $idCourse);
    }

    /**
     * Sends the enrolment's queue in order to its open task. Nothing happens while it has no open task.
     *
     * @return bool false when ECMS cannot be reached
     */
    private static function flush(int $idUser, int $idCourse, ?string $token): bool
    {
        $task = self::latestTask($idUser, $idCourse);
        if (!$task || (int) $task['is_closed'] === 1) {
            return true;
        }

        $rows = [];
        $res = sql_query('SELECT id, status, score, occurred_at FROM %lms_ecms_outbox WHERE failed_at IS NULL AND id_user = ' . $idUser . ' AND id_course = ' . $idCourse . ' ORDER BY id');
        while ($res && ($row = sql_fetch_assoc($res))) {
            $rows[] = $row;
        }

        foreach ($rows as $row) {
            $body = ['status' => $row['status'], 'occurred_at' => $row['occurred_at']];
            if (isset(self::NOTES[$row['status']])) {
                $body['note'] = self::NOTES[$row['status']];
            }
            if ($row['score'] !== null && in_array($row['status'], self::OUTCOMES, true)) {
                $body['score'] = ['value' => (int) $row['score']];
            }
            [$code] = static::ecms('POST', '/api/v1/training-tasks/' . rawurlencode($task['ticket_id']) . '/status', $body, $token, (int) $task['id_org'], (string) $task['learner_email']);

            if ($code >= 200 && $code < 300) {
                sql_query('DELETE FROM %lms_ecms_outbox WHERE id = ' . (int) $row['id']);
                // closing is left to ECMS: the webhook or a read of the task confirms it
                sql_query("UPDATE %lms_ecms_task SET status = '" . sql_escape_string($row['status']) . "', updated_at = '" . date('Y-m-d H:i:s') . "' WHERE ticket_id = '" . sql_escape_string($task['ticket_id']) . "'");
            } elseif ($code === 409) {
                // ECMS already closed the task
                sql_query('DELETE FROM %lms_ecms_outbox WHERE id = ' . (int) $row['id']);
            } elseif (in_array($code, [400, 403, 404, 422], true)) {
                static::log('status ' . $row['status'] . ' on ticket ' . $task['ticket_id'] . ' refused with HTTP ' . $code);
                sql_query("UPDATE %lms_ecms_outbox SET failed_at = '" . date('Y-m-d H:i:s') . "', last_error = 'HTTP $code' WHERE id = " . (int) $row['id']);
            } elseif ($code === 401 && $token !== null) {
                // the learner's token has expired: the service credential sends it from cron
                return true;
            } else {
                sql_query("UPDATE %lms_ecms_outbox SET attempts = attempts + 1, last_error = 'HTTP $code' WHERE id = " . (int) $row['id']);

                return $code !== 0;
            }
        }

        return true;
    }

    private static function latestTask(int $idUser, int $idCourse)
    {
        return self::fetch('SELECT ticket_id, id_org, status, is_closed, learner_email FROM %lms_ecms_task WHERE id_user = ' . $idUser . ' AND id_course = ' . $idCourse . ' ORDER BY id DESC LIMIT 1');
    }

    /** the signed-in learner's own token; null when someone else (an admin, cron) caused the change */
    protected static function learnerToken(int $idUser): ?string
    {
        if ((int) \Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt() !== $idUser) {
            return null;
        }
        require_once _base_ . '/lib/OneGov/OneGovAuthService.php';

        return \Tangerine365\lib\OneGov\OneGovAuthService::getToken();
    }

    public static function courseUrl(string $tenant, int $idCourse): string
    {
        require_once _base_ . '/lib/OneGov/OneGovAuthService.php';

        return rtrim((string) \Tangerine365\lib\OneGov\OneGovAuthService::getOneGovSiteUrl('lms', $tenant), '/') . '/appLms/index.php?modname=course&op=aula&idCourse=' . $idCourse;
    }

    /**
     * Calls Gov ECMS with the learner's token, or with the service credential when there is none.
     *
     * @return array [HTTP status, the data of the answer]; status 0 when ECMS could not be reached
     */
    protected static function ecms(string $method, string $path, ?array $body, ?string $learnerToken, int $idOrg, string $email): array
    {
        if ($learnerToken !== null) {
            return self::http($method, $path, $body, ['Authorization: Bearer ' . $learnerToken], self::LEARNER_TIMEOUT);
        }

        $tenant = self::fetch('SELECT ecms_tenant_id FROM core_domain_configs WHERE orgId = ' . $idOrg);
        if (!$tenant || (string) $tenant['ecms_tenant_id'] === '') {
            // not a refusal by ECMS: it is sent once the ministry has its ecms_tenant_id
            return [424, []];
        }
        $headers = ['Tenant-ID: ' . $tenant['ecms_tenant_id'], 'X-On-Behalf-Of: ' . str_replace(["\r", "\n"], '', $email)];

        foreach ([false, true] as $renew) {
            $token = self::serviceToken($renew);
            if ($token === null) {
                return [0, []];
            }
            $result = self::http($method, $path, $body, array_merge($headers, ['Authorization: Bearer ' . $token]), self::SERVICE_TIMEOUT);
            if ($result[0] !== 401) {
                break;
            }
        }

        return $result;
    }

    private static function serviceToken(bool $renew): ?string
    {
        if (self::$serviceToken === null || $renew) {
            [$code, $data] = self::http('POST', '/api/auth', ['name' => 'gov_lms', 'auth_key' => (string) \EnvUtil::getEnv('ECMS_API_AUTH_KEY')], [], self::SERVICE_TIMEOUT);
            self::$serviceToken = $code === 200 && !empty($data['access_token']) ? (string) $data['access_token'] : null;
        }

        return self::$serviceToken;
    }

    private static function http(string $method, string $path, ?array $body, array $headers, int $timeout): array
    {
        $ch = curl_init(rtrim((string) \EnvUtil::getEnv('ECMS_API_URL'), '/') . $path);
        curl_setopt_array($ch, [
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_POSTFIELDS => $body === null ? null : json_encode($body),
            CURLOPT_HTTPHEADER => array_merge(['Accept: application/json', 'Content-Type: application/json', 'X-Source-System: gov_lms'], $headers),
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 2,
            CURLOPT_TIMEOUT => $timeout,
            CURLOPT_FOLLOWLOCATION => false,
        ]);
        $raw = curl_exec($ch);
        $code = $raw === false ? 0 : (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $decoded = is_string($raw) ? json_decode($raw, true) : null;

        return [$code, is_array($decoded['data'] ?? null) ? $decoded['data'] : []];
    }

    protected static function log(string $message): void
    {
        require_once _base_ . '/lib/logging/ApplicationLogger.php';
        \ApplicationLogger::logError('ECMS: ' . $message, ['stage' => 'ecms_sync']);
    }

    /** @param string $header the X-ECMS-Signature header: t=<unix time>,v1=<hex HMAC-SHA256 of "<t>.<raw body>"> */
    public static function signatureIsValid(string $header, string $secret, string $body, int $now): bool
    {
        if ($secret === '' || !preg_match('/^t=(\d+),v1=([a-f0-9]{64})$/D', $header, $parts)) {
            return false;
        }
        if (abs($now - (int) $parts[1]) > self::SIGNATURE_MAX_AGE) {
            return false;
        }

        return hash_equals(hash_hmac('sha256', $parts[1] . '.' . $body, $secret), $parts[2]);
    }

    /**
     * Applies a webhook event.
     *
     * @return string what was done: recorded, already_closed or ignored
     *
     * @throws InvalidArgumentException the event is malformed (retrying it cannot help)
     * @throws RuntimeException         it could not be applied now (ECMS retries it)
     */
    public static function handle(array $event): string
    {
        $name = (string) ($event['event'] ?? '');
        if ($name !== self::CLOSED_EVENT && $name !== self::STATUS_EVENT) {
            return 'ignored';
        }

        $isClosed = $name === self::CLOSED_EVENT;
        $status = (string) ($isClosed ? ($event['outcome'] ?? '') : ($event['status'] ?? ''));
        $ticket = (string) ($event['ticket_id'] ?? '');
        $courseId = (string) ($event['course_id'] ?? '');
        $email = strtolower(trim((string) ($event['learner']['email'] ?? '')));
        if ($ticket === '' || strlen($ticket) > 64 || !ctype_digit($courseId) || $email === '' || strlen($email) > 255
            || !in_array($status, $isClosed ? self::OUTCOMES : self::STATUSES, true)) {
            throw new InvalidArgumentException('Malformed event');
        }

        $row = self::fetch("SELECT id_org, id_user, is_closed FROM %lms_ecms_task WHERE ticket_id = '" . sql_escape_string($ticket) . "'");
        if ($row && (int) $row['is_closed'] === 1) {
            return 'already_closed';
        }

        $idOrg = $row ? (int) $row['id_org'] : self::orgForTenant((string) ($event['tenant_id'] ?? ''));
        if ($idOrg <= 0) {
            throw new RuntimeException('No LMS tenant has ecms_tenant_id ' . ($event['tenant_id'] ?? ''));
        }
        $idUser = $row && (int) $row['id_user'] > 0 ? (int) $row['id_user'] : self::userId($email, $idOrg);
        $recommendedBy = self::recommender($event['recommended_by'] ?? null);

        self::save($ticket, (bool) $row, $idOrg, $idUser, (int) $courseId, $email, $status, $isClosed, $recommendedBy, $event);

        if (self::isRecommendation($status, $isClosed, $recommendedBy) && $idUser > 0 && !static::enrol($idUser, (int) $courseId, $idOrg)) {
            throw new RuntimeException('Learner could not be enrolled on course ' . $courseId);
        }

        return 'recorded';
    }

    /** At sign-in: links the learner's waiting tasks and enrols them on the courses recommended before they had an LMS account. */
    public static function claimPending(int $idUser, string $email, int $idOrg): void
    {
        $where = ' WHERE id_user = 0 AND id_org = ' . $idOrg . " AND learner_email = '" . sql_escape_string(strtolower(trim($email))) . "'";
        $res = sql_query('SELECT id, id_course, status, is_closed, recommended_by FROM %lms_ecms_task' . $where);
        while ($res && ($row = sql_fetch_assoc($res))) {
            $recommended = self::isRecommendation((string) $row['status'], (int) $row['is_closed'] === 1, (string) $row['recommended_by']);
            // left waiting when enrolling fails, so the next sign-in tries again
            if ($recommended && !static::enrol($idUser, (int) $row['id_course'], $idOrg)) {
                continue;
            }
            sql_query('UPDATE %lms_ecms_task SET id_user = ' . $idUser . ' WHERE id = ' . (int) $row['id']);
        }
    }

    /** Enrols a learner as a student on a course of their own ministry (used by the PMS course assignment too). */
    public static function enrolInMinistry(int $idUser, int $idCourse, int $idOrg): bool
    {
        return static::enrol($idUser, $idCourse, $idOrg);
    }

    protected static function enrol(int $idUser, int $idCourse, int $idOrg): bool
    {
        // the event is signed, but it must still name a course of the learner's own ministry
        if (!self::fetch('SELECT idCourse FROM %lms_course WHERE idCourse = ' . $idCourse . ' AND tenant_id = ' . $idOrg)) {
            return false;
        }

        require_once _lms_ . '/lib/lib.course.php';
        require_once _lms_ . '/lib/lib.subscribe.php';
        $manager = new CourseSubscribe_Manager();
        if ($manager->controlSubscription($idUser, $idCourse)) {
            return true;
        }

        $course = new Tangerine365Course($idCourse);
        $levels = $course->getCourseLevel($idCourse);
        if (count($levels) === 0 || $levels[1] == '') {
            $levels = Tangerine365Course::createCourseLevel($idCourse);
        }
        $acl = \Tangerine365\lib\Tangerine365::getAclManager();
        $acl->addToGroup($levels[self::STUDENT_LEVEL], $idUser);
        if ($manager->subscribeUserToCourse($idUser, $idCourse, self::STUDENT_LEVEL)) {
            return true;
        }
        $acl->removeFromGroup($levels[self::STUDENT_LEVEL], $idUser);

        return false;
    }

    private static function isRecommendation(string $status, bool $isClosed, string $recommendedBy): bool
    {
        return $status === 'not_started' && !$isClosed && $recommendedBy !== '';
    }

    private static function save(string $ticket, bool $exists, int $idOrg, int $idUser, int $idCourse, string $email, string $status, bool $isClosed, string $recommendedBy, array $event): void
    {
        $now = date('Y-m-d H:i:s');
        $occurred = strtotime((string) ($event['occurred_at'] ?? ''));
        $closedAt = $isClosed ? "'" . date('Y-m-d H:i:s', $occurred ?: time()) . "'" : 'NULL';
        $enrolment = sql_escape_string(substr((string) ($event['enrolment_id'] ?? ''), 0, 64));
        $safeTicket = sql_escape_string($ticket);
        $safeStatus = sql_escape_string($status);
        $safeEmail = sql_escape_string($email);
        $safeRecommender = sql_escape_string($recommendedBy);

        $query = $exists
            ? "UPDATE %lms_ecms_task SET status = '$safeStatus', is_closed = " . (int) $isClosed . ", closed_at = $closedAt, id_user = $idUser,"
                . " enrolment_id = '$enrolment', updated_at = '$now' WHERE ticket_id = '$safeTicket'"
            : 'INSERT INTO %lms_ecms_task (ticket_id, id_org, id_user, id_course, learner_email, enrolment_id, status, is_closed, recommended_by, closed_at, created_at, updated_at)'
                . " VALUES ('$safeTicket', $idOrg, $idUser, $idCourse, '$safeEmail', '$enrolment', '$safeStatus', " . (int) $isClosed . ", '$safeRecommender', $closedAt, '$now', '$now')";
        if (!sql_query($query)) {
            throw new RuntimeException('Task ' . $ticket . ' could not be saved');
        }
    }

    /** @param mixed $recommendedBy an email, an object with a name and an email, or null */
    private static function recommender($recommendedBy): string
    {
        $value = is_array($recommendedBy) ? ($recommendedBy['name'] ?? ($recommendedBy['email'] ?? '')) : $recommendedBy;

        return substr(trim((string) $value), 0, 255);
    }

    private static function orgForTenant(string $tenant): int
    {
        if ($tenant === '') {
            return 0;
        }
        $row = self::fetch("SELECT orgId FROM core_domain_configs WHERE ecms_tenant_id = '" . sql_escape_string($tenant) . "'");

        return $row ? (int) $row['orgId'] : 0;
    }

    private static function userId(string $email, int $idOrg): int
    {
        $row = self::fetch("SELECT idst FROM %adm_user WHERE email = '" . sql_escape_string($email) . "' AND tenant_id = " . $idOrg);

        return $row ? (int) $row['idst'] : 0;
    }

    private static function fetch(string $query)
    {
        $res = sql_query($query);

        return $res ? sql_fetch_assoc($res) : false;
    }
}
