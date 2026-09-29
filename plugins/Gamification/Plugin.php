<?php

namespace Plugin\Gamification;

defined('IN_FORMA') or exit('Direct access is forbidden.');

require_once dirname(__FILE__) . '/src/bootstrap.php';
require_once dirname(__FILE__) . '/src/Support/GamificationMockData.php';
require_once dirname(__FILE__) . '/src/Support/gamification-view-helpers.php';
require_once dirname(__FILE__) . '/src/Support/GamificationReports.php';
require_once dirname(__FILE__) . '/src/Support/GamificationReportExporter.php';

class Plugin extends \FormaPlugin
{
    public static function getModule()
    {
        return 'gamification';
    }

    public static function install()
    {
        self::registerSettings();
        self::registerRequests();
        self::registerMenusAndRoles();
    }

    public static function activate()
    {
        self::registerRequests();
    }

    public static function deactivate()
    {
        // Nothing to tear down, and no data is touched: the
        // learning_gamification_* tables are kept while inactive.
    }

    public static function uninstall()
    {
        // Plugin Manager removes plugin-owned settings, routes, translations
        // and menus after this method runs. Gamification data is preserved
        // by design (db/*/uninstall.sql executes nothing): learner XP
        // history, the ledger, badges, achievements, rules and settings stay
        // in the learning_gamification_* tables, and a reinstall picks them
        // up again. Purging that data is a separate, explicit operation.
    }

    private static function registerSettings(): void
    {
        parent::addSetting('Enable_Gamification', 'enum', 3, 'on', 10);
        parent::addSetting('gamification_xp_singular', 'string', 40, 'XP', 20);
        parent::addSetting('gamification_xp_plural', 'string', 40, 'XP', 30);
        parent::addSetting('gamification_xp_symbol', 'string', 10, '', 40);
        parent::addSetting('gamification_notification_position', 'string', 20, 'top-right', 50);
        parent::addSetting('gamification_celebration_level', 'string', 20, 'standard', 60);
    }

    private static function registerRequests(): void
    {
        parent::addRequest('adm', 'gamification', 'GamificationAdmController', 'GamificationAdm');
        parent::addRequest('lms', 'gamification', 'GamificationLmsController', 'GamificationLms');
    }

    private static function registerMenusAndRoles(): void
    {
        $acl = \FormaLms\lib\Forma::getAclManager();
        $godAdmin = $acl->getGroupST(ADMIN_GROUP_GODADMIN);
        $admin = $acl->getGroupST(ADMIN_GROUP_ADMIN);

        foreach (['view', 'manage'] as $permission) {
            $roleId = self::addRole('/framework/admin/gamification/' . $permission);
            if ($godAdmin) {
                $acl->addToRole($roleId, $godAdmin);
            }
            if ($admin) {
                $acl->addToRole($roleId, $admin);
            }
        }

        $admins = array_filter([$admin, $godAdmin]);

        // Admin area, mirrors the KnowledgeAssistant/KnowledgeRepository
        // convention of a top-level 'framework' menu entry under parent 3.
        self::addMenu(
            ['name' => '_LMS_GAMIFICATION', 'idParent' => 3, 'ofPlatform' => 'framework', 'image' => '<i data-lucide="trophy"></i>'],
            ['moduleName' => 'gamification', 'defaultName' => '_LMS_GAMIFICATION', 'associatedToken' => 'view', 'mvcPath' => 'adm/gamification/overview', 'ofPlatform' => 'framework'],
            $admins
        );

        // Learner area, top-level LMS menu entry.
        self::addMenu(
            ['name' => '_LMS_GAMIFICATION', 'idParent' => null, 'ofPlatform' => 'lms', 'image' => '<i data-lucide="trophy"></i>'],
            ['moduleName' => 'gamification', 'defaultName' => '_LMS_GAMIFICATION', 'associatedToken' => 'view', 'mvcPath' => 'lms/gamification/hub', 'ofPlatform' => 'lms'],
            array_filter([$godAdmin, $admin, $acl->getGroupST('/framework/level/user')])
        );
    }
}
