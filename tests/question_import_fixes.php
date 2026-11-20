<?php

/**
 * Developer test of the repairs in the older question import (GIFT and the single-choice CSV): the category name is data and not SQL, a question with several
 * correct answers keeps its answers, an extended text question gets its score row, a numerical answer must be a number, the CSV reader keeps apostrophes and
 * characters GIFT reads as its own and copes with short and empty rows. A scratch MySQL database and stand-ins for the LMS are used.
 *
 *   QIF_DB_NAME=qif_test php tests/question_import_fixes.php
 */

namespace Tangerine365\db {
    class DbConn
    {
        public static function getInstance()
        {
            return new self();
        }

        public function num_rows($r)
        {
            return $r instanceof \mysqli_result ? $r->num_rows : 0;
        }

        public function fetch_row($r)
        {
            return $r instanceof \mysqli_result ? $r->fetch_row() : null;
        }
    }
}

namespace Tangerine365\lib {
    class Tangerine365
    {
        public static function inc($path)
        {
            return $path;
        }
    }

    class Tangerine365User
    {
        public static function getCurrentUser()
        {
            return new class() {
                public function getIdSt()
                {
                    return 3;
                }
            };
        }
    }
}

namespace {
    define('IN_TANGERINE365', true);
    mb_internal_encoding('UTF-8');
    mysqli_report(MYSQLI_REPORT_OFF);

    $root = dirname(__DIR__);
    define('_lms_', $root . '/appLms');
    $fake = sys_get_temp_dir() . '/qif_adm_' . getmypid();
    @mkdir($fake . '/lib', 0777, true);
    file_put_contents($fake . '/lib/lib.customfield.php', '<?php class CustomFieldList { function setFieldArea($a) {} function playFieldsFlat() { return []; } }');
    define('_adm_', $fake);
    $GLOBALS['prefix_lms'] = 'lms';

    $admin = new mysqli(getenv('QIF_DB_HOST') ?: '127.0.0.1', getenv('QIF_DB_USER') ?: 'root', getenv('QIF_DB_PASS') ?: '', '', (int)(getenv('QIF_DB_PORT') ?: 3306));
    $name = getenv('QIF_DB_NAME') ?: 'qif_test';
    $admin->query('DROP DATABASE IF EXISTS `' . $name . '`');
    $admin->query('CREATE DATABASE `' . $name . '` CHARACTER SET utf8mb4');
    $db = new mysqli(getenv('QIF_DB_HOST') ?: '127.0.0.1', getenv('QIF_DB_USER') ?: 'root', getenv('QIF_DB_PASS') ?: '', $name, (int)(getenv('QIF_DB_PORT') ?: 3306));
    $db->set_charset('utf8mb4');
    foreach ([
        'CREATE TABLE lms_testquest (idQuest INT AUTO_INCREMENT PRIMARY KEY, idTest INT, idCategory INT DEFAULT 0, type_quest VARCHAR(255), title_quest TEXT, difficult INT DEFAULT 3, time_assigned INT DEFAULT 0, sequence INT DEFAULT 0, page INT DEFAULT 1, shuffle TINYINT DEFAULT 0)',
        'CREATE TABLE lms_testquestanswer (idAnswer INT AUTO_INCREMENT PRIMARY KEY, idQuest INT, is_correct INT DEFAULT 0, answer TEXT, comment TEXT, score_correct DOUBLE DEFAULT 0, score_incorrect DOUBLE DEFAULT 0)',
        'CREATE TABLE lms_quest_category (idCategory INT AUTO_INCREMENT PRIMARY KEY, name VARCHAR(255), author INT DEFAULT 0)',
    ] as $ddl) {
        $db->query($ddl);
    }

    if (!class_exists('Validator')) {
        class Validator
        {
            public static function allowMarkup($field)
            {
            }
        }
    }

    function sql_query($sql)
    {
        global $db;
        $r = $db->query(str_replace('%lms_', 'lms_', $sql));
        if ($r === false) {
            fwrite(STDERR, 'SQL error: ' . $db->error . ' in: ' . $sql . "\n");
        }

        return $r;
    }
    function sql_fetch_row($r) { return $r instanceof mysqli_result ? $r->fetch_row() : null; }
    function sql_num_rows($r) { return $r instanceof mysqli_result ? $r->num_rows : 0; }
    function sql_insert_id() { global $db; return $db->insert_id; }
    function sql_escape_string($s) { global $db; return $db->real_escape_string((string)$s); }
    function sql_encodeStringForDB($v) { global $db; return "'" . $db->real_escape_string(stripslashes((string)$v)) . "'"; }

    require_once $root . '/appLms/modules/question/format.gift.php';
    require_once $root . '/appLms/modules/question/format.csv.php';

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
    function gift(array $lines, bool $create = true): array
    {
        return (new qformat_gift())->readquestions($lines, $create);
    }
    /** imports a question the way QuestBankMan does: the class of its type writes it */
    function write($q): int
    {
        $class = ['choice' => 'Choice_Question', 'choice_multiple' => 'ChoiceMultiple_Question', 'extended_text' => 'ExtendedText_Question', 'title' => 'Title_Question', 'numerical' => 'Numerical_Question', 'associate' => 'Associate_Question'][$q->qtype];

        return (int)(new $class(0))->importFromRaw($q, 1);
    }

    echo "The category name is data, not SQL\n";
    $q = gift(['$CATEGORY:Bob\'s "stuff"', '::Q1::Pick one {=a ~b}']);
    check('a category with quotation marks is created with exactly that name', count($q) === 1 && rows("SELECT name FROM lms_quest_category")[0]['name'] === 'Bob\'s "stuff"', rows('SELECT name FROM lms_quest_category'));
    gift(["\$CATEGORY:x' OR '1'='1", '::Q2::Pick one {=a ~b}']);
    $names = array_column(rows('SELECT name FROM lms_quest_category ORDER BY idCategory'), 'name');
    check('a category written like an SQL attack is only a name', $names === ['Bob\'s "stuff"', "x' OR '1'='1"], $names);
    $again = gift(['$CATEGORY:Bob\'s "stuff"', '::Q3::Pick one {=a ~b}']);
    check('an existing category is found again, not created twice', count(rows('SELECT * FROM lms_quest_category')) === 2 && (int)$again[0]->id_category === (int)rows('SELECT idCategory FROM lms_quest_category')[0]['idCategory']);

    echo "\nA question with several correct answers keeps its answers\n";
    $q = gift(['::Fruits::Which are fruits? {~%50%Apple ~%50%Banana ~Carrot ~Potato}'])[0];
    check('it is read as a multiple choice question with four answers', $q->qtype === 'choice_multiple' && count($q->answers) === 4);
    $id = write($q);
    $a = rows('SELECT * FROM lms_testquestanswer WHERE idQuest = ' . $id . ' ORDER BY idAnswer');
    check('four answers are written, the two fruits correct', $id > 0 && count($a) === 4 && $a[0]['is_correct'] === '1' && $a[1]['is_correct'] === '1' && $a[2]['is_correct'] === '0' && $a[0]['answer'] === 'Apple', $a);
    check('and no row of junk', rows('SELECT COUNT(*) c FROM lms_testquestanswer')[0]['c'] === '4');

    echo "\nExtended text and title\n";
    $q = gift(['::Essay::Describe your day. {}'])[0];
    $id = write($q);
    $a = rows('SELECT * FROM lms_testquestanswer WHERE idQuest = ' . $id);
    check('an extended text question gets one score row', $q->qtype === 'extended_text' && count($a) === 1 && $a[0]['is_correct'] === '1' && (float)$a[0]['score_correct'] === 1.0, $a);
    $q = gift(['::Heading::Part one of the test'])[0];
    $id = write($q);
    check('a title has no answer row', $q->qtype === 'title' && $id > 0 && rows('SELECT COUNT(*) c FROM lms_testquestanswer WHERE idQuest = ' . $id)[0]['c'] === '0');

    echo "\nNumerical answers\n";
    check('a number is accepted', count(gift(['::N1::How many? {#5:1}'])) === 1);
    check('text where a number belongs is refused, not turned into "*"', gift(['::N2::How many? {#five}']) === []);

    echo "\nThe single-choice CSV\n";
    $file = sys_get_temp_dir() . '/qif_' . getmypid() . '.csv';
    $csv = fopen($file, 'w');
    foreach ([
        ['Category (Optional)', 'Question', 'Correct Answer', 'Wrong Answer 1', 'Wrong Answer 2', 'Wrong Answer 3', 'Wrong Answer 4', 'Shuffle Answers (Y/N)'],
        ['Maths', 'What is 2+2=?', '4', '0', "five", '', '', 'N'],
        ['', "Whose books are these? The students'", "The students'", "The teachers'", '', '', '', 'N'],
        ['', 'Short row', 'yes', 'no'],
        [],
        ['', '', '', '', '', '', '', 'Y'],
        ['', 'Time: 10:30 {now} #1 ~ ok?', 'a:b', 'c~d', 'e#f', '', '', 'N'],
    ] as $row) {
        $row === [] ? fwrite($csv, "\n") : fputcsv($csv, $row, ',', '"', '\\');
    }
    fclose($csv);
    $lines = (new qformat_csv($file))->readQuestions();
    check('empty and question-less rows are skipped, a short row is read', is_array($lines) && !isset($lines['error']) && substr_count(implode('', $lines), '{' . chr(10)) === 4, $lines);
    $questions = gift(array_map('rtrim', $lines));
    check('four questions come out of the GIFT reader', count($questions) === 4);
    $by = [];
    foreach ($questions as $x) {
        $by[stripslashes($x->quest_text)] = $x;
    }
    check('"=" in a text does not break the question', isset($by['What is 2+2=?']) && count($by['What is 2+2=?']->answers) === 3, array_keys($by));
    check('"0" is an answer', stripslashes($by['What is 2+2=?']->answers[1]->text) === '0');
    $apos = array_values(array_filter($questions, function ($x) { return strpos(stripslashes($x->quest_text), 'Whose') === 0; }))[0];
    check('an apostrophe at the end of a text is kept', substr(stripslashes($apos->quest_text), -9) === "students'" && stripslashes($apos->answers[0]->text) === "The students'" && stripslashes($apos->answers[1]->text) === "The teachers'", [$apos->quest_text, $apos->answers]);
    $special = array_values(array_filter($questions, function ($x) { return strpos(stripslashes($x->quest_text), 'Time') === 0; }))[0];
    check('{ } # ~ : in a text and in answers are kept as written', stripslashes($special->quest_text) === 'Time: 10:30 {now} #1 ~ ok?' && stripslashes($special->answers[0]->text) === 'a:b' && stripslashes($special->answers[1]->text) === 'c~d' && stripslashes($special->answers[2]->text) === 'e#f', [$special->quest_text, $special->answers]);
    check('the category of the first row is created', rows("SELECT COUNT(*) c FROM lms_quest_category WHERE name = 'Maths'")[0]['c'] === '1');
    @unlink($file);

    echo $failures === 0 ? "\nAll checks passed.\n" : "\n" . $failures . " check(s) failed.\n";
    $admin->query('DROP DATABASE IF EXISTS `' . $name . '`');
    exit($failures === 0 ? 0 : 1);
}
