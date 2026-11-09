<?php

defined('IN_TANGERINE365') or exit('Direct access is forbidden.');

/**
 * The learner's Gov ECMS training tasks (one row of learning_ecms_task per ticket), kept up to date by the ECMS webhook.
 *
 * Handling an event twice has the same result as handling it once (a closed task stays closed, enrolling is skipped for someone
 * already enrolled), which is what makes the repeated deliveries of the webhook safe.
 * A course recommended through PMS enrols the learner; a learner who has never signed in to the LMS is enrolled at their first sign-in.
 */
class EcmsTask
{
    private const CLOSED_EVENT = 'training_task.closed';
    private const STATUS_EVENT = 'training_task.status_changed';
    private const STATUSES = ['not_started', 'in_progress', 'assessment', 'completed', 'withdrawn'];
    private const OUTCOMES = ['completed', 'withdrawn'];
    private const SIGNATURE_MAX_AGE = 300;
    private const STUDENT_LEVEL = 3;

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

    /** @param mixed $recommendedBy an email, an object with an email, or null */
    private static function recommender($recommendedBy): string
    {
        $value = is_array($recommendedBy) ? ($recommendedBy['email'] ?? '') : $recommendedBy;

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
