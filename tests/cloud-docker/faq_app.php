<?php
// The real Course Creator controller (show, faqs, dismissquestions, addtofaq, draft) behind php -S, with the harness's database and a stand-in model server.
// Cookies: perm=no (the administrator may not change courses).
require __DIR__ . '/harness.php';
require_once __DIR__ . '/view_stubs.php';
use Plugin\KnowledgeAssistant\Core\Ai\EndpointGuard;
EndpointGuard::$resolver = null;
$GLOBALS['framework'] = ['visuItem' => 25, 'knowledgeassistant_unanswered_days' => '30', 'knowledgeassistant_provider' => 'ollama', 'knowledgeassistant_model' => 'fast', 'knowledgeassistant_compatible_base_url' => 'http://127.0.0.1:' . (getenv('UPSTREAM_PORT') ?: '18082') . '/v1',
    'knowledgeassistant_allow_private_endpoints' => 'on', 'knowledgeassistant_semantic_enabled' => 'off', 'knowledgeassistant_streaming' => 'off', 'knowledgeassistant_compatible_timeout' => '60'];
if (($_COOKIE['keep'] ?? '') === 'off') { $GLOBALS['framework']['knowledgeassistant_unanswered_days'] = '0'; }
set_tenant(null);
set_user((int)getenv('TEST_USER'), ADMIN_GROUP_GODADMIN);
$_SESSION['coursecreator_token'] = 'tok';
if (!defined('_deeppath_')) { define('_deeppath_', '/'); }
if (!function_exists('checkPerm')) { function checkPerm($mode, $return_value = false, $use_mod_name = false, $is_public = false) { return ($_COOKIE['perm'] ?? 'yes') !== 'no'; } }
if (!function_exists('getContentHeader')) { function getContentHeader($title, $breadcrumbs = []) { return '<h3 class="page-title">' . $title . '</h3>'; } }   // the LMS's own (lib.template.php)
if (!class_exists('Lang', false)) { class Lang { public static function t($key, $module = '', $subs = [], $lang = false, $default = false) { return $default !== false ? $default : $key; } } }
require_once _plugins_ . '/CourseCreator/Features/appLms/admin/controllers/CoursecreatorAlmsController.php';
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
if ($path === '/draft' || $path === '/show') {
    $service = new Plugin\CourseCreator\Service\CourseCreatorService();
    echo '<!doctype html><meta charset="utf-8"><body>';
    $token = 'tok'; $scorm = false; $canAddToTest = true; $canCreate = true; $openCourses = [];
    if ($path === '/draft') {
        $draft = $service->draft((int)$_GET['id'], (int)getenv('TEST_USER'));
        $canAddToTest = (bool)checkPerm('mod', true, 'course', 'lms');
        include _plugins_ . '/CourseCreator/Features/appLms/admin/views/coursecreator/draft.php';
    } else {
        $courseId = (int)$_GET['course_id'];
        $courses = (new Plugin\CourseCreator\Content\CourseScope())->courses();
        $overview = $service->overview($courseId);
        $unanswered = $service->unansweredQuestions($courseId);
        $levels = array_keys(Plugin\CourseCreator\Service\CourseCreatorService::LEVELS);
        $courseLevels = Plugin\CourseCreator\Service\CourseCreatorService::COURSE_LEVELS;
        include _plugins_ . '/CourseCreator/Features/appLms/admin/views/coursecreator/show.php';
    }
    return;
}
$c = (new ReflectionClass('CoursecreatorAlmsController'))->newInstanceWithoutConstructor();
$c->{['/addtofaq' => 'addtofaq', '/faqs' => 'faqs', '/dismissquestions' => 'dismissquestions'][$path]}();
