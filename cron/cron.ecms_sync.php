<?php

// Sends learner progress waiting for Gov ECMS and re-reads open tasks in case a webhook was missed. Schedule it every 15 minutes.

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit;
}

// the Scheduler (ECMS Sync Task) runs it in its own process, already booted
if (!defined('IN_TANGERINE365')) {
    define('CORE', true);
    define('IN_TANGERINE365', true);
    define('_deeppath_', '../');
    require_once dirname(__DIR__) . '/base.php';
    require_once _base_ . '/lib/lib.bootstrap.php';
    Boot::init(BOOT_HOOKS);
}

require_once _lms_ . '/lib/lib.ecms_task.php';
if (get_included_files()[0] === __FILE__) { // run directly, not loaded by the scheduler
    EcmsTask::sync();
}
