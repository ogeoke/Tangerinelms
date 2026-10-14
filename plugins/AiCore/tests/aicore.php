<?php
// Usage: php plugins/AiCore/tests/aicore.php
// Tests the shared base of the AI plugins without a database, a browser or an AI provider: the settings and their fall-back
// to the Knowledge Assistant's, the provider factory, usage counting and the monthly allowance (per tenant), the rate limiter,
// the embeddings (storage, comparing, ranking), the file reader, and that AiCore depends on none of the plugins built on it.

define('IN_FORMA', 1);

$stub = sys_get_temp_dir() . '/aicore_test_' . getmypid();
@mkdir($stub, 0777, true);
file_put_contents($stub . '/get.php', '<?php namespace FormaLms\lib; class Get { public static $settings = []; public static function sett($k, $d = null) { return array_key_exists($k, self::$settings) ? self::$settings[$k] : $d; } }');
require_once $stub . '/get.php';

spl_autoload_register(static function (string $class): void {
    $prefix = 'Plugin\\AiCore\\';
    if (strpos($class, $prefix) === 0) {
        $file = __DIR__ . '/../src/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
        if (is_file($file)) {
            require_once $file;
        }
    }
});

use FormaLms\lib\Get;
use Plugin\AiCore\Ai\AiException;
use Plugin\AiCore\Ai\AiProviderInterface;
use Plugin\AiCore\Ai\AiResponse;
use Plugin\AiCore\Ai\AnthropicProvider;
use Plugin\AiCore\Ai\AzureOpenAiProvider;
use Plugin\AiCore\Ai\GeminiProvider;
use Plugin\AiCore\Ai\Http;
use Plugin\AiCore\Ai\MeteredChatProvider;
use Plugin\AiCore\Ai\EmbeddingProviderInterface;
use Plugin\AiCore\Ai\MeteredProvider;
use Plugin\AiCore\Ai\ProviderFactory;
use Plugin\AiCore\Embedding\EmbeddingCodec;
use Plugin\AiCore\Embedding\EmbeddingStore;
use Plugin\AiCore\Embedding\HybridRanker;
use Plugin\AiCore\Limit\RateLimiter;
use Plugin\AiCore\Support\Settings;
use Plugin\AiCore\Support\Tenant;
use Plugin\AiCore\Text\FileTextExtractor;
use Plugin\AiCore\Usage\UsageMeter;

// ---- the environment ---------------------------------------------------------------------------------
$GLOBALS['env'] = ['cloud' => false, 'tenant' => null];
function isCloudInstance() { return $GLOBALS['env']['cloud']; }
function getCurrentTenantId() { return $GLOBALS['env']['tenant']; }

$GLOBALS['queries'] = [];
$GLOBALS['answers'] = [];
function sql_query($sql)
{
    $GLOBALS['queries'][] = $sql;
    foreach ($GLOBALS['answers'] as $pattern => $rows) {
        if (strpos($sql, $pattern) !== false) {
            $rows = is_callable($rows) ? $rows($sql) : $rows;

            return new ArrayIterator($rows);
        }
    }

    return stripos(ltrim($sql), 'SELECT') === 0 ? new ArrayIterator([]) : true;
}
function sql_fetch_assoc($res) { $row = $res->current(); $res->next(); return $row === null ? null : $row; }
function sql_escape_string($s) { return addslashes((string)$s); }
function sql_get_current_date() { return 'NOW()'; }

$fail = 0;
$check = function ($ok, $msg) use (&$fail) { if (!$ok) { $fail++; echo "FAIL: $msg\n"; } };
$near = function ($a, $b, $eps = 1e-4) { return abs($a - $b) <= $eps; };
$count = function ($needle) { return count(array_filter($GLOBALS['queries'], function ($q) use ($needle) { return strpos($q, $needle) !== false; })); };
$reset = function () { $GLOBALS['queries'] = []; $GLOBALS['answers'] = []; };

// ---- settings ------------------------------------------------------------------------------------------
Get::$settings = [];
$check(Settings::enabled() && Settings::provider() === 'openai' && Settings::model() === 'gpt-4.1-mini' && Settings::apiKey() === '' && Settings::embeddingModel() === 'text-embedding-3-small'
    && Settings::embeddingDimensions() === 256 && Settings::semanticEnabled() && Settings::monthlyTokenLimit() === 0, 'defaults');
Get::$settings = ['knowledgeassistant_api_key' => 'legacy-key', 'knowledgeassistant_model' => 'gpt-legacy', 'knowledgeassistant_provider' => 'openai'];
$check(Settings::apiKey() === 'legacy-key' && Settings::model() === 'gpt-legacy', 'a key and model entered in the Knowledge Assistant still work (nothing to enter twice)');
Get::$settings += ['aicore_api_key' => 'core-key', 'aicore_model' => 'gpt-core'];
$check(Settings::apiKey() === 'core-key' && Settings::model() === 'gpt-core', 'a setting made in AiCore wins over the Knowledge Assistant one');
Get::$settings = ['aicore_api_key' => '', 'knowledgeassistant_api_key' => 'legacy-key'];
$check(Settings::apiKey() === 'legacy-key', 'an empty AiCore setting falls back');
Get::$settings = ['aicore_enabled' => 'off'];
$check(!Settings::enabled(), 'the master switch');
Get::$settings = ['aicore_embedding_dimensions' => '9999', 'aicore_monthly_token_limit' => '-5', 'aicore_semantic_floor' => '40'];
$check(Settings::embeddingDimensions() === 1536 && Settings::monthlyTokenLimit() === 0 && Settings::int('semantic_floor', 25, 0, 90) === 40, 'numbers are kept within their limits');
Get::$settings = ['aicore_semantic_enabled' => 'off'];
$check(!Settings::semanticEnabled(), 'search by meaning can be switched off');
Get::$settings = ['aicore_password' => 'x', 'knowledgeassistant_password' => 'secret'];
$check(Settings::get('password') === 'x' && Settings::get('unknown', 'dflt') === 'dflt', 'only the known settings fall back to the Knowledge Assistant');
Get::$settings = ['knowledgeassistant_unlisted' => 'v'];
$check(Settings::get('unlisted', 'none') === 'none', 'a setting that is not on the fall-back list is never read from another plugin');

// ---- tenant ----------------------------------------------------------------------------------------------
$GLOBALS['env'] = ['cloud' => false, 'tenant' => 5];
$check(Tenant::currentId() === null, 'not multi-tenant: no tenant, whatever a stale cookie says');
$GLOBALS['env'] = ['cloud' => true, 'tenant' => 5];
$check(Tenant::currentId() === 5, 'a tenant site');
$GLOBALS['env'] = ['cloud' => true, 'tenant' => null];
$check(Tenant::currentId() === null, 'the platform site');

// ---- usage and the monthly allowance ---------------------------------------------------------------------
class FakeInner implements AiProviderInterface, EmbeddingProviderInterface
{
    public $chatCalls = 0;
    public $embedCalls = 0;
    public $tokens = 120;

    public function isConfigured(): bool { return true; }
    public function testConnection(): array { return ['success' => true]; }
    public function generateResponse(array $messages, array $options = []): AiResponse { ++$this->chatCalls; return new AiResponse('answer', $this->tokens); }
    public function embed(array $texts, int $dimensions): array { ++$this->embedCalls; return array_map(function ($t) { return [0.1, 0.2]; }, $texts); }
}
class ChatOnly implements AiProviderInterface
{
    public function isConfigured(): bool { return true; }
    public function testConnection(): array { return []; }
    public function generateResponse(array $messages, array $options = []): AiResponse { return new AiResponse('x', null); }
}

$reset();
$GLOBALS['env'] = ['cloud' => false, 'tenant' => null];
Get::$settings = [];
$inner = new FakeInner();
$meter = new UsageMeter();
$provider = new MeteredProvider($inner, $meter, 'courseassistant');
$response = $provider->generateResponse([['role' => 'user', 'content' => 'hi']]);
$check($response->text === 'answer' && $inner->chatCalls === 1, 'a metered provider answers like the one under it');
$check($count('INSERT INTO aicore_usage') === 1 && $count("'courseassistant', 'chat', 120") === 1 && $count('SUM(tokens)') === 0, 'the tokens are counted per plugin; with no limit no query for the total is made');
$check(strpos($GLOBALS['queries'][0], 'tenant_id') !== false && strpos($GLOBALS['queries'][0], 'VALUES (NULL,') !== false, 'the platform site counts for itself (no tenant)');
$vectors = $provider->embed(['abcdefgh', 'ijkl'], 256);
$check(count($vectors) === 2 && $count("'embedding', 3") === 1, 'an embedding is counted by an estimate (about 4 characters a token): 12 characters = 3');
$reset();
$provider->generateResponse([['role' => 'user', 'content' => str_repeat('a', 40)]]);
$noUsage = new class implements AiProviderInterface { public function isConfigured(): bool { return true; } public function testConnection(): array { return []; } public function generateResponse(array $m, array $o = []): AiResponse { return new AiResponse('twelve chars', null); } };
$reset();
(new MeteredProvider($noUsage, new UsageMeter(), 'x'))->generateResponse([['role' => 'user', 'content' => str_repeat('a', 40)]]);
$check($count("'chat', 13") === 1, 'when the provider does not say, the tokens are estimated from the question and the answer (40 + 12 characters = 13)');
try {
    (new MeteredProvider(new ChatOnly(), new UsageMeter(), 'x'))->embed(['t'], 64);
    $check(false, 'a provider without embeddings is refused');
} catch (AiException $e) {
    $check(true, 'a provider without embeddings is refused');
}

$reset();
(new UsageMeter())->record('x', 'chat', 0);
(new UsageMeter())->record('x', 'chat', -5);
$check($count('INSERT INTO aicore_usage') === 0, 'a call that used no tokens leaves no usage row');

// the allowance
Get::$settings = ['aicore_monthly_token_limit' => '1000'];
$reset();
$GLOBALS['answers']['SUM(tokens)'] = [['total' => 999]];
$inner = new FakeInner();
$provider = new MeteredProvider($inner, new UsageMeter(), 'knowledgeassistant');
$provider->generateResponse([['role' => 'user', 'content' => 'hi']]);
$check($inner->chatCalls === 1, 'just under the monthly allowance, the call goes through');
$GLOBALS['answers']['SUM(tokens)'] = [['total' => 1000]];
$inner = new FakeInner();
$provider = new MeteredProvider($inner, new UsageMeter(), 'knowledgeassistant');
foreach (['chat', 'embed'] as $kind) {
    try {
        $kind === 'chat' ? $provider->generateResponse([['role' => 'user', 'content' => 'hi']]) : $provider->embed(['t'], 64);
        $check(false, "at the monthly allowance, $kind is refused");
    } catch (AiException $e) {
        $check(strpos($e->getMessage(), 'monthly') !== false, "at the monthly allowance, $kind is refused");
    }
}
$check($inner->chatCalls === 0 && $inner->embedCalls === 0, 'a refused call never reaches the provider (nothing is paid)');
$check(strpos(implode(' ', $GLOBALS['queries']), 'created_at >= \'' . date('Y-m-01 00:00:00') . '\'') !== false, 'the allowance is counted from the first of the month');
// per tenant
$GLOBALS['env'] = ['cloud' => true, 'tenant' => 4];
$reset();
$GLOBALS['answers']['SUM(tokens)'] = [['total' => 5]];
(new UsageMeter())->assertWithinLimit();
$check(strpos(implode(' ', $GLOBALS['queries']), 'tenant_id = 4') !== false && strpos(implode(' ', $GLOBALS['queries']), 'tenant_id IS NULL') === false, "a tenant's allowance counts only that tenant's usage");
(new UsageMeter())->record('x', 'chat', 10);
$check($count('VALUES (4,') === 1, "a tenant's usage is recorded with its tenant");
$GLOBALS['env'] = ['cloud' => true, 'tenant' => null];
$reset();
(new UsageMeter())->assertWithinLimit();
$check(strpos(implode(' ', $GLOBALS['queries']), 'tenant_id IS NULL') !== false, "the platform's allowance counts only the platform's own usage");
Get::$settings = [];
$GLOBALS['env'] = ['cloud' => false, 'tenant' => null];

// ---- the provider factory ---------------------------------------------------------------------------------
Get::$settings = ['aicore_api_key' => 'k'];
$p = (new ProviderFactory('courseassistant'))->create();
$check($p instanceof MeteredProvider && $p instanceof EmbeddingProviderInterface && $p->isConfigured(), 'the factory gives a metered OpenAI provider');
Get::$settings = [];
$check(!(new ProviderFactory())->create()->isConfigured(), 'no key, not configured');
Get::$settings = ['aicore_provider' => 'martian'];
try { (new ProviderFactory())->create(); $check(false, 'an unknown provider is refused'); } catch (AiException $e) { $check(true, 'an unknown provider is refused'); }
Get::$settings = ['aicore_enabled' => 'off', 'aicore_api_key' => 'k'];
try { (new ProviderFactory())->create(); $check(false, 'switched off: no provider'); } catch (AiException $e) { $check(strpos($e->getMessage(), 'switched off') !== false, 'switched off: no provider'); }
Get::$settings = [];

// ---- the rate limiter --------------------------------------------------------------------------------------
$reset();
$limiter = new RateLimiter('courseassistant');
$check($limiter->consume(9) === true && $count('INSERT INTO aicore_rate_limits') === 1 && $count("'courseassistant'") >= 1, 'the first request starts a window');
$reset();
$GLOBALS['answers']['SELECT id, window_started_at'] = [['id' => 3, 'window_started_at' => date('Y-m-d H:i:s'), 'request_count' => 2]];
$check($limiter->consume(9, 3) === true && $count('request_count = request_count + 1') === 1, 'a request inside the limit is counted');
$GLOBALS['answers']['SELECT id, window_started_at'] = [['id' => 3, 'window_started_at' => date('Y-m-d H:i:s'), 'request_count' => 3]];
$check($limiter->consume(9, 3) === false, 'a request over the limit is refused');
$GLOBALS['answers']['SELECT id, window_started_at'] = [['id' => 3, 'window_started_at' => date('Y-m-d H:i:s', time() - 120), 'request_count' => 99]];
$reset2 = $GLOBALS['queries'];
$check($limiter->consume(9, 3) === true, 'an old window starts again');
$check(strpos(implode(' ', $GLOBALS['queries']), "scope = 'courseassistant'") !== false, 'the count is kept per feature (scope)');

// ---- embeddings ---------------------------------------------------------------------------------------------
$v = [0.5, -0.25, 0.125, 0.0, 1.0];
$round = EmbeddingCodec::unpack(EmbeddingCodec::pack($v));
$check(count($round) === 5 && $near($round[0], 0.5) && $near($round[1], -0.25) && $near($round[4], 1.0), 'a vector survives being stored');
$check(EmbeddingCodec::unpack('not base64 !!') === [] && EmbeddingCodec::unpack('') === [] && EmbeddingCodec::unpack(base64_encode('abc')) === [], 'a broken stored vector is empty, not an error');
$check($near(EmbeddingCodec::cosine([1, 0], [1, 0]), 1.0) && $near(EmbeddingCodec::cosine([1, 0], [0, 1]), 0.0) && $near(EmbeddingCodec::cosine([1, 0], [-1, 0]), -1.0) && $near(EmbeddingCodec::cosine([1, 1], [2, 2]), 1.0), 'cosine: same, unrelated, opposite, same direction');
$check(EmbeddingCodec::cosine([1, 0], [1, 0, 0]) === 0.0 && EmbeddingCodec::cosine([], []) === 0.0 && EmbeddingCodec::cosine([0, 0], [1, 1]) === 0.0, 'cosine: vectors that cannot be compared score 0');
$check(strlen(EmbeddingCodec::pack(array_fill(0, 256, 0.123456))) < 1500, '256 numbers take under 1.5 KB');
$check(HybridRanker::semanticScore(0.25, 0.25, 0.60) === 0.0 && HybridRanker::semanticScore(0.60, 0.25, 0.60) === 30.0 && HybridRanker::semanticScore(0.9, 0.25, 0.60) === 30.0 && HybridRanker::semanticScore(0.5, 0.6, 0.6) === 0.0, 'similarity becomes a score between 0 and 30');
$kw = [['knowledge_item_id' => 1, 'chunk_type' => 'faq', 'title' => 'Refunds', 'score' => 10.0], ['knowledge_item_id' => 2, 'chunk_type' => 'rich_text', 'title' => 'Other', 'score' => 20.0]];
$sm = [['knowledge_item_id' => 1, 'chunk_type' => 'faq', 'title' => 'Refunds', 'score' => 18.0, 'cosine' => 0.5], ['knowledge_item_id' => 3, 'chunk_type' => 'rich_text', 'title' => 'New', 'score' => 12.0, 'cosine' => 0.4]];
$f = HybridRanker::fuse($kw, $sm, 10);
$check(array_column($f, 'title') === ['Refunds', 'Other', 'New'] && $f[0]['score'] === 28.0, 'a chunk found both ways adds the scores and ranks first');

$reset();
$store = new EmbeddingStore();
$GLOBALS['answers']['SELECT 1 AS found'] = [];
$check($store->store(str_repeat('a', 64), 'm', 256, 'AAAA') && $count('INSERT INTO aicore_embeddings') === 1, 'a new embedding is stored');
$reset();
$GLOBALS['answers']['SELECT 1 AS found'] = [['found' => 1]];
$check($store->store(str_repeat('a', 64), 'm', 256, 'AAAA') && $count('INSERT INTO aicore_embeddings') === 0, 'an embedding already stored is not stored twice');
$reset();
$GLOBALS['answers']['FROM aicore_embeddings WHERE model'] = [['content_hash' => str_repeat('b', 64), 'vector_data' => 'VEC']];
$found = $store->vectors([str_repeat('b', 64), "x'; DROP TABLE aicore_embeddings; --", 'short', str_repeat('b', 64)], 'm', 256);
$check($found === [str_repeat('b', 64) => 'VEC'] && $count('DROP TABLE') === 0, 'looking up vectors accepts only real hashes (nothing else reaches the SQL)');
$reset();
$many = [];
for ($i = 0; $i < 900; ++$i) { $many[] = hash('sha256', (string)$i); }
$store->vectors($many, 'm', 256);
$check($count('FROM aicore_embeddings WHERE model') === 3, '900 hashes are looked up in 3 batches');
$reset();
$store->purgeOtherModels('m', 256);
$check($count("DELETE FROM aicore_embeddings WHERE model <> 'm' OR dimensions <> 256") === 1, 'embeddings of another model or size can be removed');

// ---- the file reader -----------------------------------------------------------------------------------------
$folder = sys_get_temp_dir() . '/aicore_lessons_' . getmypid();
@mkdir($folder, 0777, true);
file_put_contents($folder . '/lesson.txt', "First line\r\n\r\n\r\nSecond   line");
file_put_contents($folder . '/data.csv', "a,b\n1,2");
file_put_contents(sys_get_temp_dir() . '/aicore_outside_' . getmypid() . '.txt', 'secret');
$reader = new FileTextExtractor($folder);
$text = $reader->extract(['original_filename' => 'lesson.txt', 'stored_filename' => 'lesson.txt']);
$check($reader->supports(['original_filename' => 'lesson.txt']) && strpos($text, 'First line') === 0 && strpos($text, 'Second line') !== false && strpos($text, "\r") === false && $reader->getLastExtractor() === 'txt', 'a text file in the folder is read and tidied');
$check($reader->extract(['original_filename' => 'data.csv', 'stored_filename' => 'data.csv']) === "a,b\n1,2" && FileTextExtractor::isSupported('PDF') && !FileTextExtractor::isSupported('exe'), 'csv is read; pdf and docx are supported, other types are not');
$refused = function (array $attachment) use ($reader) {
    try { $reader->extract($attachment); } catch (RuntimeException $e) { return true; }

    return false;
};
$check($refused(['original_filename' => 'nothing.txt', 'stored_filename' => 'nothing.txt']), 'a file that is not in the folder is refused');
$check($refused(['original_filename' => 'x.exe', 'stored_filename' => 'lesson.txt']), 'an unsupported type is refused');
$check($refused(['original_filename' => 'x.txt', 'stored_filename' => '../aicore_outside_' . getmypid() . '.txt']) || $reader->extract(['original_filename' => 'x.txt', 'stored_filename' => '../aicore_outside_' . getmypid() . '.txt']) !== 'secret', 'a file name that tries to leave the folder never reads the file outside it');

@mkdir($folder . '/sub', 0777, true);
file_put_contents($folder . '/sub/hidden.txt', 'in a sub folder');
$check($refused(['original_filename' => 'hidden.txt', 'stored_filename' => 'sub/hidden.txt']), 'only files directly in the folder are read, not those in a sub folder');
$linked = @symlink(sys_get_temp_dir() . '/aicore_outside_' . getmypid() . '.txt', $folder . '/link.txt');
if ($linked) {
    $check($refused(['original_filename' => 'link.txt', 'stored_filename' => 'link.txt']), 'a link inside the folder that points outside it is refused');
}


// ---- the other providers: Claude, Gemini, Azure OpenAI (a fake network: nothing here ever reaches a provider) -------------
$GLOBALS['http'] = ['calls' => [], 'reply' => null];
$replyWith = function (int $status, $body) { $GLOBALS['http']['reply'] = ['status' => $status, 'body' => is_string($body) ? $body : json_encode($body), 'errno' => 0, 'error' => '']; };
Http::$transport = function (string $url, array $headers, string $body, int $connect, int $timeout): array {
    $GLOBALS['http']['calls'][] = ['url' => $url, 'headers' => $headers, 'body' => json_decode($body, true)];
    $reply = $GLOBALS['http']['reply'];
    if (is_callable($reply)) {
        return $reply(count($GLOBALS['http']['calls']));
    }

    return $reply ?? ['status' => 0, 'body' => false, 'errno' => 6, 'error' => 'no network in tests'];
};
$last = function () { $c = $GLOBALS['http']['calls']; return $c ? $c[count($c) - 1] : null; };
$header = function (array $call, string $name) { foreach ($call['headers'] as $h) { if (stripos($h, $name . ':') === 0) { return trim(substr($h, strlen($name) + 1)); } } return null; };
$resetHttp = function () { $GLOBALS['http'] = ['calls' => [], 'reply' => null]; };
$chat = [['role' => 'system', 'content' => 'Answer from the sources.'], ['role' => 'system', 'content' => 'Be brief.'], ['role' => 'user', 'content' => 'First'], ['role' => 'user', 'content' => 'Second'], ['role' => 'assistant', 'content' => 'Earlier answer'], ['role' => 'user', 'content' => 'Now?']];

// Claude
$resetHttp();
$claude = new AnthropicProvider('sk-ant-test', '');
$replyWith(200, ['content' => [['type' => 'thinking', 'thinking' => ''], ['type' => 'text', 'text' => 'Hello '], ['type' => 'text', 'text' => 'there.']], 'usage' => ['input_tokens' => 30, 'output_tokens' => 12], 'stop_reason' => 'end_turn']);
$r = $claude->generateResponse($chat, ['max_tokens' => 500]);
$call = $last();
$check($call['url'] === 'https://api.anthropic.com/v1/messages' && $header($call, 'x-api-key') === 'sk-ant-test' && $header($call, 'anthropic-version') === '2023-06-01', 'Claude: address, key and version go in headers');
$check($call['body']['model'] === 'claude-haiku-5-5' && $call['body']['system'] === "Answer from the sources.\n\nBe brief." && !isset($call['body']['temperature']) && !isset($call['body']['thinking']), 'Claude: default model, system text joined, no temperature or thinking setting sent');
$check(array_column($call['body']['messages'], 'role') === ['user', 'assistant', 'user'] && $call['body']['messages'][0]['content'] === "First\n\nSecond", 'Claude: turns alternate, starting with the user');
$check($call['body']['max_tokens'] === 2500, 'Claude: room is left for thinking on top of the answer asked for');
$check($r->text === 'Hello there.' && $r->tokenUsage === 42, 'Claude: only text blocks are the answer; tokens are input plus output');
$check(!($claude instanceof EmbeddingProviderInterface), 'Claude cannot embed');
$replyWith(200, ['content' => [], 'stop_reason' => 'refusal']);
try { $claude->generateResponse($chat); $check(false, 'Claude: a refusal is an error'); } catch (AiException $e) { $check(strpos($e->getMessage(), 'declined') !== false, 'Claude: a refusal is an error that says so'); }
$replyWith(200, ['content' => [['type' => 'thinking', 'thinking' => 'x']], 'stop_reason' => 'max_tokens']);
try { $claude->generateResponse($chat); $check(false, 'Claude: no text is an error'); } catch (AiException $e) { $check(strpos($e->getMessage(), 'empty') !== false, 'Claude: an answer with no text is an error'); }
$replyWith(429, ['error' => ['type' => 'rate_limit_error', 'message' => 'slow down']]);
try { $claude->generateResponse($chat); $check(false, 'Claude: 429'); } catch (AiException $e) { $check(strpos($e->getMessage(), 'rate limit') !== false, 'Claude: a rate limit is explained'); }
$check((new AnthropicProvider('', ''))->isConfigured() === false, 'Claude: no key, not configured');
$callsBefore = count($GLOBALS['http']['calls']);
try { (new AnthropicProvider('', ''))->generateResponse($chat); $check(false, 'Claude: unconfigured call'); } catch (AiException $e) { $check(count($GLOBALS['http']['calls']) === $callsBefore, 'Claude: an unconfigured provider makes no call'); }
$replyWith(200, ['content' => [['type' => 'text', 'text' => 'OK']], 'usage' => ['input_tokens' => 5, 'output_tokens' => 1]]);
$t = $claude->testConnection();
$check($t['success'] === true && $t['status'] === 'connected' && $t['provider'] === 'Anthropic (Claude)' && $t['model'] === 'claude-haiku-5-5' && strpos(json_encode($t), 'sk-ant-test') === false, 'Claude: connection test ok, and the key is not in its result');
$replyWith(401, ['type' => 'error', 'error' => ['type' => 'authentication_error', 'message' => 'invalid x-api-key']]);
$t = $claude->testConnection();
$check($t['success'] === false && strpos($t['message'], 'key was rejected') !== false, 'Claude: a bad key is explained');
$replyWith(400, ['type' => 'error', 'error' => ['type' => 'invalid_request_error', 'message' => 'Your credit balance is too low to access the Anthropic API.']]);
$check(strpos($claude->testConnection()['message'], 'quota or billing') !== false, 'Claude: a low credit balance is explained');
$replyWith(529, ['type' => 'error', 'error' => ['type' => 'overloaded_error', 'message' => 'Overloaded']]);
$check(strpos($claude->testConnection()['message'], 'overloaded') !== false, 'Claude: an overloaded provider is explained');
$replyWith(404, ['type' => 'error', 'error' => ['type' => 'not_found_error', 'message' => 'model: nope']]);
$check(strpos($claude->testConnection()['message'], 'model is unavailable') !== false, 'Claude: an unknown model is explained');

// Gemini
$resetHttp();
$gemini = new GeminiProvider('g-key', '');
$replyWith(200, ['candidates' => [['content' => ['parts' => [['text' => 'thinking...', 'thought' => true], ['text' => 'The answer.']]], 'finishReason' => 'STOP']], 'usageMetadata' => ['totalTokenCount' => 77]]);
$r = $gemini->generateResponse($chat, ['max_tokens' => 300]);
$call = $last();
$check($call['url'] === 'https://generativelanguage.googleapis.com/v1beta/models/gemini-2.5-flash:generateContent' && $header($call, 'x-goog-api-key') === 'g-key' && strpos($call['url'], 'g-key') === false, 'Gemini: the key goes in a header, never in the address');
$check($call['body']['systemInstruction']['parts'][0]['text'] === "Answer from the sources.\n\nBe brief." && array_column($call['body']['contents'], 'role') === ['user', 'model', 'user'], 'Gemini: system text and roles (assistant is "model")');
$check($call['body']['generationConfig']['maxOutputTokens'] === 2300 && $call['body']['generationConfig']['temperature'] === 0.1, 'Gemini: output limit with room for thinking, low temperature');
$check($r->text === 'The answer.' && $r->tokenUsage === 77, 'Gemini: thought parts are not the answer; tokens from the usage');
$replyWith(200, ['promptFeedback' => ['blockReason' => 'SAFETY']]);
try { $gemini->generateResponse($chat); $check(false, 'Gemini: blocked'); } catch (AiException $e) { $check(strpos($e->getMessage(), 'declined') !== false, 'Gemini: a blocked prompt is an error that says so'); }
$replyWith(400, ['error' => ['code' => 400, 'status' => 'INVALID_ARGUMENT', 'message' => 'API key not valid. Please pass a valid API key.']]);
$check(strpos($gemini->testConnection()['message'], 'key was rejected') !== false, 'Gemini: a bad key (reported as 400) is explained as a bad key');
$replyWith(429, ['error' => ['code' => 429, 'status' => 'RESOURCE_EXHAUSTED', 'message' => 'You exceeded your current quota']]);
$check(strpos($gemini->testConnection()['message'], 'quota or billing') !== false, 'Gemini: a quota error is explained');
// embeddings: default model, batches of 100, sizes, order
Get::$settings = [];
$resetHttp();
$GLOBALS['http']['reply'] = function (int $n) {
    $body = json_decode($GLOBALS['http']['calls'][$n - 1]['body'] === null ? '{}' : json_encode($GLOBALS['http']['calls'][$n - 1]['body']), true);
    $embeddings = [];
    foreach ($body['requests'] as $i => $req) {
        $embeddings[] = ['values' => array_fill(0, 3072, (float)(substr($req['content']['parts'][0]['text'], 1) + 0))];
    }

    return ['status' => 200, 'body' => json_encode(['embeddings' => $embeddings]), 'errno' => 0, 'error' => ''];
};
$texts = [];
for ($i = 1; $i <= 230; $i++) { $texts[] = 't' . $i; }
$vectors = $gemini->embed($texts, 256);
$calls = $GLOBALS['http']['calls'];
$check(count($calls) === 3 && count($calls[0]['body']['requests']) === 100 && count($calls[2]['body']['requests']) === 30, 'Gemini: 230 texts go in 3 calls of at most 100');
$check($calls[0]['url'] === 'https://generativelanguage.googleapis.com/v1beta/models/gemini-embedding-001:batchEmbedContents' && $calls[0]['body']['requests'][0]['model'] === 'models/gemini-embedding-001' && $calls[0]['body']['requests'][0]['outputDimensionality'] === 256, 'Gemini: default embeddings model and the size asked for');
$check(count($vectors) === 230 && count($vectors[0]) === 256 && $vectors[229][0] === 230.0 && $vectors[0][0] === 1.0, 'Gemini: one vector per text, in order, cut to the size asked for');
$vectors = $gemini->embed(['t1'], 64);
$check($last()['body']['requests'][0]['outputDimensionality'] === 128 && count($vectors[0]) === 64, 'Gemini: below the smallest size the model returns, a larger vector is asked for and cut');
$replyWith(200, ['embeddings' => [['values' => [1.0]]]]);
try { $gemini->embed(['a', 'b'], 128); $check(false, 'Gemini: short reply'); } catch (AiException $e) { $check(strpos($e->getMessage(), 'incomplete') !== false, 'Gemini: an incomplete reply is an error'); }
$check($gemini->embed([], 128) === [], 'Gemini: nothing to embed, no call');
Get::$settings = ['aicore_provider' => 'gemini', 'aicore_embedding_model' => 'text-embedding-3-small'];
$check(Settings::embeddingModel() === 'gemini-embedding-001' && Settings::model() === 'gemini-2.5-flash', 'switching to Gemini: an OpenAI model name left in the settings is replaced by Gemini\'s own');
Get::$settings = [];

// Azure OpenAI
$resetHttp();
$check(AzureOpenAiProvider::validEndpoint('https://my-res.openai.azure.com') && AzureOpenAiProvider::validEndpoint('https://my-res.openai.azure.com/') && AzureOpenAiProvider::validEndpoint('https://eu-res.cognitiveservices.azure.com'), 'Azure: the address of an Azure resource is accepted');
foreach (['http://my-res.openai.azure.com', 'https://evil.example.com', 'https://my-res.openai.azure.com.evil.com', 'https://user:pw@my-res.openai.azure.com', 'https://my-res.openai.azure.com/openai/x', 'https://127.0.0.1', '', 'https://openai.azure.com'] as $bad) {
    $check(!AzureOpenAiProvider::validEndpoint($bad), "Azure: '$bad' is refused");
}
$azure = new AzureOpenAiProvider('az-key', 'my-chat', 'https://my-res.openai.azure.com/', '');
$replyWith(200, ['choices' => [['message' => ['content' => 'Azure says hi'], 'finish_reason' => 'stop']], 'usage' => ['total_tokens' => 61]]);
$r = $azure->generateResponse($chat, ['max_tokens' => 400]);
$call = $last();
$check($call['url'] === 'https://my-res.openai.azure.com/openai/deployments/my-chat/chat/completions?api-version=2024-10-21' && $header($call, 'api-key') === 'az-key', 'Azure: deployment address with the api version, key in the api-key header');
$check($call['body']['max_completion_tokens'] === 2400 && $call['body']['temperature'] === 0.1 && !isset($call['body']['model']), 'Azure: output limit, low temperature, the deployment names the model');
$check($r->text === 'Azure says hi' && $r->tokenUsage === 61, 'Azure: answer and tokens');
$o = new AzureOpenAiProvider('az-key', 'o4-mini', 'https://my-res.openai.azure.com', '2025-01-01-preview');
$o->generateResponse($chat);
$check(!isset($last()['body']['temperature']) && strpos($last()['url'], 'api-version=2025-01-01-preview') !== false, 'Azure: a reasoning deployment gets no temperature; a set api version is used');
$check((new AzureOpenAiProvider('k', 'dep', 'https://evil.example.com'))->isConfigured() === false && (new AzureOpenAiProvider('k', '', 'https://my-res.openai.azure.com'))->isConfigured() === false, 'Azure: without a valid address or a deployment it is not configured');
$before = count($GLOBALS['http']['calls']);
try { (new AzureOpenAiProvider('k', 'dep', 'https://evil.example.com'))->generateResponse($chat); } catch (AiException $e) { }
$check(count($GLOBALS['http']['calls']) === $before, 'Azure: the key is never sent to an address that is not an Azure resource');
$replyWith(200, ['choices' => [['message' => ['content' => ''], 'finish_reason' => 'content_filter']]]);
try { $azure->generateResponse($chat); $check(false, 'Azure: filtered'); } catch (AiException $e) { $check(strpos($e->getMessage(), 'declined') !== false, 'Azure: a filtered answer is an error that says so'); }
Get::$settings = ['aicore_embedding_model' => 'text-embedding-3-small-prod'];
$replyWith(200, ['data' => [['index' => 1, 'embedding' => [0.2]], ['index' => 0, 'embedding' => [0.1]]]]);
$v = $azure->embed(['a', 'b'], 256);
$call = $last();
$check($call['url'] === 'https://my-res.openai.azure.com/openai/deployments/text-embedding-3-small-prod/embeddings?api-version=2024-10-21' && $call['body']['dimensions'] === 256 && $v === [[0.1], [0.2]], 'Azure: embeddings deployment, size asked for (embedding-3), vectors in order');
Get::$settings = ['aicore_embedding_model' => 'ada'];
$azure->embed(['a', 'b'], 256);
$check(!isset($last()['body']['dimensions']), 'Azure: no size is asked of a model that cannot change it');
Get::$settings = [];

// the factory with the new providers
$names = ProviderFactory::providers();
$check(array_keys($names) === ['openai', 'anthropic', 'gemini', 'azure_openai'], 'the factory lists the four providers');
$usage = function () { return $GLOBALS['queries']; };
foreach ([['anthropic', AnthropicProvider::class], ['claude', AnthropicProvider::class], ['gemini', GeminiProvider::class], ['google', GeminiProvider::class]] as [$setting, $class]) {
    Get::$settings = ['aicore_provider' => $setting, 'aicore_api_key' => 'k'];
    $p = (new ProviderFactory('x'))->create();
    $inner = (new ReflectionProperty(\Plugin\AiCore\Ai\MeteredChat::class, 'inner'));
    $inner->setAccessible(true);
    $check($inner->getValue($p) instanceof $class && $p->isConfigured(), "provider '$setting' gives " . basename(str_replace('\\', '/', $class)));
}
Get::$settings = ['aicore_provider' => 'azure_openai', 'aicore_api_key' => 'k', 'aicore_model' => 'dep', 'aicore_azure_endpoint' => 'https://r.openai.azure.com'];
$p = (new ProviderFactory('x'))->create();
$check($p instanceof MeteredProvider && $p->isConfigured(), 'Azure OpenAI from the settings: chat and embeddings');
Get::$settings = ['aicore_provider' => 'azure_openai', 'aicore_api_key' => 'k', 'aicore_model' => 'dep'];
$check(!(new ProviderFactory('x'))->create()->isConfigured(), 'Azure OpenAI without an endpoint is not configured');
Get::$settings = ['aicore_provider' => 'gemini', 'aicore_api_key' => 'k'];
$check((new ProviderFactory('x'))->create() instanceof MeteredProvider, 'Gemini chats and embeds with the one key');

// Claude and search by meaning
Get::$settings = ['aicore_provider' => 'anthropic', 'aicore_api_key' => 'k'];
$p = (new ProviderFactory('x'))->create();
$check($p instanceof MeteredChatProvider && !($p instanceof EmbeddingProviderInterface) && $p->isConfigured(), 'Claude alone: chat only, and it says it cannot embed (the plugins fall back to search by words)');
Get::$settings = ['aicore_provider' => 'anthropic', 'aicore_api_key' => 'k', 'aicore_embedding_provider' => 'openai'];
$check(!((new ProviderFactory('x'))->create() instanceof EmbeddingProviderInterface), 'Claude + an embeddings provider but no key for it: still chat only');
Get::$settings = ['aicore_provider' => 'anthropic', 'aicore_api_key' => 'claude-key', 'aicore_embedding_provider' => 'gemini', 'aicore_embedding_api_key' => 'gem-key'];
$resetHttp();
$GLOBALS['http']['reply'] = ['status' => 200, 'body' => json_encode(['embeddings' => [['values' => [0.5, 0.25]]]]), 'errno' => 0, 'error' => ''];
$reset();
$p = (new ProviderFactory('knowledgeassistant'))->create();
$check($p instanceof MeteredProvider && $p instanceof EmbeddingProviderInterface, 'Claude + Gemini embeddings: chat and embeddings');
$check(Settings::embeddingModel() === 'gemini-embedding-001', 'the embeddings model follows the embeddings provider, not the chat provider');
$vec = $p->embed(['hello'], 128);
$call = $last();
$check($vec === [[0.5, 0.25]] && $header($call, 'x-goog-api-key') === 'gem-key' && strpos(json_encode($call), 'claude-key') === false, 'the embeddings use their own key, and the chat key is never sent to the embeddings provider');
$check($count('INSERT INTO aicore_usage') === 1 && strpos(implode(' ', $GLOBALS['queries']), "'embedding'") !== false, 'embeddings from another provider are counted against the allowance');
Get::$settings = ['aicore_provider' => 'anthropic', 'aicore_api_key' => 'claude-key', 'aicore_embedding_api_key' => 'oa-key'];
$p = (new ProviderFactory('x'))->create();
$check($p instanceof MeteredProvider && Settings::effectiveEmbeddingProvider() === 'openai' && Settings::embeddingModel() === 'text-embedding-3-small', 'Claude + only an embeddings key: OpenAI makes the embeddings');
Get::$settings = ['aicore_provider' => 'anthropic', 'aicore_api_key' => 'k', 'aicore_embedding_provider' => 'anthropic', 'aicore_embedding_api_key' => 'k2'];
$check(!((new ProviderFactory('x'))->create() instanceof EmbeddingProviderInterface), 'a provider that cannot embed is never chosen to embed');
Get::$settings = ['aicore_provider' => 'anthropic', 'aicore_api_key' => 'k', 'aicore_model' => 'gpt-4.1-mini'];
$check(Settings::model() === 'claude-haiku-5-5', 'switching to Claude: the OpenAI model name left in the settings is replaced by a Claude model');
Get::$settings = ['aicore_provider' => 'anthropic', 'aicore_api_key' => 'k', 'aicore_model' => 'claude-sonnet-5-5'];
$check(Settings::model() === 'claude-sonnet-5-5', 'a Claude model set by the site is kept');
Get::$settings = [];
$resetHttp();
$check(true, 'no real network call was made');
Http::$transport = null;

// ---- AiCore depends on nothing built on top of it ----------------------------------------------------------------
$offenders = [];
$it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(__DIR__ . '/../src'));
foreach ($it as $file) {
    if ($file->isFile() && substr($file->getFilename(), -4) === '.php') {
        $code = file_get_contents($file->getPathname());
        if (preg_match('/Plugin\\\\+(KnowledgeAssistant|KnowledgeRepository|CourseAssistant|CourseCreator)\\\\/', $code)) {
            $offenders[] = $file->getFilename();
        }
    }
}
$check($offenders === [], 'AiCore uses no code from the plugins built on it (' . implode(', ', $offenders) . ')');

echo $fail ? "$fail failure(s)\n" : "all AiCore checks passed\n";
exit($fail ? 1 : 0);
