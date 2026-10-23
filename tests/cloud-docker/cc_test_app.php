<?php
// The real Course Creator controller (addtotest, and the draft page) behind php -S, with the harness's database.
// Cookies: perm=no (the administrator may not change courses).
require __DIR__ . '/harness.php';
require_once __DIR__ . '/view_stubs.php';
$GLOBALS['framework'] = ['visuItem' => 25];
set_tenant(null);
set_user((int)getenv('TEST_USER'), ADMIN_GROUP_GODADMIN);
$_SESSION['coursecreator_token'] = 'tok';
if (!defined('_deeppath_')) { define('_deeppath_', '/'); }
// the LMS's permission check reads roles from the database; the permission system is not what is tested here
if (!function_exists('checkPerm')) { function checkPerm($mode, $return_value = false, $use_mod_name = false, $is_public = false) { return ($_COOKIE['perm'] ?? 'yes') !== 'no'; } }
require_once _plugins_ . '/CourseCreator/Features/appLms/admin/controllers/CoursecreatorAlmsController.php';
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$c = (new ReflectionClass('CoursecreatorAlmsController'))->newInstanceWithoutConstructor();
if ($path === '/draft') {
    $draft = (new Plugin\CourseCreator\Service\CourseCreatorService())->draft((int)$_GET['id'], (int)getenv('TEST_USER'));
    $token = 'tok'; $scorm = false; $canAddToTest = (bool)checkPerm('mod', true, 'course', 'lms');
    echo '<!doctype html><meta charset="utf-8"><body>';
    // the controller's choice: an open draft of questions, for an administrator who may change courses, is the test builder; anything else is the read-only page
    $kind = $draft['kind'] === 'questions' && $draft['status'] === 'draft' && $draft['course_id'] > 0 && $canAddToTest ? 'testbuilder' : 'draft';
    include _plugins_ . '/CourseCreator/Features/appLms/admin/views/coursecreator/' . $kind . '.php';
    return;
}
$c->addtotest();
