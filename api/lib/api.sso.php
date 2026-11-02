<?php

declare(strict_types=1);

defined('IN_TANGERINE365') or exit('Direct access is forbidden.');

require_once _base_ . '/api/lib/lib.api.php';

class Sso_API extends API
{
    public function __construct()
    {
        parent::__construct();
        $this->needAuthentication = false;
    }
    /**
     * Verify SSO token and return user data
     */
    /**
     * Audit event for the verification of a single sign-on token (the token itself is never logged).
     */
    private function auditSsoVerify($ok, $reason = '', $row = null)
    {
        $username = is_array($row) ? ltrim((string) ($row['userid'] ?? ''), '/') : '';
        \Tangerine365\lib\Audit\AuditLog::record($ok ? 'SSO Token Verified' : 'SSO Token Rejected', [
            'summary' => $ok ? 'Single sign-on token verified' : 'Single sign-on token rejected: ' . $reason,
            'event_type' => $ok ? 'auth.sso_verified' : 'auth.sso_rejected',
            'category' => 'security',
            'result' => $ok ? \Tangerine365\lib\Audit\AuditLog::RESULT_SUCCESS : \Tangerine365\lib\Audit\AuditLog::RESULT_DENIED,
            'severity' => $ok ? 'info' : 'warning',
            'resource' => $ok && is_array($row) ? \Tangerine365\lib\Audit\AuditLog::resource('user', (int) $row['user_id'], $username) : null,
            'context' => array_filter(['Source' => 'REST API', 'Reason' => $reason]),
            'userid' => $username !== '' ? $username : 'unknown',
        ]);
    }

    public function verify(array $params): array
    {
        try {
            $token = $params['token'] ?? null;

            if (!$token || !is_string($token)) {
                http_response_code(400);
                return [
                    'success' => false,
                    'error' => 'Token is required',
                    'message' => 'Invalid request'
                ];
            }

            $token = addslashes($token);

            $query = "
                SELECT 
                    t.user_id,
                    t.expires_at,
                    t.used,
                    u.userid,
                    u.email,
                    u.firstname,
                    u.lastname
                FROM core_sso_tokens t
                JOIN %adm_user u ON u.idst = t.user_id
                WHERE t.token = '$token'
                LIMIT 1
            ";

            $res = sql_query($query);

            if (!$res || sql_num_rows($res) === 0) {
                $this->auditSsoVerify(false, 'Invalid token');
                http_response_code(401);
                return [
                    'success' => false,
                    'error' => 'Invalid token',
                    'message' => 'SSO verification failed'
                ];
            }

            $row = sql_fetch_assoc($res);

            if ((int)$row['used'] === 1) {
                $this->auditSsoVerify(false, 'Token already used', $row);
                http_response_code(401);
                return [
                    'success' => false,
                    'error' => 'Token already used',
                    'message' => 'SSO token is no longer valid'
                ];
            }

            if (!empty($row['expires_at']) && strtotime($row['expires_at']) < time()) {
                $this->auditSsoVerify(false, 'Token expired', $row);
                http_response_code(401);
                return [
                    'success' => false,
                    'error' => 'Token expired',
                    'message' => 'SSO token has expired'
                ];
            }

            sql_query("UPDATE core_sso_tokens SET used = 1 WHERE token = '$token'");
            $this->auditSsoVerify(true, '', $row);

            return [
                'success' => true,
                'data' => [
                    'name' => trim($row['firstname'] . ' ' . $row['lastname']),
                    'email' => $row['email'],
                    'user_id' => (int)$row['user_id'],
                ],
                'message' => 'SSO verified successfully'
            ];

        } catch (\Throwable $e) {
            $code = ($e->getCode() >= 400 && $e->getCode() < 600) ? $e->getCode() : 500;

            http_response_code($code);

            return [
                'success' => false,
                'error' => $e->getMessage(),
                'message' => 'SSO verification failed'
            ];
        }
    }

    public function call($name, $params)
    {
        $response = false;

        switch (strtolower($name)) {
            case 'verify':
            case 'verifytoken':
                $response = $this->verify($params);
                break;
            default:
                $response = parent::call($name, $params);
        }

        logError($response);
        return $response;
    }
}