<?php
// The real Course Creator controller (course page, savecourse with the picture buttons, image) behind php -S, with the harness's database and a stand-in
// picture service. Cookies: perm=no (may not add courses), user=N (another administrator).
require __DIR__ . '/harness.php';
require_once __DIR__ . '/view_stubs.php';
use Plugin\KnowledgeAssistant\Core\Ai\EndpointGuard;
EndpointGuard::$resolver = null;
$GLOBALS['framework'] = ['visuItem' => 25, 'pathlesson' => 'item/', 'knowledgeassistant_image_base_url' => 'http://127.0.0.1:' . (getenv('UPSTREAM_PORT') ?: '18083') . '/v1', 'knowledgeassistant_allow_private_endpoints' => 'on',
    'knowledgeassistant_semantic_enabled' => 'off', 'knowledgeassistant_streaming' => 'off'];
if (($_COOKIE['images'] ?? '') === 'off') { $GLOBALS['framework']['coursecreator_images'] = 'off'; }
if (($_COOKIE['noservice'] ?? '') === '1') { unset($GLOBALS['framework']['knowledgeassistant_image_base_url']); }
set_tenant(null);
set_user((int)($_COOKIE['user'] ?? getenv('TEST_USER')), ADMIN_GROUP_GODADMIN);
$_SESSION['coursecreator_token'] = 'tok';
if (!defined('_deeppath_')) { define('_deeppath_', '/'); }
if (!function_exists('checkPerm')) { function checkPerm($mode, $return_value = false, $use_mod_name = false, $is_public = false) { return ($_COOKIE['perm'] ?? 'yes') !== 'no'; } }
require_once _plugins_ . '/CourseCreator/Features/appLms/admin/controllers/CoursecreatorAlmsController.php';
register_shutdown_function(function () { file_put_contents(sys_get_temp_dir() . '/img_flash.json', json_encode($_SESSION['coursecreator_flash'] ?? null)); });
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
if ($path === '/index.php' && isset($_GET['r'])) { $path = '/' . basename((string)$_GET['r']); } // the address the page itself uses
$c = (new ReflectionClass('CoursecreatorAlmsController'))->newInstanceWithoutConstructor();
if ($path === '/course') {
    $service = new Plugin\CourseCreator\Service\CourseCreatorService();
    $draft = $service->draft((int)$_GET['id'], (int)($_COOKIE['user'] ?? getenv('TEST_USER')));
    $token = 'tok'; $scorm = false; $images = $service->imagesAvailable(); $maxImages = $service->maxImages();
    echo '<!doctype html><meta charset="utf-8"><body>';
    include _plugins_ . '/CourseCreator/Features/appLms/admin/views/coursecreator/course.php';
    return;
}
if (preg_match('~/plugins/CourseCreator/assets/([\w.-]+\.js)$~', $path, $m)) { header('Content-Type: text/javascript'); readfile(_plugins_ . '/CourseCreator/assets/' . $m[1]); return; }
$c->{['/savecourse' => 'savecourse', '/image' => 'image', '/makepicture' => 'makepicture', '/file' => 'file'][$path]}();
