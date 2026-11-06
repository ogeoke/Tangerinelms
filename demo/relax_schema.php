<?php
// The tables of this demo come from the entity classes, which mark many columns "must not be empty" that the real LMS database allows to be empty. This lets
// them be empty, so the LMS can write its own records. MySQL only. Run once after the tables exist.
define('CORE', true); define('IN_TANGERINE365', true); define('_deeppath_', '../');
chdir(dirname(__DIR__));
require_once dirname(__DIR__) . '/base.php';
require_once _base_ . '/lib/lib.bootstrap.php';
Boot::init(BOOT_HOOKS);
$db = \Tangerine365\db\DbConn::getInstance();
$rows = $db->query("SELECT TABLE_NAME t, COLUMN_NAME c, COLUMN_TYPE ty FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND IS_NULLABLE = 'NO' AND COLUMN_DEFAULT IS NULL AND COLUMN_KEY = '' AND EXTRA NOT LIKE '%auto_increment%' AND EXTRA NOT LIKE '%GENERATED%'");
$n = 0;
while ($rows && ($r = $db->fetch_assoc($rows))) {
    try { $db->query('ALTER TABLE `' . $r['t'] . '` MODIFY `' . $r['c'] . '` ' . $r['ty'] . ' NULL'); $n++; } catch (Throwable $e) { }
}
echo "relaxed $n columns\n";
