<?php

/**
 * Developer test of the Word converter (appLms/lib/lib.question_docx_convert.php): .docx files are made here (typed and automatic numbering, answer lines,
 * ticks, an answer key, bold, pictures, equations, tables) and the questions, the problems and the CSV are checked. No database is needed.
 *
 *   php tests/question_docx_convert.php
 */

define('IN_TANGERINE365', true);
mb_internal_encoding('UTF-8');
require_once dirname(__DIR__) . '/appLms/lib/lib.question_docx_convert.php';

$failures = 0;
function check(string $label, bool $ok, $detail = null): void
{
    global $failures;
    echo ($ok ? '  ok   ' : '  FAIL ') . $label . "\n";
    if (!$ok) {
        ++$failures;
        if ($detail !== null) {
            echo '       ' . (is_string($detail) ? $detail : json_encode($detail, JSON_UNESCAPED_UNICODE)) . "\n";
        }
    }
}

$tmp = sys_get_temp_dir() . '/qdc_' . getmypid();
@mkdir($tmp);

/** a paragraph: $o may hold bold (true or part of the text), num => [numId, level], image, math */
function p(string $text, array $o = []): string
{
    $x = '<w:p>';
    if (isset($o['num'])) {
        $x .= '<w:pPr><w:numPr><w:ilvl w:val="' . $o['num'][1] . '"/><w:numId w:val="' . $o['num'][0] . '"/></w:numPr></w:pPr>';
    }
    if ($text !== '') {
        $bold = !empty($o['bold']);
        $x .= '<w:r>' . ($bold ? '<w:rPr><w:b/></w:rPr>' : '') . '<w:t xml:space="preserve">' . htmlspecialchars($text, ENT_XML1) . '</w:t></w:r>';
    }
    if (!empty($o['boldLetterOnly'])) {
        $x = '<w:p><w:r><w:rPr><w:b/></w:rPr><w:t>' . htmlspecialchars(substr($text, 0, 2), ENT_XML1) . '</w:t></w:r><w:r><w:t xml:space="preserve">' . htmlspecialchars(substr($text, 2), ENT_XML1) . '</w:t></w:r>';
    }
    if (!empty($o['image'])) {
        $x .= '<w:r><w:drawing><wp:inline xmlns:wp="http://schemas.openxmlformats.org/drawingml/2006/wordprocessingDrawing"/></w:drawing></w:r>';
    }
    if (!empty($o['math'])) {
        $x .= '<m:oMath xmlns:m="http://schemas.openxmlformats.org/officeDocument/2006/math"><m:r><m:t>x</m:t></m:r></m:oMath>';
    }
    if (!empty($o['deleted'])) {
        $x .= '<w:del><w:r><w:delText>' . htmlspecialchars($o['deleted'], ENT_XML1) . '</w:delText></w:r></w:del>';
    }

    return $x . '</w:p>';
}
function table(string $text): string
{
    return '<w:tbl><w:tr><w:tc>' . p($text) . '</w:tc></w:tr></w:tbl>';
}
function docx(string $name, string $body): string
{
    global $tmp;
    $path = $tmp . '/' . $name;
    $zip = new ZipArchive();
    $zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE);
    $zip->addFromString('[Content_Types].xml', '<?xml version="1.0"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"/>');
    $zip->addFromString('word/document.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><w:document xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"><w:body>' . $body . '</w:body></w:document>');
    $zip->addFromString('word/numbering.xml', '<?xml version="1.0"?><w:numbering xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main">'
        . '<w:abstractNum w:abstractNumId="0"><w:lvl w:ilvl="0"><w:numFmt w:val="decimal"/></w:lvl></w:abstractNum>'
        . '<w:abstractNum w:abstractNumId="1"><w:lvl w:ilvl="0"><w:numFmt w:val="upperLetter"/></w:lvl></w:abstractNum>'
        . '<w:abstractNum w:abstractNumId="2"><w:lvl w:ilvl="0"><w:numFmt w:val="bullet"/></w:lvl></w:abstractNum>'
        . '<w:num w:numId="1"><w:abstractNumId w:val="0"/></w:num><w:num w:numId="2"><w:abstractNumId w:val="1"/></w:num>'
        . '<w:num w:numId="3"><w:abstractNumId w:val="2"/></w:num><w:num w:numId="4"><w:abstractNumId w:val="0"/></w:num></w:numbering>');
    $zip->close();

    return $path;
}
function convert(string $body): array
{
    static $n = 0;

    return (new QuestionDocxConverter())->convert(docx('t' . (++$n) . '.docx', $body));
}
function byText(array $r, string $starts): ?array
{
    foreach ($r['questions'] as $q) {
        if (strpos($q['text'], $starts) === 0) {
            return $q;
        }
    }

    return null;
}

echo "Typed numbers, letters and an answer line\n";
$r = convert(
    p('Quiz about everything') . p('Read each question carefully.')
    . p('1. What is the capital of France?') . p('A. London') . p('B. Paris') . p('C) Rome') . p('Answer: B') . p('Feedback: Paris is the capital.') . p('Points: 2') . p('Difficulty: 4')
    . p('Q2. Which are fruits?') . p('(A) Apple') . p('(B) Carrot') . p('(C) Banana') . p('Correct answer: A, C')
    . p('Question 3: What is 2 + 2 in words?') . p('Answer: four') . p('Feedback: Basic sums.')
    . p('4) The sentence continues') . p('on a second line?') . p('a. Yes') . p('b. No, and the option') . p('continues here') . p('Answer: A')
);
check('four questions are read, nothing is a problem', count($r['questions']) === 4 && $r['problems'] === [] && $r['counts'] === ['single' => 2, 'multiple' => 1, 'text' => 1], $r);
$q = byText($r, 'What is the capital');
check('the first is single choice, with its answer, points, difficulty and feedback', $q['type'] === 'single' && $q['correct'] === [1 => true] && $q['points'] === '2' && $q['difficulty'] === '4' && $q['feedback'] === 'Paris is the capital.' && count($q['options']) === 3, $q);
check('the title and the instructions before the first question are ignored', byText($r, 'Quiz') === null && byText($r, 'Read each') === null);
$q = byText($r, 'Which are fruits');
check('two correct options make a multiple choice question', $q['type'] === 'multiple' && array_keys($q['correct']) === [0, 2] && $q['feedback'] === '', $q);
$q = byText($r, 'What is 2 + 2');
check('a question without options and with an answer is a text entry question', $q['type'] === 'text' && $q['answer'] === 'four' && $q['feedback'] === 'Basic sums.', $q);
$q = byText($r, 'The sentence continues');
check('a question and an option may run over more than one line', $q['text'] === "The sentence continues\non a second line?" && $q['options'][1]['text'] === 'No, and the option continues here', $q);

echo "\nWord's own numbering\n";
$r = convert(
    p('What colour is the sky?', ['num' => [1, 0]]) . p('Green', ['num' => [2, 0]]) . p('Blue', ['num' => [2, 0]]) . p('Red', ['num' => [2, 0]]) . p('Answer: B')
    . p('Pick the even numbers', ['num' => [1, 0]]) . p('2', ['num' => [3, 0]]) . p('3', ['num' => [3, 0]]) . p('4', ['num' => [3, 0]]) . p('Answer: A and C')
);
check('automatic numbers and letters are read as questions and options', count($r['questions']) === 2 && $r['problems'] === [] && $r['questions'][0]['type'] === 'single' && $r['questions'][1]['type'] === 'multiple' && $r['questions'][1]['options'][2]['text'] === '4', $r);

echo "\nOther ways to show the correct answer\n";
$r = convert(
    p('1. Tick question') . p('A. One') . p('B. Two ' . "\u{2713}") . p('C. Three')
    . p('2. Correct word') . p('A. One') . p('B. Two') . p('C. Three (correct)')
    . p('3. Bold question') . p('A. One') . p('B. Two', ['bold' => true]) . p('C. Three')
    . p('4. All bold') . p('A. One', ['bold' => true]) . p('B. Two', ['bold' => true]) . p('Answer: A')
    . p('5. Only the letter is bold') . p('A. One', ['boldLetterOnly' => true]) . p('B. Two')
);
$by = [];
foreach ($r['questions'] as $q) {
    $by[$q['text']] = $q;
}
check('a tick marks the correct option and is taken off its text', $by['Tick question']['correct'] === [1 => true] && $by['Tick question']['options'][1]['text'] === 'Two', $by['Tick question'] ?? null);
check('"(correct)" at the end marks it and is taken off its text', $by['Correct word']['correct'] === [2 => true] && $by['Correct word']['options'][2]['text'] === 'Three');
check('a bold option is the correct one', $by['Bold question']['correct'] === [1 => true]);
check('when every option is bold the bold is ignored (the answer line decides)', $by['All bold']['correct'] === [0 => true]);
check('a bold letter only is not bold text: no correct answer, so a problem', !isset($by['Only the letter is bold']) && count($r['problems']) === 1 && strpos($r['problems'][0]['reason'], 'No correct answer') !== false, $r['problems']);

echo "\nAn answer key at the end, and the order of the rules\n";
$r = convert(
    p('1. Key question one') . p('A. One') . p('B. Two')
    . p('2. Key question two') . p('A. One') . p('B. Two') . p('C. Three')
    . p('3. Key text question')
    . p('4. Line wins') . p('A. One', ['bold' => true]) . p('B. Two') . p('Answer: B')
    . p('Answer key')
    . p('1. B') . p('2. A, C') . p('3. Paris') . p('4. A')
);
$by = [];
foreach ($r['questions'] as $q) {
    $by[$q['text']] = $q;
}
check('the key gives the answers by question number', $r['problems'] === [] && $by['Key question one']['type'] === 'single' && $by['Key question one']['correct'] === [1 => true] && $by['Key question two']['type'] === 'multiple' && $by['Key text question']['answer'] === 'Paris', $r);
check('the answer line wins over bold and over the key', $by['Line wins']['correct'] === [1 => true]);
$r = convert(p('First', ['num' => [1, 0]]) . p('A. x') . p('B. y') . p('Second', ['num' => [1, 0]]) . p('A. x') . p('B. y') . p('Answer key') . p('B', ['num' => [4, 0]]) . p('A', ['num' => [4, 0]]));
check('an answer key written with automatic numbers is read too', count($r['questions']) === 2 && $r['questions'][0]['correct'] === [1 => true] && $r['questions'][1]['correct'] === [0 => true], $r);

echo "\nCategory\n";
$r = convert(p('Category: Safety') . p('1. S one') . p('A. a') . p('B. b') . p('Answer: A') . p('Category: Maths') . p('2. M two') . p('A. a') . p('B. b') . p('Answer: B'));
check('a Category line applies to the questions after it', $r['questions'][0]['category'] === 'Safety' && $r['questions'][1]['category'] === 'Maths', $r);

echo "\nWhat is listed and not converted\n";
$r = convert(
    p('1. No options and no answer')
    . p('2. One option') . p('A. only') . p('Answer: A')
    . p('3. Seven options') . p('A. a') . p('B. b') . p('C. c') . p('D. d') . p('E. e') . p('F. f') . p('G. g') . p('Answer: A')
    . p('4. Wrong answer letter') . p('A. a') . p('B. b') . p('Answer: Z')
    . p('5. Everything is correct') . p('A. a ' . "\u{2713}") . p('B. b ' . "\u{2713}")
    . p('6. Bad points') . p('A. a') . p('B. b') . p('Answer: A') . p('Points: 1.5')
    . p('7. Bad difficulty') . p('A. a') . p('B. b') . p('Answer: A') . p('Difficulty: 9')
    . p('8. Has a picture', ['image' => true]) . p('A. a') . p('B. b') . p('Answer: A')
    . p('9. Has an equation', ['math' => true]) . p('Answer: 5')
    . p('10. Good one') . p('A. a') . p('B. b') . p('Answer: A')
);
check('only the good question is converted', count($r['questions']) === 1 && $r['questions'][0]['text'] === 'Good one', $r['questions']);
$reasons = [];
foreach ($r['problems'] as $pr) {
    $reasons[substr($pr['question'], 0, 3)] = $pr['reason'];
}
check('every other question is listed with its number and a reason', count($r['problems']) === 9 && strpos($reasons['Q1:'], 'no options and no answer') !== false && strpos($reasons['Q2:'], 'only one option') !== false && strpos($reasons['Q3:'], 'more than 6') !== false && strpos($reasons['Q4:'], 'letters of the options') !== false && strpos($reasons['Q5:'], 'Every option') !== false && strpos($reasons['Q6:'], 'whole number') !== false && strpos($reasons['Q7:'], '1 to 5') !== false && strpos($reasons['Q8:'], 'picture') !== false && strpos($reasons['Q9:'], 'equation') !== false, $r['problems']);
check('the problem shows the start of the question', strpos($r['problems'][0]['question'], 'Q1: No options and no answer') === 0);

echo "\nTables, text boxes, tracked changes\n";
$r = convert(table('1. In a table') . p('1. Outside') . p('A. a') . p('B. b') . p('Answer: A', ['deleted' => ' DELETED']) . table('2. Another table'));
check('a table is not read and the document says so', count($r['questions']) === 1 && $r['questions'][0]['text'] === 'Outside' && strpos(implode(' ', $r['notes']), '2 tables') !== false, $r);
check('deleted text is ignored', strpos(json_encode($r), 'DELETED') === false);

echo "\nThe CSV\n";
$r = convert(
    p('Category: Safety')
    . p('1. Single, with "quotes", commas') . p('A. One') . p('B. Two') . p('C. Three') . p('Answer: B') . p('Feedback: Because.') . p('Points: 3')
    . p('2. Multiple') . p('A. One') . p('B. Two') . p('C. Three') . p('Answer: A, C') . p('Points: 2')
    . p('3. Text') . p('Answer: Paris') . p('Feedback: Capital.')
);
foreach (['single' => 1, 'multiple' => 1, 'text' => 1] as $type => $rowsWanted) {
    $csv = QuestionDocxConverter::csv($type, $r['questions']);
    $lines = [];
    $h = fopen('php://temp', 'w+');
    fwrite($h, substr($csv, 3));
    rewind($h);
    while (($row = fgetcsv($h, 0, ',', '"', '\\')) !== false) {
        $lines[] = $row;
    }
    $columns = QuestionDocxConverter::types()[$type]['columns'];
    check($type . ': the CSV starts with the mark for Excel, has the heading of the template and one row of the same width', substr($csv, 0, 3) === "\xEF\xBB\xBF" && $lines[0] === $columns && count($lines) === 1 + $rowsWanted && count($lines[1]) === count($columns), $lines);
}
$lines = [];
$h = fopen('php://temp', 'w+');
fwrite($h, substr(QuestionDocxConverter::csv('single', $r['questions']), 3));
rewind($h);
while (($row = fgetcsv($h, 0, ',', '"', '\\')) !== false) {
    $lines[] = array_combine($lines ? $lines[0] : $row, $row);
}
check('single: the correct answer first, the wrong ones after it, with category, points and feedback', $lines[1]['Correct Answer'] === 'Two' && $lines[1]['Wrong Answer 1'] === 'One' && $lines[1]['Wrong Answer 2'] === 'Three' && $lines[1]['Category (Optional)'] === 'Safety' && $lines[1]['Points'] === '3' && $lines[1]['Feedback for Correct Answer'] === 'Because.' && $lines[1]['Question'] === 'Single, with "quotes", commas', $lines[1] ?? null);
$h = fopen('php://temp', 'w+');
fwrite($h, substr(QuestionDocxConverter::csv('multiple', $r['questions']), 3));
rewind($h);
$head = fgetcsv($h, 0, ',', '"', '\\');
$row = array_combine($head, fgetcsv($h, 0, ',', '"', '\\'));
check('multiple: the numbers of the correct answers and the points for each', $row['Correct Answers'] === '1,3' && $row['Answer 2'] === 'Two' && $row['Points for Each Correct Answer'] === '2', $row);

echo "\nFiles that are not Word files, and size\n";
foreach ([['not a zip', 'This is not a valid Word'], ['zip without a document', 'This is not a valid Word']] as [$label, $expect]) {
    $path = $tmp . '/bad_' . md5($label) . '.docx';
    if ($label === 'not a zip') {
        file_put_contents($path, 'hello');
    } else {
        $zip = new ZipArchive();
        $zip->open($path, ZipArchive::CREATE);
        $zip->addFromString('other.txt', 'x');
        $zip->close();
    }
    try {
        (new QuestionDocxConverter())->convert($path);
        check($label . ' is refused', false);
    } catch (\RuntimeException $e) {
        check($label . ' is refused with a clear message', strpos($e->getMessage(), $expect) === 0, $e->getMessage());
    }
}
$big = $tmp . '/big.docx';
file_put_contents($big, str_repeat('x', QuestionDocxConverter::MAX_BYTES + 1));
try {
    (new QuestionDocxConverter())->convert($big);
    check('a file over 5 MB is refused', false);
} catch (\RuntimeException $e) {
    check('a file over 5 MB is refused', strpos($e->getMessage(), '5 MB') !== false, $e->getMessage());
}
$rules = QuestionDocxConverter::rules();
check('the rules are written for the upload page (every part has text)', count($rules) === 5 && array_sum(array_map(function ($s) { return count($s[1]); }, $rules)) >= 20);

echo $failures === 0 ? "\nAll checks passed.\n" : "\n" . $failures . " check(s) failed.\n";
exit($failures === 0 ? 0 : 1);
