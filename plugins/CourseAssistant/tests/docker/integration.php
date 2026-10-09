<?php
// Runs inside docker (see docker-compose.yml). Tests the Course Assistant's SQL and flow against a real MySQL database
// built from a dump of the LMS: the plugin schema, who may use a course, what is read from the course, the index and the
// service. The AI provider is a fake: no network, no key. The LMS itself is not started.

require_once __DIR__ . '/bootstrap.php';


foreach (['Plugin\\CourseAssistant\\' => __DIR__ . '/../../src/', 'Plugin\\KnowledgeAssistant\\' => __DIR__ . '/../../../KnowledgeAssistant/src/'] as $prefix => $dir) {
    spl_autoload_register(static function (string $class) use ($prefix, $dir): void {
        if (strpos($class, $prefix) === 0) {
            $file = $dir . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
            if (is_file($file)) {
                require_once $file;
            }
        }
    });
}

use Plugin\CourseAssistant\Content\CourseAccess;
use Plugin\CourseAssistant\Content\CourseContentReader;
use Plugin\CourseAssistant\Index\CourseIndexer;
use Plugin\CourseAssistant\Index\CourseIndexRepository;
use Plugin\CourseAssistant\Service\CourseAssistantService;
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
        echo "ok    $name\n";
    } else {
        ++$failed;
        echo "FAIL  $name" . ($detail !== '' ? " ($detail)" : '') . "\n";
    }
}

class FakeProvider implements KnowledgeAiProviderInterface
{
    public $calls = [];

    public function generateResponse(array $messages, array $options = []): KnowledgeAiResponse
    {
        $this->calls[] = $messages;

        return new KnowledgeAiResponse('Fake answer.', 1);
    }

    public function isConfigured(): bool { return true; }

    public function testConnection(): array { return []; }
}

class FakeFactory extends KnowledgeAiProviderFactory
{
    public $provider;

    public function create(): KnowledgeAiProviderInterface { return $this->provider; }
}

function runFile(string $file): void
{
    global $db;
    $sql = file_get_contents($file);
    if ($db->multi_query($sql)) {
        do {
            if ($r = $db->store_result()) {
                $r->free();
            }
        } while ($db->more_results() && $db->next_result());
    }
    if ($db->errno) {
        $GLOBALS['sql_errors'][] = $db->error . ' :: ' . basename($file);
    }
}

$sqlDir = __DIR__ . '/../../db/mysqli/';
runFile($sqlDir . 'install.sql');
runFile($sqlDir . 'install.sql'); // running it twice must be harmless
runFile($sqlDir . 'update.sql');
check('schema: installs, twice, and updates without errors', $GLOBALS['sql_errors'] === [], implode(' | ', $GLOBALS['sql_errors']));
check('schema: both tables exist', sql_column_exists('courseassistant_chunks', 'tenant_id') && sql_column_exists('courseassistant_index', 'signature'));
runFile(__DIR__ . '/../../../KnowledgeAssistant/db/mysqli/update.sql'); // the embeddings table the course help relies on
$GLOBALS['sql_errors'] = [];

// a learner enrolled in a course that has a visible HTML page
$row = sql_query("SELECT cu.idUser, cu.idCourse FROM learning_courseuser cu JOIN learning_course c ON c.idCourse = cu.idCourse JOIN learning_organization o ON o.idCourse = cu.idCourse"
    . " WHERE cu.status >= 0 AND c.status IN (1, 2) AND o.objectType = 'htmlpage' AND o.visible = 1 ORDER BY cu.idCourse LIMIT 1")->fetch_assoc();
if (!$row) {
    echo "No learner enrolled in a course with an HTML page in this database: nothing to test against.\n";
    exit(3);
}
$userId = (int)$row['idUser'];
$courseId = (int)$row['idCourse'];
echo "Using user $userId and course $courseId\n";

$access = new CourseAccess();
$course = $access->course($userId, $courseId);
check('access: an enrolled learner gets the course', $course !== null && (int)$course['idCourse'] === $courseId, json_encode($course));
$stranger = (int)sql_query("SELECT MAX(idUser) + 1000 AS id FROM learning_courseuser")->fetch_assoc()['id'];
check('access: a user who is not enrolled gets nothing', $access->course($stranger, $courseId) === null);
check('access: another course of the same user, not enrolled, gets nothing', $access->course($userId, 99999999) === null);

$reader = new CourseContentReader();
$sources = $reader->sources($courseId);
check('reader: sources read from the real tables without SQL errors', $sources !== [] && $GLOBALS['sql_errors'] === [], implode(' | ', $GLOBALS['sql_errors']));
$types = array_unique(array_column($sources, 'type'));
echo 'Source types in the course: ' . implode(', ', $types) . "\n";
check('reader: graded tests are never listed', array_intersect($types, ['test', 'poll']) === []);
$html = array_values(array_filter($sources, static function ($s) { return $s['type'] === 'htmlpage'; }));
check('reader: the HTML page has text', $html !== [] && mb_strlen($html[0]['text']) > 0);

$repository = new CourseIndexRepository();
$indexer = new CourseIndexer($reader, $repository);
$tenantId = isset($course['tenant_id']) && $course['tenant_id'] !== null ? (int)$course['tenant_id'] : null;
$first = $indexer->ensure($courseId, $tenantId);
check('indexer: pieces stored', count($first['chunks']) > 0 && $GLOBALS['sql_errors'] === [], implode(' | ', $GLOBALS['sql_errors']));
$count = (int)sql_query('SELECT COUNT(*) AS n FROM courseassistant_chunks WHERE course_id = ' . $courseId)->fetch_assoc()['n'];
$second = $indexer->ensure($courseId, $tenantId);
$count2 = (int)sql_query('SELECT COUNT(*) AS n FROM courseassistant_chunks WHERE course_id = ' . $courseId)->fetch_assoc()['n'];
check('indexer: asking again changes nothing', $count === $count2 && count($second['chunks']) === count($first['chunks']));
$tenantStored = sql_query('SELECT tenant_id FROM courseassistant_chunks WHERE course_id = ' . $courseId . ' LIMIT 1')->fetch_assoc()['tenant_id'];
check('indexer: the tenant of the course is stored on the pieces', ($tenantStored === null ? null : (int)$tenantStored) === $tenantId);
sql_query("UPDATE courseassistant_chunks SET content = CONCAT(content, ' changed') WHERE course_id = " . $courseId . ' LIMIT 1');
sql_query('UPDATE courseassistant_index SET signature = ' . "'stale'" . ' WHERE course_id = ' . $courseId);
$indexer->ensure($courseId, $tenantId);
$changed = (int)sql_query("SELECT COUNT(*) AS n FROM courseassistant_chunks WHERE course_id = " . $courseId . " AND content LIKE '% changed'")->fetch_assoc()['n'];
check('indexer: a changed course is read again and rebuilt', $changed === 0);

$factory = new FakeFactory();
$factory->provider = new FakeProvider();
$service = new CourseAssistantService($access, $indexer, $repository, $factory);
$status = $service->status($userId, $courseId);
check('service: status lists the lessons', count($status['lessons']) > 0 && $status['course'] !== '');
$terms = preg_split('/\W+/u', $html[0]['text'], -1, PREG_SPLIT_NO_EMPTY);
$question = 'What is said about ' . implode(' ', array_slice(array_values(array_filter($terms, static function ($t) { return mb_strlen($t) > 4; })), 0, 3)) . '?';
$answer = $service->ask($userId, $courseId, $question);
check('service: a question about the page text is answered from the course', $answer['mode'] === 'ask' && $answer['answer'] !== '' && ($factory->provider->calls !== [] || strpos($answer['answer'], "couldn't find") !== false), $question);
try {
    $service->ask($stranger, $courseId, $question);
    check('service: a user who is not enrolled is refused', false);
} catch (\RuntimeException $e) {
    check('service: a user who is not enrolled is refused', true);
}
$events = (int)sql_query("SELECT COUNT(*) AS n FROM knowledge_chat_events WHERE event_type = 'course_help' AND details_json NOT LIKE '%" . sql_escape_string(substr($question, 0, 12)) . "%'")->fetch_assoc()['n'];
check('service: events are logged without the question text', $events > 0);
check('no SQL errors during the whole run', $GLOBALS['sql_errors'] === [], implode(' | ', $GLOBALS['sql_errors']));

runFile($sqlDir . 'uninstall.sql');
check('schema: uninstall drops both tables', !sql_column_exists('courseassistant_chunks', 'id') && !sql_column_exists('courseassistant_index', 'course_id'));

echo "\n$passed passed, $failed failed\n";
exit($failed === 0 ? 0 : 1);
