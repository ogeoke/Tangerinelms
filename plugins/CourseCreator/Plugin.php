<?php

namespace Plugin\CourseCreator;

class Plugin extends \Tangerine365Plugin
{
    public static function getModule()
    {
        return 'coursecreator';
    }

    public static function bootstrap(): void
    {
        static $loaded = false;
        if ($loaded) {
            return;
        }
        $loaded = true;
        // the drafting uses the AI provider, key, usage count and file reader of the Knowledge AI Assistant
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
        // no menu entry is shown: the AI help is offered in the course's content and on the course list (Event.php). The entry stays (hidden) because it carries the permission.
        $menu = ['name' => '_COURSE_CREATOR', 'idParent' => '2', 'ofPlatform' => 'alms', 'isActive' => false];
        $menuUnder = ['moduleName' => 'coursecreator', 'defaultName' => '_COURSE_CREATOR', 'associatedToken' => 'view', 'mvcPath' => 'alms/coursecreator/show', 'ofPlatform' => 'alms'];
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
        // from version 2 the AI help is in the course itself: hide the old menu entry (its permission stays)
        sql_query("UPDATE %adm_menu SET is_active = 'false' WHERE name = '_COURSE_CREATOR' AND of_platform = 'alms'");
        self::registerRequests();

        return true;
    }

    public static function uninstall()
    {
        // The Plugin Manager runs db/<driver>/uninstall.sql first, then removes the plugin's settings and routes.
    }

    private static function registerRequests(): void
    {
        parent::addRequest('alms', 'coursecreator', 'CoursecreatorAlmsController', 'CoursecreatorAlms');
        // the SCORM converter of the Course Creator (files -> a SCORM package, added to a course)
        parent::addRequest('alms', 'scormconverter', 'ScormconverterAlmsController', 'ScormconverterAlms');
    }

    private static function settingDefinitions(): array
    {
        return [
            'coursecreator_enabled' => ['enum', 3, 'on', 10],
            'coursecreator_max_material_chars' => ['int', 5, '12000', 20],
            'coursecreator_max_questions' => ['int', 2, '15', 30],
            'coursecreator_hourly_limit' => ['int', 3, '30', 40],
            'coursecreator_images' => ['enum', 3, 'on', 50],
            'coursecreator_hourly_image_limit' => ['int', 3, '20', 60],
            'coursecreator_max_images' => ['int', 2, '10', 70],
            'coursecreator_draft_days' => ['int', 3, '180', 80],
            'coursecreator_max_files' => ['int', 2, '5', 90],
            'coursecreator_max_file_mb' => ['int', 2, '10', 100],
            // the lesson editor: the largest video an author may upload (the server's own upload limit may be lower)
            'coursecreator_max_video_mb' => ['int', 3, '100', 110],
            // the SCORM converter
            'coursecreator_scorm_enabled' => ['enum', 3, 'on', 200],
            'coursecreator_scorm_max_upload_mb' => ['int', 5, '500', 210],
            'coursecreator_scorm_version' => ['string', 8, '1.2', 220],
            'coursecreator_scorm_media_percent' => ['int', 3, '90', 230],
            'coursecreator_scorm_pdf_mode' => ['string', 8, 'auto', 240],
            'coursecreator_scorm_pdf_confirm_seconds' => ['int', 3, '20', 250],
            'coursecreator_scorm_max_pdf_pages' => ['int', 4, '200', 260],
            'coursecreator_scorm_retention_hours' => ['int', 3, '24', 270],
            'coursecreator_scorm_ffmpeg_path' => ['string', 255, 'ffmpeg', 280],
            'coursecreator_scorm_pdftoppm_path' => ['string', 255, 'pdftoppm', 290],
        ];
    }
}

Plugin::bootstrap();
