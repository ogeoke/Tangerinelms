<?php

namespace Plugin\AdminInsights;

class Plugin extends \FormaPlugin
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
        $acl = \FormaLms\lib\Forma::getAclManager();
        $admins = [$acl->getGroupST(ADMIN_GROUP_ADMIN), $acl->getGroupST(ADMIN_GROUP_GODADMIN)];
        $menu = ['name' => '_ADMIN_INSIGHTS', 'idParent' => '2', 'ofPlatform' => 'alms'];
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

        return true;
    }

    public static function uninstall()
    {
        // The Plugin Manager removes the plugin's settings and routes. Nothing else is kept.
    }

    private static function registerRequests(): void
    {
        parent::addRequest('alms', 'admininsights', 'AdmininsightsAlmsController', 'AdmininsightsAlms');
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
