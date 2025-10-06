<?php

if (!function_exists('isCloudInstance')) {
    function isCloudInstance(): bool
    {
        $instance = strtolower(\EnvUtil::getEnv('APP_INSTANCE') ?: '');
        $cloudInstances = ['cloud', 'humanmanager'];

        return in_array($instance, $cloudInstances, true);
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
        $output = [];
        foreach ($dbTables as $table) {
            $dbDriver = getDatabaseDriver();
            if ($dbDriver == 'mssql') {
                $sql = "ALTER TABLE [$table] ADD tenant_id INT NULL";
            } else if ($dbDriver == 'mysqli') {
                $sql = "ALTER TABLE $table ADD COLUMN tenant_id INT UNSIGNED NULL";
            }
            $output[] = $sql;
        }

        return $output;
    }
}

if (!function_exists('getPrivacyPolicyText')) {
    function getPrivacyPolicyText()
    {
        $precompileLms = new PrecompileLms();

        return '
    <div class="modal fade" id="privacyPolicyModal" tabindex="-1" role="dialog" aria-labelledby="privacyPolicyModalTitle" aria-hidden="false" style="background: hsla(0, 0%, 90%, 0.584);">
      <div class="modal-dialog modal-dialog-centered modal-lg p-5" role="document">
        <div class="modal-content">
          <div class="modal-header primary-bg text-white">
            <h3 class="modal-title text-center text-white" id="privacyPolicyModalTitle">Privacy Policy</h3>
            <button type="button" class="close" data-dismiss="modal"  style="color: var(--primary-color);">
              <span aria-hidden="true" style="font-size: 4rem;">&times;</span>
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

if (!function_exists('getSiteUrl')) {
    function getSiteUrl(): string
    {
        return \FormaLms\lib\Get::site_url();
    }
}

if (!function_exists('getCurrentSiteUrl')) {
    function getCurrentSiteUrl(): string
    {
        if (!isCloudInstance()) {
            return getSiteUrl();
        }

        $subdomain = getSubDomainFromCurrentUrl();
        if (empty($subdomain)) {
            return getSiteUrl();
        }

        $subdomainUrl = getTenantDomainUrl($subdomain);

        return $subdomainUrl !== '' ? $subdomainUrl : getSiteUrl();
    }
}

if (!function_exists('getTenantDomainUrl')) {
    function getTenantDomainUrl(string $domain): string
    {
        if (empty($domain)) return '';

        $siteUrl = getSiteUrl();
        $parsed = parse_url($siteUrl);
        $scheme = $parsed['scheme'] ?? 'http';
        $hostPort = $parsed['host'] ?? '';

        if (isset($parsed['port'])) {
            $hostPort .= ':' . $parsed['port'];
        }

        return "{$scheme}://{$domain}.{$hostPort}";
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

if (!function_exists('getDomainById')) {
    function getDomainById(int $id): ?array
    {
        $id = (int)$id;
        $query = "SELECT d.*, u.idst as admin_idst, u.userid as admin_userid, u.firstname as admin_firstname, u.lastname as admin_lastname, u.email as admin_email
             FROM core_domain_configs d
             LEFT JOIN core_user u ON d.admin_idst = u.idst
             WHERE d.id = " . (int)$id;

        $res = sql_query($query);

        if ($res && sql_num_rows($res) > 0) {
            if ($domain = sql_fetch_assoc($res)) {
                $domain['tenant_url'] = getTenantDomainUrl($domain['domain']);
                return $domain;
            }
        }
        return null;
    }
}

if (!function_exists('getDomainByOrgId')) {
    function getDomainByOrgId(int $orgId): ?array
    {
        $orgId = (int)$orgId;
        $query = "SELECT d.*, u.idst as admin_idst, u.userid as admin_userid, u.firstname as admin_firstname, u.lastname as admin_lastname, u.email as admin_email
             FROM core_domain_configs d
             LEFT JOIN core_user u ON d.admin_idst = u.idst
             WHERE d.orgId = " . (int)$orgId;

        $res = sql_query($query);

        if ($res && sql_num_rows($res) > 0) {
            if ($domain = sql_fetch_assoc($res)) {
                $domain['tenant_url'] = getTenantDomainUrl($domain['domain']);
                return $domain;
            }
        }
        return null;
    }
}

if (!function_exists('getDomain')) {
    function getDomain(string $domain_name): ?array
    {
        $domain_name = sanitizeData($domain_name);
        $query = "SELECT d.*, u.idst as admin_idst, u.userid as admin_userid, u.firstname as admin_firstname, u.lastname as admin_lastname, u.email as admin_email
             FROM core_domain_configs d
             LEFT JOIN core_user u ON d.admin_idst = u.idst
             WHERE d.domain = '$domain_name'";

        $res = sql_query($query);

        if ($res && sql_num_rows($res) > 0) {
            if ($domain = sql_fetch_assoc($res)) {
                $domain['tenant_url'] = getTenantDomainUrl($domain['domain']);
                $domain['tenant_id'] = $domain['orgId'];
                return $domain;
            }
        }
        return null;
    }
}

if (!function_exists('getSubDomainFromCurrentUrl')) {
    function getSubDomainFromCurrentUrl(): ?string
    {
        $host = $_SERVER['HTTP_HOST'] ?? '';
        $host = explode(':', $host)[0];

        $parts = explode('.', $host);

        if ($host === 'localhost') {
            return null;
        }

        $lastPart = end($parts);

        if ($lastPart === 'localhost') {
            if (count($parts) === 2) {
                return $parts[0];
            }
        }

        if (count($parts) < 3) {
            if ($parts[0] === 'www') {
                return null;
            }
            return null;
        }

        if ($parts[0] === 'www') {
            return $parts[1];
        }

        return $parts[0];
    }
}

if (!function_exists('getUserIdWithOrgCode')) {
    function getUserIdWithOrgCode($userid): ?string
    {
        $subdomain = getSubDomainFromCurrentUrl();

        if (empty($subdomain)) {
            return $userid;
        }

        $domainData = getDomain($subdomain);

        if (empty($domainData) || empty($domainData['orgCode'])) {
            return $userid;
        }

        return $domainData['orgCode'] . '/' . $userid;
    }
}

if (!function_exists('resolveUserWithOrg')) {
    function resolveUserWithOrg(string $userid): ?array
    {
        $userData = checkWhichUser($userid);
        if ($userData) return $userData;

        $absoluteUserId = getUserIdWithOrgCode($userid);

        return checkWhichUser($absoluteUserId);
    }
}

if (!function_exists('checkWhichUser')) {
    function checkWhichUser($userid): ?array
    {
        if (isCloudInstance() && hasSubdomain()) {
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
        if (!isCloudInstance()) {
            return true;
        }

        $subdomain = getSubDomainFromCurrentUrl();

        // Allow if accessed via subdomain
        if (!empty($subdomain)) {
            return true;
        }

        // Allow if no subdomain but user is a regaular user or admin
        if (!empty($userData)) {
            $acl = new \FormaACLManager();
            $role = $acl->getUserLevelId($userData['idst']);

            if ($role === ADMIN_GROUP_GODADMIN) {
                return true;
            }

            $username = $userData['username'];
            $slashCount = substr_count($username, '/');

            return $slashCount <= 1 || strpos($username, '/TAN') === 0;
        }

        // Deny all others
        return false;
    }
}

function subdomainMiddleware(): void
{
    if (!isCloudInstance()) {
        return;
    }

    $session = \FormaLms\lib\Session\SessionManager::getInstance()->getSession();
    $subdomain = getSubDomainFromCurrentUrl();

    if (!$subdomain) {
        return;
    }

    $domainData = getDomain($subdomain);

    if (!$domainData) {
        //redirectTenant(getSiteUrl());
        include __DIR__ . '/../404.php';
        exit();
    }

    define('CURRENT_TENANT', $domainData['orgId']);
    $session->set('tenant', $domainData);
    $session->save();
}

if (!function_exists('redirectTenant')) {
    function redirectTenant($url)
    {
        session_write_close();

        header("Location: $url");

        ob_clean();
        exit();
    }
}

if (!function_exists('isSubdomainVerified')) {
    function isSubdomainVerified(): void
    {
        $subdomain = getSubDomainFromCurrentUrl();
        $redirectUrl = getSiteUrl();
        if (empty($subdomain)) return;

        $domainData = getDomain($subdomain);
        if (!$domainData || $domainData['is_verified']) return;

        if (!isset($GLOBALS['page'])) return;

        $tenantId = $domainData['tenant_id'];
        $authentic_request = \Util::getSignature();

        $GLOBALS['page']->add(
            "<script>
document.addEventListener('DOMContentLoaded', function () {
    Swal.fire({
        icon: 'warning',
        title: 'Domain Not Verified',
        html: `
            <div class='text-left'>
                <p>This tenant domain is not yet verified.</p>
                <p>Please verify your email or contact your administrator.</p>
            </div>
        `,
        showCancelButton: true,
        confirmButtonText: 'Back Home',
        cancelButtonText: 'Resend Verification',
        customClass: {
            confirmButton: 'forma-button forma-button-v1',
            cancelButton: 'forma-button ms-3'
        },
        buttonsStyling: false,
        allowOutsideClick: false,
        showLoaderOnConfirm: true,
        preConfirm: (login) => {
            return new Promise((resolve) => {
                resolve();
            });
        }
    }).then((result) => {
        if (result.isConfirmed) {
            window.location.href = '" . $redirectUrl . "';
        } else if (result.dismiss === Swal.DismissReason.cancel) {
            Swal.fire({
                title: 'Sending Verification Email',
                html: 'Please wait...',
                allowOutsideClick: false,
                didOpen: () => {
                    Swal.showLoading();
                    const formData = new FormData();
                    formData.append('orgId', " . $tenantId . ");
                    formData.append('is_ajax', 1);
                    formData.append('authentic_request', '" . $authentic_request . "');
                    
                    fetch('index.php?r=adm/homepage/resend_verification', {
                        method: 'POST',
                        body: formData
                    })
                    .then(response => response.json())
                    .then(data => {
                        if (data.success) {
                            Swal.fire({
                                icon: 'success',
                                title: 'Email Sent!',
                                text: 'Verification email has been resent successfully.',
                                confirmButtonText: 'OK',
                                customClass: {confirmButton: 'forma-button'},
                                buttonsStyling: false
                            });
                        } else {
                            Swal.fire({
                                icon: 'error',
                                title: 'Error',
                                text: data.message || 'Failed to resend verification email',
                                confirmButtonText: 'OK',
                                customClass: {confirmButton: 'forma-button'},
                                buttonsStyling: false
                            });
                        }
                    })
                    .catch(error => {
                        Swal.fire({
                            icon: 'error',
                            title: 'Error',
                            text: 'An error occurred while sending the verification email',
                            confirmButtonText: 'OK',
                            customClass: {confirmButton: 'forma-button'},
                            buttonsStyling: false
                        });
                    });
                }
            });
        }
    });
});
</script>",
            "content"
        );
    }
}

if (!function_exists('getOrgCodeFromCurrentUrl')) {
    function getOrgCodeFromCurrentUrl(): ?string
    {
        $subdomain = getSubDomainFromCurrentUrl();
        if (empty($subdomain)) {
            return null;
        }

        $domainData = getDomain($subdomain);
        if (empty($domainData) || empty($domainData['orgCode'])) {
            return null;
        }

        return $domainData['orgCode'];
    }
}

if (!function_exists('getCurrentTenantId')) {
    function getCurrentTenantId(): ?int
    {
        $session = \FormaLms\lib\Session\SessionManager::getInstance()->getSession();
        if ($session !== null && $session->has('tenant')) {
            $tenantData = $session->get('tenant');
            if (!empty($tenantData['orgId'])) {
                return (int)$tenantData['orgId'];
            }
        }

        $subdomain = getSubDomainFromCurrentUrl();
        if (!empty($subdomain)) {
            $domainData = getDomain($subdomain);
            if (!empty($domainData['orgId'])) {
                return (int)$domainData['orgId'];
            }
        }

        return null;
    }

}

if (!function_exists('getCurrentTenantData')) {
    function getCurrentTenantData(): ?array
    {
        // First try to get from session
        $session = \FormaLms\lib\Session\SessionManager::getInstance()->getSession();
        if (isCloudInstance()) {
            if ($session !== null && $session->has('tenant')) {
                $tenantData = $session->get('tenant');

                if (!empty($tenantData)) {
                    return $tenantData;
                }
            }

            // If not in session, try to get from subdomain
            $subdomain = getSubDomainFromCurrentUrl();
            if (!empty($subdomain)) {
                return getDomain($subdomain);
            }
        }

        return null;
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
    function getTenantQuery($tableName, $tablePrefix = '', $tenantIdField = 'tenant_id', bool $excludeTenantRecordsOnMain = false): string
    {
        // Not multi-tenant or no subdomain → maybe exclude tenant rows
        if (!isCloudInstance() || !hasSubdomain()) {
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

if (!function_exists('hasSubdomain')) {
    function hasSubdomain(): bool
    {
        $subdomain = getSubDomainFromCurrentUrl();
        return !empty($subdomain);
    }
}

if (!function_exists('formatTenantUserId')) {
    function formatTenantUserId(string $userid, $tenant_id = null): string
    {
        if (!isCloudInstance()) {
            return $userid;
        }

        $orgCode = null;

        if (!empty($tenant_id)) {
            $tenantData = getDomainByOrgId($tenant_id);
            $orgCode = $tenantData['orgCode'] ?? null;
        }

        if (!$orgCode) {
            $session = \FormaLms\lib\Session\SessionManager::getInstance()->getSession();
            $tenantData = $session->get('tenant', null);
            $orgCode = $tenantData['orgCode'] ?? null;

            if (!$orgCode) {
                $orgCode = getOrgCodeFromCurrentUrl();
            }
        }

        if ($orgCode && strpos($userid, $orgCode . '/') !== 0) {
            return "{$orgCode}/{$userid}";
        }

        return $userid;
    }
}

if (!function_exists('updateTenantIdAfterInsert')) {
    function updateTenantIdAfterInsert($table, $lastId = null, $primaryKey = 'id', $tenantId = null, $tenantIdColumn = 'tenant_id'): bool
    {
        if (!isCloudInstance() || isSuperAdmin()) {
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
    function addCourseToTenantCatalogue(int $courseId, int $tenantId = null): bool
    {
        if (!isCloudInstance() || isSuperAdmin()) {
            return true;
        }

        if (empty($courseId)) {
            return false;
        }

        // get tenant
        $tenantData = $tenantId ? getDomainByOrgId($tenantId) : getCurrentTenantData();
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