<?php
// The real AI usage controller behind php -S, with the harness's database. Cookies: level=god|admin, tenant=N (none = the platform).
// The page frame of the LMS is not here: render() puts the real view on the page as it is.
require __DIR__ . '/harness.php';
require_once _plugins_ . '/AiCore/Plugin.php';
require_once _plugins_ . '/AiCore/Features/appCore/controllers/AicoreAdmController.php';

class TestAicoreAdm extends AicoreAdmController
{
    public function render($view, $vars = false, $return = false, $morePaths = [])
    {
        extract($vars);
        echo '<!doctype html><meta charset="utf-8"><body>';
        include _plugins_ . '/AiCore/Features/appCore/views/aicore/' . $view . '.php';
    }
}
$GLOBALS['framework'] = ['visuItem' => 25];
$tenant = isset($_COOKIE['tenant']) && (int)$_COOKIE['tenant'] > 0 ? (int)$_COOKIE['tenant'] : null;
set_tenant($tenant);
set_user((int)getenv('TEST_USER'), ($_COOKIE['level'] ?? 'god') === 'god' ? ADMIN_GROUP_GODADMIN : ADMIN_GROUP_ADMIN);
$_SESSION['aicore_usage_token'] = 'tok';
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$c = (new ReflectionClass('TestAicoreAdm'))->newInstanceWithoutConstructor();
$c->init();
if ($path === '/savelimit') { $c->savelimit(); return; }
if ($path === '/savekeep') { $c->savekeep(); return; }
foreach (['savetenantlimit', 'savedefaulttenantlimit', 'savecost'] as $action) { if ($path === '/' . $action) { $c->$action(); return; } }
$c->usage();
