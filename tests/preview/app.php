<?php
// The preview site: a start page with the AI settings, a page with the Knowledge Assistant widget, and a page with the Course Assistant.
// The assistants are the real plugin code; the page around them is a plain stand-in for the LMS.
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$root = realpath(__DIR__ . '/../..');
$settingsFile = '/tmp/preview-settings.json';
$cfg = (is_file($settingsFile) ? json_decode(file_get_contents($settingsFile), true) : null) ?: ['provider' => 'fake', 'model' => '', 'base_url' => '', 'azure_endpoint' => '', 'api_key' => '', 'streaming' => 'on'];
$e = static function ($v): string { return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); };

if (strpos($path, '/plugins/') === 0) {
    $f = realpath($root . $path);
    if ($f && strpos($f, $root . '/plugins/') === 0 && is_file($f)) { header('Content-Type: ' . (substr($f, -3) === '.js' ? 'text/javascript' : 'text/css')); readfile($f); return; }
    http_response_code(404); return;
}

/** the AI settings the plugins read, from the start page choices */
function preview_settings(array $c): array
{
    $s = ['visuItem' => 25, 'aicore_enabled' => 'on', 'aicore_semantic_enabled' => 'off', 'aicore_streaming' => $c['streaming'], 'aicore_compatible_timeout' => '120', 'aicore_allow_private_endpoints' => 'on'];
    if ($c['provider'] === 'fake') {
        return $s + ['aicore_provider' => 'ollama', 'aicore_model' => 'demo', 'aicore_compatible_base_url' => 'http://127.0.0.1:8081/v1'];
    }
    $s += ['aicore_provider' => $c['provider'], 'aicore_api_key' => $c['api_key'], 'aicore_model' => $c['model']];
    if ($c['base_url'] !== '') { $s['aicore_compatible_base_url'] = $c['base_url']; }
    if ($c['azure_endpoint'] !== '') { $s['aicore_azure_endpoint'] = $c['azure_endpoint']; }

    return $s;
}

/** runs a real controller action as the demo learner */
function preview_run(string $controller, string $file, string $action, array $c): void
{
    require_once __DIR__ . '/../cloud-docker/harness.php';
    $ids = json_decode(file_get_contents('/tmp/preview-ids.json'), true);
    $GLOBALS['framework'] = preview_settings($c);
    set_tenant(null);
    set_user((int)$ids['user'], ADMIN_GROUP_USER);
    $_REQUEST['course_id'] = $_GET['course_id'] = $ids['course'];
    require_once _plugins_ . $file;
    (new ReflectionClass($controller))->newInstanceWithoutConstructor()->$action();
}

if ($path === '/ka/ask') { preview_run('KnowledgeassistantLmsController', '/KnowledgeAssistant/Features/appLms/controllers/KnowledgeassistantLmsController.php', 'ask', $cfg); return; }
if ($path === '/ca/ask') { preview_run('CourseassistantLmsController', '/CourseAssistant/Features/appLms/controllers/CourseassistantLmsController.php', 'ask', $cfg); return; }
if ($path === '/ca/status') { preview_run('CourseassistantLmsController', '/CourseAssistant/Features/appLms/controllers/CourseassistantLmsController.php', 'status', $cfg); return; }
if (strpos($path, '/stub') === 0) { header('Content-Type: application/json'); echo '{"success":true,"data":{"suggestions":[],"conversations":[],"messages":[],"items":[]}}'; return; }

if ($path === '/settings' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $new = ['provider' => (string)($_POST['provider'] ?? 'fake'), 'model' => trim((string)($_POST['model'] ?? '')), 'base_url' => trim((string)($_POST['base_url'] ?? '')),
        'azure_endpoint' => trim((string)($_POST['azure_endpoint'] ?? '')), 'streaming' => isset($_POST['streaming']) ? 'on' : 'off',
        'api_key' => trim((string)($_POST['api_key'] ?? '')) !== '' ? trim((string)$_POST['api_key']) : ($cfg['provider'] === $_POST['provider'] ? $cfg['api_key'] : '')];
    file_put_contents($settingsFile, json_encode($new)); chmod($settingsFile, 0600);
    header('Location: /?saved=1'); return;
}

$ids = is_file('/tmp/preview-ids.json') ? json_decode(file_get_contents('/tmp/preview-ids.json'), true) : ['user' => 0, 'course' => 0];
$head = '<!doctype html><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Tangerine AI preview</title>'
    . '<style>body{font:16px/1.5 system-ui,sans-serif;background:#f4f6f8;color:#1b2430;margin:0}main{max-width:760px;margin:0 auto;padding:24px 16px}a{color:#c2570a}'
    . 'nav a{margin-right:16px}.card{background:#fff;border:1px solid #dde3ea;border-radius:10px;padding:16px 20px;margin:16px 0}label{display:block;margin:10px 0 2px;font-weight:600}'
    . 'input,select{width:100%;padding:8px;border:1px solid #c5ced8;border-radius:6px;font:inherit;box-sizing:border-box}button.go{margin-top:14px;padding:10px 18px;background:#e8700a;color:#fff;border:0;border-radius:6px;font:inherit;cursor:pointer}'
    . '.note{color:#566474;font-size:14px}.ok{background:#e7f6ec;border-color:#b6e3c5}</style><main><nav><a href="/">Start</a><a href="/knowledge">Knowledge Assistant</a><a href="/course">Course Assistant</a></nav>';

if ($path === '/knowledge') {
    define('_plugins_', $root . '/plugins');
    $widget = ['userId' => (int)$ids['user'], 'authenticRequest' => 'preview', 'askUrl' => '/ka/ask', 'stateUrl' => '/stub', 'conversationsUrl' => '/stub', 'archiveUrl' => '/stub', 'restoreUrl' => '/stub', 'renameUrl' => '/stub',
        'suggestionsUrl' => '/stub', 'feedbackUrl' => '/stub', 'fullUrl' => '/knowledge', 'basePath' => '', 'suggestions' => [['question' => 'How do I get a refund?'], ['question' => 'How do I reset my password?'], ['question' => 'How do I get a certificate?']]];
    echo $head . '<h1>Knowledge Assistant</h1><p>Click the round chat button at the bottom right and ask a question. The answer should appear as it is written.</p><p class="note">Try: "How do I get a refund?", or ask something that is not in the articles.</p></main>';
    include $root . '/plugins/KnowledgeAssistant/Features/appLms/views/knowledgeassistant/_widget.php';
    return;
}
if ($path === '/course') {
    echo $head . '<h1>Course: Plants and water</h1><p>Lessons: Photosynthesis, Cellular respiration, The water cycle.</p><p>Use the "Course help" button at the bottom right. Try a question, <b>Summarise</b> and <b>Practice quiz</b>.</p><p class="note">Try asking "Which option is correct on the final test?" and see it refuse.</p></main>'
        . '<link rel="stylesheet" href="/plugins/CourseAssistant/assets/courseassistant.css"><div class="ca-widget" data-course-id="' . (int)$ids['course'] . '" data-authentic-request="preview" data-ask-url="/ca/ask" data-status-url="/ca/status"></div>'
        . '<script src="/plugins/CourseAssistant/assets/courseassistant.js" defer></script>';
    return;
}

$providers = ['fake' => 'Demo (no AI, no key, free)', 'openai' => 'OpenAI', 'anthropic' => 'Anthropic (Claude)', 'gemini' => 'Google Gemini', 'azure_openai' => 'Azure OpenAI', 'ollama' => 'Ollama (a model on this computer)',
    'openai_compatible' => 'OpenAI-compatible service / LM Studio', 'groq' => 'Groq', 'mistral' => 'Mistral AI', 'together' => 'Together AI', 'deepseek' => 'DeepSeek', 'openrouter' => 'OpenRouter'];
echo $head . '<h1>Tangerine AI preview</h1><p>This is a safe practice copy with invented data. It is not connected to your LMS.</p>'
    . (isset($_GET['saved']) ? '<div class="card ok">Saved. Now open one of the assistants above.</div>' : '')
    . '<div class="card"><h2>1. Choose the AI</h2><form method="post" action="/settings"><label>Provider</label><select name="provider">';
foreach ($providers as $k => $l) { echo '<option value="' . $e($k) . '"' . ($cfg['provider'] === $k ? ' selected' : '') . '>' . $e($l) . '</option>'; }
echo '</select><label>API key <span class="note">(stays inside this preview; never shown again)</span></label><input type="password" name="api_key" autocomplete="off" placeholder="' . ($cfg['api_key'] !== '' ? 'saved, leave empty to keep' : 'only for a real provider') . '">'
    . '<label>Model <span class="note">(for example gpt-4o-mini, claude-haiku-4-5, gemini-2.5-flash, llama3)</span></label><input name="model" value="' . $e($cfg['model']) . '">'
    . '<label>Address <span class="note">(only for Ollama and compatible services; on this computer use http://host.docker.internal:11434/v1)</span></label><input name="base_url" value="' . $e($cfg['base_url']) . '">'
    . '<label>Azure endpoint <span class="note">(only for Azure OpenAI)</span></label><input name="azure_endpoint" value="' . $e($cfg['azure_endpoint']) . '">'
    . '<label><input type="checkbox" name="streaming" style="width:auto"' . ($cfg['streaming'] === 'on' ? ' checked' : '') . '> Show answers as they are written (streaming)</label>'
    . '<button class="go">Save</button></form></div>'
    . '<div class="card"><h2>2. Try the assistants</h2><p><a href="/knowledge">Knowledge Assistant</a> and <a href="/course">Course Assistant</a></p>'
    . '<p class="note">Currently using: <b>' . $e($providers[$cfg['provider']] ?? $cfg['provider']) . '</b>. Real providers cost money on your own account. Use a key with a spending limit.</p></div></main>';
