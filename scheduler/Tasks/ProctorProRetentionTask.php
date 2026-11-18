<?php

// The scheduler runs outside the web app: boot it unless another task file already did.
if (!defined('IN_TANGERINE365')) {
    define('CORE', true);
    define('IN_TANGERINE365', true);
    define('_deeppath_', '../');
    require_once dirname(__DIR__, 2) . '/base.php';
    require_once _base_ . '/lib/lib.bootstrap.php';
    Boot::init(BOOT_HOOKS);
}

/** Deletes ProctorPro recordings, photos and violations older than the retention setting. */
class ProctorProRetentionTask extends AbstractTask
{
    protected int $intervalMinutes = 1440;

    public function getName(): string
    {
        return 'ProctorPro Retention Task';
    }

    public function run(): array
    {
        if (!PluginManager::is_plugin_active('ProctorPro')) {
            return ['success' => true, 'message' => 'ProctorPro is not active'];
        }
        require_once _plugins_ . '/ProctorPro/Features/lib/lib.proctorpro.php';
        $result = \Plugin\ProctorPro\ProctorPro::purgeExpired();
        $this->lastRunTimestamp = time();
        $this->logLastRunTimestamp();

        return $result;
    }
}
