<?php
// Usage: php plugins/CourseCreator/tests/test_builder.php
// The test builder's questions: the kinds of question, how what the author's browser or the AI sends is rebuilt, and the test's options.
// No database, no browser, no AI provider.

define('IN_TANGERINE365', 1);
spl_autoload_register(static function (string $class): void {
    $prefix = 'Plugin\\CourseCreator\\';
    if (strpos($class, $prefix) === 0) {
        $file = __DIR__ . '/../src/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
        if (is_file($file)) {
            require_once $file;
        }
    }
});

// stand-ins: the repository base class of the Knowledge AI Assistant, and the LMS's raw question classes (what its question import reads)
eval('namespace Plugin\\KnowledgeAssistant\\Core\\Support; abstract class SqlRepository {}');
class QuestionRaw { public $qtype = null; public $quest_text = false; public $answers = []; }
class AnswerRaw { public $is_correct = 0; public $text = false; public $comment = false; public $score_correct = 0; public $score_penalty = 0; }

use Plugin\CourseCreator\Content\TestBuilder;
use Plugin\CourseCreator\Draft\QuestionParser;
use Plugin\CourseCreator\Test\Questions;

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

$single = ['type' => 'single', 'question' => 'Which leg position protects the back?', 'options' => ['Bent knees', 'Straight legs', 'Twisted hips', 'On one foot'], 'correct' => [0], 'explanation' => 'Lift with the legs.'];
$multiple = ['type' => 'multiple', 'question' => 'Which are safe lifting steps?', 'options' => ['Keep the load close', 'Twist while lifting', 'Bend the knees'], 'correct' => [0, 2], 'explanation' => ''];
$tf = ['type' => 'truefalse', 'question' => 'Twisting while lifting is safe.', 'options' => ['ignored', 'ignored'], 'correct' => [1], 'explanation' => 'It is not.'];

$made = Questions::normalize([$single, $multiple, $tf]);
check('a single answer, a several-answer and a true or false question are kept', count($made) === 3 && array_column($made, 'type') === ['single', 'multiple', 'truefalse']);
check('true or false has no options of its own (the LMS has the words)', $made[2]['options'] === [] && $made[2]['correct'] === [1]);
check('the right answers of the several-answer question are kept', $made[1]['correct'] === [0, 2]);
check('an unknown kind is read as a single answer question', Questions::normalize([['type' => 'essay'] + $single])[0]['type'] === 'single');
check('a single answer question with two right answers is refused', Questions::normalize([['correct' => [0, 1]] + $single]) === []);
check('a single answer question with no right answer is refused', Questions::normalize([['correct' => []] + $single]) === []);
check('a several-answer question where every answer is right is refused', Questions::normalize([['correct' => [0, 1, 2]] + $multiple]) === []);
check('a question with one answer only is refused', Questions::normalize([['options' => ['Only one'], 'correct' => [0]] + $single]) === []);
check('a question with the same answer twice is refused', Questions::normalize([['options' => ['Same', 'Same', 'Other'], 'correct' => [0]] + $single]) === []);
check('a question with no text is refused', Questions::normalize([['question' => '  '] + $single]) === []);
check('true or false with a right answer that is neither is refused', Questions::normalize([['correct' => [2]] + $tf]) === []);
$blank = Questions::normalize([['options' => ['A', '', 'C', 'D'], 'correct' => [3]] + $single]);
check('a blank answer is dropped and the right answer moves with its text', $blank[0]['options'] === ['A', 'C', 'D'] && $blank[0]['correct'] === [2]);
check('a right answer that points at a blank answer is dropped (so the question is refused)', Questions::normalize([['options' => ['A', '', 'C'], 'correct' => [1]] + $single]) === []);
check('at most six answers', count(Questions::normalize([['options' => ['a', 'b', 'c', 'd', 'e', 'f', 'g', 'h'], 'correct' => [0]] + $single])[0]['options']) === 6);
check('at most the number of questions asked for', count(Questions::normalize(array_fill(0, 60, $single))) === Questions::MAX_QUESTIONS && count(Questions::normalize(array_fill(0, 9, $single), 5)) === 5);
check('what is not a list or not an array is ignored', Questions::normalize('x') === [] && Questions::normalize([1, 'a', null, $single]) === [Questions::normalize([$single])[0]]);

// the text is rebuilt: only bold, italic, underline, links and line breaks
$dirty = Questions::normalize([['question' => 'What is <b>safe</b>?<script>alert(1)</script><img src=x onerror=y>', 'options' => ['<a href="javascript:x()">bad</a>', '<a href="https://example.com/a" onclick="z()">good</a>'], 'explanation' => '<iframe src="x"></iframe>Because.'] + $single])[0] ?? null;
check('the text of a question keeps bold and drops scripts and images', $dirty !== null && strpos($dirty['question'], '<strong>safe</strong>') !== false && strpos($dirty['question'], 'script') === false && strpos($dirty['question'], '<img') === false && strpos($dirty['question'], 'alert') === false, json_encode($dirty));
check('a link keeps a safe address and loses its other attributes; a script address is dropped', $dirty !== null && strpos($dirty['options'][1], 'href="https://example.com/a"') !== false && strpos($dirty['options'][1], 'onclick') === false && strpos($dirty['options'][0], 'javascript') === false);
check('an explanation loses a frame', $dirty !== null && strpos($dirty['explanation'], 'iframe') === false && strpos($dirty['explanation'], 'Because.') !== false);
check('rebuilding twice changes nothing', Questions::normalize(Questions::normalize([$single, $multiple, $tf])) === $made);

// a draft made before there were kinds of question
$legacy = ['question' => 'Is 2 < 3 & 3 > 2?', 'options' => ['Yes', 'No', 'Maybe', 'Never'], 'answer' => 1, 'explanation' => 'Plain text.'];
$old = Questions::ofDraft(['questions' => [$legacy]]);
check('an older draft is read as single answer questions, its text kept as text', count($old) === 1 && $old[0]['type'] === 'single' && $old[0]['correct'] === [1] && strpos($old[0]['question'], '2 &lt; 3 &amp; 3 &gt; 2') !== false);
check('maximum points: one for each right answer, one at least', Questions::maxScore($single) === 1 && Questions::maxScore($multiple) === 2 && Questions::maxScore($tf) === 1);

// the options of the test: only what was set, whole numbers in range
check('no option set gives none', Questions::options([]) === [] && Questions::options('x') === []);
check('the options set are kept', Questions::options(['pass_percent' => '70', 'time_minutes' => 30, 'max_attempts' => '3', 'shuffle_questions' => '1', 'shuffle_answers' => true]) === ['pass_percent' => 70, 'time_minutes' => 30, 'max_attempts' => 3, 'shuffle_questions' => true, 'shuffle_answers' => true]);
check('a number out of range or not a number is not an option', Questions::options(['pass_percent' => 0, 'time_minutes' => 9999, 'max_attempts' => 'many', 'shuffle_answers' => '0']) === []);

// what the AI writes
$ai = json_encode(['questions' => [
    ['type' => 'single', 'question' => 'Q one', 'options' => ['a1', 'b1', 'c1', 'd1'], 'answer' => 'C', 'explanation' => 'e'],
    ['type' => 'multiple', 'question' => 'Q two', 'options' => ['a2', 'b2', 'c2', 'd2'], 'answers' => [0, 3], 'explanation' => 'e'],
    ['type' => 'true_false', 'question' => 'Q three', 'answer' => 'false', 'explanation' => 'e'],
    ['type' => 'truefalse', 'question' => 'Q four', 'answer' => true],
    ['type' => 'single', 'question' => 'Q one', 'options' => ['x', 'y', 'z', 'w'], 'answer' => 0],
    ['type' => 'single', 'question' => 'Q five', 'options' => ['x', 'y', 'All of the above', 'w'], 'answer' => 0],
    ['type' => 'essay', 'question' => 'Q six'],
]]);
$parsed = QuestionParser::parseTyped("Here it is:\n```json\n" . $ai . "\n```", 10, ['single', 'multiple', 'truefalse']);
check('typed: the good questions are read (a repeat, a weak answer and an unknown kind are left out)', count($parsed) === 4 && array_column($parsed, 'type') === ['single', 'multiple', 'truefalse', 'truefalse'], json_encode(array_column($parsed, 'type')));
check('typed: the letter C is the third answer', $parsed[0]['options'][$parsed[0]['correct'][0]] === 'c1');
$texts = array_map(static function ($n) use ($parsed) { return $parsed[1]['options'][$n]; }, $parsed[1]['correct']);
sort($texts);
check('typed: several right answers are read, and they are still the right ones after mixing', $texts === ['a2', 'd2']);
check('typed: false is the second answer, true the first', $parsed[2]['correct'] === [1] && $parsed[3]['correct'] === [0]);
check('typed: a kind that was not asked for is left out', array_column(QuestionParser::parseTyped($ai, 10, ['truefalse']), 'type') === ['truefalse', 'truefalse']);
check('typed: no more than asked for', count(QuestionParser::parseTyped($ai, 2, ['single', 'multiple', 'truefalse'])) === 2);
check('typed: text with no JSON gives nothing', QuestionParser::parseTyped('Sorry, no.', 5, ['single']) === []);
$spread = [];
for ($i = 0; $i < 8; $i++) {
    $spread[] = ['type' => 'single', 'question' => 'Question number ' . $i, 'options' => ['right', 'w1', 'w2', 'w3'], 'answer' => 0];
}
$positions = array_map(static function ($q) { return $q['correct'][0]; }, QuestionParser::parseTyped(json_encode($spread), 8, ['single']));
$texts = array_map(static function ($q) { return $q['options'][$q['correct'][0]]; }, QuestionParser::parseTyped(json_encode($spread), 8, ['single']));
check('typed: the right answer is still the right one after mixing', $texts === array_fill(0, 8, 'right'), json_encode($texts));
check('typed: the right answer is not in the same place in two questions in a row', count(array_filter(array_keys($positions), static function ($i) use ($positions) { return $i > 0 && $positions[$i] === $positions[$i - 1]; })) === 0, json_encode($positions));
$seen = [];
$topOnly = 0;
for ($run = 0; $run < 200; $run++) {
    $mixed = QuestionParser::parseTyped(json_encode([['type' => 'single', 'question' => 'Only one', 'options' => ['right', 'w1', 'w2', 'w3'], 'answer' => 0], ['type' => 'multiple', 'question' => 'Two right', 'options' => ['r1', 'r2', 'w1', 'w2'], 'answers' => [0, 1]]]), 5, ['single', 'multiple']);
    $seen[$mixed[0]['correct'][0]] = true;
    $topOnly += $mixed[1]['correct'] === [0, 1] ? 1 : 0;
}
check('typed: with a single question the right answer is not always first: it turns up in all four places over many runs', count($seen) === 4, json_encode(array_keys($seen)));
check('typed: the two right answers of a multiple question are not left at the top every time', $topOnly < 100, (string) $topOnly);
check('typed: text with angle brackets stays text', QuestionParser::parseTyped(json_encode([['type' => 'single', 'question' => 'Is 1 < 2?', 'options' => ['yes', 'no'], 'answer' => 0]]), 3, ['single'])[0]['question'] === 'Is 1 &lt; 2?');


// what is written into the LMS's question import
$rawSingle = TestBuilder::rawTyped(Questions::normalize([$single])[0]);
check('write: a single answer question is the LMS\'s "choice"', $rawSingle->qtype === 'choice' && count($rawSingle->answers) === 4);
check('write: the right answer scores one point, the others none, and nobody is penalised', array_map(static function ($a) { return $a->score_correct; }, $rawSingle->answers) === [1, 0, 0, 0] && array_sum(array_map(static function ($a) { return $a->score_penalty; }, $rawSingle->answers)) === 0);
check('write: the explanation is the comment of the right answer only', $rawSingle->answers[0]->comment === 'Lift with the legs.' && $rawSingle->answers[1]->comment === '');
$rawMulti = TestBuilder::rawTyped(Questions::normalize([$multiple])[0]);
check('write: a several-answer question is the LMS\'s "choice_multiple", one point for each right answer', $rawMulti->qtype === 'choice_multiple' && array_map(static function ($a) { return $a->score_correct; }, $rawMulti->answers) === [1, 0, 1]);
$rawTf = TestBuilder::rawTyped(Questions::normalize([$tf])[0]);
check('write: true or false is a single answer question with two answers (the LMS\'s own way), the false one right', $rawTf->qtype === 'choice' && count($rawTf->answers) === 2 && $rawTf->answers[1]->is_correct === 1 && $rawTf->answers[0]->is_correct === 0);
check('write: the explanation of true or false is on the right answer', $rawTf->answers[1]->comment === 'It is not.');
$quoted = TestBuilder::rawTyped(Questions::normalize([['question' => 'What does "safe" mean? It\'s <b>key</b>.', 'options' => ['It\'s "a"', 'b'], 'correct' => [0]] + $single])[0]);
check('write: a quotation mark is stored as the character, as the LMS\'s editor stores it; bold stays bold', strpos(stripslashes($quoted->quest_text), 'What does "safe" mean? It\'s <strong>key</strong>.') === 0 && stripslashes($quoted->answers[0]->text) === 'It\'s "a"', $quoted->quest_text);
check('write: the points of a question', Questions::maxScore($multiple) === 2);


// ---- match the pairs and fill the blank
$match = ['type' => 'match', 'question' => 'Match each tool to its use.', 'options' => ['Hammer', 'Saw', '', 'Drill'], 'matches' => ['Nails', 'Wood', 'Ignored', 'Holes'], 'correct' => [], 'explanation' => 'Each tool has one job.'];
$m = Questions::normalize([$match]);
check('match: a pair with a blank side is dropped, the others keep their order', count($m) === 1 && $m[0]['options'] === ['Hammer', 'Saw', 'Drill'] && $m[0]['matches'] === ['Nails', 'Wood', 'Holes'] && $m[0]['correct'] === []);
check('match: one pair is not enough', Questions::normalize([['matches' => ['A', ''], 'options' => ['x', 'y']] + $match]) === []);
check('match: the same item twice on a side is refused', Questions::normalize([['matches' => ['Nails', 'Nails', 'Holes'], 'options' => ['Hammer', 'Saw', 'Drill']] + $match]) === [] && Questions::normalize([['options' => ['Saw', 'Saw', 'Drill'], 'matches' => ['a', 'b', 'c']] + $match]) === []);
check('match: one point for each pair', Questions::maxScore($m[0]) === 3);
$lenient = Questions::lenient([['options' => ['a', 'b'], 'matches' => ['1']] + $match]);
check('match: an unfinished question keeps its pairs and is padded', $lenient[0]['matches'] === ['1', ''] && $lenient[0]['type'] === 'match');
$rawMatch = TestBuilder::rawTyped($m[0]);
check('write: a match question starts as a question without answers (its pairs are written separately)', $rawMatch->answers === []);
$blank = ['type' => 'blank', 'question' => 'The heart pumps [answer] around the body.', 'options' => ['blood', 'air', 'water'], 'correct' => [0], 'explanation' => ''];
$b = Questions::normalize([$blank]);
check('blank: a question with one [answer] and one right word is kept', count($b) === 1 && $b[0]['type'] === 'blank' && $b[0]['correct'] === [0]);
check('blank: no [answer], or two, is refused', Questions::normalize([['question' => 'No gap here.'] + $blank]) === [] && Questions::normalize([['question' => 'One [answer] and another [answer].'] + $blank]) === []);
check('blank: it needs exactly one right word', Questions::normalize([['correct' => [0, 1]] + $blank]) === [] && Questions::normalize([['correct' => []] + $blank]) === []);
$rawBlank = TestBuilder::rawTyped($b[0]);
check('write: a fill the blank question is written as the LMS\'s "inline_choice", the right word scoring one point', $rawBlank->qtype === 'inline_choice' && array_map(static function ($a) { return $a->score_correct; }, $rawBlank->answers) === [1, 0, 0] && strpos($rawBlank->quest_text, '[answer]') !== false);
$ai = json_encode(['questions' => [
    ['type' => 'match', 'question' => 'Match the organs.', 'pairs' => [['left' => 'Heart', 'right' => 'Pumps blood'], ['left' => 'Lungs', 'right' => 'Breathe air'], ['left' => 'Brain', 'right' => 'Thinks']]],
    ['type' => 'fill_blank', 'question' => 'Plants take in [answer] from the air.', 'options' => ['carbon dioxide', 'gold', 'plastic', 'salt'], 'answer' => 0],
    ['type' => 'match', 'question' => 'Skipped when not asked for.', 'pairs' => [['left' => 'a', 'right' => 'b'], ['left' => 'c', 'right' => 'd']]],
]]);
$both = QuestionParser::parseTyped($ai, 5, ['match', 'blank']);
check('AI: pairs and a blank question are read', count($both) === 3 && $both[0]['type'] === 'match' && $both[0]['options'] === ['Heart', 'Lungs', 'Brain'] && $both[0]['matches'][2] === 'Thinks' && $both[1]['type'] === 'blank' && $both[1]['correct'] === [0]);
check('AI: a kind that was not asked for is left out', count(QuestionParser::parseTyped($ai, 5, ['blank'])) === 1 && count(QuestionParser::parseTyped($ai, 5, ['single'])) === 0);
echo $failed === 0 ? "all test builder checks passed ($passed)\n" : "$passed passed, $failed failed\n";
exit($failed === 0 ? 0 : 1);
