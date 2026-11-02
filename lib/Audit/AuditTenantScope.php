<?php

namespace Tangerine365\lib\Audit;

/*
 * Tangerine365 - The E-Learning Suite
 *
 * Copyright (c) 2024 (Tangerine365)
 * https://www.tangerine365.com
 * License https://www.gnu.org/licenses/old-licenses/gpl-2.0.txt
 */

/**
 * Which tenant an audit log entry belongs to, and which entries the person looking at the log may see.
 *
 * On a multi-tenant (cloud) installation every entry in core_auditlogs carries the tenant it was made in, and:
 *  - a tenant sees only its own entries;
 *  - the main (platform) site sees only the entries with no tenant, which are its own, including what platform staff do
 *    about a tenant (for example installing a plugin or granting a tenant a package), so one tenant never sees what is
 *    done for or by another.
 * An installation that is not multi-tenant has one log and no filtering.
 *
 * The rules fail closed: if a tenant site cannot say which tenant it is, it sees nothing rather than everything.
 */
final class AuditTenantScope
{
    private static $columnCache = [];

    /**
     * SQL to add to the WHERE of a query on core_auditlogs (starts with " AND "), or '' when nothing is filtered.
     *
     * @param string $alias table alias, '' when the query has none
     */
    public static function readCondition(string $alias = 'a'): string
    {
        if (!self::isCloud()) {
            return '';
        }
        $prefix = $alias !== '' ? $alias . '.' : '';
        $tenantSite = self::isTenantSite();
        if (!self::hasTenantColumn()) {
            // the entries cannot be told apart: a tenant site must not see the shared log
            return $tenantSite ? ' AND 1 = 0' : '';
        }
        if ($tenantSite) {
            $id = self::currentTenantId();

            return $id !== null ? ' AND ' . $prefix . 'tenant_id = ' . $id : ' AND 1 = 0';
        }

        return ' AND ' . $prefix . 'tenant_id IS NULL';
    }

    /**
     * The tenant to write on a new entry, null for the platform's own entries (and on installations that are not
     * multi-tenant). Decided when the entry is inserted, so an entry never exists without its tenant.
     */
    public static function writeTenantId(): ?int
    {
        if (!self::isCloud() || !self::hasTenantColumn()) {
            return null;
        }
        $user = self::currentUser();
        if ($user !== null && method_exists($user, 'isTenantUser') && $user->isTenantUser() && method_exists($user, 'getTenantId') && $user->getTenantId()) {
            return (int)$user->getTenantId();
        }
        // platform staff (super admins of the main site) act for the platform
        if ($user !== null && function_exists('isSuperAdmin') && isSuperAdmin()) {
            return null;
        }

        return self::currentTenantId();
    }

    public static function currentTenantId(): ?int
    {
        if (!function_exists('getCurrentTenantId')) {
            return null;
        }
        $id = getCurrentTenantId();

        return $id !== null && (int)$id > 0 ? (int)$id : null;
    }

    private static function isCloud(): bool
    {
        return function_exists('isCloudInstance') && isCloudInstance();
    }

    private static function isTenantSite(): bool
    {
        return function_exists('isTenantInstance') && isTenantInstance();
    }

    private static function currentUser()
    {
        try {
            return class_exists('\Tangerine365\lib\Tangerine365User') ? \Tangerine365\lib\Tangerine365User::getCurrentUser() : null;
        } catch (\Throwable $e) {
            return null;
        }
    }

    private static function hasTenantColumn(): bool
    {
        if (!array_key_exists('tenant_id', self::$columnCache)) {
            self::$columnCache['tenant_id'] = function_exists('sql_column_exists') && sql_column_exists('core_auditlogs', 'tenant_id');
        }

        return self::$columnCache['tenant_id'];
    }

    /** for tests */
    public static function reset(): void
    {
        self::$columnCache = [];
    }
}
