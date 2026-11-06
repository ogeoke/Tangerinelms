<?php

namespace Tangerine365\lib\CvImport;

/** System variable groups used by CV import, identified by code instead of seeded IDs. */
final class SystemVariables
{
    public const GROUP_CODES = [
        'dept' => 'DEPT',
        'edulevel' => 'EDU_LVL',
        'discipline' => 'DISC',
        'profcert' => 'PROF_CERT',
        'orggrade' => 'ORG_GRADE',
    ];

    public static function requestTenantId(): ?int
    {
        if (!function_exists('isCloudInstance') || !isCloudInstance()) {
            return null;
        }

        return function_exists('getCurrentTenantId') ? getCurrentTenantId() : null;
    }

    public static function tenantScope(?int $tenantId, string $alias = ''): string
    {
        if (!sql_column_exists('core_system_variables', 'tenant_id')) {
            return '';
        }
        $column = ($alias !== '' ? rtrim($alias, '.') . '.' : '') . 'tenant_id';

        return $tenantId === null ? " AND $column IS NULL" : " AND $column = " . (int) $tenantId;
    }

    /** A tenant must have its own root group; missing groups never fall back to another parent. */
    public static function parentId(string $type, ?int $tenantId): ?int
    {
        if (!isset(self::GROUP_CODES[$type])) {
            return null;
        }
        $res = sql_query("SELECT id FROM core_system_variables WHERE parent_id = 0 AND code = '"
            . sql_escape_string(self::GROUP_CODES[$type]) . "'" . self::tenantScope($tenantId) . ' ORDER BY id');
        $row = $res ? sql_fetch_assoc($res) : false;

        return $row && (int) $row['id'] > 0 ? (int) $row['id'] : null;
    }

    public static function rows(string $type, ?int $tenantId, int $idUser = 0, bool $includePending = false): array
    {
        $parentId = self::parentId($type, $tenantId);
        if ($parentId === null) {
            return [];
        }
        $visibility = $includePending ? '' : DisciplineApproval::visibilityClause($idUser, DisciplineApproval::isAvailable());
        $res = sql_query('SELECT code, description FROM core_system_variables WHERE parent_id = ' . $parentId
            . self::tenantScope($tenantId) . $visibility . ' ORDER BY id');
        $rows = [];
        while ($res && ($row = sql_fetch_assoc($res))) {
            $rows[] = ['code' => $row['code'], 'description' => $row['description']];
        }

        return $rows;
    }

    /** Saved pending values remain readable, as in the existing profile description lookup. */
    public static function description(string $code, string $type, ?int $tenantId): string
    {
        if ($code === '') {
            return '';
        }
        $parentId = self::parentId($type, $tenantId);
        if ($parentId === null) {
            return $code;
        }
        $res = sql_query('SELECT description FROM core_system_variables WHERE parent_id = ' . $parentId
            . " AND code = '" . sql_escape_string($code) . "'" . self::tenantScope($tenantId) . ' ORDER BY id');
        $row = $res ? sql_fetch_assoc($res) : false;

        return $row ? (string) $row['description'] : $code;
    }
}
