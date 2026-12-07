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

/**
 * Hourly: deletes the tenants' copies of a default course whose removal notice has run out (the base Super Administrator
 * chose "remove after a notice" when taking the course off the default list or deleting it). See lib.tenantcourseremoval.php.
 */
class TenantCourseRemovalTask extends AbstractTask
{
    protected int $intervalMinutes = 60;

    public function getName(): string
    {
        return 'Tenant Course Removal Task';
    }

    public function run(): array
    {
        $response = ['success' => true, 'message' => ''];
        try {
            require_once dirname(__DIR__, 2) . '/appLms/lib/lib.tenantcourseremoval.php';
            $response['message'] = 'Tenant course copies removed: ' . \TenantCourseRemoval::runDue();
        } catch (\Throwable $e) {
            $response['success'] = false;
            $response['message'] = 'Removal failed: ' . $e->getMessage();
        }

        $this->lastRunTimestamp = time();
        $this->logLastRunTimestamp();

        return $response;
    }
}
