<?php

namespace Plugin\KnowledgeAssistant;

class Plugin extends \FormaPlugin
{
    public static function getModule()
    {
        return 'knowledgeassistant';
    }

    public static function bootstrap(): void
    {
        static $loaded = false;
        if ($loaded) {
            return;
        }
        $loaded = true;
        $repositoryPlugin = _plugins_ . '/KnowledgeRepository/Plugin.php';
        if (is_file($repositoryPlugin)) require_once $repositoryPlugin;
        $pluginAutoload = __DIR__ . '/vendor/autoload.php';
        if (is_file($pluginAutoload)) {
            require_once $pluginAutoload;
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

    public static function repositoryAvailable(): bool
    {
        self::bootstrap();
        return class_exists('Plugin\\KnowledgeRepository\\Plugin', false)
            && \Plugin\KnowledgeRepository\Plugin::isAvailable();
    }

    /**
     * True only when this plugin itself is active AND its required
     * KnowledgeRepository dependency is active. Callers that gate access
     * (web controllers, mobile API) should use this rather than
     * repositoryAvailable() alone, which does not check this plugin's own
     * activation state.
     */
    public static function isAvailable(): bool
    {
        self::bootstrap();
        return \PluginManager::is_plugin_active(self::getName()) && self::repositoryAvailable();
    }

    public static function install()
    {
        self::bootstrap();
        foreach (self::settingDefinitions() as $name => $definition) {
            parent::addSetting($name, $definition[0], $definition[1], $definition[2], $definition[3]);
        }
        self::registerRequests();
        self::registerMenusAndRoles();
    }

    public static function activate()
    {
        self::bootstrap();
        self::registerRequests();
        self::registerAdminConversationRoles();
        self::ensureLmsMenuIcon();
    }

    public static function update($pluginName = null, $pluginVersion = null)
    {
        self::bootstrap();
        foreach (self::settingDefinitions() as $name => $definition) {
            parent::addSetting($name, $definition[0], $definition[1], $definition[2], $definition[3]);
        }
        self::registerRequests();
        self::registerAdminConversationRoles();
        self::ensureLmsMenuIcon();
        return true;
    }

    public static function uninstall()
    {
        // Plugin Manager runs db/<driver>/uninstall.sql before this method and
        // removes plugin-owned settings, routes, translations and menus after it.
        // Authoritative Knowledge Repository tables are never touched.
    }

    private static function registerRequests(): void
    {
        parent::addRequest('adm', 'knowledgeassistant', 'KnowledgeassistantAdmController', 'KnowledgeassistantAdm');
        parent::addRequest('lms', 'knowledgeassistant', 'KnowledgeassistantLmsController', 'KnowledgeassistantLms');
    }

    private static function registerMenusAndRoles(): void
    {
        $acl = \FormaLms\lib\Forma::getAclManager();
        $godAdmin = $acl->getGroupST(ADMIN_GROUP_GODADMIN);
        foreach (['view', 'manage_settings', 'rebuild_index', 'view_analytics', 'manage_conversations', 'delete_conversations'] as $permission) {
            $roleId = self::addRole('/framework/admin/knowledgeassistant/' . $permission);
            if ($godAdmin) {
                $acl->addToRole($roleId, $godAdmin);
            }
        }
        $admins = array_filter([
            $acl->getGroupST(ADMIN_GROUP_ADMIN),
            $godAdmin,
        ]);
        self::addMenu(
            ['name' => '_KNOWLEDGE_ASSISTANT', 'idParent' => 3, 'ofPlatform' => 'framework'],
            ['moduleName' => 'knowledgeassistant', 'defaultName' => '_KNOWLEDGE_ASSISTANT', 'associatedToken' => 'view', 'mvcPath' => 'adm/knowledgeassistant/show', 'ofPlatform' => 'framework'],
            $admins
        );
        self::addMenu(
            [
                'name' => '_KNOWLEDGE_ASSISTANT',
                'idParent' => null,
                'ofPlatform' => 'lms',
                'image' => '<i data-lucide="bot-message-square"></i>',
            ],
            ['moduleName' => 'knowledgeassistant', 'defaultName' => '_KNOWLEDGE_ASSISTANT', 'associatedToken' => 'view', 'mvcPath' => 'lms/knowledgeassistant/show', 'ofPlatform' => 'lms'],
            array_filter([$acl->getGroupST('/framework/level/godadmin'), $acl->getGroupST('/framework/level/admin'), $acl->getGroupST('/framework/level/user')])
        );
    }

    private static function registerAdminConversationRoles(): void
    {
        $acl = \FormaLms\lib\Forma::getAclManager();
        $godAdmin = $acl->getGroupST(ADMIN_GROUP_GODADMIN);
        foreach (['manage_conversations', 'delete_conversations'] as $permission) {
            $roleId = self::addRole('/framework/admin/knowledgeassistant/' . $permission);
            if ($godAdmin) $acl->addToRole($roleId, $godAdmin);
        }
    }

    private static function ensureLmsMenuIcon(): void
    {
        $menu = \CoreMenu::getByMVC('lms/knowledgeassistant/show');
        if (!empty($menu->idMenu)) {
            \CoreMenu::set((int)$menu->idMenu, [
                'image' => '<i class="icon-Chat2"><span class="path1"></span><span class="path2"></span></i>',
            ]);
        }
    }

    private static function settingDefinitions(): array
    {
        return [
            'knowledgeassistant_enabled' => ['enum', 3, 'on', 10],
            'knowledgeassistant_provider' => ['string', 32, 'openai', 20],
            'knowledgeassistant_api_key' => ['password', 255, '', 30],
            'knowledgeassistant_model' => ['string', 80, 'gpt-4.1-mini', 40],
            'knowledgeassistant_max_sources' => ['int', 2, '8', 50],
            'knowledgeassistant_max_tokens' => ['int', 5, '700', 60],
            'knowledgeassistant_history_limit' => ['int', 2, '6', 70],
            'knowledgeassistant_show_sources' => ['enum', 3, 'on', 80],
            'knowledgeassistant_grounded_mode' => ['enum', 3, 'on', 90],
            'knowledgeassistant_index_version' => ['int', 3, '1', 100],
            'knowledgeassistant_confidence_high' => ['int', 3, '26', 110],
            'knowledgeassistant_confidence_medium' => ['int', 3, '14', 120],
            'knowledgeassistant_confidence_related' => ['int', 3, '4', 130],
            'knowledgeassistant_related_limit' => ['int', 1, '3', 140],
            'knowledgeassistant_follow_ups_enabled' => ['enum', 3, 'on', 150],
            'knowledgeassistant_follow_up_limit' => ['int', 1, '3', 160],
            'knowledgeassistant_provider_test_status' => ['string', 32, 'not_tested', 170],
            'knowledgeassistant_provider_tested_at' => ['string', 32, '', 180],
            'knowledgeassistant_provider_test_message' => ['string', 255, '', 190],
        ];
    }
}

Plugin::bootstrap();
