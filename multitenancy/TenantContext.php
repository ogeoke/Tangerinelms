<?php

class TenantContext
{
    public static function resolve(): ?array
    {
        if (self::isPlatformScope()) {
            return null;
        }

        $session = self::getSession();

        if ($session && $session->has('tenant')) {
            $tenant = $session->get('tenant');
            if (is_array($tenant) && !empty($tenant['tenant_id'])) {
                return array_merge($tenant, ['source' => 'session']);
            }
        }

        $cookieData = self::tenantFromCookie();
        if ($cookieData) {
            if ($session) $session->set('tenant', $cookieData);
            return array_merge($cookieData, ['source' => 'cookie']);
        }

        $token = \Tangerine365\lib\Get::req('token', DOTY_MIXED, null);
        $tokenData = decodeSSOToken($token);

        if (!empty($tokenData['tenant_id'])) {
            $tenantId = (int)$tokenData['tenant_id'];
            $tenant = self::getTenantByOrgId($tenantId);

            if (!empty($tenant['orgId'])) {
                self::sync($tenant);
                return array_merge($tenant, ['source' => 'sso']);
            }
        }

        $subdomain = self::getSubdomain();
        if ($subdomain) {
            $tenant = self::getTenantBySubdomain($subdomain);
            if ($tenant && !empty($tenant['tenant_id'])) {
                self::sync($tenant);
                return array_merge($tenant, ['source' => 'subdomain']);
            }
        }

        return null;
    }

    /** A designated 1Gov Super Administrator switched this session to the base site: no tenant applies. */
    public static function isPlatformScope(): bool
    {
        return class_exists(\Tangerine365\lib\OneGov\OneGovAuthService::class)
            && \Tangerine365\lib\OneGov\OneGovAuthService::isPlatformScope();
    }

    public static function setTenantData(int $tenantId): void
    {
        if ($tenantId <= 0) {
            return;
        }

        self::clearTenantData();

        $tenant = self::getTenantByOrgId($tenantId);

        if (!is_array($tenant) || empty($tenant['orgId'])) {
            return;
        }

        self::sync($tenant);
    }

    public static function clearTenantData(): void
    {
        // Clear session tenant
        $session = self::getSession();
        if ($session && $session->has('tenant')) {
            $session->remove('tenant');
        }

        // Clear tenant cookie
        if (isset($_COOKIE['tenant_data'])) {
            setcookie(
                'tenant_data',
                '',
                time() - 3600,
                '/',
                '',
                true,
                true
            );
            unset($_COOKIE['tenant_data']);
        }
    }


    public static function id(): ?int
    {
        $ctx = self::resolve();
        return $ctx['tenant_id'] ?? null;
    }

    public static function data(): ?array
    {
        return self::resolve();

    }

    public static function isTenantInstance(): bool
    {
        return self::isCloudInstance() && !empty(self::id());
    }

    public static function orgCode(): ?string
    {
        $ctx = self::resolve();
        return $ctx['org_code'] ?? ($ctx['orgCode'] ?? null);
    }

    public static function domain(): ?string
    {
        $ctx = self::resolve();
        return $ctx['domain'] ?? null;
    }

    public static function formatUserId(string $userId, $tenantId = null): string
    {
        if (!self::isCloudInstance()) {
            return $userId;
        }

        $orgCode = null;

        if (!empty($tenantId)) {
            $tenantData = self::getTenantByOrgId((int)$tenantId);
            $orgCode = $tenantData['orgCode'] ?? null;
        }

        if (!$orgCode) {
            $tenantData = self::data();
            $orgCode = $tenantData['orgCode'] ?? null;

            if (!$orgCode && function_exists('getOrgCodeFromCurrentUrl')) {
                $orgCode = getOrgCodeFromCurrentUrl();
            }
        }

        if ($orgCode && strpos($userId, $orgCode . '/') !== 0) {
            return "{$orgCode}/{$userId}";
        }

        return $userId;
    }

    public static function userIdWithOrgCode($userId): string
    {
        $userId = (string)$userId;

        $subdomain = self::getSubdomain();

        if (empty($subdomain)) {
            return $userId;
        }

        $tenantData = self::data();

        if (empty($tenantData) || empty($tenantData['orgCode'])) {
            return $userId;
        }

        $orgCode = $tenantData['orgCode'];

        if (strpos($userId, $orgCode . '/') === 0) {
            return $userId;
        }

        return "{$orgCode}/{$userId}";
    }

    public static function sync($tenantData): void
    {
        $session = self::getSession();

        if ($session && !$session->has('tenant')) {
            $session->set('tenant', $tenantData);
        }

        self::setTenantCookie($tenantData);
    }

    /**
     * The tenant_data cookie remembers the tenant between requests. It holds only the tenant id with an HMAC, so a
     * browser cannot pick another tenant by writing the cookie itself; the tenant is then loaded from the database.
     */
    public static function setTenantCookie(array $tenantData): void
    {
        $tenantId = (int) ($tenantData['tenant_id'] ?? $tenantData['orgId'] ?? 0);
        if ($tenantId <= 0) {
            return;
        }

        setcookie('tenant_data', $tenantId . '.' . self::cookieMac($tenantId), time() + 86400, '/', '', true, true);
    }

    /** The tenant named by a signed tenant_data cookie; an unsigned, old-format or altered cookie is ignored. */
    public static function tenantFromCookie(): ?array
    {
        [$tenantId, $mac] = array_pad(explode('.', (string) ($_COOKIE['tenant_data'] ?? ''), 2), 2, '');
        if (!ctype_digit($tenantId) || !hash_equals(self::cookieMac((int) $tenantId), $mac)) {
            return null;
        }

        return self::getTenantByOrgId((int) $tenantId);
    }

    private static function cookieMac(int $tenantId): string
    {
        // server-side only: the config encryption key when set, else the database settings from config.php
        $key = (string) (\EnvUtil::getEnv('CONFIG_ENCRYPTION_KEY')
            ?: \Tangerine365\lib\Get::cfg('db_pass') . '|' . \Tangerine365\lib\Get::cfg('db_user') . '|' . \Tangerine365\lib\Get::cfg('db_name'));

        return hash_hmac('sha256', 'tenant_data|' . $tenantId, $key);
    }

    /*
    |--------------------------------------------------------------------------
    | Internal Utilities
    |--------------------------------------------------------------------------
    */

    protected static function getSession()
    {
        return \Tangerine365\lib\Session\SessionManager::getInstance()->getSession();
    }

    public static function getSubdomain(): ?string
    {
        $host = explode(':', $_SERVER['HTTP_HOST'] ?? '')[0];
        $host = strtolower(trim($host));

        if ($host === '' || filter_var($host, FILTER_VALIDATE_IP)) {
            return null;
        }

        $appEnv = trim(\EnvUtil::getEnv('APP_ENV') ?? '');

        $excludedHosts = [
            'localhost',
            '127.0.0.1',
            '::1',
            'tangerine365.com',
            'elearn.humanmanager.net'
        ];

        $baseDomainsEnv = trim(\EnvUtil::getEnv('BASE_DOMAINS') ?? '');
        if ($baseDomainsEnv !== '') {
            $excludedHosts = array_merge(
                $excludedHosts,
                array_map('trim', explode(',', $baseDomainsEnv))
            );
        }

        if (in_array($host, $excludedHosts, true)) {
            return null;
        }

        $parts = explode('.', $host);


        if (in_array($appEnv, ['local', 'dev'], true)) {

            if (count($parts) === 2 && $parts[1] === 'localhost') {
                return $parts[0];
            }

            return null;
        }

        if (count($parts) < 3) {
            return null;
        }

        if ($parts[0] === 'www') {
            return count($parts) >= 4 ? $parts[1] : null;
        }

        return $parts[0];
    }


    public static function getTenantBySubdomain(string $subdomain): ?array
    {
        static $cache = [];
        $subdomain = sanitizeData($subdomain);
        if (isset($cache[$subdomain])) return $cache[$subdomain];

        $res = sql_query("
            SELECT d.*, u.idst AS admin_idst, u.userid AS admin_userid, 
                   u.firstname AS admin_firstname, u.lastname AS admin_lastname, 
                   u.email AS admin_email
             FROM core_domain_configs d
             LEFT JOIN core_user u ON d.admin_idst = u.idst
            WHERE d.domain = '$subdomain'
        ");
        if ($res && sql_num_rows($res) > 0) {
            $tenant = sql_fetch_assoc($res);
            $tenant['tenant_id'] = (int)$tenant['orgId'];
            $tenant['tenant_url'] = self::getTenantDomainUrl($tenant['domain']);
            return $cache[$subdomain] = $tenant;
        }

        return $cache[$subdomain] = null;
    }

    public static function getTenantByOrgId(int $orgId): ?array
    {
        static $cache = [];
        $orgId = (int)$orgId;
        if (isset($cache[$orgId])) return $cache[$orgId];

        $query = "
            SELECT d.*, u.idst AS admin_idst, u.userid AS admin_userid, 
                   u.firstname AS admin_firstname, u.lastname AS admin_lastname, 
                   u.email AS admin_email
            FROM core_domain_configs d
            LEFT JOIN core_user u ON d.admin_idst = u.idst
            WHERE d.orgId = $orgId
        ";

        $res = sql_query($query);
        if ($res && sql_num_rows($res) > 0) {
            $tenant = sql_fetch_assoc($res);
            $tenant['tenant_id'] = (int)$tenant['orgId'];
            $tenant['tenant_url'] = self::getTenantDomainUrl($tenant['domain']);
            return $cache[$orgId] = $tenant;
        }

        return $cache[$orgId] = null;
    }

    public static function getTenantIdForUser(int $userId): ?int
    {
        if (!isCloudInstance()) {
            return null;
        }

        if (!sql_column_exists('core_user', 'tenant_id')) {
            return null;
        }

        $query = "SELECT tenant_id FROM core_user WHERE idst = " . (int)$userId . " LIMIT 1";
        $result = sql_query($query);

        if ($result && ($row = sql_fetch_assoc($result))) {
            if (!empty($row['tenant_id'])) {
                return (int)$row['tenant_id'];
            }
        }

        return null;
    }

    public static function getTenantDomainUrl(string $domain): string
    {
        if (empty($domain)) {
            return '';
        }

        if (useSingleDomain()) {
            return rtrim(getSiteUrl(), '/');
        }

        // 1Gov: a tenant (its 1Gov tenant id is its domain) lives at {domain}.{1Gov host}/lms, the address 1Gov sign-in uses
        if (function_exists('is1Gov') && is1Gov()) {
            $oneGovUrl = \Tangerine365\lib\OneGov\OneGovAuthService::getOneGovSiteUrl('lms', $domain);
            if ($oneGovUrl !== null) {
                return rtrim($oneGovUrl, '/');
            }
        }

        $siteUrl = getSiteUrl();
        $parsed = parse_url($siteUrl);

        $scheme = $parsed['scheme'] ?? 'http';
        $host = $parsed['host'] ?? 'localhost';
        $port = isset($parsed['port']) ? ':' . $parsed['port'] : '';
        // keep the folder the LMS is installed in (e.g. /lms): only the host changes per tenant
        $path = rtrim($parsed['path'] ?? '', '/');

        if (in_array($host, ['localhost', '127.0.0.1'])) {
            return "{$scheme}://{$domain}.{$host}{$port}{$path}";
        }

        if (str_starts_with($host, 'www.')) {
            $host = substr($host, 4);
        }

        if (strpos($domain, '.') !== false) {
            return "{$scheme}://{$domain}{$port}{$path}";
        }

        return "{$scheme}://{$domain}.{$host}{$port}{$path}";
    }

    public static function isCloudInstance(): bool
    {
        $instance = strtolower(\EnvUtil::getEnv('APP_INSTANCE') ?: '');
        $cloudInstances = ['cloud', 'humanmanager','1gov'];

        return in_array($instance, $cloudInstances, true);
    }


    public static function getTenantIdFromOrgTree(int $orgId): ?int
    {
        $query = "
            SELECT tenant.idOrg
            FROM core_org_chart_tree node
            JOIN core_org_chart_tree tenant
                ON tenant.lev = 1
                AND tenant.iLeft <= node.iLeft
                AND tenant.iRight >= node.iRight
            WHERE node.idOrg = " . (int)$orgId . "
            LIMIT 1
        ";

        $result = sql_query($query);

        if ($result && ($row = sql_fetch_assoc($result))) {
            return (int)$row['idOrg'];
        }

        return null;
    }

}
