<?php

namespace Plugin\AdminInsights;

class Plugin extends \Tangerine365Plugin
{
    public static function getModule()
    {
        return 'admininsights';
    }

    public static function bootstrap(): void
    {
        static $loaded = false;
        if ($loaded) {
            return;
        }
        $loaded = true;
        // the questions are understood with the AI provider, key and usage count of the Knowledge AI Assistant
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

    /** True only when this plugin and the Knowledge AI Assistant, which it depends on, are both active. */
    public static function isAvailable(): bool
    {
        self::bootstrap();

        return \PluginManager::is_plugin_active(self::getName())
            && class_exists('Plugin\\KnowledgeAssistant\\Plugin', false)
            && \Plugin\KnowledgeAssistant\Plugin::aiAvailable();
    }

    public static function install()
    {
        self::bootstrap();
        foreach (self::settingDefinitions() as $name => $definition) {
            parent::addSetting($name, $definition[0], $definition[1], $definition[2], $definition[3]);
        }
        $acl = \Tangerine365\lib\Tangerine365::getAclManager();
        $admins = [$acl->getGroupST(ADMIN_GROUP_ADMIN), $acl->getGroupST(ADMIN_GROUP_GODADMIN)];
        // a menu entry of its own, right after the Dashboard (before Users), not a line inside another group
        $menu = ['name' => '_ADMIN_INSIGHTS', 'idParent' => 'NULL', 'ofPlatform' => 'alms', 'sequence' => 0, 'image' => '<i data-lucide="chart-no-axes-combined"></i>'];
        $menuUnder = ['moduleName' => 'admininsights', 'defaultName' => '_ADMIN_INSIGHTS', 'associatedToken' => 'view', 'mvcPath' => 'alms/admininsights/show', 'ofPlatform' => 'alms'];
        self::addMenu($menu, $menuUnder, $admins);
        self::registerRequests();
    }

    public static function activate()
    {
        self::bootstrap();
        self::registerRequests();
    }

    public static function update($pluginName = null, $pluginVersion = null)
    {
        self::bootstrap();
        foreach (self::settingDefinitions() as $name => $definition) {
            parent::addSetting($name, $definition[0], $definition[1], $definition[2], $definition[3]);
        }
        self::registerRequests();
        self::placeMenuAfterDashboard();
        self::placeReportsHome();

        return true;
    }

    /** an installation that had the entry inside the E-learning group gets it right after the Dashboard (nothing changes when it is already there) */
    private static function placeMenuAfterDashboard(): void
    {
        try {
            sql_query("UPDATE %adm_menu SET idParent = NULL, sequence = 0, image = '<i data-lucide=\"chart-no-axes-combined\"></i>' WHERE name = '_ADMIN_INSIGHTS' AND of_platform = 'alms' AND (idParent IS NOT NULL OR sequence <> 0)");
        } catch (\Throwable $e) {
            // the menu stays where it was: never a reason to fail an update
        }
    }

    /**
     * The Reports entry of the menu opens the home page of Reports, which links to the report builder (nothing is taken away from the builder). Only an entry that
     * has no page of its own yet is changed; nothing happens when it is already done.
     */
    private static function placeReportsHome(): void
    {
        try {
            sql_query("UPDATE %adm_menu_under SET mvc_path = 'alms/reportshome/show' WHERE module_name = 'report' AND of_platform = 'alms' AND (mvc_path IS NULL OR mvc_path = '')");
        } catch (\Throwable $e) {
            // the menu stays as it was: never a reason to fail an update
        }
    }

    public static function uninstall()
    {
        // The Plugin Manager removes the plugin's settings and routes. Nothing else is kept.
    }

    private static function registerRequests(): void
    {
        parent::addRequest('alms', 'admininsights', 'AdmininsightsAlmsController', 'AdmininsightsAlms');
        // the home page of Reports: the report builder, the saved reports and the ready-made reports in one place
        parent::addRequest('alms', 'reportshome', 'ReportshomeAlmsController', 'ReportshomeAlms');
    }

    private static function settingDefinitions(): array
    {
        return [
            'admininsights_enabled' => ['enum', 3, 'on', 10],
            'admininsights_max_rows' => ['int', 4, '200', 20],
            'admininsights_hourly_limit' => ['int', 3, '30', 30],
        ];
    }
}

Plugin::bootstrap();
