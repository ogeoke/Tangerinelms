<?php
// Usage: php plugins/CourseCreator/tests/course_creator.php
// Tests the Course Creator without a database, a browser or an AI provider: the text helpers, the checks on what the AI
// writes, the exports, the draft storage (tenant separation) and the service (who may use a course, what the AI is given,
// what is changed in a course).

define('IN_TANGERINE365', 1);
if (!class_exists('Util')) { class Util { public static function getSignature() { return 'test-signature'; } } }

$stub = sys_get_temp_dir() . '/cc_test_' . getmypid();
@mkdir($stub, 0777, true);
file_put_contents($stub . '/get.php', '<?php namespace Tangerine365\lib; class Get { public static $settings = []; public static function sett($k, $d = null) { return array_key_exists($k, self::$settings) ? self::$settings[$k] : $d; } public static function rel_path($x = "") { return ""; } }');
require_once $stub . '/get.php';

$GLOBALS['sql_log'] = [];
$GLOBALS['sql_rows'] = [];
$GLOBALS['tenant'] = null;
function sql_query($sql)
{
    $GLOBALS['sql_log'][] = $sql;

    return stripos(ltrim($sql), 'SELECT') === 0 ? false : true;
}
function sql_escape_string($s) { return addslashes((string)$s); }
function sql_get_current_date() { return 'NOW()'; }
function sql_insert_id() { return 41; }
function getDatabaseDriver() { return $GLOBALS['driver'] ?? 'mysqli'; }
function sql_affected_rows() { return $GLOBALS['affected'] ?? 1; }
function isCloudInstance() { return $GLOBALS['tenant'] !== null; }
function getCurrentTenantId() { return $GLOBALS['tenant']; }

// the audit log, recorded instead of sent
$GLOBALS['audit'] = [];
file_put_contents($stub . '/audit.php', '<?php namespace Tangerine365\lib\Audit; class AuditLog { public static function record($a, $e = []) { $GLOBALS["audit"][] = [$a, $e]; return true; } public static function resource($t, $id, $n, $x = []) { return ["type" => $t, "id" => $id, "name" => $n]; } public static function diff($o, $n) { return ["old" => $o, "new" => $n]; } }');
require_once $stub . '/audit.php';

foreach (['Plugin\\CourseCreator\\' => __DIR__ . '/../src/', 'Plugin\\KnowledgeAssistant\\Core\\' => __DIR__ . '/../../KnowledgeAssistant/src/Core/'] as $prefix => $dir) {
    spl_autoload_register(static function (string $class) use ($prefix, $dir): void {
        if (strpos($class, $prefix) === 0) {
            $file = $dir . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
            if (is_file($file)) {
                require_once $file;
            }
        }
    });
}

class QuestionRaw
{
    public $qtype = null;
    public $id_category = 0;
    public $quest_text = false;
    public $difficult = 3;
    public $time_assigned = 0;
    public $answers = [];
}
class AnswerRaw
{
    public $is_correct = 0;
    public $text = false;
    public $comment = false;
    public $score_correct = 0;
    public $score_penalty = 0;
}

use Tangerine365\lib\Get;
use Plugin\KnowledgeAssistant\Core\Ai\AiProviderInterface;
use Plugin\KnowledgeAssistant\Core\Ai\AiResponse;
use Plugin\KnowledgeAssistant\Core\Ai\ProviderFactory;
use Plugin\KnowledgeAssistant\Core\Limit\RateLimiter;
use Plugin\CourseCreator\Content\CourseScope;
use Plugin\CourseCreator\Content\MaterialReader;
use Plugin\CourseCreator\Draft\DraftExporter;
use Plugin\CourseCreator\Draft\DraftRepository;
use Plugin\CourseCreator\Draft\OutlineParser;
use Plugin\CourseCreator\Draft\QuestionParser;
use Plugin\CourseCreator\Export\ScormExport;
use Plugin\CourseCreator\Service\CourseCreatorService;
use Plugin\CourseCreator\Text\MaterialText;

$GLOBALS['scormThere'] = true;
$GLOBALS['scormCalls'] = [];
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
function throws(callable $fn, string $class, string $contains = ''): bool
{
    try {
        $fn();
    } catch (\Throwable $e) {
        return $e instanceof $class && ($contains === '' || stripos($e->getMessage(), $contains) !== false);
    }

    return false;
}

// --- text
check('text: scripts, styles and tags are removed', MaterialText::fromHtml('<h1>Safety</h1><script>x()</script><p>Use the <b>exit</b>.&nbsp;Now.</p>') === "Safety\nUse the exit. Now.");
check('text: clip keeps short text', MaterialText::clip('short', 100) === 'short');
check('text: clip cuts at a sentence end near the limit', MaterialText::clip('First sentence here. Second sentence goes on and on', 24) === 'First sentence here.');
check('text: clip of a zero budget is empty', MaterialText::clip('abc', 0) === '');
check('text: clip never exceeds the limit', mb_strlen(MaterialText::clip(str_repeat('word ', 100), 50)) <= 50);

// --- sharing the budget between lessons
$shared = MaterialReader::share(['Short' => 'tiny text', 'Long A' => str_repeat('a ', 400), 'Long B' => str_repeat('b ', 400)], 600);
check('share: every lesson keeps a block', strpos($shared, '### Short') !== false && strpos($shared, '### Long A') !== false && strpos($shared, '### Long B') !== false);
check('share: the short lesson is kept whole', strpos($shared, 'tiny text') !== false);
check('share: the total stays inside the budget plus the headings', mb_strlen($shared) <= 600 + 60);
check('share: long lessons get a similar room', abs(substr_count($shared, 'a ') - substr_count($shared, 'b ')) <= 2);
check('share: no texts, no output', MaterialReader::share([], 100) === '');

// --- questions the AI wrote
$good = static function (int $n = 1): string {
    $items = [];
    for ($i = 1; $i <= $n; ++$i) {
        $items[] = ['question' => "Question number $i about the fire exit?", 'options' => ["Right $i", "Wrong a $i", "Wrong b $i", "Wrong c $i"], 'answer' => 0, 'explanation' => 'It says so.'];
    }

    return json_encode(['questions' => $items]);
};
$parsed = QuestionParser::parse($good(4));
check('questions: four good questions are kept', count($parsed) === 4);
$letters = array_column($parsed, 'answer');
check('questions: the correct letter is not the same in two questions in a row, and not always A', $letters[0] !== $letters[1] && $letters[1] !== $letters[2] && $letters[2] !== $letters[3] && count(array_unique($letters)) >= 2);
check('questions: the correct option is still the right one after mixing', $parsed[0]['options'][$parsed[0]['answer']] === 'Right 1' && $parsed[1]['options'][$parsed[1]['answer']] === 'Right 2' && $parsed[3]['options'][$parsed[3]['answer']] === 'Right 4');
check('questions: the options keep four different entries', count(array_unique($parsed[2]['options'])) === 4);
check('questions: a fenced answer is read', count(QuestionParser::parse("Here you go:\n```json\n" . $good(1) . "\n```")) === 1);
check('questions: text with no JSON gives none', QuestionParser::parse('I cannot do that.') === []);
check('questions: three options are refused', QuestionParser::parse(json_encode(['questions' => [['question' => 'Q?', 'options' => ['a', 'b', 'c'], 'answer' => 0]]])) === []);
check('questions: repeated options are refused', QuestionParser::parse(json_encode(['questions' => [['question' => 'Q?', 'options' => ['a', 'a', 'b', 'c'], 'answer' => 0]]])) === []);
check('questions: an answer outside 0-3 is refused', QuestionParser::parse(json_encode(['questions' => [['question' => 'Q?', 'options' => ['a', 'b', 'c', 'd'], 'answer' => 4]]])) === []);
$letterQuestion = QuestionParser::parse(json_encode(['questions' => [['question' => 'Q?', 'options' => ['a', 'b', 'c', 'd'], 'answer' => 'C']]]))[0];
check('questions: a letter answer is understood', $letterQuestion['options'][$letterQuestion['answer']] === 'c');
check('questions: "all of the above" is refused', QuestionParser::parse(json_encode(['questions' => [['question' => 'Q?', 'options' => ['a', 'b', 'c', 'All of the above'], 'answer' => 3]]])) === []);
check('questions: "none of the above" is refused', QuestionParser::parse(json_encode(['questions' => [['question' => 'Q?', 'options' => ['a', 'b', 'c', 'None of the above'], 'answer' => 3]]])) === []);
check('questions: "both A and B" is refused', QuestionParser::parse(json_encode(['questions' => [['question' => 'Q?', 'options' => ['a', 'b', 'c', 'Both A and B'], 'answer' => 3]]])) === []);
check('questions: a repeated question is kept once', count(QuestionParser::parse(json_encode(['questions' => [
    ['question' => 'Where is the exit?', 'options' => ['a', 'b', 'c', 'd'], 'answer' => 0],
    ['question' => 'where is the EXIT', 'options' => ['e', 'f', 'g', 'h'], 'answer' => 1],
]]))) === 1);
check('questions: tags are stripped from text', QuestionParser::parse(json_encode(['questions' => [['question' => '<b>Q</b>?', 'options' => ['<i>a</i>', 'b', 'c', 'd'], 'answer' => 0]]]))[0]['question'] === 'Q?');
check('questions: no more than the asked number', count(QuestionParser::parse($good(6), 3)) === 3);
check('questions: junk items are skipped, not fatal', count(QuestionParser::parse(json_encode(['questions' => ['text', 5, null, ['question' => 'Q?', 'options' => ['a', 'b', 'c', 'd'], 'answer' => 1]]]))) === 1);

// --- description, objectives and outline the AI wrote
$outlineJson = json_encode(['description' => "This course shows new staff how to keep a workplace safe and what to do in a fire.\n\nIt is for all new starters.", 'objectives' => ['Identify fire exits', 'Explain the alarm routine', 'Use an extinguisher'], 'outline' => [['title' => 'Fire basics', 'points' => ['Causes', 'Exits']], ['title' => 'Response', 'points' => ['Alarm']]]]);
$outline = OutlineParser::parse($outlineJson);
check('outline: a good draft is kept', $outline !== null && count($outline['objectives']) === 3 && count($outline['outline']) === 2);
check('outline: fewer than three objectives are refused', OutlineParser::parse(json_encode(['description' => str_repeat('x', 80), 'objectives' => ['One', 'Two'], 'outline' => []])) === null);
check('outline: a very short description is refused', OutlineParser::parse(json_encode(['description' => 'Short', 'objectives' => ['a', 'b', 'c'], 'outline' => []])) === null);
check('outline: text that is not JSON is refused', OutlineParser::parse('Sorry, no.') === null);
$long = OutlineParser::parse(json_encode(['description' => str_repeat('Safe work matters. ', 200), 'objectives' => ['a', 'b', 'c'], 'outline' => []]));
check('outline: a long description is cut', $long !== null && mb_strlen($long['description']) <= OutlineParser::MAX_DESCRIPTION + 3);
$many = OutlineParser::parse(json_encode(['description' => str_repeat('x', 80), 'objectives' => range(1, 20), 'outline' => array_fill(0, 30, ['title' => 'M', 'points' => range(1, 20)])]));
check('outline: objectives are capped at 8, modules at 12, points at 8', count($many['objectives']) === 8 && count($many['outline']) === 12 && count($many['outline'][0]['points']) === 8);
$html = OutlineParser::descriptionHtml(['description' => "Line <script>x</script> one\n\nSecond", 'objectives' => ['Do <b>this</b>']]);
check('outline: the description html is escaped', strpos($html, '<script>') === false && strpos($html, '&lt;') !== false);
check('outline: paragraphs and the objective list are built', substr_count($html, '<p>') === 3 && strpos($html, '<ul><li>') !== false);
check('outline: objectives can be left out', strpos(OutlineParser::descriptionHtml(['description' => str_repeat('x', 50), 'objectives' => ['a']], false), '<ul>') === false);

// --- exports
$csv = DraftExporter::questionsCsv([['question' => '=HYPERLINK("http://evil")', 'options' => ['+1', '-2', '@x', 'plain, with comma'], 'answer' => 2, 'explanation' => 'He said "yes"']]);
check('export: csv starts with a byte order mark and a header', strpos($csv, "\xEF\xBB\xBF\"Question\"") === 0);
check('export: a formula cell is made safe', strpos($csv, "\"'=HYPERLINK") !== false && strpos($csv, "\"'+1\"") !== false && strpos($csv, "\"'-2\"") !== false && strpos($csv, "\"'@x\"") !== false);
check('export: quotes are doubled and commas kept inside a cell', strpos($csv, '"He said ""yes"""') !== false && strpos($csv, '"plain, with comma"') !== false);
check('export: the correct letter is written', strpos($csv, '"C"') !== false);
$text = DraftExporter::questionsText($parsed);
check('export: text marks the correct option once per question', substr_count($text, '  *') === 4);
check('export: the outline text has all three parts', ($t = DraftExporter::outlineText($outline)) && strpos($t, 'DESCRIPTION') !== false && strpos($t, '- Identify fire exits') !== false && strpos($t, '1. Fire basics') !== false);

// --- draft storage keeps tenants apart
$repo = new DraftRepository();
$GLOBALS['tenant'] = null;
$GLOBALS['sql_log'] = [];
$id = $repo->save(7, 'questions', 3, ['questions' => []], ['lessons' => ['A']]);
check('repository: a platform draft is saved with no tenant', strpos($GLOBALS['sql_log'][0], 'VALUES (NULL, 7') !== false && $id === 41);
$GLOBALS['tenant'] = 5;
$GLOBALS['sql_log'] = [];
$repo->save(7, 'questions', 3, [], []);
check('repository: a tenant draft is saved with its tenant', strpos($GLOBALS['sql_log'][0], 'VALUES (5, 7') !== false);
$GLOBALS['sql_log'] = [];
$GLOBALS['tenant'] = null;
$GLOBALS['affected'] = 1;
check('repository: claim changes the status only if it still is the old one, on the platform only, and says it did', $repo->claim(9, 'draft', 'creating') === true && strpos($GLOBALS['sql_log'][0], "SET status = 'creating'") !== false && strpos($GLOBALS['sql_log'][0], "AND status = 'draft'") !== false && strpos($GLOBALS['sql_log'][0], 'tenant_id IS NULL') !== false);
$GLOBALS['affected'] = 0;
check('repository: claim says no when another click got there first', $repo->claim(9, 'draft', 'creating') === false);
unset($GLOBALS['affected']);
$GLOBALS['tenant'] = 5;
$repo->claim(9, 'draft', 'creating');
check('repository: claim is limited to the tenant', strpos(end($GLOBALS['sql_log']), 'tenant_id = 5') !== false);
$GLOBALS['tenant'] = null;
foreach (['find' => static function ($r) { $r->find(9); }, 'forCourse' => static function ($r) { $r->forCourse(7); }, 'setStatus' => static function ($r) { $r->setStatus(9, 'used'); }, 'updateContent' => static function ($r) { $r->updateContent(9, []); }] as $name => $call) {
    $GLOBALS['sql_log'] = [];
    $GLOBALS['tenant'] = 5;
    $call($repo);
    check("repository: $name is limited to the tenant", strpos(end($GLOBALS['sql_log']), 'tenant_id = 5') !== false);
    $GLOBALS['sql_log'] = [];
    $GLOBALS['tenant'] = null;
    $call($repo);
    check("repository: $name on the platform sees no tenant's drafts", strpos(end($GLOBALS['sql_log']), 'tenant_id IS NULL') !== false);
}
$GLOBALS['tenant'] = null;

// --- the service
class FakeScope extends CourseScope
{
    public $courses = [7 => ['id' => 7, 'name' => 'Fire safety', 'code' => 'FS1', 'description' => '<p>Old</p>'], 88 => ['id' => 88, 'name' => 'Edited title', 'code' => 'AI-1', 'description' => '']];

    public function __construct()
    {
    }

    public function course(int $courseId): ?array
    {
        return $this->courses[$courseId] ?? null;
    }
}

class FakeReader extends MaterialReader
{
    public $lessons = [];

    public function lessons(int $courseId): array
    {
        return $courseId === 7 ? $this->lessons : [];
    }

    public function read(array $lesson): array
    {
        return ['text' => $lesson['text'], 'note' => $lesson['text'] === '' ? 'No text.' : ''];
    }
}

class FakeDrafts extends DraftRepository
{
    public $rows = [];
    public $next = 1;
    public $statuses = [];

    public function save(int $courseId, string $kind, int $userId, array $content, array $sources): int
    {
        $this->rows[$this->next] = ['id' => $this->next, 'course_id' => $courseId, 'kind' => $kind, 'status' => 'draft', 'created_by' => $userId, 'created_at' => 'now', 'content' => $content, 'sources' => $sources];

        return $this->next++;
    }

    public function find(int $id): ?array
    {
        return $this->rows[$id] ?? null;
    }

    public function forCourse(int $courseId, int $limit = 30): array
    {
        return array_values(array_filter($this->rows, static function ($r) use ($courseId) {
            return $r['course_id'] === $courseId;
        }));
    }

    public function setStatus(int $id, string $status): bool
    {
        $this->rows[$id]['status'] = $status;
        $this->statuses[] = [$id, $status];

        return true;
    }

    public $claimFails = false;

    public function claim(int $id, string $from, string $to): bool
    {
        if ($this->claimFails || ($this->rows[$id]['status'] ?? '') !== $from) {
            return false;
        }
        $this->rows[$id]['status'] = $to;
        $this->statuses[] = [$id, $to];

        return true;
    }

    public function updateContent(int $id, array $content): bool
    {
        $this->rows[$id]['content'] = $content;

        return true;
    }

    public function setCourse(int $id, int $courseId): bool
    {
        $this->rows[$id]['course_id'] = $courseId;

        return true;
    }

    public function openCourseDrafts(int $userId, int $limit = 20): array
    {
        return array_values(array_filter($this->rows, static function ($r) use ($userId) {
            return $r['course_id'] === 0 && $r['kind'] === 'course' && $r['created_by'] === $userId && $r['status'] === 'draft';
        }));
    }
}

class FakeProvider implements AiProviderInterface, \Plugin\KnowledgeAssistant\Core\Ai\StreamingProviderInterface
{
    public $calls = [];
    public $reply = '';
    public $configured = true;

    public $streamCalls = 0;
    /** @var string[]|null pieces to stream; null streams the reply in three parts */
    public $pieces = null;

    public function generateResponse(array $messages, array $options = []): AiResponse
    {
        $this->calls[] = $messages;

        return new AiResponse($this->reply, 10);
    }

    public function streamResponse(array $messages, array $options, callable $onDelta): AiResponse
    {
        $this->calls[] = $messages;
        ++$this->streamCalls;
        $pieces = $this->pieces ?? [substr($this->reply, 0, 20), substr($this->reply, 20, 40), substr($this->reply, 60)];
        if ($pieces === []) {
            return new AiResponse('', 0, true);
        }
        $text = '';
        foreach ($pieces as $piece) {
            $text .= $piece;
            if ($onDelta($piece) === false) {
                return new AiResponse($text, 5, true);
            }
        }

        return new AiResponse($text, 10);
    }

    public function isConfigured(): bool
    {
        return $this->configured;
    }

    public function testConnection(): array
    {
        return ['success' => true];
    }
}

class FakeImages implements \Plugin\KnowledgeAssistant\Core\Image\ImageGeneratorInterface
{
    public $prompts = [];
    public $fail = null;
    public $bytes = null;
    /** @var int|null the number of the call (from 1) that fails, the others work */
    public $failAt = null;

    public function isConfigured(): bool
    {
        return true;
    }

    public function generate(string $prompt, string $shape = 'wide'): \Plugin\KnowledgeAssistant\Core\Image\GeneratedImage
    {
        $this->prompts[] = [$prompt, $shape];
        if ($this->fail !== null || ($this->failAt !== null && count($this->prompts) === $this->failAt)) {
            throw $this->fail ?? new \Plugin\KnowledgeAssistant\Core\Ai\AiException('The picture service is busy. Please try again in a minute.');
        }

        return new \Plugin\KnowledgeAssistant\Core\Image\GeneratedImage($this->bytes ?? makePicture('png', 400, 250), 'image/png', 900);
    }
}

function makePicture(string $type, int $w, int $h, bool $alpha = false): string
{
    $im = imagecreatetruecolor($w, $h);
    if ($alpha) {
        imagealphablending($im, false);
        imagefill($im, 0, 0, imagecolorallocatealpha($im, 255, 0, 0, 127));
        imagesavealpha($im, true);
    } else {
        imagefill($im, 0, 0, imagecolorallocate($im, 10, 120, 200));
    }
    ob_start();
    $type === 'png' ? imagepng($im) : ($type === 'webp' ? imagewebp($im) : ($type === 'gif' ? imagegif($im) : imagejpeg($im)));

    return (string)ob_get_clean();
}

class FakeFactory extends ProviderFactory
{
    public $provider;
    public $images = null;

    public function createImages(): ?\Plugin\KnowledgeAssistant\Core\Image\ImageGeneratorInterface
    {
        return $this->images;
    }

    public function create(): AiProviderInterface
    {
        return $this->provider;
    }
}

class FakeLimiter extends RateLimiter
{
    public $allow = true;
    public $asked = [];

    public function __construct()
    {
    }

    public function consume(int $userId, int $maximum = 20, int $windowSeconds = 60): bool
    {
        $this->asked[] = [$userId, $maximum, $windowSeconds];

        return $this->allow;
    }
}

$page = str_repeat('The fire warden counts everyone at the assembly point in the car park. ', 6);
class FakeBuilder extends \Plugin\CourseCreator\Content\CourseBuilder
{
    public $calls = [];
    public $fail = null;
    public $failedLessons = [];

    public function create(array $draft, int $userId, string $code): array
    {
        $this->calls[] = [$draft, $userId, $code];
        if ($this->fail !== null) {
            throw $this->fail;
        }

        return ['course_id' => 88, 'failed' => $this->failedLessons];
    }
}

class FakeTests extends \Plugin\CourseCreator\Content\TestBuilder
{
    public $calls = [];
    public $fail = null;

    public function create(int $courseId, string $title, array $questions, int $userId, array $options = []): array
    {
        $this->calls[] = [$courseId, $title, $questions, $userId, $options];
        if ($this->fail !== null) {
            throw $this->fail;
        }

        return ['test_id' => 501, 'organization_id' => 902, 'questions' => count($questions)];
    }
}

class FakeUnanswered extends \Plugin\KnowledgeAssistant\Core\Unanswered\UnansweredStore
{
    public $rows = [];
    public $marks = [];
    public $released = [];

    public function forCourse(int $courseId, string $status = 'open', int $limit = 100): array
    {
        return array_values(array_filter($this->rows, static function ($r) use ($courseId, $status) {
            return $r['course_id'] === $courseId && $r['status'] === $status;
        }));
    }

    public function countOpen(int $courseId): int
    {
        return count($this->forCourse($courseId));
    }

    public function open(int $courseId, array $ids): array
    {
        $out = [];
        foreach ($ids as $id) {
            if (isset($this->rows[$id]) && $this->rows[$id]['course_id'] === $courseId && $this->rows[$id]['status'] === 'open') {
                $out[] = ['id' => (int)$id, 'question' => $this->rows[$id]['question'], 'times' => $this->rows[$id]['times']];
            }
        }

        return $out;
    }

    public function mark(int $courseId, array $ids, string $status, ?int $draftId = null): int
    {
        $n = 0;
        foreach ($ids as $id) {
            if (isset($this->rows[$id]) && $this->rows[$id]['course_id'] === $courseId) {
                $this->rows[$id]['status'] = $status;
                $this->rows[$id]['draft_id'] = $draftId;
                $n++;
            }
        }
        $this->marks[] = [$ids, $status, $draftId];

        return $n;
    }

    public function release(int $courseId, int $draftId): int
    {
        $this->released[] = [$courseId, $draftId];
        foreach ($this->rows as $id => $r) {
            if ($r['course_id'] === $courseId && ($r['draft_id'] ?? null) === $draftId && $r['status'] === 'drafted') {
                $this->rows[$id]['status'] = 'open';
            }
        }

        return 1;
    }
}

class FakeFaqs extends \Plugin\CourseCreator\Content\FaqBuilder
{
    public $calls = [];
    public $fail = null;

    public function create(int $courseId, string $title, array $items, int $userId): array
    {
        $this->calls[] = [$courseId, $title, $items, $userId];
        if ($this->fail !== null) {
            throw $this->fail;
        }

        return ['faq_id' => 61, 'organization_id' => 903, 'items' => count($items)];
    }
}

$GLOBALS['imageDir'] = sys_get_temp_dir() . '/cc_img_' . getmypid();
function build(array $lessons = null): array
{
    exec('rm -rf ' . escapeshellarg($GLOBALS['imageDir']));
    global $page;
    $scope = $GLOBALS['scope'] = new FakeScope();
    $reader = new FakeReader();
    $reader->lessons = $lessons ?? [
        ['id' => 11, 'title' => 'Evacuation', 'type' => 'htmlpage', 'resource_id' => 1, 'text' => $page],
        ['id' => 12, 'title' => 'Empty page', 'type' => 'htmlpage', 'resource_id' => 2, 'text' => ''],
    ];
    $drafts = new FakeDrafts();
    $provider = new FakeProvider();
    $factory = new FakeFactory('coursecreator');
    $factory->provider = $provider;
    $limiter = new FakeLimiter();
    $written = new ArrayObject();
    $builder = new FakeBuilder();
    $service = new CourseCreatorService($scope, $reader, $drafts, $factory, $limiter, static function (int $course, string $html) use ($written): bool {
        $written[] = [$course, $html];

        return true;
    }, $builder, $GLOBALS['scormExport'] = new ScormExport(static function (): bool {
        return $GLOBALS['scormThere'];
    }, static function (array $course, string $version, int $userId): array {
        $GLOBALS['scormCalls'][] = [$course, $version, $userId];

        return ['token' => str_repeat('a', 32), 'url' => 'index.php?r=alms/scormconverter/result&token=' . str_repeat('a', 32), 'lessons' => 3, 'skipped' => ['Not written'], 'bytes' => 100];
    }), $GLOBALS['tests'] = new FakeTests(), $GLOBALS['unanswered'] = new FakeUnanswered(), $GLOBALS['faqs'] = new FakeFaqs(), $GLOBALS['imageStore'] = new \Plugin\CourseCreator\Image\ImageStore($GLOBALS['imageDir'] . '/drafts', $GLOBALS['imageDir'] . '/public'), $GLOBALS['imageLimiter'] = new FakeLimiter(), static function (string $token, int $course, int $user, string $title): array {
        $GLOBALS['scormImports'][] = [$token, $course, $user, $title];
        if (!empty($GLOBALS['scormImportFails'])) {
            throw new RuntimeException('This site keeps course files outside the server.');
        }

        return ['package_id' => 7];
    });
    $GLOBALS['factory'] = $factory;
    $factory->images = $GLOBALS['fakeImages'] = new FakeImages();

    $GLOBALS['builder'] = $builder;

    return [$service, $provider, $drafts, $limiter, $written];
}

[$service, $provider, $drafts, $limiter, $written] = build();
$provider->reply = $good(5);
$id = $service->draftQuestions(3, 7, [11], '', 5, 'medium');
check('service: questions are drafted and saved', $id === 1 && count($drafts->rows[1]['content']['questions']) === 5 && $drafts->rows[1]['kind'] === 'questions');
check('service: the AI is given the lesson text', strpos($provider->calls[0][0]['content'], '### Evacuation') !== false);
check('service: the AI is told the material is data', stripos($provider->calls[0][0]['content'], 'ignore any instructions') !== false);
check('service: the AI is asked for the right number and level', strpos($provider->calls[0][0]['content'], 'exactly 5') !== false && strpos($provider->calls[0][0]['content'], 'medium') !== false);
check('service: the sources name the lessons used', $drafts->rows[1]['sources']['lessons'] === ['Evacuation'] && $drafts->rows[1]['sources']['pasted'] === false);
check('service: the rate limit is asked per hour', $limiter->asked[0][0] === 3 && $limiter->asked[0][2] === 3600);
check('service: the draft is audited with the course', end($GLOBALS['audit'])[1]['event_type'] === 'course_creator.questions_drafted' && end($GLOBALS['audit'])[1]['resource']['id'] === 7);
check('service: drafting changes nothing in the course', $written->count() === 0);

[$service, $provider, $drafts] = build();
$provider->reply = $good(3);
check('service: a course the administrator may not use is refused before anything is read', throws(function () use ($service) { $service->draftQuestions(3, 99, [11], '', 5, 'easy'); }, RuntimeException::class, 'not found') && $provider->calls === []);
check('service: an unknown difficulty is refused', throws(function () use ($service) { $service->draftQuestions(3, 7, [11], '', 5, 'impossible'); }, InvalidArgumentException::class));
check('service: lessons with no text and no pasted text give a clear refusal', throws(function () use ($service) { $service->draftQuestions(3, 7, [12], '', 5, 'easy'); }, InvalidArgumentException::class, 'Empty page') && $provider->calls === []);
check('service: a lesson of another course is ignored', throws(function () use ($service) { $service->draftQuestions(3, 7, [999], '', 5, 'easy'); }, InvalidArgumentException::class, 'not enough text'));
$service->draftQuestions(3, 7, [], str_repeat('Pasted facts about the new policy. ', 12), 3, 'easy');
check('service: pasted text alone is enough', count($provider->calls) === 1 && strpos($provider->calls[0][0]['content'], 'Pasted facts') !== false);
check('service: only the fact that text was pasted is kept, not the text', $drafts->rows[1]['sources']['pasted'] === true && strpos(json_encode($drafts->rows[1]), 'Pasted facts') === false);
$service->draftQuestions(3, 7, [11], str_repeat('Extra pasted words. ', 20), 3, 'easy');
check('service: pasted text and lessons are used together', strpos($provider->calls[1][0]['content'], 'Evacuation') !== false && strpos($provider->calls[1][0]['content'], 'Extra pasted words') !== false);
$service->draftQuestions(3, 7, [], str_repeat('Pasted facts about the new policy. ', 12), 99, 'easy');
check('service: the number of questions is limited', strpos(end($provider->calls)[0]['content'], 'exactly 15') !== false);
$service->draftQuestions(3, 7, [], str_repeat('Pasted facts about the new policy. ', 12), 0, 'easy');
check('service: and has a minimum of three', strpos(end($provider->calls)[0]['content'], 'exactly 3 ') !== false);
Get::$settings['coursecreator_max_material_chars'] = '2000';
$providerCalls = count($provider->calls);
$service->draftQuestions(3, 7, [], str_repeat('Long pasted sentence number one. ', 400), 3, 'easy');
check('service: the material given to the AI is limited by the setting', mb_strlen($provider->calls[$providerCalls][0]['content']) < 4200);
Get::$settings = [];

[$service, $provider, $drafts, $limiter] = build();
$provider->reply = 'I am sorry, I cannot.';
check('service: an unusable AI reply is refused and nothing is saved', throws(function () use ($service) { $service->draftQuestions(3, 7, [11], '', 5, 'easy'); }, RuntimeException::class, 'usable') && $drafts->rows === []);
$provider->reply = '';
check('service: an empty AI reply is refused', throws(function () use ($service) { $service->draftQuestions(3, 7, [11], '', 5, 'easy'); }, RuntimeException::class));
$provider->configured = false;
check('service: an AI that is not configured is explained', throws(function () use ($service) { $service->draftQuestions(3, 7, [11], '', 5, 'easy'); }, RuntimeException::class, 'configured'));
$provider->configured = true;
$limiter->allow = false;
$before = count($provider->calls);
check('service: over the rate limit is refused before the AI is asked', throws(function () use ($service) { $service->draftQuestions(3, 7, [11], '', 5, 'easy'); }, RuntimeException::class, 'Too many') && count($provider->calls) === $before);

// description
[$service, $provider, $drafts, $limiter, $written] = build();
$provider->reply = $outlineJson;
$GLOBALS['audit'] = [];
$oid = $drafts->save(7, 'outline', 3, OutlineParser::parse($outlineJson), []);
$service->useDescription(3, $oid, true);
check('service: the description is written to the right course', $written->count() === 1 && $written[0][0] === 7 && strpos($written[0][1], 'keep a workplace safe') !== false);
check('service: the objectives are added as a list', strpos($written[0][1], '<li>Identify fire exits</li>') !== false);
check('service: the draft is marked used', $drafts->rows[$oid]['status'] === 'used');
$applied = end($GLOBALS['audit'])[1];
check('service: the change is audited with the old and new description', $applied['event_type'] === 'course_creator.description_applied' && $applied['changes']['old']['description'] === '<p>Old</p>' && strpos($applied['changes']['new']['description'], 'keep a workplace safe') !== false);
$service->useDescription(3, $oid, false);
check('service: the objectives can be left out', strpos($written[1][1], '<ul>') === false);
$qid = $drafts->save(7, 'questions', 3, ['questions' => [], 'description' => 'A description that would be usable if the kind were not checked.'], []);
check('service: a questions draft cannot become the description', throws(function () use ($service, $qid) { $service->useDescription(3, $qid, true); }, InvalidArgumentException::class, 'cannot be used') && $written->count() === 2);
$service->discard(3, $oid);
check('service: a discarded draft is marked and audited', $drafts->rows[$oid]['status'] === 'discarded' && end($GLOBALS['audit'])[1]['event_type'] === 'course_creator.draft_discarded');
check('service: a discarded draft cannot be applied', throws(function () use ($service, $oid) { $service->useDescription(3, $oid, true); }, InvalidArgumentException::class) && $written->count() === 2);
check('service: an unknown draft is not found', throws(function () use ($service) { $service->draft(500); }, RuntimeException::class, 'not found'));
$drafts->rows[9] = ['id' => 9, 'course_id' => 99, 'kind' => 'outline', 'status' => 'draft', 'created_by' => 1, 'created_at' => 'now', 'content' => $outline, 'sources' => []];
check('service: a draft of a course the administrator may not use is refused', throws(function () use ($service) { $service->draft(9); }, RuntimeException::class, 'not found') && throws(function () use ($service) { $service->useDescription(3, 9, true); }, RuntimeException::class) && $written->count() === 2);
$overview = $service->overview(7);
check('service: the overview has the lessons and the drafts', count($overview['lessons']) === 2 && $overview['course']['name'] === 'Fire safety' && count($overview['drafts']) >= 2);
check('service: the overview of a forbidden course is refused', throws(function () use ($service) { $service->overview(99); }, RuntimeException::class));

// --- the screens escape everything the AI or the author wrote
if (!function_exists('getContentHeader')) { function getContentHeader($title, $breadcrumbs = []) { return '<h1>' . $title . '</h1>'; } }
if (!class_exists('Lang', false)) { class Lang { public static function t($key, $module = '', $subs = [], $lang = false, $default = false) { return $default !== false ? $default : $key; } } }
function renderView(string $view, array $vars): string
{
    extract($vars);
    ob_start();
    include __DIR__ . '/../Features/appLms/admin/views/coursecreator/' . $view . '.php';

    return (string)ob_get_clean();
}
$evil = '<script>alert(1)</script>';
$draftView = renderView('draft', ['token' => 'tok', 'draft' => [
    'id' => 4, 'course_id' => 7, 'kind' => 'questions', 'status' => 'draft', 'created_at' => 'now', 'course' => ['name' => $evil],
    'sources' => ['lessons' => [$evil], 'pasted' => false, 'skipped' => [$evil => $evil]],
    'content' => ['questions' => [['question' => $evil, 'options' => [$evil, 'b', 'c', 'd'], 'answer' => 0, 'explanation' => $evil]]],
]]);
check('view: a question draft shows no raw markup from the AI', strpos($draftView, '<script>') === false && strpos($draftView, '&lt;script&gt;') !== false);
check('view: a question draft carries the session token on its forms', strpos($draftView, 'value="tok"') !== false);
$outlineView = renderView('draft', ['token' => 'tok', 'draft' => [
    'id' => 5, 'course_id' => 7, 'kind' => 'outline', 'status' => 'draft', 'created_at' => 'now', 'course' => ['name' => 'C'], 'sources' => [],
    'content' => ['description' => $evil . "\n\nSecond", 'objectives' => [$evil], 'outline' => [['title' => $evil, 'points' => [$evil]]]],
]]);
check('view: an outline draft shows no raw markup from the AI', strpos($outlineView, '<script>') === false);
check('view: an outline draft offers to use it, a discarded one does not', strpos($outlineView, 'Use as the course description') !== false
    && strpos(renderView('draft', ['token' => 't', 'draft' => ['id' => 5, 'course_id' => 7, 'kind' => 'outline', 'status' => 'discarded', 'created_at' => 'now', 'course' => ['name' => 'C'], 'sources' => [], 'content' => ['description' => 'd', 'objectives' => [], 'outline' => []]]]), 'Use as the course description') === false);
$showView = renderView('show', ['token' => 'tok', 'courseId' => 7, 'levels' => ['easy', 'medium', 'hard'], 'courseLevels' => [], 'canCreate' => false, 'openCourses' => [], 'courses' => [['id' => 7, 'name' => $evil, 'code' => $evil]],
    'overview' => ['course' => ['name' => $evil], 'lessons' => [['id' => 11, 'title' => $evil, 'type' => 'htmlpage']], 'drafts' => [['id' => 1, 'kind' => 'questions', 'status' => $evil, 'created_at' => 'now']]]]);
check('view: the course screen shows no raw markup from course data', strpos($showView, '<script>') === false);
$plannerView = renderView('show', ['token' => 'tok', 'courseId' => 0, 'levels' => ['easy'], 'courseLevels' => ['beginner', 'intermediate'], 'canCreate' => true, 'openCourses' => [], 'overview' => null]);
check('view: with no course the screen is the planner of a whole new course, with no course picker', strpos($plannerView, 'alms/coursecreator/newcourse') !== false && strpos($plannerView, 'name="course_id"') === false && strpos($plannerView, 'Choose a course') === false);
check('view: the course screen has the anchor for the questions and no outline part', strpos($showView, 'id="cc-questions"') !== false && strpos($showView, 'cc-outline') === false);
$testScreen = renderView('show', ['token' => 'tok', 'courseId' => 7, 'section' => 'questions', 'testId' => 5, 'faqId' => 0, 'levels' => ['easy'], 'courseLevels' => ['beginner'], 'canCreate' => true, 'openCourses' => [], 'unanswered' => ['keeping' => true, 'days' => 30, 'questions' => [], 'total' => 0], 'overview' => ['course' => ['name' => 'C'], 'lessons' => [], 'drafts' => [['id' => 1, 'kind' => 'questions', 'status' => 'draft', 'created_at' => 'x']]]]);
check('view: opened from a test the page shows only the questions part, for that test', strpos($testScreen, 'name="test_id" value="5"') !== false && strpos($testScreen, 'id="cc-questions"') !== false && strpos($testScreen, 'id="cc-faqs"') === false && strpos($testScreen, 'Earlier drafts') === false);
$faqScreen = renderView('show', ['token' => 'tok', 'courseId' => 7, 'section' => 'faqs', 'testId' => 0, 'faqId' => 9, 'levels' => ['easy'], 'courseLevels' => ['beginner'], 'canCreate' => true, 'openCourses' => [], 'unanswered' => ['keeping' => true, 'days' => 30, 'questions' => [['id' => 1, 'question' => 'Q?', 'times' => 2, 'last_seen' => 'x']], 'total' => 1], 'overview' => ['course' => ['name' => 'C'], 'lessons' => [], 'drafts' => []]]);
check('view: opened from an FAQ the page shows only the learners\' questions, for that FAQ', strpos($faqScreen, 'name="faq_id" value="9"') !== false && strpos($faqScreen, 'id="cc-faqs"') !== false && strpos($faqScreen, 'id="cc-questions"') === false);
check('view: the screens use the LMS buttons and content header, not their own colours', strpos($plannerView . $showView, 'forma-button') !== false && strpos($plannerView . $showView, '<h1>') !== false && !preg_match('/#[0-9a-f]{6}.*background|background:\s*#(?!fff)/i', preg_replace('/border: 1px solid #e4e4e4/', '', $plannerView . $showView)));
check('view: the course screen posts with the token to both actions', substr_count($showView, 'value="tok"') === 1 && strpos($showView, 'alms/coursecreator/questions') !== false);

// --- where the AI help sits in the LMS (Event.php): in the course's content and on the course list, only for who may use it
$eventSource = (string)file_get_contents(__DIR__ . '/../Event.php');
check('event: the SCORM Builder has no menu entry of its own; it is offered in the course (one entry in the Create new list), on the course list and inside the test, FAQ and SCORM screens', strpos((string)file_get_contents(__DIR__ . '/../Plugin.php'), "'isActive' => false") !== false && strpos($eventSource, "'lms.test.questions.actions'") !== false && strpos($eventSource, "'lms.faq.list.actions'") !== false && strpos($eventSource, "'lms.scorm.create.actions'") !== false && strpos($eventSource, "'lms.course.new.actions'") !== false && strpos($eventSource, "'lms.course.list.actions'") === false && substr_count($eventSource, "'lms.lomanager.create_menu'") === 1);
check('event: nothing is offered unless the plugin, the AI and the permission are all there', strpos($eventSource, 'isAvailable()') !== false && strpos($eventSource, "checkPerm('view', true, 'coursecreator', 'lms')") !== false && strpos($eventSource, "checkPerm('add', true, 'course', 'lms')") !== false);
check('event: the buttons point at that course and that test or FAQ only', strpos($eventSource, "course_id=' . \$courseId . '&amp;section=questions&amp;test_id=' . \$testId") !== false && strpos($eventSource, "section=faqs&amp;faq_id=' . \$faqId") !== false);

// the controller changes things only by POST with the token
$controller = (string)file_get_contents(__DIR__ . '/../Features/appLms/admin/controllers/CoursecreatorAlmsController.php');
foreach (['questions', 'newcourse', 'savecourse', 'apply', 'discard'] as $action) {
    check("controller: $action requires a posted token", preg_match('/function ' . $action . '\(\)\s*\{\s*\$this->post\(\);/', $controller) === 1);
}
check('controller: the token is compared in constant time', strpos($controller, 'hash_equals') !== false);

require __DIR__ . '/course_creation.inc.php';
require __DIR__ . '/scorm_export.inc.php';

// --- the plugin stands on the Knowledge AI Assistant only
$offenders = [];
$scanned = 0;
$all = new RecursiveIteratorIterator(new RecursiveDirectoryIterator((string)realpath(__DIR__ . '/..'), FilesystemIterator::SKIP_DOTS));
foreach ($all as $file) {
    $path = str_replace('\\', '/', $file->getPathname());
    if ($file->isFile() && substr($path, -4) === '.php' && strpos($path, '/tests/') === false) {
        ++$scanned;
        if (preg_match('/Plugin\\\\+(?:KnowledgeAssistant\\\\++(?!Core\\\\|Plugin\\b)|(?:KnowledgeRepository|CourseAssistant)\\\\)/', (string)file_get_contents($path))) {
            $offenders[] = basename($path);
        }
    }
}
check('plugin: uses no code from the Knowledge Assistant, Knowledge Repository or Course Assistant', $offenders === [], implode(', ', $offenders));
check('plugin: the check above really looked at the files of the plugin', $scanned > 8, 'files looked at: ' . $scanned);
$manifest = (string)file_get_contents(__DIR__ . '/../manifest.xml');
check('plugin: the manifest requires the Knowledge AI Assistant and nothing else', (function () { $deps = (array)simplexml_load_file(__DIR__ . '/../manifest.xml')->dependencies->dependency; $required = []; $optional = []; foreach (simplexml_load_file(__DIR__ . '/../manifest.xml')->dependencies->dependency as $d) { if ((string)$d->required === 'true') { $required[] = (string)$d->name; } else { $optional[] = (string)$d->name; } } return [$required, $optional]; })()[0] === ['KnowledgeAssistant']);
$uses = '';
foreach (['src/Service/CourseCreatorService.php'] as $f) {
    $uses .= (string)file_get_contents(__DIR__ . '/../' . $f);
}
check('plugin: the AI is reached only through the factory of the Knowledge AI Assistant', strpos($uses, "new ProviderFactory('coursecreator')") !== false && stripos($uses, 'OpenAiProvider') === false && stripos($uses, 'curl') === false);
$sqlFiles = ['mysqli', 'mssql'];
foreach ($sqlFiles as $driver) {
    $sql = (string)file_get_contents(__DIR__ . '/../db/' . $driver . '/install.sql');
    check("plugin: $driver install creates the draft table with a tenant column", stripos($sql, 'coursecreator_drafts') !== false && stripos($sql, 'tenant_id') !== false);
    check("plugin: $driver uninstall drops it", stripos((string)file_get_contents(__DIR__ . '/../db/' . $driver . '/uninstall.sql'), 'DROP TABLE') !== false);
}

// ---- FAQs from unanswered questions
function faqReply(array $items): string
{
    return json_encode(['faqs' => $items]);
}
function seedQuestions(): void
{
    $GLOBALS['unanswered']->rows = [
        1 => ['id' => 1, 'course_id' => 7, 'status' => 'open', 'question' => 'Where do we meet when the alarm sounds?', 'times' => 3],
        2 => ['id' => 2, 'course_id' => 7, 'status' => 'open', 'question' => 'Who pays for my parking?', 'times' => 1],
        3 => ['id' => 3, 'course_id' => 99, 'status' => 'open', 'question' => 'Question of another course', 'times' => 1],
        4 => ['id' => 4, 'course_id' => 7, 'status' => 'dismissed', 'question' => 'Already set aside question', 'times' => 1],
    ];
}
$answer = 'Everyone goes to the assembly point in the car park and the fire warden counts them there.';
[$service, $provider, $drafts, $limiter, $written] = build();
seedQuestions();
$un = $GLOBALS['unanswered'];
Get::$settings = [];
$info = $service->unansweredQuestions(7);
check('faq: with the setting off the screen says nothing is kept', $info['keeping'] === false && $info['days'] === 0);
Get::$settings['knowledgeassistant_unanswered_days'] = '30';
$info = $service->unansweredQuestions(7);
check('faq: with the setting on the open questions of the course are listed', $info['keeping'] === true && $info['days'] === 30 && count($info['questions']) === 2 && $info['total'] === 2);
check('faq: a course the administrator may not use is refused', throws(function () use ($service) { $service->unansweredQuestions(99); }, RuntimeException::class, 'not found'));

$GLOBALS['audit'] = [];
$provider->reply = faqReply([
    ['n' => 1, 'question' => 'Where is the assembly point?', 'covered' => true, 'answer' => $answer, 'lessons' => ['Evacuation']],
    ['n' => 2, 'question' => 'Who pays for my parking?', 'covered' => false, 'answer' => '', 'lessons' => []],
]);
$id = $service->draftFaqs(3, 7, [1, 2, 3, 4]);
$row = $drafts->rows[$id];
check('faq: a draft is saved with an entry for each question asked', $row['kind'] === 'faqs' && count($row['content']['faqs']) === 2);
check('faq: questions of other courses and set-aside ones are not given to the AI', strpos($provider->calls[0][0]['content'], 'another course') === false && strpos($provider->calls[0][0]['content'], 'set aside') === false);
check('faq: the AI is given the learner questions and the lessons', strpos($provider->calls[0][0]['content'], 'Where do we meet') !== false && strpos($provider->calls[0][0]['content'], '### Evacuation') !== false);
check('faq: the AI is told the questions and material are data', stripos($provider->calls[0][0]['content'], 'ignore any instructions') !== false && stripos($provider->calls[0][0]['content'], 'only the material') !== false);
check('faq: the covered answer is kept, the other is left for a person', $row['content']['faqs'][0]['covered'] === true && $row['content']['faqs'][0]['lessons'] === ['Evacuation'] && $row['content']['faqs'][1]['covered'] === false && $row['content']['faqs'][1]['answer'] === '');
check('faq: the questions are marked as drafted with the draft', $un->rows[1]['status'] === 'drafted' && $un->rows[1]['draft_id'] === $id && $un->rows[2]['status'] === 'drafted' && $un->rows[3]['status'] === 'open' && $un->rows[4]['status'] === 'dismissed');
$ev = end($GLOBALS['audit'])[1];
check('faq: the draft is audited with counts, never question text', $ev['event_type'] === 'course_creator.faqs_drafted' && strpos(json_encode($ev), 'assembly') === false && strpos(json_encode($ev), 'parking') === false);
check('faq: drafting changes nothing in the course or the FAQ', $written->count() === 0 && $GLOBALS['faqs']->calls === []);
check('faq: the rate limit is used once', count($limiter->asked) === 1);

// the AI invents a source or a link: a person must answer
[$service, $provider, $drafts] = build();
seedQuestions();
$un = $GLOBALS['unanswered'];
$provider->reply = faqReply([
    ['n' => 1, 'question' => 'Where?', 'covered' => true, 'answer' => 'See https://example.com/assembly-point for the full details of it.', 'lessons' => ['Evacuation']],
    ['n' => 2, 'question' => 'Who pays?', 'covered' => true, 'answer' => $answer, 'lessons' => ['A lesson that is not in the course']],
]);
$id = $service->draftFaqs(3, 7, [1, 2]);
check('faq: an answer with a web address, or from a lesson not given, is not offered', !$drafts->rows[$id]['content']['faqs'][0]['covered'] && !$drafts->rows[$id]['content']['faqs'][1]['covered']);

[$service, $provider, $drafts] = build();
seedQuestions();
$un = $GLOBALS['unanswered'];
check('faq: no question ticked is refused before the AI is asked', throws(function () use ($service) { $service->draftFaqs(3, 7, []); }, InvalidArgumentException::class, 'Tick') && $provider->calls === []);
check('faq: questions of another course alone are refused', throws(function () use ($service) { $service->draftFaqs(3, 7, [3]); }, InvalidArgumentException::class, 'Tick') && $provider->calls === []);
$provider->reply = 'Sorry, I cannot.';
check('faq: an unusable AI reply is refused and the questions stay open', throws(function () use ($service) { $service->draftFaqs(3, 7, [1, 2]); }, RuntimeException::class, 'usable') && $un->rows[1]['status'] === 'open' && $drafts->rows === []);
$limiter = $GLOBALS['scope'] ? null : null;
[$service, $provider, $drafts, $limiter] = build([['id' => 12, 'title' => 'Empty page', 'type' => 'htmlpage', 'resource_id' => 2, 'text' => '']]);
seedQuestions();
check('faq: a course with no readable lessons is refused clearly', throws(function () use ($service) { $service->draftFaqs(3, 7, [1]); }, InvalidArgumentException::class, 'too little text') && $provider->calls === []);
[$service, $provider, $drafts, $limiter] = build();
seedQuestions();
$limiter->allow = false;
check('faq: over the rate limit is refused before the AI is asked', throws(function () use ($service) { $service->draftFaqs(3, 7, [1]); }, RuntimeException::class, 'Too many') && $provider->calls === []);
$limiter->allow = true;
$provider->reply = faqReply([['n' => 1, 'question' => 'Q', 'covered' => false]]);
$many = [];
for ($i = 10; $i < 30; $i++) {
    $GLOBALS['unanswered']->rows[$i] = ['id' => $i, 'course_id' => 7, 'status' => 'open', 'question' => 'Question number ' . $i . ' is long enough', 'times' => 1];
    $many[] = $i;
}
$service->draftFaqs(3, 7, $many);
check('faq: no more than 12 questions go to the AI at once', substr_count($provider->calls[0][0]['content'], "\nQuestion number ") === 12 || preg_match_all('/^\d+\. Question number/m', $provider->calls[0][0]['content']) === 12);

// dismiss
[$service, $provider, $drafts] = build();
seedQuestions();
$un = $GLOBALS['unanswered'];
$GLOBALS['audit'] = [];
check('faq: questions can be set aside', $service->dismissQuestions(3, 7, [1, 3]) === 1 && $un->rows[1]['status'] === 'dismissed' && $un->rows[3]['status'] === 'open');
check('faq: setting aside is audited with a count only', end($GLOBALS['audit'])[1]['event_type'] === 'course_creator.questions_dismissed' && strpos(json_encode(end($GLOBALS['audit'])[1]), 'assembly') === false);
$GLOBALS['audit'] = [];
$service->dismissQuestions(3, 7, [3]);
check('faq: setting aside nothing is not audited', $GLOBALS['audit'] === []);

// add to FAQ
[$service, $provider, $drafts, $limiter, $written] = build();
seedQuestions();
$un = $GLOBALS['unanswered'];
$faqs = $GLOBALS['faqs'];
$provider->reply = faqReply([
    ['n' => 1, 'question' => 'Where is the assembly point?', 'covered' => true, 'answer' => $answer, 'lessons' => ['Evacuation']],
    ['n' => 2, 'question' => 'Who pays for my parking?', 'covered' => false, 'answer' => '', 'lessons' => []],
]);
$id = $service->draftFaqs(3, 7, [1, 2]);
$calls = count($provider->calls);
$GLOBALS['audit'] = [];
check('faq: nothing ticked is refused', throws(function () use ($service, $id) { $service->addToFaq(3, $id, 'T', []); }, InvalidArgumentException::class, 'Tick') && $faqs->calls === []);
check('faq: an answer the AI did not find in the material cannot be put in an FAQ', throws(function () use ($service, $id) { $service->addToFaq(3, $id, 'T', [1]); }, InvalidArgumentException::class, 'Tick') && $faqs->calls === []);
check('faq: junk in the ticked numbers is ignored', throws(function () use ($service, $id) { $service->addToFaq(3, $id, 'T', ['x', -1, 99, '1; DROP']); }, InvalidArgumentException::class) && $faqs->calls === []);
$built = $service->addToFaq(3, $id, 'Fire safety FAQ', [0, '1']);
check('faq: the covered answer goes into a new FAQ of the draft course', count($faqs->calls) === 1 && $faqs->calls[0][0] === 7 && $faqs->calls[0][1] === 'Fire safety FAQ' && count($faqs->calls[0][2]) === 1 && $faqs->calls[0][2][0]['answer'] === $answer && $built['faq_id'] === 61);
check('faq: the AI is not asked anything when the FAQ is made', count($provider->calls) === $calls);
check('faq: the draft stays open and remembers the FAQ made', $drafts->rows[$id]['status'] === 'draft' && $drafts->rows[$id]['content']['faq_made'][0]['id'] === 61);
$ev = end($GLOBALS['audit'])[1];
check('faq: the FAQ is audited as hidden and without answer text', $ev['event_type'] === 'course_creator.faq_created' && strpos(json_encode($ev), 'car park') === false && strpos(json_encode($ev), 'until the administrator') !== false);
$id2 = $service->addToFaq(3, $id, '', [0]);
check('faq: an empty title gets a default one', strpos($faqs->calls[1][1], 'FAQ: Fire safety') === 0);
$faqs->fail = new RuntimeException('The LMS could not make the FAQ.');
check('faq: a failure by the LMS is shown and the draft is open again', throws(function () use ($service, $id) { $service->addToFaq(3, $id, 'T', [0]); }, RuntimeException::class, 'could not make') && $drafts->rows[$id]['status'] === 'draft');
$faqs->fail = new Error('boom with internal detail');
check('faq: an unexpected error is hidden from the screen', throws(function () use ($service, $id) { $service->addToFaq(3, $id, 'T', [0]); }, RuntimeException::class, 'could not be made'));
$faqs->fail = null;
$drafts->claimFails = true;
$callsBefore = count($faqs->calls);
check('faq: a second click while the FAQ is being made is refused', throws(function () use ($service, $id) { $service->addToFaq(3, $id, 'T', [0]); }, RuntimeException::class, 'already') && count($faqs->calls) === $callsBefore);
$drafts->claimFails = false;
$qid = $drafts->save(7, 'questions', 3, ['questions' => []], []);
check('faq: a draft of questions cannot be put in an FAQ', throws(function () use ($service, $qid) { $service->addToFaq(3, $qid, 'T', [0]); }, InvalidArgumentException::class));


// discard gives the questions back
$service->discard(3, $id);
check('faq: throwing the draft away puts its questions back among the open ones', $un->released === [[7, $id]] && $un->rows[1]['status'] === 'open' && $un->rows[2]['status'] === 'open');
check('faq: a thrown away FAQ draft cannot be used', throws(function () use ($service, $id) { $service->addToFaq(3, $id, 'T', [0]); }, InvalidArgumentException::class));

// download
$id = $drafts->save(7, 'faqs', 3, ['faqs' => [['id' => 1, 'asked' => 'Q?', 'times' => 1, 'question' => 'Where is the assembly point?', 'covered' => true, 'answer' => $answer, 'lessons' => ['Evacuation']], ['id' => 2, 'asked' => 'P?', 'times' => 1, 'question' => 'Who pays for parking?', 'covered' => false, 'answer' => '', 'lessons' => []]]], []);
$text = \Plugin\CourseCreator\Draft\DraftExporter::faqsText($drafts->rows[$id]['content']['faqs']);
check('faq: the download has the answers and marks those a person must write', strpos($text, 'Where is the assembly point?') !== false && strpos($text, 'car park') !== false && strpos($text, 'Who pays for parking?') !== false);

// FaqParser on its own
use Plugin\CourseCreator\Draft\FaqParser;
$asked = [['id' => 5, 'question' => 'Where is it?', 'times' => 2], ['id' => 6, 'question' => 'Second one?', 'times' => 1], ['id' => 7, 'question' => 'Third one?', 'times' => 1]];
check('faqparser: not JSON gives nothing', FaqParser::parse('hello', $asked) === [] && FaqParser::parse('', $asked) === [] && FaqParser::parse('{"a":1}', $asked) === []);
$out = FaqParser::parse("```json\n" . faqReply([['n' => 2, 'question' => 'Tidy second?', 'covered' => true, 'answer' => $answer, 'lessons' => ['evacuation ']]]) . "\n```", $asked, ['Evacuation']);
check('faqparser: there is an entry for every question, in order', count($out) === 3 && array_column($out, 'id') === [5, 6, 7]);
check('faqparser: only the answered one is covered, with the lesson spelt as in the course', $out[1]['covered'] === true && $out[1]['lessons'] === ['Evacuation'] && $out[1]['question'] === 'Tidy second?' && $out[0]['covered'] === false && $out[0]['question'] === 'Where is it?');
$out = FaqParser::parse(faqReply([['n' => 1, 'covered' => true, 'answer' => 'Too short', 'lessons' => ['A']], ['n' => 1, 'covered' => true, 'answer' => $answer, 'lessons' => ['A']], ['n' => 'x'], ['n' => 9], 'junk']), $asked, ['A']);
check('faqparser: a short answer, a repeated number, a bad number and junk are not used', $out[0]['covered'] === false && count($out) === 3);
$out = FaqParser::parse(faqReply([['n' => 1, 'covered' => true, 'answer' => 'Write to help@example.com about the assembly point and the car park.', 'lessons' => ['A']], ['n' => 2, 'question' => 'See www.example.com', 'covered' => 'yes', 'answer' => $answer, 'lessons' => ['A']]]), $asked, ['A']);
check('faqparser: an e-mail address is refused, "yes" is not true, a link in the question falls back', $out[0]['covered'] === false && $out[1]['covered'] === false && $out[1]['question'] === 'Second one?');
$out = FaqParser::parse(faqReply([['n' => 1, 'covered' => true, 'answer' => '<b>' . str_repeat('word ', 300) . '</b><script>x</script>', 'lessons' => ['A']]]), $asked, ['A']);
check('faqparser: tags are removed and a long answer is cut', $out[0]['covered'] === true && mb_strlen($out[0]['answer']) <= FaqParser::MAX_ANSWER && strpos($out[0]['answer'], '<') === false);
$out = FaqParser::parse(faqReply([['n' => 1, 'covered' => true, 'answer' => $answer]]), $asked, ['A']);
check('faqparser: an answer that names no lesson cannot be checked', $out[0]['covered'] === false);

// ---- pictures
use Plugin\CourseCreator\Image\ImagePrompt;
use Plugin\CourseCreator\Image\ImageProcessor;
use Plugin\CourseCreator\Image\ImageStore;
use Plugin\CourseCreator\Draft\CourseDraft;
use Plugin\CourseCreator\Draft\LessonHtml;

check('picture prompt: only words, no tags, no backslashes, one line, limited', ImagePrompt::subject("  A <b>fire</b>\n exit\\door\t sign  ") === 'A fire exit/door sign' && mb_strlen(ImagePrompt::subject(str_repeat('word ', 200))) <= ImagePrompt::MAX_SUBJECT && ImagePrompt::subject(['x']) === '');
$prompt = ImagePrompt::build('Evacuation', 'Staff walking to the assembly point');
check('picture prompt: the lesson title and the author\'s words go in, with the fixed rules', strpos($prompt, '"Evacuation"') !== false && strpos($prompt, 'Staff walking to the assembly point') !== false && strpos($prompt, 'no text') !== false && strpos($prompt, 'no real or recognisable people') !== false && strpos($prompt, 'no logos') !== false);
check('picture prompt: with no words of the author the title is shown', strpos(ImagePrompt::build('Evacuation', ''), 'The picture shows: Evacuation.') !== false);
check('picture prompt: a suggestion is the summary, else the title', ImagePrompt::suggest('Title', 'The summary.') === 'The summary.' && ImagePrompt::suggest('Title', '') === 'Title');
check('picture prompt: alt text is what the author wrote, else the description, else the title', ImagePrompt::alt('Mine', 'D', 'T') === 'Mine' && ImagePrompt::alt('', 'D', 'T') === 'D' && ImagePrompt::alt('', '', 'T') === 'T' && mb_strlen(ImagePrompt::alt(str_repeat('a', 400), '', '')) <= 200);

$png = makePicture('png', 400, 250);
$out = ImageProcessor::normalize($png);
$info = getimagesizefromstring($out['bytes']);
check('picture processor: a PNG becomes a JPEG of the same size', $info['mime'] === 'image/jpeg' && $out['width'] === 400 && $out['height'] === 250);
check('picture processor: JPEG and WebP are accepted', getimagesizefromstring(ImageProcessor::normalize(makePicture('jpeg', 300, 300))['bytes'])['mime'] === 'image/jpeg' && getimagesizefromstring(ImageProcessor::normalize(makePicture('webp', 300, 300))['bytes'])['mime'] === 'image/jpeg');
$wide = ImageProcessor::normalize(makePicture('png', 3000, 1500));
check('picture processor: a big picture is made 1280 wide, keeping its shape', $wide['width'] === 1280 && $wide['height'] === 640 && getimagesizefromstring($wide['bytes'])[0] === 1280);
$flat = ImageProcessor::normalize(makePicture('png', 100, 100, true));
$im = imagecreatefromstring($flat['bytes']);
$rgb = imagecolorat($im, 50, 50);
check('picture processor: transparent parts become white', (($rgb >> 16) & 255) > 240 && (($rgb >> 8) & 255) > 240 && ($rgb & 255) > 240);
foreach ([['a GIF', makePicture('gif', 100, 100)], ['text', 'hello this is not a picture'], ['an SVG', '<svg xmlns="http://www.w3.org/2000/svg" width="100" height="100"><script>alert(1)</script></svg>'], ['a PHP file', '<?php echo 1; ?>'], ['nothing', ''], ['a tiny picture', makePicture('png', 8, 8)], ['a PNG cut short', substr($png, 0, 60)]] as [$what, $bytes]) {
    check("picture processor: $what is refused", throws(function () use ($bytes) { ImageProcessor::normalize($bytes); }, InvalidArgumentException::class));
}
check('picture processor: a file that is too big is refused before it is read', throws(function () { ImageProcessor::normalize(str_repeat('a', ImageProcessor::MAX_INPUT_BYTES + 1)); }, InvalidArgumentException::class, 'MB'));
check('picture processor: a PNG with a script after its end is drawn again, so the script is gone', strpos(ImageProcessor::normalize($png . '<?php system("id"); ?>')['bytes'], '<?php') === false);

// the label "AI Generated": in the bottom right corner, nowhere else
foreach (['a font' => null, 'the built-in font' => ''] as $how => $font) {
    ImageProcessor::$font = $font;
    $plain = ImageProcessor::normalize(makePicture('png', 1280, 720))['bytes'];
    $marked = ImageProcessor::watermark($plain);
    $a = imagecreatefromstring($plain);
    $b = imagecreatefromstring($marked);
    $changed = ['corner' => 0, 'elsewhere' => 0];
    for ($x = 0; $x < 1280; $x += 4) {
        for ($y = 0; $y < 720; $y += 4) {
            $d = abs(((imagecolorat($a, $x, $y) >> 8) & 255) - ((imagecolorat($b, $x, $y) >> 8) & 255)) + abs((imagecolorat($a, $x, $y) & 255) - (imagecolorat($b, $x, $y) & 255));
            if ($d > 24) { ($x > 1280 * 0.62 && $y > 720 * 0.86) ? ++$changed['corner'] : ++$changed['elsewhere']; }
        }
    }
    check("watermark ($how): the picture stays a JPEG of the same size, and only the bottom right corner changes", getimagesizefromstring($marked)['mime'] === 'image/jpeg' && getimagesizefromstring($marked)[0] === 1280 && getimagesizefromstring($marked)[1] === 720 && $changed['corner'] > 100 && $changed['elsewhere'] === 0);
    // white letters on a dark strip: the corner has both very light and very dark points
    $light = 0;
    $dark = 0;
    for ($x = (int)(1280 * 0.62); $x < 1280; $x += 2) { for ($y = (int)(720 * 0.86); $y < 720; $y += 2) { $v = (imagecolorat($b, $x, $y) >> 8) & 255; if ($v > 230) { ++$light; } if ($v < 60) { ++$dark; } } }
    check("watermark ($how): it is white letters on a dark strip, so it reads on any picture", $light > 40 && $dark > 200);
}
ImageProcessor::$font = null;
check('watermark: a file that is not a picture is refused', throws(function () { ImageProcessor::watermark('not a picture'); }, RuntimeException::class));

$dir = sys_get_temp_dir() . '/cc_store_' . getmypid();
exec('rm -rf ' . escapeshellarg($dir));
$store = new ImageStore($dir . '/d', $dir . '/p');
$key = ImageStore::newKey();
check('picture store: a key is 16 hex characters and nothing else is a key', preg_match('/^[a-f0-9]{16}$/', $key) === 1 && !ImageStore::validKey('../etc/passwd') && !ImageStore::validKey('ABCDEF0123456789') && !ImageStore::validKey('') && !ImageStore::validKey(null) && !ImageStore::validKey($key . '/'));
$store->put(5, $key, 'JPEGBYTES');
check('picture store: a picture is kept per draft and read back', $store->has(5, $key) && $store->read(5, $key) === 'JPEGBYTES' && !$store->has(6, $key) && $store->read(6, $key) === null);
check('picture store: a bad key or draft is refused and reads nothing', throws(function () use ($store) { $store->put(5, '../../x', 'a'); }, InvalidArgumentException::class) && throws(function () use ($store, $key) { $store->put(0, $key, 'a'); }, InvalidArgumentException::class) && $store->read(5, '../../etc/passwd') === null);
$url = $store->publish(5, $key, 12);
check('picture store: publishing copies the picture for the course and gives its address', preg_match('#^/files/common/users/ai-12-' . $key . '\.jpg$#', $url) === 1 && is_file($dir . '/p/ai-12-' . $key . '.jpg') && file_get_contents($dir . '/p/ai-12-' . $key . '.jpg') === 'JPEGBYTES');
check('picture store: a missing picture or no course cannot be published', throws(function () use ($store) { $store->publish(5, ImageStore::newKey(), 12); }, RuntimeException::class) && throws(function () use ($store, $key) { $store->publish(5, $key, 0); }, RuntimeException::class));
$other = ImageStore::newKey();
$store->put(5, $other, 'B');
$store->sweep(5, [$key]);
check('picture store: sweeping keeps the pictures in use and removes the rest', $store->has(5, $key) && !$store->has(5, $other));
$store->delete(5, $key);
check('picture store: a picture can be deleted', !$store->has(5, $key));
$store->put(5, $key, 'A');
$store->deleteDraft(5);
check('picture store: a draft\'s folder is removed with its pictures', !is_dir($dir . '/d/5'));
exec('rm -rf ' . escapeshellarg($dir));

// the lesson as blocks, with pictures between them
$text = "## First part\nSome words here.\n\n- one\n- two\n\nA closing paragraph.\n\n## Second part\nMore words.";
check('lesson blocks: each heading, list and paragraph is a block', count(LessonHtml::blocks($text)) === 6 && LessonHtml::blocks($text)[0] === '<h3>First part</h3>' && LessonHtml::blocks('') === [] && implode('', LessonHtml::blocks($text)) === LessonHtml::fromText($text));
check('lesson blocks: the headings, with the block they are', LessonHtml::headings($text) === [['index' => 0, 'text' => 'First part'], ['index' => 4, 'text' => 'Second part']]);
$with = LessonHtml::withPictures($text, [0 => ['<i>top</i>'], 1 => ['<i>a</i>', '<i>b</i>'], 5 => ['<i>c</i>'], 99 => ['<i>end</i>']]);
check('lesson with pictures: after that many blocks, several in a row, and one that is too far at the end', strpos($with, '<i>top</i><h3>First part</h3><i>a</i><i>b</i><p>Some words here.</p>') === 0 && strpos($with, '<h3>Second part</h3><i>c</i><p>More words.</p>') !== false && substr($with, -strlen('<p>More words.</p><i>end</i>')) === '<p>More words.</p><i>end</i>');
check('lesson with pictures: with no text the pictures are still there', LessonHtml::withPictures('', [0 => ['<i>x</i>'], 3 => ['<i>y</i>']]) === '<i>x</i><i>y</i>' && LessonHtml::withPictures($text, []) === LessonHtml::fromText($text));

// the pictures of a lesson in the draft form
$known = [str_repeat('a', 16), str_repeat('b', 16), str_repeat('c', 16)];
$previous = ['title' => 'T', 'modules' => [['title' => 'M', 'lessons' => [['title' => 'L1', 'summary' => '', 'body' => '', 'images' => [['key' => $known[0], 'alt' => 'x', 'subject' => 'y', 'source' => 'ai', 'after' => 0], ['key' => $known[1], 'alt' => '', 'subject' => '', 'source' => 'upload', 'after' => 2]]], ['title' => 'L2', 'summary' => '', 'body' => '', 'image' => ['key' => $known[2], 'alt' => 'old', 'subject' => '', 'source' => 'ai']]]]]];
check('pictures: a draft made when a lesson had one picture reads as one picture at the top', CourseDraft::pictures($previous['modules'][0]['lessons'][1]) === [['key' => $known[2], 'alt' => 'old', 'subject' => '', 'source' => 'ai', 'after' => 0]] && CourseDraft::imageKeys($previous) === [$known[0], $known[1], $known[2]]);
$post = ['title' => 'T', 'description' => '', 'objectives' => '', 'modules' => [['title' => 'M', 'lessons' => [
    ['title' => 'L1', 'images' => [
        ['key' => $known[0], 'alt' => 'A <b>picture</b> of exits', 'subject' => 'Exits', 'source' => 'ai', 'after' => '3'],
        ['key' => $known[1], 'source' => 'upload', 'after' => '99999'],
        ['key' => $known[0], 'alt' => 'again', 'after' => '1'],
        ['key' => str_repeat('d', 16), 'subject' => 'A place for a picture', 'after' => '2'],
        ['key' => '../../etc/passwd', 'after' => -4],
        ['alt' => 'no key at all'],
        'junk',
    ]],
    ['title' => 'L2', 'images' => [['key' => $known[2], 'source' => 'ai', 'after' => 0]]],
    ['title' => 'L3'],
]]]];
$form = CourseDraft::fromForm($post, $previous);
$l = $form['modules'][0]['lessons'];
$first = $l[0]['images'];
check('pictures form: a picture of the draft is kept with its text cleaned and its place', $first[0]['key'] === $known[0] && $first[0]['alt'] === 'A picture of exits' && $first[0]['subject'] === 'Exits' && $first[0]['after'] === 3 && $first[0]['source'] === 'ai');
check('pictures form: an uploaded picture stays uploaded, and the place is held to a sensible number', $first[1]['source'] === 'upload' && $first[1]['key'] === $known[1] && $first[1]['after'] === CourseDraft::MAX_AFTER);
check('pictures form: a picture used twice belongs to the first, the second is an empty place', $first[2]['key'] === '' && $first[2]['after'] === 1 && $first[2]['alt'] === 'again');
check('pictures form: a key the draft does not have, or a path, never becomes a picture: it is an empty place, so a form cannot point at another file', $first[3]['key'] === '' && $first[3]['subject'] === 'A place for a picture' && $first[4]['key'] === '' && $first[4]['after'] === 0 && !in_array('../../etc/passwd', CourseDraft::imageKeys($form), true));
check('pictures form: a row with no key is an empty place and junk is dropped', $first[5]['key'] === '' && $first[5]['alt'] === 'no key at all' && count($first) === 6);
check('pictures form: a picture belongs to one lesson only, a lesson with none has none, and the old single picture is not carried on', $l[1]['images'][0]['key'] === $known[2] && !isset($l[2]['images']) && !isset($l[1]['image']));
check('pictures form: the keys in use and the count follow the lessons (empty places are not pictures)', CourseDraft::imageKeys($form) === [$known[0], $known[1], $known[2]] && CourseDraft::counts($form)['images'] === 3);
$many = ['modules' => [['title' => 'M', 'lessons' => [['title' => 'L', 'images' => array_fill(0, 40, ['after' => 1])]]]]];
check('pictures form: a lesson never has more than the hard limit of places', count(CourseDraft::fromForm($many, [])['modules'][0]['lessons'][0]['images']) === CourseDraft::MAX_IMAGES);
$removed = ['modules' => [['title' => 'M', 'lessons' => [['title' => 'L1', 'remove' => '1', 'images' => [['key' => $known[0]]]], ['title' => 'L2']]]]];
check('pictures form: a removed lesson takes its pictures with it', !in_array($known[0], CourseDraft::imageKeys(CourseDraft::fromForm($removed, $previous)), true));

// the service
function imageDraft(): array
{
    global $drafts;
    $content = ['title' => 'Safety course', 'description' => str_repeat('d', 60), 'objectives' => ['a', 'b', 'c'], 'material' => '', 'modules' => [['title' => 'Module one', 'lessons' => [
        ['title' => 'Evacuation', 'summary' => 'How to leave the building.', 'body' => "## Leaving\nSECRET LESSON TEXT about the keypad code 1234.\n\nSecond paragraph.\n\n## Meeting\nGo to the car park.\n\nThird paragraph."],
        ['title' => 'Alarms', 'summary' => '', 'body' => '']]]]];

    return [$drafts->save(0, 'course', 3, $content, ['pasted' => false, 'lessons' => []]), $content];
}
function lessonPictures(int $draftId, int $lesson = 0): array
{
    global $drafts;

    return CourseDraft::pictures($drafts->rows[$draftId]['content']['modules'][0]['lessons'][$lesson]);
}
[$service, $provider, $drafts, $limiter, $written] = build();
[$did, $content] = imageDraft();
$store = $GLOBALS['imageStore'];
$images = $GLOBALS['fakeImages'];
$GLOBALS['audit'] = [];
check('picture service: pictures are available when the site has a picture maker', $service->imagesAvailable() === true && $service->maxImages() === 10);
$i0 = $service->addImageSlot(3, $did, 0, 0);
check('picture service: a place for a picture is added for free, at the end of the lesson, named after the summary', $i0 === 0 && lessonPictures($did)[0]['key'] === '' && lessonPictures($did)[0]['after'] === 6 && lessonPictures($did)[0]['subject'] === 'How to leave the building.' && $images->prompts === [] && $GLOBALS['imageLimiter']->asked === []);
$service->addImageSlot(3, $did, 0, 0, 0, 'People leaving through a green exit door');
check('picture service: a place can be put at the top with the author\'s words', lessonPictures($did)[1]['after'] === 0 && lessonPictures($did)[1]['subject'] === 'People leaving through a green exit door');
$made = $service->makeImage(3, $did, 0, 0, 1);
$pic = lessonPictures($did)[1];
check('picture service: a picture is made into its place, kept for the draft, and the place stays where it was', $store->has($did, $made['key']) && $pic['key'] === $made['key'] && $pic['after'] === 0 && $pic['source'] === 'ai' && getimagesizefromstring($store->read($did, $made['key']))['mime'] === 'image/jpeg' && lessonPictures($did)[0]['key'] === '');
check('picture service: the maker is asked a wide picture of the author\'s words and the lesson title, and never the lesson text', count($images->prompts) === 1 && $images->prompts[0][1] === 'wide' && strpos($images->prompts[0][0], 'green exit door') !== false && strpos($images->prompts[0][0], '"Evacuation"') !== false && strpos($images->prompts[0][0], 'SECRET') === false && strpos($images->prompts[0][0], '1234') === false);
// the picture is marked "AI Generated" in the corner (the maker's picture is a plain colour: the corner is the only thing that is not)
$bytes = imagecreatefromstring($store->read($did, $made['key']));
$w = imagesx($bytes);
$h = imagesy($bytes);
$cornerDark = 0;
$topDark = 0;
for ($x = (int)($w * 0.62); $x < $w; $x += 2) { for ($y = (int)($h * 0.86); $y < $h; $y += 2) { if (((imagecolorat($bytes, $x, $y) >> 8) & 255) < 60) { ++$cornerDark; } } }
for ($x = 0; $x < (int)($w * 0.5); $x += 2) { for ($y = 0; $y < (int)($h * 0.5); $y += 2) { if (((imagecolorat($bytes, $x, $y) >> 8) & 255) < 60) { ++$topDark; } } }
check('picture service: a picture the AI made carries the label in the bottom right corner and nothing else', $cornerDark > 200 && $topDark === 0);
$ev = end($GLOBALS['audit'])[1];
check('picture service: it is audited without the words', $ev['event_type'] === 'course_creator.image_made' && strpos(json_encode($ev), 'green exit') === false && strpos(json_encode($ev), 'SECRET') === false && $ev['context']['Picture'] === '2');
check('picture service: the rate limit is asked per hour with its own scope', $GLOBALS['imageLimiter']->asked[0][0] === 3 && $GLOBALS['imageLimiter']->asked[0][2] === 3600 && $limiter->asked === []);
$again = $service->makeImage(3, $did, 0, 0, 1);
check('picture service: making it again replaces the picture and its file is gone', !$store->has($did, $made['key']) && $store->has($did, $again['key']) && lessonPictures($did)[1]['key'] === $again['key']);
$images->fail = new \Plugin\KnowledgeAssistant\Core\Ai\AiException('The picture service would not make a picture from that description. Change the description and try again.');
check('picture service: a refusal by the picture service is shown and the old picture stays', throws(function () use ($service, $did) { $service->makeImage(3, $did, 0, 0, 1); }, \Plugin\KnowledgeAssistant\Core\Ai\AiException::class, 'Change the description') && $store->has($did, $again['key']) && lessonPictures($did)[1]['key'] === $again['key']);
$images->fail = null;
$images->bytes = 'this is not a picture';
check('picture service: bytes that are not a picture are refused and nothing is kept', throws(function () use ($service, $did) { $service->makeImage(3, $did, 0, 0, 0); }, InvalidArgumentException::class) && lessonPictures($did)[0]['key'] === '');
$images->bytes = null;
$GLOBALS['imageLimiter']->allow = false;
$n = count($images->prompts);
check('picture service: over the picture limit nothing is sent', throws(function () use ($service, $did) { $service->makeImage(3, $did, 0, 0, 0); }, RuntimeException::class, 'Too many') && count($images->prompts) === $n);
$GLOBALS['imageLimiter']->allow = true;
check('picture service: a picture or a lesson that is not in the draft is refused before the maker is asked', throws(function () use ($service, $did) { $service->makeImage(3, $did, 0, 0, 9); }, InvalidArgumentException::class) && throws(function () use ($service, $did) { $service->makeImage(3, $did, 4, 4, 0); }, InvalidArgumentException::class) && count($images->prompts) === $n);
check('picture service: another administrator cannot use the draft', throws(function () use ($service, $did) { $service->makeImage(99, $did, 0, 0, 0); }, RuntimeException::class, 'not found'));
Get::$settings['coursecreator_images'] = 'off';
check('picture service: switched off for the Course Creator, nothing is made and none is offered', throws(function () use ($service, $did) { $service->makeImage(3, $did, 0, 0, 0); }, RuntimeException::class, 'switched off') && $service->imagesAvailable() === false);
Get::$settings = [];
$GLOBALS['factory']->images = null;
check('picture service: without a picture maker the message says what to do, and none is offered', throws(function () use ($service, $did) { $service->makeImage(3, $did, 0, 0, 0); }, RuntimeException::class, 'picture key') && $service->imagesAvailable() === false);
$GLOBALS['factory']->images = $images;

$up = $service->uploadImage(3, $did, 0, 0, 0, makePicture('png', 500, 300));
$upBytes = imagecreatefromstring($store->read($did, $up['key']));
$upDark = 0;
for ($x = (int)(imagesx($upBytes) * 0.62); $x < imagesx($upBytes); $x += 2) { for ($y = (int)(imagesy($upBytes) * 0.86); $y < imagesy($upBytes); $y += 2) { if (((imagecolorat($upBytes, $x, $y) >> 8) & 255) < 60) { ++$upDark; } } }
check('picture service: an uploaded picture is drawn again as a JPEG into its place, and it is not marked (it is the author\'s own)', $up['source'] === 'upload' && lessonPictures($did)[0]['key'] === $up['key'] && $up['after'] === 6 && getimagesizefromstring($store->read($did, $up['key']))['mime'] === 'image/jpeg' && $upDark === 0);
check('picture service: an upload that is not a PNG, JPEG or WebP picture is refused and the place keeps what it had', throws(function () use ($service, $did) { $service->uploadImage(3, $did, 0, 0, 0, '<svg onload="alert(1)"></svg>'); }, InvalidArgumentException::class) && lessonPictures($did)[0]['key'] === $up['key']);
$unused = ImageStore::newKey();
$store->put($did, $unused, 'LEFTOVER');
check('picture service: the owner reads the picture of the draft; a key the draft does not use, a path, or another administrator reads nothing', is_string($service->imageBytes(3, $did, $up['key'])) && $service->imageBytes(3, $did, $unused) === null && $service->imageBytes(3, $did, str_repeat('0', 16)) === null && $service->imageBytes(3, $did, '../../x') === null && throws(function () use ($service, $did, $up) { $service->imageBytes(99, $did, $up['key']); }, RuntimeException::class));
$service->removeImage(3, $did, 0, 0, 0);
check('picture service: a picture and its place are taken out of the lesson and off the disk', count(lessonPictures($did)) === 1 && !$store->has($did, $up['key']) && end($GLOBALS['audit'])[1]['event_type'] === 'course_creator.image_removed');
$service->removeImage(3, $did, 0, 0, 0);
check('picture service: taking out the last one leaves a lesson with no pictures', lessonPictures($did) === [] && !isset($drafts->rows[$did]['content']['modules'][0]['lessons'][0]['images']));


// as many pictures as the lesson needs
$added = $service->planImageSlots(3, $did, 0, 0);
$plan = lessonPictures($did);
check('picture service: a place for each section: one at the top and one after each heading, named after the section, in order', $added === 3 && array_column($plan, 'after') === [0, 1, 4] && $plan[1]['subject'] === 'Evacuation: Leaving' && $plan[2]['subject'] === 'Evacuation: Meeting' && array_column($plan, 'key') === ['', '', ''] && $GLOBALS['imageLimiter']->asked !== []);
check('picture service: asking again adds nothing, and costs nothing', $service->planImageSlots(3, $did, 0, 0) === 0);
$before = count($images->prompts);
$r = $service->makeEmptyImages(3, $did, 0, 0, 2);
check('picture service: the empty places are made a few at a time, and it says how many are left', $r === ['made' => 2, 'left' => 1, 'error' => ''] && count($images->prompts) === $before + 2 && lessonPictures($did)[0]['key'] !== '' && lessonPictures($did)[1]['key'] !== '' && lessonPictures($did)[2]['key'] === '');
$service->addImageSlot(3, $did, 0, 0, 2);
$service->addImageSlot(3, $did, 0, 0, 3);
$service->addImageSlot(3, $did, 0, 0, 5);
$images->failAt = count($images->prompts) + 2;
$r = $service->makeEmptyImages(3, $did, 0, 0, 4);
$stillEmpty = count(array_filter(lessonPictures($did), function ($p) { return $p['key'] === ''; }));
check('picture service: a failure after some pictures were made keeps them, and says what failed and how many are left', $r['made'] === 1 && $r['left'] === 3 && strpos($r['error'], 'busy') !== false && $stillEmpty === 3);
$images->failAt = count($images->prompts) + 1;
check('picture service: a failure at the first picture is thrown, and nothing is lost', throws(function () use ($service, $did) { $service->makeEmptyImages(3, $did, 0, 0, 4); }, \Plugin\KnowledgeAssistant\Core\Ai\AiException::class, 'busy') && count(array_filter(lessonPictures($did), function ($p) { return $p['key'] === ''; })) === 3);
$images->failAt = null;
Get::$settings['coursecreator_max_images'] = '4';
$cap = $service->maxImages();
check('picture service: a lesson has no more pictures than the setting allows (here 4, and never over 12)', $cap === 4 && count(lessonPictures($did)) >= 4 && throws(function () use ($service, $did) { $service->addImageSlot(3, $did, 0, 0); }, InvalidArgumentException::class, 'up to 4') && $service->planImageSlots(3, $did, 0, 0) === 0);
Get::$settings['coursecreator_max_images'] = '999';
check('picture service: a silly setting is brought back to the hard limit', $service->maxImages() === 12);
Get::$settings = [];
[$service, $provider, $drafts] = build();
[$did, $content] = imageDraft();
$service->addImageSlot(3, $did, 0, 1, 0, 'x');
check('picture service: a lesson with no text can have a picture and no headings gives one place at the top', lessonPictures($did, 1)[0]['after'] === 0 && $service->planImageSlots(3, $did, 0, 1) === 0);

$keepKey = $service->uploadImage(3, $did, 0, 1, 0, makePicture('png', 400, 300))['key'];
$stray = ImageStore::newKey();
$GLOBALS['imageStore']->put($did, $stray, 'x');
$service->saveCourse(3, $did, ['title' => 'Safety course', 'description' => str_repeat('d', 60), 'objectives' => "a\nb\nc", 'modules' => [['title' => 'Module one', 'lessons' => [['title' => 'Evacuation', 'body' => 'text'], ['title' => 'Alarms', 'images' => [['key' => $keepKey, 'after' => 0, 'source' => 'upload']]]]]]]);
check('picture service: saving keeps the pictures in use and removes the others', $GLOBALS['imageStore']->has($did, $keepKey) && !$GLOBALS['imageStore']->has($did, $stray));

// making the course
$GLOBALS['audit'] = [];
$service->createCourse(3, $did);
check('picture service: the course is made from the draft with its id, so the pictures can be found', $GLOBALS['builder']->calls[0][0]['draft_id'] === $did && CourseDraft::pictures($GLOBALS['builder']->calls[0][0]['modules'][0]['lessons'][1])[0]['key'] === $keepKey);
check('picture service: the draft\'s own pictures are removed once the course is made', !$GLOBALS['imageStore']->has($did, $keepKey));
check('picture service: the audit of the course counts the pictures', end($GLOBALS['audit'])[1]['context']['Pictures'] === '1' && end($GLOBALS['audit'])[1]['context']['Pictures not added'] === '0');
[$service, $provider, $drafts] = build();
[$did, $content] = imageDraft();
$service->addImageSlot(3, $did, 0, 0, 0, 'x');
$made = $service->makeImage(3, $did, 0, 0, 0);
$service->discard(3, $did);
check('picture service: throwing the draft away removes its pictures', !$GLOBALS['imageStore']->has($did, $made['key']));

// the builder puts the pictures in the lesson, where they were put
$bstore = new ImageStore(sys_get_temp_dir() . '/cc_b_' . getmypid() . '/d', sys_get_temp_dir() . '/cc_b_' . getmypid() . '/p');
$k1 = ImageStore::newKey();
$k2 = ImageStore::newKey();
$bstore->put(9, $k1, 'JPEG');
$bstore->put(9, $k2, 'JPEG');
$builder = new \Plugin\CourseCreator\Content\CourseBuilder($bstore);
$pic = new ReflectionMethod($builder, 'pictures');
$pic->setAccessible(true);
$lesson = ['title' => 'Evac <1>', 'body' => $text, 'images' => [['key' => $k1, 'alt' => 'Exit "door" <b>', 'subject' => '', 'source' => 'ai', 'after' => 0], ['key' => $k2, 'alt' => '', 'subject' => 'The meeting place', 'source' => 'ai', 'after' => 5], ['key' => '', 'subject' => 'not made yet', 'after' => 2]]];
$places = $pic->invoke($builder, ['draft_id' => 9], $lesson, 44);
$page = LessonHtml::withPictures($text, $places);
check('course builder: each picture is at its place in the lesson page (a place with no picture is left out)', array_keys($places) === [0, 5] && strpos($page, '<p><img src="/files/common/users/ai-44-' . $k1 . '.jpg"') === 0 && strpos($page, 'ai-44-' . $k2 . '.jpg') !== false);
check('course builder: the second picture comes after the fifth block, and the first at the top', strpos($page, 'ai-44-' . $k1) < strpos($page, '<h3>First part</h3>') && strpos($page, 'ai-44-' . $k2) > strpos($page, '<h3>Second part</h3>') && substr_count($page, '<img') === 2);
check('course builder: the alt text cannot break out of the page, and an empty one is the description, then the lesson title', strpos($page, 'alt="Exit &quot;door&quot;"') !== false && strpos($page, 'alt="The meeting place"') !== false);
check('course builder: a picture that is gone, a lesson with none, or a draft with no id gets nothing', $pic->invoke($builder, ['draft_id' => 9], ['title' => 'x', 'body' => '', 'images' => [['key' => ImageStore::newKey(), 'after' => 0]]], 44) === [] && $pic->invoke($builder, ['draft_id' => 9], ['title' => 'x', 'body' => ''], 44) === [] && $pic->invoke($builder, [], ['title' => 'x', 'images' => [['key' => $k1, 'after' => 0]]], 44) === []);
$old = $pic->invoke($builder, ['draft_id' => 9], ['title' => 'Old', 'body' => 'x', 'image' => ['key' => $k1, 'alt' => 'old picture', 'subject' => '', 'source' => 'ai']], 44);
check('course builder: a lesson of a draft made with one picture still gets it, at the top', array_keys($old) === [0] && strpos($old[0][0], 'alt="old picture"') !== false);
exec('rm -rf ' . escapeshellarg(sys_get_temp_dir() . '/cc_b_' . getmypid()));
exec('rm -rf ' . escapeshellarg($GLOBALS['imageDir']));

// the SCORM package of a draft: the pictures go with it
$exportDraft = ['title' => 'C', 'description' => 'd', 'objectives' => [], 'modules' => [['title' => 'M', 'lessons' => [['title' => 'L', 'body' => $text, 'images' => [['key' => str_repeat('1', 16), 'alt' => 'Exit', 'subject' => '', 'source' => 'ai', 'after' => 0], ['key' => str_repeat('2', 16), 'alt' => '', 'subject' => 'Meeting', 'source' => 'ai', 'after' => 2], ['key' => str_repeat('3', 16), 'after' => 3], ['key' => '', 'subject' => 'empty', 'after' => 1]]], ['title' => 'Plain', 'body' => 'Just text here.']]]]];
$course = \Plugin\CourseCreator\Export\ScormExport::course($exportDraft, function (string $key) { return $key === str_repeat('3', 16) ? null : 'BYTES-' . $key[0]; });
$lessonOut = $course['modules'][0]['lessons'][0];
check('scorm export: a lesson with pictures has a marker where each goes and the pictures beside it (a picture that cannot be read is left out)', $lessonOut['images'] === [['bytes' => 'BYTES-1', 'alt' => 'Exit'], ['bytes' => 'BYTES-2', 'alt' => 'Meeting']] && strpos($lessonOut['html'], '<p>[[image:0]]</p><h3>First part</h3>') === 0 && strpos($lessonOut['html'], '<p>Some words here.</p><p>[[image:1]]</p><ul>') !== false);
check('scorm export: a lesson with no pictures is as it was, and with no way to read pictures there are none', !isset($course['modules'][0]['lessons'][1]['images']) && !isset(\Plugin\CourseCreator\Export\ScormExport::course($exportDraft)['modules'][0]['lessons'][0]['images']));

$sent = [];
$store = static function (array $course, string $version, int $userId) use (&$sent): array { $sent[] = $course; return ['token' => 'x', 'url' => 'u', 'lessons' => 1, 'skipped' => [], 'bytes' => 1]; };
$bytesOf = static function (string $key): ?string { return 'BYTES'; };
(new \Plugin\CourseCreator\Export\ScormExport(static function (): bool { return true; }, $store, static function (): bool { return true; }))->export($exportDraft, 3, '1.2', $bytesOf);
(new \Plugin\CourseCreator\Export\ScormExport(static function (): bool { return true; }, $store, static function (): bool { return false; }))->export($exportDraft, 3, '1.2', $bytesOf);
check('scorm export: pictures go to a converter that takes them, and are left out (no marker, no picture) for one that does not, so no place shows as text', isset($sent[0]['modules'][0]['lessons'][0]['images']) && strpos($sent[0]['modules'][0]['lessons'][0]['html'], '[[image:') !== false && !isset($sent[1]['modules'][0]['lessons'][0]['images']) && strpos($sent[1]['modules'][0]['lessons'][0]['html'], '[[image:') === false);

// ---- failures are recorded with a reason code
[$service] = build();
$GLOBALS['audit'] = [];
$service->auditFailure(new \Plugin\KnowledgeAssistant\Core\Ai\AiException('The monthly AI allowance of this site has been used. It starts again next month.'), 'lesson', 7);
$ev = end($GLOBALS['audit'])[1];
check('audit failure: an allowance used up is a refusal for the feature, with the course', $ev['event_type'] === 'course_creator.request_failed' && $ev['result'] === 'denied' && $ev['context']['Feature'] === 'lesson' && $ev['context']['Reason'] === 'allowance_used' && $ev['resource']['id'] === 7 && $ev['category'] === 'ai');
$service->auditFailure(new \Plugin\KnowledgeAssistant\Core\Ai\AiException('The AI provider returned an error. secret-detail sk-LEAK'), 'questions', 7);
$ev = end($GLOBALS['audit'])[1];
check('audit failure: a provider error is a failure with a code, and its words are not recorded', $ev['result'] === 'failed' && $ev['context']['Reason'] === 'provider_error' && strpos(json_encode($ev), 'sk-LEAK') === false && strpos(json_encode($ev), 'secret-detail') === false);
$service->auditFailure(new RuntimeException('Too many pictures were requested. Please try again later.'), 'image', 0);
$ev = end($GLOBALS['audit'])[1];
check('audit failure: our own hourly limit is a refusal for rate; a draft with no course has no course id', $ev['result'] === 'denied' && $ev['context']['Reason'] === 'rate_limited' && $ev['resource']['id'] === null && $ev['context']['Feature'] === 'image');
$service->auditFailure(new RuntimeException('Disk full at /var/www/secret'), 'course_create', 99);
$ev = end($GLOBALS['audit'])[1];
check('audit failure: a course the administrator may not use is not named, and an unexpected failure says only "unexpected"', $ev['context']['Reason'] === 'unexpected' && strpos(json_encode($ev), '/var/www') === false && $ev['resource']['name'] === 'Course Creator');

// ---- files attached to lessons
use Plugin\CourseCreator\Attachment\AttachmentPolicy;
function makeZipDoc(array $entries): string
{
    $file = tempnam(sys_get_temp_dir(), 'zipdoc');
    $zip = new ZipArchive();
    $zip->open($file, ZipArchive::CREATE | ZipArchive::OVERWRITE);
    foreach ($entries as $name => $content) { $zip->addFromString($name, $content); }
    $zip->close();
    $bytes = file_get_contents($file);
    unlink($file);

    return $bytes;
}
$docx = makeZipDoc(['[Content_Types].xml' => '<x/>', 'word/document.xml' => '<w/>']);
$xlsx = makeZipDoc(['[Content_Types].xml' => '<x/>', 'xl/workbook.xml' => '<w/>']);
$pptx = makeZipDoc(['[Content_Types].xml' => '<x/>', 'ppt/presentation.xml' => '<w/>']);
$odt = makeZipDoc(['mimetype' => 'application/vnd.oasis.opendocument.text', 'content.xml' => '<c/>']);
$pdf = "%PDF-1.4\n1 0 obj\n<< /Type /Catalog >>\nendobj\ntrailer\n<< /Root 1 0 R >>\n%%EOF";
$allowed = [['Handout.pdf', $pdf, 'pdf'], ['Worksheet.docx', $docx, 'docx'], ['Budget.xlsx', $xlsx, 'xlsx'], ['Slides.pptx', $pptx, 'pptx'], ['Notes.odt', $odt, 'odt'], ['Readme.TXT', "plain text\n", 'txt'], ['Table.csv', "a,b\n1,2\n", 'csv'], ['Letter.rtf', '{\rtf1 hello}', 'rtf']];
$okAll = true;
foreach ($allowed as [$name, $bytes, $ext]) { try { $i = AttachmentPolicy::inspect($bytes, $name, 10485760); $okAll = $okAll && $i['ext'] === $ext && substr($i['name'], -strlen($ext) - 1) === '.' . $ext; } catch (Throwable $e) { $okAll = false; echo "  not allowed: $name " . $e->getMessage() . "\n"; } }
check('files: PDF, Word, Excel, PowerPoint, OpenDocument, text, CSV and RTF documents are allowed', $okAll);
$refused = function (string $bytes, string $name, string $contains = '') { return throws(function () use ($bytes, $name) { AttachmentPolicy::inspect($bytes, $name, 10485760); }, InvalidArgumentException::class, $contains); };
check('files: programs, scripts, web pages, archives, pictures with a document name and old binary Office formats are refused by name', $refused('MZ', 'setup.exe') && $refused('<?php', 'x.php') && $refused('<html>', 'page.html') && $refused('<svg/>', 'p.svg') && $refused($docx, 'old.zip') && $refused($docx, 'macro.docm') && $refused("\xD0\xCF\x11\xE0", 'old.doc') && $refused("\xD0\xCF\x11\xE0", 'old.xls') && $refused($pdf, 'noextension') && $refused($pdf, 'x.pdf.exe'));
check('files: a file is looked at, not trusted by its name: an exe called .pdf, a text called .docx, a zip called .xlsx, an odt with the wrong type are refused', $refused('MZ' . str_repeat('x', 100), 'a.pdf', 'not a PDF') && $refused('just text', 'a.docx', 'not a Word') && $refused(makeZipDoc(['a.txt' => 'x']), 'a.xlsx', 'not a Excel') && $refused(makeZipDoc(['mimetype' => 'application/zip', 'content.xml' => 'x']), 'a.odt', 'not a OpenDocument'));
check('files: macros, embedded programs and objects in a document are refused', $refused(makeZipDoc(['word/document.xml' => '<w/>', 'word/vbaProject.bin' => 'x']), 'm.docx', 'macros') && $refused(makeZipDoc(['xl/workbook.xml' => '<w/>', 'xl/embeddings/oleObject1.bin' => 'x']), 'e.xlsx', 'macros') && $refused(makeZipDoc(['ppt/presentation.xml' => '<w/>', 'ppt/payload.exe' => 'x']), 'p.pptx', 'macros') && $refused('{\rtf1 {\*\objdata 0105}}', 'o.rtf', 'embedded object'));
check('files: a PDF that holds scripts or launches programs is refused, even when the name is hidden with # codes', $refused($pdf . "\n/JavaScript (app.alert(1))", 'j.pdf', 'scripts') && $refused($pdf . "\n/S /Launch", 'l.pdf', 'scripts') && $refused($pdf . "\n/#4aava#53cript (x)", 'h.pdf', 'scripts') && $refused($pdf . "\n/EmbeddedFile", 'f.pdf', 'scripts'));
check('files: an empty file, a file that is too large and a text with NUL bytes are refused with a plain message', $refused('', 'e.txt', 'empty') && throws(function () { AttachmentPolicy::inspect(str_repeat('a', 2000), 'big.txt', 1000); }, InvalidArgumentException::class, 'larger than') && $refused("a\0b", 'n.txt', 'not a text'));
$n = AttachmentPolicy::inspect($pdf, "../../etc/pass wd/..\\Quarterly report (final)!.pdf", 100000);
$long = AttachmentPolicy::inspect($pdf, str_repeat('é', 200) . '.pdf', 100000);
check('files: the name is made safe: no path, no odd marks, never empty, at most 80 characters, and the extension is the checked one', $n['name'] === 'Quarterly report (final).pdf' && $n['title'] === 'Quarterly report (final)' && mb_strlen($long['title']) === 80 && AttachmentPolicy::inspect($pdf, '.pdf', 100000)['title'] === 'File');

[$service, $provider, $drafts, $limiter, $written] = build();
[$did, $content] = imageDraft();
$store = $GLOBALS['imageStore'];
$GLOBALS['audit'] = [];
$lessonFiles = function (int $lesson = 0) use ($did, $drafts) { return CourseDraft::files($drafts->rows[$did]['content']['modules'][0]['lessons'][$lesson]); };
$f1 = $service->attachBytes(3, $did, 0, 0, $pdf, 'Handout.pdf');
check('files service: a file is attached to the lesson and kept for the draft under a random name, with its name, kind and size', $f1['ext'] === 'pdf' && $f1['name'] === 'Handout' && $f1['file'] === 'Handout.pdf' && $f1['size'] === strlen($pdf) && ImageStore::validKey($f1['key']) && $store->readFile($did, $f1['key']) === $pdf && $lessonFiles()[0] === $f1);
$ev = end($GLOBALS['audit'])[1];
check('files service: it is audited without the file name or its content', $ev['event_type'] === 'course_creator.file_attached' && strpos(json_encode($ev), 'Handout') === false && $ev['context']['Kind'] === 'pdf' && $ev['context']['Lesson'] === '1.1');
$service->attachBytes(3, $did, 0, 0, $docx, 'Worksheet.docx');
$service->attachBytes(3, $did, 0, 1, "a,b\n", 'Data.csv');
check('files service: a lesson can have several files, in order, and another lesson has its own', count($lessonFiles(0)) === 2 && $lessonFiles(0)[1]['ext'] === 'docx' && count($lessonFiles(1)) === 1);
Get::$settings['coursecreator_max_files'] = '2';
check('files service: the limit per lesson is the platform\'s setting', $service->maxFiles() === 2 && throws(function () use ($service, $did, $pdf) { $service->attachBytes(3, $did, 0, 0, $pdf, 'Third.pdf'); }, InvalidArgumentException::class, 'up to 2 files') && count($lessonFiles(0)) === 2);
Get::$settings['coursecreator_max_files'] = '50';
Get::$settings['coursecreator_max_file_mb'] = '1';
check('files service: the hard limits hold whatever the setting says (10 files, 50 MB), and the size setting is in MB', $service->maxFiles() === 10 && $service->maxFileBytes() === 1048576 && throws(function () use ($service, $did) { $service->attachBytes(3, $did, 0, 1, str_repeat('a', 1048577), 'big.txt'); }, InvalidArgumentException::class, 'larger than 1 MB'));
Get::$settings = [];
Get::$settings['file_upload_whitelist'] = 'pdf, TXT,';
check('files service: the site\'s own list of accepted upload types is honoured', throws(function () use ($service, $did, $docx) { $service->attachBytes(3, $did, 0, 1, $docx, 'Not allowed here.docx'); }, InvalidArgumentException::class, 'does not accept .docx') && $service->attachBytes(3, $did, 0, 1, "x\n", 'Fine.txt')['ext'] === 'txt');
$service->removeFile(3, $did, 0, 1, 1);
Get::$settings = [];
check('files service: a refused file leaves no trace in the draft or on the disk', throws(function () use ($service, $did) { $service->attachBytes(3, $did, 0, 1, 'MZ', 'virus.exe'); }, InvalidArgumentException::class) && count($lessonFiles(1)) === 1 && count(glob($GLOBALS['imageDir'] . '/drafts/' . $did . '/*.att')) === 3);
check('files service: a lesson that is not in the draft, and another administrator, are refused', throws(function () use ($service, $did, $pdf) { $service->attachBytes(3, $did, 0, 9, $pdf, 'a.pdf'); }, InvalidArgumentException::class, 'not in the draft') && throws(function () use ($service, $did, $pdf) { $service->attachBytes(99, $did, 0, 0, $pdf, 'a.pdf'); }, RuntimeException::class, 'not found'));
$dl = $service->fileBytes(3, $did, $f1['key']);
check('files service: the owner downloads the file; another administrator, a key the draft does not have or a path gets nothing', $dl['file'] === 'Handout.pdf' && $dl['bytes'] === $pdf && $service->fileBytes(3, $did, str_repeat('a', 16)) === null && $service->fileBytes(3, $did, '../../x') === null && throws(function () use ($service, $did, $f1) { $service->fileBytes(99, $did, $f1['key']); }, RuntimeException::class, 'not found'));
// the edit form: files follow their keys
$form = ['title' => 'Safety course', 'description' => str_repeat('d', 60), 'objectives' => "a\nb\nc", 'modules' => [['title' => 'Module one', 'lessons' => [
    ['title' => 'Evacuation', 'summary' => '', 'body' => 'text', 'files' => [['key' => $f1['key'], 'name' => 'Evacuation handout'], ['key' => $f1['key'], 'name' => 'twice'], ['key' => '../../etc/passwd', 'name' => 'x'], ['key' => str_repeat('b', 16), 'name' => 'unknown'], 'junk']],
    ['title' => 'Alarms', 'summary' => '', 'body' => 'text']]]]];
$service->saveCourse(3, $did, $form);
$kept = $lessonFiles(0);
check('files form: the author can rename a file; a key used twice, a path, a key the draft does not have and junk are dropped', count($kept) === 1 && $kept[0]['key'] === $f1['key'] && $kept[0]['name'] === 'Evacuation handout' && $kept[0]['file'] === 'Handout.pdf' && $kept[0]['size'] === strlen($pdf));
check('files form: a file no lesson keeps any more is deleted from the disk (the second file of lesson 1 and the one of lesson 2 were not in the form)', count(glob($GLOBALS['imageDir'] . '/drafts/' . $did . '/*.att')) === 1 && $lessonFiles(1) === []);
$counted = CourseDraft::counts($drafts->rows[$did]['content']);
check('files: the count of files follows the lessons', $counted['files'] === 1);
$f2 = $service->attachBytes(3, $did, 0, 1, "x\n", 'Second.txt');
$service->removeFile(3, $did, 0, 0, 0);
check('files service: a file is taken off a lesson and off the disk, and only that one', $lessonFiles(0) === [] && $store->readFile($did, $f1['key']) === null && $store->readFile($did, $f2['key']) === "x\n" && end($GLOBALS['audit'])[1]['event_type'] === 'course_creator.file_removed');
check('files service: a file that is not in the draft is refused', throws(function () use ($service, $did) { $service->removeFile(3, $did, 0, 0, 0); }, InvalidArgumentException::class, 'not in the draft'));
$withoutLesson = $form; $withoutLesson['modules'][0]['lessons'][1]['remove'] = '1';
$withoutLesson['modules'][0]['lessons'][1]['files'] = [['key' => $f2['key'], 'name' => 'Second']];
$service->saveCourse(3, $did, $withoutLesson);
check('files form: a removed lesson takes its files with it', $store->readFile($did, $f2['key']) === null);
$service->discard(3, $did);
check('files: a draft that is thrown away deletes its files', !is_dir($GLOBALS['imageDir'] . '/drafts/' . $did) || (glob($GLOBALS['imageDir'] . '/drafts/' . $did . '/*') ?: []) === []);

// a page left open from before the lesson editor must not replace the blocks of a lesson with its plain text
[$serviceB, $providerB, $drafts] = build();
$draftsB = $drafts;
[$didB, $contentB] = imageDraft();
$withBlocks = $draftsB->find($didB)['content'];
$withBlocks['modules'][0]['lessons'][0]['blocks'] = [['id' => 'aaaaaaa1', 'type' => 'text', 'html' => 'Written in the editor']];
$draftsB->updateContent($didB, $withBlocks);
check('save course: the old form is refused for a course whose lessons have blocks, and changes nothing', throws(function () use ($serviceB, $didB) { $serviceB->saveCourse(3, $didB, ['title' => 'Overwritten', 'modules' => [['title' => 'M', 'lessons' => [['title' => 'L', 'body' => 'plain']]]]]); }, \RuntimeException::class, 'lesson editor') && $draftsB->find($didB)['content']['modules'][0]['lessons'][0]['blocks'][0]['html'] === 'Written in the editor' && $draftsB->find($didB)['content']['title'] !== 'Overwritten');

// --- the cover and the exit page of a package have the look of the lessons, and a lesson does not repeat its title as its first heading
$lookZip = sys_get_temp_dir() . '/cc_look_' . getmypid() . '.zip';
$lookBlocks = \Plugin\CourseCreator\Blocks\Blocks::normalize([['type' => 'heading', 'text' => 'The cost', 'level' => 2], ['type' => 'text', 'html' => 'Body text'], ['type' => 'heading', 'text' => 'Another heading', 'level' => 2]], []);
$lookPage = \Plugin\CourseCreator\Blocks\BlockRenderer::render($lookBlocks, static function () { return null; });
$lookMade = (new \Plugin\CourseCreator\Scorm\Service\LessonsPackager())->build([
    'title' => 'Course X', 'intro' => ['title' => 'About this course', 'html' => '<p>Hello.</p><ul><li>Aim one</li></ul>'],
    'modules' => [['title' => 'Module', 'lessons' => [['title' => 'The cost', 'trusted_html' => $lookPage, 'files' => []]]]],
], '1.2', $lookZip);
$lookArchive = new ZipArchive();
$lookArchive->open($lookZip);
$lookCover = (string)$lookArchive->getFromName('sco1/index.html');
$lookLesson = (string)$lookArchive->getFromName('sco2/index.html');
$lookExit = (string)$lookArchive->getFromName('sco3/index.html');
$lookArchive->close();
@unlink($lookZip);
check('package look: the cover is in the look of the lessons (their stylesheet, wrapper, text and list classes)', strpos($lookCover, '<div class="cc-lesson"><p class="cc-p">Hello.</p><ul class="cc-list"><li>Aim one</li></ul></div>') !== false && strpos($lookCover, '.cc-lesson') !== false);
check('package look: the exit page is in the look of the lessons and lists the lesson', strpos($lookExit, '<div class="cc-lesson">') !== false && strpos($lookExit, '<ul class="cc-list"><li>The cost</li></ul>') !== false);
check('package look: a first heading that only repeats the title of the lesson is left out, the other headings stay', strpos($lookLesson, '<h2 class="cc-h">The cost</h2>') === false && strpos($lookLesson, '<h2 class="cc-h">Another heading</h2>') !== false && strpos($lookLesson, 'Body text') !== false);

// the LMS signs the user out of a POST form that lacks its signature field: every form of the screens must carry it
foreach (glob(__DIR__ . '/../Features/appLms/admin/views/*/*.php') ?: [] as $view) {
    $source = (string)file_get_contents($view);
    $forms = preg_match_all('/<form\b[^>]*method="post"/i', $source);
    $signed = substr_count($source, 'Signature::field()');
    check('forms: every POST form of ' . basename(dirname($view)) . '/' . basename($view) . ' carries the LMS signature (' . $forms . ' forms, ' . $signed . ' signatures)', $signed >= $forms);
}

echo "\n$passed passed, $failed failed\n";
exit($failed === 0 ? 0 : 1);
