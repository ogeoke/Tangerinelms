<?php
// The real AI usage controller behind php -S, with the harness's database. Cookies: level=god|admin, tenant=N (none = the platform).
// The page frame of the LMS is not here: render() puts the real view on the page as it is.
require __DIR__ . '/harness.php';
require_once __DIR__ . '/view_stubs.php';
defined('_deeppath_') or define('_deeppath_', '../');   // the real front controller defines it; the screen's init() builds a stylesheet address from it
require_once _plugins_ . '/KnowledgeAssistant/Plugin.php';
require_once _plugins_ . '/KnowledgeAssistant/Features/appCore/controllers/KnowledgeusageAdmController.php';

class TestAicoreAdm extends KnowledgeusageAdmController
{
    public function render($view, $vars = false, $return = false, $morePaths = [])
    {
        extract($vars);
        echo '<!doctype html><meta charset="utf-8"><body>';
        include _plugins_ . '/KnowledgeAssistant/Features/appCore/views/knowledgeusage/' . $view . '.php';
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
foreach (['savetenantlimit', 'savedefaulttenantlimit', 'savecost', 'savesettings'] as $action) { if ($path === '/' . $action) { $c->$action(); return; } }
$c->usage();
