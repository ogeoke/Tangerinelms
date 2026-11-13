<?php

defined('IN_TANGERINE365') or exit('Direct access is forbidden.');

require_once _base_ . '/api/lib/lib.api.php';

/**
 * Endpoints other 1Gov applications call on the LMS (see api/routes.php):
 * POST /api/ecms/webhook  events from Gov ECMS, authenticated by their signature
 * GET  /api/courses       the course list of a ministry for Gov PMS, authenticated by a 1Gov SSO token (the user's ministry only)
 * GET  /api/courses/categories  the categories of those courses, for a category filter (same authentication)
 * POST /api/courses/{course_id}/assignments  a supervisor assigns that course to a learner of their ministry (same authentication;
 *                         the signed-in user is the supervisor)
 */
class Integration_API extends API
{
    private const DEFAULT_LIMIT = 100;
    private const MAX_LIMIT = 500;
    private const MAX_QUERY_LENGTH = 100;
    private const MAX_QUERY_WORDS = 10;

    public function __construct()
    {
        parent::__construct();
        // each endpoint authenticates its own caller
        $this->needAuthentication = false;
    }

    public function call($name, $params)
    {
        switch ($name) {
            case 'ecmsWebhook':
                return $this->ecmsWebhook();
            case 'courses':
                return $this->courses($params);
            case 'courseCategories':
                return $this->courseCategories();
            case 'assignCourse':
                return $this->assignCourse($params);
            default:
                return $this->failure(404, 'The requested API method is not available.');
        }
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
        $filter = '';
        foreach ($q === '' ? [] : array_slice(explode(' ', $q), 0, self::MAX_QUERY_WORDS) as $word) {
            // ! escapes the wildcards (and SQL Server's [) the same way on MySQL and SQL Server
            $like = "'%" . sql_escape_string(strtr($word, ['!' => '!!', '%' => '!%', '_' => '!_', '[' => '!['])) . "%' ESCAPE '!'";
            $filter .= ' AND (c.name LIKE ' . $like . ' OR c.code LIKE ' . $like . ' OR c.description LIKE ' . $like . ')';
        }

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
        $res = sql_query('SELECT c.idCourse, c.code, c.name, c.description, c.course_type, c.idCategory, cat.path' . $from . $filter
            . ' ORDER BY c.name' . sql_get_limit($limit, ($page - 1) * $limit, true));
        while ($res && ($row = sql_fetch_assoc($res))) {
            $courses[] = [
                'course_id' => (string) $row['idCourse'],
                'course_title' => $row['name'],
                'course_url' => EcmsTask::courseUrl($tenant, (int) $row['idCourse']),
                'code' => $row['code'],
                'course_type' => $row['course_type'],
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
     * enrolment email naming the supervisor. Assigning a course again changes nothing and sends nothing (200).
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
        $supervisor = is_array($body['supervisor'] ?? null) ? $body['supervisor'] : [];
        $learnerEmail = strtolower(trim((string) ($learner['email'] ?? '')));
        $supervisorEmail = strtolower(trim((string) ($supervisor['email'] ?? '')));
        if (strlen($learnerEmail) > 255 || !filter_var($learnerEmail, FILTER_VALIDATE_EMAIL)) {
            return $this->failure(400, 'learner.email must be a valid email address');
        }
        if ($supervisorEmail === '') {
            return $this->failure(400, 'supervisor.email is required');
        }
        // the token decides who the supervisor is; the field only confirms PMS sent the token of the person assigning
        if ($supervisorEmail !== strtolower(trim((string) ($caller['email'] ?? '')))) {
            return $this->failure(403, 'supervisor.email must be the user the token belongs to');
        }

        $courseId = (string) ($params['course_id'] ?? '');
        $res = ctype_digit($courseId)
            ? sql_query('SELECT c.idCourse, c.name, c.description, c.mediumTime' . self::ministryCourses($idOrg) . ' AND c.idCourse = ' . (int) $courseId)
            : false;
        $course = $res ? sql_fetch_assoc($res) : false;
        if (!$course) {
            return $this->failure(404, 'Course not found');
        }

        $supervisorName = trim((string) ($caller['firstname'] ?? '') . ' ' . (string) ($caller['lastname'] ?? ''));
        try {
            [$result, $emailSent] = PmsAssignment::assign($idOrg, $tenant, $course,
                ['email' => $learnerEmail, 'name' => (string) ($learner['name'] ?? '')],
                ['email' => $supervisorEmail, 'name' => $supervisorName]);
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
            ],
        ];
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
