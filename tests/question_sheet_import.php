<?php

/**
 * Developer test of the test-question upload (appLms/lib/lib.question_sheet_import.php) against a scratch MySQL database, with the same stand-ins for the
 * LMS database functions as the plugin tests. Files (CSV, CSV with ";" , CSV in Windows encoding, .xlsx) are made here.
 *
 *   QSI_DB_NAME=qsi_test php tests/question_sheet_import.php
 */

define('IN_TANGERINE365', true);
mb_internal_encoding('UTF-8');
mysqli_report(MYSQLI_REPORT_OFF);

$host = getenv('QSI_DB_HOST') ?: '127.0.0.1';
$user = getenv('QSI_DB_USER') ?: 'root';
$pass = getenv('QSI_DB_PASS') ?: '';
$port = (int)(getenv('QSI_DB_PORT') ?: 3306);
$name = getenv('QSI_DB_NAME') ?: 'qsi_test';
$admin = new mysqli($host, $user, $pass, '', $port);
$admin->query('DROP DATABASE IF EXISTS `' . $name . '`');
$admin->query('CREATE DATABASE `' . $name . '` CHARACTER SET utf8mb4');
$db = new mysqli($host, $user, $pass, $name, $port);
$db->set_charset('utf8mb4');

$failInsertContaining = null;
function sql_query($sql)
{
    global $db, $failInsertContaining;
    if ($failInsertContaining !== null && strpos($sql, $failInsertContaining) !== false) {
        return false;
    }
    $r = $db->query(str_replace('%lms_', 'lms_', $sql));
    if ($r === false) {
        fwrite(STDERR, 'SQL error: ' . $db->error . ' in: ' . $sql . "\n");
    }

    return $r;
}
function sql_fetch_row($r) { return $r instanceof mysqli_result ? $r->fetch_row() : null; }
function sql_escape_string($s) { global $db; return $db->real_escape_string((string)$s); }

foreach ([
    'CREATE TABLE lms_testquest (idQuest INT AUTO_INCREMENT PRIMARY KEY, idTest INT, idCategory INT DEFAULT 0, type_quest VARCHAR(255), title_quest TEXT, difficult INT DEFAULT 3, time_assigned INT DEFAULT 0, sequence INT DEFAULT 0, page INT DEFAULT 1, shuffle TINYINT DEFAULT 0)',
    'CREATE TABLE lms_testquestanswer (idAnswer INT AUTO_INCREMENT PRIMARY KEY, idQuest INT, is_correct INT DEFAULT 0, answer TEXT, comment TEXT, score_correct FLOAT(53,0) DEFAULT 0, score_incorrect FLOAT(53,0) DEFAULT 0)',
    'CREATE TABLE lms_testquestanswer_associate (idAnswer INT AUTO_INCREMENT PRIMARY KEY, idQuest INT, answer TEXT)',
    'CREATE TABLE lms_quest_category (idCategory INT AUTO_INCREMENT PRIMARY KEY, name VARCHAR(255), author INT DEFAULT 0)',
] as $ddl) {
    $db->query($ddl);
}

require_once dirname(__DIR__) . '/appLms/lib/lib.question_sheet_import.php';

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
function rows(string $sql): array
{
    global $db;
    $out = [];
    $r = $db->query($sql);
    while ($r && ($row = $r->fetch_assoc())) {
        $out[] = $row;
    }

    return $out;
}
$tmp = sys_get_temp_dir() . '/qsi_' . getmypid();
@mkdir($tmp);
function csvFile(string $name, array $table, string $delimiter = ','): string
{
    global $tmp;
    $f = fopen($tmp . '/' . $name, 'w');
    foreach ($table as $row) {
        fputcsv($f, $row, $delimiter, '"', '\\');
    }
    fclose($f);

    return $tmp . '/' . $name;
}
function xlsxFile(string $name, array $table): string
{
    global $tmp;
    $path = $tmp . '/' . $name;
    $zip = new ZipArchive();
    $zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE);
    $strings = [];
    $sheet = '';
    foreach ($table as $r => $row) {
        $sheet .= '<row r="' . ($r + 1) . '">';
        foreach ($row as $c => $v) {
            if ($v === '') {
                continue;
            }
            $col = '';
            $n = $c + 1;
            while ($n > 0) {
                $col = chr(65 + (($n - 1) % 26)) . $col;
                $n = intdiv($n - 1, 26);
            }
            if (is_numeric($v) && !preg_match('/^0\d/', (string)$v)) {
                $sheet .= '<c r="' . $col . ($r + 1) . '"><v>' . $v . '</v></c>';
            } else {
                $strings[] = $v;
                $sheet .= '<c r="' . $col . ($r + 1) . '" t="s"><v>' . (count($strings) - 1) . '</v></c>';
            }
        }
        $sheet .= '</row>';
    }
    $zip->addFromString('[Content_Types].xml', '<?xml version="1.0"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"/>');
    $zip->addFromString('xl/workbook.xml', '<?xml version="1.0"?><workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets><sheet name="Questions" sheetId="1" r:id="rId7"/></sheets></workbook>');
    $zip->addFromString('xl/_rels/workbook.xml.rels', '<?xml version="1.0"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId7" Type="x" Target="worksheets/sheet1.xml"/></Relationships>');
    $si = '';
    foreach ($strings as $s) {
        $si .= '<si><t>' . htmlspecialchars($s, ENT_XML1) . '</t></si>';
    }
    $zip->addFromString('xl/sharedStrings.xml', '<?xml version="1.0"?><sst xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">' . $si . '</sst>');
    $zip->addFromString('xl/worksheets/sheet1.xml', '<?xml version="1.0"?><worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetData>' . $sheet . '</sheetData></worksheet>');
    $zip->close();

    return $path;
}
function header_of(string $type): array
{
    return QuestionSheetImport::types()[$type]['columns'];
}
function row_of(string $type, array $byName): array
{
    $out = [];
    foreach (header_of($type) as $col) {
        $key = preg_replace('/\s*\([^)]*\)/', '', $col);
        $out[] = $byName[$key] ?? '';
    }

    return $out;
}

$import = new QuestionSheetImport();
$types = QuestionSheetImport::types();

echo "Templates\n";
check('there is a template for every type', count($types) === 8 && array_keys($types) === ['single', 'multiple', 'association', 'inline', 'text', 'extended', 'upload', 'title']);
foreach ($types as $key => $def) {
    $csv = QuestionSheetImport::template($key);
    check($key . ': the template starts with the mark for Excel and has the header and one example row', substr($csv, 0, 3) === "\xEF\xBB\xBF" && substr_count(rtrim($csv), "\n") === 1 && stripos($csv, 'example:') !== false);
    file_put_contents($tmp . '/tpl_' . $key . '.csv', $csv);
    $r = $import->import($tmp . '/tpl_' . $key . '.csv', 'csv', $key, 1);
    check($key . ': the template as it is adds nothing and skips only its example', ($r['added'] ?? -1) === 0 && ($r['examples'] ?? 0) === 1 && ($r['failed'] ?? []) === [], $r);
}
$r = $import->import(csvFile('half.csv', [header_of('single'), row_of('single', ['Question' => 'Half', 'Correct Answer' => 'a', 'Wrong Answer 1' => 'b', 'Points' => '1,5']), row_of('single', ['Question' => 'Whole', 'Correct Answer' => 'a', 'Wrong Answer 1' => 'b', 'Points' => '2.0'])]), 'csv', 'single', 77, true);
check('half points are refused (the LMS keeps whole points), 2.0 is read as 2', $r['added'] === 1 && count($r['failed']) === 1 && stripos($r['failed'][0]['reason'], 'whole number') !== false, $r);
$db->query('DELETE FROM lms_testquestanswer');
$db->query('DELETE FROM lms_testquest');
check('no question was written by the templates', rows('SELECT COUNT(*) c FROM lms_testquest')[0]['c'] === '0');
check('an unknown template gives nothing', QuestionSheetImport::template('nope') === '');

echo "\nSingle choice\n";
$f = csvFile('single.csv', [
    header_of('single'),
    row_of('single', ['Category' => 'Safety', 'Question' => 'What is 1 + 1?', 'Correct Answer' => '2', 'Wrong Answer 1' => '3', 'Wrong Answer 2' => '4', 'Shuffle Answers' => 'Y', 'Points' => '2', 'Feedback for Correct Answer' => 'Right', 'Feedback for Wrong Answers' => 'No']),
    row_of('single', ['Question' => 'Is "quote" & <b>safe</b>?', 'Correct Answer' => "It's fine", 'Wrong Answer 1' => 'No']),
    row_of('single', ['Question' => 'No wrong answers', 'Correct Answer' => 'x']),
    row_of('single', ['Question' => '', 'Correct Answer' => 'x', 'Wrong Answer 1' => 'y']),
    ['', '', '', '', '', '', '', '', '', '', '', '', ''],
    row_of('single', ['Question' => 'Bad points', 'Correct Answer' => 'x', 'Wrong Answer 1' => 'y', 'Points' => 'abc']),
]);
$r = $import->import($f, 'csv', 'single', 5, true);
check('two rows are added, three refused with their row number and reason', $r['added'] === 2 && count($r['failed']) === 3 && $r['failed'][0]['row'] === 4 && $r['failed'][1]['row'] === 5 && $r['failed'][2]['row'] === 7, $r);
$q = rows("SELECT * FROM lms_testquest WHERE idTest = 5 ORDER BY idQuest");
check('the questions are single choice questions of test 5, in order, shuffled as asked', count($q) === 2 && $q[0]['type_quest'] === 'choice' && $q[0]['shuffle'] === '1' && $q[1]['shuffle'] === '0' && (int)$q[1]['sequence'] === (int)$q[0]['sequence'] + 1 && $q[0]['page'] === '1', $q);
$a = rows('SELECT * FROM lms_testquestanswer WHERE idQuest = ' . $q[0]['idQuest'] . ' ORDER BY idAnswer');
check('one correct answer with the points and its feedback, the wrong ones without points', count($a) === 3 && $a[0]['is_correct'] === '1' && (float)$a[0]['score_correct'] === 2.0 && $a[0]['comment'] === 'Right' && $a[1]['is_correct'] === '0' && (float)$a[1]['score_correct'] === 0.0 && $a[1]['comment'] === 'No', $a);
check('the category is created once and used', rows("SELECT COUNT(*) c FROM lms_quest_category WHERE name = 'Safety'")[0]['c'] === '1' && (int)$q[0]['idCategory'] > 0 && $q[1]['idCategory'] === '0');
check('text is stored safe, quotation marks as they are', $q[1]['title_quest'] === 'Is "quote" &amp; &lt;b&gt;safe&lt;/b&gt;?' && rows('SELECT answer FROM lms_testquestanswer WHERE idQuest = ' . $q[1]['idQuest'] . ' ORDER BY idAnswer')[0]['answer'] === "It's fine", $q[1]['title_quest']);

echo "\nThe old single-choice CSV template still works\n";
$f = csvFile('old.csv', [['Category (Optional)', 'Question', 'Correct Answer', 'Wrong Answer 1', 'Wrong Answer 2', 'Wrong Answer 3', 'Wrong Answer 4', 'Shuffle Answers (Y/N)'], ['Safety', 'Old format?', 'Yes', 'No', 'Maybe', '', '', 'N']]);
$r = $import->import($f, 'csv', 'single', 5, true);
check('it is added', $r['added'] === 1 && $r['failed'] === [], $r);
check('and the category "Safety" is reused, not created again', rows("SELECT COUNT(*) c FROM lms_quest_category WHERE name = 'Safety'")[0]['c'] === '1');

echo "\nMultiple choice\n";
$f = csvFile('multi.csv', [
    header_of('multiple'),
    row_of('multiple', ['Question' => 'Fruits?', 'Answer 1' => 'Apple', 'Answer 2' => 'Carrot', 'Answer 3' => 'Banana', 'Correct Answers' => '1, 3', 'Points for Each Correct Answer' => '3', 'Penalty for Each Wrong Answer' => '1']),
    row_of('multiple', ['Question' => 'Bad key', 'Answer 1' => 'a', 'Answer 2' => 'b', 'Correct Answers' => '3']),
    row_of('multiple', ['Question' => 'No key', 'Answer 1' => 'a', 'Answer 2' => 'b', 'Correct Answers' => '']),
    row_of('multiple', ['Question' => 'One answer', 'Answer 1' => 'a', 'Correct Answers' => '1']),
]);
$r = $import->import($f, 'csv', 'multiple', 5, true);
check('one added, three refused', $r['added'] === 1 && count($r['failed']) === 3, $r);
$q = rows("SELECT * FROM lms_testquest WHERE type_quest = 'choice_multiple'");
$a = rows('SELECT * FROM lms_testquestanswer WHERE idQuest = ' . $q[0]['idQuest'] . ' ORDER BY idAnswer');
check('answers 1 and 3 are correct with 3 points, the wrong one costs 1', count($a) === 3 && $a[0]['is_correct'] === '1' && (float)$a[0]['score_correct'] === 3.0 && $a[1]['is_correct'] === '0' && (float)$a[1]['score_incorrect'] === 1.0 && $a[2]['is_correct'] === '1', $a);

echo "\nAssociation\n";
$f = csvFile('assoc.csv', [
    header_of('association'),
    row_of('association', ['Question' => 'Match', 'Left 1' => 'France', 'Right 1' => 'Paris', 'Left 2' => 'Spain', 'Right 2' => 'Madrid', 'Left 3' => 'Italy', 'Right 3' => 'Rome']),
    row_of('association', ['Question' => 'Half pair', 'Left 1' => 'a', 'Right 1' => 'b', 'Left 2' => 'c']),
    row_of('association', ['Question' => 'One pair', 'Left 1' => 'a', 'Right 1' => 'b']),
]);
$r = $import->import($f, 'csv', 'association', 5, true);
check('one added, two refused', $r['added'] === 1 && count($r['failed']) === 2, $r);
$q = rows("SELECT * FROM lms_testquest WHERE type_quest = 'associate'");
$left = rows('SELECT * FROM lms_testquestanswer WHERE idQuest = ' . $q[0]['idQuest'] . ' ORDER BY idAnswer');
$right = [];
foreach (rows('SELECT * FROM lms_testquestanswer_associate WHERE idQuest = ' . $q[0]['idQuest']) as $x) {
    $right[$x['idAnswer']] = $x['answer'];
}
check('every left item points to the right item of its own pair', count($left) === 3 && $right[$left[0]['is_correct']] === 'Paris' && $right[$left[1]['is_correct']] === 'Madrid' && $right[$left[2]['is_correct']] === 'Rome' && $left[0]['answer'] === 'France', [$left, $right]);

echo "\nInline choice\n";
$f = csvFile('inline.csv', [
    header_of('inline'),
    row_of('inline', ['Question' => 'The sun rises in the [answer].', 'Correct Answer' => 'East', 'Wrong Answer 1' => 'West']),
    row_of('inline', ['Question' => 'No gap here.', 'Correct Answer' => 'East', 'Wrong Answer 1' => 'West']),
    row_of('inline', ['Question' => 'Two [answer] gaps [answer].', 'Correct Answer' => 'East', 'Wrong Answer 1' => 'West']),
]);
$r = $import->import($f, 'csv', 'inline', 5, true);
check('only the question with exactly one [answer] is added', $r['added'] === 1 && count($r['failed']) === 2 && $r['failed'][0]['row'] === 3, $r);
check('stored as inline_choice with the gap marker kept', count(rows("SELECT * FROM lms_testquest WHERE type_quest = 'inline_choice' AND title_quest LIKE '%[answer]%'")) === 1);

echo "\nText entry, extended text, upload, title\n";
$f = csvFile('text.csv', [header_of('text'), row_of('text', ['Question' => 'Two plus two in words?', 'Correct Answer' => 'FOUR', 'Points' => '3'])]);
$r = $import->import($f, 'csv', 'text', 5, true);
$a = rows("SELECT a.* FROM lms_testquestanswer a JOIN lms_testquest q ON q.idQuest = a.idQuest WHERE q.type_quest = 'text_entry'");
check('text entry: the answer is kept in lower case with its points', $r['added'] === 1 && count($a) === 1 && $a[0]['answer'] === 'four' && (float)$a[0]['score_correct'] === 3.0 && $a[0]['is_correct'] === '1', $a);
check('text entry: [answer] is put at the end when the file has none, so the learner gets a box to type in', count(rows("SELECT * FROM lms_testquest WHERE type_quest = 'text_entry' AND title_quest = 'Two plus two in words? [answer]'")) === 1);
$f = csvFile('text2.csv', [header_of('text'), row_of('text', ['Question' => 'A [answer] and another [answer]', 'Correct Answer' => 'x'])]);
$r = $import->import($f, 'csv', 'text', 5, true);
check('text entry: two [answer] in one question are refused', $r['added'] === 0 && count($r['failed']) === 1, $r);
foreach (['extended' => 'extended_text', 'upload' => 'upload'] as $key => $quest) {
    $f = csvFile($key . '.csv', [header_of($key), row_of($key, ['Question' => 'Do it', 'Points' => '5'])]);
    $r = $import->import($f, 'csv', $key, 5, true);
    $a = rows("SELECT a.* FROM lms_testquestanswer a JOIN lms_testquest q ON q.idQuest = a.idQuest WHERE q.type_quest = '" . $quest . "'");
    check($key . ': one answer row with the points', $r['added'] === 1 && count($a) === 1 && (float)$a[0]['score_correct'] === 5.0 && $a[0]['is_correct'] === '1', $a);
}
$f = csvFile('title.csv', [header_of('title'), ['Part 1'], ['']]);
$r = $import->import($f, 'csv', 'title', 5, true);
$t = rows("SELECT * FROM lms_testquest WHERE type_quest = 'title'");
check('title: a heading with no answers', $r['added'] === 1 && count($t) === 1 && $t[0]['title_quest'] === 'Part 1' && rows('SELECT COUNT(*) c FROM lms_testquestanswer WHERE idQuest = ' . $t[0]['idQuest'])[0]['c'] === '0');

echo "\nPlace in the test\n";
$db->query("INSERT INTO lms_testquest (idTest, type_quest, title_quest, sequence, page) VALUES (9, 'choice', 'first', 1, 1), (9, 'break_page', '', 2, 1)");
$f = csvFile('p.csv', [header_of('extended'), row_of('extended', ['Question' => 'After the page break'])]);
$import->import($f, 'csv', 'extended', 9, true);
$p = rows("SELECT sequence, page FROM lms_testquest WHERE idTest = 9 AND title_quest = 'After the page break'");
check('after a page break the question goes on the next page, with the next number', $p[0]['sequence'] === '3' && $p[0]['page'] === '2', $p);
$import->import(csvFile('p2.csv', [header_of('extended'), row_of('extended', ['Question' => 'Same page'])]), 'csv', 'extended', 9, true);
$p = rows("SELECT sequence, page FROM lms_testquest WHERE idTest = 9 AND title_quest = 'Same page'");
check('the next one stays on that page', $p[0]['sequence'] === '4' && $p[0]['page'] === '2', $p);
$import->import(csvFile('c1.csv', [header_of('extended'), row_of('extended', ['Category' => 'Brand new', 'Question' => 'No new categories'])]), 'csv', 'extended', 9, false);
check('with "autocreate categories" off an unknown category is not created', rows("SELECT COUNT(*) c FROM lms_quest_category WHERE name = 'Brand new'")[0]['c'] === '0');

echo "\nExcel and other CSV flavours\n";
$table = [header_of('single'), row_of('single', ['Category' => 'Excel', 'Question' => 'From xlsx? Café', 'Correct Answer' => 'Yes', 'Wrong Answer 1' => 'No', 'Points' => '2'])];
$r = $import->import(xlsxFile('q.xlsx', $table), 'xlsx', 'single', 6, true);
$q = rows('SELECT * FROM lms_testquest WHERE idTest = 6');
$a = rows('SELECT * FROM lms_testquestanswer WHERE idQuest = ' . ($q[0]['idQuest'] ?? 0) . ' ORDER BY idAnswer');
check('an .xlsx file is read directly (text, numbers, letters with accents)', $r['added'] === 1 && $q[0]['title_quest'] === 'From xlsx? Café' && (float)$a[0]['score_correct'] === 2.0, [$r, $q]);
$r = $import->import(csvFile('semi.csv', $table, ';'), 'csv', 'single', 7, true);
check('a CSV with ; between the cells (Excel in some countries) is read', $r['added'] === 1, $r);
$win = "Question,Correct Answer,Wrong Answer 1\r\n" . mb_convert_encoding('Café?,Oui,Non', 'Windows-1252', 'UTF-8') . "\r\n";
file_put_contents($tmp . '/win.csv', $win);
$r = $import->import($tmp . '/win.csv', 'csv', 'single', 8, true);
check('a CSV in the Windows encoding is read, the order of the columns does not matter', $r['added'] === 1 && rows('SELECT title_quest FROM lms_testquest WHERE idTest = 8')[0]['title_quest'] === 'Café?', $r);

echo "\nRefusals\n";
$r = $import->import(csvFile('wrong.csv', [['Question', 'Something'], ['x', 'y']]), 'csv', 'single', 5, true);
check('a file of another template is refused with the missing column named', isset($r['error']) && stripos($r['error'], 'Correct Answer') !== false, $r);
check('an empty file is refused', isset($import->import(csvFile('empty.csv', []), 'csv', 'single', 5, true)['error']));
check('an unknown type is refused', isset($import->import($f, 'csv', 'nope', 5, true)['error']));
check('a broken .xlsx is refused', isset($import->import($tmp . '/win.csv', 'xlsx', 'single', 5, true)['error']));
$many = [header_of('title')];
for ($i = 0; $i < 501; ++$i) {
    $many[] = ['T' . $i];
}
$before = rows('SELECT COUNT(*) c FROM lms_testquest')[0]['c'];
$r = $import->import(csvFile('many.csv', $many), 'csv', 'title', 5, true);
check('more than 500 rows are refused and nothing is written', isset($r['error']) && rows('SELECT COUNT(*) c FROM lms_testquest')[0]['c'] === $before, $r);

echo "\nNo question without its answers\n";
$failInsertContaining = 'BOOM';
$before = rows('SELECT COUNT(*) c FROM lms_testquest')[0]['c'];
$r = $import->import(csvFile('boom.csv', [header_of('single'), row_of('single', ['Question' => 'Will break', 'Correct Answer' => 'BOOM', 'Wrong Answer 1' => 'x']), row_of('single', ['Question' => 'Fine', 'Correct Answer' => 'ok', 'Wrong Answer 1' => 'x'])]), 'csv', 'single', 5, true);
$failInsertContaining = null;
check('the row that cannot be saved is reported and removed whole, the next row is still added', $r['added'] === 1 && count($r['failed']) === 1 && $r['failed'][0]['row'] === 2 && rows('SELECT COUNT(*) c FROM lms_testquest')[0]['c'] === (string)($before + 1) && rows('SELECT COUNT(*) c FROM lms_testquestanswer a LEFT JOIN lms_testquest q ON q.idQuest = a.idQuest WHERE q.idQuest IS NULL')[0]['c'] === '0', $r);

echo $failures === 0 ? "\nAll checks passed.\n" : "\n" . $failures . " check(s) failed.\n";
$admin->query('DROP DATABASE IF EXISTS `' . $name . '`');
exit($failures === 0 ? 0 : 1);
