<?php

/*
 * Tangerine365 - The E-Learning Suite
 *
 * Copyright (c) 2013-2026 (Tangerine365)
 * https://www.tangerinelms.com
 * License https://www.gnu.org/licenses/old-licenses/gpl-2.0.txt
 *
 * based on FORMA - The E-Learning Suite, Copyright (c) 2013-2023 (Forma), https://www.formalms.org
 * from docebo 4.0.5 CE 2008-2012 (c) docebo
 * License https://www.gnu.org/licenses/old-licenses/gpl-2.0.txt
 */

use Tangerine365\lib\Get;

defined('IN_TANGERINE365') or exit('Direct access is forbidden.');

require_once _base_ . '/api/lib/lib.api.php';
require_once _base_ . '/lib/lib.utils.php';

/**
 * Two-Factor Authentication API for mobile applications
 *
 * Handles 2FA initialization and verification for LMS mobile app
 */
class Twofa_API extends API
{
    public function __construct()
    {
        parent::__construct();
        // 2FA endpoints require user to be authenticated
        $this->needAuthentication = true;
    }

    /**
     * Mark the current auth token as 2FA-verified, unlocking all API endpoints.
     */
    private function markTwofaVerified()
    {
        $token = Tangerine365\lib\Get::req('auth', DOTY_STRING, false);
        if (empty($token)) {
            return;
        }
        $query = "UPDATE %adm_rest_authentication SET twofa_verified = 1 WHERE token = '" . addslashes($token) . "'";
        sql_query($query);
        $this->auditTwofa(true);
    }

    /**
     * Audit event for the second factor verification of the current API session.
     */
    private function auditTwofa($ok, $method = '')
    {
        $currentUser = \Tangerine365\lib\Tangerine365User::getCurrentUser();
        \Tangerine365\lib\Audit\AuditLog::record($ok ? 'Two-Factor Verification' : 'Two-Factor Verification Failed', [
            'summary' => $ok ? 'Second factor verified (REST API)' : 'Second factor verification failed (REST API)',
            'event_type' => $ok ? 'auth.2fa_verified' : 'auth.2fa_failed',
            'category' => 'security',
            'result' => $ok ? \Tangerine365\lib\Audit\AuditLog::RESULT_SUCCESS : \Tangerine365\lib\Audit\AuditLog::RESULT_FAILED,
            'severity' => $ok ? 'info' : 'warning',
            'resource' => \Tangerine365\lib\Audit\AuditLog::user((int) $currentUser->getIdSt()),
            'context' => array_filter(['Source' => 'REST API', 'Method' => $method]),
        ]);
    }

    /**
     * Initialize 2FA verification
     *
     * Checks the authenticated user's 2FA configuration and returns
     * appropriate response based on enabled methods
     *
     * Route: POST /api/auth/init2fa
     *
     * @param array $params Request parameters
     * @return array Response with 2FA configuration
     */
    public function init2fa($params)
    {
        try {
            // Get current authenticated user
            $currentUser = \Tangerine365\lib\Tangerine365User::getCurrentUser();

            if ($currentUser->isAnonymous()) {
                http_response_code(401);
                return [
                    'success' => false,
                    'message' => 'User is not authenticated',
                ];
            }

            $useridst = $currentUser->getIdSt();
            $useremail = $currentUser->getEmail();
            $username = $currentUser->getFirstName();
            $userid = $currentUser->getUserId();
            $userLevelId = $this->aclManager->getUserLevelId($useridst);

            // Check if 2FA is required for this user's level
            if (!Tangerine2FA::require2FAIfAllowed($userid, $userLevelId)) {
                return [
                    'success' => true,
                    'requires_2fa' => false,
                    'message' => '2FA is not required for your account',
                ];
            }

            // Initialize 2FA
            Tangerine2FA::init();

            // Check if 2FA is enabled globally
            $twoFAConfig = Tangerine2FA::get2FAConfig();

            if (!$twoFAConfig['twofa_enabled']) {
                return [
                    'success' => true,
                    'requires_2fa' => false,
                ];
            }

            // Determine which methods are available
            $method = $twoFAConfig['twofa_method'];

            switch ($method) {
                case 'email':
                    // Generate and send OTP
                    $otpResult = Tangerine2FA::generateAndSendOtp($useridst);
                    if ($otpResult['success']) {
                        return [
                            'success' => true,
                            'requires_2fa' => true,
                            'method' => 'email',
                            'message' => 'OTP has been sent to your email',
                        ];
                    } else {
                        http_response_code(500);
                        return [
                            'success' => false,
                            'message' => 'Failed to send OTP: ' . $otpResult['message'],
                        ];
                    }

                case 'authenticator':
                    // Check if authenticator is already set up
                    if (empty($twoFAConfig['twofa_secret'])) {
                        // Need setup - return QR code and secret
                        $authDetails = Tangerine2FA::getQRCode($useridst, $useremail);
                        return [
                            'success' => true,
                            'requires_setup' => true,
                            'message' => 'Authenticator app setup required. You can scan the QR code using an authenticator app (Google Authenticator, Microsoft Authenticator, etc.) or manually enter the setup key provided below.',
                            'setup_options' => [
                                'browser_setup' => 'Scan this QR code using your authenticator app',
                                'mobile_setup' => 'If you prefer to use the app, manually enter the setup key below',
                                'setup_url' => 'You can also complete the setup on the browser version'
                            ],
                            'secret' => $authDetails['secret'],
                            'qr_code' => $authDetails['qrCode'],
                            'manual_entry_key' => $authDetails['secret'],
                        ];
                    } else {
                        // Authenticator already set up - user should enter code
                        return [
                            'success' => true,
                            'requires_2fa' => true,
                            'method' => 'authenticator',
                            'message' => 'Please enter the 6-digit code from your authenticator app',
                        ];
                    }

                case 'both':
                    // Both methods are enabled: let the user choose before generating
                    // any verification code. No OTP is generated/sent here - once the
                    // user picks email, resend2fa sends it and verify2fa completes the
                    // flow. If the authenticator app is not configured yet, the setup
                    // details are included right away so the user can scan them while
                    // deciding.
                    $setupNeeded = empty($twoFAConfig['twofa_secret']);

                    $response = [
                        'success' => true,
                        'requires_2fa' => true,
                        'method' => 'both',
                        'method_selection_required' => true,
                        'available_methods' => ['email', 'authenticator'],
                        'authenticator_setup_required' => $setupNeeded,
                        'twofa_expiry_time' => $twoFAConfig['twofa_expiry_time'],
                        'message' => 'Multiple 2FA methods are available. '
                            . 'Please choose whether you want to receive a code by email or use your authenticator app.',
                    ];

                    if ($setupNeeded) {
                        $authDetails = Tangerine2FA::getQRCode($useridst, $useremail);
                        $response['secret'] = $authDetails['secret'];
                        $response['qr_code'] = $authDetails['qrCode'];
                        $response['manual_entry_key'] = $authDetails['secret'];
                    }

                    return $response;

                default:
                    http_response_code(400);
                    return [
                        'success' => false,
                        'message' => 'Invalid 2FA configuration',
                    ];
            }
        } catch (\Throwable $e) {
            http_response_code(500);
            return [
                'success' => false,
                'message' => 'An unexpected error occurred: ' . $e->getMessage(),
            ];
        }
    }

    /**
     * Verify 2FA code
     *
     * Validates the provided 2FA code (either email OTP or authenticator code)
     *
     * Route: POST /api/auth/verify2fa
     *
     * Expected request body:
     * {
     *   "method": "email|authenticator",
     *   "code": "123456"
     * }
     *
     * @param array $params Request parameters
     * @return array Response with verification result
     */
    public function verify2fa($params)
    {
        try {
            // Get current authenticated user
            $currentUser = \Tangerine365\lib\Tangerine365User::getCurrentUser();

            if ($currentUser->isAnonymous()) {
                http_response_code(401);
                return [
                    'success' => false,
                    'message' => 'User is not authenticated',
                ];
            }

            $userid = $currentUser->getUserId();
            $useridst = $currentUser->getIdSt();
            $userLevelId = $currentUser->getUserLevelId();

            // Check if 2FA is required for this user's level
            if (!Tangerine2FA::require2FAIfAllowed($userid, $userLevelId)) {
                http_response_code(400);
                return [
                    'success' => false,
                    'message' => '2FA is not required for your account',
                ];
            }

            // Get request parameters
            $method = $params['method'] ?? null;
            $code = $params['code'] ?? null;

            // Validate required parameters
            if (empty($method) || empty($code)) {
                http_response_code(400);
                return [
                    'success' => false,
                    'message' => 'Missing required parameters: method and code',
                ];
            }

            // Validate method
            if (!in_array($method, ['email', 'authenticator'])) {
                http_response_code(400);
                return [
                    'success' => false,
                    'message' => 'Invalid method. Must be either "email" or "authenticator"',
                ];
            }

            $useridst = $currentUser->getIdSt();
            $useremail = $currentUser->getEmail();
            $twoFAConfig = Tangerine2FA::get2FAConfig();

            // Check if authenticator setup is required
            if ($method === 'authenticator' || 
                ($method === 'email' && in_array($twoFAConfig['twofa_method'], ['authenticator', 'both']))) {
                
                // If authenticator method is required but not setup, return setup info
                if (empty($twoFAConfig['twofa_secret'])) {
                    $authDetails = Tangerine2FA::getQRCode($useridst, $useremail);
                    http_response_code(400);
                    return [
                        'success' => false,
                        'requires_setup' => true,
                        'message' => 'Authenticator app is not yet configured. Please set it up to use this method.',
                        'setup_options' => [
                            'browser_setup' => 'Visit the browser version to scan the QR code and set up your authenticator',
                            'mobile_setup' => 'Use the setup key below to manually configure your authenticator app'
                        ],
                        'secret' => $authDetails['secret'],
                        'manual_entry_key' => $authDetails['secret'],
                        'qr_code' => $authDetails['qrCode'],
                    ];
                }
            }

            // Validate and verify the code
            if ($method === 'email') {
                $result = Tangerine2FA::validateOtp($code, $useremail, $useridst);
                if ($result['success']) {
                    // Clean up the OTP after successful verification
                    Tangerine2FA::deleteOtp($useridst, $useremail);
                    // Unlock the token for all other endpoints
                    $this->markTwofaVerified();
                    return [
                        'success' => true,
                        'message' => '2FA verification successful',
                    ];
                } else {
                    $this->auditTwofa(false, 'email');
                    http_response_code(400);
                    return [
                        'success' => false,
                        'message' => $result['message'] ?? 'Invalid or expired code',
                    ];
                }
            } elseif ($method === 'authenticator') {
                // Verify authenticator setup exists
                if (empty($twoFAConfig['twofa_secret'])) {
                    http_response_code(400);
                    $authDetails = Tangerine2FA::getQRCode($useridst, $useremail);
                    return [
                        'success' => false,
                        'requires_setup' => true,
                        'message' => 'Authenticator app is not configured. Please set it up first.',
                        'setup_options' => [
                            'browser_setup' => 'Visit the browser version to scan the QR code',
                            'mobile_setup' => 'Use the setup key below to manually configure the authenticator app'
                        ],
                        'secret' => $authDetails['secret'],
                        'manual_entry_key' => $authDetails['secret'],
                        'qr_code' => $authDetails['qrCode'],
                    ];
                }

                $result = Tangerine2FA::verifyAuthenticatorOTP($code, $useridst);
                if ($result['success']) {
                    // Unlock the token for all other endpoints
                    $this->markTwofaVerified();
                    return [
                        'success' => true,
                        'message' => '2FA verification successful',
                    ];
                } else {
                    $this->auditTwofa(false, 'authenticator');
                    http_response_code(400);
                    return [
                        'success' => false,
                        'message' => $result['message'] ?? 'Invalid authenticator code',
                    ];
                }
            }

            http_response_code(400);
            return [
                'success' => false,
                'message' => 'Failed to verify 2FA code',
            ];
        } catch (\Throwable $e) {
            http_response_code(500);
            return [
                'success' => false,
                'message' => 'An unexpected error occurred: ' . $e->getMessage(),
            ];
        }
    }

    /**
     * Get current 2FA configuration for the authenticated user
     *
     * Returns the current 2FA settings without performing any operations
     *
     * Route: GET /api/auth/get2faconfig
     *
     * @param array $params Request parameters
     * @return array Current 2FA configuration
     */
    public function get2faconfig($params)
    {
        try {
            $currentUser = \Tangerine365\lib\Tangerine365User::getCurrentUser();

            if ($currentUser->isAnonymous()) {
                http_response_code(401);
                return [
                    'success' => false,
                    'message' => 'User is not authenticated',
                ];
            }

            $userid = $currentUser->getUserId();
            $useridst = $currentUser->getIdSt();
            $userLevelId = $this->aclManager->getUserLevelId($useridst);

            // Check if 2FA is required for this user's level
            $is2FARequired = Tangerine2FA::require2FAIfAllowed($userid, $userLevelId);

            Tangerine2FA::init();
            $config = Tangerine2FA::get2FAConfig();

            return [
                'success' => true,
                'data' => [
                    'enabled' => $config['twofa_enabled'],
                    'required_for_user' => $is2FARequired,
                    'method' => $config['twofa_method'],
                    'expiry_time' => $config['twofa_expiry_time'],
                ],
            ];
        } catch (\Throwable $e) {
            http_response_code(500);
            return [
                'success' => false,
                'message' => 'An unexpected error occurred: ' . $e->getMessage(),
            ];
        }
    }

    /**
     * Resend 2FA code (email only)
     *
     * Generates and sends a new OTP to the user's email
     *
     * Route: POST /api/auth/resend2fa
     *
     * @param array $params Request parameters
     * @return array Response with resend status
     */
    public function resend2fa($params)
    {
        try {
            $currentUser = \Tangerine365\lib\Tangerine365User::getCurrentUser();

            if ($currentUser->isAnonymous()) {
                http_response_code(401);
                return [
                    'success' => false,
                    'message' => 'User is not authenticated',
                ];
            }

            $useridst = $currentUser->getIdSt();
            $userid = $currentUser->getUserId();
            $userLevelId = $this->aclManager->getUserLevelId($useridst);

            // Check if 2FA is required for this user's level
            if (!Tangerine2FA::require2FAIfAllowed($userid, $userLevelId)) {
                http_response_code(400);
                return [
                    'success' => false,
                    'message' => '2FA is not required for your account',
                ];
            }

            // Get user's 2FA configuration
            $twoFAConfig = Tangerine2FA::get2FAConfig($useridst);

            // Resend is only applicable for email or both methods
            if ($twoFAConfig['twofa_method'] === 'authenticator') {
                http_response_code(400);
                return [
                    'success' => false,
                    'message' => 'OTP resend is not applicable for authenticator method. Please use your authenticator app to generate the verification code.',
                ];
            }

            // Generate and send new OTP
            $result = Tangerine2FA::generateAndSendOtp($useridst);

            if ($result['success']) {
                return [
                    'success' => true,
                    'message' => 'New OTP has been sent to your email',
                ];
            } else {
                http_response_code(500);
                return [
                    'success' => false,
                    'message' => $result['message'] ?? 'Failed to resend OTP',
                ];
            }
        } catch (\Throwable $e) {
            http_response_code(500);
            return [
                'success' => false,
                'message' => 'An unexpected error occurred: ' . $e->getMessage(),
            ];
        }
    }

    /**
     * Verify authenticator setup (first time)
     *
     * Confirms the authenticator setup by verifying the first code
     *
     * Route: POST /api/auth/verify2fasetup
     *
     * Expected request body:
     * {
     *   "code": "123456",
     *   "secret": "XXXXX..."
     * }
     *
     * @param array $params Request parameters
     * @return array Verification result
     */
    public function verify2fasetup($params)
    {
        try {
            $currentUser = \Tangerine365\lib\Tangerine365User::getCurrentUser();

            if ($currentUser->isAnonymous()) {
                http_response_code(401);
                return [
                    'success' => false,
                    'message' => 'User is not authenticated',
                ];
            }

            $userid = $currentUser->getUserId();
            $useridst = $currentUser->getIdSt();
            $userLevelId = $this->aclManager->getUserLevelId($useridst);

            // Check if 2FA is required for this user's level
            if (!Tangerine2FA::require2FAIfAllowed($userid, $userLevelId)) {
                http_response_code(400);
                return [
                    'success' => false,
                    'message' => '2FA is not required for your account',
                ];
            }

            $code = $params['code'] ?? null;
            $secret = $params['secret'] ?? null;

            if (empty($code) || empty($secret)) {
                http_response_code(400);
                return [
                    'success' => false,
                    'message' => 'Missing required parameters: code and secret',
                ];
            }

            $useridst = $currentUser->getIdSt();

            // Verify the authenticator setup
            $result = Tangerine2FA::verifyFirstTime2FA($useridst, $code, $secret);

            if ($result['success']) {
                // First-time authenticator setup counts as verification: unlock the token
                $this->markTwofaVerified();
                return [
                    'success' => true,
                    'message' => 'Authenticator setup verified successfully',
                ];
            } else {
                $this->auditTwofa(false, 'authenticator setup');
                http_response_code(400);
                return [
                    'success' => false,
                    'message' => $result['message'] ?? 'Invalid code for authenticator setup',
                ];
            }
        } catch (\Throwable $e) {
            http_response_code(500);
            return [
                'success' => false,
                'message' => 'An unexpected error occurred: ' . $e->getMessage(),
            ];
        }
    }
}
