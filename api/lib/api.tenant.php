<?php

declare(strict_types=1);

use Tangerine365\lib\Encryption\SSLEncryption;

defined('IN_TANGERINE365') or exit('Direct access is forbidden.');

require_once _base_ . '/api/lib/lib.api.php';
require_once _base_ . '/multitenancy/TenantHelper.php';

class Tenant_API extends API
{
    public function createTenant(array $params): array
    {
        try {
            $result = TenantHelper::createTenantViaApi($params);
            
            \Tangerine365\lib\Audit\AuditLog::record('Tenant Creation', [
                'summary' => !empty($result['success']) ? 'Tenant created (REST API)' : 'Tenant creation failed (REST API)',
                'event_type' => 'tenant.created',
                'category' => 'tenant',
                'result' => !empty($result['success']) ? \Tangerine365\lib\Audit\AuditLog::RESULT_SUCCESS : \Tangerine365\lib\Audit\AuditLog::RESULT_FAILED,
                'resource' => \Tangerine365\lib\Audit\AuditLog::resource('tenant', $result['data']['orgId'] ?? null, $params['name'] ?? ($params['tenant_name'] ?? null), ['label' => 'Tenant']),
                'context' => ['Source' => 'REST API', 'Error' => $result['error'] ?? ''],
            ]);

            if ($result['success']) {
                http_response_code(201);
                return [
                    'success' => true,
                    'data' => $result['data'],
                    'message' => 'Tenant created successfully'
                ];
            }

            http_response_code(400);
            return [
                'success' => false,
                'error' => $result['error'] ?? 'Unknown error',
                'message' => $result['message'] ?? 'Tenant creation failed'
            ];

        } catch (Exception $e) {
            $code = $e->getCode() >= 400 && $e->getCode() < 600 ? $e->getCode() : 500;
            http_response_code($code);

            return [
                'success' => false,
                'error' => $e->getMessage(),
                'message' => 'Tenant creation failed: ' . $e->getMessage()
            ];
        }
    }

    public function call($name, $params)
    {
        $response = false;

        switch (strtolower($name)) {
            case 'create':
            case 'createtenant':
                $response = $this->createTenant($params);
                break;
            default:
                $response = parent::call($name, $params);
        }

        return $response;
    }
}