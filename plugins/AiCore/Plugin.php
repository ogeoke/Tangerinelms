<?php

namespace Plugin\AiCore;

/**
 * The shared base of the AI plugins: the AI provider, key and model, the embeddings store, usage counting with a monthly
 * allowance, a rate limiter and a document text reader. Its settings are in the Plugin Manager; its one screen, AI usage and limits,
 * is for the platform's super administrator only.
 * The Knowledge Assistant, the Course Assistant and the Course Creator depend on it, not on each other.
 */
class Plugin extends \FormaPlugin
{
    public static function getModule()
    {
        return 'aicore';
    }

    public static function bootstrap(): void
    {
        static $loaded = false;
        if ($loaded) {
            return;
        }
        $loaded = true;
        // the PDF reader (smalot/pdfparser) is installed with Composer in this plugin; sites that installed it for the
        // Knowledge Assistant before AiCore existed keep working from there
        foreach ([__DIR__ . '/vendor/autoload.php', _plugins_ . '/KnowledgeAssistant/vendor/autoload.php'] as $autoload) {
            if (is_file($autoload)) {
                require_once $autoload;
                break;
            }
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

    /** True when AiCore is installed and active: the AI plugins that need it check this before they do anything. */
    public static function isAvailable(): bool
    {
        self::bootstrap();

        return \PluginManager::is_plugin_active(self::getName());
    }

    public static function install()
    {
        self::bootstrap();
        foreach (self::settingDefinitions() as $name => $definition) {
            parent::addSetting($name, $definition[0], $definition[1], $definition[2], $definition[3]);
        }
        self::registerRequests();
        self::ensureUsageMenu();
    }

    public static function activate()
    {
        self::bootstrap();
        self::registerRequests();
        self::ensureUsageMenu();
    }

    public static function update($pluginName = null, $pluginVersion = null)
    {
        self::bootstrap();
        foreach (self::settingDefinitions() as $name => $definition) {
            parent::addSetting($name, $definition[0], $definition[1], $definition[2], $definition[3]);
        }
        self::registerRequests();
        self::ensureUsageMenu();

        return true;
    }

    public static function uninstall()
    {
        // The Plugin Manager runs db/<driver>/uninstall.sql first, then removes the plugin's settings.
    }

    private static function registerRequests(): void
    {
        parent::addRequest('adm', 'aicore', 'AicoreAdmController', 'AicoreAdm');
    }

    /**
     * The menu entry of the usage screen, for the super administrator group only (the screen checks the user again, and that the site is the
     * platform). Added once: installing, activating and updating can all call this.
     */
    private static function ensureUsageMenu(): void
    {
        $exists = sql_query("SELECT 1 FROM %adm_menu WHERE name = '_AI_USAGE' AND of_platform = 'framework'");
        if ($exists && sql_num_rows($exists) > 0) {
            return;
        }
        $acl = \FormaLms\lib\Forma::getAclManager();
        self::addMenu(
            ['name' => '_AI_USAGE', 'idParent' => 3, 'ofPlatform' => 'framework'],
            ['moduleName' => 'aicore', 'defaultName' => '_AI_USAGE', 'associatedToken' => 'view', 'mvcPath' => 'adm/aicore/usage', 'ofPlatform' => 'framework'],
            array_filter([$acl->getGroupST(ADMIN_GROUP_GODADMIN)])
        );
    }

    /**
     * Left empty on purpose where the Knowledge Assistant used to hold the value: an empty setting here falls back to the
     * Knowledge Assistant's own, so a site that already entered its key there keeps working (see Support\Settings).
     */
    private static function settingDefinitions(): array
    {
        return [
            'aicore_enabled' => ['enum', 3, 'on', 10],
            'aicore_provider' => ['string', 32, '', 20],
            'aicore_api_key' => ['password', 255, '', 30],
            'aicore_model' => ['string', 80, '', 40],
            'aicore_embedding_provider' => ['string', 32, '', 45],
            'aicore_embedding_api_key' => ['password', 255, '', 47],
            'aicore_embedding_model' => ['string', 80, '', 50],
            'aicore_embedding_dimensions' => ['int', 4, '', 60],
            'aicore_semantic_enabled' => ['enum', 3, 'on', 70],
            'aicore_semantic_floor' => ['int', 2, '', 80],
            'aicore_semantic_ceiling' => ['int', 3, '', 90],
            'aicore_semantic_max_chunks' => ['int', 6, '', 100],
            'aicore_monthly_token_limit' => ['int', 10, '0', 110],
            'aicore_azure_endpoint' => ['string', 255, '', 120],
            'aicore_azure_api_version' => ['string', 20, '', 130],
            'aicore_compatible_base_url' => ['string', 255, '', 140],
            'aicore_embedding_base_url' => ['string', 255, '', 150],
            'aicore_compatible_timeout' => ['int', 3, '120', 160],
            'aicore_allow_private_endpoints' => ['enum', 3, 'off', 170],
            'aicore_streaming' => ['enum', 3, 'on', 180],
            'aicore_unanswered_days' => ['int', 3, '0', 190],
            'aicore_image_model' => ['string', 80, '', 200],
            'aicore_image_quality' => ['string', 8, 'low', 210],
            'aicore_image_api_key' => ['password', 255, '', 220],
            'aicore_image_base_url' => ['string', 255, '', 230],
            'aicore_alert_email' => ['string', 255, '', 240],
            'aicore_price_chat' => ['string', 10, '', 250],
            'aicore_price_image' => ['string', 10, '', 260],
            'aicore_price_embedding' => ['string', 10, '', 270],
            'aicore_currency' => ['string', 4, '$', 280],
            'aicore_privacy_url' => ['string', 255, '', 290],
            'aicore_usage_keep_months' => ['int', 3, '13', 300],
        ];
    }
}

Plugin::bootstrap();
