<?php

namespace Plugin\TalentMarketplace;

/**
 * Talent Marketplace: internal vacancies for employees. HR publishes a vacancy for an existing company role; employees see how well they
 * match (verified, self-declared or unknown skills), close gaps with the courses already mapped to the competences, apply and follow their
 * application. Everything is kept per tenant.
 *
 * AI is optional and always goes through the Knowledge AI Assistant (ProviderFactory), which counts the tokens, applies the monthly
 * allowance and owns the on/off switch. Without it the marketplace works with plain-text explanations.
 */
class Plugin extends \Tangerine365Plugin
{
    /** Administrator Profile permissions, all enforced by TalentmarketplaceAdmController. */
    public const ADMIN_PERMISSIONS = ['view', 'manage', 'review'];

    public static function getModule()
    {
        return 'talentmarketplace';
    }

    public static function bootstrap(): void
    {
        static $loaded = false;
        if ($loaded) {
            return;
        }
        $loaded = true;
        // the AI provider, the usage count and the allowances come from the Knowledge AI Assistant
        $knowledge = _plugins_ . '/KnowledgeAssistant/Plugin.php';
        if (is_file($knowledge)) {
            require_once $knowledge;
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

    /** True when the CV import's tables (skills and career preferences) exist: the marketplace reads them. */
    public static function profileDataAvailable(): bool
    {
        return function_exists('sql_column_exists')
            && sql_column_exists('core_user_skill', 'skill_name')
            && sql_column_exists('core_user_career_pref', 'desired_role');
    }

    /** True when the plugin is active, the CV import tables exist, and the marketplace is switched on for this site. */
    public static function isAvailable(): bool
    {
        self::bootstrap();

        return \PluginManager::is_plugin_active(self::getName())
            && self::profileDataAvailable()
            && Support\Settings::enabled();
    }

    /** True when the AI engine may be asked: active, configured, and not switched off. Allowances are checked by the engine itself on every call. */
    public static function aiAvailable(): bool
    {
        self::bootstrap();

        return class_exists('Plugin\\KnowledgeAssistant\\Plugin', false)
            && \Plugin\KnowledgeAssistant\Plugin::aiAvailable()
            && Support\Settings::aiWording();
    }

    public static function install()
    {
        self::bootstrap();
        foreach (self::settingDefinitions() as $name => $definition) {
            parent::addSetting($name, $definition[0], $definition[1], $definition[2], $definition[3]);
        }
        self::registerRequests();
        self::registerMenus();
        parent::registerAdminPermissions('/framework/admin/talentmarketplace/', self::ADMIN_PERMISSIONS);
        self::registerNotifications();
    }

    public static function activate()
    {
        self::bootstrap();
        self::registerRequests();
        parent::registerAdminPermissions('/framework/admin/talentmarketplace/', self::ADMIN_PERMISSIONS);
        self::ensureLmsMenuAudience();
        self::registerNotifications();
    }

    public static function update($pluginName = null, $pluginVersion = null)
    {
        self::bootstrap();
        foreach (self::settingDefinitions() as $name => $definition) {
            parent::addSetting($name, $definition[0], $definition[1], $definition[2], $definition[3]);
        }
        self::registerRequests();
        parent::registerAdminPermissions('/framework/admin/talentmarketplace/', self::ADMIN_PERMISSIONS);
        self::ensureLmsMenuAudience();
        self::registerNotifications();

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

    /** the daily summary of the development plans is an event of the Event Manager; its table column is there too (safe to run again) */
    private static function registerNotifications(): void
    {
        try {
            Service\PlanSummary::ensureColumn();
            Support\TalentEvents::registerAll();
        } catch (\Throwable $e) {
            // the plugin still works; the migration or the next activation registers it
        }
    }

    private static function registerRequests(): void
    {
        parent::addRequest('adm', 'talentmarketplace', 'TalentmarketplaceAdmController', 'TalentmarketplaceAdm');
        parent::addRequest('lms', 'talentmarketplace', 'TalentmarketplaceLmsController', 'TalentmarketplaceLms');
    }

    private static function registerMenus(): void
    {
        $acl = \Tangerine365\lib\Tangerine365::getAclManager();
        // the HR screens, under Users next to Company Roles; the administrator profiles decide who sees them (permissions view, manage, review)
        self::addMenu(
            ['name' => '_TALENT_MARKETPLACE', 'idParent' => 1, 'ofPlatform' => 'framework'],
            ['moduleName' => 'talentmarketplace', 'defaultName' => '_TALENT_MARKETPLACE', 'associatedToken' => 'view', 'mvcPath' => 'adm/talentmarketplace/show', 'ofPlatform' => 'framework'],
            array_filter([$acl->getGroupST(ADMIN_GROUP_GODADMIN)])
        );
        // the employees' page, in the learner area
        self::addMenu(
            [
                'name' => '_TALENT_MARKETPLACE',
                'idParent' => null,
                'ofPlatform' => 'lms',
                'image' => '<i data-lucide="briefcase"></i>',
            ],
            ['moduleName' => 'talentmarketplace', 'defaultName' => '_TALENT_MARKETPLACE', 'associatedToken' => 'view', 'mvcPath' => 'lms/talentmarketplace/show', 'ofPlatform' => 'lms'],
            array_filter([$acl->getGroupST('/framework/level/godadmin'), $acl->getGroupST('/framework/level/admin'), $acl->getGroupST('/framework/level/user')])
        );
    }

    /**
     * Activation and update: the learner entry is there for every kind of user (godadmin, admin, learner). Safe to run again: only the missing members are added.
     */
    private static function ensureLmsMenuAudience(): void
    {
        $acl = \Tangerine365\lib\Tangerine365::getAclManager();
        $role = $acl->getRole(false, '/lms/course/public/talentmarketplace/view');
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
            // off until HR has checked the roles and competences of the site
            'talentmarketplace_enabled' => ['enum', 3, 'off', 10],
            // AI wording of the explanations and the skill matching (the engine's own switch and allowance still apply)
            'talentmarketplace_ai_wording' => ['enum', 3, 'on', 20],
            // a self-declared skill at or above this level (percent: novice 20, beginner 40, intermediate 60, advanced 80, expert 100) meets a requirement
            'talentmarketplace_self_threshold' => ['int', 3, '60', 30],
            // credit of a self-declared skill, and of an unknown one in the "could reach" figure, in percent of a verified one
            'talentmarketplace_weight_self' => ['int', 3, '50', 40],
            'talentmarketplace_weight_unknown' => ['int', 3, '50', 50],
            // succession: the confirmed match (percent) from which somebody is ready now, and ready in about a year, for a key role
            'talentmarketplace_ready_now' => ['int', 3, '80', 52],
            'talentmarketplace_ready_soon' => ['int', 3, '40', 54],
            // AI explanations an employee may ask for per hour
            'talentmarketplace_explain_per_hour' => ['int', 3, '20', 60],
            // days a stored AI explanation is kept
            'talentmarketplace_explain_days' => ['int', 3, '60', 70],
        ];
    }
}

Plugin::bootstrap();
