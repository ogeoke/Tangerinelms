<?php

/*
 * 1Gov SSO Integration for Tangerine365 LMS
 *
 * Handles SSO authentication between the 1Gov parent application
 * and this Tangerine365 LMS instance. Users authenticated in 1Gov are
 * seamlessly logged into the LMS without re-entering credentials.
 */

namespace Tangerine365\lib\OneGov;

defined('IN_TANGERINE365') or exit('Direct access is forbidden.');

/**
 * 1Gov SSO Authentication Service
 *
 * Detects 1Gov instances, validates tokens via the 1Gov API,
 * finds or creates Tangerine365 LMS users, and establishes sessions.
 */
class OneGovAuthService
{
    /**
     * @var self|null Singleton instance
     */
    private static ?self $instance = null;

    /**
     * @var \Tangerine365ACLManager|null
     */
    private $aclManager;

    /**
     * Cached API response from validateToken()
     * @var array|null
     */
    private $validatedUserData;

    /**
     * The most recent authentication failure message, safe to display to users.
     */
    private ?string $lastAuthenticationError = null;

    /**
     * Permission string to internal level mapping
     */
    private const PERMISSION_MAP = [
        'Super Administrator' => 'godadmin',
        'Administrator'      => 'admin',
        'User'                => 'user',
    ];

    /**
     * Default language for imported users
     */
    private const DEFAULT_LANGUAGE = 'eng';

    /**
     * Stored as the last-seen 1Gov permission while the level comes from the .env designation, not from 1Gov:
     * once the user is no longer designated it differs from what 1Gov reports, so the level follows 1Gov again.
     */
    private const DESIGNATED_PERMISSION = 'Designated Super Administrator';

    /**
     * Session key used to persist the 1Gov token after successful login
     */
    private const SESSION_KEY_ONEGOV_TOKEN = 'onegov_token';

    /**
     * Session key indicating the user logged in via 1Gov SSO
     */
    private const SESSION_KEY_ONEGOV_LOGIN = 'onegov_login';

    /**
     * Session key storing the 1Gov tenant ID (e.g. "govlmssandbox")
     */
    private const SESSION_KEY_ONEGOV_TENANT_ID = 'onegov_tenant_id';

    /** Session key storing the 1Gov email of the signed-in user (designation check for the platform scope) */
    private const SESSION_KEY_ONEGOV_EMAIL = 'onegov_email';

    /** Session key: a designated Super Administrator is working on the base site, not their tenant */
    private const SESSION_KEY_PLATFORM_SCOPE = 'onegov_platform_scope';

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

    /**
     * Get the redirect URL back to the 1Gov admin portal.
     *
     * Returns the adminUI.url from the toggle details stored in the session
     * (populated from the 1Gov validate user API response).
     *
     * @return string The admin UI URL, or empty string if not available
     */
    public static function getRedirectUrl(): string
    {
        $session = \Tangerine365\lib\Session\SessionManager::getInstance()->getSession();
        $toggles = $session->get('onegov_toggle_details');

        if (is_array($toggles) && !empty($toggles['adminUI']['url'])) {
            return rtrim($toggles['adminUI']['url'], '/');
        }

        return rtrim(\EnvUtil::getEnv('ONEGOV_BASE_URL') ?: '', '/');
    }

    /**
     * Check whether the current user logged in via 1Gov SSO.
     *
     * @return bool True if the session was established through 1Gov authentication
     */
    public static function is1GovLogin(): bool
    {
        $manager = \Tangerine365\lib\Session\SessionManager::getInstance();

        if (!$manager) {
            return false;
        }

        $session = $manager->getSession();

        if (!$session) {
            return false;
        }

        return (bool) $session->get(self::SESSION_KEY_ONEGOV_LOGIN, false);
    }

    /**
     * Build the tenant-specific site URL for a 1Gov SSO login.
     *
     * Format: https://{tenantId}.{baseDomain}/{app}
     * e.g.   https://govlmssandbox.convergenceondemand.com/lms
     *
     * @param string $app The app identifier (e.g. "lms", "adm")
     * @return string|null The tenant URL, or null if not a 1Gov login
     */
    public static function getOneGovSiteUrl(string $app = 'lms', ?string $tenantId = null): ?string
    {
        if ($tenantId === null) {
            $session = \Tangerine365\lib\Session\SessionManager::getInstance()->getSession();
            $tenantId = $session->get(self::SESSION_KEY_ONEGOV_TENANT_ID, '');
        }

        if (empty($tenantId)) {
            return null;
        }

        $baseUrl = rtrim(\EnvUtil::getEnv('ONEGOV_BASE_URL') ?: '', '/');
        if (empty($baseUrl)) {
            return null;
        }

        // Extract scheme and host from ONEGOV_BASE_URL
        $parsed = parse_url($baseUrl);
        if (!$parsed || empty($parsed['scheme']) || empty($parsed['host'])) {
            return null;
        }

        $scheme = $parsed['scheme'];
        $host = $parsed['host'];

        return $scheme . '://' . $tenantId . '.' . $host . '/' . ltrim($app, '/');
    }

    /**
     * Render a 1Gov SSO error page with the custom branded layout and redirect option.
     *
     * @param string $message The error message to display
     */
    public static function renderErrorAndRedirect(string $message): void
    {
        $redirectUrl = self::getRedirectUrl();

        if (function_exists('is1GovSource') && is1GovSource() && $redirectUrl !== '') {
            \Util::jump_to($redirectUrl, '', false, true);
        }

        self::renderPortalPage(
            'Authentication Error',
            'Direct access to Gov Knowledge via URL is not permitted. Please sign in through the official 1Gov portal to access your courses.',
            $message
        );
    }

    /**
     * Whether the LMS's own login page may be used. Outside 1Gov always; on 1Gov, where people sign in through the
     * portal, only while ENABLE_LOCAL_LOGIN=true in .env (to sign in with the base admin account).
     */
    public static function isLocalLoginEnabled(): bool
    {
        return !self::is1Gov() || filter_var(\EnvUtil::getEnv('ENABLE_LOCAL_LOGIN') ?? false, FILTER_VALIDATE_BOOLEAN);
    }

    /**
     * Show the parking page and stop, unless the visitor is signed in, the local login is enabled, or the route is
     * one that must work without a session.
     */
    public static function parkVisitor(string $route): void
    {
        $open = [
            _verifycert_, // public certificate check
            _sso_,        // signed sign-in links created through the API
            // background calls of a page left open after its session ended: they expect JSON
            _homepage_base_ . '/check_inactivity',
            _homepage_base_ . '/keep_alive',
            _homepage_base_ . '/track_time',
        ];

        if (self::isLocalLoginEnabled()
            || \Tangerine365\lib\Tangerine365User::getCurrentUser()->isLoggedIn()
            || in_array($route, $open, true)) {
            return;
        }

        self::renderPortalPage(
            'Sign in through 1Gov',
            'The learning platform is available from the 1Gov portal. Please sign in there to access your courses.'
        );
    }

    /**
     * Render a full 1Gov page with a button to the portal, and stop.
     *
     * @param string $details Error details to show; without them the page carries the 1Gov logo instead of the alert icon
     */
    private static function renderPortalPage(string $title, string $text, string $details = ''): void
    {
        $redirectUrl = self::getRedirectUrl();
        $escapedTitle = htmlspecialchars($title, ENT_QUOTES, 'UTF-8');
        $escapedText = htmlspecialchars($text, ENT_QUOTES, 'UTF-8');
        $escapedMessage = htmlspecialchars($details, ENT_QUOTES, 'UTF-8');
        $escapedRedirect = htmlspecialchars($redirectUrl, ENT_QUOTES, 'UTF-8');
        $basePath = \Tangerine365\lib\Get::rel_path('base');
    ?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex">
    <title>Gov Knowledge | <?= $escapedTitle ?></title>
    <link rel="stylesheet" href="<?= $basePath ?>/templates/standard/static/main.min.css">
    <link rel="stylesheet" href="<?= $basePath ?>/templates/standard/static/style_override.css?v=<?= (int) @filemtime(_templates_ . '/standard/static/style_override.css') ?>">
    <link rel="stylesheet" href="<?= $basePath ?>/templates/standard/custom/1gov.css">

</head>
<body>
    <div class="onegov-error-container">
        <div class="onegov-error-card">
            <?php if ($escapedMessage !== '') { ?>
            <div class="onegov-error-icon-box">
                <i data-lucide="circle-alert"></i>
            </div>
            <?php } else { ?>
            <img src="<?= $basePath ?>/templates/standard/images/onegov_logo.png" alt="Gov Knowledge" style="max-width: 160px; margin: 0 auto 24px;">
            <?php } ?>
            <h3 class="onegov-error-title"><?= $escapedTitle ?></h3>
            <p class="onegov-error-text"><?= $escapedText ?></p>

            <?php if ($escapedMessage !== '') { ?>
            <div class="onegov-error-details">
                <div class="onegov-error-details-label">Error Details</div>
                <p class="onegov-error-details-msg"><?= $escapedMessage ?></p>
            </div>
            <?php } ?>

            <a href="<?= $escapedRedirect ?: '#' ?>" class="onegov-error-btn">
                Go to 1Gov Portal
                <i data-lucide="arrow-right" style="margin-left: 8px;"></i>
            </a>
        </div>
    </div>
</body>
</html>
        <?php
        exit;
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
     * Extract the token from the cookie, falling back to the session.
     *
     * Priority: cookie > session (cookie is set on initial redirect from 1Gov).
     *
     * @return string|null The raw token value, or null if absent
     */
    public static function getToken(): ?string
    {
        if (self::hasToken()) {
            return trim((string) $_COOKIE['token']);
        }

        $session = \Tangerine365\lib\Session\SessionManager::getInstance()->getSession();
        if ($session->has(self::SESSION_KEY_ONEGOV_TOKEN)) {
            return $session->get(self::SESSION_KEY_ONEGOV_TOKEN);
        }

        return null;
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

        $currentUser = \Tangerine365\lib\Tangerine365User::getCurrentUser();
        if ($currentUser->isLoggedIn()) {
            return false;
        }

        if (!self::hasToken()) {
            return false;
        }

        // Do not trigger SSO for AJAX/background polling routes
        $requestUri = $_SERVER['REQUEST_URI'] ?? '';
        if (strpos($requestUri, 'check_inactivity') !== false || strpos($requestUri, 'network_status') !== false) {
            return false;
        }

        return true;
    }

    /**
     * Keep a signed-in 1Gov session in line with the request it serves. SSO only runs for visitors who are not
     * signed in, so on its own a session outlives a change of 1Gov sign-in in the same browser, and a session for one
     * tenant can be shown on another tenant's address (the tenant subdomains share the LMS), with a misleading URL.
     * - The browser now carries the token of another 1Gov user or tenant: the LMS session is ended (locally; 1Gov
     *   is not signed out), so the SSO step that follows in the entry point signs in the person 1Gov has signed in.
     * - The session's tenant is not the tenant of the address: redirect to the same page on the tenant's own address.
     */
    public static function enforceSessionMatchesRequest(): void
    {
        if (!self::is1Gov() || !self::is1GovLogin() || !\Tangerine365\lib\Tangerine365User::getCurrentUser()->isLoggedIn()) {
            return;
        }

        $uri = (string) ($_SERVER['REQUEST_URI'] ?? '');
        if (strpos($uri, 'check_inactivity') !== false || strpos($uri, 'network_status') !== false) {
            return; // background polling
        }

        $session = \Tangerine365\lib\Session\SessionManager::getInstance()->getSession();
        $sessionTenant = strtolower((string) $session->get(self::SESSION_KEY_ONEGOV_TENANT_ID, ''));

        // 1. a different token: check whose it is (a refreshed token of the same person is only remembered)
        $sessionToken = (string) $session->get(self::SESSION_KEY_ONEGOV_TOKEN, '');
        $cookieToken = self::hasToken() ? trim((string) $_COOKIE['token']) : '';
        if ($cookieToken !== '' && $sessionToken !== '' && !hash_equals($sessionToken, $cookieToken)) {
            $userData = self::getInstance()->validateToken($cookieToken);
            if ($userData !== null) {
                $sameUser = strcasecmp(trim((string) ($userData['email'] ?? '')), trim((string) \Tangerine365\lib\Tangerine365User::getCurrentUser()->getEmail())) === 0
                    && strtolower((string) ($userData['tenantId'] ?? '')) === $sessionTenant;
                if (!$sameUser) {
                    self::logSsoError('1Gov sign-in changed in this browser: ending the LMS session of the previous user', [
                        'host' => $_SERVER['HTTP_HOST'] ?? '',
                        'session_tenant' => $sessionTenant,
                        'token_tenant' => (string) ($userData['tenantId'] ?? ''),
                    ]);
                    require_once _base_ . '/lib/lib.authenticationmanager.php';
                    \AuthenticationManager::logout();
                    // now a visitor: the entry point's SSO step, which runs next, signs in the person 1Gov has signed in
                    \Tangerine365\lib\Tangerine365User::loadUserFromSession();

                    return;
                }
                $session->set(self::SESSION_KEY_ONEGOV_TOKEN, $cookieToken);
                $session->save();
            }
        }

        // 2. signed in to one tenant, on another tenant's address
        $hostTenant = strtolower((string) \TenantContext::getSubdomain());
        if ($sessionTenant === '' || $hostTenant === '' || $hostTenant === $sessionTenant) {
            return;
        }
        $siteUrl = self::getOneGovSiteUrl('lms');
        if ($siteUrl === null) {
            return;
        }
        // keep the page: the part of the address from the platform folder on (appLms/..., appCore/..., index.php...)
        $page = preg_match('#/((?:appLms|appCore|appScs)/.*|index\.php.*)$#', $uri, $m) ? $m[1] : '';
        // the host is the tenant's own (from ONEGOV_BASE_URL), never taken from the request
        \Util::jump_to(rtrim($siteUrl, '/') . '/' . $page, '', false, true);
    }

    /**
     * Call the 1Gov SSO logout endpoint to invalidate the token server-side.
     *
     * @return string|null The returnUrl to redirect to on success, null on failure
     */
    public function callLogoutApi(): ?string
    {
        $token = self::getToken();
        if ($token === null) {
            self::logSsoError('Logout API: no token available');

            return null;
        }

        $apiUrl = rtrim(\EnvUtil::getEnv('ONEGOV_API_URL') ?: '', '/');
        $logoutPath = \EnvUtil::getEnv('ONEGOV_LOGOUT_URL') ?: '/sso/auth/logout';
        if (empty($apiUrl)) {
            self::logSsoError('Logout API: ONEGOV_API_URL not configured');

            return null;
        }

        $logoutUrl = $apiUrl . '/' . ltrim($logoutPath, '/');

        $ch = curl_init();
        curl_setopt_array($ch, [
            CURLOPT_URL => $logoutUrl,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 15,
            CURLOPT_CONNECTTIMEOUT => 10,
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
            self::logSsoError('Logout API: cURL error', [
                'curl_errno' => $curlErrno,
                'curl_error' => $curlError,
            ]);

            return null;
        }

        if ($httpCode < 200 || $httpCode >= 300) {
            self::logSsoError('Logout API: non-success HTTP status', [
                'http_status' => $httpCode,
            ]);

            return null;
        }

        $decoded = json_decode($response, true);
        if (!is_array($decoded) || ($decoded['status'] ?? '') !== 'SUCCESS') {
            self::logSsoError('Logout API: non-SUCCESS response', [
                'status' => $decoded['status'] ?? 'unknown',
            ]);

            return null;
        }

        return $decoded['returnUrl'] ?? null;
    }

    /**
     * Clear all persisted 1Gov session data (token, login flag, tenant ID).
     */
    public function clearTokenFromSession(): void
    {
        $session = \Tangerine365\lib\Session\SessionManager::getInstance()->getSession();
        $dirty = false;

        foreach ([self::SESSION_KEY_ONEGOV_TOKEN, self::SESSION_KEY_ONEGOV_LOGIN, self::SESSION_KEY_ONEGOV_TENANT_ID] as $key) {
            if ($session->has($key)) {
                $session->remove($key);
                $dirty = true;
            }
        }

        if ($dirty) {
            $session->save();
        }
    }

    // =========================================================================
    // Token Validation (1Gov API)
    // =========================================================================

    /**
     * Validate the token against the 1Gov API and retrieve user data.
     *
     * @param string|null $token A token sent to the API; the signed-in user's token when omitted
     *
     * @return array|null User data array on success, null on failure
     */
    public function validateToken(?string $token = null): ?array
    {
        $token = $token ?? self::getToken();
        if ($token === null) {
            self::logSsoError('Token is null or empty');

            return null;
        }

        $apiUrl = $this->getValidateUserUrl();
        if (empty($apiUrl)) {
            self::logSsoError('ONEGOV_API_URL or ONEGOV_VALIDATE_USER_URL environment variable is not configured');

            return null;
        }

        $rawResponse = $this->callOneGovApi($apiUrl, $token);
        if ($rawResponse === null) {
            return null;
        }

        if (($rawResponse['status'] ?? '') !== 'SUCCESS') {
            self::logSsoError('1Gov API returned non-SUCCESS status', [
                'status' => $rawResponse['status'] ?? 'unknown',
            ]);

            return null;
        }

        $userData = $rawResponse['user'] ?? null;
        if (!is_array($userData)) {
            self::logSsoError('1Gov API response missing user object');

            return null;
        }

        // Validate required fields
        $requiredFields = ['email'];
        foreach ($requiredFields as $field) {
            if (empty($userData[$field])) {
                self::logSsoError('API response missing required field: ' . $field);

                return null;
            }
        }

        // Store toggleDetails in session
        $toggleDetails = $userData['toggleDetails'] ?? null;
        if ($toggleDetails) {
            $session = \Tangerine365\lib\Session\SessionManager::getInstance()->getSession();
            $session->set('onegov_toggle_details', $toggleDetails);
            $session->save();
        }

        $this->validatedUserData = $userData;

        return $userData;
    }

    /**
     * Get the app switcher details from the session.
     *
     * The toggle data is populated from the 1Gov validate user API response
     * during SSO authentication and stored in the session.
     *
     * @return array|null The app switcher toggle details, or null if not available
     */
    public static function getToggleDetails(): ?array
    {
        $session = \Tangerine365\lib\Session\SessionManager::getInstance()->getSession();
        if ($session->has('onegov_toggle_details')) {
            $toggles = $session->get('onegov_toggle_details');
            if (is_array($toggles)) {
                return $toggles;
            }
        }

        return null;
    }

    /**
     * Build the full validate-user URL from environment configuration.
     *
     * Uses ONEGOV_API_URL + ONEGOV_VALIDATE_USER_URL.
     */
    private function getValidateUserUrl(): string
    {
        $apiUrl = rtrim(\EnvUtil::getEnv('ONEGOV_API_URL') ?: '', '/');
        $validatePath = \EnvUtil::getEnv('ONEGOV_VALIDATE_USER_URL') ?: '';

        return $apiUrl . '/' . ltrim($validatePath, '/');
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
     * Find an existing Tangerine365 LMS user matching the 1Gov user data.
     *
     * Lookup order:
     * 1. by onegov_id (token — stable external identifier from 1Gov)
     * 2. by email restricted to tenant (fallback for existing/migrated users)
     *
     * If matched by email, associates the onegov_id with the existing account.
     *
     * @param array $userData Validated user data from 1Gov API (the `user` object)
     * @return array|null     User info array (numeric keys) or null if not found
     */
    public function findUser(array $userData): ?array
    {
        $aclManager = $this->getAclManager();
        $onegovId = $userData['token'] ?? '';
        $email = $userData['email'] ?? '';
        $tenantId = $userData['tenantId'] ?? '';

        // 1. Lookup by onegov_id (token from 1Gov API)
        if (!empty($onegovId) && sql_column_exists('core_user', 'onegov_id')) {
            $userInfo = $aclManager->getUserInfoByField('onegov_id', $onegovId);
            if ($userInfo !== false) {
                return $userInfo;
            }
        }

        // 2. Fallback: lookup by email restricted to tenant
        if (!empty($email)) {
            $orgId = !empty($tenantId) ? $this->getOrgIdByTenantId($tenantId) : null;
            $userInfo = $aclManager->getUserByEmail(strtolower(trim($email)), $orgId);
            if ($userInfo !== false) {
                // Associate onegov_id with this existing account
                $this->associateOneGovId($userInfo[ACL_INFO_IDST], $onegovId);

                return $userInfo;
            }
        }

        return null;
    }

    /**
     * Associate a 1Gov external ID with an existing Tangerine365 LMS user.
     *
     * @param int    $idst     The user's idst
     * @param string $onegovId The 1Gov external user ID (token from 1Gov API)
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
     * Set the tenant_id (orgId) for a user in core_user.
     *
     * @param int $idst  The user's idst
     * @param int $orgId The orgId from core_domain_configs
     */
    private function setTenantId(int $idst, int $orgId): void
    {
        if (!sql_column_exists('core_user', 'tenant_id')) {
            return;
        }

        sql_query("UPDATE core_user SET tenant_id = " . (int) $orgId . " WHERE idst = " . (int) $idst);
    }

    /**
     * Create/import a new user from 1Gov API data.
     *
     * Follows the pattern established by registerLdapUser() in lib.aclmanager.php.
     *
     * @param array $userData Validated user data from 1Gov API (the `user` object)
     * @return int|false      The new user's idst on success, false on failure
     */
    public function importUser(array $userData)
    {
        $aclManager = $this->getAclManager();

        $onegovId = $userData['token'] ?? '';
        $email = strtolower(trim($userData['email'] ?? ''));
        $firstName = $userData['firstname'] ?? '';
        $lastName = $userData['lastname'] ?? '';
        $tenantId = $userData['tenantId'] ?? '';

        // A 1Gov user must belong to an organization already configured in LMS.
        // Validate this before registering anything so an invalid tenant cannot
        // leave behind an unassigned user account.
        $orgId = !empty($tenantId) ? $this->getOrgIdByTenantId($tenantId) : false;
        if ($orgId === false) {
            $this->lastAuthenticationError = 'Your organization is not configured in Gov Knowledge. Please contact your administrator.';
            self::logSsoError('Cannot import 1Gov user: organization not found', [
                'tenantId' => $tenantId,
                'email' => $email,
            ]);

            return false;
        }

        $username = $this->generateUsername($email, $firstName, $lastName, $tenantId);

        // Determine the internal permission level from the 1Gov permissions string (designated Super Administrators: always godadmin)
        $level = self::isPlatformSuperAdmin($userData) ? 'godadmin' : $this->mapPermissionLevel($userData['permissions'] ?? '');

        // Generate an unusable random password (SSO-only accounts)
        $password = '1Gov';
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
            $orgId, // tenant_id: the duplicate-email check must look in the tenant, not in the main site
            1      // email_verified
        );

        if (!$idst) {
            self::logSsoError('Failed to register user via registerUser()', [
                'username' => $username,
                'email' => $email,
            ]);

            return false;
        }

        // Store onegov_id (token from 1Gov API)
        $this->associateOneGovId($idst, $onegovId);
        $this->rememberPermission((int) $idst, self::isPlatformSuperAdmin($userData) ? self::DESIGNATED_PERMISSION : (string) ($userData['permissions'] ?? ''));

        // Set tenant_id to the orgId from core_domain_configs
        $this->setTenantId($idst, $orgId);

        // Set lastenter (following registerLdapUser pattern)
        $aclManager->updateUser(
            $idst,
            false, false, false, false, false, false, false,
            date('Y-m-d H:i:s')
        );

        // Tenant admins are set up exactly like TenantHelper::createTenant() does: admin and org chart
        // groups, registration code, then the admin profile bound to the tenant's node and courses.
        // Everyone else is subscribed to the groups for their level and tenant org chart.
        $org = sql_fetch_assoc(sql_query('SELECT path, code FROM core_org_chart_tree WHERE idOrg = ' . (int) $orgId)) ?: [];
        if ($level !== 'admin' || empty($org['code'])) {
            // no org code to resolve the node from (or not an admin): subscribe by level and org chart ids
            $this->addToGroups($idst, $level, $userData);
        }
        if ($level === 'admin') {
            $setup = \TenantHelper::setupAdminProfile($aclManager, $idst, [
                'orgchart' => $org['path'] ?? '',
                'reg_code' => $org['code'] ?? '',
                'reg_code_type' => 'tree_man',
                'language' => self::DEFAULT_LANGUAGE,
            ]);
            $assign = !empty($setup['success'])
                ? \TenantHelper::assignAdminProfile($username, $email, $orgId, $idst)
                : $setup;
            if (empty($assign['success'])) {
                self::logSsoError('Failed to assign tenant admin profile to 1Gov user', [
                    'username' => $username,
                    'orgId' => $orgId,
                    'message' => $assign['message'] ?? '',
                ]);
            }
        }

        // Accept privacy policy if configured
        $this->acceptPrivacyPolicy($idst);

        try {
            \Tangerine365\lib\Audit\AuditLog::record('User Created', [
                'summary' => 'User imported via 1Gov SSO',
                'event_type' => 'user.created',
                'category' => 'user',
                'result' => \Tangerine365\lib\Audit\AuditLog::RESULT_SUCCESS,
                'resource' => \Tangerine365\lib\Audit\AuditLog::resource('user', $idst, $username),
                'context' => [
                    'Authentication Method' => '1Gov SSO',
                    'Email' => $email,
                    'Permissions' => $userData['permissions'] ?? '',
                    'Level' => $level,
                    'Tenant' => $tenantId,
                    'Org ID' => $orgId,
                ],
                'userid' => $username,
            ]);
        } catch (\Throwable $e) {
            self::logSsoError('Failed to write 1Gov user import audit entry', ['error' => $e->getMessage()]);
        }

        return $idst;
    }

    /**
     * Map the 1Gov permission string to an internal permission level.
     *
     * @param string $permission The permission string from the 1Gov API
     * @return string            One of: 'godadmin', 'admin', 'user'
     */
    private function mapPermissionLevel(string $permission): string
    {
        return self::PERMISSION_MAP[$permission] ?? 'user';
    }

    /**
     * Whether this 1Gov user is a platform Super Administrator: everyone from a 1Gov tenant listed in
     * ONEGOV_SUPERADMIN_TENANTS, or an email listed in ONEGOV_SUPERADMIN_EMAILS (both comma-separated).
     * They keep their tenant account and are its Super Administrator (tenant admin) whatever permission 1Gov
     * reports, and can switch the session to the platform scope to work as the base Super Administrator.
     */
    public static function isPlatformSuperAdmin(array $userData): bool
    {
        $inList = static function (string $env, string $value): bool {
            $value = strtolower(trim($value));
            $list = array_filter(array_map('trim', explode(',', strtolower((string) \EnvUtil::getEnv($env)))));

            return $value !== '' && in_array($value, $list, true);
        };

        return $inList('ONEGOV_SUPERADMIN_TENANTS', (string) ($userData['tenantId'] ?? ''))
            || $inList('ONEGOV_SUPERADMIN_EMAILS', (string) ($userData['email'] ?? ''));
    }

    /** The signed-in 1Gov user is a designated platform Super Administrator (checked against .env on every call). */
    public static function canUsePlatformScope(): bool
    {
        if (!self::is1Gov() || !self::is1GovLogin()) {
            return false;
        }
        $session = \Tangerine365\lib\Session\SessionManager::getInstance()->getSession();

        return self::isPlatformSuperAdmin([
            'tenantId' => (string) $session->get(self::SESSION_KEY_ONEGOV_TENANT_ID, ''),
            'email' => (string) $session->get(self::SESSION_KEY_ONEGOV_EMAIL, ''),
        ]);
    }

    /**
     * The session works on the base site (global settings, all tenants) instead of the user's tenant. Read by
     * TenantContext and Tangerine365User, so it must stay cheap: the session flag is checked first.
     */
    public static function isPlatformScope(): bool
    {
        $manager = \Tangerine365\lib\Session\SessionManager::getInstance();
        $session = $manager ? $manager->getSession() : null;
        if (!$session || !$session->get(self::SESSION_KEY_PLATFORM_SCOPE, false)) {
            return false;
        }
        if (self::canUsePlatformScope()) {
            return true;
        }

        // no longer designated (removed from .env): back to the user's own tenant, never left without one.
        // The flag is cleared first, so the TenantContext calls below see no platform scope.
        $session->set(self::SESSION_KEY_PLATFORM_SCOPE, false);
        $session->save();
        $orgId = self::getInstance()->getOrgIdByTenantId((string) $session->get(self::SESSION_KEY_ONEGOV_TENANT_ID, ''));
        if ($orgId !== false) {
            \TenantContext::setTenantData((int) $orgId);
        }

        return false;
    }

    /**
     * Switch a designated Super Administrator between their tenant ("tenant") and the platform ("platform"), then
     * reload the admin home. The link carries the session signature so another site cannot switch it.
     */
    public static function switchScope(string $scope, string $signature): void
    {
        $session = \Tangerine365\lib\Session\SessionManager::getInstance()->getSession();
        if (!self::canUsePlatformScope() || !hash_equals((string) $session->get('mdsign', ''), $signature)) {
            return;
        }

        $toPlatform = $scope === 'platform';
        // the platform scope is for godadmins only: a user designated after this session signed in still holds the
        // level they signed in with (a tenant Administrator sees only their profile's users and courses), so promote
        // them now and rebuild the session user, as the SSO sign-in does
        if ($toPlatform && !self::getInstance()->ensureSessionSuperAdmin()) {
            return;
        }
        $session->set(self::SESSION_KEY_PLATFORM_SCOPE, $toPlatform);
        $session->save();
        if ($toPlatform) {
            \TenantContext::clearTenantData();
        } else {
            $orgId = self::getInstance()->getOrgIdByTenantId((string) $session->get(self::SESSION_KEY_ONEGOV_TENANT_ID, ''));
            if ($orgId !== false) {
                \TenantContext::setTenantData((int) $orgId);
            }
        }

        try {
            \Tangerine365\lib\Audit\AuditLog::record('Administration Scope Switched', [
                'summary' => $toPlatform ? 'Switched to platform administration' : 'Switched to tenant administration',
                'event_type' => 'auth.scope_switched',
                'category' => 'security',
                'result' => \Tangerine365\lib\Audit\AuditLog::RESULT_SUCCESS,
            ]);
        } catch (\Throwable $e) {
            self::logSsoError('Failed to write scope switch audit entry', ['error' => $e->getMessage()]);
        }

        \Util::jump_to('index.php?r=' . _homepage_);
    }

    /** Make the signed-in user godadmin in the database and in the session; false when that could not be done. */
    private function ensureSessionSuperAdmin(): bool
    {
        $user = \Tangerine365\lib\Tangerine365User::getCurrentUser();
        if ($user->getUserLevelId() === ADMIN_GROUP_GODADMIN) {
            return true;
        }

        $idst = (int) $user->getIdSt();
        $this->ensureSuperAdminLevel($idst);
        $userInfo = $this->getAclManager()->getUser($idst, false);
        if (empty($userInfo)) {
            return false;
        }
        $this->loginUser($userInfo); // rebuilds the session user: level and permissions are read again from the database

        return \Tangerine365\lib\Tangerine365User::getCurrentUser()->getUserLevelId() === ADMIN_GROUP_GODADMIN;
    }

    /** Keep a designated Super Administrator at godadmin, whatever permission 1Gov reports. */
    private function ensureSuperAdminLevel(int $idst): void
    {
        $aclManager = $this->getAclManager();
        foreach ([ADMIN_GROUP_ADMIN, ADMIN_GROUP_USER] as $levelPath) {
            $group = $aclManager->getGroupST($levelPath);
            if (!empty($group)) {
                $aclManager->removeFromGroup($group, $idst);
            }
        }
        $aclManager->addToGroup($aclManager->getGroupST(ADMIN_GROUP_GODADMIN), $idst);
        $this->rememberPermission($idst, self::DESIGNATED_PERMISSION);
    }

    /**
     * Generate a username from email or name components.
     *
     * Priority:
     * 1. Email local part (before @) - most stable and user-friendly
     * 2. Firstname + Lastname combination
     * 3. Optionally prepend orgCode for multi-tenant uniqueness
     *
     * @param string $email    The user's email from 1Gov API
     * @param string $firstName The user's first name
     * @param string $lastName The user's last name
     * @param string $tenantId The 1Gov tenant ID (e.g. "govlmssandbox")
     * @return string The generated username
     */
    private function generateUsername(string $email, string $firstName = '', string $lastName = '', string $tenantId = ''): string
    {
        // Extract email local part (part before @) as base username
        $base = '';
        if (!empty($email) && strpos($email, '@') !== false) {
            $base = explode('@', $email)[0];
        }

        // Fallback to firstname.lastname if email is not available
        if (empty($base)) {
            if (!empty($firstName)) {
                $base = strtolower(preg_replace('/[^a-zA-Z0-9]/', '', $firstName));
                if (!empty($lastName)) {
                   $base .= '.' . strtolower(preg_replace('/[^a-zA-Z0-9]/', '', $lastName));
               }
           }
       }

        // Sanitize: keep only alphanumeric and dot/hyphen
        $base = preg_replace('/[^a-zA-Z0-9._-]/', '', strtolower($base));

        // Add orgCode prefix if tenant ID is provided
        if (!empty($tenantId)) {
            $orgCode = $this->getOrgCodeByTenantId($tenantId);
            if ($orgCode) {
                return $orgCode . '/' . $base;
            }
        }

        return $base;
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
     * Add user to groups based on their permission level and tenant org chart.
     *
     * Permission mapping:
     *  - "Super Administrator" = godadmin
     *  - "Administrator"       = admin
     *  - "User"                 = user
     *
     * Tenant org chart:
     *  - Looks up the tenant by tenantId (1Gov) via core_domain_configs.domain
     *  - Adds user to /oc_{orgId} and /ocd_{orgId}
     *  - Applies enrollment rules for the new user
     *
     * @param int    $idst     The user's idst
     * @param string $level    The internal permission level (godadmin, admin, user)
     * @param array  $userData The full 1Gov user data (for tenant lookup)
     */
    private function addToGroups(int $idst, string $level, array $userData): void
    {
        $aclManager = $this->getAclManager();

        // Determine the level group path
        switch ($level) {
            case 'godadmin':
                $levelPath = ADMIN_GROUP_GODADMIN;
                break;
            case 'admin':
                $levelPath = ADMIN_GROUP_ADMIN;
                break;
            default:
                $levelPath = ADMIN_GROUP_USER;
                break;
        }

        // Subscribe to level group
        $group = $aclManager->getGroupST($levelPath);
        $aclManager->addToGroup($group, $idst);

        // Subscribe to root orgchart group
        $group = $aclManager->getGroupST('/oc_0');
        $aclManager->addToGroup($group, $idst);

        // Subscribe to root orgchart detail group
        $group = $aclManager->getGroupST('/ocd_0');
        $aclManager->addToGroup($group, $idst);

        // Resolve tenant and add to the correct org chart node
        $tenantId = $userData['tenantId'] ?? '';
        $entities = [];

        if (!empty($tenantId)) {
            $idOrg = $this->getOrgIdByTenantId($tenantId);

            if ($idOrg !== false) {
                $oc = $aclManager->getGroupST('/oc_' . $idOrg);
                $ocd = $aclManager->getGroupST('/ocd_' . $idOrg);
                $aclManager->addToGroup($oc, $idst);
                $aclManager->addToGroup($ocd, $idst);
                $entities[$oc] = $oc;
                $entities[$ocd] = $ocd;
            } else {
                self::logSsoError('1Gov tenantId not found in LMS domain configs', [
                    'tenantId' => $tenantId,
                ]);
            }
        }

        // Apply enrollment rules
        $enrollrules = new \EnrollrulesAlms();
        $enrollrules->newRules(
            '_NEW_USER',
            [$idst],
            self::DEFAULT_LANGUAGE,
            0, // idOrg
            !empty($entities) ? $entities : false
        );
    }

    /**
     * Resolve a 1Gov tenantId string to the internal LMS orgId.
     *
     * The 1Gov tenantId (e.g. "govlmssandbox") maps to the domain column
     * in core_domain_configs, which stores the subdomain/tenant identifier.
     *
     * @param string $tenantId The 1Gov tenant ID string
     * @return int|false       The orgId integer on success, false if not found
     */
    public function getOrgIdByTenantId(string $tenantId)
    {
        $tenantId = sql_escape_string(trim($tenantId));

        $res = sql_query(
            "SELECT orgId FROM core_domain_configs WHERE domain = '{$tenantId}' LIMIT 1"
        );

        if ($res && sql_num_rows($res) > 0) {
            $row = sql_fetch_assoc($res);
            return (int) $row['orgId'];
        }

        return false;
    }

    /**
     * Resolve a 1Gov tenantId string to the orgCode from core_domain_configs.
     *
     * @param string $tenantId The 1Gov tenant ID string
     * @return string|false    The orgCode string on success, false if not found
     */
    private function getOrgCodeByTenantId(string $tenantId)
    {
        $tenantId = sql_escape_string(trim($tenantId));

        $res = sql_query(
            "SELECT orgCode FROM core_domain_configs WHERE domain = '{$tenantId}' LIMIT 1"
        );

        if ($res && sql_num_rows($res) > 0) {
            $row = sql_fetch_assoc($res);
            return $row['orgCode'] ?: false;
        }

        return false;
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
     * Establish a Tangerine365 LMS session for the authenticated user.
     *
     * This replicates the exact session establishment pattern used by
     * HomepageAdmController::sso() in appCore/controllers/HomepageAdmController.php:1045-1061.
     *
     * Steps:
     * 1. Create Tangerine365User instance from the username
     * 2. Set language preference
     * 3. Call AuthenticationManager::saveUser() to establish the session
     *
     * @param array $userInfo User info array (numeric keys, as returned by getUser/getUserByEmail)
     * @return int            Result code from AuthenticationManager::saveUser()
     */
    public function loginUser(array $userInfo): int
    {
        $username = $userInfo[ACL_INFO_USERID];

        $user = new \Tangerine365\lib\Tangerine365User($username, 'public_area');
        \Lang::set($user->getUserPreference()->getLanguage());

        $authManager = new \AuthenticationManager();
        $result = $authManager->saveUser($user);

        return $result;
    }

    /**
     * Persist the 1Gov token and tenant context into the session for reuse across requests.
     *
     * After a successful SSO login the cookie may not be forwarded on every
     * subsequent call (e.g. AJAX, iframe, or cross-origin requests). Storing
     * the token in the session ensures it is available via getToken() even
     * when the cookie is absent.
     *
    * Also stores the tenant ID so site_url() can build the tenant-specific URL
    * and sets up the TenantContext for multi-tenant functionality.
    */
    private function persistTokenToSession(array $userData): void
    {
       $token = self::getToken();
       if ($token === null) {
           return;
       }

       $session = \Tangerine365\lib\Session\SessionManager::getInstance()->getSession();
       $session->set(self::SESSION_KEY_ONEGOV_TOKEN, $token);
       $session->set(self::SESSION_KEY_ONEGOV_LOGIN, true);
       $session->set(self::SESSION_KEY_ONEGOV_TENANT_ID, $userData['tenantId'] ?? '');
       $session->set(self::SESSION_KEY_ONEGOV_EMAIL, strtolower(trim((string) ($userData['email'] ?? ''))));
       $session->set(self::SESSION_KEY_PLATFORM_SCOPE, false); // every sign-in starts in the user's tenant
       $session->save();

       // Set tenant context for multi-tenant functionality
       $tenantId = $userData['tenantId'] ?? '';

       if (!empty($tenantId)) {
           $orgId = $this->getOrgIdByTenantId($tenantId);
           if ($orgId !== false) {
               \TenantContext::setTenantData((int) $orgId);
           }
       }
    }

    /** Courses recommended or assigned through PMS before the learner's first sign-in are enrolled now; a problem here never stops the login. */
    private function claimEcmsTasks(array $userInfo, array $userData): void
    {
        $idOrg = false;
        // the courses a supervisor assigned through PMS before then: on their own, so an ECMS problem never leaves them pending
        try {
            $idOrg = $this->getOrgIdByTenantId((string) ($userData['tenantId'] ?? ''));
            if ($idOrg) {
                require_once _lms_ . '/lib/lib.pms_assignment.php';
                \PmsAssignment::claimPending((int) $userInfo[ACL_INFO_IDST], (string) ($userData['email'] ?? ''), (int) $idOrg);
            }
        } catch (\Throwable $e) {
            self::logSsoError('PMS assignments could not be claimed at sign-in', ['error' => $e->getMessage()]);
        }
        try {
            if ($idOrg) {
                require_once _lms_ . '/lib/lib.ecms_task.php';
                \EcmsTask::claimPending((int) $userInfo[ACL_INFO_IDST], (string) ($userData['email'] ?? ''), (int) $idOrg);
                $token = self::getToken();
                if ($token !== null) {
                    \EcmsTask::openPending((int) $userInfo[ACL_INFO_IDST], $token);
                    \EcmsTask::refreshLearnerDetails((int) $userInfo[ACL_INFO_IDST], (string) ($userData['email'] ?? ''), $token, $userData);
                }
            }
        } catch (\Throwable $e) {
            self::logSsoError('ECMS tasks could not be claimed at sign-in', ['error' => $e->getMessage()]);
        }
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
        $this->lastAuthenticationError = null;

        if (!self::shouldAuthenticate()) {
            return false;
        }

        // Validate token with 1Gov API
        $userData = $this->validateToken();
        if ($userData === null) {
            self::logSsoError('Authentication failed: 1Gov token validation returned no user', [
                'host' => $_SERVER['HTTP_HOST'] ?? '',
                'token_source' => self::hasToken() ? 'cookie' : 'session',
                'token_length' => strlen((string) self::getToken()),
            ]);
            $this->auditSso(false, 'Token validation failed');

return false;
        }

        // Find or create the user
        $userInfo = $this->findUser($userData);

        if (class_exists('ApplicationLogger')) {
            \ApplicationLogger::logInfo('[1GOV SSO] login attempt', [
                'email' => $userData['email'] ?? '',
                'permissions' => $userData['permissions'] ?? '',
                'tenantId' => $userData['tenantId'] ?? '',
                'host' => $_SERVER['HTTP_HOST'] ?? '',
                'existingUser' => $userInfo ? [
                    'idst' => $userInfo[ACL_INFO_IDST] ?? null,
                    'userid' => $userInfo[ACL_INFO_USERID] ?? null,
                    'tenant_id' => $userInfo['tenant_id'] ?? null,
                ] : null,
            ]);
        }

        if ($userInfo === null) {
            // User does not exist — import
            $idst = $this->importUser($userData);
            if (!$idst) {
                self::logSsoError('Failed to import 1Gov user', [
                    'email' => $userData['email'] ?? '',
                ]);
                $this->auditSso(false, $this->lastAuthenticationError ?? 'User import failed', $userData);

                return false;
            }

            // Reload user info after creation
            $aclManager = $this->getAclManager();
            $userInfo = $aclManager->getUser($idst, false);
            if (empty($userInfo)) {
                self::logSsoError('Failed to load newly created user', ['idst' => $idst]);

                return false;
            }
        } else {
            // User exists — update permission level if it changed (designated Super Administrators stay godadmin)
            if (self::isPlatformSuperAdmin($userData)) {
                $this->ensureSuperAdminLevel((int) $userInfo[ACL_INFO_IDST]);
            } else {
                $this->syncPermissionLevel($userInfo, $userData);
            }

            // Ensure user is in the correct tenant org chart
            $this->syncTenantOrgGroup($userInfo, $userData);
        }

        // Check user is not suspended
        if (($userInfo[ACL_INFO_VALID] ?? 0) == 0) {
            self::logSsoError('1Gov SSO: user account is suspended', [
                'idst' => $userInfo[ACL_INFO_IDST] ?? 0,
            ]);
            $this->auditSso(false, 'Account suspended', $userData, $userInfo);

            return false;
        }

        // Establish Tangerine365 LMS session
        $result = $this->loginUser($userInfo);
        $this->claimEcmsTasks($userInfo, $userData);

        if ($result === USER_SAVED) {
            $this->persistTokenToSession($userData);
            $this->logSsoSuccess($userInfo);
            $this->auditSso(true, '', $userData, $userInfo);

            return true;
        }

        // Handle specific result codes that should still count as "logged in"
        // (PWD_ELAPSED, MANDATORY_FIELDS — user is authenticated but needs to complete a step)
        if (in_array($result, [PWD_ELAPSED, MANDATORY_FIELDS], true)) {
            $this->persistTokenToSession($userData);
            $this->logSsoSuccess($userInfo);
            $this->auditSso(true, '', $userData, $userInfo);

            return true;
        }

        self::logSsoError('AuthenticationManager::saveUser() returned unexpected code', [
            'result_code' => $result,
        ]);
        $this->auditSso(false, 'Unexpected login result code ' . $result, $userData, $userInfo);

        return false;
    }

    /**
     * Return the safe, user-facing reason for the latest authentication failure.
     */
    public function getLastAuthenticationError(): string
    {
        return $this->lastAuthenticationError
            ?? 'Single sign-on authentication failed. Please try again from 1Gov.';
    }

    /**
     * Apply the 1Gov permission to the user's LMS level, without undoing what a tenant admin set in the LMS.
     *
     * 1Gov is the source of truth for its own role changes, so the level follows 1Gov when the permission 1Gov
     * reports differs from the one we saw at the previous login (core_user.onegov_permission). While 1Gov keeps
     * reporting the same permission, a level changed in the LMS (e.g. a user promoted to administrator by the tenant
     * admin) is left alone; resetting it on every login is what used to demote those users. The first time a user is
     * seen (nothing stored yet) 1Gov can only raise the level, so accounts that predate this check are not demoted.
     *
     * @param array $userInfo The existing Tangerine365 LMS user info
     * @param array $userData The 1Gov API user data
     */
    private function syncPermissionLevel(array $userInfo, array $userData): void
    {
        $idst = $userInfo[ACL_INFO_IDST] ?? 0;
        if (empty($idst)) {
            return;
        }

        $permission = (string) ($userData['permissions'] ?? '');
        $newLevel = $this->mapPermissionLevel($permission);
        $newGroupPath = $newLevel === 'godadmin' ? ADMIN_GROUP_GODADMIN
            : ($newLevel === 'admin' ? ADMIN_GROUP_ADMIN : ADMIN_GROUP_USER);

        // A user's level is the level group they belong to (core_user.level is not used)
        $aclManager = $this->getAclManager();
        $levelGroups = array_map('intval', array_values($aclManager->getAdminLevels()));
        $res = sql_query('SELECT COUNT(*) FROM core_group_members WHERE idstMember = ' . (int)$idst . ' AND idst IN (' . implode(',', $levelGroups) . ')');
        [$levelCount] = $res ? sql_fetch_row($res) : [0];
        $currentLevel = $aclManager->getUserLevelId($idst);

        $lastSeen = $this->getLastSeenPermission((int) $idst);
        $rank = [ADMIN_GROUP_USER => 0, ADMIN_GROUP_ADMIN => 1, ADMIN_GROUP_GODADMIN => 2];
        $changedIn1Gov = $lastSeen !== null && $lastSeen !== $permission;
        $firstSightUpgrade = $lastSeen === null && ($rank[$newGroupPath] ?? 0) > ($rank[$currentLevel] ?? 0);
        // accounts hit by the old sync can sit in two level groups: always repair that
        $needsRepair = (int) $levelCount !== 1;

        if ($changedIn1Gov || $firstSightUpgrade || $needsRepair) {
            // leave every other level group so a demotion really takes effect, then join the new one
            foreach ([ADMIN_GROUP_GODADMIN, ADMIN_GROUP_ADMIN, ADMIN_GROUP_USER] as $levelPath) {
                if ($levelPath === $newGroupPath) {
                    continue;
                }
                $group = $aclManager->getGroupST($levelPath);
                if (!empty($group)) {
                    $aclManager->removeFromGroup($group, $idst);
                }
            }

            $newGroup = $aclManager->getGroupST($newGroupPath);
            if (!empty($newGroup)) {
                $aclManager->addToGroup($newGroup, $idst);
            }
        }

        // an administrator always has the base profile, however they got the level (1Gov or the LMS)
        if ($aclManager->getUserLevelId($idst) === ADMIN_GROUP_ADMIN) {
            (new \AdminmanagerAdm())->assignDefaultAdminProfile((int) $idst);
        }

        $this->rememberPermission((int) $idst, $permission);
    }

    /**
     * The permission 1Gov reported at the user's previous login, or null when none is stored
     * (never seen before, or the onegov_permission column does not exist yet).
     */
    private function getLastSeenPermission(int $idst): ?string
    {
        if (!sql_column_exists('core_user', 'onegov_permission')) {
            return null;
        }

        $res = sql_query('SELECT onegov_permission FROM core_user WHERE idst = ' . $idst);
        $row = $res ? sql_fetch_row($res) : false;

        return $row && $row[0] !== null && $row[0] !== '' ? (string) $row[0] : null;
    }

    private function rememberPermission(int $idst, string $permission): void
    {
        if (!sql_column_exists('core_user', 'onegov_permission')) {
            return;
        }

        sql_query("UPDATE core_user SET onegov_permission = '" . sql_escape_string($permission) . "' WHERE idst = " . $idst);
    }

    /**
     * Ensure the user is in the correct tenant org chart group.
     *
     * If the user's tenant has changed (e.g. moved to a different org),
     * add them to the new org chart groups.
     *
     * @param array $userInfo The existing Tangerine365 LMS user info
     * @param array $userData The 1Gov API user data
     */
    private function syncTenantOrgGroup(array $userInfo, array $userData): void
    {
        $idst = $userInfo[ACL_INFO_IDST] ?? 0;
        if (empty($idst)) {
            return;
        }

        $tenantId = $userData['tenantId'] ?? '';
        if (empty($tenantId)) {
            return;
        }

        // Platform accounts (1Gov staff, no tenant) can sign in through any tenant but do not belong to it:
        // adding them to the node would list them in that tenant's user management and counts.
        if ($this->isPlatformAccount((int) $idst)) {
            return;
        }

        $idOrg = $this->getOrgIdByTenantId($tenantId);
        if ($idOrg === false) {
            return;
        }

        $aclManager = $this->getAclManager();

        // Check if user is already in this org's groups
        $ocGroup = $aclManager->getGroupST('/oc_' . $idOrg);
        $members = $aclManager->getGroupMembers($ocGroup);

        if (in_array($idst, $members)) {
            return; // Already in the correct org
        }

        // Add to the new org chart groups
        $ocdGroup = $aclManager->getGroupST('/ocd_' . $idOrg);
        $aclManager->addToGroup($ocGroup, $idst);
        $aclManager->addToGroup($ocdGroup, $idst);
    }

    /**
     * A platform account is a base-site user: no tenant, and a plain "/username" userid. Tenant accounts carry
     * their org code in the userid ("/TAN000002/username"), so a tenant user whose tenant_id was never stamped is
     * not mistaken for one.
     */
    private function isPlatformAccount(int $idst): bool
    {
        if (!sql_column_exists('core_user', 'tenant_id')) {
            return false;
        }

        $res = sql_query('SELECT tenant_id, userid FROM core_user WHERE idst = ' . $idst);
        $row = $res ? sql_fetch_row($res) : false;
        if (!$row) {
            return false;
        }

        return empty($row[0]) && substr_count((string) $row[1], '/') === 1;
    }

    // =========================================================================
    // Helpers
    // =========================================================================

    /**
     * Get the ACL manager instance.
     */
    private function getAclManager(): \Tangerine365ACLManager
    {
        if ($this->aclManager === null) {
            $this->aclManager = \Tangerine365\lib\Tangerine365::getAclManager();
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
        $session = \Tangerine365\lib\Session\SessionManager::getInstance()->getSession();

        // Check for forced password renewal
        if ($session->has('must_renew_pwd')) {
            return 'lms/profile/renewalpwd';
        }

        // Check for mandatory fields compilation
        if ($session->has('request_mandatory_fields_compilation')) {
            return 'lms/precompile/show';
        }

        // Default: LMS homepage for regular users, admin for admins
        $currentUser = \Tangerine365\lib\Tangerine365User::getCurrentUser();
        if ($currentUser->isLoggedIn() && $currentUser->isAdmin()) {
            return _homepage_;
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
     * Record a 1Gov sign-in in the audit log. 1Gov logs in through saveUser() directly, bypassing
     * AuthenticationManager::login() where the regular "User Logged in" entry is written.
     */
    private function auditSso(bool $ok, string $reason, array $userData = [], ?array $userInfo = null): void
    {
        try {
            $userid = $userInfo
                ? $this->getAclManager()->relativeId($userInfo[ACL_INFO_USERID] ?? '')
                : (string) ($userData['email'] ?? 'unknown');
            $context = [
                'Authentication Method' => '1Gov SSO',
                'Email' => $userData['email'] ?? '',
                'Permissions' => $userData['permissions'] ?? '',
                'Tenant' => $userData['tenantId'] ?? '',
            ];
            if (!$ok) {
                $context['Reason'] = $reason;
            }

            \Tangerine365\lib\Audit\AuditLog::record($ok ? 'User Logged in' : 'User Login Failed', array_filter([
                'summary' => $ok ? 'User signed in via 1Gov SSO' : '1Gov SSO sign-in failed: ' . $reason,
                'event_type' => $ok ? 'auth.login' : 'auth.login_failed',
                'category' => 'security',
                'result' => $ok ? \Tangerine365\lib\Audit\AuditLog::RESULT_SUCCESS : \Tangerine365\lib\Audit\AuditLog::RESULT_FAILED,
                'severity' => $ok ? null : 'warning',
                'resource' => $userInfo ? \Tangerine365\lib\Audit\AuditLog::resource('user', $userInfo[ACL_INFO_IDST] ?? null, $userid) : null,
                'context' => $context,
                'userid' => $userid !== '' ? $userid : 'unknown',
            ], static fn ($v) => $v !== null));
        } catch (\Throwable $e) {
            self::logSsoError('Failed to write 1Gov SSO audit entry', ['error' => $e->getMessage()]);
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

        if (class_exists('ApplicationLogger')) {
            \ApplicationLogger::logInfo('[1GOV SSO] Authentication successful for user: ' . $relativeUserId . ' (ID: ' . $userIdst . ')');
        }
    }
}
