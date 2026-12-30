<?php

defined('IN_TANGERINE365') or exit('Direct access is forbidden.');

require_once _base_ . '/api/lib/lib.api.php';

/**
 * Endpoints other 1Gov applications call on the LMS (see api/routes.php):
 * GET  /api/health        for monitoring, no authentication: 200 when the API and the database answer, 503 otherwise
 * POST /api/ecms/webhook  events from Gov ECMS, authenticated by their signature
 * GET  /api/courses       the course list of a ministry for Gov PMS, authenticated by a 1Gov SSO token (the user's ministry only)
 * GET  /api/courses/categories  the categories of those courses, for a category filter (same authentication)
 * GET  /api/courses/enrolments  the enrolments of the ministry's staff with progress and SLA, for the PMS L&D repository;
 *                         filters emails, search, status, sla; paginated (same authentication)
 * GET  /api/courses/enrolments/{email}  the enrolments of one staff member of the ministry as a short list with the summary;
 *                         filter status; paginated (same authentication)
 * GET  /api/courses/my-enrolments  the same for the token's own user (same authentication)
 * POST /api/courses/{course_id}/assignments  a supervisor assigns that course to a learner of their ministry (same authentication;
 *                         the token's user is the supervisor: only supervisors can assign courses in PMS). Optional in the
 *                         body: due_date (YYYY-MM-DD), source (PIP, IDPF) and competency
 */
class Integration_API extends API
{
    private const DEFAULT_LIMIT = 100;
    private const MAX_LIMIT = 500;
    private const MAX_QUERY_LENGTH = 100;
    private const MAX_QUERY_WORDS = 10;
    private const MAX_LEARNERS = 50;
    private const DEFAULT_PROGRESS_LIMIT = 50;
    private const MAX_PROGRESS_LIMIT = 200;
    private const STUDENT_LEVEL = 3;
    /** learning_courseuser.status (_CUS_SUBSCRIBED, _CUS_BEGIN, _CUS_END, _CUS_SUSPEND) */
    private const LEARNER_STATUS = [0 => 'not_started', 1 => 'in_progress', 2 => 'completed', 3 => 'suspended'];
    private const SLA_STATUS = ['met', 'breached', 'pending', 'n/a'];
    /** learning_course.status (CST_*) */
    private const COURSE_STATUS = [0 => 'preparation', 1 => 'available', 2 => 'confirmed', 3 => 'concluded', 4 => 'cancelled'];

    public function __construct()
    {
        parent::__construct();
        // each endpoint authenticates its own caller
        $this->needAuthentication = false;
    }

    public function call($name, $params)
    {
        switch ($name) {
            case 'health':
                return $this->health();
            case 'ecmsWebhook':
                return $this->ecmsWebhook();
            case 'courses':
                return $this->courses($params);
            case 'courseCategories':
                return $this->courseCategories();
            case 'assignCourse':
                return $this->assignCourse($params);
            case 'staffEnrolments':
                return $this->staffEnrolments($params);
            case 'userEnrolments':
                return $this->userEnrolments($params);
            case 'myEnrolments':
                return $this->myEnrolments($params);
            default:
                return $this->failure(404, 'The requested API method is not available.');
        }
    }

    /** With the database down the request ends earlier, in DbConn::stopIfUnavailable(), with the same 503 and "database" key */
    private function health(): array
    {
        header('Cache-Control: no-store');
        if (!sql_query('SELECT 1')) {
            return ['database' => 'unavailable'] + $this->failure(503, 'The database is not answering.');
        }

        return ['success' => true, 'status' => 'ok', 'database' => 'ok', 'time' => date('c')];
    }

    /** ECMS treats a 2xx as delivered, retries a 5xx, and gives up at once on any other 4xx */
    private function ecmsWebhook(): array
    {
        require_once _lms_ . '/lib/lib.ecms_task.php';

        $secret = (string) \EnvUtil::getEnv('ECMS_WEBHOOK_SECRET');
        if ($secret === '') {
            \ApplicationLogger::logError('ECMS webhook: ECMS_WEBHOOK_SECRET is not set', ['stage' => 'ecms_webhook']);

            return $this->failure(503, 'Webhook is not configured');
        }

        $body = (string) $this->request->getContent();
        $signature = (string) $this->request->headers->get('X-ECMS-Signature', '');
        if ($this->request->getMethod() !== 'POST' || !EcmsTask::signatureIsValid($signature, $secret, $body, time())) {
            return $this->failure(401, 'Invalid signature');
        }

        $event = json_decode($body, true);
        if (!is_array($event)) {
            return $this->failure(400, 'Invalid JSON');
        }

        $delivery = trim((string) $this->request->headers->get('X-ECMS-Delivery', ''));
        $delivery = $delivery !== '' ? $delivery : (string) ($event['event_id'] ?? '');
        if (strlen($delivery) > 128) {
            return $this->failure(400, 'Malformed event');
        }

        try {
            if (EcmsTask::deliveryHandled($delivery)) {
                return ['success' => true, 'message' => 'duplicate'];
            }
            $result = EcmsTask::handle($event);
            // remembered only once it worked, so a retry after a failure is processed
            EcmsTask::rememberDelivery($delivery);

            return ['success' => true, 'message' => $result];
        } catch (\InvalidArgumentException $e) {
            return $this->failure(400, $e->getMessage());
        } catch (\Throwable $e) {
            \ApplicationLogger::logError('ECMS webhook: ' . $e->getMessage(), [
                'stage' => 'ecms_webhook',
                'event_id' => $event['event_id'] ?? '',
                'ticket_id' => $event['ticket_id'] ?? '',
            ]);

            return $this->failure(500, 'The event could not be processed');
        }
    }

    /** the fields use the names of POST /api/v1/training-tasks on Gov ECMS, so PMS can pass them straight on */
    private function courses(array $params): array
    {
        require_once _lms_ . '/lib/lib.ecms_task.php';

        $ministry = $this->callerMinistry();
        if (isset($ministry['success'])) {
            return $ministry;
        }
        [$idOrg, $tenant] = $ministry;

        $page = max(1, (int) ($params['page'] ?? 1));
        $limit = min(self::MAX_LIMIT, max(1, (int) ($params['limit'] ?? self::DEFAULT_LIMIT)));
        $from = self::ministryCourses($idOrg);

        // search: every word must appear in the title, code or description (e.g. "report writing")
        $q = trim(preg_replace('/\s+/u', ' ', (string) ($params['search'] ?? '')));
        if (mb_strlen($q) > self::MAX_QUERY_LENGTH) {
            return $this->failure(400, 'search is longer than ' . self::MAX_QUERY_LENGTH . ' characters');
        }
        $filter = self::searchFilter($q, ['c.name', 'c.code', 'c.description']);

        // category: that category and its sub-categories
        $category = (string) ($params['category'] ?? '');
        if ($category !== '') {
            if (!ctype_digit($category)) {
                return $this->failure(400, 'category must be a category id');
            }
            $filter .= ' AND c.idCategory IN (SELECT sub.idCategory FROM %lms_category parent JOIN %lms_category sub'
                . ' ON sub.iLeft >= parent.iLeft AND sub.iRight <= parent.iRight WHERE parent.idCategory = ' . (int) $category . ')';
        }

        [$total] = sql_fetch_row(sql_query('SELECT COUNT(*)' . $from . $filter));

        $courses = [];
        $res = sql_query('SELECT c.idCourse, c.code, c.name, c.description, c.course_type, c.credits, c.idCategory, cat.path' . $from . $filter
            . ' ORDER BY c.name' . sql_get_limit($limit, ($page - 1) * $limit, true));
        while ($res && ($row = sql_fetch_assoc($res))) {
            $courses[] = [
                'course_id' => (string) $row['idCourse'],
                'course_title' => $row['name'],
                'course_url' => EcmsTask::courseUrl($tenant, (int) $row['idCourse']),
                'code' => $row['code'],
                'course_type' => $row['course_type'],
                // the course's credits, shown as Course Points on 1Gov: a number, 0 when not set
                'course_points' => $row['credits'] === null || $row['credits'] === '' ? 0 : 0 + $row['credits'],
                'description' => trim(strip_tags((string) $row['description'])),
                'category_id' => $row['path'] !== null ? (string) $row['idCategory'] : null,
                'category' => $row['path'] !== null ? self::categoryName((string) $row['path']) : null,
            ];
        }

        return [
            'success' => true,
            'courses' => $courses,
            'meta' => ['page' => $page, 'limit' => $limit, 'total' => (int) $total, 'search' => $q, 'category' => $category !== '' ? $category : null],
        ];
    }

    /** the categories holding the ministry's courses, in tree order; their category_id is the category filter of GET /api/courses */
    private function courseCategories(): array
    {
        $ministry = $this->callerMinistry();
        if (isset($ministry['success'])) {
            return $ministry;
        }

        $categories = [];
        $res = sql_query('SELECT cat.idCategory, cat.idParent, cat.path, COUNT(*) AS courses' . self::ministryCourses($ministry[0])
            . ' AND cat.idCategory IS NOT NULL GROUP BY cat.idCategory, cat.idParent, cat.path, cat.iLeft ORDER BY cat.iLeft');
        while ($res && ($row = sql_fetch_assoc($res))) {
            $categories[] = [
                'category_id' => (string) $row['idCategory'],
                'parent_id' => (int) $row['idParent'] > 0 ? (string) $row['idParent'] : null,
                'name' => self::categoryName((string) $row['path']),
                'path' => implode(' / ', array_map('trim', array_slice(explode('/', (string) $row['path']), 2))),
                'course_count' => (int) $row['courses'],
            ];
        }

        return ['success' => true, 'categories' => $categories];
    }

    /**
     * The learner is enrolled at once (201), or at their first 1Gov sign-in when they have no LMS account yet (202), and is sent the
     * enrolment email naming the supervisor. Assigning a course again sends nothing (200); a due_date, source or competency sent
     * with it replaces the stored one.
     */
    private function assignCourse(array $params): array
    {
        require_once _lms_ . '/lib/lib.pms_assignment.php';

        $ministry = $this->callerMinistry();
        if (isset($ministry['success'])) {
            return $ministry;
        }
        [$idOrg, $tenant, $caller] = $ministry;

        $body = json_decode((string) $this->request->getContent(), true);
        if (!is_array($body)) {
            return $this->failure(400, 'The body must be a JSON object');
        }
        $learner = is_array($body['learner'] ?? null) ? $body['learner'] : [];
        $learnerEmail = strtolower(trim((string) ($learner['email'] ?? '')));
        // the supervisor is the token's user: PMS offers course assignment to supervisors only
        $supervisorEmail = strtolower(trim((string) ($caller['email'] ?? '')));
        if (strlen($learnerEmail) > 255 || !filter_var($learnerEmail, FILTER_VALIDATE_EMAIL)) {
            return $this->failure(400, 'learner.email must be a valid email address');
        }

        // when the learner is expected to complete the course: the SLA of GET /api/courses/enrolments uses it before the LMS due date
        $dueDate = trim((string) ($body['due_date'] ?? ''));
        if ($dueDate !== '' && !(preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $dueDate, $d) && checkdate((int) $d[2], (int) $d[3], (int) $d[1]))) {
            return $this->failure(400, 'due_date must be a date as YYYY-MM-DD');
        }
        // the PMS form the course is assigned from, and what that plan recommends the course for
        $source = strtoupper(trim((string) ($body['source'] ?? '')));
        if ($source !== '' && !isset(PmsAssignment::SOURCES[$source])) {
            return $this->failure(400, 'source must be one of ' . implode(', ', array_keys(PmsAssignment::SOURCES)));
        }
        $competency = trim((string) ($body['competency'] ?? ''));
        if (mb_strlen($competency) > 255) {
            return $this->failure(400, 'competency is longer than 255 characters');
        }

        $courseId = (string) ($params['course_id'] ?? '');
        $res = ctype_digit($courseId)
            ? sql_query('SELECT c.idCourse, c.name, c.description, c.mediumTime, c.credits' . self::ministryCourses($idOrg) . ' AND c.idCourse = ' . (int) $courseId)
            : false;
        $course = $res ? sql_fetch_assoc($res) : false;
        if (!$course) {
            return $this->failure(404, 'Course not found');
        }

        $supervisorName = trim((string) ($caller['firstname'] ?? '') . ' ' . (string) ($caller['lastname'] ?? ''));
        try {
            [$result, $emailSent] = PmsAssignment::assign($idOrg, $tenant, $course,
                ['email' => $learnerEmail, 'name' => (string) ($learner['name'] ?? '')],
                ['email' => $supervisorEmail, 'name' => $supervisorName],
                ['due_date' => $dueDate, 'source' => $source, 'competency' => $competency]);
        } catch (\RuntimeException $e) {
            \ApplicationLogger::logError('PMS assignment: ' . $e->getMessage(), ['stage' => 'pms_assignment', 'course' => $courseId]);

            return $this->failure(500, 'The learner could not be enrolled');
        }

        $codes = [PmsAssignment::ENROLLED => 201, PmsAssignment::PENDING => 202];
        http_response_code($codes[$result] ?? 200);

        return [
            'success' => true,
            'message' => $result,
            'assignment' => [
                'course_id' => (string) $course['idCourse'],
                'course_title' => $course['name'],
                'learner_email' => $learnerEmail,
                'assigned_by' => ['email' => $supervisorEmail, 'name' => $supervisorName !== '' ? $supervisorName : null],
                'enrolled' => in_array($result, [PmsAssignment::ENROLLED, PmsAssignment::ALREADY_ENROLLED], true),
                'email_sent' => $emailSent,
                'due_date' => $dueDate !== '' ? $dueDate : null,
                'source' => $source !== '' ? $source : null,
                'competency' => $competency !== '' ? $competency : null,
            ],
        ];
    }

    /**
     * The enrolments of the staff of the caller's ministry with their progress and SLA, for the PMS L&D repository: every staff
     * member by default, or only those of `emails`. The summary (the cards and tab counts of the page) covers the `emails` and
     * `search` filters but not `status` or `sla`, so the counts stay put while the user switches tabs.
     *
     * @param array|null $ministry callerMinistry() when the caller already has it
     */
    private function staffEnrolments(array $params, ?array $ministry = null): array
    {
        require_once _lms_ . '/lib/lib.ecms_task.php';
        require_once _lms_ . '/lib/lib.compliance.php';
        require_once _lms_ . '/lib/lib.onegov_learner.php';

        $ministry = $ministry ?? $this->callerMinistry();
        if (isset($ministry['success'])) {
            return $ministry;
        }
        [$idOrg, $tenant] = $ministry;

        $page = max(1, (int) ($params['page'] ?? 1));
        $limit = min(self::MAX_PROGRESS_LIMIT, max(1, (int) ($params['limit'] ?? self::DEFAULT_PROGRESS_LIMIT)));
        $status = (string) ($params['status'] ?? '');
        if ($status !== '' && !in_array($status, self::LEARNER_STATUS, true)) {
            return $this->failure(400, 'status must be one of ' . implode(', ', self::LEARNER_STATUS));
        }
        $sla = (string) ($params['sla'] ?? '');
        if ($sla !== '' && !in_array($sla, self::SLA_STATUS, true)) {
            return $this->failure(400, 'sla must be one of ' . implode(', ', self::SLA_STATUS));
        }
        $emails = array_values(array_unique(array_filter(array_map(static function ($email) {
            return strtolower(trim($email));
        }, explode(',', (string) ($params['emails'] ?? ''))))));
        if (count($emails) > self::MAX_LEARNERS) {
            return $this->failure(400, 'emails takes at most ' . self::MAX_LEARNERS . ' staff');
        }
        foreach ($emails as $email) {
            if (strlen($email) > 255 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
                return $this->failure(400, 'Not a valid email address: ' . $email);
            }
        }
        $q = trim(preg_replace('/\s+/u', ' ', (string) ($params['search'] ?? '')));
        if (mb_strlen($q) > self::MAX_QUERY_LENGTH) {
            return $this->failure(400, 'search is longer than ' . self::MAX_QUERY_LENGTH . ' characters');
        }

        // the staff member and the course both belong to the token's ministry
        $emailIn = ' IN (' . implode(', ', array_map(static function ($email) {
            return "'" . sql_escape_string($email) . "'";
        }, $emails)) . ')';
        $where = ' WHERE u.tenant_id = ' . $idOrg . ' AND c.tenant_id = ' . $idOrg . ' AND cu.level = ' . self::STUDENT_LEVEL
            . ' AND cu.status IN (' . implode(', ', array_keys(self::LEARNER_STATUS)) . ')'
            . self::searchFilter($q, ['c.name', 'c.code', 'u.firstname', 'u.lastname', 'u.email'])
            . ($emails !== [] ? ' AND u.email' . $emailIn : '');
        // courses PMS assigned to staff with no LMS account yet: not started until their first 1Gov sign-in enrols them
        $pendingWhere = ' WHERE p.id_org = ' . $idOrg . ' AND c.tenant_id = ' . $idOrg . " AND p.id_user = 0 AND p.status = 'pending'"
            . self::searchFilter($q, ['c.name', 'c.code', 'p.learner_name', 'p.learner_email'])
            . ($emails !== [] ? ' AND p.learner_email' . $emailIn : '');

        // ponytail: the SLA is worked out in PHP (ComplianceRules), so the dates of every matching enrolment are read to count and
        // filter; fine to tens of thousands of enrolments, move the due date into SQL if a ministry outgrows that
        $today = strtotime('today');
        $summary = ['assigned' => 0, 'not_started' => 0, 'in_progress' => 0, 'completed' => 0, 'suspended' => 0,
            'sla_breached' => 0, 'sla_met' => 0, 'sla_pending' => 0];
        $found = [];
        $rows = [];
        // what PMS set when it assigned the course: "idUser-idCourse" => due date, source, competency
        $plans = [];
        $res = sql_query('SELECT id_user, id_course, due_date AS pms_due_date, source, competency FROM %lms_pms_assignment'
            . ' WHERE id_org = ' . $idOrg . ' AND id_user > 0 AND (due_date IS NOT NULL OR source IS NOT NULL OR competency IS NOT NULL)');
        while ($res && ($row = sql_fetch_assoc($res))) {
            $plans[(int) $row['id_user'] . '-' . (int) $row['id_course']] = array_slice($row, 2);
        }
        // two queries, not a UNION: the user and assignment tables do not share a collation
        $results = [
            sql_query('SELECT cu.idUser, cu.idCourse, cu.status, cu.date_inscr, cu.date_first_access, cu.date_complete, cu.date_expire_validity,'
                . ' cu.score_given, c.date_end, c.valid_time, u.email, u.firstname, u.lastname'
                . ' FROM %lms_courseuser cu JOIN %lms_course c ON c.idCourse = cu.idCourse JOIN %adm_user u ON u.idst = cu.idUser' . $where),
            sql_query('SELECT 0 AS idUser, p.id_course AS idCourse, 0 AS status, c.date_end, c.valid_time, p.learner_email AS email,'
                . ' p.learner_name AS firstname, p.created_at AS assigned_at, p.due_date AS pms_due_date, p.source, p.competency'
                . ' FROM %lms_pms_assignment p JOIN %lms_course c ON c.idCourse = p.id_course' . $pendingWhere),
        ];
        foreach ($results as $res) {
            while ($res && ($row = sql_fetch_assoc($res))) {
                $row += ($plans[(int) $row['idUser'] . '-' . (int) $row['idCourse']] ?? []) + ['pms_due_date' => null, 'source' => null, 'competency' => null];
                $row += ['date_inscr' => null, 'date_first_access' => null, 'date_complete' => null, 'date_expire_validity' => null,
                    'score_given' => null, 'lastname' => '', 'assigned_at' => null];
                $row['status'] = self::LEARNER_STATUS[(int) $row['status']];
                $row['sort'] = (string) ($row['date_inscr'] ?? $row['assigned_at']);
                [$row['sla_status'], $row['sla_days'], $row['due']] = self::sla($row, $today);
                ++$summary['assigned'];
                ++$summary[$row['status']];
                if (isset($summary['sla_' . $row['sla_status']])) {
                    ++$summary['sla_' . $row['sla_status']];
                }
                $found[strtolower(trim((string) $row['email']))] = true;
                if (($status === '' || $row['status'] === $status) && ($sla === '' || $row['sla_status'] === $sla)) {
                    $rows[] = $row;
                }
            }
        }
        // newest enrolment (or pending assignment) first, then by course and staff, so pages do not shift
        usort($rows, static function ($a, $b) {
            return [$b['sort'], (int) $a['idCourse'], (string) $a['email']] <=> [$a['sort'], (int) $b['idCourse'], (string) $b['email']];
        });
        $total = count($rows);
        $rows = array_slice($rows, ($page - 1) * $limit, $limit);

        $courses = self::courseDetails(array_column($rows, 'idCourse'));
        $enrolled = array_filter($rows, static function ($row) {
            return (int) $row['idUser'] > 0;
        });
        $progress = self::progress($enrolled);
        $activity = [];
        $coursesPerUser = [];
        foreach ($enrolled as $row) {
            $coursesPerUser[(int) $row['idUser']][] = (int) $row['idCourse'];
        }
        foreach ($coursesPerUser as $idUser => $ids) {
            foreach (OneGovLearner::activityPerCourse($idUser, $ids) as $idCourse => $a) {
                $activity[$idUser . '-' . $idCourse] = $a;
            }
        }

        $enrolments = [];
        foreach ($rows as $row) {
            $idCourse = (int) $row['idCourse'];
            $key = (int) $row['idUser'] . '-' . $idCourse;
            $course = $courses[$idCourse];
            $completed = $row['status'] === 'completed';
            $name = trim((string) $row['firstname'] . ' ' . (string) $row['lastname']);
            $enrolments[] = [
                'staff' => ['email' => strtolower(trim((string) $row['email'])), 'name' => $name !== '' ? $name : null],
                'course_id' => (string) $idCourse,
                'course_title' => $course['name'],
                'course_url' => EcmsTask::courseUrl($tenant, $idCourse),
                'code' => $course['code'],
                'course_type' => $course['course_type'],
                'description' => trim(strip_tags((string) $course['description'])),
                'category_id' => $course['path'] !== null ? (string) $course['idCategory'] : null,
                'category' => $course['path'] !== null ? self::categoryName((string) $course['path']) : null,
                'duration_hours' => (float) $course['mediumTime'],
                'course_points' => $course['credits'] === null || $course['credits'] === '' ? 0 : 0 + $course['credits'],
                'course_status' => self::COURSE_STATUS[(int) $course['status']] ?? null,
                'status' => $row['status'],
                // completion is what the LMS records for the course, whatever its items say
                'progress' => $completed ? 100 : ($progress[$key] ?? 0),
                'score' => $completed && $row['score_given'] !== null && $row['score_given'] !== '' ? 0 + $row['score_given'] : null,
                // true for a course PMS assigned before the staff member had an LMS account: enrolled at their first 1Gov sign-in
                'pending_sign_in' => (int) $row['idUser'] === 0,
                'assigned_at' => self::dateTime($row['assigned_at']),
                'enrolled_at' => self::dateTime($row['date_inscr']),
                'started_at' => self::dateTime($row['date_first_access']),
                'completed_at' => $completed ? self::dateTime($row['date_complete']) : null,
                'due_date' => $row['due'] !== null ? date('Y-m-d', $row['due']) : null,
                // pms: the date set when PMS assigned the course; lms: the course's own due date
                'due_date_source' => $row['due'] === null ? null : (ComplianceRules::timestamp($row['pms_due_date']) !== null ? 'pms' : 'lms'),
                'source' => $row['source'] !== null && $row['source'] !== '' ? $row['source'] : null,
                'competency' => $row['competency'] !== null && $row['competency'] !== '' ? $row['competency'] : null,
                'sla_status' => $row['sla_status'],
                'sla_days' => $row['sla_days'],
                'last_activity_at' => self::dateTime($activity[$key]['last'] ?? null),
                'time_spent_seconds' => (int) ($activity[$key]['seconds'] ?? 0),
            ];
        }

        return [
            'success' => true,
            'summary' => $summary,
            'enrolments' => $enrolments,
            // asked-for emails with no matching enrolment in the ministry (no account there, or nothing matches the search)
            'staff_not_found' => array_values(array_diff($emails, array_keys($found))),
            'meta' => ['page' => $page, 'limit' => $limit, 'total' => $total, 'emails' => $emails, 'search' => $q,
                'status' => $status !== '' ? $status : null, 'sla' => $sla !== '' ? $sla : null],
        ];
    }

    /** every enrolment of the token's own user, newest first, as userEnrolments lists them; status filters them */
    private function myEnrolments(array $params): array
    {
        $ministry = $this->callerMinistry();
        if (isset($ministry['success'])) {
            return $ministry;
        }

        $email = strtolower(trim((string) $ministry[2]['email']));
        $result = $this->staffEnrolments(self::shortParams($email, $params), $ministry);

        return $result['success'] ? self::shortList($email, $result) : $result;
    }

    /** the enrolments of one staff member of the caller's ministry, newest first: staffEnrolments cut down to the main fields */
    private function userEnrolments(array $params): array
    {
        $ministry = $this->callerMinistry();
        if (isset($ministry['success'])) {
            return $ministry;
        }

        // undo what happens to the path before it gets here: a + becomes a space (rewrite to rest.php?q=), a quote is slashed (input filter)
        $email = strtolower(str_replace(' ', '+', trim(stripslashes((string) ($params['email'] ?? '')))));
        if (strlen($email) > 255 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return $this->failure(400, 'Not a valid email address');
        }

        $result = $this->staffEnrolments(self::shortParams($email, $params), $ministry);
        if (!$result['success']) {
            return $result;
        }
        if ($result['summary']['assigned'] === 0) {
            $res = sql_query('SELECT COUNT(*) FROM %adm_user WHERE tenant_id = ' . $ministry[0] . " AND email = '" . sql_escape_string($email) . "'");
            if ((int) sql_fetch_row($res)[0] === 0) {
                return $this->failure(404, 'User not found');
            }
        }

        return self::shortList($email, $result);
    }

    /** the staffEnrolments filters the one-person lists take: one email, status and the page */
    private static function shortParams(string $email, array $params): array
    {
        return ['emails' => $email] + array_intersect_key($params, array_flip(['status', 'page', 'limit']));
    }

    /** a staffEnrolments result for one person: the summary, the rows cut down to the main fields, and the page */
    private static function shortList(string $email, array $result): array
    {
        $fields = array_flip(['course_id', 'course_title', 'course_url', 'status', 'progress', 'enrolled_at', 'completed_at', 'due_date']);

        return [
            'success' => true,
            'email' => $email,
            'summary' => $result['summary'],
            'enrolments' => array_map(static function ($enrolment) use ($fields) {
                return array_intersect_key($enrolment, $fields);
            }, $result['enrolments']),
            'meta' => array_intersect_key($result['meta'], array_flip(['page', 'limit', 'total', 'status'])),
        ];
    }

    /**
     * met: completed by the due date (sla_days: days early); breached: completed after it, or not completed and past it (days late);
     * pending: not completed and not yet due (days left); n/a: no due date. The due date is the one PMS set when it assigned the
     * course, otherwise the one of the course reports.
     *
     * @return array [SLA status, days or null, due date timestamp or null]
     */
    private static function sla(array $row, int $today): array
    {
        $pmsDue = ComplianceRules::timestamp($row['pms_due_date'] ?? null);
        $due = $pmsDue !== null ? strtotime('today', $pmsDue) : ComplianceRules::dueDate($row);
        if ($due === null) {
            return ['n/a', null, null];
        }
        $done = $row['status'] === 'completed' ? (ComplianceRules::timestamp($row['date_complete']) ?? $today) : null;
        $days = ComplianceRules::daysBetween($done ?? $today, $due);
        if ($days < 0) {
            return ['breached', -$days, $due];
        }

        return [$done !== null ? 'met' : 'pending', $days, $due];
    }

    /** @return array idCourse => the course's row */
    private static function courseDetails(array $courseIds): array
    {
        $ids = array_unique(array_map('intval', $courseIds));
        $courses = [];
        $res = $ids ? sql_query('SELECT c.idCourse, c.code, c.name, c.description, c.course_type, c.mediumTime, c.credits, c.status, c.idCategory, cat.path'
            . ' FROM %lms_course c LEFT JOIN %lms_category cat ON cat.idCategory = c.idCategory WHERE c.idCourse IN (' . implode(', ', $ids) . ')') : false;
        while ($res && ($row = sql_fetch_assoc($res))) {
            $courses[(int) $row['idCourse']] = $row;
        }

        return $courses;
    }

    /**
     * Percentage of the course's visible items the learner has completed or passed, counting only the items they may open
     * (no access rule, or a rule naming them or one of their groups). One query for the whole page.
     *
     * @return array "idUser-idCourse" => percentage (2 decimals)
     */
    private static function progress(array $rows): array
    {
        if ($rows === []) {
            return [];
        }
        $res = sql_query('SELECT cu.idUser, cu.idCourse, COUNT(DISTINCT o.idOrg),'
            . " COUNT(DISTINCT CASE WHEN ct.status IN ('completed', 'passed') THEN o.idOrg END)"
            . ' FROM %lms_courseuser cu'
            . ' JOIN %lms_organization o ON o.idCourse = cu.idCourse AND o.idResource <> 0 AND o.visible = 1'
            . ' LEFT JOIN %lms_commontrack ct ON ct.idReference = o.idOrg AND ct.idUser = cu.idUser'
            . ' WHERE cu.idUser IN (' . implode(', ', array_unique(array_map('intval', array_column($rows, 'idUser')))) . ')'
            . ' AND cu.idCourse IN (' . implode(', ', array_unique(array_map('intval', array_column($rows, 'idCourse')))) . ')'
            . ' AND (NOT EXISTS (SELECT 1 FROM %lms_organization_access a WHERE a.idOrgAccess = o.idOrg)'
            . " OR EXISTS (SELECT 1 FROM %lms_organization_access a WHERE a.idOrgAccess = o.idOrg AND ((a.kind = 'user' AND a.value = cu.idUser)"
            . " OR (a.kind = 'group' AND a.value IN (SELECT gm.idst FROM %adm_group_members gm WHERE gm.idstMember = cu.idUser)))))"
            . ' GROUP BY cu.idUser, cu.idCourse');
        $out = [];
        while ($res && ([$idUser, $idCourse, $total, $done] = sql_fetch_row($res))) {
            $out[(int) $idUser . '-' . (int) $idCourse] = (int) $total > 0 ? round((int) $done / (int) $total * 100, 2) : 0;
        }

        return $out;
    }

    /** "2026-08-10 17:00:00", or null for an empty or zero date (MySQL and SQL Server) */
    private static function dateTime($value): ?string
    {
        $value = (string) $value;

        return preg_match('/^(\d{4}-\d{2}-\d{2})[ T](\d{2}:\d{2}:\d{2})/', $value, $m) && strpos($value, '0000') !== 0 ? $m[1] . ' ' . $m[2] : null;
    }

    /** every word of $q (up to MAX_QUERY_WORDS) must appear in one of the columns */
    private static function searchFilter(string $q, array $columns): string
    {
        $filter = '';
        foreach ($q === '' ? [] : array_slice(explode(' ', $q), 0, self::MAX_QUERY_WORDS) as $word) {
            // ! escapes the wildcards (and SQL Server's [) the same way on MySQL and SQL Server
            $like = " LIKE '%" . sql_escape_string(strtr($word, ['!' => '!!', '%' => '!%', '_' => '!_', '[' => '!['])) . "%' ESCAPE '!'";
            $filter .= ' AND (' . implode(' OR ', array_map(static function ($column) use ($like) {
                return $column . $like;
            }, $columns)) . ')';
        }

        return $filter;
    }

    /** FROM/WHERE of the courses a ministry offers (Available or Confirmed), with their category as cat */
    private static function ministryCourses(int $idOrg): string
    {
        require_once _lms_ . '/lib/lib.course.php';

        return ' FROM %lms_course c LEFT JOIN %lms_category cat ON cat.idCategory = c.idCategory'
            . ' WHERE c.tenant_id = ' . $idOrg . ' AND c.status IN (' . CST_AVAILABLE . ', ' . CST_EFFECTIVE . ')';
    }

    /** "/root/General/Gen Cat1" -> "Gen Cat1" */
    private static function categoryName(string $path): string
    {
        $parts = explode('/', $path);

        return trim((string) end($parts));
    }

    /**
     * @return array [LMS org id, 1Gov tenant id, the 1Gov user of the token] of the ministry the caller may read, or a failure response
     *
     * Only a 1Gov SSO token is accepted: the ministry comes from the signed-in user, so a caller cannot ask for
     * another ministry's courses (a service token would let it name any ministry).
     */
    private function callerMinistry(): array
    {
        require_once _base_ . '/lib/OneGov/OneGovAuthService.php';

        $authorization = (string) $this->request->headers->get('Authorization', '');
        if (!preg_match('/^Bearer\s+(\S+)$/i', $authorization, $matches)) {
            return $this->failure(401, 'A 1Gov token is required');
        }

        $sso = \Tangerine365\lib\OneGov\OneGovAuthService::getInstance();
        $user = $sso->validateToken($matches[1]);
        if ($user === null) {
            return $this->failure(401, 'The token was rejected');
        }

        $tenant = (string) ($user['tenantId'] ?? '');
        $idOrg = $tenant !== '' ? (int) $sso->getOrgIdByTenantId($tenant) : 0;

        return $idOrg > 0 ? [$idOrg, $tenant, $user] : $this->failure(403, 'This ministry is not set up on the LMS');
    }

    private function failure(int $status, string $message): array
    {
        http_response_code($status);

        return ['success' => false, 'message' => $message];
    }
}
