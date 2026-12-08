<?php

declare(strict_types=1);

namespace Tangerine365\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Audit Log (alms/lmslogger/show) becomes a permission of Administrator Profiles. Its menu entry asked for
 * /lms/admin/tangerine365logger/view, a role no profile can grant: profiles (AdminrulesAdm::createPerm) and the page
 * (AlmsController::init) use the page's own /lms/admin/lmslogger/view. The menu entry now asks for that one.
 * Where every administrator had the old role through the admin level, every existing profile gets the new one, so
 * nobody loses the page. Guarded, so it can run again.
 */
final class Version20261208000001 extends AbstractMigration
{
    private const ROLE = '/lms/admin/lmslogger/view';
    private const OLD_ROLE = '/lms/admin/tangerine365logger/view';
    private const PATH = 'alms/lmslogger/show';

    public function getDescription(): string
    {
        return 'Audit Log: grantable in Administrator Profiles';
    }

    public function up(Schema $schema): void
    {
        $aclManager = \Tangerine365\lib\Tangerine365::getAclManager();
        $roleInfo = $aclManager->getRole(false, self::ROLE);
        $roleId = $roleInfo === false ? $aclManager->registerRole(self::ROLE, '') : $roleInfo[ACL_INFO_IDST];
        $godadmin = $aclManager->getGroupST('/framework/level/godadmin');
        if (!empty($godadmin)) {
            $aclManager->addToRole($roleId, $godadmin);
        }

        $admin = (int) $aclManager->getGroupST('/framework/level/admin');
        $res = sql_query('SELECT r.idst FROM %adm_role r JOIN %adm_role_members rm ON rm.idst = r.idst'
            . " WHERE r.roleid = '" . self::OLD_ROLE . "' AND rm.idstMember = " . $admin);
        if ($admin > 0 && $res && sql_fetch_row($res)) {
            $profiles = sql_query("SELECT idst FROM %adm_group WHERE groupid LIKE '/framework/adminrules/%'");
            while ($profiles && (list($profile) = sql_fetch_row($profiles))) {
                $aclManager->addToRole($roleId, $profile);
            }
        }

        $this->addSql("UPDATE core_menu_under SET module_name = 'lmslogger' WHERE mvc_path = '" . self::PATH . "'");
    }

    public function down(Schema $schema): void
    {
        $this->addSql("UPDATE core_menu_under SET module_name = 'tangerine365logger' WHERE mvc_path = '" . self::PATH . "'");
    }
}
