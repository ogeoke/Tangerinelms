<?php

if (!function_exists('isCloudInstance')) {
    function isCloudInstance(): bool
    {
        $instance = strtolower(\EnvUtil::getEnv('APP_INSTANCE') ?: '');
        $cloudInstances = ['cloud', 'humanmanager','1gov'];

        return in_array($instance, $cloudInstances, true);
    }
}

if (!function_exists('useSingleDomain')) {
    function useSingleDomain(): bool
    {
        return filter_var(\EnvUtil::getEnv('USE_SINGLE_DOMAIN') ?? false, FILTER_VALIDATE_BOOLEAN);
    }
}

if (!function_exists('allowTenantCustomization')) {
    function allowTenantCustomization(): bool
    {
        return filter_var(\EnvUtil::getEnv('ALLOW_TENANT_CUSTOMIZATION') ?? true, FILTER_VALIDATE_BOOLEAN);
    }
}

if (!function_exists('addressTenantId')) {
    /** The tenant of the web address when tenants have their own addresses; null on the main site or in single-domain mode. */
    function addressTenantId(): ?int
    {
        if (!isCloudInstance() || useSingleDomain()) {
            return null;
        }
        $subdomain = TenantContext::getSubdomain();
        $tenant = $subdomain ? TenantContext::getTenantBySubdomain($subdomain) : null;

        return $tenant ? (int) $tenant['orgId'] : null;
    }
}

if (!function_exists('userMayUseAddress')) {
    /** A user signs in and works only on its own tenant's address; the base Super Administrator on every address. */
    function userMayUseAddress(\Tangerine365\lib\Tangerine365User $user): bool
    {
        $addressTenant = addressTenantId();
        if ($addressTenant === null) {
            return true;
        }
        if (!$user->isTenantUser()) {
            return $user->getUserLevelId() === ADMIN_GROUP_GODADMIN;
        }

        return (int) $user->getTenantId() === $addressTenant;
    }
}

function subdomainMiddleware(): void
{
    if (!isCloudInstance()) {
        return;
    }

    $subdomain = TenantContext::getSubdomain();

    if (useSingleDomain() && !empty($subdomain)) {
        $mainDomain = getSiteurl();
        header("Location: {$mainDomain}");
        exit;
    }

    // on its tenant address, a Super Administrator in the platform scope still works on the base site
    if (useSingleDomain() || TenantContext::isPlatformScope()) {
        return;
    }

    $session = \Tangerine365\lib\Session\SessionManager::getInstance()->getSession();
    if ($session && $session->has('tenant')) {
        return;
    }

    if (!$subdomain) {
        return;
    }

    $domainData = TenantContext::data();

    if (!$domainData) {
        if (class_exists('ApplicationLogger') || file_exists(_base_ . '/lib/logging/ApplicationLogger.php')) {
            require_once _base_ . '/lib/logging/ApplicationLogger.php';
            \ApplicationLogger::logError('Tenant 404: no tenant configured for subdomain', [
                'stage' => 'subdomain_middleware',
                'subdomain' => $subdomain,
                'host' => $_SERVER['HTTP_HOST'] ?? '',
                'uri' => $_SERVER['REQUEST_URI'] ?? '',
            ]);
        }
        include __DIR__ . '/../404.php';
        exit();
    }

    define('CURRENT_TENANT', $domainData['orgId']);
    $session->set('tenant', $domainData);
    $session->save();
}

if (!function_exists('getSiteUrl')) {
    function getSiteUrl(): string
    {
        return \Tangerine365\lib\Get::site_url();
    }
}

if (!function_exists('getCurrentSiteUrl')) {
    function getCurrentSiteUrl(?int $tenantId = null): string
    {

        if (useSingleDomain() || !isCloudInstance()) {
            return getSiteUrl();
        }

        // If tenant_id is provided, use it to look up the tenant URL
        if ($tenantId !== null) {
            $tenantData = TenantContext::getTenantByOrgId($tenantId);
            if (!empty($tenantData) && !empty($tenantData['tenant_url'])) {
                return rtrim($tenantData['tenant_url'], '/') . '/';
            }
        }

        $subdomain = TenantContext::getSubdomain();
        if (empty($subdomain)) {
            return getSiteUrl();
        }

        $subdomainUrl = TenantContext::getTenantDomainUrl($subdomain);

        $siteUrl = $subdomainUrl !== '' ? $subdomainUrl : getSiteUrl();

        return rtrim($siteUrl, '/') . '/';
    }
}

if (!function_exists('getTenantIdColumnQuery')) {
    function getTenantIdColumnQuery()
    {
        $dbTables = [
            'core_user',
            'core_user_temp',
            'core_mail_configs',
            'core_mail_templates',
            'core_message',
            'core_newsletter',
            'core_setting',
            'core_system_variables',
            'core_task',
            'core_user_file',
            'core_user_log_attempt',
            'dashboard_layouts',
            'learning_advice',
            'learning_assessment_rule',
            'learning_catalogue',
            'learning_category',
            'learning_certificate',
            'learning_classroom',
            'learning_class_location',
            'learning_communication',
            'learning_communication_category',
            'learning_competence',
            'learning_competence_category',
            'learning_course',
            'learning_coursepath',
            'learning_coursereport',
            'learning_courseuser',
            'learning_courseuser_deleted',
            'learning_course_date',
            'learning_course_editions',
            'learning_faq',
            'learning_faq_cat',
            'learning_course_file',
            'learning_forum',
            'learning_glossary',
            'learning_homerepo',
            'learning_htmlfront',
            'learning_htmlpage',
            'learning_link_cat',
            'learning_news_internal',
            'learning_notes',
            'learning_link',
            'learning_poll',
            'learning_repo',
            'learning_report',
            'learning_webpages',
            'learning_test',
        ];

        $dbDriver = getDatabaseDriver();
        $dbName = \Tangerine365\lib\Get::cfg('db_name');

        // Single query to get all tables that already have tenant_id
        switch ($dbDriver) {
            case 'mssql':
                $query = "
                    SELECT TABLE_NAME
                    FROM INFORMATION_SCHEMA.COLUMNS
                    WHERE TABLE_CATALOG = '{$dbName}'
                    AND COLUMN_NAME = 'tenant_id'
                ";
                break;

            case 'mysqli':
            default:
                $query = "
                    SELECT TABLE_NAME
                    FROM INFORMATION_SCHEMA.COLUMNS
                    WHERE TABLE_SCHEMA = '{$dbName}'
                    AND COLUMN_NAME = 'tenant_id'
                ";
                break;
        }

        $existingTables = [];

        $res = sql_query($query);
        while ($row = sql_fetch_assoc($res)) {
            $existingTables[$row['TABLE_NAME']] = true;
        }

        $output = [];
        foreach ($dbTables as $table) {

            // Skip tables that already have tenant_id
            if (isset($existingTables[$table])) {
                continue;
            }

            if ($dbDriver === 'mssql') {
                $output[] = "ALTER TABLE [$table] ADD tenant_id INT NULL";
            } else {
                $output[] = "ALTER TABLE `$table` ADD COLUMN tenant_id INT UNSIGNED NULL";
            }
        }

        return $output;
    }
}

if (!function_exists('getPrivacyPolicyText')) {
    function getPrivacyPolicyText()
    {
        $precompileLms = new PrecompileLms();

        return '
    <div class="modal fade" id="privacyPolicyModal" tabindex="-1" role="dialog" aria-labelledby="privacyPolicyModalTitle" aria-hidden="false" style="background: rgba(0, 0, 0, 0.3);">
      <div class="modal-dialog modal-dialog-centered modal-lg p-5" role="document">
        <div class="modal-content">
          <div class="modal-header primary-bg text-white">
            <h3 class="modal-title text-center text-white" id="privacyPolicyModalTitle">Privacy Policy</h3>
            <button type="button" class="close" data-dismiss="modal"  style="color: var(--primary-color);">
              <span aria-hidden="true" style="font-size: 2rem;">&times;</span>
            </button>
          </div>

          <div class="modal-body">
            ' . $precompileLms->getPrivacyPolicyText() . '
          </div>
        </div>
      </div>
    </div>
    ';
    }
}

if (!function_exists('nameToDomain')) {
    function nameToDomain($name, $suffix = '', $separator = '')
    {
        return strtolower(str_replace(' ', $separator, $name)) . $suffix;
    }
}

if (!function_exists('generateToken')) {
    function generateToken($length = 32)
    {
        return bin2hex(random_bytes($length / 2));
    }
}

if (!function_exists('getUserByEmail')) {
    function getUserByEmail(string $email): ?array
    {
        $email = sanitizeData($email);
        $res = sql_query("SELECT * FROM core_user WHERE email = '$email'");

        if ($res && sql_num_rows($res) > 0) {
            return sql_fetch_assoc($res);
        }

        return null;
    }
}

if (!function_exists('resolveUserWithOrg')) {
    function resolveUserWithOrg(string $userid): ?array
    {
        $userData = checkWhichUser($userid);
        if ($userData) return $userData;

        $absoluteUserId = TenantContext::userIdWithOrgCode($userid);

        return checkWhichUser($absoluteUserId);
    }
}

if (!function_exists('checkWhichUser')) {
    function checkWhichUser($userid): ?array
    {
        if (isCloudInstance() && isTenantInstance()) {
            $orgCode = getOrgCodeFromCurrentUrl();

            if (!$orgCode || stripos($userid, $orgCode) === false) {
                return null;
            }
        }
        $res = sql_query("SELECT * FROM core_user WHERE userid = '" . '/' . sanitizeData($userid) . "' LIMIT 1");

        if ($res && sql_num_rows($res) > 0) {
            $user = sql_fetch_assoc($res);
            $user['username'] = $user['userid'];
            $user['userid'] = $userid;
            return $user;
        }

        return null;
    }
}

if (!function_exists('isMainSiteLoginAllowed')) {
    function isMainSiteLoginAllowed(?array $userData): bool
    {
        // Always allow login for non-cloud instances
        if (!isCloudInstance()) {
            return true;
        }

        $subdomain = TenantContext::getSubdomain();
        $isSingleDomain = useSingleDomain();

        // Allow if accessed via subdomain OR single-domain mode is active
        if (!empty($subdomain) || $isSingleDomain) {
            return true;
        }

        if (!empty($userData)) {
            $acl = new \Tangerine365ACLManager();
            $role = $acl->getUserLevelId($userData['idst']);

            // Allow global God Admin
            if ($role === ADMIN_GROUP_GODADMIN) {
                return true;
            }

            $username = $userData['username'];
            $slashCount = substr_count($username, '/');

            // Allow usernames with ≤1 slash or that start with /TAN
            return $slashCount <= 1 || strpos($username, '/TAN') === 0;
        }

        return false;
    }
}

if (!function_exists('isSubdomainVerified')) {
    function isSubdomainVerified(): void
    {
        $subdomain = TenantContext::getSubdomain();
        $redirectUrl = getSiteUrl();
        if (empty($subdomain)) return;

        $domainData = TenantContext::data();
        if (!$domainData || $domainData['is_verified']) return;

        if (!isset($GLOBALS['page'])) return;

        $tenantId = $domainData['tenant_id'];
        $authentic_request = \Util::getSignature();
        $redirectUrlJson = json_encode($redirectUrl);
        $authenticRequestJson = json_encode($authentic_request);

        $GLOBALS['page']->add(
            "<script>
                document.addEventListener('DOMContentLoaded', function () {
                    setTimeout(function () {
                        var redirectUrl = " . $redirectUrlJson . ";
                        var tenantId = " . $tenantId . ";
                        var authenticRequest = " . $authenticRequestJson . ";

                        var overlay = document.createElement('div');
                        overlay.id = 'tenant-domain-verification-overlay';
                        overlay.innerHTML = `
                            <div class='tenant-modal' role='dialog' aria-modal='true' aria-labelledby='tenant-modal-title'>
                                <button type='button' id='tenant-close' class='tenant-close' aria-label='Back Home' title='Back Home'>&times;</button>
                                <h2 id='tenant-modal-title'>Domain Not Verified</h2>
                                <p>This tenant domain is not yet verified.</p>
                                <p>Please verify your email or contact your administrator.</p>
                                <div class='tenant-status' id='tenant-verification-status'></div>
                                <div class='tenant-actions'>
                                    <button type='button' id='tenant-back-home' class='forma-button forma-button-v1'>Back Home</button>
                                    <button type='button' id='tenant-resend' class='forma-button ms-3'>Resend Verification</button>
                                    <button type='button' id='tenant-ok' class='forma-button' style='display:none;'>OK</button>
                                </div>
                            </div>
                        `;

                        document.body.appendChild(overlay);

                        var previousOverflow = document.body.style.overflow;
                        document.body.style.overflow = 'hidden';

                        var backButton = document.getElementById('tenant-back-home');
                        var closeButton = document.getElementById('tenant-close');
                        var resendButton = document.getElementById('tenant-resend');
                        var okButton = document.getElementById('tenant-ok');
                        var statusNode = document.getElementById('tenant-verification-status');

                        var setBusy = function (busy) {
                            backButton.disabled = busy;
                            resendButton.disabled = busy;
                        };

                        var showResult = function (message, isError) {
                            statusNode.textContent = message;
                            statusNode.style.color = isError ? '#d32f2f' : '#2e7d32';
                            backButton.style.display = 'none';
                            resendButton.style.display = 'none';
                            okButton.style.display = 'inline-block';
                            okButton.textContent = 'Back Home';
                                okButton.onclick = function () {
                                    window.location.href = redirectUrl;
                                };
                            okButton.focus();
                        };

                        var closeOverlay = function () {
                            document.body.style.overflow = previousOverflow;
                            overlay.remove();
                        };

                        backButton.addEventListener('click', function () {
                            window.location.href = redirectUrl;
                        });

                        closeButton.addEventListener('click', function () {
                            window.location.href = redirectUrl;
                        });

                        resendButton.addEventListener('click', function () {
                            setBusy(true);
                            statusNode.textContent = 'Sending verification email...';
                            statusNode.style.color = '#333';

                            var formData = new FormData();
                            formData.append('orgId', tenantId);
                            formData.append('is_ajax', 1);
                            formData.append('authentic_request', authenticRequest);

                            fetch('index.php?r=adm/homepage/resend_verification', {
                                method: 'POST',
                                body: formData
                            })
                            .then(function (response) { return response.json(); })
                            .then(function (data) {
                                if (data && data.success) {
                                    showResult('Verification email has been resent successfully.', false);
                                } else {
                                    var errorMessage = (data && data.message) ? data.message : 'Failed to resend verification email';
                                    showResult(errorMessage, true);
                                }
                            })
                            .catch(function () {
                                showResult('An error occurred while sending the verification email', true);
                            })
                            .finally(function () {
                                setBusy(false);
                            });
                        });

                        // okButton handler is assigned dynamically in showResult()
                    }, 600);
                });
            </script>",
            "content"
        );
    }
}

if (!function_exists('getOrgCodeFromCurrentUrl')) {
    function getOrgCodeFromCurrentUrl(): ?string
    {
        $subdomain = TenantContext::getSubdomain();
        if (empty($subdomain)) {
            return null;
        }

        $domainData = TenantContext::data();
        if (empty($domainData) || empty($domainData['orgCode'])) {
            return null;
        }

        return $domainData['orgCode'];
    }
}

if (!function_exists('getCurrentTenantId')) {
    function getCurrentTenantId(): ?int
    {
        if (TenantContext::isPlatformScope()) {
            return null;
        }

        $sessionManager = \Tangerine365\lib\Session\SessionManager::getInstance();
        $session = $sessionManager->getSession();

        if ($session && $session->has('tenant')) {
            $tenant = $session->get('tenant');
            if (!empty($tenant['orgId'])) {
                return (int)$tenant['orgId'];
            }
        }

        $cookieData = TenantContext::tenantFromCookie();
        if (!empty($cookieData['orgId'])) {
            if ($session) {
                $session->set('tenant', $cookieData);
            }
            return (int)$cookieData['orgId'];
        }

        $persistTenant = function (array $tenantData) use ($session) {

            if ($session && !$session->has('tenant')) {
                $session->set('tenant', $tenantData);
            }

            TenantContext::setTenantCookie($tenantData);
        };

        $token = \Tangerine365\lib\Get::req('token', DOTY_MIXED, null);
        $tokenData = decodeSSOToken($token);

        if (!empty($tokenData['tenant_id'])) {
            $tenantId = (int)$tokenData['tenant_id'];
            $domainData = TenantContext::getTenantByOrgId($tenantId);

            if (!empty($domainData['orgId'])) {
                $persistTenant($domainData);
                return (int)$domainData['orgId'];
            }
        }

        $subdomain = TenantContext::getSubdomain();
        if ($subdomain) {
            $domainData = TenantContext::data();

            if (!empty($domainData['orgId'])) {
                $persistTenant($domainData);
                return (int)$domainData['orgId'];
            }
        }

        return null;
    }
}

if (!function_exists('getCurrentTenantData')) {
    function getCurrentTenantData(): ?array
    {
        $session = \Tangerine365\lib\Session\SessionManager::getInstance()->getSession();
        if (isCloudInstance()) {
            if ($session && $session->has('tenant')) {
                $tenantData = $session->get('tenant');

                if (!empty($tenantData)) {
                    return $tenantData;
                }
            }

            $cookieData = TenantContext::tenantFromCookie();
            if (!empty($cookieData['orgId'])) {
                if ($session) {
                    $session->set('tenant', $cookieData);
                }

                return $cookieData;
            }

            $subdomain = TenantContext::getSubdomain();
            if (!empty($subdomain)) {
                $domainData = TenantContext::data();

                if (!empty($domainData)) {
                    return $domainData;
                }
            }
        }

        return null;
    }
}

if (!function_exists('getTenantDisabledPlugins')) {
    function getTenantDisabledPlugins(?int $tenantId = null): array
    {
        static $cache = [];

        if (!isCloudInstance()) {
            return [];
        }

        $appInstance = strtolower(\EnvUtil::getEnv('APP_INSTANCE') ?: '');
        $instancesWithoutTenantDisabledPlugins = ['humanmanager', '1gov'];

        if (in_array($appInstance, $instancesWithoutTenantDisabledPlugins, true)) {
            return [];
        }

        $tenantId = $tenantId ?? getCurrentTenantId();
        $tenantId = (int)$tenantId;

        if ($tenantId <= 0) {
            return [];
        }

        if (array_key_exists($tenantId, $cache)) {
            return $cache[$tenantId];
        }

        $disabledPlugins = [];
        $query = "SELECT param_value FROM core_setting WHERE tenant_id = " . $tenantId . " AND param_name = 'tenant_disabled_plugins' LIMIT 1";
        $res = sql_query($query);

        if ($res && sql_num_rows($res) > 0) {
            $row = sql_fetch_assoc($res);
            $value = (string)($row['param_value'] ?? '');

            if ($value !== '') {
                $decoded = json_decode($value, true);
                if (is_array($decoded)) {
                    $disabledPlugins = array_values(array_unique(array_filter(array_map('strval', $decoded), static function ($plugin) {
                        return trim($plugin) !== '';
                    })));
                } else {
                    $legacy = array_map('trim', explode(',', $value));
                    $disabledPlugins = array_values(array_unique(array_filter($legacy, static function ($plugin) {
                        return $plugin !== '';
                    })));
                }
            }
        }

        $cache[$tenantId] = $disabledPlugins;

        return $disabledPlugins;
    }
}

if (!function_exists('getTenantExtraPlugins')) {
    function getTenantExtraPlugins(?int $tenantId = null): array
    {
        static $cache = [];

        if (!isCloudInstance()) {
            return [];
        }

        $tenantId = $tenantId ?? getCurrentTenantId();
        $tenantId = (int)$tenantId;

        if ($tenantId <= 0) {
            return [];
        }

        if (array_key_exists($tenantId, $cache)) {
            return $cache[$tenantId];
        }

        $extraPlugins = [];
        $query = "SELECT param_value FROM core_setting WHERE tenant_id = " . $tenantId . " AND param_name = 'tenant_extra_plugins' LIMIT 1";
        $res = sql_query($query);

        if ($res && sql_num_rows($res) > 0) {
            $row = sql_fetch_assoc($res);
            $value = (string)($row['param_value'] ?? '');

            if ($value !== '') {
                $decoded = json_decode($value, true);
                if (is_array($decoded)) {
                    $extraPlugins = array_values(array_unique(array_filter(array_map('strval', $decoded), static function ($plugin) {
                        return trim($plugin) !== '';
                    })));
                } else {
                    $legacy = array_map('trim', explode(',', $value));
                    $extraPlugins = array_values(array_unique(array_filter($legacy, static function ($plugin) {
                        return $plugin !== '';
                    })));
                }
            }
        }

        $cache[$tenantId] = $extraPlugins;

        return $extraPlugins;
    }
}

if (!function_exists('isTenantUnmanaged')) {
    /**
     * Returns true when a tenant is marked as unmanaged (full access / bypass package restrictions)
     * Checks core_setting param 'tenant_unmanaged' for the current tenant or supplied tenant id.
     */
    function isTenantUnmanaged(?int $tenantId = null): bool
    {
        static $cache = [];

        if (!isCloudInstance()) {
            return false;
        }

        $tenantId = $tenantId ?? getCurrentTenantId();
        $tenantId = (int)$tenantId;
        if ($tenantId <= 0) {
            return false;
        }

        if (array_key_exists($tenantId, $cache)) {
            return $cache[$tenantId];
        }

        $query = "SELECT param_value FROM core_setting WHERE tenant_id = " . $tenantId . " AND param_name = 'tenant_unmanaged' LIMIT 1";
        $res = sql_query($query);
        if ($res && sql_num_rows($res) > 0) {
            $row = sql_fetch_assoc($res);
            $value = strtolower(trim((string)($row['param_value'] ?? '')));
            $cache[$tenantId] = in_array($value, ['1', 'true', 'yes'], true);
            return $cache[$tenantId];
        }

        $cache[$tenantId] = false;
        return false;
    }
}

if (!function_exists('getTenantSettingsQuery')) {
    function getTenantSettingsQuery($tableName): string
    {
        if (!sql_column_exists($tableName, 'tenant_id')) {
            return '';
        }

        $tenantConditions = " AND (tenant_id IS NULL OR tenant_id = 0) ";

        if (isCloudInstance()) {
            $currentTenantId = getCurrentTenantId();

            if (!empty($currentTenantId)) {
                $tenantConditions = " AND (tenant_id = " . (int)$currentTenantId . " OR (tenant_id IS NULL AND regroup > 15)) ";
            }
        }

        return $tenantConditions;
    }
}

if (!function_exists('getTenantQuery')) {
    function getTenantQuery($tableName, $tablePrefix = '', $tenantIdField = 'tenant_id', bool $excludeTenantRecordsOnMain = true, $tenantIdOverride = null): string
    {
        // the override comes from the request (course/category tenant filter): a tenant can never pick another scope
        if ($tenantIdOverride === 'default' || (isCloudInstance() && isTenantInstance())) {
            $tenantIdOverride = null;
        }
        // Use override if provided
        if ($tenantIdOverride !== null) {
            if ($tenantIdOverride === 'all') {
                return '';
            }
            $prefix = $tablePrefix ? rtrim($tablePrefix, '.') . '.' : '';
            if ($tenantIdOverride === 0 || $tenantIdOverride === '0' || $tenantIdOverride === '') {
                return " AND {$prefix}{$tenantIdField} IS NULL ";
            }
            return " AND {$prefix}{$tenantIdField} = " . intval($tenantIdOverride) . " ";
        }

        // Not multi-tenant or no subdomain → maybe exclude tenant rows
        if (!isCloudInstance() || !isTenantInstance()) {
            if ($excludeTenantRecordsOnMain && sql_column_exists($tableName, $tenantIdField)) {
                $prefix = $tablePrefix ? rtrim($tablePrefix, '.') . '.' : '';
                return " AND {$prefix}{$tenantIdField} IS NULL ";
            }
            return '';
        }

        if (!sql_column_exists($tableName, $tenantIdField)) {
            return '';
        }

        $tenantData = getCurrentTenantData();
        if (empty($tenantData)) {
            return '';
        }

        $tenant_id = $tenantData['tenant_id'] ?? $tenantData['orgId'] ?? null;
        if (!$tenant_id) {
            return '';
        }

        $prefix = $tablePrefix ? rtrim($tablePrefix, '.') . '.' : '';

        return " AND {$prefix}{$tenantIdField} = " . intval($tenant_id) . " ";
    }
}

if (!function_exists('isTenantAccessible')) {
    /**
     * Whether the current tenant may open a record by id, using the same rule as the lists (getTenantQuery).
     * A record that does not exist counts as accessible so the caller's own not-found handling still applies.
     */
    function isTenantAccessible(string $table, string $idColumn, $id, string $tenantIdField = 'tenant_id'): bool
    {
        $id = (int)$id;
        if ($id <= 0 || !isCloudInstance()) {
            return true;
        }

        $scope = getTenantQuery($table, '', $tenantIdField);
        if ($scope === '') {
            return true;
        }

        $query = 'SELECT 1 FROM ' . $table . ' WHERE ' . $idColumn . ' = ' . $id;
        $exists = sql_query($query);
        if (!$exists || !sql_num_rows($exists)) { // the MySQL driver gives false, not 0, for no rows
            return true;
        }

        $visible = sql_query($query . $scope);

        return $visible && sql_num_rows($visible) > 0;
    }
}

if (!function_exists('requireTenantAccess')) {
    /** Stops the request with the same message as a failed permission check when the record belongs to another tenant. */
    function requireTenantAccess(string $table, string $idColumn, $id, string $tenantIdField = 'tenant_id'): void
    {
        if (!isTenantAccessible($table, $idColumn, $id, $tenantIdField)) {
            accessDenied();
        }
    }
}

if (!function_exists('isTenantInstance')) {
    function isTenantInstance(): bool
    {
        return TenantContext::isTenantInstance();
    }
}

if (!function_exists('updateTenantIdAfterInsert')) {
    function updateTenantIdAfterInsert($table, $lastId = null, $primaryKey = 'id', $tenantId = null, $tenantIdColumn = 'tenant_id'): bool
    {
        if (!isCloudInstance() || (isSuperAdmin() && !\Tangerine365\lib\Tangerine365User::getCurrentUser()->isTenantUser())) {
            return true;
        }
        //check if column exists
        if (!sql_column_exists($table, $tenantIdColumn)) {
            return true;
        }
        // Get last insert ID
        if ($lastId === null) {
            list($lastId) = sql_fetch_row(sql_query(sql_get_last_id()));
        }

        if (!$lastId) {
            return false;
        }

        // get tenant ID
        if ($tenantId === null) {
            $tenantId = getCurrentTenantId();
        }

        if (!$tenantId) {
            return false;
        }

        $tenantIdColumn = sql_format_column($tenantIdColumn);
        $primaryKey = sql_format_column($primaryKey);

        $query = "UPDATE {$table} SET {$tenantIdColumn} = '{$tenantId}' WHERE {$primaryKey} = {$lastId}";

        return (bool)sql_query($query);
    }
}

if (!function_exists('verifyTransaction')) {
    function verifyTransaction($provider, $secretKey, $txRef)
    {
        switch (strtolower($provider)) {
            case 'paystack':
                $url = "https://api.paystack.co/transaction/verify/" . urlencode($txRef);
                $headers = [
                    "Authorization: Bearer $secretKey",
                    "Cache-Control: no-cache",
                ];
                break;

            case 'flutterwave':
                $url = 'https://api.flutterwave.com/v3/transactions/verify_by_reference?tx_ref=' . urlencode($txRef);

                $headers = [
                    "Authorization: Bearer $secretKey",
                    "Content-Type: application/json",
                ];
                break;

            default:
                throw new InvalidArgumentException("Unsupported payment provider: $provider");
        }

        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, $url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
        $response = curl_exec($ch);

        if ($response === false) {
            throw new RuntimeException("cURL error: " . curl_error($ch));
        }

        curl_close($ch);
        return json_decode($response, true);
    }
}

if (!function_exists('addCourseToTenantCatalogue')) {
    function addCourseToTenantCatalogue(int $courseId, ?int $tenantId = null): bool
    {
        if (!isCloudInstance() || (isSuperAdmin() && !\Tangerine365\lib\Tangerine365User::getCurrentUser()->isTenantUser())) {
            return true;
        }

        if (empty($courseId)) {
            return false;
        }

        // get tenant
        $tenantData = $tenantId ? TenantContext::getTenantByOrgId($tenantId) : getCurrentTenantData();
        $tenantCatalogueId = $tenantData['catalogueId'] ?? null;

        if (empty($tenantCatalogueId)) {
            return false;
        }

        $tenantCatalogueId = (int)$tenantCatalogueId;
        $courseId = (int)$courseId;

        // check if course already in catalogue
        $check = sql_query("SELECT 1 FROM learning_catalogue_entry 
                           WHERE idCatalogue = $tenantCatalogueId 
                           AND idEntry = $courseId 
                           AND type_of_entry='course'");

        if (sql_num_rows($check) > 0) {
            return true; // already exists
        }

        // insert course into catalogue
        $insert = sql_query("INSERT INTO learning_catalogue_entry 
                      (idCatalogue, idEntry, type_of_entry) 
                             VALUES ($tenantCatalogueId, $courseId, 'course')");

        return $insert ? true : false;
    }
}

if (!function_exists('getAdminSubscriptionBanner')) {
    function getAdminSubscriptionBanner(int $tenantId): array
    {
        $now = new DateTime();
        $graceDays = 30;

        $sql = "
      SELECT status, end_date, admin_notice_dismissed, last_reminder_shown
      FROM core_tenant_subscriptions
      WHERE tenant_id = $tenantId
      ORDER BY end_date DESC LIMIT 1";
        $res = sql_query($sql);
        if (!$res || sql_num_rows($res) === 0) return [];

        $row = sql_fetch_assoc($res);
        $endDate = new DateTime($row['end_date']);
        $expiredCutoff = (clone $endDate)->modify("+{$graceDays} days");

        $daysToEnd = (int)$now->diff($endDate)->format('%r%a'); // negative past end_date
        $daysToGraceEnd = (int)$now->diff($expiredCutoff)->format('%r%a');

        $expired = $now > $expiredCutoff;

        // Decide which message
        if ($expired) {
            $message = "Your subscription expired on {$endDate->format('Y-m-d')}. Please renew.";
            $color = '#f44336';
            $dismissible = false;
        } elseif ($daysToEnd < 0) {
            // In grace period
            $remaining = $daysToGraceEnd; // still positive here
            $message = "Your subscription expired on {$endDate->format('Y-m-d')} but you are in a {$graceDays}-day grace period. {$remaining} days left before suspension.";
            $color = '#ff9800';
            $dismissible = true;
        } elseif ($daysToEnd <= 1) {
            $message = "Your subscription expires tomorrow ({$endDate->format('Y-m-d')}).";
            $color = '#ff9800';
            $dismissible = true;
        } elseif ($daysToEnd <= 3) {
            $message = "Your subscription expires in 3 days ({$endDate->format('Y-m-d')}).";
            $color = '#ff9800';
            $dismissible = true;
        } elseif ($daysToEnd <= 7) {
            $message = "Your subscription expires in 7 days ({$endDate->format('Y-m-d')}).";
            $color = '#ffeb3b';
            $dismissible = true;
        } elseif ($daysToEnd <= 30) {
            $message = "Your subscription expires in 30 days ({$endDate->format('Y-m-d')}).";
            $color = '#ffeb3b';
            $dismissible = true;
        } else {
            return []; // no banner at all
        }

        return [
            'expired' => $expired,
            'message' => $message,
            'color' => $color,
            'dismissible' => $dismissible,
            'dismissed' => (bool)$row['admin_notice_dismissed'],
        ];
    }
}


if(!function_exists('assignCatalogueToTenant')) {
    function assignCatalogueToTenant(int $catalogueId): bool
    {
         if (!isCloudInstance() || (isSuperAdmin() && !\Tangerine365\lib\Tangerine365User::getCurrentUser()->isTenantUser())) {
            return true;
        }

        $tenantId = getCurrentTenantId();
        $catalogueId = (int)$catalogueId;

        if ($tenantId <= 0 || $catalogueId <= 0) {
            return false;
        }

         // Fetch org chart node
        $queryOrgChart = "SELECT idst_oc FROM core_org_chart_tree WHERE idOrg = $tenantId LIMIT 1";
        $idstRes = sql_query($queryOrgChart);
        if (!$idstRes || sql_num_rows($idstRes) <= 0) {
           return false;
        }

        $idstOc = sql_fetch_assoc($idstRes)['idst_oc'] ?? null;
        if (empty($idstOc)) {
          return false;
        }

        // Assign catalogue to node
        $queryAssignCatalogue = "INSERT INTO learning_catalogue_member (idCatalogue, idst_member) VALUES ($catalogueId, $idstOc)";
        $assignRes = sql_query($queryAssignCatalogue);
        if (!$assignRes) {
           return false;
        }

        return true;
    }
}
