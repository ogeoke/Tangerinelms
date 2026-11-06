<?php
// The real course help as a learner's browser gets it: the page carries the Knowledge Assistant widget the plugin's own Event.php writes in a course, the buttons call the
// real web controllers (lms/knowledgecourse/*, lms/knowledgeassistant/*) on the harness's database, the model is a stand-in server. Cookies: user=N, course=ID
require __DIR__ . '/harness.php';
use Plugin\KnowledgeAssistant\Core\Ai\EndpointGuard;
EndpointGuard::$resolver = null;
$GLOBALS['framework'] = ['knowledgeassistant_provider' => 'ollama', 'knowledgeassistant_model' => 'fast', 'knowledgeassistant_compatible_base_url' => 'http://127.0.0.1:' . (getenv('UPSTREAM_PORT') ?: '18084') . '/v1',
    'knowledgeassistant_allow_private_endpoints' => 'on', 'knowledgeassistant_semantic_enabled' => 'off', 'knowledgeassistant_streaming' => ($_COOKIE['stream'] ?? 'off'), 'knowledgeassistant_compatible_timeout' => '60',
    'knowledgeassistant_course_per_minute' => '60', 'knowledgeassistant_course_per_hour' => '500', 'knowledgeassistant_course_per_day' => '2000', 'knowledgeassistant_course_memory_days' => '30',
    'knowledgeassistant_course_max_conversations' => (string)($_COOKIE['maxconv'] ?? '10'), 'knowledgeassistant_privacy_url' => 'https://example.com/privacy'];
set_tenant(null);
set_user((int)($_COOKIE['user'] ?? 0), ADMIN_GROUP_GODADMIN);
if (!defined('_deeppath_')) { define('_deeppath_', '/'); }
if (!defined('LMS')) { define('LMS', true); }
if (!class_exists('Util', false) && !class_exists('Util')) { class Util { public static function getSignature() { return 'sig'; } } }
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
if ($path === '/page') {
    \Tangerine365\lib\Session\SessionManager::getInstance()->getSession()->set('idCourse', (int)$_COOKIE['course']);
    $GLOBALS['req'] = 'lms/course/show';
    require_once _plugins_ . '/KnowledgeAssistant/Event.php';
    echo '<!doctype html><meta charset="utf-8"><title>Course</title><body><h1>Fire safety</h1>';
    Events::fire('knowledge.repository.widget');
    return;
}
if (preg_match('~/plugins/KnowledgeAssistant/assets/([A-Za-z0-9_.-]+\.(js|css))$~', $path, $m)) { header('Content-Type: ' . ($m[2] === 'js' ? 'text/javascript' : 'text/css')); readfile(_plugins_ . '/KnowledgeAssistant/assets/' . $m[1]); return; }
if (!isset($_GET['r'])) { http_response_code(404); return; }
// index.php?r=lms/knowledgecourse/<action> or lms/knowledgeassistant/<action>; the controller's own init() runs, as in the LMS
[$lms, $module, $action] = array_pad(explode('/', (string)$_GET['r']), 3, '');
$class = ['knowledgecourse' => 'KnowledgecourseLmsController', 'knowledgeassistant' => 'KnowledgeassistantLmsController'][$module] ?? null;
if ($class === null) { http_response_code(404); return; }
require_once _plugins_ . '/KnowledgeAssistant/Features/appLms/controllers/' . $class . '.php';
require_once _plugins_ . '/KnowledgeAssistant/Plugin.php';   // the plugin manager loads it in the LMS
$c = (new ReflectionClass($class))->newInstanceWithoutConstructor();
$c->init();
$c->$action();
