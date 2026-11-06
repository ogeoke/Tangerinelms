<?php

namespace Plugin\ManagerTools;

/**
 * Manager Tools: helps managers decide about their people (skills of the team against the roles, who needs development, who could take another role).
 *
 * A manager sees only the people assigned to them. The assignment is made by an administrator with the people selector of the LMS (users, groups,
 * organization chart, company roles, levels): the team is everything chosen, worked out when it is needed. "Reports to" is the same assignment.
 *
 * The matching of skills against roles is the one of the Talent Marketplace (this plugin needs it), so a person has one match, not two.
 */
class Plugin extends \Tangerine365Plugin
{
    /** Administrator Profile permissions of the assignment screens, enforced by ManagertoolsAdmController. */
    public const ADMIN_PERMISSIONS = ['view', 'manage'];

    public static function getModule()
    {
        return 'managertools';
    }

    public static function bootstrap(): void
    {
        static $loaded = false;
        if ($loaded) {
            return;
        }
        $loaded = true;
        // the matching engine, the consent and the helpers come from the Talent Marketplace
        $talent = _plugins_ . '/TalentMarketplace/Plugin.php';
        if (is_file($talent)) {
            require_once $talent;
        }
        spl_autoload_register(static function (string $class): void {
            $prefix = __NAMESPACE__ . '\\';
            if (strpos($class, $prefix) !== 0) {
                return;
            }
            $file = __DIR__ . '/src/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
            if (is_file($file)) {
                require_once $file;
            }
        });
    }

    /** True when the plugin is active, the Talent Marketplace it builds on is active, and the tools are switched on for this site. */
    public static function isAvailable(): bool
    {
        self::bootstrap();

        return \PluginManager::is_plugin_active(self::getName())
            && \PluginManager::is_plugin_active('TalentMarketplace')
            && Support\Settings::enabled();
    }

    public static function install()
    {
        self::bootstrap();
        foreach (self::settingDefinitions() as $name => $definition) {
            parent::addSetting($name, $definition[0], $definition[1], $definition[2], $definition[3]);
        }
        self::registerRequests();
        self::registerMenus();
        parent::registerAdminPermissions('/framework/admin/managertools/', self::ADMIN_PERMISSIONS);
    }

    public static function activate()
    {
        self::bootstrap();
        self::registerRequests();
        parent::registerAdminPermissions('/framework/admin/managertools/', self::ADMIN_PERMISSIONS);
        self::ensureLmsMenuAudience();
    }

    public static function update($pluginName = null, $pluginVersion = null)
    {
        self::bootstrap();
        foreach (self::settingDefinitions() as $name => $definition) {
            parent::addSetting($name, $definition[0], $definition[1], $definition[2], $definition[3]);
        }
        self::registerRequests();
        parent::registerAdminPermissions('/framework/admin/managertools/', self::ADMIN_PERMISSIONS);
        self::ensureLmsMenuAudience();

        return true;
    }

    public static function deactivate()
    {
        // the data stays; only the plugin's pages stop being served
    }

    public static function uninstall()
    {
        // The Plugin Manager runs db/<driver>/uninstall.sql first, then removes the plugin's settings, routes, translations and menus.
    }

    private static function registerRequests(): void
    {
        parent::addRequest('adm', 'managertools', 'ManagertoolsAdmController', 'ManagertoolsAdm');
        parent::addRequest('lms', 'managertools', 'ManagertoolsLmsController', 'ManagertoolsLms');
    }

    private static function registerMenus(): void
    {
        $acl = \Tangerine365\lib\Tangerine365::getAclManager();
        // the assignment of teams, under Users; the administrator profiles decide who sees it (permissions view, manage)
        self::addMenu(
            ['name' => '_MANAGER_TOOLS', 'idParent' => 1, 'ofPlatform' => 'framework'],
            ['moduleName' => 'managertools', 'defaultName' => '_MANAGER_TOOLS', 'associatedToken' => 'view', 'mvcPath' => 'adm/managertools/show', 'ofPlatform' => 'framework'],
            array_filter([$acl->getGroupST(ADMIN_GROUP_GODADMIN)])
        );
        // the managers' pages, in the learner area: what a person sees there depends on the team assigned to them
        self::addMenu(
            [
                'name' => '_MANAGER_TOOLS_MY_TEAM',
                'idParent' => null,
                'ofPlatform' => 'lms',
                'image' => '<i data-lucide="users"></i>',
            ],
            ['moduleName' => 'managertools', 'defaultName' => '_MANAGER_TOOLS_MY_TEAM', 'associatedToken' => 'view', 'mvcPath' => 'lms/managertools/show', 'ofPlatform' => 'lms'],
            array_filter([$acl->getGroupST('/framework/level/godadmin'), $acl->getGroupST('/framework/level/admin'), $acl->getGroupST('/framework/level/user')])
        );
    }

    /** Activation and update: the learner entry is there for every kind of user. Safe to run again: only the missing members are added. */
    private static function ensureLmsMenuAudience(): void
    {
        $acl = \Tangerine365\lib\Tangerine365::getAclManager();
        $role = $acl->getRole(false, '/lms/course/public/managertools/view');
        if (empty($role)) {
            return;   // the entry is made by registerMenus
        }
        foreach (['/framework/level/godadmin', '/framework/level/admin', '/framework/level/user'] as $group) {
            $idst = $acl->getGroupST($group);
            if ($idst && !in_array($idst, (array) $acl->getRoleMembers($role[0]), true)) {
                $acl->addToRole($role[0], $idst);
            }
        }
    }

    /** name => [type, length, default, sequence] */
    private static function settingDefinitions(): array
    {
        return [
            // the tools are on as soon as the plugin is activated; a site can switch them off here
            'managertools_enabled' => ['enum', 3, 'on', 10],
            // a verified score this close to the level a role needs (percent of it) is shown as "one level short", not as a gap
            'managertools_close_percent' => ['int', 3, '75', 20],
            // the days a person's learning time is added up for (the employee page)
            'managertools_hours_days' => ['int', 3, '90', 30],
        ];
    }
}

Plugin::bootstrap();
