<?php

/*
 * Plugin-local autoloader: Plugin\Gamification\<Path>\<Class> is loaded from
 * src/<Path>/<Class>.php. The root composer autoloader does not cover plugin
 * folders, so plugins register their own (see Docs/gamification-plan.md §2).
 */
spl_autoload_register(static function (string $class): void {
    $prefix = 'Plugin\\Gamification\\';
    if (strncmp($class, $prefix, strlen($prefix)) !== 0) {
        return;
    }
    $relative = substr($class, strlen($prefix));
    if ($relative === '' || strpos($relative, '..') !== false) {
        return;
    }
    $file = __DIR__ . '/' . str_replace('\\', '/', $relative) . '.php';
    if (is_file($file)) {
        require_once $file;
    }
});
