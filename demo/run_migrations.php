<?php
// Runs the SQL of the LMS's own migrations (Migrations/Version*.php) on the demo database, one statement at a time, and keeps going when a statement
// says something already exists (the tables here come from the entity classes, which already hold some of those changes).
define('CORE', true);
define('IN_FORMA', true);
define('_deeppath_', '../');
chdir(dirname(__DIR__));
require_once dirname(__DIR__) . '/base.php';
require_once _base_ . '/lib/lib.bootstrap.php';
Boot::init(BOOT_HOOKS);
$files = glob(_base_ . '/Migrations/Version*.php');
sort($files);
$ok = 0; $skipped = 0; $failed = [];
foreach ($files as $file) {
    require_once $file;
    $class = 'Formalms\\Migrations\\' . basename($file, '.php');
    if (!class_exists($class)) { continue; }
    $m = (new ReflectionClass($class))->newInstanceWithoutConstructor();
    try {
        $m->up(new Doctrine\DBAL\Schema\Schema());
        $p = new ReflectionProperty(Doctrine\Migrations\AbstractMigration::class, 'plannedSql');
        $p->setAccessible(true);
        foreach ($p->getValue($m) as $q) {
            $sql = is_object($q) && method_exists($q, 'getStatement') ? $q->getStatement() : (string)$q;
            if ($sql === '') { continue; }
            try { \FormaLms\db\DbConn::getInstance()->query($sql) ? $ok++ : $skipped++; } catch (Throwable $e) { $skipped++; $failed[] = basename($file) . ': ' . substr($e->getMessage(), 0, 100); }
        }
    } catch (Throwable $e) { $failed[] = basename($file) . ' (up): ' . substr($e->getMessage(), 0, 120); }
}
echo "migrations: $ok statements ok, $skipped skipped\n" . implode("\n", array_slice($failed, 0, 25)) . "\n";
