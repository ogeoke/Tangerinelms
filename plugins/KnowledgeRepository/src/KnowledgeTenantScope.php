<?php

/*
 * Tangerine365 - The E-Learning Suite
 *
 * Copyright (c) 2024 (Tangerine365)
 * https://www.tangerine365.com
 * License https://www.gnu.org/licenses/old-licenses/gpl-2.0.txt
 */

namespace Plugin\KnowledgeRepository;

defined('IN_TANGERINE365') or exit('Direct access is forbidden.');

/**
 * Which knowledge the person making the request may see and change on a multi-tenant (cloud) installation.
 *
 * Ownership of an item (and of a category) is two columns: tenant_id (NULL = the platform) and is_global.
 * Global knowledge always has tenant_id NULL, but NULL alone never means global: platform knowledge that is not
 * flagged stays private to the main site.
 *  - a tenant sees its own knowledge and *published* global knowledge, and changes only its own;
 *  - the base Super Admin (a god admin with no tenant) sees and manages everything, and is the only one who
 *    can create or change global knowledge;
 *  - other main-site users see platform knowledge (drafts of global knowledge excepted) and change only the
 *    platform's non-global knowledge.
 *
 * The tenant comes from the authenticated user (core_user.tenant_id), never from the request, the session's
 * tenant data or the tenant_data cookie. Children (content blocks, FAQ entries, attachments, tag links,
 * relations) carry no tenant of their own: they are reached only through their item, so they cannot disagree
 * with it.
 *
 * Every SQL method returns a condition without a leading AND, or '' when nothing is filtered. Outside cloud
 * mode, and inside system(), nothing is filtered, which is exactly the single-tenant behaviour.
 * The rules fail closed: before the plugin update has added the columns, a cloud installation shows
 * tenants nothing rather than everything.
 */
final class KnowledgeTenantScope
{
    /** @var array{tenant: ?int, platformAdmin: bool}|null */
    private static $viewer = null;

    /** @var int */
    private static $system = 0;

    /** @var bool|null */
    private static $hasColumns = null;

    public static function isCloud(): bool
    {
        return function_exists('isCloudInstance') && isCloudInstance();
    }

    /** Whether tenant rules apply to this request. */
    public static function active(): bool
    {
        return self::$system === 0 && self::isCloud();
    }

    /**
     * Run $callback without tenant rules: index maintenance and data migrations that act for the platform,
     * never for the person whose request triggered them.
     */
    public static function system(callable $callback)
    {
        ++self::$system;
        try {
            return $callback();
        } finally {
            --self::$system;
        }
    }

    /**
     * Run $callback as the given user, for requests whose identity is not the session user (REST token
     * authentication, an assistant answering for a specific learner).
     */
    public static function asUser(int $userId, callable $callback)
    {
        $previous = self::$viewer;
        self::$viewer = self::viewerFor($userId);
        try {
            return $callback();
        } finally {
            self::$viewer = $previous;
        }
    }

    /** The viewer's tenant, null for the platform (and outside cloud mode). */
    public static function tenantId(): ?int
    {
        return self::isCloud() ? self::viewer()['tenant'] : null;
    }

    /** The base Super Admin of a cloud installation: the only one who manages global knowledge. */
    public static function isPlatformAdmin(): bool
    {
        return self::isCloud() && self::viewer()['platformAdmin'];
    }

    /** Whether the Global Knowledge controls exist for this viewer (cloud + base Super Admin). */
    public static function canManageGlobal(): bool
    {
        return self::isPlatformAdmin() && self::hasColumns();
    }

    /** Owner given to new records the viewer creates. */
    public static function newOwner(bool $global = false): array
    {
        if (!self::isCloud()) {
            return ['tenant_id' => null, 'is_global' => false];
        }

        return $global ? ['tenant_id' => null, 'is_global' => true] : ['tenant_id' => self::tenantId(), 'is_global' => false];
    }

    /** Owner of an existing row (item or category). */
    public static function ownerOf(array $row): array
    {
        return [
            'tenant_id' => isset($row['tenant_id']) && $row['tenant_id'] !== null && (int)$row['tenant_id'] > 0 ? (int)$row['tenant_id'] : null,
            'is_global' => !empty($row['is_global']),
        ];
    }

    /** Whether the viewer may change this item or category row. */
    public static function canWrite(array $row): bool
    {
        if (!self::active() || self::isPlatformAdmin()) {
            return true;
        }
        if (!self::hasColumns()) {
            return false;
        }
        $owner = self::ownerOf($row);

        return !$owner['is_global'] && $owner['tenant_id'] === self::tenantId();
    }

    // ---------------------------------------------------------------- knowledge items

    /** Items a learner-facing request may show (combined with the published/expiry rules by the caller). */
    public static function publicSql(string $alias): string
    {
        if (!self::active()) {
            return '';
        }
        if (!self::hasColumns()) {
            return self::isPlatformAdmin() ? '' : '1 = 0';
        }
        $tenant = self::tenantId();

        return $tenant !== null
            ? '(' . $alias . '.tenant_id = ' . $tenant . ' OR ' . $alias . '.is_global = 1)'
            : $alias . '.tenant_id IS NULL';
    }

    /**
     * Items the admin backend may show. $publishedSql is the published/not-expired condition for $alias:
     * global knowledge reaches anyone but the base Super Admin only once it is published.
     */
    public static function adminSql(string $alias, string $publishedSql): string
    {
        if (!self::active() || self::isPlatformAdmin()) {
            return '';
        }
        if (!self::hasColumns()) {
            return '1 = 0';
        }
        $tenant = self::tenantId();

        return $tenant !== null
            ? '(' . $alias . '.tenant_id = ' . $tenant . ' OR (' . $alias . '.is_global = 1 AND ' . $publishedSql . '))'
            : '(' . $alias . '.tenant_id IS NULL AND (' . $alias . '.is_global = 0 OR ' . $publishedSql . '))';
    }

    /** Items (or categories) the viewer may change. */
    public static function writeSql(string $alias): string
    {
        if (!self::active() || self::isPlatformAdmin()) {
            return '';
        }
        if (!self::hasColumns()) {
            return '1 = 0';
        }
        $tenant = self::tenantId();

        return $tenant !== null
            ? '(' . $alias . '.tenant_id = ' . $tenant . ' AND ' . $alias . '.is_global = 0)'
            : '(' . $alias . '.tenant_id IS NULL AND ' . $alias . '.is_global = 0)';
    }

    /**
     * Items or categories that a record owned by $owner may point at (an item's category, related items, a
     * category's parent): global records only reference global ones, tenant records their own or global ones,
     * platform records platform ones. Never another tenant's.
     */
    public static function ownerReadSql(string $alias, array $owner): string
    {
        if (!self::active()) {
            return '';
        }
        if (!self::hasColumns()) {
            return '1 = 0';
        }
        if (!empty($owner['is_global'])) {
            return $alias . '.is_global = 1';
        }
        $tenant = $owner['tenant_id'] ?? null;

        return $tenant !== null
            ? '(' . $alias . '.tenant_id = ' . (int)$tenant . ' OR ' . $alias . '.is_global = 1)'
            : $alias . '.tenant_id IS NULL';
    }

    // ---------------------------------------------------------------- categories

    /** Categories the viewer sees: their own and the global ones (the platform sees its own). */
    public static function categoryReadSql(string $alias): string
    {
        if (!self::active()) {
            return '';
        }

        return self::ownerReadSql($alias, ['tenant_id' => self::tenantId(), 'is_global' => false]);
    }

    /** Categories the viewer may change: a tenant its own, the platform its own (global ones: Super Admin only). */
    public static function categoryWriteSql(string $alias): string
    {
        if (!self::active()) {
            return '';
        }
        if (!self::hasColumns()) {
            return '1 = 0';
        }
        $tenant = self::tenantId();
        if ($tenant !== null) {
            return $alias . '.tenant_id = ' . $tenant;
        }

        return self::isPlatformAdmin() ? $alias . '.tenant_id IS NULL' : '(' . $alias . '.tenant_id IS NULL AND ' . $alias . '.is_global = 0)';
    }

    // ---------------------------------------------------------------- tags

    /** The tag vocabulary of an owner: a tenant's own tags, or the platform's (also used by global knowledge). */
    public static function tagPoolSql(string $alias, ?int $ownerTenantId): string
    {
        if (!self::active()) {
            return '';
        }
        if (!self::hasColumns()) {
            return '1 = 0';
        }

        return $ownerTenantId !== null ? $alias . '.tenant_id = ' . $ownerTenantId : $alias . '.tenant_id IS NULL';
    }

    // ---------------------------------------------------------------- analytics

    /** View/download events the viewer may count: their tenant's own (the base Super Admin: all of them). */
    public static function viewsSql(string $alias): string
    {
        if (!self::active() || self::isPlatformAdmin()) {
            return '';
        }
        if (!self::hasColumns()) {
            return '1 = 0';
        }
        $tenant = self::tenantId();

        return $tenant !== null ? $alias . '.tenant_id = ' . $tenant : $alias . '.tenant_id IS NULL';
    }

    /**
     * Records made by users (assistant conversations, feedback, events) the viewer may analyse: those of their
     * tenant's users, or the main site's for a platform viewer (the base Super Admin: everyone's). $userColumn
     * holds the user's idst. Ownership comes from core_user, so these records need no tenant column.
     */
    public static function usersSql(string $userColumn): string
    {
        if (!self::active() || self::isPlatformAdmin()) {
            return '';
        }
        $tenant = self::tenantId();

        return $userColumn . ' IN (SELECT tu.idst FROM core_user tu WHERE '
            . ($tenant !== null ? 'tu.tenant_id = ' . $tenant : '(tu.tenant_id IS NULL OR tu.tenant_id = 0)') . ')';
    }

    // ---------------------------------------------------------------- internals

    public static function hasColumns(): bool
    {
        if (self::$hasColumns === null) {
            self::$hasColumns = function_exists('sql_column_exists')
                && sql_column_exists('knowledge_items', 'is_global')
                && sql_column_exists('knowledge_categories', 'is_global')
                && sql_column_exists('knowledge_tags', 'tenant_id')
                && sql_column_exists('knowledge_views', 'tenant_id');
        }

        return self::$hasColumns;
    }

    /** @return array{tenant: ?int, platformAdmin: bool} */
    private static function viewer(): array
    {
        if (self::$viewer !== null) {
            return self::$viewer;
        }
        try {
            $user = \Tangerine365\lib\Tangerine365User::getCurrentUser();
        } catch (\Throwable $e) {
            $user = null;
        }
        if (!$user) {
            return ['tenant' => null, 'platformAdmin' => false];
        }
        $tenant = $user->isTenantUser() && (int)$user->getTenantId() > 0 ? (int)$user->getTenantId() : null;

        return ['tenant' => $tenant, 'platformAdmin' => $tenant === null && $user->isSuperAdmin()];
    }

    /** @return array{tenant: ?int, platformAdmin: bool} */
    private static function viewerFor(int $userId): array
    {
        if ($userId <= 0) {
            return ['tenant' => null, 'platformAdmin' => false];
        }
        $tenant = self::isCloud() ? \TenantContext::getTenantIdForUser($userId) : null;
        $tenant = $tenant !== null && (int)$tenant > 0 ? (int)$tenant : null;
        $level = \Tangerine365\lib\Tangerine365::getAclManager()->getUserLevelId($userId);

        return ['tenant' => $tenant, 'platformAdmin' => $tenant === null && $level === ADMIN_GROUP_GODADMIN];
    }

    /** for tests */
    public static function reset(): void
    {
        self::$viewer = null;
        self::$system = 0;
        self::$hasColumns = null;
    }
}
