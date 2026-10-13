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
