<?php
// The real Knowledge Assistant controller's ask() behind php -S, with the harness's database. Query: ?model=fast|slow|breaks  &streaming=off
require __DIR__ . '/harness.php';
use Plugin\KnowledgeAssistant\Core\Ai\EndpointGuard;
EndpointGuard::$resolver = null;
$GLOBALS['framework'] = ['visuItem' => 25, 'knowledgeassistant_provider' => 'ollama', 'knowledgeassistant_model' => (string)($_GET['model'] ?? 'fast'), 'knowledgeassistant_compatible_base_url' => 'http://127.0.0.1:' . (getenv('UPSTREAM_PORT') ?: '18081') . '/v1',
    'knowledgeassistant_allow_private_endpoints' => 'on', 'knowledgeassistant_semantic_enabled' => 'off', 'knowledgeassistant_streaming' => (string)($_GET['streaming'] ?? 'on'), 'knowledgeassistant_compatible_timeout' => '60'];
set_tenant(null);
set_user((int)getenv('TEST_USER'), ADMIN_GROUP_USER);
require_once _plugins_ . '/KnowledgeAssistant/Features/appLms/controllers/KnowledgeassistantLmsController.php';
// the LMS's own constructor wants a web request with a session; only ask() is being tested
(new ReflectionClass('KnowledgeassistantLmsController'))->newInstanceWithoutConstructor()->ask();
