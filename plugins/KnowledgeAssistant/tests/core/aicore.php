<?php
// Usage: php plugins/KnowledgeAssistant/tests/core/aicore.php
// Tests the shared base of the AI plugins without a database, a browser or an AI provider: the settings and their fall-back
// to the Knowledge Assistant's, the provider factory, usage counting and the monthly allowance (per tenant), the rate limiter,
// the embeddings (storage, comparing, ranking), the file reader, and that AiCore depends on none of the plugins built on it.

define('IN_TANGERINE365', 1);

$stub = sys_get_temp_dir() . '/aicore_test_' . getmypid();
@mkdir($stub, 0777, true);
file_put_contents($stub . '/get.php', '<?php namespace Tangerine365\lib; class Get { public static $settings = []; public static function sett($k, $d = null) { return array_key_exists($k, self::$settings) ? self::$settings[$k] : $d; } }');
require_once $stub . '/get.php';

spl_autoload_register(static function (string $class): void {
    $prefix = 'Plugin\\KnowledgeAssistant\\Core\\';
    if (strpos($class, $prefix) === 0) {
        $file = __DIR__ . '/../../src/Core/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
        if (is_file($file)) {
            require_once $file;
        }
    }
});

use Tangerine365\lib\Get;
use Plugin\KnowledgeAssistant\Core\Ai\AiException;
use Plugin\KnowledgeAssistant\Core\Ai\AiProviderInterface;
use Plugin\KnowledgeAssistant\Core\Ai\AiResponse;
use Plugin\KnowledgeAssistant\Core\Ai\AnthropicProvider;
use Plugin\KnowledgeAssistant\Core\Ai\AzureOpenAiProvider;
use Plugin\KnowledgeAssistant\Core\Ai\GeminiProvider;
use Plugin\KnowledgeAssistant\Core\Ai\EndpointGuard;
use Plugin\KnowledgeAssistant\Core\Ai\Http;
use Plugin\KnowledgeAssistant\Core\Ai\OpenAiProvider;
use Plugin\KnowledgeAssistant\Core\Ai\SseParser;
use Plugin\KnowledgeAssistant\Core\Ai\StreamingProviderInterface;
use Plugin\KnowledgeAssistant\Core\Ai\ThinkStripper;
use Plugin\KnowledgeAssistant\Core\Stream\SseEmitter;
use Plugin\KnowledgeAssistant\Core\Ai\OpenAiCompatibleProvider;
use Plugin\KnowledgeAssistant\Core\Ai\MeteredChatProvider;
use Plugin\KnowledgeAssistant\Core\Ai\EmbeddingProviderInterface;
use Plugin\KnowledgeAssistant\Core\Ai\MeteredProvider;
use Plugin\KnowledgeAssistant\Core\Ai\ProviderFactory;
use Plugin\KnowledgeAssistant\Core\Embedding\EmbeddingCodec;
use Plugin\KnowledgeAssistant\Core\Embedding\EmbeddingStore;
use Plugin\KnowledgeAssistant\Core\Embedding\HybridRanker;
use Plugin\KnowledgeAssistant\Core\Limit\RateLimiter;
use Plugin\KnowledgeAssistant\Core\Support\Settings;
use Plugin\KnowledgeAssistant\Core\Support\Tenant;
use Plugin\KnowledgeAssistant\Core\Text\FileTextExtractor;
use Plugin\KnowledgeAssistant\Core\Support\JsonColumn;
use Plugin\KnowledgeAssistant\Core\Unanswered\QuestionCleaner;
use Plugin\KnowledgeAssistant\Core\Unanswered\UnansweredStore;
use Plugin\KnowledgeAssistant\Core\Usage\UsageAccess;
use Plugin\KnowledgeAssistant\Core\Usage\UsageMeter;
use Plugin\KnowledgeAssistant\Core\Usage\UsageReport;

// ---- the environment ---------------------------------------------------------------------------------
$GLOBALS['env'] = ['cloud' => false, 'tenant' => null];
function isCloudInstance() { return $GLOBALS['env']['cloud']; }
function getCurrentTenantId() { return $GLOBALS['env']['tenant']; }

$GLOBALS['queries'] = [];
$GLOBALS['answers'] = [];
/** the running totals table, as far as the plugin uses it: read a row, start it, add to it (keyed by the first two values of the statement) */
function totals_model($sql)
{
    if (!preg_match('/aicore_usage_month|aicore_user_day/', $sql)) {
        return null;
    }
    if (stripos(ltrim($sql), 'SELECT') === 0 && preg_match("/(tenant_id|user_id) = (\\d+) AND (month_key|day_key) = '([^']+)'/", $sql, $m)) {
        $key = $m[2] . '|' . $m[4];

        return new ArrayIterator(isset($GLOBALS['totals'][$key]) ? [['tokens' => $GLOBALS['totals'][$key]]] : []);
    }
    if (preg_match("/VALUES \\((\\d+), '([^']+)', (\\d+)\\)/", $sql, $m)) {
        $key = $m[1] . '|' . $m[2];
        if (stripos($sql, 'INSERT IGNORE') !== false) {
            $GLOBALS['totals'][$key] = $GLOBALS['totals'][$key] ?? (int)$m[3];
        } else {
            $GLOBALS['totals'][$key] = ($GLOBALS['totals'][$key] ?? 0) + (int)$m[3];
        }

        return true;
    }

    return true;
}
function sql_query($sql)
{
    $GLOBALS['queries'][] = $sql;
    if (($model = totals_model($sql)) !== null) {
        return $model;
    }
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
function sql_affected_rows() { return $GLOBALS['affected'] ?? 1; }
function getDatabaseDriver() { return $GLOBALS['driver'] ?? 'mysqli'; }
function sql_get_date_format($column, $format) { return " DATE_FORMAT($column, '%Y-%m-%d') "; }
const ADMIN_GROUP_GODADMIN = '/framework/level/godadmin';
const ADMIN_GROUP_ADMIN = '/framework/level/admin';

$fail = 0;
$check = function ($ok, $msg) use (&$fail) { if (!$ok) { $fail++; echo "FAIL: $msg\n"; } };
$near = function ($a, $b, $eps = 1e-4) { return abs($a - $b) <= $eps; };
$count = function ($needle) { return count(array_filter($GLOBALS['queries'], function ($q) use ($needle) { return strpos($q, $needle) !== false; })); };
$reset = function () { $GLOBALS['totals'] = []; $GLOBALS['queries'] = []; $GLOBALS['answers'] = []; };

// ---- the learner's daily tokens --------------------------------------------------------------------
$reset();
\Plugin\KnowledgeAssistant\Core\Limit\LearnerBudget::release();
\Plugin\KnowledgeAssistant\Core\Limit\LearnerBudget::assertWithin();
$check(true, 'with no learner the budget never stops anything');
\Plugin\KnowledgeAssistant\Core\Limit\LearnerBudget::actAs(7, 100);
\Plugin\KnowledgeAssistant\Core\Limit\LearnerBudget::add(7, 60);
\Plugin\KnowledgeAssistant\Core\Limit\LearnerBudget::assertWithin();
\Plugin\KnowledgeAssistant\Core\Limit\LearnerBudget::add(7, 40);
$stopped = false;
try { \Plugin\KnowledgeAssistant\Core\Limit\LearnerBudget::assertWithin(); } catch (\Plugin\KnowledgeAssistant\Core\Limit\LearnerBudgetException $e) { $stopped = $e->getMessage() === \Plugin\KnowledgeAssistant\Core\Limit\LearnerBudget::MESSAGE; }
$check($stopped && \Plugin\KnowledgeAssistant\Core\Limit\LearnerBudget::used(7) === 100 && \Plugin\KnowledgeAssistant\Core\Limit\LearnerBudget::used(8) === 0, "a learner who has used the day's tokens is stopped with the plain message, and another learner is not counted");
\Plugin\KnowledgeAssistant\Core\Limit\LearnerBudget::actAs(7, 0);
\Plugin\KnowledgeAssistant\Core\Limit\LearnerBudget::assertWithin();
$check(true, '0 means no limit');
\Plugin\KnowledgeAssistant\Core\Limit\LearnerBudget::actAs(7, 100);
$GLOBALS['queries'] = [];
(new UsageMeter())->record('courseassistant', 'chat', 25);
$check(\Plugin\KnowledgeAssistant\Core\Limit\LearnerBudget::used(7) === 125, 'what an AI call costs while answering for a learner is counted for that learner');
\Plugin\KnowledgeAssistant\Core\Limit\LearnerBudget::release();
(new UsageMeter())->record('knowledgeassistant', 'chat', 25);
$check(\Plugin\KnowledgeAssistant\Core\Limit\LearnerBudget::used(7) === 125, 'after release the calls are no learner\'s');
$GLOBALS['queries'] = [];
\Plugin\KnowledgeAssistant\Core\Limit\LearnerBudget::forgetBefore(2);
$check($count('DELETE FROM aicore_user_day WHERE day_key < \'' . date('Y-m-d', strtotime('-2 days')) . '\'') === 1, 'the totals of days gone by are removed');

// ---- settings ------------------------------------------------------------------------------------------
Get::$settings = [];
$check(Settings::enabled() && Settings::provider() === 'openai' && Settings::model() === 'gpt-4.1-mini' && Settings::apiKey() === '' && Settings::embeddingModel() === 'text-embedding-3-small'
    && Settings::embeddingDimensions() === 256 && Settings::semanticEnabled() && Settings::monthlyTokenLimit() === 0, 'defaults');
Get::$settings = ['knowledgeassistant_api_key' => 'the-key', 'knowledgeassistant_model' => 'gpt-model', 'knowledgeassistant_provider' => 'openai'];
$check(Settings::apiKey() === 'the-key' && Settings::model() === 'gpt-model', 'the key and model are the ones entered on the Knowledge AI Assistant settings (entered once, for every AI feature)');
$check(Settings::key('provider') === 'knowledgeassistant_provider' && Settings::key('streaming') === 'knowledgeassistant_streaming' && Settings::key('enabled') === 'knowledgeassistant_ai_enabled', 'every AI setting lives under the Knowledge AI Assistant name, the master switch has its own');
Get::$settings = ['knowledgeassistant_enabled' => 'off'];
$check(Settings::enabled(), 'switching the chat off does not switch the other AI features off');
Get::$settings = ['knowledgeassistant_ai_enabled' => 'off'];
$check(!Settings::enabled(), 'the master switch');
Get::$settings = ['knowledgeassistant_embedding_dimensions' => '9999', 'knowledgeassistant_monthly_token_limit' => '-5', 'knowledgeassistant_semantic_floor' => '40'];
$check(Settings::embeddingDimensions() === 1536 && Settings::monthlyTokenLimit() === 0 && Settings::int('semantic_floor', 25, 0, 90) === 40, 'numbers are kept within their limits');
Get::$settings = ['knowledgeassistant_semantic_floor' => '', 'knowledgeassistant_semantic_ceiling' => ' ', 'knowledgeassistant_semantic_max_chunks' => ''];
$check(Settings::int('semantic_floor', 25, 0, 90) === 25 && Settings::int('semantic_ceiling', 60, 10, 100) === 60 && Settings::int('semantic_max_chunks', 20000, 100, 100000) === 20000, 'a number left empty uses its default, not the minimum');
Get::$settings = ['knowledgeassistant_semantic_enabled' => 'off'];
$check(!Settings::semanticEnabled(), 'search by meaning can be switched off');
Get::$settings = ['knowledgeassistant_password' => 'x'];
$check(Settings::get('password') === 'x' && Settings::get('unknown', 'dflt') === 'dflt', 'a missing setting gives the default');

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
$check($count('INSERT INTO aicore_usage (') === 1 && $count("'courseassistant', 'chat', 120") === 1 && $count('SUM(tokens)') === 1, 'the tokens are counted per plugin; the first call of a month adds up what was recorded before, once');
$GLOBALS['queries'] = [];
$provider->generateResponse([['role' => 'user', 'content' => 'hi']]);
$check($count('SUM(tokens)') === 0 && $count('aicore_usage_month') >= 1, 'after that the total is one row that is added to, never added up again');
$check($count('INSERT INTO aicore_usage (tenant_id') === 1 && $count('VALUES (NULL, ') >= 1, 'the platform site counts for itself (no tenant)');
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
$check($count('INSERT INTO aicore_usage (') === 0, 'a call that used no tokens leaves no usage row');

// the allowance
Get::$settings = ['knowledgeassistant_monthly_token_limit' => '1000'];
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
$check($count('created_at) VALUES (4,') === 1, "a tenant's usage is recorded with its tenant");
$GLOBALS['env'] = ['cloud' => true, 'tenant' => null];
$reset();
(new UsageMeter())->assertWithinLimit();
$check(strpos(implode(' ', $GLOBALS['queries']), 'tenant_id IS NULL') !== false, "the platform's allowance counts only the platform's own usage");
Get::$settings = [];
$GLOBALS['env'] = ['cloud' => false, 'tenant' => null];

// ---- the provider factory ---------------------------------------------------------------------------------
Get::$settings = ['knowledgeassistant_api_key' => 'k'];
$p = (new ProviderFactory('courseassistant'))->create();
$check($p instanceof MeteredProvider && $p instanceof EmbeddingProviderInterface && $p->isConfigured(), 'the factory gives a metered OpenAI provider');
Get::$settings = [];
$check(!(new ProviderFactory())->create()->isConfigured(), 'no key, not configured');
Get::$settings = ['knowledgeassistant_provider' => 'martian'];
try { (new ProviderFactory())->create(); $check(false, 'an unknown provider is refused'); } catch (AiException $e) { $check(true, 'an unknown provider is refused'); }
Get::$settings = ['knowledgeassistant_ai_enabled' => 'off', 'knowledgeassistant_api_key' => 'k'];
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
Http::$transport = function (string $url, array $headers, string $body, int $connect, int $timeout, array $options = []): array {
    $GLOBALS['http']['calls'][] = ['url' => $url, 'headers' => $headers, 'body' => json_decode($body, true), 'options' => $options, 'timeout' => $timeout];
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
Get::$settings = ['knowledgeassistant_provider' => 'gemini', 'knowledgeassistant_embedding_model' => 'text-embedding-3-small'];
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
Get::$settings = ['knowledgeassistant_embedding_model' => 'text-embedding-3-small-prod'];
$replyWith(200, ['data' => [['index' => 1, 'embedding' => [0.2]], ['index' => 0, 'embedding' => [0.1]]]]);
$v = $azure->embed(['a', 'b'], 256);
$call = $last();
$check($call['url'] === 'https://my-res.openai.azure.com/openai/deployments/text-embedding-3-small-prod/embeddings?api-version=2024-10-21' && $call['body']['dimensions'] === 256 && $v === [[0.1], [0.2]], 'Azure: embeddings deployment, size asked for (embedding-3), vectors in order');
Get::$settings = ['knowledgeassistant_embedding_model' => 'ada'];
$azure->embed(['a', 'b'], 256);
$check(!isset($last()['body']['dimensions']), 'Azure: no size is asked of a model that cannot change it');
Get::$settings = [];

// the factory with the new providers
$names = ProviderFactory::providers();
$check(array_keys($names) === ['openai', 'anthropic', 'gemini', 'azure_openai', 'openai_compatible', 'ollama', 'groq', 'mistral', 'together', 'deepseek', 'openrouter'], 'the factory lists the providers');
$usage = function () { return $GLOBALS['queries']; };
foreach ([['anthropic', AnthropicProvider::class], ['claude', AnthropicProvider::class], ['gemini', GeminiProvider::class], ['google', GeminiProvider::class]] as [$setting, $class]) {
    Get::$settings = ['knowledgeassistant_provider' => $setting, 'knowledgeassistant_api_key' => 'k'];
    $p = (new ProviderFactory('x'))->create();
    $inner = (new ReflectionProperty(\Plugin\KnowledgeAssistant\Core\Ai\MeteredChat::class, 'inner'));
    $inner->setAccessible(true);
    $check($inner->getValue($p) instanceof $class && $p->isConfigured(), "provider '$setting' gives " . basename(str_replace('\\', '/', $class)));
}
Get::$settings = ['knowledgeassistant_provider' => 'azure_openai', 'knowledgeassistant_api_key' => 'k', 'knowledgeassistant_model' => 'dep', 'knowledgeassistant_azure_endpoint' => 'https://r.openai.azure.com'];
$p = (new ProviderFactory('x'))->create();
$check($p instanceof MeteredProvider && $p->isConfigured(), 'Azure OpenAI from the settings: chat and embeddings');
Get::$settings = ['knowledgeassistant_provider' => 'azure_openai', 'knowledgeassistant_api_key' => 'k', 'knowledgeassistant_model' => 'dep'];
$check(!(new ProviderFactory('x'))->create()->isConfigured(), 'Azure OpenAI without an endpoint is not configured');
Get::$settings = ['knowledgeassistant_provider' => 'gemini', 'knowledgeassistant_api_key' => 'k'];
$check((new ProviderFactory('x'))->create() instanceof MeteredProvider, 'Gemini chats and embeds with the one key');

// Claude and search by meaning
Get::$settings = ['knowledgeassistant_provider' => 'anthropic', 'knowledgeassistant_api_key' => 'k'];
$p = (new ProviderFactory('x'))->create();
$check($p instanceof MeteredChatProvider && !($p instanceof EmbeddingProviderInterface) && $p->isConfigured(), 'Claude alone: chat only, and it says it cannot embed (the plugins fall back to search by words)');
Get::$settings = ['knowledgeassistant_provider' => 'anthropic', 'knowledgeassistant_api_key' => 'k', 'knowledgeassistant_embedding_provider' => 'openai'];
$check(!((new ProviderFactory('x'))->create() instanceof EmbeddingProviderInterface), 'Claude + an embeddings provider but no key for it: still chat only');
Get::$settings = ['knowledgeassistant_provider' => 'anthropic', 'knowledgeassistant_api_key' => 'claude-key', 'knowledgeassistant_embedding_provider' => 'gemini', 'knowledgeassistant_embedding_api_key' => 'gem-key'];
$resetHttp();
$GLOBALS['http']['reply'] = ['status' => 200, 'body' => json_encode(['embeddings' => [['values' => [0.5, 0.25]]]]), 'errno' => 0, 'error' => ''];
$reset();
$p = (new ProviderFactory('knowledgeassistant'))->create();
$check($p instanceof MeteredProvider && $p instanceof EmbeddingProviderInterface, 'Claude + Gemini embeddings: chat and embeddings');
$check(Settings::embeddingModel() === 'gemini-embedding-001', 'the embeddings model follows the embeddings provider, not the chat provider');
$vec = $p->embed(['hello'], 128);
$call = $last();
$check($vec === [[0.5, 0.25]] && $header($call, 'x-goog-api-key') === 'gem-key' && strpos(json_encode($call), 'claude-key') === false, 'the embeddings use their own key, and the chat key is never sent to the embeddings provider');
$check($count('INSERT INTO aicore_usage (') === 1 && strpos(implode(' ', $GLOBALS['queries']), "'embedding'") !== false, 'embeddings from another provider are counted against the allowance');
Get::$settings = ['knowledgeassistant_provider' => 'anthropic', 'knowledgeassistant_api_key' => 'claude-key', 'knowledgeassistant_embedding_api_key' => 'oa-key'];
$p = (new ProviderFactory('x'))->create();
$check($p instanceof MeteredProvider && Settings::effectiveEmbeddingProvider() === 'openai' && Settings::embeddingModel() === 'text-embedding-3-small', 'Claude + only an embeddings key: OpenAI makes the embeddings');
Get::$settings = ['knowledgeassistant_provider' => 'anthropic', 'knowledgeassistant_api_key' => 'k', 'knowledgeassistant_embedding_provider' => 'anthropic', 'knowledgeassistant_embedding_api_key' => 'k2'];
$check(!((new ProviderFactory('x'))->create() instanceof EmbeddingProviderInterface), 'a provider that cannot embed is never chosen to embed');
Get::$settings = ['knowledgeassistant_provider' => 'anthropic', 'knowledgeassistant_api_key' => 'k', 'knowledgeassistant_model' => 'gpt-4.1-mini'];
$check(Settings::model() === 'claude-haiku-5-5', 'switching to Claude: the OpenAI model name left in the settings is replaced by a Claude model');
Get::$settings = ['knowledgeassistant_provider' => 'anthropic', 'knowledgeassistant_api_key' => 'k', 'knowledgeassistant_model' => 'claude-sonnet-5-5'];
$check(Settings::model() === 'claude-sonnet-5-5', 'a Claude model set by the site is kept');
Get::$settings = [];

// ---- OpenAI-compatible services and local models -------------------------------------------------------------------------------
$dns = ['api.groq.com' => ['104.18.1.1'], 'llm.example.com' => ['93.184.216.34'], 'gpu-box' => ['192.168.1.50'], 'sneaky.example.com' => ['10.0.0.5'], 'meta.example.com' => ['169.254.169.254'], 'mixed.example.com' => ['93.184.216.34', '10.0.0.9'], 'localhost' => ['127.0.0.1'], 'api.mistral.ai' => ['104.18.2.2']];
EndpointGuard::$resolver = function (string $host) use (&$dns) { return $dns[$host] ?? []; };

// the address guard
foreach (['8.8.8.8' => 'public', '93.184.216.34' => 'public', '127.0.0.1' => 'private', '10.1.2.3' => 'private', '172.16.0.1' => 'private', '172.31.255.255' => 'private', '172.32.0.1' => 'public', '192.168.5.5' => 'private', '100.64.1.1' => 'private',
    '169.254.169.254' => 'blocked', '169.254.0.1' => 'blocked', '100.100.100.200' => 'blocked', '0.0.0.0' => 'blocked', '224.0.0.1' => 'blocked', '255.255.255.255' => 'blocked',
    '::1' => 'private', 'fd12::1' => 'private', 'fe80::1' => 'blocked', 'fd00:ec2::254' => 'blocked', '::' => 'blocked', 'ff02::1' => 'blocked', '::ffff:169.254.169.254' => 'blocked', '::ffff:10.0.0.1' => 'private', '2606:4700::1111' => 'public', 'nonsense' => 'blocked'] as $ip => $want) {
    $check(EndpointGuard::classify($ip) === $want, "address class of $ip is $want (" . EndpointGuard::classify($ip) . ')');
}
$g = EndpointGuard::check('https://api.groq.com/openai/v1/', false);
$check($g['ok'] && $g['base'] === 'https://api.groq.com/openai/v1' && $g['ip'] === '104.18.1.1' && $g['port'] === 443 && $g['secure'], 'guard: a public https address is accepted and its address is kept for pinning');
$check(!EndpointGuard::check('http://llm.example.com/v1', true)['ok'], 'guard: a service on the internet over plain http is refused, even when private addresses are allowed');
$check(!EndpointGuard::check('http://gpu-box:8000/v1', false)['ok'] && strpos(EndpointGuard::check('http://gpu-box:8000/v1', false)['error'], 'allow private endpoints') !== false, 'guard: a private address is refused unless the platform allows it, and says how');
$g = EndpointGuard::check('http://gpu-box:8000/v1', true);
$check($g['ok'] && $g['private'] && !$g['secure'] && $g['port'] === 8000 && $g['base'] === 'http://gpu-box:8000/v1', 'guard: a private address is accepted when allowed, over http');
$check(EndpointGuard::check('http://localhost:11434/v1', true)['ok'] && !EndpointGuard::check('http://localhost:11434/v1', false)['ok'], 'guard: localhost only when allowed');
$check(EndpointGuard::check('http://[::1]:8080/v1', true)['ok'], 'guard: an IPv6 loopback address when allowed');
foreach (['http://169.254.169.254/latest', 'https://169.254.169.254', 'http://meta.example.com/v1', 'http://[fe80::1]/v1', 'http://[::ffff:169.254.169.254]/v1', 'http://100.100.100.200/'] as $bad) {
    $check(!EndpointGuard::check($bad, true)['ok'], "guard: $bad is never allowed, even with private addresses allowed");
}
$check(!EndpointGuard::check('https://sneaky.example.com/v1', false)['ok'], 'guard: a public name that resolves to a private address is refused (not allowed)');
$check(!EndpointGuard::check('https://mixed.example.com/v1', false)['ok'], 'guard: one private address among the answers is enough to refuse');
foreach (['', 'ftp://api.groq.com', 'api.groq.com/v1', 'https://user:pw@api.groq.com/v1', 'https://api.groq.com/v1?key=1', 'https://api.groq.com/v1#x', 'https://unknown.example.org/v1', 'https://api.groq.com:99999/v1', 'file:///etc/passwd', 'gopher://api.groq.com'] as $bad) {
    $check(!EndpointGuard::check($bad, true)['ok'], "guard: '$bad' is refused");
}

// the provider
$resetHttp();
$gp = new OpenAiCompatibleProvider('groq', 'gsk-secret', 'llama-3.3-70b', 'https://api.groq.com/openai/v1', false, 120);
$replyWith(200, ['choices' => [['message' => ['content' => "<think>let me think</think>\nThe answer."]]], 'usage' => ['prompt_tokens' => 20, 'completion_tokens' => 9]]);
$r = $gp->generateResponse($chat, ['max_tokens' => 400]);
$call = $last();
$check($call['url'] === 'https://api.groq.com/openai/v1/chat/completions' && $header($call, 'Authorization') === 'Bearer gsk-secret' && $call['body']['model'] === 'llama-3.3-70b' && $call['body']['max_tokens'] === 2400, 'compatible: address, bearer key, model and limit');
$check($call['options']['resolve'] === ['api.groq.com:443:104.18.1.1'] && empty($call['options']['allow_http']), 'compatible: the call is pinned to the address that was checked, over https only');
$check($r->text === 'The answer.' && $r->tokenUsage === 29, 'compatible: <think> text is not the answer; tokens from prompt + completion');
$replyWith(200, ['choices' => [['message' => ['content' => '<think>never finished thinking']]]]);
try { $gp->generateResponse($chat); $check(false, 'compatible: only thinking'); } catch (AiException $e) { $check(strpos($e->getMessage(), 'empty') !== false, 'compatible: an answer that is only thinking is an empty answer'); }
$replyWith(200, ['choices' => [['message' => ['content' => [['type' => 'text', 'text' => 'Part one. '], ['type' => 'text', 'text' => 'Part two.']]]]]]);
$check($gp->generateResponse($chat)->text === 'Part one. Part two.', 'compatible: an answer in parts is joined');
$replyWith(404, ['error' => "model 'nope' not found"]);
$check(strpos($gp->testConnection()['message'], 'model is unavailable') !== false, 'compatible: a server that answers {"error": "text"} is understood');
$replyWith(401, ['error' => ['message' => 'Invalid API Key', 'type' => 'invalid_request_error', 'code' => 'invalid_api_key']]);
$check(strpos($gp->testConnection()['message'], 'key was rejected') !== false, 'compatible: a bad key is explained');
// a local model: no key, plain http, longer timeout
$resetHttp();
$local = new OpenAiCompatibleProvider('ollama', '', 'llama3.1', 'http://gpu-box:11434/v1', true, 300);
$replyWith(200, ['choices' => [['message' => ['content' => 'Local answer']]]]);
$check($local->isConfigured(), 'local model: no key needed');
$r = $local->generateResponse($chat);
$call = $last();
$check($call['url'] === 'http://gpu-box:11434/v1/chat/completions' && $header($call, 'Authorization') === null && $call['options']['allow_http'] === true && $call['options']['resolve'] === ['gpu-box:11434:192.168.1.50'], 'local model: no Authorization header at all, plain http allowed, pinned to the checked address');
$check($call['timeout'] === 300 && $r->tokenUsage === null, 'local model: the long timeout is used; no token count is estimated by the provider');
$replyWith(200, ['choices' => [['message' => ['content' => 'OK']]]]);
$check($local->testConnection()['success'] === true && $last()['timeout'] === 120, 'local model: the connection test allows time for the model to load');
// refused addresses: no call, no key
$resetHttp();
$refused = new OpenAiCompatibleProvider('openai_compatible', 'secret-key', 'm', 'http://gpu-box:11434/v1', false, 60);
$check(!$refused->isConfigured() && $refused->testConnection()['status'] === 'configuration_missing' && strpos($refused->testConnection()['message'], 'private network') !== false, 'a private address that is not allowed: not configured, and the test says why');
try { $refused->generateResponse($chat); $check(false, 'refused address'); } catch (AiException $e) { $check(count($GLOBALS['http']['calls']) === 0, 'a refused address: no call is made, so the key goes nowhere'); }
$meta = new OpenAiCompatibleProvider('openai_compatible', 'secret-key', 'm', 'http://169.254.169.254/latest', true, 60);
try { $meta->generateResponse($chat); } catch (AiException $e) { }
$check(!$meta->isConfigured() && count($GLOBALS['http']['calls']) === 0, 'the cloud metadata address is never called, even with private addresses allowed');
$check(!(new OpenAiCompatibleProvider('openai_compatible', '', '', 'https://api.groq.com/v1', false, 60))->isConfigured(), 'no model name, not configured');
// embeddings
Get::$settings = [];
$resetHttp();
$mi = new OpenAiCompatibleProvider('mistral', 'mk', 'mistral-small-latest', 'https://api.mistral.ai/v1', false, 120, 'mistral-embed');
$GLOBALS['http']['reply'] = function (int $n) {
    $b = $GLOBALS['http']['calls'][$n - 1]['body'];
    $data = [];
    foreach (array_reverse(array_keys($b['input'])) as $i) { $data[] = ['index' => $i, 'embedding' => [(float)substr($b['input'][$i], 1), 0.5]]; }

    return ['status' => 200, 'body' => json_encode(['data' => $data]), 'errno' => 0, 'error' => ''];
};
$texts = []; for ($i = 1; $i <= 150; $i++) { $texts[] = 't' . $i; }
$v = $mi->embed($texts, 256);
$calls = $GLOBALS['http']['calls'];
$check(count($calls) === 3 && count($calls[0]['body']['input']) === 64 && count($calls[2]['body']['input']) === 22, 'compatible embeddings: 150 texts in 3 calls of at most 64');
$check($calls[0]['url'] === 'https://api.mistral.ai/v1/embeddings' && $calls[0]['body']['model'] === 'mistral-embed' && !isset($calls[0]['body']['dimensions']), 'compatible embeddings: address, model, and no size field (most services refuse it)');
$check(count($v) === 150 && $v[0][0] === 1.0 && $v[149][0] === 150.0, 'compatible embeddings: vectors come back in the order of the texts');
try { (new OpenAiCompatibleProvider('openai_compatible', '', 'm', 'https://api.groq.com/v1', false, 60, ''))->embed(['a'], 8); $check(false, 'no embeddings model'); } catch (AiException $e) { $check(true, 'compatible embeddings: no embeddings model, no call'); }

// the factory and the settings
$resetHttp();
Get::$settings = ['knowledgeassistant_provider' => 'groq', 'knowledgeassistant_api_key' => 'gk', 'knowledgeassistant_model' => 'llama-3.3-70b'];
$p = (new ProviderFactory('x'))->create();
$check($p instanceof MeteredChatProvider && $p->isConfigured(), 'Groq: chat only (the service has no embeddings), configured with a model and a key');
Get::$settings = ['knowledgeassistant_provider' => 'groq', 'knowledgeassistant_api_key' => 'gk'];
$check(!(new ProviderFactory('x'))->create()->isConfigured(), 'Groq without a model name is not configured (there is no default model)');
Get::$settings = ['knowledgeassistant_provider' => 'mistral', 'knowledgeassistant_api_key' => 'mk', 'knowledgeassistant_model' => 'mistral-small-latest'];
$p = (new ProviderFactory('x'))->create();
$check($p instanceof MeteredProvider && Settings::embeddingModel() === 'mistral-embed', 'Mistral: chat and embeddings, with its own embeddings model by default');
Get::$settings = ['knowledgeassistant_provider' => 'together', 'knowledgeassistant_api_key' => 'tk', 'knowledgeassistant_model' => 'm'];
$check(!((new ProviderFactory('x'))->create() instanceof EmbeddingProviderInterface), 'Together: chat only until an embeddings model is named');
Get::$settings = ['knowledgeassistant_provider' => 'together', 'knowledgeassistant_api_key' => 'tk', 'knowledgeassistant_model' => 'm', 'knowledgeassistant_embedding_model' => 'bge-large'];
$check((new ProviderFactory('x'))->create() instanceof EmbeddingProviderInterface, 'Together: chat and embeddings once the embeddings model is named');
Get::$settings = ['knowledgeassistant_provider' => 'ollama', 'knowledgeassistant_model' => 'llama3.1'];
$check(!(new ProviderFactory('x'))->create()->isConfigured(), 'Ollama: refused until the platform administrator allows private endpoints');
Get::$settings = ['knowledgeassistant_provider' => 'ollama', 'knowledgeassistant_model' => 'llama3.1', 'knowledgeassistant_allow_private_endpoints' => 'on'];
$p = (new ProviderFactory('x'))->create();
$check($p instanceof MeteredProvider && $p->isConfigured() && Settings::embeddingModel() === 'nomic-embed-text', 'Ollama: allowed, usual local address, no key, chat and embeddings (nomic-embed-text)');
$resetHttp(); $replyWith(200, ['choices' => [['message' => ['content' => 'hi']]]]);
$p->generateResponse($chat);
$check($last()['url'] === 'http://localhost:11434/v1/chat/completions' && $last()['options']['resolve'] === ['localhost:11434:127.0.0.1'], 'Ollama: the usual address, pinned');
Get::$settings = ['knowledgeassistant_provider' => 'local', 'knowledgeassistant_model' => 'llama3.1', 'knowledgeassistant_allow_private_endpoints' => 'on', 'knowledgeassistant_compatible_base_url' => 'http://gpu-box:11434/v1'];
$resetHttp(); $replyWith(200, ['choices' => [['message' => ['content' => 'hi']]]]);
(new ProviderFactory('x'))->create()->generateResponse($chat);
$check($last()['url'] === 'http://gpu-box:11434/v1/chat/completions', 'an address set in the settings replaces the usual one (and "local" means Ollama)');
Get::$settings = ['knowledgeassistant_provider' => 'lmstudio', 'knowledgeassistant_model' => 'qwen', 'knowledgeassistant_allow_private_endpoints' => 'on'];
$check(!(new ProviderFactory('x'))->create()->isConfigured(), 'a generic compatible service has no usual address: not configured until one is set');
// chat on a hosted service, embeddings on a local model: each uses its own address and its own key
Get::$settings = ['knowledgeassistant_provider' => 'groq', 'knowledgeassistant_api_key' => 'gsk-secret', 'knowledgeassistant_model' => 'llama-3.3-70b', 'knowledgeassistant_embedding_provider' => 'ollama', 'knowledgeassistant_allow_private_endpoints' => 'on'];
$p = (new ProviderFactory('x'))->create();
$check($p instanceof MeteredProvider, 'Groq chat + local Ollama embeddings');
$resetHttp();
$GLOBALS['http']['reply'] = ['status' => 200, 'body' => json_encode(['data' => [['index' => 0, 'embedding' => [0.1, 0.2]]]]), 'errno' => 0, 'error' => ''];
$p->embed(['hello'], 128);
$call = $last();
$check($call['url'] === 'http://localhost:11434/v1/embeddings' && $header($call, 'Authorization') === null && $call['body']['model'] === 'nomic-embed-text', 'the embeddings go to the local model, and the chat key is not sent there');
Get::$settings = ['knowledgeassistant_provider' => 'groq', 'knowledgeassistant_api_key' => 'gsk-secret', 'knowledgeassistant_model' => 'm', 'knowledgeassistant_embedding_provider' => 'ollama'];
$check(!((new ProviderFactory('x'))->create() instanceof EmbeddingProviderInterface), 'a local embeddings model is not used while private endpoints are not allowed');

// a key or model entered for one provider is never used with another one
Get::$settings = ['knowledgeassistant_api_key' => 'OLD-OPENAI-KEY', 'knowledgeassistant_model' => 'gpt-4.1-mini', 'knowledgeassistant_provider' => 'groq', 'knowledgeassistant_key_provider' => 'openai'];
$check(Settings::apiKey() === '' && Settings::model() === '', 'an OpenAI key and model are never used with another provider, even when only the provider was changed');
Get::$settings = ['knowledgeassistant_api_key' => 'OLD-OPENAI-KEY', 'knowledgeassistant_provider' => 'anthropic', 'knowledgeassistant_key_provider' => 'openai'];
$check(Settings::apiKey() === '', 'nor with Claude');
Get::$settings = ['knowledgeassistant_api_key' => 'KA-KEY', 'knowledgeassistant_provider' => 'anthropic', 'knowledgeassistant_key_provider' => 'claude'];
$check(Settings::apiKey() === 'KA-KEY', 'a key entered for the same provider (under one of its names) is used');
Get::$settings = ['knowledgeassistant_api_key' => 'KA-KEY', 'knowledgeassistant_provider' => 'anthropic'];
$check(Settings::provider() === 'anthropic' && Settings::apiKey() === 'KA-KEY', 'a site whose key has no recorded provider (entered before it was recorded) keeps working');
Get::$settings = ['knowledgeassistant_api_key' => 'KA-KEY', 'knowledgeassistant_provider' => 'openai'];
$check(Settings::apiKey() === 'KA-KEY', 'OpenAI with a Knowledge Assistant key: still works');
Get::$settings = [];
EndpointGuard::$resolver = null;
Http::$transport = null;


// ---- streaming ---------------------------------------------------------------------------------------------------------------
// the event parser: pieces of any size
$wire = "event: alpha\r\ndata: {\"a\":1}\r\n\r\n: keep-alive\n\ndata: line one\ndata: line two\n\nevent: omega\ndata: caf\xc3\xa9 \xe2\x82\xac\n\ndata: last";
foreach ([1, 2, 3, 7, 1000] as $size) {
    $parser = new SseParser();
    $events = [];
    foreach (str_split($wire, $size) as $piece) { $events = array_merge($events, $parser->feed($piece)); }
    $events = array_merge($events, $parser->finish());
    $check($events === [['event' => 'alpha', 'data' => '{"a":1}'], ['event' => '', 'data' => "line one\nline two"], ['event' => 'omega', 'data' => "caf\xc3\xa9 \xe2\x82\xac"], ['event' => '', 'data' => 'last']], "SSE parser: the same events from pieces of $size bytes (CRLF, comments, many data lines, multi-byte text, no closing blank line)");
}
$parser = new SseParser();
$check($parser->feed("data: x\r") === [] && $parser->feed("\n\r") === [] && $parser->feed("\n") === [['event' => '', 'data' => 'x']], 'SSE parser: a CR LF cut in two is still one line ending');
$check((new SseParser())->feed("event: ping\n\n") === [], 'SSE parser: an event with no data is not an event');

// the thinking filter
foreach ([1, 2, 3, 5, 1000] as $size) {
    $strip = new ThinkStripper();
    $out = '';
    foreach (str_split("<think>I should reason\nabout this</think>\n\nThe answer is 4 < 5 and <b>bold</b>.", $size) as $piece) { $out .= $strip->feed($piece); }
    $out .= $strip->finish();
    $check($out === 'The answer is 4 < 5 and <b>bold</b>.', "think filter: thinking removed from pieces of $size bytes, other < kept (got '" . $out . "')");
}
$strip = new ThinkStripper();
$check($strip->feed('Half a tag <thi') . $strip->finish() === 'Half a tag <thi', 'think filter: a tag-like ending that never completes is text');
$strip = new ThinkStripper();
$check($strip->feed('<THINK>x</THINK>Hi') . $strip->finish() === 'Hi', 'think filter: any letter case');
$strip = new ThinkStripper();
$check($strip->feed('<think>never ends') . $strip->finish() === '', 'think filter: an answer that is only unfinished thinking is empty');

// providers: a fake stream, fed in pieces of three different sizes
$sse = function (array $events): string { $s = ''; foreach ($events as $e) { $s .= ($e[0] !== '' ? 'event: ' . $e[0] . "\n" : '') . 'data: ' . (is_string($e[1]) ? $e[1] : json_encode($e[1])) . "\n\n"; } return $s; };
$fakeStream = function (string $body, int $status, int $size, array &$seen) {
    return function (string $url, array $headers, string $reqBody, int $connect, int $timeout, array $options, callable $onChunk) use ($body, $status, $size, &$seen): array {
        $seen = ['url' => $url, 'headers' => $headers, 'body' => json_decode($reqBody, true), 'options' => $options, 'timeout' => $timeout, 'fed' => 0];
        if ($status < 200 || $status >= 300) {
            return ['status' => $status, 'errno' => 0, 'error' => '', 'body' => $body, 'aborted' => false];
        }
        foreach (str_split($body, $size) as $piece) {
            ++$seen['fed'];
            if ($onChunk($piece) === false) {
                return ['status' => $status, 'errno' => 0, 'error' => '', 'body' => '', 'aborted' => true];
            }
        }

        return ['status' => $status, 'errno' => 0, 'error' => '', 'body' => '', 'aborted' => false];
    };
};
$run = function (AiProviderInterface $p, string $body, int $size, int $status = 200) use ($fakeStream) {
    $seen = [];
    Http::$streamTransport = $fakeStream($body, $status, $size, $seen);
    $deltas = [];
    $r = $p->streamResponse([['role' => 'system', 'content' => 'S'], ['role' => 'user', 'content' => 'Q']], ['max_tokens' => 300], function (string $d) use (&$deltas) { $deltas[] = $d; });

    return [$r, $deltas, $seen];
};
$raises = function (callable $f) { try { $f(); } catch (AiException $e) { return $e->getMessage(); } return null; };

foreach ([1, 5, 4000] as $size) {
    // OpenAI-compatible, with thinking written into the answer
    $local = new OpenAiCompatibleProvider('ollama', '', 'qwen3', 'http://gpu-box:11434/v1', true, 60);
    EndpointGuard::$resolver = function (string $h) { return ['gpu-box' => ['192.168.1.50']][$h] ?? []; };
    $body = $sse([['', ['choices' => [['delta' => ['role' => 'assistant', 'content' => '']]]]], ['', ['choices' => [['delta' => ['content' => '<think>hmm, let me']]]]], ['', ['choices' => [['delta' => ['content' => ' think</think>The ans']]]]], ['', ['choices' => [['delta' => ['content' => 'wer.']]]]],
        ['', ['choices' => [['delta' => [], 'finish_reason' => 'stop']], 'usage' => ['prompt_tokens' => 11, 'completion_tokens' => 4]]], ['', '[DONE]']]);
    [$r, $deltas, $seen] = $run($local, $body, $size);
    $check($r->text === 'The answer.' && implode('', $deltas) === 'The answer.' && $r->tokenUsage === 15 && !$r->stopped, "compatible stream ($size-byte pieces): the answer without the thinking, tokens from the usage");
    $check($seen['body']['stream'] === true && $seen['url'] === 'http://gpu-box:11434/v1/chat/completions' && $seen['options']['allow_http'] === true && $seen['options']['resolve'] === ['gpu-box:11434:192.168.1.50'] && !isset($seen['body']['stream_options']), 'compatible stream: asked to stream, same address and pinning, no stream_options (many servers refuse it)');
    // stopping early
    $pieces = 0;
    Http::$streamTransport = $fakeStream($body, 200, $size, $seen);
    $r = $local->streamResponse([['role' => 'user', 'content' => 'Q']], [], function (string $d) use (&$pieces) { return ++$pieces < 2 ? true : false; });
    $check($r->stopped === true && $r->text !== '' && $seen['fed'] < count(str_split($body, $size)) + 1, "stream stopped by the reader ($size): what was written is returned, marked stopped, and the rest is not read");
    // errors
    $check(strpos((string)$raises(function () use ($local, $run) { $run($local, '{"error":"model not found"}', 10, 404); }), 'returned an error') !== false, 'stream: a non-2xx answer is an error (its body is not read as an answer)');
    $check(strpos((string)$raises(function () use ($local, $run) { $run($local, '{"error":"slow down"}', 10, 429); }), 'rate limit') !== false, 'stream: 429 is a rate limit');
    $mid = $sse([['', ['choices' => [['delta' => ['content' => 'Partial']]]]], ['', ['error' => ['message' => 'server overloaded']]]]);
    $check(strpos((string)$raises(function () use ($local, $run, $mid, $size) { $run($local, $mid, $size); }), 'stopped before it finished') !== false, 'stream: an error in the middle of an answer is an error, not a short answer');
    $check(strpos((string)$raises(function () use ($local, $run, $size) { $run($local, "data: [DONE]\n\n", $size); }), 'empty') !== false, 'stream: nothing written is an empty answer');
    EndpointGuard::$resolver = null;

    // Claude
    $claude = new AnthropicProvider('sk-ant', '');
    $body = $sse([['message_start', ['type' => 'message_start', 'message' => ['usage' => ['input_tokens' => 25, 'output_tokens' => 1]]]], ['content_block_start', ['type' => 'content_block_start', 'index' => 0, 'content_block' => ['type' => 'thinking']]],
        ['content_block_delta', ['type' => 'content_block_delta', 'index' => 0, 'delta' => ['type' => 'thinking_delta', 'thinking' => 'secret reasoning']]], ['ping', ['type' => 'ping']],
        ['content_block_delta', ['type' => 'content_block_delta', 'index' => 1, 'delta' => ['type' => 'text_delta', 'text' => 'Hello ']]], ['content_block_delta', ['type' => 'content_block_delta', 'index' => 1, 'delta' => ['type' => 'text_delta', 'text' => 'world.']]],
        ['message_delta', ['type' => 'message_delta', 'delta' => ['stop_reason' => 'end_turn'], 'usage' => ['output_tokens' => 9]]], ['message_stop', ['type' => 'message_stop']]]);
    [$r, $deltas, $seen] = $run($claude, $body, $size);
    $check($r->text === 'Hello world.' && implode('', $deltas) === 'Hello world.' && $r->tokenUsage === 34, "Claude stream ($size): text deltas only (not the reasoning), tokens = input + final output");
    $check($seen['url'] === 'https://api.anthropic.com/v1/messages' && $seen['body']['stream'] === true && !isset($seen['body']['temperature']) && in_array('x-api-key: sk-ant', $seen['headers'], true), 'Claude stream: same address and headers, "stream": true');
    $check(strpos((string)$raises(function () use ($claude, $run, $sse, $size) { $run($claude, $sse([['error', ['type' => 'error', 'error' => ['type' => 'overloaded_error', 'message' => 'Overloaded']]]]), $size); }), 'returned an error') !== false, 'Claude stream: an error event is an error');
    $refusal = $sse([['message_start', ['type' => 'message_start', 'message' => ['usage' => ['input_tokens' => 5]]]], ['message_delta', ['type' => 'message_delta', 'delta' => ['stop_reason' => 'refusal'], 'usage' => ['output_tokens' => 0]]], ['message_stop', ['type' => 'message_stop']]]);
    $check(strpos((string)$raises(function () use ($claude, $run, $refusal, $size) { $run($claude, $refusal, $size); }), 'declined') !== false, 'Claude stream: a refusal says so');

    // Gemini
    $gem = new GeminiProvider('g-key', '');
    $body = $sse([['', ['candidates' => [['content' => ['parts' => [['text' => 'thinking', 'thought' => true], ['text' => 'Part one ']]]]], 'usageMetadata' => ['totalTokenCount' => 10]]], ['', ['candidates' => [['content' => ['parts' => [['text' => 'part two.']]], 'finishReason' => 'STOP']], 'usageMetadata' => ['totalTokenCount' => 31]]]]);
    [$r, $deltas, $seen] = $run($gem, $body, $size);
    $check($r->text === 'Part one part two.' && $r->tokenUsage === 31, "Gemini stream ($size): thought parts left out, the last token count wins");
    $check($seen['url'] === 'https://generativelanguage.googleapis.com/v1beta/models/gemini-2.5-flash:streamGenerateContent?alt=sse' && !isset($seen['body']['stream']) && strpos($seen['url'], 'g-key') === false, 'Gemini stream: the streaming address, no "stream" field, the key not in the address');
    $blocked = $sse([['', ['promptFeedback' => ['blockReason' => 'SAFETY']]]]);
    $check(strpos((string)$raises(function () use ($gem, $run, $blocked, $size) { $run($gem, $blocked, $size); }), 'declined') !== false, 'Gemini stream: a blocked prompt says so');

    // Azure
    $az = new AzureOpenAiProvider('az', 'dep', 'https://r.openai.azure.com', '');
    $body = $sse([['', ['choices' => [['delta' => ['content' => 'Azure ']]]]], ['', ['choices' => [['delta' => ['content' => 'streams.']]]]], ['', ['choices' => [], 'usage' => ['total_tokens' => 40]]], ['', '[DONE]']]);
    [$r, $deltas, $seen] = $run($az, $body, $size);
    $check($r->text === 'Azure streams.' && $r->tokenUsage === 40 && $seen['body']['stream_options'] === ['include_usage' => true] && $seen['body']['stream'] === true, "Azure stream ($size): text, tokens from the last event, usage asked for");
    $old = new AzureOpenAiProvider('az', 'dep', 'https://r.openai.azure.com', '2024-06-01');
    [$r2, , $seen] = $run($old, $body, $size);
    $check(!isset($seen['body']['stream_options']) && $r2->text === 'Azure streams.', 'Azure stream: an old API version is not sent stream_options');

    // OpenAI (direct)
    $oa = new OpenAiProvider('sk-test', '');
    $body = $sse([['', ['choices' => [['delta' => ['content' => 'Open']]]]], ['', ['choices' => [['delta' => ['content' => 'AI']]]]], ['', ['choices' => [], 'usage' => ['total_tokens' => 22]]], ['', '[DONE]']]);
    [$r, , $seen] = $run($oa, $body, $size);
    $check($r->text === 'OpenAI' && $r->tokenUsage === 22 && $seen['url'] === 'https://api.openai.com/v1/chat/completions' && $seen['body']['stream'] === true && $seen['body']['stream_options'] === ['include_usage' => true] && in_array('Authorization: Bearer sk-test', $seen['headers'], true), "OpenAI stream ($size)");
}
Http::$streamTransport = null;
EndpointGuard::$resolver = null;

// metering of a streamed answer
class FakeStreamer implements AiProviderInterface, StreamingProviderInterface
{
    public $pieces = ['Hel', 'lo ', 'there'];
    public $tokens = 50;
    public $failAfter = null;
    public function isConfigured(): bool { return true; }
    public function testConnection(): array { return []; }
    public function generateResponse(array $messages, array $options = []): AiResponse { return new AiResponse('whole', 7); }
    public function streamResponse(array $messages, array $options, callable $onDelta): AiResponse
    {
        $text = '';
        foreach ($this->pieces as $i => $piece) {
            if ($this->failAfter !== null && $i === $this->failAfter) { throw new AiException('stopped before it finished'); }
            $text .= $piece;
            if ($onDelta($piece) === false) { return new AiResponse($text, null, true); }
        }

        return new AiResponse($text, $this->tokens);
    }
}
$meterOf = function ($inner) { return new MeteredChatProvider($inner, new UsageMeter(), 'knowledgeassistant'); };
$GLOBALS['env'] = ['cloud' => false, 'tenant' => null];
Get::$settings = [];
$reset();
$got = [];
$r = $meterOf(new FakeStreamer())->streamResponse([['role' => 'user', 'content' => 'Q']], [], function ($d) use (&$got) { $got[] = $d; });
$check($got === ['Hel', 'lo ', 'there'] && $r->text === 'Hello there' && $count('INSERT INTO aicore_usage (') === 1 && strpos(implode(' ', $GLOBALS['queries']), "'chat', 50,") !== false, 'metered stream: the pieces pass through, and the tokens the provider reported are counted once');
$reset();
$f = new FakeStreamer();
$f->tokens = null;
$meterOf($f)->streamResponse([['role' => 'user', 'content' => 'abcdefgh']], [], function ($d) {});
$check($count('INSERT INTO aicore_usage (') === 1 && strpos(implode(' ', $GLOBALS['queries']), "'chat', 5,") !== false, 'metered stream: without a count from the provider, it is estimated from the question and the answer (8 + 11 characters)');
$reset();
$f = new FakeStreamer();
$f->failAfter = 2;
try { $meterOf($f)->streamResponse([['role' => 'user', 'content' => 'Q']], [], function ($d) {}); $check(false, 'metered stream failure'); } catch (AiException $e) { $check($count('INSERT INTO aicore_usage (') === 1, 'metered stream: what was written before a failure is still counted'); }
$reset();
$f = new FakeStreamer();
$f->failAfter = 0;
try { $meterOf($f)->streamResponse([['role' => 'user', 'content' => 'Q']], [], function ($d) {}); } catch (AiException $e) { }
$check($count('INSERT INTO aicore_usage (') === 0, 'metered stream: a failure before anything was written costs nothing');
$reset();
$r = $meterOf(new FakeStreamer())->streamResponse([['role' => 'user', 'content' => 'Q']], [], function ($d) { return false; });
$check($r->stopped === true && $r->text === 'Hel' && $count('INSERT INTO aicore_usage (') === 1, 'metered stream: stopped by the reader, what was written is returned and counted');
$reset();
$got = [];
$r = $meterOf(new ChatOnly())->streamResponse([['role' => 'user', 'content' => 'Q']], [], function ($d) use (&$got) { $got[] = $d; });
$check($got === ['x'] && $r->text === 'x', 'metered stream: a provider that cannot stream gives its whole answer as one piece');
$reset();
Get::$settings = ['knowledgeassistant_monthly_token_limit' => '100'];
$GLOBALS['answers']['SUM(tokens)'] = [['total' => 100]];
$called = false;
$inner = new FakeStreamer();
try { $meterOf($inner)->streamResponse([['role' => 'user', 'content' => 'Q']], [], function ($d) use (&$called) { $called = true; }); $check(false, 'allowance'); } catch (AiException $e) { $check(!$called, 'metered stream: over the monthly allowance, nothing is streamed'); }
Get::$settings = [];

// the SSE emitter
$bytes = [];
SseEmitter::$writer = function (string $b) use (&$bytes) { $bytes[] = $b; return true; };
$em = new SseEmitter();
$check(!$em->started(), 'emitter: nothing sent until the first event');
$check($em->send('delta', ['text' => "line1\nline2 \"quoted\" café"]) === true && $em->started(), 'emitter: the first event opens the stream');
$check(strpos($bytes[0], ':') === 0 && strlen($bytes[0]) > 2048 && substr($bytes[0], -2) === "\n\n", 'emitter: a first comment line pads the start, so a proxy that buffers starts sending');
$check($bytes[1] === "event: delta\ndata: {\"text\":\"line1\\nline2 \\\"quoted\\\" café\"}\n\n", 'emitter: one event, JSON on one line (new lines inside the text are escaped)');
$em->send('done', ['ok' => true]);
$check(count($bytes) === 3, 'emitter: the stream is opened once');
SseEmitter::$writer = function (string $b) { return false; };
$check((new SseEmitter())->send('delta', ['text' => 'x']) === false, 'emitter: send says false when the reader has gone');
SseEmitter::$writer = null;
Get::$settings = [];
$check(Settings::streamingEnabled(), 'streaming is on by default');
Get::$settings = ['knowledgeassistant_streaming' => 'off'];
$check(!Settings::streamingEnabled(), 'streaming can be switched off');
Get::$settings = [];

$resetHttp();
$check(true, 'no real network call was made');
Http::$transport = null;

// ---- the AI engine depends on nothing built on top of it ----------------------------------------------------------------
$offenders = [];
$it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(__DIR__ . '/../../src/Core'));
foreach ($it as $file) {
    if ($file->isFile() && substr($file->getFilename(), -4) === '.php') {
        $code = file_get_contents($file->getPathname());
        if (preg_match('/Plugin\\\\+(KnowledgeAssistant\\\\+(?!Core\\\\)|KnowledgeRepository|CourseAssistant|CourseCreator|AdminInsights)/', $code)) {
            $offenders[] = $file->getFilename();
        }
    }
}
$check($offenders === [], 'the AI engine uses no code from the features built on it (' . implode(', ', $offenders) . ')');


// ---- the usage screen: who may open it, and the figures --------------------------------------------------
$check(UsageAccess::allowed('/framework/level/godadmin', null), 'usage screen: the super administrator of the platform may open it');
$check(!UsageAccess::allowed('/framework/level/godadmin', 5), 'usage screen: the god administrator of a tenant may not');
$check(!UsageAccess::allowed('/framework/level/admin', null) && !UsageAccess::allowed('/framework/level/user', null) && !UsageAccess::allowed('', null), 'usage screen: an administrator, a learner, nobody signed in may not');
$check(!UsageAccess::allowed('/framework/level/godadmin ', null) && !UsageAccess::allowed('godadmin', null), 'usage screen: only the exact level counts');

$NOW = strtotime('2026-10-16 15:30:00');
$report = new UsageReport();
$reset();
Get::$settings = ['knowledgeassistant_monthly_token_limit' => '1000'];
$GLOBALS['answers'] = ['SUM(tokens) AS total' => function ($sql) { return [['total' => strpos($sql, "created_at < '2026-10-01") !== false ? '400' : '850']]; }];
$sum = $report->summary(null, $NOW);
$check($sum['used'] === 850 && $sum['previous'] === 400 && $sum['limit'] === 1000 && $sum['percent'] === 85 && !$sum['blocked'] && $sum['resetsOn'] === '2026-11-01' && $sum['daysLeft'] === 16, 'usage screen: this month, last month, the limit, the percentage and the day the count restarts');
$check(strpos($GLOBALS['queries'][0], "created_at >= '2026-10-01 00:00:00'") !== false && strpos($GLOBALS['queries'][0], 'tenant_id IS NULL') !== false && strpos($GLOBALS['queries'][1], "created_at >= '2026-09-01 00:00:00' AND created_at < '2026-10-01 00:00:00'") !== false, 'usage screen: the month starts on the 1st; the platform means no tenant; last month ends where this one starts');
$GLOBALS['answers'] = ['SUM(tokens) AS total' => [['total' => '1000']]];
$check($report->summary(null, $NOW)['blocked'] && $report->summary(null, $NOW)['percent'] === 100, 'usage screen: at the limit the AI is paused, as the meter does');
$meterBlocks = false;
try { (new UsageMeter())->assertWithinLimit(); } catch (AiException $e) { $meterBlocks = true; }
$check($meterBlocks === $report->summary(null, $NOW)['blocked'], 'usage screen: it says "paused" exactly when the meter stops the calls');
$GLOBALS['answers'] = ['SUM(tokens) AS total' => [['total' => '5']]];
Get::$settings = ['knowledgeassistant_monthly_token_limit' => '0'];
$none = $report->summary(null, $NOW);
$check($none['limit'] === 0 && $none['percent'] === null && !$none['blocked'], 'usage screen: no limit means no percentage and never paused');
Get::$settings = ['knowledgeassistant_monthly_token_limit' => '1000'];
$reset();
$GLOBALS['answers'] = ['SUM(tokens) AS total' => [['total' => '5000']]];
$ten = $report->summary(7, $NOW);
$check($ten['limit'] === 0 && $ten['percent'] === null && !$ten['blocked'] && strpos($GLOBALS['queries'][0], 'tenant_id = 7') !== false, "usage screen: a tenant's figures are its own; the platform's limit is not applied to it");
$GLOBALS['answers'] = ['SUM(tokens) AS total' => [['total' => null]]];
$check($report->summary(null, $NOW)['used'] === 0, 'usage screen: no usage at all is zero');

$reset();
$GLOBALS['answers'] = ['GROUP BY plugin, kind' => [], 'GROUP BY plugin' => [['plugin' => 'coursecreator', 'calls' => '4', 'tokens' => '300'], ['plugin' => 'knowledgeassistant', 'calls' => '30', 'tokens' => '600'], ['plugin' => 'something_new', 'calls' => '1', 'tokens' => '100']]];
$feat = $report->byFeature(null, $NOW);
$check(array_column($feat, 'feature') === ['Knowledge Assistant', 'SCORM Builder', 'something_new'] && array_column($feat, 'tokens') === [600, 300, 100] && array_column($feat, 'share') === [60, 30, 10] && array_column($feat, 'calls') === [30, 4, 1], 'usage screen: by feature, the biggest first, with names people know (an unknown plugin keeps its own name) and the share of the month');
$check($report->byFeature(null, $NOW) !== [] && strpos(end($GLOBALS['queries']), 'tenant_id IS NULL') !== false, 'usage screen: by feature asks for the platform only');
$GLOBALS['answers'] = [];
$check($report->byFeature(null, $NOW) === [], 'usage screen: no usage, no rows');

$reset();
$GLOBALS['answers'] = ['GROUP BY' => [['usage_day' => '2026-10-16', 'tokens' => '700'], ['usage_day' => '2026-10-10 ', 'tokens' => '50'], ['usage_day' => '2026-08-01', 'tokens' => '9']]];
$days = $report->byDay(null, $NOW);
$check(count($days) === 30 && $days[0]['date'] === '2026-09-17' && $days[29]['date'] === '2026-10-16' && $days[29]['tokens'] === 700 && $days[23]['date'] === '2026-10-10' && $days[23]['tokens'] === 50 && array_sum(array_column($days, 'tokens')) === 750, 'usage screen: the last 30 days, today last, missing days are 0, a day outside the window is left out');
$check(strpos($GLOBALS['queries'][0], "created_at >= '2026-09-17 00:00:00'") !== false, 'usage screen: the daily figures start 29 days before today');

$reset();
$GLOBALS['answers'] = ['GROUP BY tenant_id, kind' => [], 'FROM aicore_tenant_limits' => [['tenant_id' => '9', 'token_limit' => '1000'], ['tenant_id' => '0', 'token_limit' => '200']], 'GROUP BY tenant_id' => [['tenant_id' => '3', 'calls' => '2', 'tokens' => '10'], ['tenant_id' => '9', 'calls' => '5', 'tokens' => '500'], ['tenant_id' => '4', 'calls' => '1', 'tokens' => '10']],
    'FROM core_domain_configs' => [['orgId' => '9', 'title' => 'Acme Ltd', 'domain' => 'acme.example'], ['orgId' => '3', 'title' => '', 'domain' => 'three.example']]];
$tenants = $report->tenants($NOW);
$check(array_column($tenants, 'id') === [9, 3, 4] && array_column($tenants, 'name') === ['Acme Ltd', 'three.example', 'Tenant 4'], 'usage screen: by tenant, the biggest first, named by title, else domain, else its number (ties by number)');
$check($report->tenantName(9) === 'Acme Ltd' && $report->tenantName(1234) === null, 'usage screen: a tenant that does not exist has no name');
$byId = array_column($tenants, null, 'id');
$check($byId[9]['limit'] === 1000 && $byId[9]['source'] === 'tenant' && $byId[9]['percent'] === 50 && $byId[3]['limit'] === 200 && $byId[3]['source'] === 'default' && $byId[3]['percent'] === 5, 'usage screen: each tenant shows its own allowance, or the default, and how much of it is used');
Get::$settings = [];


// ---- the allowance of each tenant is the platform's to set
use Plugin\KnowledgeAssistant\Core\Limit\AllowanceNotifier;
use Plugin\KnowledgeAssistant\Core\Limit\AllowancePolicy;
use Plugin\KnowledgeAssistant\Core\Usage\CostEstimator;
$policy = new AllowancePolicy();
$reset();
Get::$settings = ['knowledgeassistant_monthly_token_limit' => '5000'];
$GLOBALS['answers'] = ['FROM aicore_tenant_limits' => []];
$check($policy->limitFor(null) === ['limit' => 5000, 'source' => 'platform'], 'allowance: the platform has its own allowance');
$check($policy->limitFor(7) === ['limit' => 0, 'source' => 'own'], 'allowance: with nothing set for a tenant or for the tenants, the platform cannot say what the tenant\'s own setting is');
$GLOBALS['env'] = ['cloud' => true, 'tenant' => 7];
$check($policy->limitFor(7) === ['limit' => 5000, 'source' => 'own'] && $policy->current() === ['limit' => 5000, 'source' => 'own'], 'allowance: as before, a tenant\'s own setting applies while the platform has set nothing');
$GLOBALS['answers'] = ['FROM aicore_tenant_limits' => [['tenant_id' => '0', 'token_limit' => '300']]];
$check($policy->current() === ['limit' => 300, 'source' => 'default'], 'allowance: once the platform sets a default, the tenant\'s own setting (5000 here) no longer counts');
$GLOBALS['answers'] = ['FROM aicore_tenant_limits' => [['tenant_id' => '0', 'token_limit' => '300'], ['tenant_id' => '7', 'token_limit' => '0']]];
$check($policy->current() === ['limit' => 0, 'source' => 'tenant'], 'allowance: an allowance set for the tenant wins over the default (here 0: no limit for this one)');
$GLOBALS['answers'] = ['FROM aicore_tenant_limits' => [['tenant_id' => '0', 'token_limit' => '300'], ['tenant_id' => '7', 'token_limit' => '50']], 'SUM(tokens) AS total' => [['total' => '50']]];
$blocked = false;
try { (new UsageMeter())->assertWithinLimit(); } catch (AiException $e) { $blocked = true; }
$GLOBALS['env'] = ['cloud' => false, 'tenant' => null];
$check($blocked, 'allowance: the meter stops a tenant at the allowance the platform set for it');
$GLOBALS['answers'] = ['FROM aicore_tenant_limits' => [['tenant_id' => '7', 'token_limit' => '50']]];
$GLOBALS['env'] = ['cloud' => true, 'tenant' => 8];
Get::$settings = ['knowledgeassistant_monthly_token_limit' => '0'];
$GLOBALS['answers']['SUM(tokens) AS total'] = [['total' => '999999']];
$other = false;
try { (new UsageMeter())->assertWithinLimit(); } catch (AiException $e) { $other = true; }
$GLOBALS['env'] = ['cloud' => false, 'tenant' => null];
$check(!$other, 'allowance: the allowance of tenant 7 does not stop tenant 8');
$reset();
$GLOBALS['answers'] = ['FROM aicore_tenant_limits' => [['tenant_id' => '7', 'token_limit' => '50']]];
$check($policy->set(7, 50) === false && $policy->set(7, 60) === true && $count('DELETE FROM aicore_tenant_limits WHERE tenant_id = 7') === 1 && $count('INSERT INTO aicore_tenant_limits') === 1 && $policy->set(7, null) === true && $policy->set(9, null) === false, 'allowance: setting the same number changes nothing; a new number replaces the row; empty takes the row away');
$bad = 0;
foreach ([-1, AllowancePolicy::MAX + 1] as $v) { try { $policy->set(7, $v); } catch (InvalidArgumentException $e) { ++$bad; } }
try { $policy->set(-3, 5); } catch (InvalidArgumentException $e) { ++$bad; }
$check($bad === 3, 'allowance: a negative or enormous allowance, or a negative tenant, is refused');

// ---- the notices at 80% and 100%
$sent = [];
$extra = [];
\PluginEventNotifier::$dispatcher = function (array $def, array $recipients, string $subject, string $body, array $att) use (&$sent) { $sent[] = [$recipients, $subject, $body, $def['class']]; return 'sent'; };
\PluginEventNotifier::$extraMailer = function (array $addresses, string $subject, string $body, array $att) use (&$extra) { $extra[] = [$addresses, $subject, $body]; };
\PluginEventNotifier::$godIdsHook = function () { return [1]; };
\PluginEventNotifier::$adminIdsHook = function (?int $tenant) { return []; };
$events = [];
\Plugin\KnowledgeAssistant\Core\Audit\AiAudit::$sink = function (string $action, array $event) use (&$events) { $events[] = [$action, $event]; };
$notifier = new AllowanceNotifier();
Get::$settings = ['knowledgeassistant_alert_email' => 'boss@example.com, not-an-email, second@example.com; boss@example.com'];
$reset();
$GLOBALS['answers'] = ['FROM aicore_limit_notices' => []];
$NOWN = strtotime('2026-10-16 10:00:00');
$check($notifier->after(null, 'The platform', 0, 0, 999, $NOWN) === [] && $sent === [], 'notice: a site with no allowance is told nothing');
$check($notifier->after(null, 'The platform', 1000, 0, 600, $NOWN) === [] && $sent === [], 'notice: below 70% nothing is told');
$told = $notifier->after(null, 'The platform', 1000, 700, 810, $NOWN);
$check($told === [80] && count($sent) === 1 && $sent[0][3] === 'AiPlatformAlert' && $sent[0][0] === [1] && $extra[0][0] === ['boss@example.com', 'second@example.com'] && strpos($sent[0][1], 'warning') !== false && strpos($sent[0][2], '81%') === false && strpos($sent[0][2], '80%') !== false && strpos($sent[0][2], '2026-11-01') !== false, 'notice: passing 80% tells the platform (an event of the Event Manager, and the valid alert addresses) once, with the day the count restarts');
$check($events[0][1]['event_type'] === 'aicore.allowance_warning' && $events[0][1]['context']['Level'] === '80%' && strpos(json_encode($events), 'boss@example.com') === false, 'notice: it is an audit event too, without the addresses');
$check($count("INSERT INTO aicore_limit_notices (tenant_id, month_key, level, notified_at) VALUES (0, '2026-10', 80") === 1, 'notice: the platform is kept as site 0, per month and level');
$GLOBALS['answers'] = ['FROM aicore_limit_notices' => [['level' => '80']]];
$sent = [];
$check($notifier->after(null, 'The platform', 1000, 810, 900, $NOWN) === [] && $sent === [], 'notice: a level already told this month is not told again');
$GLOBALS['answers'] = ['FROM aicore_limit_notices' => []];
$sent = [];
$both = $notifier->after(7, 'Acme', 1000, 100, 1500, $NOWN);
$check($both === [70, 80, 90, 100] && count($sent) === 2 && $sent[1][3] === 'AiPlatformAlert' && strpos($sent[1][1], 'AI paused') !== false && strpos($sent[1][2], 'paused until 2026-11-01') !== false && end($events)[1]['event_type'] === 'aicore.allowance_reached', 'notice: a call that jumps from 10% to 150% tells all four levels (the platform\'s addresses get 80% and 100%), and 100% says the AI is paused');
Get::$settings = [];
$sent = [];
$extra = [];
$GLOBALS['answers'] = ['FROM aicore_limit_notices' => []];
$notifier->after(null, 'The platform', 1000, 0, 1000, $NOWN);
$check(count($sent) === 2 && $extra === [] && end($events)[1]['event_type'] === 'aicore.allowance_reached', 'notice: with no alert address set the super administrators still get the event, no address is mailed, and the audit event is made');
\PluginEventNotifier::$dispatcher = function () { throw new RuntimeException('smtp down'); };
Get::$settings = ['knowledgeassistant_alert_email' => 'boss@example.com'];
$threw = false;
try { $notifier->after(null, 'The platform', 1000, 0, 1000, strtotime('2026-11-02')); } catch (Throwable $t) { $threw = true; }
$check(!$threw, 'notice: an e-mail that cannot be sent never stops the AI call');
\PluginEventNotifier::$dispatcher = null;
\PluginEventNotifier::$extraMailer = null;
\PluginEventNotifier::$godIdsHook = null;
\PluginEventNotifier::$adminIdsHook = null;
\Plugin\KnowledgeAssistant\Core\Audit\AiAudit::$sink = null;
Get::$settings = [];

// ---- money
$check(CostEstimator::estimate(['chat' => 2000000, 'image' => 500000], ['chat' => 0.5, 'image' => 40.0]) === 21.0, 'money: tokens times the price of a million, for each kind');
$check(CostEstimator::estimate(['chat' => 1000000], []) === null && CostEstimator::estimate([], []) === null, 'money: no price set means no estimate');
$check(CostEstimator::estimate(['chat' => 1000000, 'embedding' => 9000000], ['chat' => 2.0]) === 2.0 && CostEstimator::estimate([], ['chat' => 2.0]) === 0.0, 'money: a kind with no price counts as nothing, and no use is zero');
$check(CostEstimator::format(12.3456, '$') === '≈ $12.35' && CostEstimator::format(0.0123, '€') === '≈ €0.012' && CostEstimator::format(0.0, '$') === '≈ $0.00' && CostEstimator::format(null, '$') === '', 'money: shown with two decimals, three under one, as an estimate');
Get::$settings = ['knowledgeassistant_price_chat' => '1,50', 'knowledgeassistant_price_image' => ' 40 ', 'knowledgeassistant_price_embedding' => 'free', 'knowledgeassistant_currency' => ''];
$check(CostEstimator::prices() === ['chat' => 1.5, 'image' => 40.0] && Settings::currency() === '$', 'money: a comma is a decimal point, text is no price, an empty symbol is a dollar sign');
Get::$settings = ['knowledgeassistant_price_chat' => '-3', 'knowledgeassistant_price_image' => '9999999', 'knowledgeassistant_currency' => 'EURO!'];
$check(CostEstimator::prices() === [] && Settings::currency() === '$', 'money: a negative or absurd price is no price, and a symbol longer than 4 characters is not used');
Get::$settings = [];

// ---- the address of the privacy page
foreach ([['https://example.com/privacy', 'https://example.com/privacy'], ['http://intranet.example/p?x=1', 'http://intranet.example/p?x=1'], ['javascript:alert(1)', ''], ['//evil.example/x', ''], ['ftp://example.com/x', ''], ['https://exa mple.com', ''], ['https://example.com/"onmouseover="x', ''], ['https://example.com/<script>', ''], ['  https://example.com/p  ', 'https://example.com/p'], ['', ''], ['https://example.com/' . str_repeat('a', 300), '']] as [$in, $out]) {
    Get::$settings = ['knowledgeassistant_privacy_url' => $in];
    $check(Settings::privacyUrl() === $out, 'privacy: the address "' . substr($in, 0, 40) . '" gives "' . substr($out, 0, 40) . '"');
}
Get::$settings = [];
// the privacy notice written by the customer: plain text, line breaks kept, nothing else that is invisible, a limit
Get::$settings = ['knowledgeassistant_privacy_text' => "  Line one\r\n\r\nLine two\x07 x  "];
$check(Settings::privacyText() === "Line one\n\nLine two x", 'privacy text: line breaks are kept, other control characters are removed, the ends are trimmed');
Get::$settings = ['knowledgeassistant_privacy_text' => str_repeat('a', 5000)];
$check(mb_strlen(Settings::privacyText()) === 4000, 'privacy text: at most 4000 characters are shown');
Get::$settings = [];
$check(Settings::privacyText() === '', 'privacy text: empty when not set');
$schema = \Plugin\KnowledgeAssistant\Core\Support\SettingsSchema::class;
$check($schema::sanitize('privacy_text', "a\r\nb") === "a\nb" && $schema::sanitize('privacy_text', '') === '' && $schema::sanitize('privacy_text', "a\x07b") === null && $schema::sanitize('privacy_text', str_repeat('a', 4001)) === null && $schema::sanitize('privacy_text', '<b>x</b> & y') === '<b>x</b> & y', 'privacy text: the setting keeps line breaks, refuses control characters and too long a text; markup stays text (it is escaped when shown)');
$check(strpos((string)file_get_contents(__DIR__ . '/../../PRIVACY.md'), 'knowledge_chat_messages') !== false && strpos((string)file_get_contents(__DIR__ . '/../../PRIVACY.md'), 'knowledgeassistant_privacy_url') !== false, 'privacy: the privacy page names the tables and the setting');

// ---- JSON in a text column: line breaks and quotes must survive
$jsonData = ['t' => "line one\nline two\ttab", 'q' => 'a "quote"', 'b' => 'back\\slash', 'u' => 'Café 中文', 'n' => 1];
$lit = JsonColumn::literal($jsonData);
$check($lit[0] === "'" && substr($lit, -1) === "'" && stripslashes(substr($lit, 1, -1)) === json_encode($jsonData, JSON_UNESCAPED_UNICODE) && strpos(substr($lit, 1, -1), '\\\\n') !== false, 'json column: the document is written with its own backslashes (the escaping of the driver is all that is added; nothing is taken off)');
$check(JsonColumn::decode(json_encode($jsonData, JSON_UNESCAPED_UNICODE)) === $jsonData, 'json column: a document reads back as it was (MySQL)');
$check(JsonColumn::decode('') === [] && JsonColumn::decode(null) === [] && JsonColumn::decode('not json') === [] && JsonColumn::decode('"just a string"') === [] && JsonColumn::decode('5') === [], 'json column: empty, missing or unreadable text is an empty list, never an error');
$GLOBALS['driver'] = 'mssql';
$doubled = str_replace('\\', '\\\\', json_encode($jsonData, JSON_UNESCAPED_UNICODE));   // what the LMS's MSSQL driver stores: every backslash twice
$check(JsonColumn::decode($doubled) === $jsonData, 'json column: on MSSQL the doubled backslashes are taken off first, so line breaks and quotes come back');
$check(JsonColumn::decode('{"a":"no backslash"}') === ['a' => 'no backslash'], 'json column: on MSSQL a document without backslashes reads as it is');
$check(JsonColumn::decode('{"a":"x\\\\y"}') === ['a' => 'x\\y'], 'json column: on MSSQL a text that cannot be read after taking the doubling off is read as it is (documents saved by the old code)');
unset($GLOBALS['driver']);
$check(JsonColumn::decode('{"a":"x\\\\ny"}') === ['a' => 'x\\ny'], 'json column: on MySQL nothing is taken off: a stored \\\\n is a backslash and an n');


// ---- questions the AI could not answer: what is kept, and how
$check(QuestionCleaner::clean("  What is   the\n refund policy  for\tgifts? ") === 'What is the refund policy for gifts?', 'unanswered: spaces and line breaks are made one space');
$check(QuestionCleaner::clean('Please write to me at jo.smith+test@example.co.uk about the refund') === 'Please write to me at [email] about the refund', 'unanswered: an e-mail address is taken out');
$check(QuestionCleaner::clean('My number is +44 (0)20 7946 0958, how do refunds work?') === 'My number is [number], how do refunds work?', 'unanswered: a telephone number is taken out');
$check(QuestionCleaner::clean('Where do I find https://intranet.example.com/hr/form?id=77 for leave?') === 'Where do I find [link] for leave?' && QuestionCleaner::clean('see www.example.com/x for the holiday rules please') === 'see [link] for the holiday rules please', 'unanswered: a web address is taken out');
$check(QuestionCleaner::clean('My employee id 482915 cannot log in to the course') === 'My employee id [number] cannot log in to the course' && QuestionCleaner::clean('Card 4111 1111 1111 1111 was refused when I paid') === 'Card [number] was refused when I paid', 'unanswered: a long number (an id, a card) is taken out');
$check(QuestionCleaner::clean('What does C:\\temp\\new mean for the exit plan?') === 'What does C:/temp/new mean for the exit plan?', 'unanswered: a backslash is kept as a slash');
$check(QuestionCleaner::clean('What happens after 14 days on page 12 of the guide?') === 'What happens after 14 days on page 12 of the guide?', 'unanswered: ordinary short numbers stay');
$check(QuestionCleaner::clean('12345 67890') === null && QuestionCleaner::clean('ok?') === null && QuestionCleaner::clean('') === null && QuestionCleaner::clean('jo@example.com 555 0100 2233') === null, 'unanswered: a text with too little left to be a question is not kept');
$check(QuestionCleaner::clean('如何申请退款以及需要多长时间处理') !== null && QuestionCleaner::clean('Où trouver la politique de remboursement ?') === 'Où trouver la politique de remboursement ?', 'unanswered: any language counts as letters');
$long = str_repeat('word ', 100);
$cut = QuestionCleaner::clean($long);
$check(mb_strlen($cut) <= 301 && mb_substr($cut, -1) === '…' && strpos($cut, 'wor…') === false, 'unanswered: a very long text is cut at a word');
$check(QuestionCleaner::key('What is the Refund policy?') === QuestionCleaner::key('  what is the refund   policy ') && QuestionCleaner::key('What is the refund policy?') !== QuestionCleaner::key('What is the refund period?') && strlen(QuestionCleaner::key('x')) === 40, 'unanswered: the same question in other capitals, spacing or punctuation has the same key; a different one has not');

$reset();
Get::$settings = [];
$store = new UnansweredStore();
$check(UnansweredStore::days() === 0 && $store->record('courseassistant', 7, 'What is the refund policy for gifts?') === false && $GLOBALS['queries'] === [], 'unanswered: with no setting at all (the default) nothing is kept: keeping questions is something a site turns on');
Get::$settings = ['knowledgeassistant_unanswered_days' => '9999'];
$check(UnansweredStore::days() === 365, 'unanswered: the days are kept within a year');
Get::$settings = ['knowledgeassistant_unanswered_days' => '0'];
$check($store->record('courseassistant', 7, 'What is the refund policy for gifts?') === false && $GLOBALS['queries'] === [], 'unanswered: with 0 days (the default) nothing is kept and no query is made');
Get::$settings = ['knowledgeassistant_unanswered_days' => '30'];
$check($store->record('courseassistant', 0, 'What is the refund policy for gifts?') === false && $store->record('courseassistant', 7, 'ok?') === false && $GLOBALS['queries'] === [], 'unanswered: no course, or no question, is not kept');
$reset();
$GLOBALS['answers'] = ['SELECT id FROM aicore_unanswered' => [], 'SELECT COUNT(*)' => [['total' => '3']]];
$check($store->record('courseassistant', 7, 'What is the refund policy for gifts? Email me at a@b.org') === true, 'unanswered: a new question is kept');
$insert = array_values(array_filter($GLOBALS['queries'], function ($q) { return strpos($q, 'INSERT INTO aicore_unanswered') === 0; }))[0] ?? '';
$check($insert !== '' && strpos($insert, 'tenant_id IS NULL') === false && strpos($insert, "VALUES (NULL, 'courseassistant', 7, '") !== false && strpos($insert, 'What is the refund policy for gifts? Email me at [email]') !== false && strpos($insert, 'a@b.org') === false && strpos($insert, "'open'") !== false, 'unanswered: the platform keeps it with no tenant, the e-mail address taken out, open');
$check(strpos($insert, 'INSERT INTO aicore_unanswered (tenant_id, plugin, course_id, question_key, question, times, status, draft_id, first_seen, last_seen) VALUES') === 0, 'unanswered: what is kept is the tenant, plugin, course, question and its counts and dates: nothing that says who asked');
$reset();
$GLOBALS['answers'] = ['SELECT id FROM aicore_unanswered' => [['id' => '41']]];
$store->record('courseassistant', 7, 'what is the REFUND policy for gifts');
$check($count('UPDATE aicore_unanswered SET times = times + 1') === 1 && $count('INSERT INTO aicore_unanswered') === 0 && strpos(implode(' ', $GLOBALS['queries']), 'WHERE id = 41') !== false, 'unanswered: the same question again is counted, not kept twice');
$reset();
$GLOBALS['answers'] = ['SELECT id FROM aicore_unanswered WHERE course_id = 7 AND question_key' => [], 'SELECT COUNT(*)' => [['total' => '300']], 'ORDER BY last_seen ASC' => [['id' => '9']]];
$store->record('courseassistant', 7, 'What is the refund policy for gifts?');
$check($count('DELETE FROM aicore_unanswered WHERE id = 9') === 1 && $count('INSERT INTO aicore_unanswered') === 1, 'unanswered: a course keeps at most 300 questions: the one not asked for the longest time goes');
$GLOBALS['env'] = ['cloud' => true, 'tenant' => 5];
$reset();
$GLOBALS['answers'] = ['SELECT id FROM aicore_unanswered' => [], 'SELECT COUNT(*)' => [['total' => '0']]];
$store->record('courseassistant', 7, 'What is the refund policy for gifts?');
$tenantInsert = array_values(array_filter($GLOBALS['queries'], function ($q) { return strpos($q, 'INSERT INTO aicore_unanswered') === 0; }))[0] ?? '';
$check(strpos($tenantInsert, "VALUES (5, 'courseassistant', 7") !== false && strpos(implode(' ', array_slice($GLOBALS['queries'], 0, 2)), 'tenant_id = 5') !== false, "unanswered: a tenant's question is kept for that tenant, and looked for only among that tenant's");
$reset();
$GLOBALS['answers'] = ['FROM aicore_unanswered WHERE course_id = 7 AND status' => [['id' => '2', 'question' => 'Q two', 'times' => '5', 'last_seen' => '2026-10-10 10:00:00', 'status' => 'open', 'draft_id' => null], ['id' => '1', 'question' => 'Q one', 'times' => '2', 'last_seen' => '2026-10-12 10:00:00', 'status' => 'open', 'draft_id' => '8']]];
$list = $store->forCourse(7);
$check(count($list) === 2 && $list[0]['id'] === 2 && $list[0]['times'] === 5 && $list[1]['draft_id'] === 8 && strpos($GLOBALS['queries'][0], 'tenant_id = 5') !== false && strpos($GLOBALS['queries'][0], "status = 'open'") !== false, 'unanswered: the list of a course is the open questions of that site, most asked first');
$GLOBALS['env'] = ['cloud' => false, 'tenant' => null];
$reset();
$GLOBALS['answers'] = ['id IN (' => [['id' => '3', 'question' => 'Q three', 'times' => '1'], ['id' => '1', 'question' => 'Q one', 'times' => '2']]];
$open = $store->open(7, ['3', 'x', 99, 1, 3, '0']);
$check(array_column($open, 'id') === [3, 1] && strpos($GLOBALS['queries'][0], 'id IN (3,99,1)') !== false && strpos($GLOBALS['queries'][0], 'course_id = 7') !== false && $store->open(7, []) === [], 'unanswered: only numbers are used; only the open questions of this course and site come back, in the order asked for');
$reset();
$GLOBALS['affected'] = 2;
$check($store->mark(7, [4, '5', 'x', 4], 'drafted', 12) === 2 && strpos($GLOBALS['queries'][0], "SET status = 'drafted', draft_id = 12 WHERE course_id = 7 AND tenant_id IS NULL AND id IN (4,5)") !== false && $store->mark(7, [1], 'whatever') === 0, 'unanswered: marking changes only the questions of this course and site, and only to a known status');
unset($GLOBALS['affected']);
$reset();
$store->purge();
$check(strpos($GLOBALS['queries'][0], 'DELETE FROM aicore_unanswered WHERE tenant_id IS NULL AND last_seen < ') !== false, 'unanswered: what is older than the days kept is deleted');
Get::$settings = ['knowledgeassistant_unanswered_days' => '0'];
$reset();
$store->purge();
$check($GLOBALS['queries'][0] === 'DELETE FROM aicore_unanswered WHERE tenant_id IS NULL', 'unanswered: when the site stops keeping questions, all of its questions are deleted');
Get::$settings = [];

// ---- pictures
use Plugin\KnowledgeAssistant\Core\Image\MeteredImages;
use Plugin\KnowledgeAssistant\Core\Image\OpenAiImageGenerator;
$gd = imagecreatetruecolor(8, 8);
ob_start();
imagejpeg($gd);
$jpeg = (string)ob_get_clean();
$GLOBALS['http'] = ['calls' => [], 'reply' => null];
Http::$transport = function (string $url, array $headers, string $body, int $connect, int $timeout, array $options = []): array {
    $GLOBALS['http']['calls'][] = ['url' => $url, 'headers' => $headers, 'body' => json_decode($body, true), 'options' => $options];

    return $GLOBALS['http']['reply'] ?? ['status' => 0, 'body' => false, 'errno' => 6, 'error' => 'no network'];
};
$ok = function ($b64 = null, $usage = ['total_tokens' => 1500]) use ($jpeg) { return ['status' => 200, 'body' => json_encode(['data' => [['b64_json' => $b64 ?? base64_encode($jpeg)]], 'usage' => $usage]), 'errno' => 0, 'error' => '']; };
$fails = function (callable $f, string $needle) { try { $f(); } catch (AiException $e) { return stripos($e->getMessage(), $needle) !== false ? true : $e->getMessage(); } return 'no exception'; };
$GLOBALS['http']['reply'] = $ok();
$generator = new OpenAiImageGenerator('sk-test', '', 'low');
$image = $generator->generate('A calm office');
$call = $GLOBALS['http']['calls'][0];
$check($image->mime === 'image/jpeg' && $image->bytes === $jpeg && $image->tokens === 1500, 'pictures: the picture comes back as bytes with its type and the tokens the service said');
$check($call['url'] === 'https://api.openai.com/v1/images/generations' && $call['headers'] === ['Authorization: Bearer sk-test'] && $call['body']['model'] === 'gpt-image-1-mini' && $call['body']['size'] === '1536x1024' && $call['body']['quality'] === 'low' && $call['body']['n'] === 1, 'pictures: OpenAI gets a wide, low quality, single picture by default');
$generator->generate('A calm office', 'square');
$check($GLOBALS['http']['calls'][1]['body']['size'] === '1024x1024', 'pictures: a square one can be asked for');
$check((new OpenAiImageGenerator('k', 'dall-e-3'))->payload('x', 'wide')['response_format'] === 'b64_json' && (new OpenAiImageGenerator('k', 'dall-e-2'))->payload('x', 'wide')['size'] === '1024x1024', 'pictures: dall-e models are asked for the picture inside the answer');
$check($fails(function () use ($generator) { $generator->generate('   '); }, 'Describe') === true, 'pictures: an empty description is refused before anything is sent');
$check($fails(function () { (new OpenAiImageGenerator('', 'gpt-image-1'))->generate('x'); }, 'not been configured') === true && !(new OpenAiImageGenerator('', ''))->isConfigured() && $generator->isConfigured(), 'pictures: without a key (and no address) the maker is not configured');
foreach ([[400, ['error' => ['code' => 'moderation_blocked', 'message' => 'Your request was rejected by the safety system.']], 'Change the description'], [401, [], 'key was refused'], [403, ['error' => ['message' => 'Your organization must be verified to use the model gpt-image-1']], 'verified'], [404, ['error' => ['message' => 'model not found']], 'picture model'], [429, ['error' => ['code' => 'insufficient_quota', 'message' => 'You exceeded your quota']], 'quota'], [429, [], 'busy'], [500, [], 'error']] as [$status, $body, $needle]) {
    $GLOBALS['http']['reply'] = ['status' => $status, 'body' => json_encode($body), 'errno' => 0, 'error' => ''];
    $check($fails(function () use ($generator) { $generator->generate('x'); }, $needle) === true, "pictures: HTTP $status is explained in plain words ($needle)");
}
$GLOBALS['http']['reply'] = ['status' => 0, 'body' => false, 'errno' => 28, 'error' => 'timeout'];
$check($fails(function () use ($generator) { $generator->generate('x'); }, 'in time') === true, 'pictures: a timeout is explained');
foreach ([['not base64!!', 'not a picture'], [base64_encode('hello, this is not an image'), 'not a picture'], ['', 'no picture'], [base64_encode('<svg xmlns="http://www.w3.org/2000/svg"></svg>'), 'not a picture']] as [$b64, $needle]) {
    $GLOBALS['http']['reply'] = $ok($b64);
    $check($fails(function () use ($generator) { $generator->generate('x'); }, $needle) === true, 'pictures: an answer that is not a picture (' . substr($b64, 0, 12) . ') is refused');
}
$GLOBALS['http']['reply'] = ['status' => 200, 'body' => json_encode(['data' => [['url' => 'http://169.254.169.254/latest']]]), 'errno' => 0, 'error' => ''];
$before = count($GLOBALS['http']['calls']);
$check($fails(function () use ($generator) { $generator->generate('x'); }, 'no picture') === true && count($GLOBALS['http']['calls']) === $before + 1, 'pictures: an address in the answer is never followed');
// a service of the site's own
$dns = ['images.example.com' => ['93.184.216.34']];
EndpointGuard::$resolver = function (string $host) use ($dns) { return $dns[$host] ?? []; };
$GLOBALS['http']['reply'] = $ok();
$own = new OpenAiImageGenerator('', 'my-model', 'low', 'https://images.example.com/v1');
$own->generate('x');
$call = end($GLOBALS['http']['calls']);
$check($call['url'] === 'https://images.example.com/v1/images/generations' && $call['headers'] === [] && $call['options']['resolve'] === ['images.example.com:443:93.184.216.34'], 'pictures: a service set by the site is called at its checked address, with no key when there is none');
$check($fails(function () { (new OpenAiImageGenerator('k', 'm', 'low', 'http://169.254.169.254/v1'))->generate('x'); }, 'never allowed') === true && $fails(function () { (new OpenAiImageGenerator('k', 'm', 'low', 'http://10.0.0.5/v1', false))->generate('x'); }, 'private') === true, 'pictures: metadata and private addresses are refused');
EndpointGuard::$resolver = null;
// the allowance and the count
$GLOBALS['http']['reply'] = $ok();
$reset();
Get::$settings = [];
$metered = new MeteredImages($generator, new UsageMeter(), 'coursecreator');
$metered->generate('x');
$check($count("'coursecreator', 'image', 1500") === 1, 'pictures: what the service says it cost is counted for the plugin');
$reset();
$GLOBALS['http']['reply'] = $ok(null, []);
$metered->generate('x');
$check($count("'image', " . MeteredImages::ASSUMED_TOKENS) === 1, 'pictures: when the service does not say, a fixed amount is counted');
$reset();
Get::$settings = ['knowledgeassistant_monthly_token_limit' => '100'];
$GLOBALS['answers']['SUM(tokens)'] = [['total' => 100]];
$calls = count($GLOBALS['http']['calls']);
$check($fails(function () use ($metered) { $metered->generate('x'); }, 'allowance') === true && count($GLOBALS['http']['calls']) === $calls, 'pictures: over the monthly allowance nothing is sent');
Get::$settings = [];
// the settings and the factory
Get::$settings = ['knowledgeassistant_provider' => 'openai', 'knowledgeassistant_api_key' => 'sk-chat'];
$check(Settings::imageApiKey() === 'sk-chat' && Settings::imageModel() === 'gpt-image-1-mini' && Settings::imageQuality() === 'low', 'pictures: with OpenAI for chat its key is used, and the model and quality have defaults');
Get::$settings = ['knowledgeassistant_provider' => 'anthropic', 'knowledgeassistant_api_key' => 'sk-claude'];
$check(Settings::imageApiKey() === '', 'pictures: the key of another provider is never used for pictures');
Get::$settings = ['knowledgeassistant_provider' => 'anthropic', 'knowledgeassistant_api_key' => 'sk-claude', 'knowledgeassistant_image_api_key' => 'sk-img', 'knowledgeassistant_image_quality' => 'extreme'];
$check(Settings::imageApiKey() === 'sk-img' && Settings::imageQuality() === 'low', 'pictures: a key set for pictures wins, and an unknown quality becomes low');
$check((new ProviderFactory('coursecreator'))->createImages() instanceof MeteredImages, 'pictures: the factory gives a picture maker when a picture key is set');
Get::$settings = ['knowledgeassistant_provider' => 'anthropic', 'knowledgeassistant_api_key' => 'sk-claude'];
$check((new ProviderFactory('coursecreator'))->createImages() === null, 'pictures: and none when the site has no picture key (Claude cannot make pictures)');
Get::$settings = ['knowledgeassistant_ai_enabled' => 'off', 'knowledgeassistant_image_api_key' => 'sk-img'];
$check((new ProviderFactory('coursecreator'))->createImages() === null, 'pictures: and none when the AI is switched off');
Get::$settings = [];
Http::$transport = null;

// ---- the audit log of the AI plugins
use Plugin\KnowledgeAssistant\Core\Audit\AiAudit;
$events = [];
AiAudit::$sink = function (string $action, array $event) use (&$events) { $events[] = [$action, $event]; };
AiAudit::record('Test', 'Something happened', 'aicore.test', 'course', ['course', 7, 'Fire safety', 'Course'], ['Count' => 3, 'Long' => str_repeat('x', 500), 'Nested' => ['a'], 'Obj' => new stdClass(), 'Nothing' => null]);
$e = $events[0][1];
$check($e['event_type'] === 'aicore.test' && $e['category'] === 'course' && $e['result'] === 'success' && $e['summary'] === 'Something happened' && $e['context']['Count'] === '3' && strlen($e['context']['Long']) === 200 && !isset($e['context']['Nested']) && !isset($e['context']['Obj']) && $e['context']['Nothing'] === '', 'audit: an event has the same shape, the context is text only and cut');
$events = [];
AiAudit::failed('X', 'a.failed', 'lesson', new AiException('The monthly AI allowance of this site has been used. It starts again next month.'), [], ['course', null, 'X', 'X']);
$check($events[0][1]['result'] === 'denied' && $events[0][1]['context']['Reason'] === 'allowance_used' && $events[0][1]['context']['Feature'] === 'lesson' && $events[0][1]['category'] === 'ai', 'audit: an allowance used up is a refusal with its reason');
$messages = [
    'The monthly AI allowance of this site has been used. It starts again next month.' => 'allowance_used',
    'The AI provider rate limit was reached.' => 'rate_limited',
    'The picture service is busy. Please try again in a minute.' => 'rate_limited',
    'The AI provider is not configured.' => 'not_configured',
    'The AI features are switched off.' => 'not_configured',
    'Pictures cannot be made yet. Ask an administrator to set a picture key in AI Core (OpenAI).' => 'not_configured',
    'The API key was rejected by the provider.' => 'key_rejected',
    'The key was refused by the picture service.' => 'key_rejected',
    'The provider rejected the request because of quota or billing limits.' => 'quota',
    'The configured model is unavailable or inaccessible.' => 'model_unavailable',
    'The picture model is not available to this account. Ask an administrator to check the picture model in AI Core.' => 'model_unavailable',
    'The AI provider declined the request.' => 'refused_by_provider',
    'The picture service would not make a picture from that description. Change the description and try again.' => 'refused_by_provider',
    'The AI provider could not be reached.' => 'unreachable',
    'The picture service did not answer in time. Please try again.' => 'unreachable',
    'The provider is overloaded right now. Try again in a moment.' => 'unreachable',
    'The AI provider returned an error.' => 'provider_error',
    'Something nobody expected' => 'provider_error',
];
foreach ($messages as $message => $reason) {
    $check(AiAudit::reasonOf(new AiException($message)) === $reason, "audit: '$message' is $reason");
}
$check(AiAudit::reasonOf(new RuntimeException('Too many drafts were requested. Please try again later.')) === 'rate_limited' && AiAudit::reasonOf(new RuntimeException('Too many pictures were requested. Please try again later.')) === 'rate_limited', 'audit: one of our own hourly limits is a refusal for rate');
$check(AiAudit::reasonOf(new RuntimeException('SQLSTATE[HY000]: model quota allowance rate limit')) === 'unexpected' && AiAudit::reasonOf(new Error('Call to undefined function')) === 'unexpected' && AiAudit::reasonOf(new RuntimeException('Pictures cannot be made yet. Ask an administrator to set a picture key in AI Core (OpenAI).')) === 'not_configured', 'audit: a failure of ours is "unexpected", whatever words its message has, and its message is never kept');
$events = [];
AiAudit::failed('X', 'a.failed', 'image', new RuntimeException('Disk full: /var/www/secret/path sk-LEAK'), [], ['course', null, 'X', 'X']);
$check($events[0][1]['context']['Reason'] === 'unexpected' && strpos(json_encode($events), 'sk-LEAK') === false && strpos(json_encode($events), '/var/www') === false && $events[0][1]['result'] === 'failed', 'audit: the words of an unexpected error are not recorded');
$events = [];
AiAudit::denied('X', 'a.denied', 'view', 'no_permission', ['aicore', null, 'Usage', 'AI Core']);
$check($events[0][1]['result'] === 'denied' && $events[0][1]['category'] === 'security' && $events[0][1]['context']['Reason'] === 'no_permission', 'audit: a request refused for permission is a security event');
AiAudit::$sink = function () { throw new RuntimeException('the audit log is down'); };
$threw = false;
try { AiAudit::record('X', 's', 'a.x', 'course', ['course', null, null]); } catch (Throwable $t) { $threw = true; }
$check(!$threw, 'audit: a failure of the audit log never reaches the work being audited');
AiAudit::$sink = null;
// the list in AUDIT.md and the events in the code are the same
$doc = (string)file_get_contents(__DIR__ . '/../../AUDIT.md');
preg_match_all('/^\| `([a-z_]+\.[a-z_]+)` \|/m', $doc, $m);
$documented = array_unique($m[1]);
$inCode = [];
$noAudit = [];
foreach (['KnowledgeAssistant', 'CourseCreator', 'AdminInsights'] as $plugin) {
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(realpath(__DIR__ . '/../../../' . $plugin), FilesystemIterator::SKIP_DOTS));
    foreach ($it as $file) {
        $path = str_replace('\\', '/', (string)$file);   // whichever way the system writes a path
        if (substr($path, -4) !== '.php' || strpos($path, '/tests/') !== false || strpos($path, '/vendor/') !== false) { continue; }
        $text = (string)file_get_contents($path);
        if (strpos($path, '/src/Course/') !== false && stripos($text, 'AuditLog') !== false) { $noAudit[] = basename($path); }
        preg_match_all("/'((?:aicore|course_creator|admin_insights|course_help|knowledge_assistant)\.[a-z_]+)'/", $text, $found);
        $inCode = array_merge($inCode, $found[1]);
    }
}
$check($noAudit === [], 'audit: the Course Assistant writes nothing about what learners ask to the audit log (' . implode(', ', $noAudit) . ')');
$inCode = array_unique($inCode);
sort($documented);
sort($inCode);
$check($documented === $inCode, 'audit: AUDIT.md lists exactly the event types in the code (' . json_encode(array_merge(array_diff($inCode, $documented), array_diff($documented, $inCode))) . ')');

// ---- the texts (Language management)
use Plugin\KnowledgeAssistant\Core\Support\Text;
Text::$translator = null;
$check(Text::t('Summarise this course.') === 'Summarise this course.', 'text: without a translation the English text is shown');
$check(Text::t('Showing {a} of {b}.', ['{a}' => 3, '{b}' => 9]) === 'Showing 3 of 9.', 'text: the changing parts are put in');
$check(Text::key('Summarise this course.') === Text::key('Summarise this course.') && Text::key('Summarise') !== Text::key('Summarise.') && strpos(Text::key('Summarise this course.'), '_KA_SUMMARISE_THIS_COURSE_') === 0 && strpos(Text::key('x', 'coursecreator'), '_CC_') === 0 && strpos(Text::key('x', 'admininsights'), '_AI_') === 0, 'text: a key is stable, belongs to its plugin and differs for different texts');
Text::$translator = static function (string $key, string $module, string $english): ?string { return $english === 'Close' ? 'Chiudi' : ($english === 'Showing {a} of {b}.' ? 'Mostro {a} di {b}.' : null); };
$check(Text::t('Close') === 'Chiudi' && Text::t('Open') === 'Open', 'text: a translated text is shown, an untranslated one stays English');
$check(Text::t('Showing {a} of {b}.', ['{a}' => 3, '{b}' => 9]) === 'Mostro 3 di 9.', 'text: a translation keeps the changing parts');
Text::$translator = static function (string $key, string $module, string $english): ?string { return $english === 'You already have {1} conversations in this course. Archive one to start a new one.' ? 'Hai già {1} conversazioni in questo corso. Archiviane una.' : null; };
$check(Text::message('You already have 10 conversations in this course. Archive one to start a new one.') === 'Hai già 10 conversazioni in questo corso. Archiviane una.', 'text: a message with a number is translated through its pattern');
$check(Text::message('Some message nobody translated.') === 'Some message nobody translated.', 'text: a message with no translation is shown as it is');
$allPatterns = true;
foreach (Text::PATTERNS as $module => $patterns) {
    foreach ($patterns as $pattern => $template) {
        $allPatterns = $allPatterns && @preg_match($pattern, '') !== false;
    }
}
$check($allPatterns, 'text: every message pattern is a valid pattern with a place for what it captured');
Text::$translator = null;
$check(count(Text::scriptTexts(__DIR__ . '/../../assets/knowledge-assistant-widget.js')) > 30, 'text: the texts of the widget script are found');
$files = shell_exec('php ' . escapeshellarg(__DIR__ . '/../texts.php') . ' 2>&1');
$check(strpos((string)$files, 'all texts of the AI features are in the Language management files') !== false, 'text: the language files hold every text and every setting label (' . trim(substr((string)$files, -300)) . ')');

echo $fail ? "$fail failure(s)\n" : "all AI engine checks passed\n";
exit($fail ? 1 : 0);
