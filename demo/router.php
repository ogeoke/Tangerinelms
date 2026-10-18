<?php
$p = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$root = $_SERVER['DOCUMENT_ROOT'];
$f = $root . $p;
if ($p !== '/' && is_file($f) && !preg_match('/\.php$/', $p)) { return false; }
if (is_dir($f) && is_file(rtrim($f, '/') . '/index.php') && $p !== '/') { $p = rtrim($p, '/') . '/index.php'; $f = $root . $p; }
if (preg_match('/\.php$/', $p) && is_file($f)) { $_SERVER['SCRIPT_NAME'] = $p; $_SERVER['SCRIPT_FILENAME'] = $f; chdir(dirname($f)); require $f; return true; }
$_SERVER['SCRIPT_NAME'] = '/index.php'; chdir($root); require $root . '/index.php';
