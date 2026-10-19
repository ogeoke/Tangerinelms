<?php
// The real Course Creator controller (streamlesson, and the edit page) behind php -S, with the harness's database.
// Query: ?model=fast|slow|breaks  &streaming=off   Path: /course?id=N renders the real edit page; anything else runs streamlesson.
require __DIR__ . '/harness.php';
require_once __DIR__ . '/view_stubs.php';
use Plugin\KnowledgeAssistant\Core\Ai\EndpointGuard;
EndpointGuard::$resolver = null;
$GLOBALS['framework'] = ['visuItem' => 25, 'knowledgeassistant_provider' => 'ollama', 'knowledgeassistant_model' => (string)($_GET['model'] ?? $_COOKIE['model'] ?? 'fast'), 'knowledgeassistant_compatible_base_url' => 'http://127.0.0.1:' . (getenv('UPSTREAM_PORT') ?: '18081') . '/v1',
    'knowledgeassistant_allow_private_endpoints' => 'on', 'knowledgeassistant_semantic_enabled' => 'off', 'knowledgeassistant_streaming' => (string)($_GET['streaming'] ?? $_COOKIE['streaming'] ?? 'on'), 'knowledgeassistant_compatible_timeout' => '60'];
set_tenant(null);
set_user((int)getenv('TEST_USER'), ADMIN_GROUP_GODADMIN);
$_SESSION['coursecreator_token'] = 'tok';
if (!defined('_deeppath_')) { define('_deeppath_', '/'); } // the LMS front controller defines it; the page's script address is built from it
// The LMS's permission check reads roles from the database and the session of a logged-in administrator; the permission system is not what is tested here,
// so the answer is set by the test (cookie perm=no: the administrator may not add courses).
if (!function_exists('checkPerm')) { function checkPerm($mode, $return_value = false, $use_mod_name = false, $is_public = false) { return ($_COOKIE['perm'] ?? 'yes') !== 'no'; } }
require_once _plugins_ . '/CourseCreator/Features/appLms/admin/controllers/CoursecreatorAlmsController.php';
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
if (strpos($path, '/plugins/') === 0) { $f = realpath(_base_ . $path); if ($f && strpos($f, _plugins_) === 0) { header('Content-Type: text/javascript'); readfile($f); } return; }
if ($path === '/course') {
    $draft = (new Plugin\CourseCreator\Service\CourseCreatorService())->draft((int)$_GET['id'], (int)getenv('TEST_USER'));
    $token = 'tok'; $scorm = false;
    echo '<!doctype html><meta charset="utf-8"><body>';
    include _plugins_ . '/CourseCreator/Features/appLms/admin/views/coursecreator/course.php';
    return;
}
(new ReflectionClass('CoursecreatorAlmsController'))->newInstanceWithoutConstructor()->streamlesson();
