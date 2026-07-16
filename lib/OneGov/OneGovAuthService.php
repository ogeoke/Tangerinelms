<?php

/*
 * 1Gov SSO Integration for Forma LMS
 *
 * Handles SSO authentication between the 1Gov parent application
 * and this Forma LMS instance. Users authenticated in 1Gov are
 * seamlessly logged into the LMS without re-entering credentials.
 */

namespace FormaLms\lib\OneGov;

defined('IN_FORMA') or exit('Direct access is forbidden.');

/**
 * 1Gov SSO Authentication Service
 *
 * Detects 1Gov instances, validates tokens via the 1Gov API,
 * finds or creates Forma LMS users, and establishes sessions.
 */
class OneGovAuthService
{
    /**
     * @var self|null Singleton instance
     */
    private static ?self $instance = null;

    /**
     * @var \FormaACLManager|null
     */
    private $aclManager;

    /**
     * Cached API response from validateToken()
     * @var array|null
     */
    private $validatedUserData;

    /**
     * Get singleton instance
     */
    public static function getInstance(): self
    {
        if (self::$instance === null) {
            self::$instance = new self();
        }

        return self::$instance;
    }

    private function __construct()
    {
    }

    // =========================================================================
    // Detection
    // =========================================================================

    /**
     * Determine whether this installation is a 1Gov instance.
     *
     * Checks CLIENT_NAME and APP_INSTANCE environment variables.
     */
    public static function is1Gov(): bool
    {
        $clientName = strtolower(getClientName() ?: '');
        $instance = strtolower(\EnvUtil::getEnv('APP_INSTANCE') ?: '');

        return $clientName === '1gov' || $instance === '1gov';
    }

    // =========================================================================
    // Token Handling
    // =========================================================================

    /**
     * Check whether a 1Gov token cookie is present.
     */
    public static function hasToken(): bool
    {
        return !empty($_COOKIE['token']);
    }

    /**
     * Extract the token from the cookie.
     *
     * @return string|null The raw token value, or null if absent
     */
    public static function getToken(): ?string
    {
        if (!self::hasToken()) {
            return null;
        }

        return trim((string) $_COOKIE['token']);
    }


    /**
     * Determine whether automatic SSO authentication should be attempted.
     *
     * Returns true only when:
     * - This is a 1Gov instance
     * - The user is not already authenticated
     * - A token cookie is present
     */
    public static function shouldAuthenticate(): bool
    {
        if (!self::is1Gov()) {
            return false;
        }

        $currentUser = \FormaLms\lib\FormaUser::getCurrentUser();
        if ($currentUser->isLoggedIn()) {
            return false;
        }

        if (!self::hasToken()) {
            return false;
        }

        // Do not trigger SSO for AJAX/background polling routes
        $requestUri = $_SERVER['REQUEST_URI'] ?? '';
        if (strpos($requestUri, 'check_inactivity') !== false) {
            return false;
        }

        return true;
    }

    // =========================================================================
    // Token Validation (1Gov API)
    // =========================================================================

    /**
     * Validate the token against the 1Gov API and retrieve user data.
     *
     * @return array|null User data array on success, null on failure
     */
    public function validateToken(): ?array
    {
        $token = self::getToken();
        if ($token === null) {
            self::logSsoError('Token is null or empty');

            return null;
        }

        $apiUrl = $this->getApiUrl();
        if (empty($apiUrl)) {
            self::logSsoError('ONEGOV_USER_API environment variable is not configured');

            return null;
        }

        $userData = $this->callOneGovApi($apiUrl, $token);
        if ($userData === null) {
            return null;
        }

        // Validate required fields
        $requiredFields = ['user_id', 'email'];
        foreach ($requiredFields as $field) {
            if (empty($userData[$field])) {
                self::logSsoError('API response missing required field: ' . $field);

                return null;
            }
        }

        $this->validatedUserData = $userData;

        return $userData;
    }

    /**
     * Get the 1Gov API URL from environment configuration.
     */
    private function getApiUrl(): string
    {
        return \EnvUtil::getEnv('ONEGOV_USER_API') ?: '';
    }

    /**
     * Call the 1Gov API to validate the token and retrieve user details.
     *
     * @param string $apiUrl  The API endpoint URL
     * @param string $token   The bearer token (never logged)
     * @return array|null     Decoded JSON response on success, null on failure
     */
    private function callOneGovApi(string $apiUrl, string $token): ?array
    {
        $connectTimeout = 10;
        $requestTimeout = 30;

        $ch = curl_init();

        curl_setopt_array($ch, [
            CURLOPT_URL => $apiUrl,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => $requestTimeout,
            CURLOPT_CONNECTTIMEOUT => $connectTimeout,
            CURLOPT_HTTPHEADER => [
                'Authorization: Bearer ' . $token,
                'Accept: application/json',
            ],
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_FOLLOWLOCATION => false,
        ]);

        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlError = curl_error($ch);
        $curlErrno = curl_errno($ch);
        curl_close($ch);

        if ($curlError) {
            self::logSsoError('cURL error calling 1Gov API', [
                'curl_errno' => $curlErrno,
                'curl_error' => $curlError,
            ]);

            return null;
        }

        if ($httpCode < 200 || $httpCode >= 300) {
            self::logSsoError('1Gov API returned non-success HTTP status', [
                'http_status' => $httpCode,
            ]);

            return null;
        }

        $decoded = json_decode($response, true);
        if (json_last_error() !== JSON_ERROR_NONE) {
            self::logSsoError('1Gov API response is not valid JSON', [
                'json_error' => json_last_error_msg(),
            ]);

            return null;
        }

        if (!is_array($decoded)) {
            self::logSsoError('1Gov API response is not an array');

            return null;
        }

        return $decoded;
    }

    // =========================================================================
    // User Management
    // =========================================================================

    /**
     * Find an existing Forma LMS user matching the 1Gov user data.
     *
     * Lookup order:
     * 1. by onegov_id (stable external identifier)
     * 2. by email (fallback for existing/migrated users)
     *
     * If matched by email, associates the onegov_id with the existing account.
     *
     * @param array $userData Validated user data from 1Gov API
     * @return array|null     User info array (numeric keys) or null if not found
     */
    public function findUser(array $userData): ?array
    {
        $aclManager = $this->getAclManager();
        $onegovId = $userData['user_id'] ?? '';
        $email = $userData['email'] ?? '';

        // 1. Lookup by onegov_id
        if (!empty($onegovId) && sql_column_exists('core_user', 'onegov_id')) {
            $userInfo = $aclManager->getUserInfoByField('onegov_id', $onegovId);
            if ($userInfo !== false) {
                return $userInfo;
            }
        }

        // 2. Fallback: lookup by email (case-insensitive)
        if (!empty($email)) {
            $userInfo = $aclManager->getUserByEmail(strtolower(trim($email)));
            if ($userInfo !== false) {
                // Associate onegov_id with this existing account
                $this->associateOneGovId($userInfo[ACL_INFO_IDST], $onegovId);

                return $userInfo;
            }
        }

        return null;
    }

    /**
     * Associate a 1Gov external ID with an existing Forma LMS user.
     *
     * @param int    $idst     The user's idst
     * @param string $onegovId The 1Gov external user ID
     */
    private function associateOneGovId(int $idst, string $onegovId): void
    {
        if (empty($onegovId) || !sql_column_exists('core_user', 'onegov_id')) {
            return;
        }

        $escapedId = sql_escape_string($onegovId);
        sql_query("UPDATE core_user SET onegov_id = '{$escapedId}' WHERE idst = " . (int) $idst);
    }

    /**
     * Create/import a new user from 1Gov API data.
     *
     * Follows the pattern established by registerLdapUser() in lib.aclmanager.php.
     *
     * @param array $userData Validated user data from 1Gov API
     * @return int|false      The new user's idst on success, false on failure
     */
    public function importUser(array $userData)
    {
        $aclManager = $this->getAclManager();

        $onegovId = $userData['user_id'] ?? '';
        $email = strtolower(trim($userData['email'] ?? ''));
        $firstName = $userData['first_name'] ?? '';
        $lastName = $userData['last_name'] ?? '';
        $username = $userData['username'] ?? $this->generateUsername($email, $onegovId);

        // Generate an unusable random password (SSO-only accounts)
        $password = md5(uniqid((string) rand(), true));
        $alreadyEncrypted = true;

        // Ensure username is unique
        $username = $this->ensureUniqueUsername($username);

        $idst = $aclManager->registerUser(
            $username,
            $firstName,
            $lastName,
            $password,
            $email,
            '',   // avatar
            '',   // signature
            $alreadyEncrypted,
            false, // idst
            '',    // pwd_expire_at
            '',    // force_change
            false, // facebook_id
            false, // twitter_id
            false, // linkedin_id
            false, // google_id
            null,  // tenant_id
            1      // email_verified
        );

        if (!$idst) {
            self::logSsoError('Failed to register user via registerUser()', [
                'username' => $username,
                'email' => $email,
            ]);

            return false;
        }

        // Store onegov_id
        $this->associateOneGovId($idst, $onegovId);

        // Set lastenter (following registerLdapUser pattern)
        $aclManager->updateUser(
            $idst,
            false, false, false, false, false, false, false,
            date('Y-m-d H:i:s')
        );

        // Subscribe to base groups (following registerLdapUser pattern)
        $this->addToBaseGroups($idst);

        // Accept privacy policy if configured
        $this->acceptPrivacyPolicy($idst);

        return $idst;
    }

    /**
     * Generate a username from email or onegov_id when not provided by the API.
     */
    private function generateUsername(string $email, string $onegovId): string
    {
        if (!empty($email)) {
            $parts = explode('@', $email);
            return $parts[0];
        }

        return 'onegov_' . preg_replace('/[^a-zA-Z0-9]/', '', $onegovId);
    }

    /**
     * Ensure the username is unique by appending a numeric suffix if needed.
     */
    private function ensureUniqueUsername(string $username): string
    {
        $aclManager = $this->getAclManager();
        $original = $username;
        $counter = 1;

        while ($aclManager->getUser(false, '/' . $username)) {
            $username = $original . '_' . $counter;
            $counter++;
        }

        return $username;
    }

    /**
     * Add user to the standard base groups.
     * Follows the pattern from registerLdapUser().
     */
    private function addToBaseGroups(int $idst): void
    {
        $aclManager = $this->getAclManager();

        // USER level group
        $userGroup = $aclManager->getGroup(false, ADMIN_GROUP_USER);
        if (!empty($userGroup[ACL_INFO_IDST])) {
            $aclManager->addToGroup($userGroup[ACL_INFO_IDST], $idst);
        }

        // Root orgchart group
        $ocGroup = $aclManager->getGroup(false, '/oc_0');
        if (!empty($ocGroup[ACL_INFO_IDST])) {
            $aclManager->addToGroup($ocGroup[ACL_INFO_IDST], $idst);
        }

        // Root orgchart detail group
        $ocdGroup = $aclManager->getGroup(false, '/ocd_0');
        if (!empty($ocdGroup[ACL_INFO_IDST])) {
            $aclManager->addToGroup($ocdGroup[ACL_INFO_IDST], $idst);
        }
    }

    /**
     * Accept privacy policy for newly created users.
     */
    private function acceptPrivacyPolicy(int $idst): void
    {
        try {
            $precompileLms = new \PrecompileLms();
            $policyId = $precompileLms->getPrivacyPolicyId();
            if ($policyId) {
                $precompileLms->setAcceptingPolicy($idst, $policyId, true);
            }
        } catch (\Throwable $e) {
            // Privacy policy acceptance is non-critical
        }
    }

    // =========================================================================
    // Session / Login
    // =========================================================================

    /**
     * Establish a Forma LMS session for the authenticated user.
     *
     * This replicates the exact session establishment pattern used by
     * HomepageAdmController::sso() in appCore/controllers/HomepageAdmController.php:1045-1061.
     *
     * Steps:
     * 1. Create FormaUser instance from the username
     * 2. Set language preference
     * 3. Call AuthenticationManager::saveUser() to establish the session
     *
     * @param array $userInfo User info array (numeric keys, as returned by getUser/getUserByEmail)
     * @return int            Result code from AuthenticationManager::saveUser()
     */
    public function loginUser(array $userInfo): int
    {
        $username = $userInfo[ACL_INFO_USERID];

        $user = new \FormaLms\lib\FormaUser($username, 'public_area');
        \Lang::set($user->getUserPreference()->getLanguage());

        $authManager = new \AuthenticationManager();
        $result = $authManager->saveUser($user);

        return $result;
    }

    // =========================================================================
    // Main SSO Entry Point
    // =========================================================================

    /**
     * Perform the complete 1Gov SSO flow.
     *
     * This is the main method called from the application entry points.
     * It orchestrates: detection → token validation → user lookup/creation → session → redirect.
     *
     * @return bool True if authentication succeeded and user was logged in
     */
    public function authenticate(): bool
    {
        if (!self::shouldAuthenticate()) {
            return false;
        }

        // Validate token with 1Gov API
        $userData = $this->validateToken();
        if ($userData === null) {
            return false;
        }

        // Find or create the user
        $userInfo = $this->findUser($userData);

        if ($userInfo === null) {
            // User does not exist — import
            $idst = $this->importUser($userData);
            if (!$idst) {
                self::logSsoError('Failed to import 1Gov user', [
                    'email' => $userData['email'] ?? '',
                ]);

                return false;
            }

            // Reload user info after creation
            $aclManager = $this->getAclManager();
            $userInfo = $aclManager->getUser($idst, false);
            if (empty($userInfo)) {
                self::logSsoError('Failed to load newly created user', ['idst' => $idst]);

                return false;
            }
        }

        // Check user is not suspended
        if (($userInfo['valid'] ?? 0) == 0) {
            self::logSsoError('1Gov SSO: user account is suspended', [
                'idst' => $userInfo[ACL_INFO_IDST] ?? 0,
            ]);

            return false;
        }

        // Establish Forma LMS session
        $result = $this->loginUser($userInfo);

        if ($result === USER_SAVED) {
            // Log successful SSO authentication
            $this->logSsoSuccess($userInfo);

            return true;
        }

        // Handle specific result codes that should still count as "logged in"
        // (PWD_ELAPSED, MANDATORY_FIELDS — user is authenticated but needs to complete a step)
        if (in_array($result, [PWD_ELAPSED, MANDATORY_FIELDS], true)) {
            $this->logSsoSuccess($userInfo);

            return true;
        }

        self::logSsoError('AuthenticationManager::saveUser() returned unexpected code', [
            'result_code' => $result,
        ]);

        return false;
    }

    // =========================================================================
    // Helpers
    // =========================================================================

    /**
     * Get the ACL manager instance.
     */
    private function getAclManager(): \FormaACLManager
    {
        if ($this->aclManager === null) {
            $this->aclManager = \FormaLms\lib\Forma::getAclManager();
        }

        return $this->aclManager;
    }

    /**
     * Get the redirect URL after successful SSO authentication.
     *
     * @return string URL path to redirect to
     */
    public function getPostLoginRedirect(): string
    {
        $session = \FormaLms\lib\Session\SessionManager::getInstance()->getSession();

        // Check for forced password renewal
        if ($session->has('must_renew_pwd')) {
            return 'lms/profile/renewalpwd';
        }

        // Check for mandatory fields compilation
        if ($session->has('request_mandatory_fields_compilation')) {
            return 'lms/precompile/show';
        }

        // Default: LMS homepage for regular users, admin for admins
        $currentUser = \FormaLms\lib\FormaUser::getCurrentUser();
        if ($currentUser->isLoggedIn() && $currentUser->isAdmin()) {
            return 'adm/dashboard/show';
        }

        return _homepage_;
    }

    // =========================================================================
    // Logging
    // =========================================================================

    /**
     * Log a 1Gov SSO error. Never logs the raw token or Authorization header.
     */
    private static function logSsoError(string $message, array $extra = []): void
    {
        $context = array_merge([
            'stage' => '1gov_sso',
            'uri' => $_SERVER['REQUEST_URI'] ?? '',
        ], $extra);

        if (function_exists('logError')) {
            logError('[1GOV SSO] ' . $message);
        }

        if (class_exists('ApplicationLogger')) {
            \ApplicationLogger::logError('[1GOV SSO] ' . $message, $context);
        }
    }

    /**
     * Log a successful 1Gov SSO authentication.
     */
    private function logSsoSuccess(array $userInfo): void
    {
        $userIdst = $userInfo[ACL_INFO_IDST] ?? 0;
        $userId = $userInfo[ACL_INFO_USERID] ?? '';
        $email = $userInfo[ACL_INFO_EMAIL] ?? '';
        $relativeUserId = $this->getAclManager()->relativeId($userId);

        if (function_exists('logError')) {
            logError('[1GOV SSO] Authentication successful for user: ' . $relativeUserId . ' (ID: ' . $userIdst . ')');
        }
    }
}
