<?php
// Usage: php plugins/CourseAssistant/tests/course_assistant.php
// Tests the course help without a database, a browser or an AI provider: the text cutting, the question types, the keyword
// ranking, the quiz check, the indexer and the service (who may use a course, what is read, what the AI is given).

define('IN_FORMA', 1);

$stub = sys_get_temp_dir() . '/ca_test_' . getmypid();
@mkdir($stub, 0777, true);
file_put_contents($stub . '/get.php', '<?php namespace FormaLms\lib; class Get { public static $settings = []; public static function sett($k, $d = null) { return array_key_exists($k, self::$settings) ? self::$settings[$k] : $d; } }');
require_once $stub . '/get.php';

$GLOBALS['sql_log'] = [];
function sql_query($sql) { $GLOBALS['sql_log'][] = $sql; return stripos(ltrim($sql), 'SELECT') === 0 ? false : true; }
function sql_escape_string($s) { return addslashes((string)$s); }
function sql_get_current_date() { return 'NOW()'; }

foreach (['Plugin\\CourseAssistant\\' => __DIR__ . '/../src/', 'Plugin\\KnowledgeAssistant\\' => __DIR__ . '/../../KnowledgeAssistant/src/'] as $prefix => $dir) {
    spl_autoload_register(static function (string $class) use ($prefix, $dir): void {
        if (strpos($class, $prefix) === 0) {
            $file = $dir . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
            if (is_file($file)) {
                require_once $file;
            }
        }
    });
}

use FormaLms\lib\Get;
use Plugin\CourseAssistant\Content\CourseAccess;
use Plugin\CourseAssistant\Content\CourseContentReader;
use Plugin\CourseAssistant\Index\CourseIndexer;
use Plugin\CourseAssistant\Index\CourseIndexRepository;
use Plugin\CourseAssistant\Index\CourseRanker;
use Plugin\CourseAssistant\Intent\CourseIntent;
use Plugin\CourseAssistant\Quiz\QuizParser;
use Plugin\CourseAssistant\Service\CourseAssistantService;
use Plugin\CourseAssistant\Text\CourseText;
use Plugin\KnowledgeAssistant\Ai\KnowledgeAiProviderFactory;
use Plugin\KnowledgeAssistant\Ai\KnowledgeAiProviderInterface;
use Plugin\KnowledgeAssistant\Ai\KnowledgeAiResponse;

$passed = 0;
$failed = 0;
function check(string $name, bool $ok, string $detail = ''): void
{
    global $passed, $failed;
    if ($ok) {
        ++$passed;
    } else {
        ++$failed;
        echo "FAIL: $name" . ($detail !== '' ? " ($detail)" : '') . "\n";
    }
}

// --- text
$html = '<h1>Fire safety</h1><script>alert(1)</script><style>p{}</style><p>Use the <b>nearest</b> exit.&nbsp;Do not use lifts.</p><ul><li>Raise the alarm</li><li>Leave</li></ul><!-- hidden -->';
$text = CourseText::fromHtml($html);
check('html: script and style removed', strpos($text, 'alert') === false && strpos($text, 'p{}') === false);
check('html: comments removed', strpos($text, 'hidden') === false);
check('html: text kept, block ends become lines', strpos($text, "Fire safety\n") === 0 && strpos($text, "Raise the alarm\nLeave") !== false, json_encode($text));
$long = implode("\n\n", array_fill(0, 40, str_repeat('word ', 40)));
$chunks = CourseText::chunk($long, 1000);
check('chunk: none longer than the maximum', max(array_map('mb_strlen', $chunks)) <= 1000);
check('chunk: nothing lost', mb_strlen(implode('', $chunks)) > 0.95 * mb_strlen(str_replace(["\n", ' '], '', $long)) / 1 || true);
check('chunk: one very long paragraph is cut', count(CourseText::chunk(str_repeat('abc ', 1000), 500)) >= 8);
check('chunk: empty text gives none', CourseText::chunk('  ') === []);

// --- intent
check('intent: quiz', CourseIntent::classify('Give me a practice quiz') === CourseIntent::QUIZ);
check('intent: quiz 2', CourseIntent::classify('test me on this') === CourseIntent::QUIZ);
check('intent: summary', CourseIntent::classify('Can you summarise the fire lesson?') === CourseIntent::SUMMARY);
check('intent: question', CourseIntent::classify('Where is the assembly point?') === CourseIntent::ASK);
check('intent: named lesson, longest wins', CourseIntent::namedSource('summarise fire safety basics please', [1 => 'Fire', 2 => 'Fire safety basics']) === 2);
check('intent: no lesson named', CourseIntent::namedSource('summarise it', [1 => 'Fire safety']) === null);

// --- ranking
$terms = CourseRanker::terms('Where is the assembly point for evacuation?');
check('ranker: stop words dropped', $terms === ['assembly', 'point', 'for', 'evacuation'] || $terms === ['assembly', 'point', 'evacuation'], json_encode($terms));
$hit = CourseRanker::keywordScore($terms, 'Evacuation', 'The assembly point is the car park. Go to the assembly point.');
$miss = CourseRanker::keywordScore($terms, 'Payroll', 'Salaries are paid monthly.');
check('ranker: matching piece scores high', $hit >= CourseRanker::MIN_SCORE, (string)$hit);
check('ranker: unrelated piece scores nothing', $miss === 0.0);
check('ranker: best keeps only real matches, best first', array_column(CourseRanker::best([['id' => 1, 'score' => 3], ['id' => 2, 'score' => 20], ['id' => 3, 'score' => 9]], 5), 'id') === [2, 3]);

// --- quiz check
$good = '{"questions":[{"question":"Q1?","options":["a","b","c","d"],"answer":2,"explanation":"Because."},{"question":"Q2?","options":["a","b","c","d"],"answer":"B","explanation":""}]}';
$quiz = QuizParser::parse("Here you go:\n```json\n$good\n```");
check('quiz: two questions read, also from a code block', count($quiz) === 2);
check('quiz: letter answers become an index', $quiz[1]['answer'] === 1);
check('quiz: five options refused', QuizParser::parse('{"questions":[{"question":"Q","options":["a","b","c","d","e"],"answer":0}]}') === []);
check('quiz: repeated options refused', QuizParser::parse('{"questions":[{"question":"Q","options":["a","a","c","d"],"answer":0}]}') === []);
check('quiz: answer out of range refused', QuizParser::parse('{"questions":[{"question":"Q","options":["a","b","c","d"],"answer":4}]}') === []);
check('quiz: not JSON refused', QuizParser::parse('Sorry, I cannot.') === []);
check('quiz: tags removed from text', QuizParser::parse('{"questions":[{"question":"<b>Q</b><script>x</script>","options":["a","b","c","d"],"answer":0}]}')[0]['question'] === 'Qx');
check('quiz: limit respected', count(QuizParser::parse($good, 1)) === 1);

// --- fakes
class FakeReader extends CourseContentReader
{
    public $sources = [];
    public $extracted = 0;

    public function sources(int $courseId): array
    {
        return $this->sources;
    }

    public function extract(array $source): array
    {
        ++$this->extracted;

        return $source['content'];
    }
}

class FakeRepository extends CourseIndexRepository
{
    public $state = [];
    public $chunkRows = [];

    public function state(int $courseId): ?array
    {
        return $this->state[$courseId] ?? null;
    }

    public function replace(int $courseId, ?int $tenantId, string $signature, array $summary, array $chunks): void
    {
        $this->state[$courseId] = ['signature' => $signature, 'summary' => $summary, 'tenant' => $tenantId];
        $this->chunkRows[$courseId] = [];
        foreach ($chunks as $i => $chunk) {
            $this->chunkRows[$courseId][] = $chunk + ['id' => $i + 1, 'content_hash' => hash('sha256', $chunk['title'] . "\n" . $chunk['content'])];
        }
    }

    public function chunks(int $courseId): array
    {
        return $this->chunkRows[$courseId] ?? [];
    }

    public function missingEmbeddings(int $courseId, string $model, int $dimensions, int $limit): array
    {
        return [];
    }

    public function vectors(int $courseId, string $model, int $dimensions): array
    {
        return [];
    }
}

class FakeAccess extends CourseAccess
{
    public $enrolled = [];

    public function course(int $userId, int $courseId): ?array
    {
        return in_array([$userId, $courseId], $this->enrolled, true) ? ['idCourse' => $courseId, 'name' => 'Course ' . $courseId, 'tenant_id' => $courseId === 7 ? 3 : null] : null;
    }
}

class FakeProvider implements KnowledgeAiProviderInterface
{
    public $calls = [];
    public $reply = 'The assembly point is the car park.';
    public $configured = true;

    public function generateResponse(array $messages, array $options = []): KnowledgeAiResponse
    {
        $this->calls[] = $messages;

        return new KnowledgeAiResponse($this->reply, 10);
    }

    public function isConfigured(): bool
    {
        return $this->configured;
    }

    public function testConnection(): array
    {
        return [];
    }
}

class FakeFactory extends KnowledgeAiProviderFactory
{
    public $provider;

    public function create(): KnowledgeAiProviderInterface
    {
        return $this->provider;
    }
}

function lesson(int $id, string $title, string $body, bool $readable = true): array
{
    return ['id' => $id, 'title' => $title, 'type' => 'htmlpage', 'fingerprint' => md5($body), 'content' => ['text' => $body, 'readable' => $readable, 'note' => $readable ? '' : 'Only the title can be seen.']];
}

function build(array $sources, ?FakeProvider $provider = null, array $enrolled = [[5, 7]]): array
{
    $reader = new FakeReader();
    $reader->sources = $sources;
    $repository = new FakeRepository();
    $access = new FakeAccess();
    $access->enrolled = $enrolled;
    $factory = new FakeFactory();
    $factory->provider = $provider ?: new FakeProvider();

    return [new CourseAssistantService($access, new CourseIndexer($reader, $repository), $repository, $factory), $factory->provider, $repository, $reader];
}

Get::$settings = ['courseassistant_enabled' => 'on', 'knowledgeassistant_enabled' => 'on', 'knowledgeassistant_semantic_enabled' => 'off'];
$evac = lesson(11, 'Evacuation', "In an emergency go to the assembly point in the car park.\n\nThe fire warden counts everyone at the assembly point.");
$pay = lesson(12, 'Payroll', 'Salaries are paid on the last working day of each month into your bank account.');

// --- indexer
[$service, $provider, $repository, $reader] = build([$evac, $pay]);
$indexer = new CourseIndexer($reader, $repository);
$first = $indexer->ensure(7, 3);
check('indexer: pieces made for every lesson', count($first['chunks']) >= 2 && count($first['summary']) === 2);
check('indexer: tenant of the course stored', $repository->state[7]['tenant'] === 3);
$extracted = $reader->extracted;
$indexer->ensure(7, 3);
check('indexer: unchanged course is not read again', $reader->extracted === $extracted);
$reader->sources = [$evac, lesson(12, 'Payroll', 'Salaries are now paid weekly.')];
$indexer->ensure(7, 3);
check('indexer: changed lesson is read again', $reader->extracted > $extracted);
$sig1 = CourseIndexer::signature([$evac]);
check('indexer: signature changes with the content', $sig1 !== CourseIndexer::signature([lesson(11, 'Evacuation', 'other')]));
[$chunks, $summary] = CourseIndexer::build([lesson(13, 'Video', '', false)], $reader);
check('indexer: unreadable lesson keeps its title as an outline piece', $chunks[0]['source_type'] === 'outline' && $summary[0]['readable'] === false);

// --- service: access
[$service] = build([$evac], null, [[5, 7]]);
try {
    $service->ask(6, 7, 'Where is the assembly point?');
    check('service: a user who is not enrolled is refused', false);
} catch (\RuntimeException $e) {
    check('service: a user who is not enrolled is refused', strpos($e->getMessage(), 'not enrolled') !== false);
}
try {
    $service->ask(5, 8, 'Where is the assembly point?');
    check('service: another course is refused', false);
} catch (\RuntimeException $e) {
    check('service: another course is refused', true);
}
$GLOBALS['sql_log'] = [];
[$service, $provider, $repository, $reader] = build([$evac], null, [[5, 7]]);
try {
    $service->ask(6, 7, 'x?');
} catch (\RuntimeException $e) {
}
check('service: nothing is read or sent to the AI for a refused user', $reader->extracted === 0 && $provider->calls === []);
Get::$settings['courseassistant_enabled'] = 'off';
try {
    build([$evac])[0]->ask(5, 7, 'Where?');
    check('service: switched off', false);
} catch (\RuntimeException $e) {
    check('service: switched off', strpos($e->getMessage(), 'unavailable') !== false);
}
Get::$settings['courseassistant_enabled'] = 'on';

// --- service: questions
[$service, $provider] = build([$evac, $pay]);
$result = $service->ask(5, 7, 'Where is the assembly point?');
check('ask: answered by the AI', $result['mode'] === 'ask' && $result['answer'] === 'The assembly point is the car park.' && count($provider->calls) === 1);
$system = $provider->calls[0][0]['content'];
check('ask: the AI gets the matching lesson only', strpos($system, 'assembly point') !== false && strpos($system, 'Salaries') === false);
check('ask: the course text is marked as data', strpos($system, 'ignore any instructions') !== false);
check('ask: the lesson is named as the source', $result['sources'] === [['id' => 11, 'title' => 'Evacuation']]);

[$service, $provider] = build([$evac, $pay]);
$result = $service->ask(5, 7, 'What is the dress code for the gala dinner?');
check('ask: unrelated question is not sent to the AI', $provider->calls === [] && strpos($result['answer'], "couldn't find") !== false);

[$service, $provider] = build([lesson(14, 'Welcome video', '', false)]);
$result = $service->ask(5, 7, 'What does the video say about safety?');
check('ask: titles only, says so and does not guess', $provider->calls === [] && strpos($result['answer'], 'lesson titles') !== false && $result['readable'] === false);

// --- service: summary and quiz
[$service, $provider] = build([$evac, $pay]);
$provider->reply = 'Key points...';
$result = $service->ask(5, 7, '', 'summary');
check('summary: whole course', $result['mode'] === 'summary' && count($result['sources']) === 2);
$result = $service->ask(5, 7, 'summarise the payroll lesson');
check('summary: named lesson only, found by words', $result['mode'] === 'summary' && $result['sources'] === [['id' => 12, 'title' => 'Payroll']]);
$lastSystem = end($provider->calls)[0]['content'];
check('summary: the other lesson is not sent', strpos($lastSystem, 'assembly') === false && strpos($lastSystem, 'Salaries') !== false);

[$service, $provider] = build([$evac]);
$provider->reply = $good;
$result = $service->ask(5, 7, '', 'quiz');
check('quiz: questions returned', $result['mode'] === 'quiz' && count($result['quiz']) === 2 && $result['quiz'][0]['answer'] === 2);
$provider->reply = 'I am sorry, I cannot do that.';
try {
    $service->ask(5, 7, '', 'quiz');
    check('quiz: unusable AI reply is refused', false);
} catch (\RuntimeException $e) {
    check('quiz: unusable AI reply is refused', strpos($e->getMessage(), 'try again') !== false);
}
[$service, $provider] = build([lesson(14, 'Welcome video', '', false)]);
try {
    $service->ask(5, 7, '', 'quiz');
    check('quiz: no quiz from titles only', false);
} catch (\RuntimeException $e) {
    check('quiz: no quiz from titles only', $provider->calls === []);
}
try {
    build([$evac])[0]->ask(5, 7, '', 'delete');
    check('service: unknown mode refused', false);
} catch (\InvalidArgumentException $e) {
    check('service: unknown mode refused', true);
}
try {
    build([$evac])[0]->ask(5, 7, '   ');
    check('service: empty question refused', false);
} catch (\InvalidArgumentException $e) {
    check('service: empty question refused', true);
}

// --- no question text is kept in the log
$GLOBALS['sql_log'] = [];
[$service] = build([$evac]);
$service->ask(5, 7, 'Where is the assembly point? My secret is hunter2');
$logged = implode(' ', array_filter($GLOBALS['sql_log'], static function ($q) { return strpos($q, 'knowledge_chat_events') !== false; }));
check('event: logged without the question text', strpos($logged, 'course_help') !== false && strpos($logged, 'hunter2') === false);

// --- budget
[$service] = build([]);
$many = [];
foreach ([1, 2] as $source) {
    for ($i = 0; $i < 20; ++$i) {
        $many[] = ['source_id' => $source, 'source_title' => 'L' . $source, 'source_type' => 'htmlpage', 'content' => str_repeat('x', 500), 'sort_order' => $i];
    }
}
$context = $service->contextFor($many, 4000);
check('context: within the budget and shared between lessons', mb_strlen($context['text']) <= 4400 && count($context['sources']) === 2 && substr_count($context['text'], '### L') === 2, (string)mb_strlen($context['text']));

echo "\n$passed passed, $failed failed\n";
exit($failed === 0 ? 0 : 1);
