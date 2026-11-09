<?php

namespace Plugin\KnowledgeAssistant;

class Plugin extends \Tangerine365Plugin
{
    /** Administrator Profile permissions, all enforced by KnowledgeassistantAdmController. */
    public const ADMIN_PERMISSIONS = ['view', 'manage_settings', 'rebuild_index', 'view_analytics', 'manage_conversations', 'delete_conversations'];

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
     * True when this plugin is installed and active: the AI engine (provider, key, usage count, limits) that the Course help, the
     * Course Creator and Admin Insights share lives here. Those features check this before they do anything. The Knowledge
     * Repository is not needed for it.
     */
    public static function aiAvailable(): bool
    {
        self::bootstrap();

        return \PluginManager::is_plugin_active(self::getName());
    }

    /**
     * True only when this plugin is active AND the Knowledge Repository it answers from is active. The chat over the repository
     * (web controllers, mobile API) gates on this rather than on repositoryAvailable() alone, which does not check this plugin's own
     * activation state.
     */
    public static function isAvailable(): bool
    {
        self::bootstrap();

        return self::aiAvailable() && self::repositoryAvailable();
    }

    public static function install()
    {
        self::bootstrap();
        foreach (self::settingDefinitions() as $name => $definition) {
            parent::addSetting($name, $definition[0], $definition[1], $definition[2], $definition[3]);
        }
        self::registerRequests();
        self::registerMenusAndRoles();
        parent::registerAdminPermissions('/framework/admin/knowledgeassistant/', self::ADMIN_PERMISSIONS);
        \Plugin\KnowledgeAssistant\Core\Support\AiEvents::registerAll();
    }

    public static function activate()
    {
        self::bootstrap();
        self::registerRequests();
        parent::registerAdminPermissions('/framework/admin/knowledgeassistant/', self::ADMIN_PERMISSIONS);
        self::ensureLmsMenuIcon();
        self::ensureUsageMenu();
        // the notifications are events of the Event Manager (Admin > Settings > Event manager)
        \Plugin\KnowledgeAssistant\Core\Support\AiEvents::registerAll();
    }

    public static function update($pluginName = null, $pluginVersion = null)
    {
        self::bootstrap();
        foreach (self::settingDefinitions() as $name => $definition) {
            parent::addSetting($name, $definition[0], $definition[1], $definition[2], $definition[3]);
        }
        self::registerRequests();
        parent::registerAdminPermissions('/framework/admin/knowledgeassistant/', self::ADMIN_PERMISSIONS);
        self::ensureLmsMenuIcon();
        self::ensureUsageMenu();
        // the notifications are events of the Event Manager (Admin > Settings > Event manager)
        \Plugin\KnowledgeAssistant\Core\Support\AiEvents::registerAll();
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
        // the usage and limits screen (a tab of the Knowledge AI Assistant's administration; the platform's super administrator only)
        parent::addRequest('adm', 'knowledgeusage', 'KnowledgeusageAdmController', 'KnowledgeusageAdm');
        // the page of a client: its own AI usage, and the purchase of tokens (the tenant's administrators)
        parent::addRequest('adm', 'knowledgeaccount', 'KnowledgeaccountAdmController', 'KnowledgeaccountAdm');
        parent::addRequest('lms', 'knowledgeassistant', 'KnowledgeassistantLmsController', 'KnowledgeassistantLms');
        // the help inside a course (a learner's questions about the course they are in)
        parent::addRequest('lms', 'knowledgecourse', 'KnowledgecourseLmsController', 'KnowledgecourseLms');
    }

    private static function registerMenusAndRoles(): void
    {
        $acl = \Tangerine365\lib\Tangerine365::getAclManager();
        self::addMenu(
            ['name' => '_KNOWLEDGE_ASSISTANT', 'idParent' => 3, 'ofPlatform' => 'framework'],
            ['moduleName' => 'knowledgeassistant', 'defaultName' => '_KNOWLEDGE_ASSISTANT', 'associatedToken' => 'view', 'mvcPath' => 'adm/knowledgeassistant/show', 'ofPlatform' => 'framework'],
            array_filter([$acl->getGroupST(ADMIN_GROUP_GODADMIN)])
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
        self::ensureUsageMenu();
    }

    /**
     * The usage and limits screen is a tab of System configuration > Settings now (added through the event adm.setting.tabs), so its own entry under Contents is taken
     * away: a site that installed an earlier version loses it with the Plugin Manager's Update. Safe to run again: nothing happens when the entry is already gone.
     */
    private static function ensureUsageMenu(): void
    {
        try {
            $menu = \CoreMenu::getByMVC('adm/knowledgeusage/usage');
            if (!empty($menu->idMenu)) {
                \CoreMenu::delete((int)$menu->idMenu);
            }
            // the line that tied the entry to the screen goes with it
            sql_query("DELETE FROM %adm_menu_under WHERE module_name = 'knowledgeusage'");
        } catch (\Throwable $e) {
            // an entry that cannot be taken away stays; the screen works in either place
        }
    }

    private static function ensureLmsMenuIcon(): void
    {
        $menu = \CoreMenu::getByMVC('lms/knowledgeassistant/show');
        if (!empty($menu->idMenu)) {
            \CoreMenu::set((int)$menu->idMenu, [
                'image' => '<i data-lucide="bot-message-square"></i>',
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
            'knowledgeassistant_personal_enabled' => ['enum', 3, 'on', 200],
            'knowledgeassistant_personal_use_ai' => ['enum', 3, 'on', 210],
            // the AI engine shared by the Course help, the Course Creator and Admin Insights (formerly the AI Core plugin)
            'knowledgeassistant_ai_enabled' => ['enum', 3, 'on', 5],
            'knowledgeassistant_key_provider' => ['string', 32, '', 35],
            'knowledgeassistant_embedding_provider' => ['string', 32, '', 300],
            'knowledgeassistant_embedding_api_key' => ['password', 255, '', 301],
            'knowledgeassistant_embedding_model' => ['string', 80, '', 302],
            // these four are registered as text, not int: the LMS reads an int setting as a number, so an empty one became 0 and never fell back to its default
            'knowledgeassistant_embedding_dimensions' => ['string', 4, '', 303],
            'knowledgeassistant_semantic_enabled' => ['enum', 3, 'on', 304],
            'knowledgeassistant_semantic_floor' => ['string', 2, '', 305],
            'knowledgeassistant_semantic_ceiling' => ['string', 3, '', 306],
            'knowledgeassistant_semantic_max_chunks' => ['string', 6, '', 307],
            'knowledgeassistant_monthly_token_limit' => ['int', 10, '0', 310],
            'knowledgeassistant_azure_endpoint' => ['string', 255, '', 320],
            'knowledgeassistant_azure_api_version' => ['string', 20, '', 321],
            'knowledgeassistant_compatible_base_url' => ['string', 255, '', 322],
            'knowledgeassistant_embedding_base_url' => ['string', 255, '', 323],
            'knowledgeassistant_compatible_timeout' => ['int', 3, '120', 324],
            'knowledgeassistant_allow_private_endpoints' => ['enum', 3, 'off', 325],
            'knowledgeassistant_streaming' => ['enum', 3, 'on', 326],
            'knowledgeassistant_unanswered_days' => ['int', 3, '0', 330],
            'knowledgeassistant_image_model' => ['string', 80, '', 340],
            'knowledgeassistant_image_quality' => ['string', 8, 'low', 341],
            'knowledgeassistant_image_api_key' => ['password', 255, '', 342],
            'knowledgeassistant_image_base_url' => ['string', 255, '', 343],
            'knowledgeassistant_alert_email' => ['string', 255, '', 350],
            // what a client sees when it chooses to pay a top-up by bank transfer or purchase order (the account, the name on it, what to quote)
            'knowledgeassistant_transfer_details' => ['string', 1000, '', 360],
            'knowledgeassistant_price_chat' => ['string', 10, '', 351],
            'knowledgeassistant_price_image' => ['string', 10, '', 352],
            'knowledgeassistant_price_embedding' => ['string', 10, '', 353],
            'knowledgeassistant_currency' => ['string', 4, '$', 354],
            'knowledgeassistant_privacy_url' => ['string', 255, '', 360],
            'knowledgeassistant_privacy_text' => ['string', 4000, '', 362],
            'knowledgeassistant_usage_keep_months' => ['int', 3, '13', 361],
            // the help inside a course
            'knowledgeassistant_course_enabled' => ['enum', 3, 'on', 400],
            'knowledgeassistant_course_max_context_chars' => ['int', 5, '12000', 401],
            'knowledgeassistant_course_quiz_questions' => ['int', 2, '5', 402],
            'knowledgeassistant_course_test_pause_hours' => ['int', 2, '4', 403],
            'knowledgeassistant_course_per_minute' => ['int', 2, '5', 404],
            'knowledgeassistant_course_per_hour' => ['int', 3, '30', 405],
            'knowledgeassistant_course_per_day' => ['int', 4, '100', 406],
            'knowledgeassistant_course_memory_days' => ['int', 3, '30', 407],
            'knowledgeassistant_course_max_conversations' => ['int', 2, '10', 408],
            'knowledgeassistant_course_daily_tokens' => ['int', 7, '60000', 409],
        ];
    }
}

Plugin::bootstrap();
