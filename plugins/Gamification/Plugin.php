<?php

namespace Plugin\Gamification;

defined('IN_TANGERINE365') or exit('Direct access is forbidden.');

require_once dirname(__FILE__) . '/src/bootstrap.php';
require_once dirname(__FILE__) . '/src/Support/GamificationMockData.php';
require_once dirname(__FILE__) . '/src/Support/gamification-view-helpers.php';
require_once dirname(__FILE__) . '/src/Support/GamificationReports.php';
require_once dirname(__FILE__) . '/src/Support/GamificationReportExporter.php';

class Plugin extends \Tangerine365Plugin
{
    public static function getModule()
    {
        return 'gamification';
    }

    /**
     * The Plugin Manager imports db/<driver>/install.sql first (it executes
     * nothing, see that file), then calls this. The schema is applied here by
     * SchemaInstaller, which refuses an incompatible pre-existing schema
     * before running anything, stops at the first failing statement and
     * verifies the result. Returning false makes the Plugin Manager report
     * the installation as failed; routes, menus and roles are only
     * registered after the schema is in place.
     */
    public static function install()
    {
        // Default configuration (DefaultDataSeeder): a FIRST installation is
        // decided before the schema runs. Kept tables (reinstall) are only
        // initialised when they hold no catalogue or reward data
        // (DefaultsBootstrap::onExistingInstallation).
        try {
            $first = \Plugin\Gamification\Install\SchemaInstaller::forLms()->isFirstInstallation();
        } catch (\Throwable $e) {
            $first = false;
            error_log('[Gamification] install: could not tell whether this is a first installation, so no default configuration is created: ' . $e->getMessage());
        }
        if (!self::applySchema('install')) {
            return false;
        }
        self::defaults(static function (\Plugin\Gamification\Infrastructure\Db $enterprise) use ($first): array {
            return $first
                ? \Plugin\Gamification\Install\DefaultsBootstrap::onFirstInstallation($enterprise)
                : \Plugin\Gamification\Install\DefaultsBootstrap::onExistingInstallation($enterprise); // pending marker, or tables kept from an earlier install that hold no catalogue
        });
        // Settings live in the tenant-aware learning_gamification_settings
        // table (M3; defaults in Settings\SettingsSchema). The six
        // core_setting rows earlier versions registered here are no longer
        // created: a second, install-wide copy would drift from the tenant
        // values and show up in core configuration without any effect.
        // Existing rows are left untouched and read once per tenant by the
        // legacy migration (Settings\LegacySettingsSource).
        self::registerRequests();
        self::registerMenusAndRoles();
        return true;
    }

    /** Plugin Manager "update": the same idempotent schema run (upgrades earlier versions in place). */
    public static function update()
    {
        if (!self::applySchema('update')) {
            return false;
        }
        self::ensureLearnerMenu(); // fixes the menu role of installs made before it was visible to tenant users
        return true;
    }

    /**
     * Refuses (with the reason) when the schema is not installed - e.g. an
     * install that failed: the Plugin Manager keeps its core_plugin row and
     * would otherwise let the plugin be activated on a missing schema.
     */
    public static function activate()
    {
        try {
            $problems = \Plugin\Gamification\Install\SchemaInstaller::forLms()->verify();
        } catch (\Throwable $e) {
            $problems = ['The Gamification schema could not be checked: ' . $e->getMessage()];
        }
        if ($problems === []) {
            try {
                \Plugin\Gamification\Install\SchemaInstaller::forLms()->recordVerified();
            } catch (\Throwable $e) {
                $problems = ['The verified schema version could not be recorded: ' . $e->getMessage()];
            }
        }
        if ($problems !== []) {
            \Tangerine365\lib\Tangerine365::addError('Gamification cannot be activated: its database schema is not installed or incomplete. Uninstall the plugin and install it again (see Docs/gamification-plan.md, "Installation, upgrade and recovery").');
            foreach (array_slice($problems, 0, 10) as $problem) {
                error_log('[Gamification] activate: ' . $problem);
            }
            return false;
        }
        self::registerRequests();
        // Completes a pending default configuration, or creates it for kept tables that hold no catalogue.
        self::defaults(static fn(\Plugin\Gamification\Infrastructure\Db $enterprise): array => \Plugin\Gamification\Install\DefaultsBootstrap::onExistingInstallation($enterprise));
        return true;
    }

    public static function deactivate()
    {
        // Nothing to tear down, and no data is touched: the
        // learning_gamification_* tables are kept while inactive.
    }

    public static function uninstall()
    {
        // Plugin Manager removes plugin-owned settings, routes, translations
        // and menus after this method runs. Gamification data is preserved
        // by design (db/*/uninstall.sql executes nothing): learner XP
        // history, the ledger, badges, achievements, rules and settings stay
        // in the learning_gamification_* tables, and a reinstall picks them
        // up again. Purging that data is a separate, explicit operation.
    }

    private static function applySchema(string $step): bool
    {
        $report = \Plugin\Gamification\Install\SchemaInstaller::forLms()->install();
        if ($report->ok) {
            return true;
        }
        foreach ($report->messages() as $message) {
            \Tangerine365\lib\Tangerine365::addError($message);
            error_log('[Gamification] ' . $step . ': ' . $message);
        }
        return false;
    }

    /**
     * Runs a default-configuration step for the Enterprise scope. It never
     * fails the installation: a verified schema is a successful install, and
     * a pending marker is retried by activate() and the event worker.
     */
    private static function defaults(callable $step): void
    {
        try {
            $result = $step(\Plugin\Gamification\Infrastructure\Db::system());
        } catch (\Throwable $e) {
            $result = ['state' => 'error', 'error' => get_class($e) . ': ' . $e->getMessage()];
        }
        if (in_array($result['state'], ['retry', 'failed_now', 'error'], true)) {
            \Tangerine365\lib\Tangerine365::addError('Gamification is installed, but its default configuration could not be created yet: ' . ($result['error'] ?? 'see the server error log') . '. The event worker retries it automatically.');
            error_log('[Gamification] default configuration: ' . json_encode($result));
        }
    }

    private static function registerRequests(): void
    {
        parent::addRequest('adm', 'gamification', 'GamificationAdmController', 'GamificationAdm');
        parent::addRequest('lms', 'gamification', 'GamificationLmsController', 'GamificationLms');
    }

    private static function registerMenusAndRoles(): void
    {
        $acl = \Tangerine365\lib\Tangerine365::getAclManager();
        $godAdmin = $acl->getGroupST(ADMIN_GROUP_GODADMIN);
        $admin = $acl->getGroupST(ADMIN_GROUP_ADMIN);

        foreach (['view', 'manage'] as $permission) {
            $roleId = self::addRole('/framework/admin/gamification/' . $permission);
            if ($godAdmin) {
                $acl->addToRole($roleId, $godAdmin);
            }
            if ($admin) {
                $acl->addToRole($roleId, $admin);
            }
        }

        $admins = array_filter([$admin, $godAdmin]);

        // Admin area, mirrors the KnowledgeAssistant/KnowledgeRepository
        // convention of a top-level 'framework' menu entry under parent 3.
        self::addMenu(
            ['name' => '_LMS_GAMIFICATION', 'idParent' => 3, 'ofPlatform' => 'framework', 'image' => '<i data-lucide="trophy"></i>'],
            ['moduleName' => 'gamification', 'defaultName' => '_LMS_GAMIFICATION', 'associatedToken' => 'view', 'mvcPath' => 'adm/gamification/overview', 'ofPlatform' => 'framework'],
            $admins
        );

        self::ensureLearnerMenu();
    }

    /**
     * Learner area, top-level LMS menu entry. Tenant and 1Gov users sit in an org chart node, so level groups
     * don't reach them (CoreMenu::userHasMenuAccess); addGlobalMenu grants the role to /oc_0. Idempotent.
     */
    private static function ensureLearnerMenu(): void
    {
        self::addGlobalMenu(
            ['name' => '_LMS_GAMIFICATION', 'idParent' => null, 'ofPlatform' => 'lms', 'image' => '<i data-lucide="trophy"></i>'],
            ['moduleName' => 'gamification', 'defaultName' => '_LMS_GAMIFICATION', 'associatedToken' => 'view', 'mvcPath' => 'lms/gamification/hub', 'ofPlatform' => 'lms']
        );
    }
}
