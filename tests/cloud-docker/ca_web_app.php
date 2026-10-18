<?php
// The real Course Assistant panel as a learner's browser gets it: the page carries the panel the plugin's own Event.php writes, the buttons call the
// real web controller (status, history, ask, clear) on the harness's database, the model is a stand-in server. Cookies: user=N, course=ID
require __DIR__ . '/harness.php';
use Plugin\AiCore\Ai\EndpointGuard;
EndpointGuard::$resolver = null;
$GLOBALS['framework'] = ['aicore_provider' => 'ollama', 'aicore_model' => 'fast', 'aicore_compatible_base_url' => 'http://127.0.0.1:' . (getenv('UPSTREAM_PORT') ?: '18084') . '/v1',
    'aicore_allow_private_endpoints' => 'on', 'aicore_semantic_enabled' => 'off', 'aicore_streaming' => ($_COOKIE['stream'] ?? 'off'), 'aicore_compatible_timeout' => '60',
    'courseassistant_per_minute' => '60', 'courseassistant_per_hour' => '500', 'courseassistant_per_day' => '2000', 'courseassistant_memory_days' => '30',
    'courseassistant_max_conversations' => (string)($_COOKIE['maxconv'] ?? '10'), 'aicore_privacy_url' => 'https://example.com/privacy'];
set_tenant(null);
set_user((int)($_COOKIE['user'] ?? 0), ADMIN_GROUP_GODADMIN);
if (!defined('_deeppath_')) { define('_deeppath_', '/'); }
if (!defined('LMS')) { define('LMS', true); }
if (!class_exists('Util', false) && !class_exists('Util')) { class Util { public static function getSignature() { return 'sig'; } } }
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
if ($path === '/page') {
    \FormaLms\lib\Session\SessionManager::getInstance()->getSession()->set('idCourse', (int)$_COOKIE['course']);
    $GLOBALS['req'] = 'lms/course/show';
    require_once _plugins_ . '/CourseAssistant/Event.php';
    echo '<!doctype html><meta charset="utf-8"><title>Course</title><body><h1>Fire safety</h1>';
    Events::fire('knowledge.repository.widget');
    return;
}
if (preg_match('~/(courseassistant\.(js|css))$~', $path, $m)) { header('Content-Type: ' . ($m[2] === 'js' ? 'text/javascript' : 'text/css')); readfile(_plugins_ . '/CourseAssistant/assets/' . $m[1]); return; }
if (!isset($_GET['r'])) { http_response_code(404); return; }
// index.php?r=lms/courseassistant/<action>
require_once _plugins_ . '/CourseAssistant/Features/appLms/controllers/CourseassistantLmsController.php';
$action = basename((string)($_GET['r'] ?? ''));
$c = (new ReflectionClass('CourseassistantLmsController'))->newInstanceWithoutConstructor();
$c->$action();
