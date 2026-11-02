<?php

/*
 * Content Marketplace: loads the classes of the free course library (namespace Plugin\Marketplace\..., folder src/).
 */

defined('IN_FORMA') or exit('Direct access is forbidden.');

if (!defined('MARKETPLACE_AUTOLOAD')) {
    define('MARKETPLACE_AUTOLOAD', true);
    spl_autoload_register(static function (string $class): void {
        $prefix = 'Plugin\\Marketplace\\';
        if (strpos($class, $prefix) !== 0) {
            return;
        }
        $file = dirname(__DIR__) . '/src/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
        if (is_file($file)) {
            require_once $file;
        }
    });
}
