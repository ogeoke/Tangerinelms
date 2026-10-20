<?php

namespace Plugin\KnowledgeRepository;

class Plugin extends \FormaPlugin
{
    /** Administrator Profile permissions, all enforced by KnowledgerepoAdmController. */
    public const ADMIN_PERMISSIONS = ['view', 'add', 'mod', 'del', 'publish', 'manage_categories', 'manage_tags'];

    public static function getModule()
    {
        return 'knowledgerepo';
    }

    public static function bootstrap(): void
    {
        static $loaded = false;
        if ($loaded) return;
        $loaded = true;
        spl_autoload_register(static function (string $class): void {
            $prefix = __NAMESPACE__ . '\\';
            if (strpos($class, $prefix) !== 0) return;
            $file = __DIR__ . '/src/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
            if (is_file($file)) require_once $file;
        });
    }

    public static function isAvailable(): bool
    {
        self::bootstrap();
        return \PluginManager::is_plugin_active(self::getName());
    }

    public static function assetUrl(string $file): string
    {
        return \FormaLms\lib\Get::rel_path('base') . '/plugins/KnowledgeRepository/assets/' . ltrim($file, '/');
    }

    public static function adminView(string $file): string
    {
        return __DIR__ . '/Features/appCore/views/' . ltrim($file, '/');
    }

    public static function createLmsModel()
    {
        require_once __DIR__ . '/Features/appLms/models/KnowledgerepoLms.php';
        return new \KnowledgerepoLms();
    }

    public static function install()
    {
        self::bootstrap();
        self::registerRequests();
        self::registerRolesAndMenus();
        parent::addSetting('knrepo_enforce_expiry', 'enum', 3, 'on', 30);
        KnowledgeAttachmentManager::protectStorage();
        return true;
    }

    public static function activate()
    {
        self::bootstrap();
        self::registerRequests();
        self::adoptLegacyMenus();
        parent::registerAdminPermissions('/framework/admin/knowledgerepo/', self::ADMIN_PERMISSIONS);
        return true;
    }

    public static function update($pluginName = null, $pluginVersion = null)
    {
        $installed = self::install();
        self::assignTenantOwnership();

        return $installed;
    }

    /**
     * Give pre-1.2.0 knowledge an owner where the data proves it (see KnowledgeTenantMigration). Never blocks the
     * update: the outcome, including ambiguous items left with the platform, is written to the PHP error log
     * and can be reviewed and completed with tools/tenant_ownership.php.
     */
    private static function assignTenantOwnership(): void
    {
        try {
            $report = KnowledgeTenantMigration::run(true);
            $summary = [
                'skipped' => $report['skipped'],
                'items_assigned' => count($report['items_assigned']),
                'items_ambiguous' => array_column($report['items_ambiguous'], 'id'),
                'items_left_with_platform' => count($report['items_platform']),
                'categories_assigned' => count($report['categories_assigned']),
                'categories_made_global' => array_column($report['categories_global'], 'id'),
                'tags_assigned' => count($report['tags_assigned']),
                'views_assigned' => $report['views_assigned'],
                'cross_owner_links_hidden' => $report['cross_owner_links'],
            ];
            error_log('Knowledge Repository tenant ownership migration: ' . json_encode($summary));
        } catch (\Throwable $e) {
            error_log('Knowledge Repository tenant ownership migration failed: ' . $e->getMessage());
        }
    }

    public static function deactivate()
    {
        return true;
    }

    public static function uninstall()
    {
        // Plugin Manager runs the driver-specific uninstall script before this
        // method and removes requests, menus and roles. Uploaded files are left
        // on disk so administrators can archive or remove them separately.
        return true;
    }

    private static function registerRequests(): void
    {
        parent::addRequest('adm', 'knowledgerepo', 'KnowledgerepoAdmController', 'KnowledgerepoAdm');
        parent::addRequest('lms', 'knowledgerepo', 'KnowledgerepoLmsController', 'KnowledgerepoLms');
    }

    private static function registerRolesAndMenus(): void
    {
        self::adoptLegacyMenus();
        $acl = \FormaLms\lib\Forma::getAclManager();
        $godAdmin = $acl->getGroupST(ADMIN_GROUP_GODADMIN);
        $users = array_filter([$acl->getGroupST('/framework/level/godadmin'), $acl->getGroupST('/framework/level/admin'), $acl->getGroupST('/framework/level/user')]);
        $lmsRole = self::ensureRole($acl, '/lms/course/public/knowledgerepo/view');
        foreach ($users as $group) $acl->addToRole($lmsRole, $group);
        self::grantOrgChartAudience($acl, $lmsRole);

        $adminMenu = \CoreMenu::getByMVC('adm/knowledgerepo/show');
        if (empty($adminMenu->idMenu)) {
            self::addMenu(['name' => '_KNOWLEDGE_REPO', 'image' => '<i data-lucide="database"></i>', 'sequence' => 6, 'idParent' => 3, 'ofPlatform' => 'framework'], ['moduleName' => 'knowledgerepo', 'defaultName' => '_KNOWLEDGE_REPO', 'associatedToken' => 'view', 'mvcPath' => 'adm/knowledgerepo/show', 'ofPlatform' => 'framework', 'sequence' => 6], array_filter([$godAdmin]));
        }
        $lmsMenu = \CoreMenu::getByMVC('lms/knowledgerepo/show');
        if (empty($lmsMenu->idMenu)) {
            self::addMenu(['name' => '_KNOWLEDGE_REPO', 'image' => '<i data-lucide="database"></i>', 'sequence' => 4, 'idParent' => null, 'ofPlatform' => 'lms'], ['moduleName' => 'knowledgerepo', 'defaultName' => '_KNOWLEDGE_REPO', 'associatedToken' => 'view', 'mvcPath' => 'lms/knowledgerepo/show', 'ofPlatform' => 'lms', 'sequence' => 4], $users);
        }
        self::adoptLegacyMenus();
        // Admin access is granted per Administrator Profile, after the menu exists.
        parent::registerAdminPermissions('/framework/admin/knowledgerepo/', self::ADMIN_PERMISSIONS);
    }

    /**
     * Users placed in an organization node (every tenant and 1Gov user) are matched against the menu role by
     * org chart group, not by level group (CoreMenu::userHasMenuAccess), so the role must also include the root
     * org chart, which covers every node. Without it the user menu entry is hidden for them.
     */
    public static function grantOrgChartAudience($acl, int $roleId): void
    {
        foreach (['/oc_0', '/ocd_0'] as $path) {
            $group = $acl->getGroupST($path);
            if ($group) {
                $acl->addToRole($roleId, $group);
            }
        }
    }

    private static function adoptLegacyMenus(): void
    {
        $id = self::getID();
        sql_query("UPDATE %adm_menu SET idPlugin = " . $id . " WHERE idMenu IN (SELECT idMenu FROM %adm_menu_under WHERE mvc_path IN ('adm/knowledgerepo/show','lms/knowledgerepo/show'))");
    }

    private static function ensureRole($acl, string $path): int
    {
        $role = $acl->getRole(false, $path);
        return $role === false ? (int)$acl->registerRole($path, '', self::getID()) : (int)$role[ACL_INFO_IDST];
    }
}

Plugin::bootstrap();
