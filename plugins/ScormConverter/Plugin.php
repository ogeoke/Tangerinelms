<?php

namespace Plugin\ScormConverter;

/**
 * SCORM Converter: turns video, audio, PDF, Word, PowerPoint, pictures and text files into SCORM packages that track completion,
 * for upload to a course as a SCORM learning object. No AI, and no dependency on any other plugin.
 */
class Plugin extends \FormaPlugin
{
    public static function getModule()
    {
        return 'scormconverter';
    }

    public static function bootstrap(): void
    {
        static $loaded = false;
        if ($loaded) {
            return;
        }
        $loaded = true;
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
        $acl = \FormaLms\lib\Forma::getAclManager();
        $admins = [$acl->getGroupST(ADMIN_GROUP_ADMIN), $acl->getGroupST(ADMIN_GROUP_GODADMIN)];
        $menu = ['name' => '_SCORM_CONVERTER', 'idParent' => '2', 'ofPlatform' => 'alms'];
        $menuUnder = ['moduleName' => 'scormconverter', 'defaultName' => '_SCORM_CONVERTER', 'associatedToken' => 'view', 'mvcPath' => 'alms/scormconverter/show', 'ofPlatform' => 'alms'];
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
        // The Plugin Manager removes the plugin's settings and routes. Converted packages are temporary files and expire by themselves.
    }

    private static function registerRequests(): void
    {
        parent::addRequest('alms', 'scormconverter', 'ScormconverterAlmsController', 'ScormconverterAlms');
    }

    private static function settingDefinitions(): array
    {
        return [
            'scormconverter_enabled' => ['enum', 3, 'on', 10],
            'scormconverter_max_upload_mb' => ['int', 5, '500', 20],
            'scormconverter_scorm_version' => ['string', 8, '1.2', 30],
            'scormconverter_media_percent' => ['int', 3, '90', 40],
            'scormconverter_pdf_mode' => ['string', 8, 'auto', 50],
            'scormconverter_pdf_confirm_seconds' => ['int', 3, '20', 60],
            'scormconverter_max_pdf_pages' => ['int', 4, '200', 70],
            'scormconverter_retention_hours' => ['int', 3, '24', 80],
            'scormconverter_ffmpeg_path' => ['string', 255, 'ffmpeg', 90],
            'scormconverter_pdftoppm_path' => ['string', 255, 'pdftoppm', 100],
        ];
    }
}

Plugin::bootstrap();
