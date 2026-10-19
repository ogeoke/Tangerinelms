<?php
// The real Course Assistant mobile API class (api/lib/api.course-assistant.php) behind php -S, with the harness's database and a stand-in model server.
// The LMS's token check (api/lib/lib.api.php) is not what is tested here: the signed-in learner is set from the cookie "user", as the token would set it.
// Query: fn=status|ask   Cookies: user=N, model=fail|fast, days=N (days unanswered questions are kept)
require __DIR__ . '/harness.php';
use Plugin\KnowledgeAssistant\Core\Ai\EndpointGuard;
EndpointGuard::$resolver = null;
$GLOBALS['framework'] = ['knowledgeassistant_provider' => 'ollama', 'knowledgeassistant_model' => (string)($_COOKIE['model'] ?? 'fast'), 'knowledgeassistant_compatible_base_url' => 'http://127.0.0.1:' . (getenv('UPSTREAM_PORT') ?: '18084') . '/v1',
    'knowledgeassistant_allow_private_endpoints' => 'on', 'knowledgeassistant_semantic_enabled' => 'off', 'knowledgeassistant_streaming' => 'off', 'knowledgeassistant_compatible_timeout' => '60', 'knowledgeassistant_unanswered_days' => (string)($_COOKIE['days'] ?? '30'),
    // the learner limits are high unless a test asks for the real ones (cookies permin, perhour, perday)
    'knowledgeassistant_course_per_minute' => (string)($_COOKIE['permin'] ?? '60'), 'knowledgeassistant_course_per_hour' => (string)($_COOKIE['perhour'] ?? '500'), 'knowledgeassistant_course_per_day' => (string)($_COOKIE['perday'] ?? '2000'), 'knowledgeassistant_course_daily_tokens' => (string)($_COOKIE['dailytok'] ?? '0'), 'knowledgeassistant_course_memory_days' => (string)($_COOKIE['memdays'] ?? '30'), 'knowledgeassistant_course_max_conversations' => (string)($_COOKIE['maxconv'] ?? '10'), 'knowledgeassistant_privacy_url' => (string)($_COOKIE['privacy'] ?? 'https://example.com/privacy')];
set_tenant(null);
set_user((int)($_COOKIE['user'] ?? 0), ADMIN_GROUP_GODADMIN);
if (!defined('_deeppath_')) { define('_deeppath_', '/'); }
if (!defined('_REST_PARAM_NAME')) { define('_REST_PARAM_NAME', 'r'); } // defined by api/rest.php, which is not run here
require_once _base_ . '/api/lib/api.course-assistant.php';
$api = new Course_assistant_API();
$fn = (string)($_GET['fn'] ?? '');
// the real API object takes its params from the request itself (populateParams): the query string without the route, the JSON body, the form
$_GET = array_diff_key($_GET, ['fn' => 1]);
header('Content-Type: application/json; charset=utf-8');
if (isset($_COOKIE['asget'])) { $_SERVER['REQUEST_METHOD'] = 'GET'; }
echo json_encode($api->call($fn, []));
