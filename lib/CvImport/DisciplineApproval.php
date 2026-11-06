<?php

namespace Tangerine365\lib\CvImport;

use Tangerine365\lib\Audit\AuditLog;

/*
 * Tangerine365 - The E-Learning Suite
 * https://www.tangerine365.com
 */

/**
 * Approval of disciplines that learners add from their CV.
 *
 * A discipline added from a CV is saved as "pending" in core_system_variables (with who added it and
 * when). Until an administrator approves it, only the learner who added it can see it in the
 * dropdown; everyone else sees only approved options. Approving makes it visible to everyone;
 * rejecting removes it and clears it from the profiles that used it.
 *
 * Every step is audited (added by, approved, rejected) and administrators are notified through the
 * event manager ("DisciplineApproval" event) when a new discipline is waiting.
 */
final class DisciplineApproval
{
    public const PENDING = 'pending';
    public const APPROVED = 'approved';
    public const EVENT_CLASS = 'DisciplineApproval';

    /** @var bool|null cached for the request: the column check is a query */
    private static $available = null;

    /** The Discipline group in the tenant whose CV approval page is open. */
    public static function parentId(): ?int
    {
        return SystemVariables::parentId('discipline', SystemVariables::requestTenantId());
    }

    /** True once the migration that adds status / added_by / approved_by has run. */
    public static function isAvailable(): bool
    {
        if (self::$available === null) {
            self::$available = sql_column_exists('core_system_variables', 'status') && sql_column_exists('core_system_variables', 'added_by');
        }

        return self::$available;
    }

    /** For tests: forget the cached answer. */
    public static function resetAvailability(?bool $value = null): void
    {
        self::$available = $value;
    }

    // ---- tenants ----------------------------------------------------------------------------------

    /** True when core_system_variables has a tenant_id column (multi-tenant installs). */
    public static function hasTenantColumn(): bool
    {
        return sql_column_exists('core_system_variables', 'tenant_id');
    }

    /**
     * The tenant a learner belongs to: null on the main instance and on installs without tenants.
     * A discipline a learner adds belongs to the learner's own tenant, whichever domain the request came in on.
     */
    public static function tenantOfLearner(int $idUser): ?int
    {
        if (!function_exists('isCloudInstance') || !isCloudInstance() || !self::hasTenantColumn()) {
            return null;
        }
        // A null tenant from the user's record means the main instance, even on a tenant URL.
        $tenant = class_exists('\TenantContext') ? \TenantContext::getTenantIdForUser($idUser)
            : (function_exists('getCurrentTenantId') ? getCurrentTenantId() : null);

        return $tenant ? (int) $tenant : null;
    }

    /**
     * SQL fragment limiting core_system_variables to the rows a tenant can use: its own and the shared ones
     * (no tenant). The main instance ($tenantId null) only sees the shared rows, like the admin screen.
     */
    public static function tenantClause(?int $tenantId, string $alias = ''): string
    {
        if (!self::hasTenantColumn()) {
            return '';
        }
        $column = ($alias !== '' ? rtrim($alias, '.') . '.' : '') . 'tenant_id';

        return $tenantId === null ? " AND $column IS NULL " : " AND ($column IS NULL OR $column = " . (int) $tenantId . ') ';
    }

    /** The tenant of the admin screen the request came in on (the same rule as System Variables). */
    private static function requestScope(string $alias = ''): string
    {
        return function_exists('getTenantQuery') ? getTenantQuery('core_system_variables', $alias) : '';
    }

    /** SQL fragment keeping only the users of a tenant, for statements on a user_idst column. */
    private static function tenantUsersCondition(?int $tenantId): string
    {
        if (!self::hasTenantColumn() || !sql_column_exists('core_user', 'tenant_id')) {
            return '';
        }

        return ' AND user_idst IN (SELECT idst FROM core_user WHERE ' . ($tenantId === null ? 'tenant_id IS NULL' : 'tenant_id = ' . (int) $tenantId) . ')';
    }

    /**
     * The admins to tell: the super admins and admins of the learner's tenant (and the tenant's own admin
     * account), not the staff of the main instance or of another tenant.
     *
     * @return int[]
     */
    private static function adminRecipients($acl, ?int $tenantId): array
    {
        $ids = array_values(array_unique(array_map('intval', array_merge(
            $acl->getGroupAllUser($acl->getGroupST(ADMIN_GROUP_GODADMIN)),
            $acl->getGroupAllUser($acl->getGroupST(ADMIN_GROUP_ADMIN))
        ))));

        if (!empty($ids) && sql_column_exists('core_user', 'tenant_id')) {
            $res = sql_query('SELECT idst FROM core_user WHERE idst IN (' . implode(',', $ids) . ')'
                . ($tenantId === null ? ' AND tenant_id IS NULL' : ' AND tenant_id = ' . (int) $tenantId));
            $ids = [];
            while ($res && ($r = sql_fetch_assoc($res))) {
                $ids[] = (int) $r['idst'];
            }
        }
        if ($tenantId !== null && class_exists('\TenantContext')) {
            $tenant = \TenantContext::getTenantByOrgId($tenantId);
            if (!empty($tenant['admin_idst'])) {
                $ids[] = (int) $tenant['admin_idst'];
            }
        }

        return array_values(array_unique($ids));
    }

    /**
     * SQL fragment for listing options: hides pending rows added by someone else. A learner keeps
     * seeing the pending discipline they added themselves, so their own profile still shows it.
     * Lookups by code are not filtered (a profile must always be able to show its own value).
     */
    public static function visibilityClause(int $idUser, bool $available): string
    {
        if (!$available) {
            return '';
        }

        return " AND (status IS NULL OR status <> '" . self::PENDING . "' OR added_by = " . (int) $idUser . ') ';
    }

    /** @return array[] pending disciplines, oldest first, with who added them */
    public static function listPending(): array
    {
        if (!self::isAvailable()) {
            return [];
        }
        $parentId = self::parentId();
        if ($parentId === null) {
            return [];
        }
        $scope = function_exists('getTenantQuery') ? getTenantQuery('core_system_variables', 'sv') : '';
        $res = sql_query('SELECT sv.id, sv.code, sv.description, sv.added_by, sv.added_at, u.userid, u.firstname, u.lastname'
            . ' FROM core_system_variables sv LEFT JOIN core_user u ON u.idst = sv.added_by'
            . " WHERE sv.parent_id = " . $parentId . " AND sv.status = '" . self::PENDING . "' " . $scope
            . ' ORDER BY sv.id');
        $rows = [];
        while ($res && ($r = sql_fetch_assoc($res))) {
            $rows[] = [
                'id' => (int) $r['id'],
                'code' => $r['code'],
                'description' => $r['description'],
                'added_by' => (int) $r['added_by'],
                'added_by_name' => trim(trim((string) $r['firstname'] . ' ' . (string) $r['lastname']) . ' (' . ltrim((string) $r['userid'], '/') . ')'),
                'added_at' => $r['added_at'],
            ];
        }

        return $rows;
    }

    /** Approves a pending discipline. Returns false when it does not exist or is not pending. */
    public static function approve(int $id, int $approverIdst): bool
    {
        $row = self::pendingRow($id);
        if ($row === null) {
            return false;
        }
        $now = function_exists('isMssql') && isMssql() ? 'GETDATE()' : 'NOW()';
        $ok = sql_query("UPDATE core_system_variables SET status = '" . self::APPROVED . "', approved_by = " . (int) $approverIdst
            . ", approved_at = $now WHERE id = " . (int) $id . " AND status = '" . self::PENDING . "'" . self::requestScope());
        if (!$ok) {
            return false;
        }
        self::audit('Discipline approved', 'cv.discipline_approved', $approverIdst, $row, [
            'Approved by' => self::username($approverIdst),
            'Added by' => self::username($row['added_by']),
            'Discipline' => $row['description'],
            'Code' => $row['code'],
        ]);

        return true;
    }

    /**
     * Rejects a pending discipline: removes it and clears it from the profiles that used it, so nobody
     * is left with a value that no longer exists.
     */
    public static function reject(int $id, int $approverIdst): bool
    {
        $row = self::pendingRow($id);
        if ($row === null) {
            return false;
        }
        $ok = sql_query('DELETE FROM core_system_variables WHERE id = ' . (int) $id . " AND status = '" . self::PENDING . "'" . self::requestScope());
        if (!$ok) {
            return false;
        }
        // only the profiles of the tenant the discipline belongs to: another tenant may use the same code for its own discipline
        sql_query("UPDATE core_user_profiledetail SET discipline = '' WHERE discipline = '" . sql_escape_string($row['code']) . "'"
            . self::tenantUsersCondition($row['tenant_id']));
        self::audit('Discipline rejected', 'cv.discipline_rejected', $approverIdst, $row, [
            'Rejected by' => self::username($approverIdst),
            'Added by' => self::username($row['added_by']),
            'Discipline' => $row['description'],
            'Code' => $row['code'],
        ]);

        return true;
    }

    /** The "added by" audit entry: written when a learner's CV adds a new pending discipline. */
    public static function auditAdded(int $id, string $code, string $description, int $addedBy, ?int $tenantId = null): void
    {
        self::audit('Discipline added from a CV (awaiting approval)', 'cv.discipline_added', $addedBy,
            ['id' => $id, 'code' => $code, 'description' => $description, 'added_by' => $addedBy, 'tenant_id' => $tenantId], [
                'Added by' => self::username($addedBy),
                'Discipline' => $description,
                'Code' => $code,
                'Status' => self::PENDING,
            ]);
    }

    // ---- notification ---------------------------------------------------------------------------

    /** The approval page; for a tenant, on the tenant's own address (its admins work there). */
    public static function approvalUrl(?int $tenantId = null): string
    {
        $base = \Tangerine365\lib\Get::site_url();
        if ($tenantId !== null && class_exists('\TenantContext')) {
            $tenant = \TenantContext::getTenantByOrgId($tenantId);
            if (!empty($tenant['tenant_url'])) {
                $base = rtrim($tenant['tenant_url'], '/') . '/';
            }
        }

        return $base . (defined('_folder_adm_') ? _folder_adm_ : 'appCore') . '/index.php?r=adm/setting/disciplineapproval';
    }

    /**
     * Tells the administrators, through the event manager, that a discipline is waiting for approval.
     * The notification carries who added it, the discipline and the link to the approval page.
     * A failure here must never stop the learner's save, so errors are logged and swallowed.
     */
    public static function notifyAdmins(string $description, int $addedBy, ?int $tenantId = null): void
    {
        try {
            require_once _base_ . '/lib/lib.eventmanager.php';
            $acl = \Tangerine365\lib\Tangerine365::getAclManager();
            $user = $acl->getUser($addedBy, false);
            $addedByName = $user
                ? trim(trim($user[ACL_INFO_FIRSTNAME] . ' ' . $user[ACL_INFO_LASTNAME]) . ' (' . $acl->relativeId($user[ACL_INFO_USERID]) . ')')
                : 'A learner';

            $substitutions = [
                '[added_by]' => htmlspecialchars($addedByName, ENT_QUOTES, 'UTF-8'),
                '[discipline]' => htmlspecialchars($description, ENT_QUOTES, 'UTF-8'),
                '[approval_link]' => self::approvalUrl($tenantId),
            ];
            $composer = new \EventMessageComposer();
            $composer->setSubjectLangText('email', '_DISCIPLINE_APPROVAL_SUBJECT', $substitutions);
            $composer->setBodyLangText('email', '_DISCIPLINE_APPROVAL_TEXT', $substitutions);

            $recipients = self::adminRecipients($acl, $tenantId);
            if (empty($recipients)) {
                return;
            }
            createNewAlert(self::EVENT_CLASS, 'sysvariables', 'add', '1', 'Discipline "' . $description . '" added by ' . $addedByName . ' awaits approval', $recipients, $composer);
        } catch (\Throwable $e) {
            \Log::add('Discipline approval notification failed: ' . $e->getMessage());
        }
    }

    // ---- helpers --------------------------------------------------------------------------------

    private static function pendingRow(int $id): ?array
    {
        if (!self::isAvailable() || $id <= 0) {
            return null;
        }
        $parentId = self::parentId();
        if ($parentId === null) {
            return null;
        }
        $scope = function_exists('getTenantQuery') ? getTenantQuery('core_system_variables') : '';
        $res = sql_query('SELECT id, code, description, added_by' . (self::hasTenantColumn() ? ', tenant_id' : '') . ' FROM core_system_variables WHERE id = ' . (int) $id
            . ' AND parent_id = ' . $parentId . " AND status = '" . self::PENDING . "' " . $scope);
        $r = $res ? sql_fetch_assoc($res) : false;

        return $r ? [
            'id' => (int) $r['id'], 'code' => $r['code'], 'description' => $r['description'], 'added_by' => (int) $r['added_by'],
            'tenant_id' => !empty($r['tenant_id']) ? (int) $r['tenant_id'] : null,
        ] : null;
    }

    private static function username(int $idst): string
    {
        try {
            $user = \Tangerine365\lib\Tangerine365::getAclManager()->getUser($idst, false);

            return $user ? ltrim((string) $user[ACL_INFO_USERID], '/') : (string) $idst;
        } catch (\Throwable $e) {
            return (string) $idst;
        }
    }

    /** Audit entry about a discipline: the discipline is the resource and the learner who added it is related. */
    private static function audit(string $action, string $eventType, int $actorIdst, array $row, array $context): void
    {
        if (!empty($row['tenant_id'])) {
            $context['Tenant'] = (int) $row['tenant_id'];
        }
        AuditLog::record($action, [
            'summary' => $action . ': ' . $row['description'],
            'event_type' => $eventType,
            'category' => 'settings',
            'result' => AuditLog::RESULT_SUCCESS,
            'resource' => AuditLog::resource('system_variable', $row['id'], $row['description'], ['code' => $row['code'], 'group' => 'Discipline']),
            'related' => [AuditLog::user((int) $row['added_by'], null, false)],
            'context' => $context,
        ]);
    }
}
