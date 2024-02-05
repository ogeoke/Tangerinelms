<?php
const IN_FORMA = true;
const _deeppath_ = '../';
require __DIR__ . '/../base.php';

defined('IN_FORMA') or exit('Direct access is forbidden.');

use Auth\Library\MigrationHandler;

require _base_ . '/vendor/autoload.php';
require _base_ . '/lib/Database/FormaMigrator.php';
require_once './services/HttpService.php';
require_once './lib/MigrationHandler.php';
require_once './controllers/RegisterController.php';

// initialize
require _base_ . '/lib/lib.bootstrap.php';
require_once _base_ . '/lib/lib.template.php';
Boot::init(BOOT_DATETIME);



//MIGRATION HANDLER
$params =['debug'=>false];
// Usage example:
$params = ['debug' => false];
$migrationHandler = new MigrationHandler();
$responseMigration = $migrationHandler->migrate($params['debug']);


?>