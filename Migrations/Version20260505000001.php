<?php

declare(strict_types=1);

namespace Tangerine365\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20260505000001 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add scheduler admin menu entry';
    }

    public function up(Schema $schema): void
    {
        $aclManager = \Tangerine365\lib\Tangerine365::getAclManager();
        $rolePath = '/framework/admin/scheduler/view';
        $roleInfo = $aclManager->getRole(false, $rolePath);

        if ($roleInfo === false) {
            $roleId = $aclManager->registerRole($rolePath, '');
        } else {
            $roleId = $roleInfo[ACL_INFO_IDST];
        }

        $godadmin = $aclManager->getGroupST('/framework/level/godadmin');
        if (!empty($godadmin)) {
            $aclManager->addToRole($roleId, $godadmin);
        }

        $this->addSql(<<<SQL
            INSERT INTO core_menu (name, image, sequence, is_active, collapse, idParent, idPlugin, of_platform)
            SELECT '_SCHEDULER', '<i class="fa fa-clock-o fa-fw"></i>', 5, 'true', 'true', 52, NULL, 'framework'
            WHERE NOT EXISTS (
                SELECT 1 FROM core_menu
                WHERE name = '_SCHEDULER' AND idParent = 52 AND of_platform = 'framework'
            )
        SQL
        );

        $this->addSql(<<<SQL
            INSERT INTO core_menu_under (idMenu, module_name, default_name, default_op, associated_token, of_platform, sequence, class_file, class_name, mvc_path)
            SELECT m.idMenu, 'scheduler', '_SCHEDULER', '', 'view', 'framework', 5, '', '', 'adm/scheduler/show'
            FROM core_menu m
            WHERE m.name = '_SCHEDULER'
              AND m.idParent = 52
              AND m.of_platform = 'framework'
              AND NOT EXISTS (
                  SELECT 1 FROM core_menu_under WHERE mvc_path = 'adm/scheduler/show'
              )
        SQL
        );
    }

    public function down(Schema $schema): void
    {
        $aclManager = \Tangerine365\lib\Tangerine365::getAclManager();
        $rolePath = '/framework/admin/scheduler/view';
        $roleInfo = $aclManager->getRole(false, $rolePath);

        if ($roleInfo !== false) {
            $roleId = $roleInfo[ACL_INFO_IDST];
            $godadmin = getGroupIdst('/framework/level/godadmin');
            if (!empty($godadmin)) {
                $aclManager->removeFromRole($roleId, $godadmin);
            }
        }

        $this->addSql("DELETE FROM core_menu_under WHERE mvc_path = 'adm/scheduler/show'");
        $this->addSql("DELETE FROM core_menu WHERE name = '_SCHEDULER' AND idParent = 52 AND of_platform = 'framework'");
    }
}
