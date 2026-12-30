<?php

namespace Plugin\AtRiskNudges;

/**
 * At-risk Nudges: once a day the learners likely to miss a course deadline are listed with a drafted reminder. Nothing is sent until an
 * administrator, or the learner's manager (Manager Tools), approves it. It needs no AI.
 */
class Plugin extends \Tangerine365Plugin
{
    public const TASK = 'At-risk Nudges Task'; // scheduler/Tasks/AtRiskNudgesTask.php

    public static function getModule()
    {
        return 'atrisknudges';
    }

    public static function bootstrap(): void
    {
        static $loaded = false;
        if ($loaded) {
            return;
        }
        $loaded = true;
        // texts, settings, AI provider, usage count and audit are those of the Knowledge AI Assistant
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

    public static function install()
    {
        self::bootstrap();
        self::addSettings();
        // no menu of its own: the screen is a tab of Admin Insights, and of Manager Tools' "My team"
        self::register();
    }

    public static function activate()
    {
        self::bootstrap();
        self::register();
    }

    public static function update($pluginName = null, $pluginVersion = null)
    {
        self::bootstrap();
        self::addSettings();
        self::register();

        return true;
    }

    public static function uninstall()
    {
        sql_query("DELETE FROM core_scheduler_tasks WHERE task_name = '" . self::TASK . "'");
    }

    private static function register(): void
    {
        parent::addRequest('alms', 'atrisknudges', 'AtrisknudgesAlmsController', 'AtrisknudgesAlms');
        parent::addRequest('lms', 'atrisknudges', 'AtrisknudgesLmsController', 'AtrisknudgesLms');
        Notice::registerAll();
        $task = sql_query("SELECT 1 FROM core_scheduler_tasks WHERE task_name = '" . self::TASK . "'");
        if ($task && !sql_fetch_row($task)) {
            sql_query("INSERT INTO core_scheduler_tasks (task_name, enabled, interval_minutes) VALUES ('" . self::TASK . "', 1, 1440)");
        }
    }

    private static function addSettings(): void
    {
        // they are edited on the Knowledge AI Assistant's own settings screen (SettingsSchema)
        foreach (Support\Settings::DEFINITIONS as $name => $d) {
            parent::addSetting('knowledgeassistant_atrisk_' . $name, $d[0], $d[1], $d[2], $d[3]);
        }
    }
}

Plugin::bootstrap();
