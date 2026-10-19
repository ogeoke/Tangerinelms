<?php
// A real HTTP exchange (no fake network) with a local server that imitates Ollama's OpenAI-style endpoints.
require __DIR__ . '/harness.php';
use Plugin\KnowledgeAssistant\Core\Ai\EndpointGuard;
use Plugin\KnowledgeAssistant\Core\Ai\Http;
use Plugin\KnowledgeAssistant\Core\Ai\ProviderFactory;

Http::$transport = null;
EndpointGuard::$resolver = null;   // the real resolver
$GLOBALS['framework'] = ['knowledgeassistant_provider' => 'ollama', 'knowledgeassistant_model' => 'llama3.1', 'knowledgeassistant_compatible_base_url' => 'http://127.0.0.1:18080/v1', 'knowledgeassistant_allow_private_endpoints' => 'on', 'knowledgeassistant_compatible_timeout' => '20'];
check('local model, real http', 'chat answer comes back without the <think> text, no key header sent', function () {
    $p = (new ProviderFactory('knowledgeassistant'))->create();
    $r = $p->generateResponse([['role' => 'user', 'content' => 'Hi']]);

    return $r->text === 'local says hi (auth=none, model=llama3.1)' && $r->tokenUsage === 9 ? true : $r->text;
});
check('local model, real http', 'connection test', function () {
    $t = (new ProviderFactory('knowledgeassistant'))->create()->testConnection();

    return $t['success'] === true && $t['provider'] === 'Ollama (local model)' ? true : json_encode($t);
});
check('local model, real http', 'embeddings in the order asked', function () {
    $p = (new ProviderFactory('knowledgeassistant'))->create();
    $v = $p->embed(['aaaaa', 'bb', 'cccccccccc'], 256);

    return $v === [[0.5, 0.5], [0.2, 0.5], [1.0, 0.5]] ? true : json_encode($v);
});
check('local model, real http', 'an unknown model is explained', function () {
    $GLOBALS['framework']['knowledgeassistant_model'] = 'missing';
    $t = (new ProviderFactory('knowledgeassistant'))->create()->testConnection();
    $GLOBALS['framework']['knowledgeassistant_model'] = 'llama3.1';

    return $t['success'] === false && strpos($t['message'], 'model is unavailable') !== false ? true : json_encode($t);
});
check('local model, real http', 'with a key set, it is sent as a bearer key to the local server only', function () {
    $GLOBALS['framework']['knowledgeassistant_api_key'] = 'local-secret';
    $r = (new ProviderFactory('knowledgeassistant'))->create()->generateResponse([['role' => 'user', 'content' => 'Hi']]);

    return strpos($r->text, 'auth=Bearer local-secret') !== false ? true : $r->text;
});
check('local model, real http', 'private addresses switched off: refused before any call', function () {
    $GLOBALS['framework']['knowledgeassistant_allow_private_endpoints'] = 'off';
    $p = (new ProviderFactory('knowledgeassistant'))->create();
    $t = $p->testConnection();

    return !$p->isConfigured() && $t['status'] === 'configuration_missing' ? true : json_encode($t);
});
check('local model, real http', 'a metadata address is refused even when private addresses are allowed', function () {
    $GLOBALS['framework']['knowledgeassistant_allow_private_endpoints'] = 'on';
    $GLOBALS['framework']['knowledgeassistant_compatible_base_url'] = 'http://169.254.169.254/v1';
    $p = (new ProviderFactory('knowledgeassistant'))->create();

    return !$p->isConfigured() ? true : 'configured';
});
check('local model, real http', 'a server that is not there is a clean error, not a crash', function () {
    $GLOBALS['framework']['knowledgeassistant_compatible_base_url'] = 'http://127.0.0.1:1/v1';
    $p = (new ProviderFactory('knowledgeassistant'))->create();
    try {
        $p->generateResponse([['role' => 'user', 'content' => 'Hi']]);
    } catch (\Plugin\KnowledgeAssistant\Core\Ai\AiException $e) {
        return strpos($e->getMessage(), 'could not be reached') !== false ? true : $e->getMessage();
    }

    return 'no error';
});
echo json_encode(array_count_values(array_column($GLOBALS['results'], 'status'))), "\n";
foreach ($GLOBALS['results'] as $r) { if ($r['status'] !== 'ok') { echo "[{$r['status']}] {$r['name']} :: {$r['detail']}\n"; } }
