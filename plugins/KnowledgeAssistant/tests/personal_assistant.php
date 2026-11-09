<?php
// Usage: php plugins/KnowledgeAssistant/tests/personal_assistant.php
// Tests the personal learning assistant and the search by meaning without a database, a browser or an AI provider:
// which questions are about the learner, the course rules, the answers, the embedding maths, the ranking, the indexer
// and the way the chat service uses them.

define('IN_TANGERINE365', 1);
date_default_timezone_set('Europe/London'); // the clocks go back on 2026-10-25

$stub = sys_get_temp_dir() . '/ka_personal_' . getmypid();
@mkdir($stub, 0777, true);
file_put_contents($stub . '/get.php', '<?php namespace Tangerine365\lib; class Get { public static $settings = []; public static function sett($k, $d = null) { return array_key_exists($k, self::$settings) ? self::$settings[$k] : $d; } }');
require_once $stub . '/get.php';

foreach (['Plugin\\KnowledgeAssistant\\' => __DIR__ . '/../src/', 'Plugin\\KnowledgeAssistant\\Core\\' => __DIR__ . '/../../KnowledgeAssistant/src/Core/'] as $prefix => $dir) {
    spl_autoload_register(static function (string $class) use ($prefix, $dir): void {
        if (strpos($class, $prefix) === 0) {
            $file = $dir . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
            if (is_file($file)) {
                require_once $file;
            }
        }
    });
}

use Tangerine365\lib\Get;
use Plugin\KnowledgeAssistant\Core\Ai\ProviderFactory;
use Plugin\KnowledgeAssistant\Core\Ai\AiResponse;
use Plugin\KnowledgeAssistant\Core\Ai\EmbeddingProviderInterface;
use Plugin\KnowledgeAssistant\Conversation\KnowledgeChatService;
use Plugin\KnowledgeAssistant\Indexing\KnowledgeChatEmbeddingIndexer;
use Plugin\KnowledgeAssistant\Intent\KnowledgeChatIntentRouter;
use Plugin\KnowledgeAssistant\Learner\LearnerAnswerComposer;
use Plugin\KnowledgeAssistant\Learner\LearnerQuestionMatcher as Q;
use Plugin\KnowledgeAssistant\Learner\LearnerSnapshot;
use Plugin\KnowledgeAssistant\Repository\KnowledgeChatEmbeddingRepository;
use Plugin\KnowledgeAssistant\Core\Embedding\EmbeddingCodec;
use Plugin\KnowledgeAssistant\Retrieval\HybridKnowledgeRetriever;
use Plugin\KnowledgeAssistant\Core\Embedding\HybridRanker;
use Plugin\KnowledgeAssistant\Retrieval\KnowledgeRetrieverInterface;

$fail = 0;
$check = function ($ok, $msg) use (&$fail) { if (!$ok) { $fail++; echo "FAIL: $msg\n"; } };
$near = function ($a, $b, $eps = 1e-4) { return abs($a - $b) <= $eps; };

// ---- which questions are about the learner -----------------------------------------------------------
$yes = [
    'What is due this week?' => Q::DUE,
    'What is due for me soon?' => Q::DUE,
    'Do I have any deadlines coming up?' => Q::DUE,
    'when is my fire safety course due' => Q::DUE,
    'Which courses are overdue?' => Q::OVERDUE,
    "What's overdue?" => Q::OVERDUE,
    'What is due?' => Q::DUE,
    'Anything due this week' => Q::DUE,
    'Am I behind on anything?' => Q::OVERDUE,
    'Do I have any overdue training?' => Q::OVERDUE,
    'How far am I in my courses?' => Q::PROGRESS,
    'How am I doing?' => Q::PROGRESS,
    'Show me my progress' => Q::PROGRESS,
    'where did I stop?' => Q::NEXT,
    'What should I do next?' => Q::NEXT,
    "What's next for me?" => Q::NEXT,
    'Continue my learning' => Q::NEXT,
    'What certificates do I have?' => Q::CERTIFICATES,
    'Show my certificates' => Q::CERTIFICATES,
    'How many certificates have I earned?' => Q::CERTIFICATES,
    'Which courses have I completed?' => Q::COMPLETED,
    'What courses am I enrolled in?' => Q::COURSES,
    'List my courses' => Q::COURSES,
    'Show me my current courses' => Q::COURSES,
    'what am I studying' => Q::COURSES,
];
foreach ($yes as $question => $topic) {
    $check(Q::match($question) === $topic, "about the learner ($topic): $question (got " . var_export(Q::match($question), true) . ')');
}
$no = [
    'How do I get a certificate?',
    'What is the certificate policy?',
    'What is the leave policy?',
    'How do I reset my password?',
    'How do I enrol in a course?',
    'Where can I find my courses?',
    'What are the course requirements?',
    'Can I get a refund?',
    'What is a certificate?',
    'How long does the onboarding course take?',
    'Why is my course not loading?',
    'Who is the HR manager?',
    'How do I complete my profile?',
    'What is the deadline policy for submitting expenses?',
    'When is the deadline for expense reports?',
    'What is due diligence?',
    'What are the requirements for my certificate?',
    'How long is my certificate valid?',
    'Am I eligible for a certificate?',
    'How do I see my certificates?',
    'How can I check my progress?',
    'Where can I see my certificates?',
    'What is overdue payment interest?',
    'hello',
    '',
];
foreach ($no as $question) {
    $check(Q::match($question) === null, "not about the learner: '$question' (got " . var_export(Q::match($question), true) . ')');
}
$router = new KnowledgeChatIntentRouter();
$check($router->classify('What is due this week?') === KnowledgeChatIntentRouter::MY_LEARNING, 'the router sends a personal question to the personal assistant');
$check($router->classify('Where can I find my courses?') === KnowledgeChatIntentRouter::LMS_INFO, 'navigation questions keep their old answer');
$check($router->classify('What is the leave policy?') === KnowledgeChatIntentRouter::KNOWLEDGE_QUERY, 'policy questions still go to the Knowledge Repository');
$check($router->classify('hello') === KnowledgeChatIntentRouter::GREETING, 'greetings are unchanged');

// ---- course rules ----------------------------------------------------------------------------------
$d = function (array $row) { return LearnerSnapshot::dueDate($row + ['date_expire_validity' => null, 'date_end' => null, 'valid_time' => 0, 'date_first_access' => null]); };
$check($d(['date_end' => '2026-10-20 00:00:00', 'date_expire_validity' => '2026-10-30']) === '2026-10-20', 'the earlier of expiry and course end is the due date');
$check($d(['valid_time' => 30, 'date_first_access' => '2026-10-01 09:30:00']) === '2026-10-31', 'first access + days to complete is a due date');
$check($d(['valid_time' => 30]) === null, 'days to complete need a first access');
$check($d(['date_end' => '0000-00-00 00:00:00', 'date_expire_validity' => '1900-01-01']) === null, 'zero dates are no date');
$check($d([]) === null, 'no dates, no due date');
$check(LearnerSnapshot::daysBetween('2026-10-24', '2026-10-26') === 2, 'two calendar days across the clock change are 2');
$check(LearnerSnapshot::daysBetween('2026-10-08', '2026-10-07') === -1, 'yesterday is -1');
$check(LearnerSnapshot::daysBetween('2026-03-28', '2026-03-29') === 1 && LearnerSnapshot::daysBetween('2026-03-28', '2026-03-30') === 2, 'a day is a day when the clocks go forward (23 hours)');
$check(LearnerSnapshot::state(2, -50) === 'completed', 'a completed course is never overdue');
$check(LearnerSnapshot::state(0, -1) === 'overdue' && LearnerSnapshot::state(1, 0) === 'due_soon', 'due yesterday is overdue; due today is due soon');
$check(LearnerSnapshot::state(0, 14) === 'due_soon' && LearnerSnapshot::state(0, 15) === 'not_started' && LearnerSnapshot::state(1, 15) === 'in_progress', 'due in 14 days is due soon, in 15 it is not');
$check(LearnerSnapshot::state(1, null) === 'in_progress' && LearnerSnapshot::state(0, null) === 'not_started', 'no due date is never overdue');
$check(LearnerSnapshot::percent('in_progress', [3, 8]) === 38 && LearnerSnapshot::percent('in_progress', [0, 0]) === null && LearnerSnapshot::percent('in_progress', null) === null && LearnerSnapshot::percent('completed', null) === 100, 'progress percent');

$row = function ($id, $name, $status, array $over = []) {
    return $over + ['idCourse' => $id, 'code' => '', 'name' => $name, 'status' => $status, 'date_first_access' => null, 'date_complete' => null, 'date_expire_validity' => null, 'date_end' => null, 'valid_time' => 0];
};
$today = '2026-10-08';
$rows = [
    $row(1, 'Done Early', 2, ['date_complete' => '2026-03-01 10:00:00']),
    $row(2, 'Later Course', 1, ['date_end' => '2026-12-01']),
    $row(3, 'Fire Safety', 1, ['date_end' => '2026-10-03']),
    $row(4, 'Data Privacy', 0, ['date_end' => '2026-10-12']),
    $row(5, 'Overdue Longer', 0, ['date_end' => '2026-09-01']),
    $row(6, 'Just Enrolled', 0),
    $row(7, 'Done Late', 2, ['date_complete' => '2026-09-01']),
    $row(8, 'Due Sooner', 1, ['date_end' => '2026-10-09']),
];
$snap = LearnerSnapshot::build($rows, [['idCourse' => 1, 'name' => 'Done Early', 'on_date' => '2026-03-02 00:00:00'], ['idCourse' => 7, 'name' => 'Done Late', 'on_date' => '2026-09-02']], [3 => [2, 5], 2 => [1, 4]], $today);
$check(array_column($snap['courses'], 'name') === ['Overdue Longer', 'Fire Safety', 'Due Sooner', 'Data Privacy', 'Later Course', 'Just Enrolled', 'Done Late', 'Done Early'],
    'courses: overdue (longest first), due soon (soonest first), in progress, not started, completed (latest first) (got ' . implode(',', array_column($snap['courses'], 'name')) . ')');
$check($snap['summary'] === ['overdue' => 2, 'due_soon' => 2, 'in_progress' => 1, 'not_started' => 1, 'completed' => 2, 'total' => 8], 'summary counts (got ' . json_encode($snap['summary']) . ')');
$byName = [];
foreach ($snap['courses'] as $c) { $byName[$c['name']] = $c; }
$check($byName['Fire Safety']['days_left'] === -5 && $byName['Fire Safety']['progress'] === 40 && $byName['Done Early']['progress'] === 100 && $byName['Done Early']['days_left'] === null, 'days overdue, progress, completed courses have no days left');
$check($byName['Fire Safety']['url'] === 'index.php?modname=course&op=aula&idCourse=3', 'the course link opens the course');
$check(array_column($snap['certificates'], 'name') === ['Done Late', 'Done Early'] && $snap['certificates'][0]['issued_on'] === '2026-09-02', 'certificates newest first, dates cleaned');

// ---- answers ---------------------------------------------------------------------------------------
$a = LearnerAnswerComposer::compose($snap, Q::DUE);
$check(strpos($a['text'], 'You have 2 overdue and 2 due in the next 14 days:') === 0, 'due: heading counts overdue and due soon (got ' . strtok($a['text'], "\n") . ')');
$check(strpos($a['text'], '- Fire Safety — was due 3 Oct 2026 (5 days overdue), 40% done') !== false, 'due: an overdue line');
$check(strpos($a['text'], '- Due Sooner — due 9 Oct 2026 (tomorrow)') !== false && strpos($a['text'], 'Data Privacy — due 12 Oct 2026 (in 4 days)') !== false, 'due: due soon lines');
$check(count($a['sources']) === 4 && $a['sources'][0]['type'] === 'course' && $a['sources'][0]['title'] === 'Overdue Longer' && $a['sources'][1]['url'] === 'index.php?modname=course&op=aula&idCourse=3', 'due: a link for every listed course, most urgent first');
$check(strpos($a['text'], '**') === false, 'answers are plain text (the chat shows no formatting)');
$o = LearnerAnswerComposer::compose($snap, Q::OVERDUE);
$check(strpos($o['text'], 'You have 2 overdue courses:') === 0 && count($o['sources']) === 2, 'overdue: only the overdue courses');
$p = LearnerAnswerComposer::compose($snap, Q::PROGRESS);
$check(strpos($p['text'], 'Fire Safety') !== false && strpos($p['text'], 'You have completed 2 courses so far.') !== false && strpos($p['text'], 'Done Early') === false, 'progress: open courses and a note on completed ones');
$n = LearnerAnswerComposer::compose($snap, Q::NEXT);
$check(strpos($n['text'], 'I would start with Overdue Longer because it is overdue') === 0 && count($n['sources']) === 5, 'next: the most urgent course first, with the next ones');
$c = LearnerAnswerComposer::compose($snap, Q::CERTIFICATES);
$check(strpos($c['text'], 'You have 2 certificates:') === 0 && strpos($c['text'], '- Done Late (issued 2 Sept 2026)') === false && strpos($c['text'], '- Done Late (issued 2 Sep 2026)') !== false && $c['sources'][0]['type'] === 'certificate', 'certificates: list with dates and a link to the certificates page (got ' . $c['text'] . ')');
$done = LearnerAnswerComposer::compose($snap, Q::COMPLETED);
$check(strpos($done['text'], 'You have completed 2 courses:') === 0 && strpos($done['text'], 'completed 1 Sep 2026') !== false, 'completed: list');
$all = LearnerAnswerComposer::compose($snap, Q::COURSES);
$check(strpos($all['text'], 'You are enrolled in 8 courses (2 overdue, 2 due soon, 1 in progress, 1 not started, 2 completed).') === 0, 'courses: overview counts');
$none = LearnerAnswerComposer::compose(LearnerSnapshot::build([], [], [], $today), Q::DUE);
$check($none['has_data'] === false && strpos($none['text'], 'not enrolled in any course') !== false && $none['sources'] === [], 'no courses: a friendly answer, no data for the AI');
$noCert = LearnerAnswerComposer::compose(LearnerSnapshot::build([], [], [], $today), Q::CERTIFICATES);
$check(strpos($noCert['text'], 'not earned any certificate') !== false, 'no certificates: said plainly, even with no courses');
$calm = LearnerAnswerComposer::compose(LearnerSnapshot::build([$row(2, 'Later Course', 1, ['date_end' => '2026-12-01'])], [], [], $today), Q::DUE);
$check(strpos($calm['text'], 'Nothing is overdue or due in the next 14 days.') === 0 && strpos($calm['text'], 'Your next deadline is Later Course, 1 Dec 2026 (in 54 days).') !== false, 'nothing due: the next deadline instead');
$many = [];
for ($i = 1; $i <= 12; $i++) { $many[] = $row($i, "Late $i", 0, ['date_end' => '2026-09-01']); }
$m = LearnerAnswerComposer::compose(LearnerSnapshot::build($many, [], [], $today), Q::OVERDUE);
$check(count($m['sources']) === 8 && strpos($m['text'], '...and 4 more.') !== false, 'a long list is cut at 8 with "and N more"');

$block = LearnerAnswerComposer::dataBlock($snap);
$check(strpos($block, 'Today: 2026-10-08') === 0 && strpos($block, '- Fire Safety | overdue | due 2026-10-03 (5 days overdue) | 40% done') !== false && strpos($block, 'Certificates:') !== false, 'the AI gets the courses, dates and progress');
$check(strpos($block, 'index.php') === false && strpos($block, '@') === false, 'the AI is given no links and no personal details');
$prompt = LearnerAnswerComposer::systemPrompt($block);
$check(strpos($prompt, 'ONLY the LEARNER DATA') !== false && substr($prompt, -strlen($block)) === $block, 'the AI prompt keeps the AI to the learner data');

// ---- embeddings -------------------------------------------------------------------------------------
$v = [0.5, -0.25, 0.125, 0.0, 1.0];
$round = EmbeddingCodec::unpack(EmbeddingCodec::pack($v));
$check(count($round) === 5 && $near($round[0], 0.5) && $near($round[1], -0.25) && $near($round[4], 1.0), 'a vector survives being stored');
$check(EmbeddingCodec::unpack('not base64 !!') === [] && EmbeddingCodec::unpack('') === [] && EmbeddingCodec::unpack(base64_encode('abc')) === [], 'a broken stored vector is empty, not an error');
$check($near(EmbeddingCodec::cosine([1, 0], [1, 0]), 1.0) && $near(EmbeddingCodec::cosine([1, 0], [0, 1]), 0.0) && $near(EmbeddingCodec::cosine([1, 0], [-1, 0]), -1.0) && $near(EmbeddingCodec::cosine([1, 1], [2, 2]), 1.0), 'cosine: same, unrelated, opposite, same direction');
$check(EmbeddingCodec::cosine([1, 0], [1, 0, 0]) === 0.0 && EmbeddingCodec::cosine([], []) === 0.0 && EmbeddingCodec::cosine([0, 0], [1, 1]) === 0.0, 'cosine: vectors that cannot be compared score 0');
$check(strlen(EmbeddingCodec::pack(array_fill(0, 256, 0.123456))) < 1500, '256 numbers take under 1.5 KB');

$check(HybridRanker::semanticScore(0.25, 0.25, 0.60) === 0.0 && HybridRanker::semanticScore(0.10, 0.25, 0.60) === 0.0, 'at or under the floor is not a match');
$check(HybridRanker::semanticScore(0.60, 0.25, 0.60) === 30.0 && HybridRanker::semanticScore(0.90, 0.25, 0.60) === 30.0, 'at or over the ceiling is a full match, never more');
$check($near(HybridRanker::semanticScore(0.425, 0.25, 0.60), 15.0, 0.01), 'in between is in proportion');
$check(HybridRanker::semanticScore(0.5, 0.6, 0.6) === 0.0, 'a bad floor and ceiling give no match instead of dividing by zero');
$kw = [['knowledge_item_id' => 1, 'chunk_type' => 'faq', 'title' => 'Refunds', 'score' => 10.0, 'content_id' => null], ['knowledge_item_id' => 2, 'chunk_type' => 'rich_text', 'title' => 'Other', 'score' => 20.0]];
$sm = [['knowledge_item_id' => 1, 'chunk_type' => 'faq', 'title' => 'Refunds', 'score' => 18.0, 'cosine' => 0.5], ['knowledge_item_id' => 3, 'chunk_type' => 'rich_text', 'title' => 'New', 'score' => 12.0, 'cosine' => 0.4]];
$f = HybridRanker::fuse($kw, $sm, 10);
$check(array_column($f, 'title') === ['Refunds', 'Other', 'New'] && $f[0]['score'] === 28.0 && $f[0]['cosine'] === 0.5, 'a chunk found both ways adds the scores and ranks first; a meaning-only chunk is kept (got ' . json_encode(array_column($f, 'score', 'title')) . ')');
$check(count(HybridRanker::fuse($kw, $sm, 2)) === 2 && HybridRanker::fuse([], [], 5) === [], 'the list is cut at the limit; nothing in, nothing out');

$never = new class implements KnowledgeRetrieverInterface { public function search(string $q, int $u, int $l = 8): array { throw new RuntimeException('provider down'); } };
$empty = new class implements KnowledgeRetrieverInterface { public function search(string $q, int $u, int $l = 8): array { return []; } };
$fixed = new class($kw) implements KnowledgeRetrieverInterface { private $rows; public function __construct($rows) { $this->rows = $rows; } public function search(string $q, int $u, int $l = 8): array { return $this->rows; } };
$check((new HybridKnowledgeRetriever($fixed, $never))->search('x', 1) === $kw, 'if the meaning search fails the keyword result is returned unchanged');
$check((new HybridKnowledgeRetriever($fixed, $empty))->search('x', 1) === $kw, 'if the meaning search finds nothing the keyword result is returned unchanged');
$check(count((new HybridKnowledgeRetriever($fixed, new class($sm) implements KnowledgeRetrieverInterface { private $r; public function __construct($r) { $this->r = $r; } public function search(string $q, int $u, int $l = 8): array { return $this->r; } }))->search('x', 1)) === 3, 'with both, the lists are joined');

// ---- a fake database layer for the indexer and the chat service ---------------------------------------
$GLOBALS['queries'] = [];
$GLOBALS['answers'] = [];
$GLOBALS['insertId'] = 100;
function sql_query($query)
{
    $GLOBALS['queries'][] = $query;
    foreach ($GLOBALS['answers'] as $pattern => $rows) {
        if (strpos($query, $pattern) !== false) {
            $rows = is_callable($rows) ? $rows($query) : $rows;
            return new ArrayIterator($rows);
        }
    }

    return new ArrayIterator([]);
}
function sql_fetch_assoc($res) { $row = $res->current(); $res->next(); return $row === null ? null : $row; }
function sql_insert_id() { return ++$GLOBALS['insertId']; }
function sql_escape_string($s) { return addslashes($s); }
function sql_get_current_date() { return 'NOW()'; }
function sql_get_limit($n, $o = 0, $p = false) { return 'LIMIT ' . (int)$n; }
$count = function ($needle) { return count(array_filter($GLOBALS['queries'], function ($q) use ($needle) { return strpos($q, $needle) !== false; })); };

// the indexer: batches, stored once, stops when nothing can be stored
class FakeEmbedder implements EmbeddingProviderInterface, Plugin\KnowledgeAssistant\Core\Ai\AiProviderInterface
{
    public $calls = [];
    public $fail = false;
    public $configured = true;
    public $emptyFrom = null;
    public function isConfigured(): bool { return $this->configured; }
    public function embed(array $texts, int $dimensions): array
    {
        $this->calls[] = count($texts);
        if ($this->fail) { throw new Plugin\KnowledgeAssistant\Core\Ai\AiException('down'); }
        $vectors = array_map(function ($t) { return [0.1, 0.2, 0.3]; }, $texts);
        if ($this->emptyFrom !== null) { foreach (array_keys($vectors) as $i) { if ($i >= $this->emptyFrom) { $vectors[$i] = []; } } }
        return $vectors;
    }
    public function generateResponse(array $messages, array $options = []): AiResponse { throw new RuntimeException('not used'); }
    public function testConnection(): array { return []; }
}
class FakeFactory extends ProviderFactory
{
    public $provider;
    public function create(): Plugin\KnowledgeAssistant\Core\Ai\AiProviderInterface { return $this->provider; }
}
$embedder = new FakeEmbedder();
$factory = new FakeFactory();
$factory->provider = $embedder;
$chunks = [];
for ($i = 0; $i < 100; $i++) { $chunks[] = ['content_hash' => hash('sha256', "c$i"), 'title' => "T$i", 'content' => "text $i"]; }
$GLOBALS['answers'] = [
    'WHERE NOT EXISTS' => function () use (&$chunks) { return $chunks; },
    'COUNT(DISTINCT content_hash)' => [['total' => 100]],
    'COUNT(DISTINCT kc.content_hash)' => [['total' => 100]],
    'SELECT 1 AS found' => [],
];
Get::$settings = ['knowledgeassistant_semantic_enabled' => 'on'];
$indexer = new KnowledgeChatEmbeddingIndexer(new KnowledgeChatEmbeddingRepository(), $factory);
$r = $indexer->embedMissing(0.0);
$check($r['status'] === 'ok' && $r['embedded'] === 48 && $embedder->calls === [48], 'embeddings are made 48 at a time and the run stops at its time budget (got ' . json_encode($r + ['calls' => $embedder->calls]) . ')');
$check($count('INSERT INTO aicore_embeddings') === 48 && $count("'text-embedding-3-small', 256") === 48, 'each embedding is stored with its model and size');
$GLOBALS['queries'] = [];
$partial = new FakeEmbedder();
$partial->emptyFrom = 40;
$factory->provider = $partial;
$r = $indexer->embedMissing(0.0);
$check($r['embedded'] === 40 && $count('INSERT INTO aicore_embeddings') === 40, 'a text the provider returns no vector for is not stored (it is tried again next time)');
$GLOBALS['queries'] = [];
$stalled = new FakeEmbedder();
$factory->provider = $stalled;
$stalled->fail = true;
$r = $indexer->embedMissing(5.0);
$check($r['status'] === 'failed' && $r['embedded'] === 0, 'a provider failure is reported, not thrown (the chunks stay searchable by keywords)');
$off = new FakeEmbedder(); $off->configured = false; $factory->provider = $off;
$check($indexer->embedMissing(5.0)['status'] === 'not_configured' && $off->calls === [], 'no API key: nothing is sent');
Get::$settings = ['knowledgeassistant_semantic_enabled' => 'off'];
$factory->provider = $embedder;
$before = count($embedder->calls);
$check($indexer->embedMissing(5.0)['status'] === 'off' && count($embedder->calls) === $before, 'switched off: nothing is sent');
Get::$settings = [];

// ---- the chat service, for a question about the learner ----------------------------------------------------
$fakeMessages = new class {
    public $added = [];
    public function add($c, $role, $text, $sources = [], $tokens = null, $status = 'answered') { $this->added[] = compact('c', 'role', 'text', 'sources', 'tokens', 'status'); return count($this->added); }
    public function history($c, $n) { return [['role' => 'user', 'message' => 'earlier question'], ['role' => 'assistant', 'message' => 'earlier answer']]; }
    public function find($id) { return $this->added[$id - 1] ?? null; }
};
$fakeConversations = new class {
    public $touched = 0;
    public function touch($id) { ++$this->touched; }
    public function owned($id, $user) { return ['title' => 'Chat', 'archived_at' => null]; }
};
$fakeLearner = new class($snap) { private $s; public function __construct($s) { $this->s = $s; } public $asked = []; public function snapshot($user) { $this->asked[] = $user; return $this->s; } };
$aiProvider = new class {
    public $configured = true; public $sent = null; public $fail = false;
    public function isConfigured() { return $this->configured; }
    public function generateResponse(array $messages, array $options = []) { $this->sent = $messages; if ($this->fail) { throw new RuntimeException('down'); } return new AiResponse('AI worded answer', 55); }
};
$fakeProviders = new class($aiProvider) { private $p; public function __construct($p) { $this->p = $p; } public function create() { return $this->p; } };
$service = (new ReflectionClass(KnowledgeChatService::class))->newInstanceWithoutConstructor();
$set = function ($name, $value) use ($service) { $prop = new ReflectionProperty(KnowledgeChatService::class, $name); $prop->setAccessible(true); $prop->setValue($service, $value); };
$set('messages', $fakeMessages); $set('conversations', $fakeConversations); $set('learner', $fakeLearner); $set('providers', $fakeProviders);
$answer = new ReflectionMethod(KnowledgeChatService::class, 'answerAboutLearner');
$answer->setAccessible(true);
$GLOBALS['queries'] = [];

$out = $answer->invoke($service, 7, 42, 1, 'What is due this week?', [['role' => 'user', 'message' => 'hi']]);
$check($fakeLearner->asked === [42], "the learner's own data is read for the logged-in user only");
$check($out['type'] === 'learner' && $out['answer'] === 'AI worded answer' && $out['sources'][0]['title'] === 'Overdue Longer', 'with the AI configured, the AI words the answer and the links come from the learner data');
$check($aiProvider->sent[0]['role'] === 'system' && strpos($aiProvider->sent[0]['content'], 'Fire Safety | overdue') !== false && end($aiProvider->sent)['content'] === 'What is due this week?' && $aiProvider->sent[1]['content'] === 'hi', 'the AI is sent the learner data, the earlier messages and the question');
$check(end($fakeMessages->added)['status'] === 'learner' && end($fakeMessages->added)['sources'] !== [] && end($fakeMessages->added)['tokens'] === 55, 'the answer is saved with its links and marked as a learner answer');

$aiProvider->fail = true;
$out = $answer->invoke($service, 7, 42, 1, 'What is due this week?', []);
$check(strpos($out['answer'], 'You have 2 overdue and 2 due') === 0, 'if the AI fails, the plain answer is given');
$aiProvider->fail = false; $aiProvider->configured = false; $aiProvider->sent = null;
$out = $answer->invoke($service, 7, 42, 1, 'Which courses are overdue?', []);
$check(strpos($out['answer'], 'You have 2 overdue courses:') === 0 && $aiProvider->sent === null, 'with no AI configured, the plain answer is given and nothing is sent anywhere');
$aiProvider->configured = true;
Get::$settings = ['knowledgeassistant_personal_use_ai' => 'off'];
$out = $answer->invoke($service, 7, 42, 1, 'What certificates do I have?', []);
$check(strpos($out['answer'], 'You have 2 certificates:') === 0 && $aiProvider->sent === null, 'with "use AI for personal answers" off, the learner data never leaves the LMS');
Get::$settings = [];
$fakeLearner2 = new class { public function snapshot($u) { return LearnerSnapshot::build([], [], [], '2026-10-08'); } };
$set('learner', $fakeLearner2);
$aiProvider->sent = null;
$out = $answer->invoke($service, 7, 42, 1, 'What is due?', []);
$check(strpos($out['answer'], 'not enrolled in any course') !== false && $aiProvider->sent === null, 'a learner with no courses gets the plain answer without calling the AI');

// ---- the Knowledge Repository file reader (the reading itself is the Knowledge AI Assistant's; this finds the file in the repository storage) ----
$files = sys_get_temp_dir() . '/ka_files_' . getmypid();
@mkdir($files . '/knowledge/docs', 0777, true);
file_put_contents($files . '/knowledge/docs/policy.txt', "Leave policy\r\n\r\n\r\nTwenty days");
file_put_contents($files . '/secret.txt', 'outside the repository');
define('_files_', $files);
file_put_contents($stub . '/km.php', '<?php namespace Plugin\KnowledgeRepository; class KnowledgeAttachmentManager { const BASE_STORAGE_PATH = "/knowledge"; }');
require_once $stub . '/km.php';
$reader = new Plugin\KnowledgeAssistant\Indexing\KnowledgeFileTextExtractor();
$attachment = ['original_filename' => 'policy.txt', 'stored_filename' => 'policy.txt', 'storage_path' => 'knowledge/docs'];
$check($reader->supports($attachment) && strpos($reader->extract($attachment), 'Leave policy') === 0 && $reader->getLastExtractor() === 'txt', 'the repository file reader reads an attachment through AiCore');
$refused = function (array $attachment) use ($reader) {
    try { $reader->extract($attachment); } catch (RuntimeException $e) { return true; }
    return false;
};
$check($refused(['original_filename' => 'secret.txt', 'stored_filename' => 'secret.txt', 'storage_path' => '']), 'a file outside the Knowledge Repository storage is refused');
$check($refused(['original_filename' => 'secret.txt', 'stored_filename' => 'secret.txt', 'storage_path' => 'knowledge/../']), 'a storage path that climbs out of the repository is refused');
$check($refused(['original_filename' => 'nothing.txt', 'stored_filename' => 'nothing.txt', 'storage_path' => 'knowledge/docs']), 'a missing file is refused');

echo $fail ? "$fail failure(s)\n" : "all personal assistant checks passed\n";
exit($fail ? 1 : 0);
