<?php

defined('IN_TANGERINE365') or exit('Direct access is forbidden.');

require_once _plugins_ . '/ManagerTools/Plugin.php';

use Plugin\ManagerTools\Team\Assignments;
use Plugin\ManagerTools\Team\ManagerRepository;

/**
 * What the people selector (index.php?r=adm/userselector/show&instance=managerteam&id=<manager>) reads and writes for a manager's team. See
 * lib/Processors/Access/ManagerteamAccessProcessor.php and config/multiuserselector.php.
 */
class ManagerTeamAccessModel
{
    /** @return int[] the choices already made for the manager */
    public function getAccessList($managerId): array
    {
        if (!self::mayUse()) {
            return [];
        }

        return (new ManagerRepository())->selection((int)$managerId);
    }

    /** @return bool true when the choices were saved */
    public function setAccessList($managerId, array $selection): bool
    {
        if (!self::mayUse()) {
            return false;
        }
        $user = \Tangerine365\lib\Tangerine365User::getCurrentUser();
        $allowed = null;
        if ($user->getUserLevelId() != ADMIN_GROUP_GODADMIN) {
            // an administrator limited to a part of the company can only choose people of that part (the same rule as the course recommendations)
            require_once _base_ . '/lib/lib.preference.php';
            $adminManager = new \AdminPreference();
            $tree = $adminManager->getAdminTree($user->getIdST());
            $allowed = \Tangerine365\lib\Tangerine365::getAclManager()->getAllUsersFromIdst($tree);
        }
        $result = (new Assignments())->saveSelection((int)$user->getIdSt(), (int)$managerId, array_map('intval', $selection), $allowed);

        return $result['ok'];
    }

    /** only an administrator who may manage the teams can read or change them here */
    private static function mayUse(): bool
    {
        \Plugin\ManagerTools\Plugin::bootstrap();

        return \PluginManager::is_plugin_active('ManagerTools') && checkPerm('manage', true, 'managertools', 'framework');
    }
}
