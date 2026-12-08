<?php

defined('IN_TANGERINE365') or exit('Direct access is forbidden.');

require_once _lms_ . '/lib/lib.ecms_task.php';

/**
 * A supervisor assigns a course to a learner of their ministry from Gov PMS (POST /api/courses/{course_id}/assignments).
 *
 * The learner is enrolled at once when they have an LMS account, otherwise at their first 1Gov sign-in (claimPending).
 * Either way they receive the enrolment email naming the supervisor, once per assignment; a learner already on the course
 * is told once that it was recommended instead. Assigning the same course again sends nothing more. One row of
 * learning_pms_assignment per ministry, course and learner email.
 */
class PmsAssignment
{
    public const ENROLLED = 'enrolled';
    public const PENDING = 'pending';
    public const ALREADY_ENROLLED = 'already_enrolled';
    public const ALREADY_ASSIGNED = 'already_assigned';
    /** the PMS forms a course can be assigned from: the code PMS sends => the name the learner reads */
    public const SOURCES = ['PIP' => 'Performance Improvement Plan', 'IDPF' => 'Individual Development Plan'];

    /**
     * @param array $course     idCourse, name, description, mediumTime of a course of the ministry
     * @param array $learner    email, name (name optional)
     * @param array $supervisor email, name
     * @param array $plan       optional: due_date (Y-m-d, when the learner is expected to complete the course), source (a key of
     *                          SOURCES), competency (the Gov PMS competence the plan recommends the course for)
     *
     * @return array [result constant, email sent]
     *
     * @throws RuntimeException the learner could not be enrolled
     */
    public static function assign(int $idOrg, string $tenant, array $course, array $learner, array $supervisor, array $plan = []): array
    {
        $idCourse = (int) $course['idCourse'];
        $email = strtolower(trim((string) $learner['email']));
        $idUser = self::userId($email, $idOrg);
        $row = self::fetch('SELECT id, id_user, status, email_sent FROM %lms_pms_assignment WHERE id_org = ' . $idOrg . ' AND id_course = ' . $idCourse
            . " AND learner_email = '" . sql_escape_string($email) . "'");

        $planValues = [
            'due_date' => self::text((string) ($plan['due_date'] ?? '')),
            'source' => self::text((string) ($plan['source'] ?? '')),
            'competency' => self::text((string) ($plan['competency'] ?? '')),
        ];
        $now = date('Y-m-d H:i:s');
        $assigner = [
            'id_user' => (string) $idUser,
            'learner_name' => self::text($learner['name'] ?? ''),
            'assigned_by_email' => self::text($supervisor['email']),
            'assigned_by_name' => self::text($supervisor['name'] ?? ''),
            'email_sent' => '0',
            'created_at' => "'" . $now . "'",
        ];

        $already = null;
        $enrolment = $idUser > 0 ? self::fetch('SELECT status FROM %lms_courseuser WHERE idUser = ' . $idUser . ' AND idCourse = ' . $idCourse) : false;
        if ($enrolment) {
            $already = self::ALREADY_ENROLLED;
        } elseif ($idUser === 0 && $row && $row['status'] === self::PENDING) {
            $already = self::ALREADY_ASSIGNED;
        }
        if ($already !== null) {
            // the plan can change after the course was assigned, or name a course the learner is already on: what PMS sends now
            // is kept (the due date counts for the SLA)
            $given = array_diff($planValues, ['NULL']);
            // a learner already on the course is told that it was recommended: once (not when PMS has emailed them about
            // it before), and not when they have completed it (2 is _CUS_END)
            $recommend = $already === self::ALREADY_ENROLLED && (int) $enrolment['status'] !== 2 && !($row && (int) $row['email_sent']);
            $id = $row ? (int) $row['id'] : 0;
            if ($given !== [] || (!$row && $recommend)) {
                $id = self::save($row, $idOrg, $idCourse, $email, $row ? $given : $assigner + ['status' => "'" . self::ENROLLED . "'"] + $given);
            }

            return [$already, $recommend && $id > 0
                && self::notify($id, $idUser, $idOrg, $tenant, $course, $learner, $supervisor, $plan, self::RECOMMENDATION_CODE)];
        }
        if ($idUser > 0 && !static::enrol($idUser, $idCourse, $idOrg)) {
            throw new RuntimeException('Learner could not be enrolled on course ' . $idCourse);
        }

        $status = $idUser > 0 ? self::ENROLLED : self::PENDING;
        $id = self::save($row, $idOrg, $idCourse, $email, $assigner + ['status' => "'" . $status . "'",
            'enrolled_at' => $idUser > 0 ? "'" . $now . "'" : 'NULL'] + $planValues);
        if ($id === 0) {
            // the same assignment arrived twice at once: the other request has stored it and sends the email
            return [self::ALREADY_ASSIGNED, false];
        }

        return [$status, self::notify($id, $idUser, $idOrg, $tenant, $course, $learner, $supervisor, $plan, self::TEMPLATE_CODE)];
    }

    /** Emails the learner and records it on the assignment. @return bool sent */
    private static function notify(int $id, int $idUser, int $idOrg, string $tenant, array $course, array $learner, array $supervisor, array $plan, string $code): bool
    {
        $greeting = $idUser > 0 ? self::firstName($idUser) : '';
        $greeting = $greeting !== '' ? $greeting : trim(explode(' ', trim((string) ($learner['name'] ?? '')))[0]);
        // the API request has no session: without the ministry the email is logged with no tenant, where the ministry's
        // administrators never see it in Emails Logger
        if (class_exists('TenantContext')) {
            \TenantContext::setTenantData($idOrg);
        }
        [$subject, $body] = self::email($greeting, (string) ($supervisor['name'] ?: $supervisor['email']), $course,
            static::courseUrl($tenant, (int) $course['idCourse']), $plan, $code);
        $sent = static::send(strtolower(trim((string) $learner['email'])), $subject, $body);
        if ($sent) {
            sql_query('UPDATE %lms_pms_assignment SET email_sent = 1 WHERE id = ' . $id);
        }

        return $sent;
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
                . ' p.status, p.email_sent, p.created_at, p.enrolled_at, p.due_date, p.source, p.competency, c.code, c.name' . $from . $where . ' ORDER BY p.id DESC'
                . sql_get_limit($perPage, ($page - 1) * $perPage, true));
            while ($res && ($row = sql_fetch_assoc($res))) {
                $rows[] = $row;
            }
        }

        return [$rows, $total, $page];
    }

    /** the mail templates of the emails (Mail Templates on the main site): the platform's administrators reword them there, once for every ministry */
    public const TEMPLATE_CODE = 'PMS_COURSE_ASSIGNMENT';
    /** sent in place of the enrolment email to a learner who is already on the course */
    public const RECOMMENDATION_CODE = 'PMS_COURSE_RECOMMENDATION';

    /**
     * The wording used until the mail template exists, and the one the migration stores. In square brackets, what email() fills in:
     * [greeting] "Dear Joel," (or "Hello,"), [supervisor_name], [plan] " as part of your Performance Improvement Plan (Communication)"
     * or nothing, [deadline] " Please complete it by 06/02/2027." or nothing, [course_card] the box with the course's title,
     * description, hours, points and due date, [course_url], and for a different wording [course_name], [due_date], [source],
     * [competency].
     *
     * @return array title, subject, body
     */
    public static function template(string $code = self::TEMPLATE_CODE): array
    {
        $recommendation = $code === self::RECOMMENDATION_CODE;

        return [
            'title' => $recommendation ? 'PMS Course Recommendation' : 'PMS Course Assignment',
            'subject' => ($recommendation ? 'A course has been recommended to you: ' : 'You have been enrolled in a course: ') . '[course_name]',
            'body' => '<p style="margin:0 0 16px;">[greeting]</p>'
                . '<p style="margin:0 0 16px;">Your supervisor, [supervisor_name], has ' . ($recommendation
                    ? 'recommended the following course on GOV Knowledge[plan]. You are already enrolled in it.[deadline]</p>'
                    : 'enrolled you in the following course on GOV Knowledge[plan].</p>')
                . '[course_card]'
                . '<p style="margin:0 0 20px;"><a href="[course_url]" style="display:inline-block;padding:10px 16px;border-radius:6px;background:#15803d;color:#ffffff;'
                . 'font-weight:600;text-decoration:none;">' . ($recommendation ? 'Continue' : 'Start') . ' course on GOV Knowledge</a></p>'
                . '<p style="margin:0;font-size:12px;color:#6b7280;">You can also find this course under My Courses when you sign in to GOV Knowledge. '
                . 'Your progress, points and certificate will appear in your Gov PMS L&amp;D Repository.</p>',
        ];
    }

    /** @return array|null subject, body of the platform's mail template (a ministry has no wording of its own), null when there is none or it is switched off */
    protected static function storedTemplate(string $code): ?array
    {
        $row = self::fetch("SELECT subject, body FROM %adm_mail_templates WHERE emailCode = '" . $code . "' AND status = 1 AND tenant_id IS NULL");

        // the Mail Templates editor stores its text entity-encoded
        return $row ? ['subject' => html_entity_decode((string) $row['subject']), 'body' => html_entity_decode((string) $row['body'])] : null;
    }

    /**
     * @param array  $plan due_date, source, competency as in assign()
     * @param string $code TEMPLATE_CODE or RECOMMENDATION_CODE
     *
     * @return array [subject, HTML body] (the mailer puts the body in the site's mail layout)
     */
    public static function email(string $firstName, string $supervisorName, array $course, string $url, array $plan = [], string $code = self::TEMPLATE_CODE): array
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
        $points = (float) ($course['credits'] ?? 0);
        $due = strtotime((string) ($plan['due_date'] ?? ''));
        $meta = implode(' · ', array_filter([
            $hours > 0 ? rtrim(rtrim(number_format($hours, 1, '.', ''), '0'), '.') . ($hours == 1 ? ' hr' : ' hrs') : '',
            $points > 0 ? rtrim(rtrim(number_format($points, 1, '.', ''), '0'), '.') . ($points == 1 ? ' point' : ' points') . ' on completion' : '',
            $due ? 'Complete by ' . date('d/m/Y', $due) : '',
        ]));
        $source = self::SOURCES[$plan['source'] ?? ''] ?? '';
        $competency = trim((string) ($plan['competency'] ?? ''));
        $why = $source !== '' ? ' as part of your ' . $source . ($competency !== '' ? ' (' . $competency . ')' : '') : '';

        // everything filled in is escaped here: the template is the administrators' HTML, the values come from PMS and the course
        $values = [
            '[greeting]' => $firstName !== '' ? 'Dear ' . $e($firstName) . ',' : 'Hello,',
            '[supervisor_name]' => $e($supervisorName),
            '[plan]' => $e($why),
            '[deadline]' => $due ? ' Please complete it by ' . date('d/m/Y', $due) . '.' : '',
            '[course_card]' => '<div style="margin:0 0 20px;padding:16px;border:1px solid #e5e7eb;border-radius:8px;">'
                . '<p style="margin:0 0 6px;font-size:16px;font-weight:600;color:#111827;">' . $e($title) . '</p>'
                . ($description !== '' ? '<p style="margin:0 0 6px;color:#374151;">' . $e($description) . '</p>' : '')
                . ($meta !== '' ? '<p style="margin:0;font-size:12px;color:#6b7280;">' . $e($meta) . '</p>' : '')
                . '</div>',
            '[course_url]' => $e($url),
            '[course_name]' => $e($title),
            '[due_date]' => $due ? date('d/m/Y', $due) : '',
            '[source]' => $e($source),
            '[competency]' => $e($competency),
        ];
        $template = static::storedTemplate($code) ?? self::template($code);

        // the subject is plain text, not HTML
        return [strtr($template['subject'], ['[course_name]' => $title] + array_map('html_entity_decode', $values)), strtr($template['body'], $values)];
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

    /**
     * Updates the assignment's row, or stores a new one.
     *
     * @param array|false $row    the stored row (id), false when there is none
     * @param array       $values column => SQL value
     *
     * @return int the row's id, 0 when it could not be stored (the same assignment arriving twice at once)
     */
    private static function save($row, int $idOrg, int $idCourse, string $email, array $values): int
    {
        if ($row) {
            $set = [];
            foreach ($values as $column => $value) {
                $set[] = $column . ' = ' . $value;
            }
            sql_query('UPDATE %lms_pms_assignment SET ' . implode(', ', $set) . ' WHERE id = ' . (int) $row['id']);

            return (int) $row['id'];
        }
        if (!sql_query('INSERT INTO %lms_pms_assignment (id_org, id_course, learner_email, ' . implode(', ', array_keys($values)) . ')'
            . ' VALUES (' . $idOrg . ', ' . $idCourse . ", '" . sql_escape_string($email) . "', " . implode(', ', $values) . ')')) {
            return 0;
        }

        return (int) (self::fetch('SELECT id FROM %lms_pms_assignment WHERE id_org = ' . $idOrg . ' AND id_course = ' . $idCourse
            . " AND learner_email = '" . sql_escape_string($email) . "'")['id'] ?? 0);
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
