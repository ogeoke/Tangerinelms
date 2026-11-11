<?php

namespace Plugin\Ebooks;

/**
 * Ebooks: a library of books (PDF and EPUB) for every learner of the company, read in the browser on any device, with where you stopped, favourites, and
 * books assigned as required reading (a due date and progress). Administrators upload and organise the books and see who reads what.
 *
 * Every learner of the company sees every published book; the assignment adds "required" and a due date for the people chosen with the people selector.
 * Every company sees only its own books (the tenant of the signed-in person, in every query).
 */
class Plugin extends \Tangerine365Plugin
{
    /** Administrator Profile permissions of the admin screens, enforced by EbooksAdmController. */
    public const ADMIN_PERMISSIONS = ['view', 'manage'];

    public static function getModule()
    {
        return 'ebooks';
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

    /** True when the plugin is active and the library is switched on for this site. */
    public static function isAvailable(): bool
    {
        self::bootstrap();

        return \PluginManager::is_plugin_active(self::getName()) && Support\Settings::enabled();
    }

    public static function install()
    {
        self::bootstrap();
        foreach (self::settingDefinitions() as $name => $definition) {
            parent::addSetting($name, $definition[0], $definition[1], $definition[2], $definition[3]);
        }
        self::registerRequests();
        self::registerMenus();
        parent::registerAdminPermissions('/framework/admin/ebooks/', self::ADMIN_PERMISSIONS);
    }

    public static function activate()
    {
        self::bootstrap();
        self::registerRequests();
        parent::registerAdminPermissions('/framework/admin/ebooks/', self::ADMIN_PERMISSIONS);
    }

    public static function update($pluginName = null, $pluginVersion = null)
    {
        self::bootstrap();
        foreach (self::settingDefinitions() as $name => $definition) {
            parent::addSetting($name, $definition[0], $definition[1], $definition[2], $definition[3]);
        }
        self::registerRequests();
        parent::registerAdminPermissions('/framework/admin/ebooks/', self::ADMIN_PERMISSIONS);

        return true;
    }

    public static function deactivate()
    {
        // the data and the files stay; only the plugin's pages stop being served
    }

    public static function uninstall()
    {
        // The Plugin Manager runs db/<driver>/uninstall.sql first, then removes the plugin's settings, routes, translations and menus.
        // The files of the books are left in the files folder (ebooks/); an administrator of the server may remove them.
    }

    private static function registerRequests(): void
    {
        parent::addRequest('adm', 'ebooks', 'EbooksAdmController', 'EbooksAdm');
        parent::addRequest('lms', 'ebooks', 'EbooksLmsController', 'EbooksLms');
    }

    private static function registerMenus(): void
    {
        $acl = \Tangerine365\lib\Tangerine365::getAclManager();
        // the books, under Contents; the administrator profiles decide who sees it (permissions view, manage)
        self::addMenu(
            ['name' => '_EBOOKS', 'image' => '<i data-lucide="book-open"></i>', 'sequence' => 7, 'idParent' => 3, 'ofPlatform' => 'framework'],
            ['moduleName' => 'ebooks', 'defaultName' => '_EBOOKS', 'associatedToken' => 'view', 'mvcPath' => 'adm/ebooks/show', 'ofPlatform' => 'framework'],
            array_filter([$acl->getGroupST(ADMIN_GROUP_GODADMIN)])
        );
        // the library, in the learner area, for every kind of user (also companies of a multi-company site)
        self::addGlobalMenu(
            ['name' => '_EBOOKS', 'image' => '<i data-lucide="book-open"></i>', 'sequence' => 5, 'idParent' => null, 'ofPlatform' => 'lms'],
            ['moduleName' => 'ebooks', 'defaultName' => '_EBOOKS', 'associatedToken' => 'view', 'mvcPath' => 'lms/ebooks/show', 'ofPlatform' => 'lms']
        );
    }

    /** name => [type, length, default, sequence] */
    private static function settingDefinitions(): array
    {
        return [
            // the library is on as soon as the plugin is activated; a site can switch it off here
            'ebooks_enabled' => ['enum', 3, 'on', 10],
            // the biggest file an administrator may upload, in megabytes
            'ebooks_max_mb' => ['int', 3, '100', 20],
            // the space the books of a company may use altogether, in megabytes (0 = no limit)
            'ebooks_storage_mb' => ['int', 6, '0', 30],
            // a learner's name written faintly over the pages of a book that has the watermark on
            'ebooks_watermark' => ['enum', 3, 'on', 40],
        ];
    }
}

Plugin::bootstrap();
