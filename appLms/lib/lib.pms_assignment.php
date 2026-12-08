<?php

defined('IN_TANGERINE365') or exit('Direct access is forbidden.');

require_once _lms_ . '/lib/lib.ecms_task.php';

/**
 * A supervisor assigns a course to a learner of their ministry from Gov PMS (POST /api/courses/{course_id}/assignments).
 *
 * The learner is enrolled at once when they have an LMS account, otherwise at their first 1Gov sign-in (claimPending).
 * Either way they receive the enrolment email naming the supervisor, once per assignment; assigning the same course again
 * changes nothing and sends nothing. One row of learning_pms_assignment per ministry, course and learner email.
 */
class PmsAssignment
{
    public const ENROLLED = 'enrolled';
    public const PENDING = 'pending';
    public const ALREADY_ENROLLED = 'already_enrolled';
    public const ALREADY_ASSIGNED = 'already_assigned';

    /**
     * @param array $course     idCourse, name, description, mediumTime of a course of the ministry
     * @param array $learner    email, name (name optional)
     * @param array $supervisor email, name
     *
     * @return array [result constant, email sent]
     *
     * @throws RuntimeException the learner could not be enrolled
     */
    public static function assign(int $idOrg, string $tenant, array $course, array $learner, array $supervisor): array
    {
        $idCourse = (int) $course['idCourse'];
        $email = strtolower(trim((string) $learner['email']));
        $idUser = self::userId($email, $idOrg);
        $row = self::fetch('SELECT id, id_user, status FROM %lms_pms_assignment WHERE id_org = ' . $idOrg . ' AND id_course = ' . $idCourse
            . " AND learner_email = '" . sql_escape_string($email) . "'");

        if ($idUser > 0 && self::isEnrolled($idUser, $idCourse)) {
            return [self::ALREADY_ENROLLED, false];
        }
        if ($idUser === 0 && $row && $row['status'] === self::PENDING) {
            return [self::ALREADY_ASSIGNED, false];
        }
        if ($idUser > 0 && !static::enrol($idUser, $idCourse, $idOrg)) {
            throw new RuntimeException('Learner could not be enrolled on course ' . $idCourse);
        }

        $status = $idUser > 0 ? self::ENROLLED : self::PENDING;
        $now = date('Y-m-d H:i:s');
        $values = [
            'id_user' => (string) $idUser,
            'learner_name' => self::text($learner['name'] ?? ''),
            'assigned_by_email' => self::text($supervisor['email']),
            'assigned_by_name' => self::text($supervisor['name'] ?? ''),
            'status' => "'" . $status . "'",
            'email_sent' => '0',
            'created_at' => "'" . $now . "'",
            'enrolled_at' => $idUser > 0 ? "'" . $now . "'" : 'NULL',
        ];
        if ($row) {
            $set = [];
            foreach ($values as $column => $value) {
                $set[] = $column . ' = ' . $value;
            }
            sql_query('UPDATE %lms_pms_assignment SET ' . implode(', ', $set) . ' WHERE id = ' . (int) $row['id']);
            $id = (int) $row['id'];
        } else {
            $inserted = sql_query('INSERT INTO %lms_pms_assignment (id_org, id_course, learner_email, ' . implode(', ', array_keys($values)) . ')'
                . ' VALUES (' . $idOrg . ', ' . $idCourse . ", '" . sql_escape_string($email) . "', " . implode(', ', $values) . ')');
            if (!$inserted) {
                // the same assignment arrived twice at once: the other request has stored it and sends the email
                return [self::ALREADY_ASSIGNED, false];
            }
            $id = (int) (self::fetch('SELECT id FROM %lms_pms_assignment WHERE id_org = ' . $idOrg . ' AND id_course = ' . $idCourse
                . " AND learner_email = '" . sql_escape_string($email) . "'")['id'] ?? 0);
        }

        $greeting = $idUser > 0 ? self::firstName($idUser) : '';
        $greeting = $greeting !== '' ? $greeting : trim(explode(' ', trim((string) ($learner['name'] ?? '')))[0]);
        [$subject, $body] = self::email($greeting, (string) ($supervisor['name'] ?: $supervisor['email']), $course, static::courseUrl($tenant, $idCourse));
        // the API request has no session: without the ministry the email is logged with no tenant, where the ministry's
        // administrators never see it in Emails Logger
        if (class_exists('TenantContext')) {
            \TenantContext::setTenantData($idOrg);
        }
        $sent = static::send($email, $subject, $body);
        if ($sent) {
            sql_query('UPDATE %lms_pms_assignment SET email_sent = 1 WHERE id = ' . $id);
        }

        return [$status, $sent];
    }

    /** At sign-in: enrols the learner on the courses assigned before they had an LMS account. */
    public static function claimPending(int $idUser, string $email, int $idOrg): void
    {
        $res = sql_query('SELECT id, id_course FROM %lms_pms_assignment WHERE id_user = 0 AND id_org = ' . $idOrg
            . " AND status = '" . self::PENDING . "' AND learner_email = '" . sql_escape_string(strtolower(trim($email))) . "'");
        while ($res && ($row = sql_fetch_assoc($res))) {
            // left pending when enrolling fails, so the next sign-in tries again
            if (static::enrol($idUser, (int) $row['id_course'], $idOrg)) {
                sql_query('UPDATE %lms_pms_assignment SET id_user = ' . $idUser . ", status = '" . self::ENROLLED . "', enrolled_at = '"
                    . date('Y-m-d H:i:s') . "' WHERE id = " . (int) $row['id']);
            }
        }
    }

    /**
     * The assignments for the admin page (E-learning > PMS Assignments), newest first.
     *
     * @param int    $idOrg  the ministry, 0 for every ministry (the main site)
     * @param string $status self::PENDING, self::ENROLLED or '' for both
     *
     * @param int    $page   1-based, brought back into range when past the last page
     *
     * @return array [rows of the page, total, page]
     */
    public static function adminList(int $idOrg, string $status = '', string $search = '', int $page = 1, int $perPage = 25): array
    {
        $where = ' WHERE 1 = 1' . ($idOrg > 0 ? ' AND p.id_org = ' . $idOrg : '')
            . (in_array($status, [self::PENDING, self::ENROLLED], true) ? " AND p.status = '" . $status . "'" : '');
        $search = mb_substr(trim($search), 0, 100);
        if ($search !== '') {
            // ! escapes the wildcards (and SQL Server's [) the same way on MySQL and SQL Server
            $like = " LIKE '%" . sql_escape_string(strtr($search, ['!' => '!!', '%' => '!%', '_' => '!_', '[' => '!['])) . "%' ESCAPE '!'";
            $where .= ' AND (p.learner_email' . $like . ' OR p.learner_name' . $like . ' OR p.assigned_by_email' . $like
                . ' OR p.assigned_by_name' . $like . ' OR c.name' . $like . ' OR c.code' . $like . ')';
        }
        $from = ' FROM %lms_pms_assignment p JOIN %lms_course c ON c.idCourse = p.id_course';

        $total = (int) (self::fetch('SELECT COUNT(*) AS total' . $from . $where)['total'] ?? 0);
        $perPage = max(1, $perPage);
        $page = min(max(1, $page), max(1, (int) ceil($total / $perPage)));
        $rows = [];
        if ($total > 0) {
            $res = sql_query('SELECT p.id, p.id_org, p.id_course, p.id_user, p.learner_email, p.learner_name, p.assigned_by_email, p.assigned_by_name,'
                . ' p.status, p.email_sent, p.created_at, p.enrolled_at, c.code, c.name' . $from . $where . ' ORDER BY p.id DESC'
                . sql_get_limit($perPage, ($page - 1) * $perPage, true));
            while ($res && ($row = sql_fetch_assoc($res))) {
                $rows[] = $row;
            }
        }

        return [$rows, $total, $page];
    }

    /** @return array [subject, HTML body] (the mailer puts the body in the site's mail layout) */
    public static function email(string $firstName, string $supervisorName, array $course, string $url): array
    {
        $e = static function ($value): string {
            return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
        };
        $title = (string) $course['name'];
        $description = trim(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags((string) $course['description']), ENT_QUOTES, 'UTF-8')));
        if (mb_strlen($description) > 300) {
            // cut at the last whole word that fits
            $description = rtrim(preg_replace('/\s+\S*$/u', '', mb_substr($description, 0, 300)), " ,;:.-") . '…';
        }
        $hours = (float) ($course['mediumTime'] ?? 0);
        $meta = $hours > 0 ? rtrim(rtrim(number_format($hours, 1, '.', ''), '0'), '.') . ($hours == 1 ? ' hr' : ' hrs') : '';

        $body = '<p style="margin:0 0 16px;">' . ($firstName !== '' ? 'Dear ' . $e($firstName) . ',' : 'Hello,') . '</p>'
            . '<p style="margin:0 0 16px;">Your supervisor, ' . $e($supervisorName) . ', has enrolled you in the following course on GOV Knowledge.</p>'
            . '<div style="margin:0 0 20px;padding:16px;border:1px solid #e5e7eb;border-radius:8px;">'
            . '<p style="margin:0 0 6px;font-size:16px;font-weight:600;color:#111827;">' . $e($title) . '</p>'
            . ($description !== '' ? '<p style="margin:0 0 6px;color:#374151;">' . $e($description) . '</p>' : '')
            . ($meta !== '' ? '<p style="margin:0;font-size:12px;color:#6b7280;">' . $e($meta) . '</p>' : '')
            . '</div>'
            . '<p style="margin:0 0 20px;"><a href="' . $e($url) . '" style="display:inline-block;padding:10px 16px;border-radius:6px;background:#15803d;color:#ffffff;'
            . 'font-weight:600;text-decoration:none;">Start course on GOV Knowledge</a></p>'
            . '<p style="margin:0;font-size:12px;color:#6b7280;">You can also find this course under My Courses when you sign in to GOV Knowledge. '
            . 'Your progress, points and certificate will appear in your Gov PMS L&amp;D Repository.</p>';

        return ['You have been enrolled in a course: ' . $title, $body];
    }

    protected static function courseUrl(string $tenant, int $idCourse): string
    {
        return EcmsTask::courseUrl($tenant, $idCourse);
    }

    protected static function enrol(int $idUser, int $idCourse, int $idOrg): bool
    {
        return EcmsTask::enrolInMinistry($idUser, $idCourse, $idOrg);
    }

    /** a failure is logged and reported to PMS (email_sent false); the enrolment stands */
    protected static function send(string $email, string $subject, string $body): bool
    {
        require_once _base_ . '/lib/logging/ApplicationLogger.php';
        try {
            // true when queued (EmailQueue), otherwise [recipient => sent]: a non-empty array is truthy even when the send failed
            $result = \Tangerine365\lib\Mailer\Tangerine365Mailer::getInstance()->SendMail([$email], $subject, $body);
            $sent = is_array($result) ? ($result[$email] ?? false) === true : (bool) $result;
            if (!$sent) {
                \ApplicationLogger::logError('PMS assignment email was not sent to ' . $email, ['stage' => 'pms_assignment']);
            }

            return $sent;
        } catch (\Throwable $e) {
            \ApplicationLogger::logError('PMS assignment email failed: ' . $e->getMessage(), ['stage' => 'pms_assignment']);

            return false;
        }
    }

    private static function isEnrolled(int $idUser, int $idCourse): bool
    {
        return (bool) self::fetch('SELECT idUser FROM %lms_courseuser WHERE idUser = ' . $idUser . ' AND idCourse = ' . $idCourse);
    }

    private static function userId(string $email, int $idOrg): int
    {
        $row = self::fetch("SELECT idst FROM %adm_user WHERE email = '" . sql_escape_string($email) . "' AND tenant_id = " . $idOrg);

        return $row ? (int) $row['idst'] : 0;
    }

    private static function firstName(int $idUser): string
    {
        $row = self::fetch('SELECT firstname FROM %adm_user WHERE idst = ' . $idUser);

        return $row ? trim((string) $row['firstname']) : '';
    }

    /** a quoted SQL string, NULL when empty */
    private static function text(string $value): string
    {
        $value = mb_substr(trim($value), 0, 255);

        return $value === '' ? 'NULL' : "'" . sql_escape_string($value) . "'";
    }

    private static function fetch(string $query)
    {
        $res = sql_query($query);

        return $res ? sql_fetch_assoc($res) : false;
    }
}
