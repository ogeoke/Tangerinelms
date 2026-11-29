<?php

// Sends learner progress waiting for Gov ECMS and re-reads open tasks in case a webhook was missed. Schedule it every 15 minutes.

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit;
}

define('CORE', true);
define('IN_TANGERINE365', true);
define('_deeppath_', '../');
require_once dirname(__DIR__) . '/base.php';
require_once _base_ . '/lib/lib.bootstrap.php';
Boot::init(BOOT_HOOKS);

require_once _lms_ . '/lib/lib.ecms_task.php';
EcmsTask::sync();
