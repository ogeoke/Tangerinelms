<?php

defined('IN_TANGERINE365') or exit('Direct access is forbidden.');

require_once _base_ . '/api/lib/lib.api.php';

/**
 * Endpoints other 1Gov applications call on the LMS (see api/routes.php):
 * POST /api/ecms/webhook  events from Gov ECMS, authenticated by their signature
 * GET  /api/courses       the course list of a ministry for Gov PMS, authenticated by a 1Gov SSO token (the user's ministry)
 *                         or, when no one is signed in, by a service token with a Tenant-ID header naming the ministry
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
        require_once _base_ . '/lib/OneGov/OneGovAuthService.php';
        require_once _lms_ . '/lib/lib.course.php';
        require_once _lms_ . '/lib/lib.ecms_task.php';

        $ministry = $this->callerMinistry();
        if (isset($ministry['success'])) {
            return $ministry;
        }
        [$idOrg, $tenant] = $ministry;

        $page = max(1, (int) ($params['page'] ?? 1));
        $limit = min(self::MAX_LIMIT, max(1, (int) ($params['limit'] ?? self::DEFAULT_LIMIT)));
        $scope = ' FROM %lms_course WHERE tenant_id = ' . $idOrg . ' AND status IN (' . CST_AVAILABLE . ', ' . CST_EFFECTIVE . ')';

        [$total] = sql_fetch_row(sql_query('SELECT COUNT(*)' . $scope));

        $courses = [];
        $res = sql_query('SELECT idCourse, code, name, description, course_type' . $scope . ' ORDER BY name' . sql_get_limit($limit, ($page - 1) * $limit, true));
        while ($res && ($row = sql_fetch_assoc($res))) {
            $courses[] = [
                'course_id' => (string) $row['idCourse'],
                'course_title' => $row['name'],
                'course_url' => EcmsTask::courseUrl($tenant, (int) $row['idCourse']),
                'code' => $row['code'],
                'course_type' => $row['course_type'],
                'description' => trim(strip_tags((string) $row['description'])),
            ];
        }

        return ['success' => true, 'courses' => $courses, 'meta' => ['page' => $page, 'limit' => $limit, 'total' => (int) $total]];
    }

    /** @return array [LMS org id, 1Gov tenant id] of the ministry the caller may read, or a failure response */
    private function callerMinistry(): array
    {
        $authorization = (string) $this->request->headers->get('Authorization', '');
        if (!preg_match('/^Bearer\s+(\S+)$/i', $authorization, $matches)) {
            return $this->failure(401, 'A 1Gov token or service token is required');
        }

        if (RestAPI::serviceTokenIsValid($matches[1], (string) \EnvUtil::getEnv('API_SERVICE_TOKENS'))) {
            $tenant = trim((string) $this->request->headers->get('Tenant-ID', ''));
            if ($tenant === '') {
                return $this->failure(400, 'Tenant-ID is required with a service token');
            }
            $safeTenant = sql_escape_string($tenant);
            $res = sql_query("SELECT orgId, domain FROM core_domain_configs WHERE domain = '$safeTenant' OR ecms_tenant_id = '$safeTenant'");
            $row = $res ? sql_fetch_assoc($res) : false;

            return $row ? [(int) $row['orgId'], (string) $row['domain']] : $this->failure(403, 'This ministry is not set up on the LMS');
        }

        $sso = \Tangerine365\lib\OneGov\OneGovAuthService::getInstance();
        $user = $sso->validateToken($matches[1]);
        if ($user === null) {
            return $this->failure(401, 'The token was rejected');
        }

        $tenant = (string) ($user['tenantId'] ?? '');
        $idOrg = $tenant !== '' ? (int) $sso->getOrgIdByTenantId($tenant) : 0;

        return $idOrg > 0 ? [$idOrg, $tenant] : $this->failure(403, 'This ministry is not set up on the LMS');
    }

    private function failure(int $status, string $message): array
    {
        http_response_code($status);

        return ['success' => false, 'message' => $message];
    }
}
