<?php

namespace Plugin\TalentMarketplace\Support;

/**
 * The one place that says which tenant a request is for.
 *
 * The tenant is the signed-in user's own (core_user.tenant_id), never a cookie, a header or a form field: those are chosen by the browser.
 * 0 stands for the main site and for an installation that is not multi-tenant (the LMS keeps NULL there).
 *
 * Every table of the plugin has tenant_id, and every query of a repository takes the tenant from here, including the ones that load one
 * row by its id, so an id that belongs to another company is simply not found.
 */
final class TenantScope
{
    /** @var int|null for tests: the tenant to use instead of the signed-in user's */
    public static $override = null;

    /** @var callable|null for tests: fn(int $userId): ?int, the tenant of a user */
    public static $userTenant = null;

    public static function id(): int
    {
        if (self::$override !== null) {
            return self::$override;
        }
        $user = \Tangerine365\lib\Tangerine365User::getCurrentUser();
        $id = $user ? (int)$user->getIdSt() : 0;

        return $id > 0 ? self::ofUser($id) : 0;
    }

    /** the tenant a user belongs to: 0 for the main site */
    public static function ofUser(int $userId): int
    {
        if (self::$userTenant !== null) {
            return (int)(self::$userTenant)($userId);
        }
        if ($userId <= 0 || !sql_column_exists('core_user', 'tenant_id')) {
            return 0;
        }
        $result = sql_query('SELECT tenant_id FROM core_user WHERE idst = ' . $userId);
        $row = $result ? sql_fetch_row($result) : false;

        return $row && $row[0] !== null ? (int)$row[0] : 0;
    }

    /** true when the user belongs to the current tenant */
    public static function owns(int $userId): bool
    {
        return $userId > 0 && self::ofUser($userId) === self::id();
    }

    /** ' AND <alias>.tenant_id = N' for a table of this plugin */
    public static function andWhere(string $alias = ''): string
    {
        $prefix = $alias === '' ? '' : rtrim($alias, '.') . '.';

        return ' AND ' . $prefix . 'tenant_id = ' . self::id();
    }

    /**
     * The tenant condition of a table of the LMS (company roles, courses, users...), written by the LMS itself so that it follows the same rules as
     * the screens of the LMS. '' when the LMS function is not there (a test).
     */
    public static function lmsAnd(string $table, string $alias = ''): string
    {
        return function_exists('getTenantQuery') ? (string)getTenantQuery($table, $alias) : '';
    }
}
