<?php

defined('IN_TANGERINE365') or exit('Direct access is forbidden.');

require_once _base_ . '/api/lib/lib.api.php';

/**
 * Endpoints other 1Gov applications call on the LMS (see api/routes.php):
 * POST /api/ecms/webhook  events from Gov ECMS, authenticated by their signature
 * GET  /api/courses       the course list of the caller's ministry for Gov PMS, authenticated by a 1Gov SSO token
 */
class Integration_API extends API
{
    private const DEFAULT_LIMIT = 100;
    private const MAX_LIMIT = 500;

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

        try {
            return ['success' => true, 'message' => EcmsTask::handle($event)];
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
        require_once _base_ . '/lib/OneGov/OneGovAuthService.php';
        require_once _lms_ . '/lib/lib.course.php';

        $authorization = (string) $this->request->headers->get('Authorization', '');
        if (!preg_match('/^Bearer\s+(\S+)$/i', $authorization, $matches)) {
            return $this->failure(401, 'A 1Gov token is required');
        }

        $sso = \Tangerine365\lib\OneGov\OneGovAuthService::getInstance();
        $user = $sso->validateToken($matches[1]);
        if ($user === null) {
            return $this->failure(401, 'The 1Gov token was rejected');
        }

        $tenant = (string) ($user['tenantId'] ?? '');
        $idOrg = $tenant !== '' ? (int) $sso->getOrgIdByTenantId($tenant) : 0;
        if ($idOrg <= 0) {
            return $this->failure(403, 'This ministry is not set up on the LMS');
        }

        $page = max(1, (int) ($params['page'] ?? 1));
        $limit = min(self::MAX_LIMIT, max(1, (int) ($params['limit'] ?? self::DEFAULT_LIMIT)));
        $scope = ' FROM %lms_course WHERE tenant_id = ' . $idOrg . ' AND status IN (' . CST_AVAILABLE . ', ' . CST_EFFECTIVE . ')';

        [$total] = sql_fetch_row(sql_query('SELECT COUNT(*)' . $scope));
        $site = rtrim((string) \Tangerine365\lib\OneGov\OneGovAuthService::getOneGovSiteUrl('lms', $tenant), '/');

        $courses = [];
        $res = sql_query('SELECT idCourse, code, name, description, course_type' . $scope . ' ORDER BY name' . sql_get_limit($limit, ($page - 1) * $limit, true));
        while ($res && ($row = sql_fetch_assoc($res))) {
            $courses[] = [
                'course_id' => (string) $row['idCourse'],
                'course_title' => $row['name'],
                'course_url' => $site . '/appLms/index.php?modname=course&op=aula&idCourse=' . (int) $row['idCourse'],
                'code' => $row['code'],
                'course_type' => $row['course_type'],
                'description' => trim(strip_tags((string) $row['description'])),
            ];
        }

        return ['success' => true, 'courses' => $courses, 'meta' => ['page' => $page, 'limit' => $limit, 'total' => (int) $total]];
    }

    private function failure(int $status, string $message): array
    {
        http_response_code($status);

        return ['success' => false, 'message' => $message];
    }
}
