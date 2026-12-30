<?php

namespace Plugin\AtRiskNudges;

/** What a person may see on the two screens, as a SQL condition on the alias n of arn_nudge. */
final class Access
{
    public static function userId(): int
    {
        return (int)\Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt();
    }

    public static function isGodAdmin(): bool
    {
        return (string)\Tangerine365\lib\Tangerine365User::getCurrentUser()->getUserLevelId() === (string)ADMIN_GROUP_GODADMIN;
    }

    private static function tenant(): string
    {
        if (!sql_column_exists('core_user', 'tenant_id')) {
            return '';
        }
        $r = sql_query('SELECT tenant_id FROM core_user WHERE idst = ' . self::userId());
        $row = $r ? sql_fetch_row($r) : false;

        return $row && $row[0] !== null ? ' AND n.tenant_id = ' . (int)$row[0] : ' AND n.tenant_id IS NULL';
    }

    /** an administrator: their tenant; unless super administrator, only the learners and courses assigned to them */
    public static function admin(): string
    {
        $where = str_replace('n.tenant_id IS NULL', 'n.tenant_id = 0', self::tenant());
        if (self::isGodAdmin()) {
            return $where;
        }
        require_once _base_ . '/lib/lib.preference.php';
        $condition = trim((new \AdminPreference())->getAdminUsersQuery(self::userId(), 'n.user_id'));
        $where .= ($condition === '' || $condition === '0') ? ' AND 1 = 0' : ' AND ' . $condition;
        $scope = _plugins_ . '/AdminInsights/src/Scope/';
        if (!is_file($scope . 'AdminScope.php')) {
            return $where . ' AND 1 = 0';
        }
        require_once $scope . 'Scope.php';
        require_once $scope . 'AdminScope.php';

        return $where . (new \Plugin\AdminInsights\Scope\AdminScope())->courses('n.course_id');
    }

    /** @return int[]|null the manager's team (Manager Tools), null when the person is not a manager */
    public static function team(): ?array
    {
        if (!\PluginManager::is_plugin_active('ManagerTools')) {
            return null;
        }
        require_once _plugins_ . '/ManagerTools/Plugin.php';
        if (!\Plugin\ManagerTools\Plugin::isAvailable()) {
            return null;
        }
        $resolver = new \Plugin\ManagerTools\Team\TeamResolver();
        $me = self::userId();

        return $resolver->isManager($me) ? $resolver->usersOf($me) : null;
    }

    public static function manager(array $team): string
    {
        $ids = array_filter(array_map('intval', $team));

        return $ids ? ' AND n.user_id IN (' . implode(',', $ids) . ')' : ' AND 1 = 0';
    }
}
