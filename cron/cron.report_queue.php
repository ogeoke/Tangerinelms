<?php

use Tangerine365\lib\Domain\DomainHandler;

const CORE = true;
const IN_TANGERINE365 = true;
const _deeppath_ = '../';
require dirname(__DIR__,1) . '/base.php';

// initialize
require _base_ . '/lib/lib.bootstrap.php';
Boot::init(BOOT_HOOKS);


require_once _adm_ . '/lib/lib.permission.php';
require_once _base_ . '/lib/lib.pagewriter.php';

$roleid = '/admin/view';
$GLOBALS['user_roles'][$roleid] = true;
$roleid = '/admin/view_all';
$GLOBALS['user_roles'][$roleid] = true;
Lang::set('english');

$base_url = preg_replace('/\/cron\//', '', getCurrentDomain(null, true));
$_SESSION['iscron'] = true;

require_once _lms_ . '/lib/lib.reportqueue.php';
