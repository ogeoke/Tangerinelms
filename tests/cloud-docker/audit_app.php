<?php
// The real controllers of the three AI plugins that write to the audit log (Course Creator, AI usage screen, Admin Insights) behind php -S, with the
// harness's database, the real AuditLog (its events go to the file in EVENT_LOG) and stand-in picture and model servers.
// Paths: /cc/<action> /usage/<action> /insights/<action> /ka/<action> (the Knowledge AI Assistant's settings). Cookies: user=N, perm=no, level=god|admin, model=fail|fast,
// imagelimit=N, insightslimit=N, allowance=N (tokens; with something already used, the AI is paused)
require __DIR__ . '/harness.php';
use Plugin\KnowledgeAssistant\Core\Ai\EndpointGuard;
EndpointGuard::$resolver = null;
$GLOBALS['framework'] = ['visuItem' => 25, 'knowledgeassistant_provider' => 'ollama', 'knowledgeassistant_model' => (string)($_COOKIE['model'] ?? 'fast'), 'knowledgeassistant_compatible_base_url' => 'http://127.0.0.1:' . (getenv('CHAT_PORT') ?: '18084') . '/v1',
    'knowledgeassistant_allow_private_endpoints' => 'on', 'knowledgeassistant_semantic_enabled' => 'off', 'knowledgeassistant_streaming' => 'off', 'knowledgeassistant_compatible_timeout' => '30',
    'knowledgeassistant_image_base_url' => 'http://127.0.0.1:' . (getenv('IMAGE_PORT') ?: '18083') . '/v1'];
foreach (['imagelimit' => 'coursecreator_hourly_image_limit', 'insightslimit' => 'admininsights_hourly_limit', 'allowance' => 'knowledgeassistant_monthly_token_limit'] as $cookie => $setting) {
    if (isset($_COOKIE[$cookie])) { $GLOBALS['framework'][$setting] = (string)$_COOKIE[$cookie]; }
}
set_tenant(null);
$level = ($_COOKIE['level'] ?? 'god') === 'god' ? ADMIN_GROUP_GODADMIN : ADMIN_GROUP_ADMIN;
set_user((int)($_COOKIE['user'] ?? getenv('TEST_USER')), $level);
if (!defined('_deeppath_')) { define('_deeppath_', '/'); }
if (!function_exists('checkPerm')) { function checkPerm($mode, $return_value = false, $use_mod_name = false, $is_public = false) { return ($_COOKIE['perm'] ?? 'yes') !== 'no'; } }
$_SESSION['coursecreator_token'] = 'tok';
$_SESSION['admininsights_token'] = 'tok';
$_SESSION['aicore_usage_token'] = 'tok';
$path = trim((string)parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH), '/');
[$area, $action] = array_pad(explode('/', $path, 2), 2, '');
if ($area === 'cc') {
    require_once _plugins_ . '/CourseCreator/Features/appLms/admin/controllers/CoursecreatorAlmsController.php';
    (new ReflectionClass('CoursecreatorAlmsController'))->newInstanceWithoutConstructor()->$action();
} elseif ($area === 'usage') {
    require_once _plugins_ . '/KnowledgeAssistant/Plugin.php';
    require_once _plugins_ . '/KnowledgeAssistant/Features/appCore/controllers/KnowledgeusageAdmController.php';
    $c = (new ReflectionClass(get_class(new class extends KnowledgeusageAdmController {
        public function __construct() {}
        public function render($view, $vars = false, $return = false, $morePaths = []) { echo 'rendered'; }
    })))->newInstanceWithoutConstructor();
    $c->init();
    $c->$action();
} elseif ($area === 'ka') {
    require_once _plugins_ . '/KnowledgeAssistant/Plugin.php';
    require_once _plugins_ . '/KnowledgeAssistant/Features/appCore/controllers/KnowledgeassistantAdmController.php';
    $c = (new ReflectionClass('KnowledgeassistantAdmController'))->newInstanceWithoutConstructor();
    $c->$action();
} elseif ($area === 'insights') {
    require_once _plugins_ . '/AdminInsights/Plugin.php';
    require_once _plugins_ . '/AdminInsights/Features/appLms/admin/controllers/AdmininsightsAlmsController.php';
    $c = new class extends AdmininsightsAlmsController {
        public function __construct() {}
        public function render($view, $vars = false, $return = false, $morePaths = []) { echo json_encode(['error' => $vars['error'] ?? '']); }
    };
    $c->init();
    $c->$action();
}
