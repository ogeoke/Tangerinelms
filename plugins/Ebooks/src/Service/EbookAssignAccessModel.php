<?php

defined('IN_TANGERINE365') or exit('Direct access is forbidden.');

require_once _plugins_ . '/Ebooks/Plugin.php';

use Plugin\Ebooks\Service\Assignments;

/**
 * What the people selector (index.php?r=adm/userselector/show&instance=ebookassign&id=<book>) reads and writes for the required reading of a book. See
 * lib/Processors/Access/EbookassignAccessProcessor.php and config/multiuserselector.php.
 */
class EbookAssignAccessModel
{
    /** @return int[] the choices already made for the book */
    public function getAccessList($bookId): array
    {
        if (!self::mayUse()) {
            return [];
        }

        return (new Assignments())->selection((int)$bookId);
    }

    /** @return bool true when the choices were saved */
    public function setAccessList($bookId, array $selection): bool
    {
        if (!self::mayUse()) {
            return false;
        }
        $user = \Tangerine365\lib\Tangerine365User::getCurrentUser();
        $allowed = null;
        if ($user->getUserLevelId() != ADMIN_GROUP_GODADMIN) {
            // an administrator limited to a part of the company can only choose people of that part
            require_once _base_ . '/lib/lib.preference.php';
            $adminManager = new \AdminPreference();
            $tree = $adminManager->getAdminTree($user->getIdST());
            $allowed = \Tangerine365\lib\Tangerine365::getAclManager()->getAllUsersFromIdst($tree);
        }
        $result = (new Assignments())->save((int)$user->getIdSt(), (int)$bookId, array_map('intval', $selection), $allowed);

        return $result['ok'];
    }

    /** only an administrator who may manage the books can read or change them here */
    private static function mayUse(): bool
    {
        \Plugin\Ebooks\Plugin::bootstrap();

        return \PluginManager::is_plugin_active('Ebooks') && checkPerm('manage', true, 'ebooks', 'framework');
    }
}
