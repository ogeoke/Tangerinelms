<?php

namespace Plugin\CourseAssistant;

class Plugin extends \FormaPlugin
{
    public static function getModule()
    {
        return 'courseassistant';
    }

    public static function bootstrap(): void
    {
        static $loaded = false;
        if ($loaded) {
            return;
        }
        $loaded = true;
        // the course help uses the AI provider, key, embeddings and file reader of the Knowledge AI Assistant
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
        // The Plugin Manager runs db/<driver>/uninstall.sql first, then removes the plugin's settings and routes.
    }

    private static function registerRequests(): void
    {
        parent::addRequest('lms', 'courseassistant', 'CourseassistantLmsController', 'CourseassistantLms');
    }

    private static function settingDefinitions(): array
    {
        return [
            'courseassistant_enabled' => ['enum', 3, 'on', 10],
            'courseassistant_max_context_chars' => ['int', 5, '12000', 20],
            'courseassistant_quiz_questions' => ['int', 2, '5', 30],
            'courseassistant_test_pause_hours' => ['int', 2, '4', 40],
            'courseassistant_per_minute' => ['int', 2, '5', 50],
            'courseassistant_per_hour' => ['int', 3, '30', 60],
            'courseassistant_per_day' => ['int', 4, '100', 70],
            'courseassistant_memory_days' => ['int', 3, '30', 80],
            'courseassistant_max_conversations' => ['int', 2, '10', 85],
            'courseassistant_daily_tokens' => ['int', 7, '60000', 90],
        ];
    }
}

Plugin::bootstrap();
