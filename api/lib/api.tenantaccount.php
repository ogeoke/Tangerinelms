<?php

declare(strict_types=1);

use Tangerine365\lib\Encryption\SSLEncryption;

defined('IN_TANGERINE365') or exit('Direct access is forbidden.');

require_once _base_ . '/api/lib/lib.api.php';
require_once _base_ . '/multitenancy/TenantHelper.php';
require_once _base_ . '/multitenancy/TenantContext.php';
require_once _base_ . '/multitenancy/lib.tenant_utils.php';
require_once _base_ . '/lib/lib.utils_ext.php';

class Tenantaccount_API extends API
{
    /**
     * Required fields for tenant account creation
     */
    const REQUIRED_FIELDS = [
        'tenantId',
        'organisationName',
        'domain',
        'offerId',
        'projectId',
        'tenantEmail'
    ];

    /**
     * Field labels for error messages
     */
    const FIELD_LABELS = [
        'tenantId' => 'Tenant ID',
        'organisationName' => 'Organisation Name',
        'domain' => 'Domain',
        'offerId' => 'Offer ID',
        'projectId' => 'Project ID',
        'tenantEmail' => 'Tenant Email'
    ];

    public function __construct()
    {
        parent::__construct();
        $this->needAuthentication = false;
    }

    public function index(array $params = []): array
    {
        try {
            if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
                http_response_code(405);
                return [
                    'success' => false,
                    'error' => 'Method Not Allowed',
                    'message' => 'This endpoint only accepts POST requests'
                ];
            }
            // Check if this is a cloud instance
            if (!isCloudInstance()) {
                http_response_code(403);
                return [
                    'success' => false,
                    'error' => 'Forbidden',
                    'message' => 'This endpoint is only available on cloud instances'
                ];
            }

            // Check if the client name is "1Gov"
            $clientName = getClientName();
            if (strtolower($clientName) !== '1gov') {
                http_response_code(403);
                return [
                    'success' => false,
                    'error' => 'Forbidden',
                    'message' => 'This endpoint is only available for 1Gov client'
                ];
            }

            // Get request data (from POST body or params)
            $requestData = $this->getRequestData($params);

            // Validate required fields
            $validation = $this->validateRequestData($requestData);
            if (!$validation['valid']) {
                http_response_code(400);
                return [
                    'success' => false,
                    'error' => 'Validation Error',
                    'message' => $validation['message'],
                    'missing_fields' => $validation['missing_fields']
                ];
            }

            // Transform request data to TenantHelper format
            $transformedData = $this->transformPayload($requestData);

            // Create tenant using TenantHelper
            $result = TenantHelper::createTenantViaApi($transformedData);

            \Tangerine365\lib\Audit\AuditLog::record('Tenant Account Creation', [
                'summary' => !empty($result['success']) ? 'Tenant account created (REST API)' : 'Tenant account creation failed (REST API)',
                'event_type' => 'tenant.account_created',
                'category' => 'tenant',
                'result' => !empty($result['success']) ? \Tangerine365\lib\Audit\AuditLog::RESULT_SUCCESS : \Tangerine365\lib\Audit\AuditLog::RESULT_FAILED,
                'resource' => \Tangerine365\lib\Audit\AuditLog::resource('tenant', $result['data']['orgId'] ?? null, null, ['label' => 'Tenant']),
                'context' => ['Source' => 'REST API', 'External tenant ID' => $requestData['tenantId'] ?? '', 'Offer ID' => $requestData['offerId'] ?? '', 'Project ID' => $requestData['projectId'] ?? '', 'Error' => $result['error'] ?? ''],
            ]);

            if ($result['success']) {
                $this->storeTenantMetadata((int)$result['data']['orgId'], $requestData['tenantId'], $requestData['offerId'], $requestData['projectId']);

                http_response_code(201);
                return [
                    'success' => true,
                    'data' => [
                        'accountId' => $result['data']['orgId'],
                        'createdTime' => date('Y-m-d\TH:i:s.0000'),
                        'isActive' => true
                    ]
                ];
            }

            http_response_code(400);
            return [
                'success' => false,
                'error' => $result['error'] ?? 'Unknown error',
                'message' => $result['message'] ?? 'Tenant account creation failed'
            ];

        } catch (Exception $e) {
            $code = $e->getCode() >= 400 && $e->getCode() < 600 ? $e->getCode() : 500;
            http_response_code($code);

            return [
                'success' => false,
                'error' => $e->getMessage(),
                'message' => 'Tenant account creation failed: ' . $e->getMessage()
            ];
        }
    }

    /**
     * Get request data from POST body or parameters
     *
     * @param array $params
     * @return array
     */
    private function getRequestData(array $params): array
    {
        // Try to get JSON data from POST body first
        $rawInput = file_get_contents('php://input');
        if (!empty($rawInput)) {
            $jsonData = json_decode($rawInput, true);
            if (is_array($jsonData)) {
                return $jsonData;
            }
        }

        // Fall back to params
        return $params;
    }

    /**
     * Validate the incoming request data
     *
     * @param array $data
     * @return array
     */
    private function validateRequestData(array $data): array
    {
        $missingFields = [];

        foreach (self::REQUIRED_FIELDS as $field) {
            if (empty($data[$field])) {
                $missingFields[] = [
                    'field' => $field,
                    'label' => self::FIELD_LABELS[$field] ?? $field
                ];
            }
        }

        if (!empty($missingFields)) {
            return [
                'valid' => false,
                'message' => 'The following required fields are missing',
                'missing_fields' => $missingFields
            ];
        }

        // Validate email format
        if (!filter_var($data['tenantEmail'], FILTER_VALIDATE_EMAIL)) {
            return [
                'valid' => false,
                'message' => 'Invalid email address format for tenantEmail',
                'missing_fields' => []
            ];
        }

        return [
            'valid' => true,
            'message' => 'Validation successful'
        ];
    }

    /**
     * Transform the incoming payload to TenantHelper format
     *
     * @param array $data
     * @return array
     */
    private function transformPayload(array $data): array
    {
        // Use domain as username
        $username = strtolower(trim($data['domain']));

        // Ensure it meets minimum length requirement (4 chars)
        if (strlen($username) < 4) {
            throw new Exception("Domain must be at least 4 characters long to be used as username");
        }

        // Use fixed password
        $password = '1Gov';

        return [
            // Original fields
            'tenantId' => $data['tenantId'],
            'organisationName' => $data['organisationName'],
            'domain' => $data['domain'],
            'offerId' => $data['offerId'],
            'projectId' => $data['projectId'],
            'tenantEmail' => $data['tenantEmail'],

            // Required fields for TenantHelper
            'company_name' => $data['organisationName'],
            'email' => $data['tenantEmail'],
            'username' => $username,
            'password' => $password,
            'firstname' => 'Admin',
            'lastname' => 'User',
        ];
    }

    /**
     * Store tenant metadata (tenantId, offerId and projectId)
     * These are stored as JSON in the metadata column of core_domain_configs
     *
     * @param int $orgId Organization ID
     * @param string $tenantId Tenant ID
     * @param string $offerId Offer ID
     * @param string $projectId Project ID
     * @return void
     */
    private function storeTenantMetadata(int $orgId, string $tenantId, string $offerId, string $projectId): void
    {
        try {
            // Create metadata array
            $metadata = [
                'tenantId' => $tenantId,
                'offerId' => $offerId,
                'projectId' => $projectId,
                'createdAt' => date('Y-m-d H:i:s')
            ];

            // Store as JSON in the metadata column
            $metadataJson = json_encode($metadata);

            $query = "UPDATE core_domain_configs 
                      SET metadata = '" . sanitizeData($metadataJson) . "' 
                      WHERE orgId = " . (int)$orgId;
            sql_query($query);
        } catch (Exception $e) {
            logError("Failed to store tenant metadata: " . $e->getMessage());
        }
    }

    /**
     * Get a tenant account by ID
     *
     * @param array $params
     * @return array
     */
    public function get(array $params = []): array
    {
        try {
            if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
                http_response_code(405);
                return [
                    'success' => false,
                    'error' => 'Method Not Allowed',
                    'message' => 'This endpoint only accepts GET requests'
                ];
            }

            if (!isCloudInstance()) {
                http_response_code(403);
                return [
                    'success' => false,
                    'error' => 'Forbidden',
                    'message' => 'This endpoint is only available on cloud instances'
                ];
            }

            $clientName = getClientName();
            if (strtolower($clientName) !== '1gov') {
                http_response_code(403);
                return [
                    'success' => false,
                    'error' => 'Forbidden',
                    'message' => 'This endpoint is only available for 1Gov client'
                ];
            }

            if (empty($params[0])) {
                http_response_code(400);
                return [
                    'success' => false,
                    'error' => 'Bad Request',
                    'message' => 'Missing required parameter: accountId'
                ];
            }

            $accountId = (int)$params[0];

            $tenant = TenantContext::getTenantByOrgId($accountId);

            if (!$tenant) {
                http_response_code(404);
                return [
                    'success' => false,
                    'error' => 'Not Found',
                    'message' => 'Tenant account not found',
                ];
            }

            $metadata = [];
            if (!empty($tenant['metadata'])) {
                $metadata = json_decode($tenant['metadata'], true);
            }

            $createdTime = !empty($metadata['createdAt'])
                ? date('Y-m-d\TH:i:s.000+0000', strtotime($metadata['createdAt']))
                : null;

            http_response_code(200);
            return [
                'success' => true,
                'data' => [
                    'accountId' => (int)$tenant['orgId'],
                    'tenantId' => $metadata['tenantId'] ?? null,
                    'organisationName' => $tenant['title'] ?? null,
                    'domain' => $tenant['domain'] ?? null,
                    'offer' => [
                        'offerId' => $metadata['offerId'] ?? null,
                        'offerName' => 'TangerineLMS Pro'
                    ],
                    'projectId' => $metadata['projectId'] ?? null,
                    'tenantEmail' => $tenant['admin_email'] ?? null,
                    'createdTime' => $createdTime,
                    'isActive' => ($tenant['is_active'] ?? 0) == 1
                ]
            ];

        } catch (Exception $e) {
            $code = $e->getCode() >= 400 && $e->getCode() < 600 ? $e->getCode() : 500;
            http_response_code($code);

            return [
                'success' => false,
                'error' => $e->getMessage(),
                'message' => 'Failed to retrieve tenant account: ' . $e->getMessage()
            ];
        }
    }

    public function call($name, $params)
    {
        $response = false;

        // Handle numeric accountId passed as function name (e.g., GET /api/tenantAccount/123)
        if (is_numeric($name) && $_SERVER['REQUEST_METHOD'] === 'GET') {
            array_unshift($params, $name);
            return $this->get($params);
        }

        switch (strtolower($name)) {
            case 'create':
            case 'createaccount':
            case 'index':
                $response = $this->index($params);
                break;
            case 'get':
            case 'getaccount':
                $response = $this->get($params);
                break;
            default:
                $response = parent::call($name, $params);
        }

        return $response;
    }
}

