<?php
// Course Creator: the questions of a draft into a NEW test, on real databases, with the LMS's own question and learning object code.
// What is checked: what is written (test, questions, answers, the object in the course), that it is as the LMS would write it (and sets no option),
// that an existing test is not touched, that a failure leaves nothing behind, that two clicks make one test, and the real controller over HTTP.
// INVENTED data only. Usage (DB_* set): php run_course_creator_test.php
require __DIR__ . '/harness.php';

use Plugin\CourseCreator\Draft\DraftRepository;
use Plugin\CourseCreator\Service\CourseCreatorService;

$mssql = Seed::mssql();
// what the LMS's installation holds and the entity-built tables of this rig do not
if (!Seed::columns('learning_quest_type')) {
    Seed::exec($mssql ? 'CREATE TABLE learning_quest_type (type_quest NVARCHAR(255) NOT NULL PRIMARY KEY, type_file NVARCHAR(255) NOT NULL, type_class NVARCHAR(255) NOT NULL, sequence INT NOT NULL DEFAULT 0)'
        : 'CREATE TABLE learning_quest_type (type_quest VARCHAR(255) NOT NULL PRIMARY KEY, type_file VARCHAR(255) NOT NULL, type_class VARCHAR(255) NOT NULL, sequence INT NOT NULL DEFAULT 0)');
}
Seed::exec('DELETE FROM learning_quest_type');
Seed::exec("INSERT INTO learning_quest_type (type_quest, type_file, type_class, sequence) VALUES ('choice', 'class.choice.php', 'Choice_Question', 1)");
Seed::exec("DELETE FROM learning_lo_types WHERE objectType = 'test'");
Seed::exec("INSERT INTO learning_lo_types (objectType, className, fileName, classNameTrack, fileNameTrack) VALUES ('test', 'Learning_Test', 'learning.test.php', 'Track_Test', 'track.test.php')");
// the LMS's object code writes NULL into publish_for when no publishing rule is set
Seed::exec($mssql ? 'ALTER TABLE learning_organization ALTER COLUMN publish_for INT NULL' : 'ALTER TABLE learning_organization MODIFY publish_for INT NULL');

// a trigger left by a run that stopped half way would block the setup below
Seed::exec($mssql ? "IF OBJECT_ID('cc_test_fail', 'TR') IS NOT NULL DROP TRIGGER cc_test_fail" : 'DROP TRIGGER IF EXISTS cc_test_fail');
// the tables of this rig are built from the entities, which give a column no default when the real tables have one; the LMS's own "new test" statement
// names only four columns and relies on them. MSSQL is strict about that, so the missing defaults are put in, for these tables only.
if ($mssql) {
    // the LMS writes these texts as N'...' (unicode); the rig built the columns as varchar, which cannot hold Chinese
    foreach ([['learning_testquest', 'title_quest'], ['learning_testquestanswer', 'answer'], ['learning_testquestanswer', 'comment']] as [$table, $column]) {
        Seed::exec("IF OBJECT_ID('df_{$table}_$column') IS NOT NULL ALTER TABLE $table DROP CONSTRAINT df_{$table}_$column");
        Seed::exec("ALTER TABLE $table ALTER COLUMN $column NVARCHAR(MAX) NULL");
    }
    foreach (['learning_test', 'learning_testquest', 'learning_testquestanswer'] as $table) {
        foreach (Seed::columns($table) as $name => $c) {
            if (strtoupper($c['nullable']) === 'NO' && $c['d'] === null && (int)$c['ident'] !== 1) {
                $numeric = in_array($c['t'], ['int', 'bigint', 'smallint', 'tinyint', 'bit', 'decimal', 'numeric', 'float', 'double', 'real'], true);
                $date = in_array($c['t'], ['datetime', 'datetime2', 'date', 'smalldatetime'], true);
                Seed::exec("ALTER TABLE $table ADD CONSTRAINT df_{$table}_$name DEFAULT " . ($numeric ? '0' : ($date ? "'2000-01-01'" : "''")) . " FOR [$name]");
            }
        }
    }
}
wipe();
foreach (['learning_testquestanswer', 'learning_testquest', 'learning_test', 'coursecreator_drafts', 'aicore_usage', 'aicore_rate_limits'] as $t) { Seed::exec("DELETE FROM $t"); }
Seed::exec("DELETE FROM learning_organization");
$W = world('m', null);
$god = $W['god'];
set_tenant(null);
set_user($god, ADMIN_GROUP_GODADMIN);
$course = $W['c1'];
$other = $W['c2'];

// ---- a test that already exists in the course, and one in another course: they must stay exactly as they are
$existing = Seed::insert('learning_test', ['author' => $god, 'title' => 'Existing test', 'description' => 'Made by hand', 'obj_type' => 'test']);
$existingQ = [];
foreach (['Old question one', 'Old question two'] as $i => $text) {
    $q = Seed::insert('learning_testquest', ['idTest' => $existing, 'idCategory' => 0, 'type_quest' => 'choice', 'title_quest' => $text, 'difficult' => 3, 'time_assigned' => 0, 'sequence' => $i + 1, 'page' => 1]);
    $existingQ[] = $q;
    Seed::insert('learning_testquestanswer', ['idQuest' => $q, 'is_correct' => 1, 'answer' => 'Yes', 'comment' => '', 'score_correct' => 1, 'score_incorrect' => 0]);
}
Seed::insert('learning_organization', ['idParent' => 0, 'path' => '/root/00000001', 'lev' => 1, 'title' => 'Existing test', 'objectType' => 'test', 'idResource' => $existing, 'idCourse' => $course, 'visible' => 1, 'publish_for' => 0, 'ignoreScore' => 1]);
$fingerprint = function () use ($existing) {
    $parts = [Seed::all("SELECT * FROM learning_test WHERE idTest = $existing"), Seed::all("SELECT * FROM learning_testquest WHERE idTest = $existing ORDER BY idQuest"),
        Seed::all('SELECT a.* FROM learning_testquestanswer a JOIN learning_testquest q ON q.idQuest = a.idQuest WHERE q.idTest = ' . $existing . ' ORDER BY a.idAnswer'),
        Seed::all("SELECT * FROM learning_organization WHERE objectType = 'test' AND idResource = $existing")];

    return md5(json_encode($parts));
};
$before = $fingerprint();
$count = function (string $sql): int { return (int)array_values(Seed::all($sql)[0])[0]; };
$totals = function () use ($count) { return [$count('SELECT COUNT(*) FROM learning_test'), $count('SELECT COUNT(*) FROM learning_testquest'), $count('SELECT COUNT(*) FROM learning_testquestanswer'), $count("SELECT COUNT(*) FROM learning_organization WHERE objectType = 'test'")]; };

$specials = ['Is 1 < 2 & "x" true?', "It's a \\ backslash and a 'quote'", '<script>alert(1)</script> and R&D', "Robert'); DROP TABLE learning_test;--", 'Café — naïve 中文'];
$questions = [];
foreach ($specials as $i => $text) {
    $questions[] = ['question' => $text, 'options' => ['Yes', 'No ' . $specials[($i + 1) % 5], 'Maybe', 'Never'], 'answer' => $i % 4, 'explanation' => 'Because ' . $text];
}
$repo = new DraftRepository();
$draftId = $repo->save($course, 'questions', $god, ['questions' => $questions, 'level' => 'medium'], ['pasted' => false, 'lessons' => []]);
$service = new CourseCreatorService();
$A = 'course creator test';
$totalsBefore = $totals();
@unlink(sys_get_temp_dir() . '/cc_audit.log');
putenv('EVENT_LOG=' . sys_get_temp_dir() . '/cc_audit.log');

$made = null;
check($A, 'the chosen questions are put in a new test, in the order of the draft', function () use ($service, $draftId, &$made, $totals, $totalsBefore, $god) {
    $made = $service->addToTest($god, $draftId, 'Safety test', [0, 1, 2, 3, 4]);
    $t = $totals();

    return $made['questions'] === 5 && $made['test_id'] > 0 && $t === [$totalsBefore[0] + 1, $totalsBefore[1] + 5, $totalsBefore[2] + 20, $totalsBefore[3] + 1] ? true : json_encode([$made, $t, $totalsBefore]);
});
check($A, 'the test row is what the LMS writes for a new test (title, description, type) and every option is left at its default; only the points of the test (one for each right answer) are set', function () use (&$made, $god) {
    // a control test made the way the LMS's "new test" form saves it
    $control = Seed::insert('learning_test', ['author' => $god, 'title' => 'Control', 'description' => '', 'obj_type' => 'test']);
    $row = Seed::all('SELECT * FROM learning_test WHERE idTest = ' . $made['test_id'])[0];
    $ctl = Seed::all('SELECT * FROM learning_test WHERE idTest = ' . $control)[0];
    // the time the row was made is the one thing that differs
    unset($row['idTest'], $row['title'], $ctl['idTest'], $ctl['title'], $row['created_at'], $row['updated_at'], $ctl['created_at'], $ctl['updated_at']);
    Seed::exec('DELETE FROM learning_test WHERE idTest = ' . $control);
    // the points of the test: one for each right answer, and every question made here has one
    $points = (int)$row['score_max'];
    unset($row['score_max'], $ctl['score_max']);

    return $row === $ctl && $points === (int)$made['questions'] ? true : json_encode(array_diff_assoc($row, $ctl) + ['points' => $points]);
});
check($A, 'the test has the given title, the author, and the standard type', function () use (&$made, $god) {
    $row = Seed::all('SELECT title, author, obj_type, description FROM learning_test WHERE idTest = ' . $made['test_id'])[0];

    return $row['title'] === 'Safety test' && (int)$row['author'] === $god && $row['obj_type'] === 'test' && $row['description'] === '' ? true : json_encode($row);
});
check($A, 'the questions are single answer questions, on one page, numbered in order, with the LMS defaults (no category, difficulty 3, no time)', function () use (&$made) {
    $rows = Seed::all('SELECT idQuest, type_quest, idCategory, difficult, time_assigned, sequence, page FROM learning_testquest WHERE idTest = ' . $made['test_id'] . ' ORDER BY sequence');
    $ok = count($rows) === 5;
    foreach ($rows as $i => $r) {
        $ok = $ok && $r['type_quest'] === 'choice' && (int)$r['idCategory'] === 0 && (int)$r['difficult'] === 3 && (int)$r['time_assigned'] === 0 && (int)$r['sequence'] === $i + 1 && (int)$r['page'] === 1;
    }

    return $ok ? true : json_encode($rows);
});
check($A, 'each question has four answers, exactly one correct (score 1), the others 0 with no penalty; the explanation is the comment of the right one only', function () use (&$made, $questions) {
    $quests = Seed::all('SELECT idQuest FROM learning_testquest WHERE idTest = ' . $made['test_id'] . ' ORDER BY sequence');
    foreach ($quests as $i => $q) {
        $answers = Seed::all('SELECT is_correct, score_correct, score_incorrect, comment FROM learning_testquestanswer WHERE idQuest = ' . $q['idQuest'] . ' ORDER BY idAnswer');
        if (count($answers) !== 4) { return "question $i has " . count($answers) . ' answers'; }
        $right = $questions[$i]['answer'];
        foreach ($answers as $k => $a) {
            $isRight = $k === $right;
            if ((int)$a['is_correct'] !== ($isRight ? 1 : 0) || (float)$a['score_correct'] !== ($isRight ? 1.0 : 0.0) || (float)$a['score_incorrect'] !== 0.0 || ($isRight ? $a['comment'] === '' : $a['comment'] !== '')) { return "question $i answer $k: " . json_encode($a); }
        }
    }

    return true;
});
check($A, 'the texts are stored as the editor stores them (markup characters as entities), whatever is in them: quotes, backslashes, tags, SQL, accents, Chinese', function () use (&$made, $questions) {
    // the LMS's MSSQL driver writes every backslash twice (the LMS takes one off when it shows a text); that is its way for all texts, so it is taken off here
    $plain = function ($v) { return Seed::mssql() ? str_replace('\\\\', '\\', $v) : $v; };
    $quests = Seed::all('SELECT idQuest, title_quest FROM learning_testquest WHERE idTest = ' . $made['test_id'] . ' ORDER BY sequence');
    foreach ($quests as $i => $q) {
        $want = htmlspecialchars($questions[$i]['question'], ENT_NOQUOTES, 'UTF-8');
        if ($plain($q['title_quest']) !== $want) { return "question $i: " . json_encode([$q['title_quest'], $want]); }
        $answers = Seed::all('SELECT answer, comment, is_correct FROM learning_testquestanswer WHERE idQuest = ' . $q['idQuest'] . ' ORDER BY idAnswer');
        foreach ($answers as $k => $a) {
            if ($plain($a['answer']) !== htmlspecialchars($questions[$i]['options'][$k], ENT_NOQUOTES, 'UTF-8')) { return "answer $i/$k: " . json_encode([$a['answer'], $questions[$i]['options'][$k]]); }
            if ((int)$a['is_correct'] === 1 && $plain($a['comment']) !== htmlspecialchars($questions[$i]['explanation'], ENT_NOQUOTES, 'UTF-8')) { return "comment $i: " . json_encode($a['comment']); }
        }
    }

    return true;
});
check($A, 'the test is an object of the course, at the top, hidden from learners until the administrator makes it visible', function () use (&$made, $course) {
    $rows = Seed::all("SELECT idOrg, idParent, title, objectType, idCourse, visible FROM learning_organization WHERE objectType = 'test' AND idResource = " . $made['test_id']);

    return count($rows) === 1 && (int)$rows[0]['idCourse'] === $course && (int)$rows[0]['idParent'] === 0 && (int)$rows[0]['visible'] === 0 && $rows[0]['title'] === 'Safety test' && (int)$rows[0]['idOrg'] === $made['organization_id'] ? true : json_encode($rows);
});
check($A, 'a test that already exists (in this course) is exactly as it was', function () use ($fingerprint, $before) {
    return $fingerprint() === $before ? true : 'the existing test changed';
});
check($A, 'the draft notes the test, is open again, and the audit has the counts and no question text', function () use ($repo, $draftId, &$made) {
    $d = $repo->find($draftId);
    $log = (string)@file_get_contents(sys_get_temp_dir() . '/cc_audit.log');

    return $d['status'] === 'draft' && $d['content']['tests'][0]['id'] === $made['test_id'] && $d['content']['tests'][0]['questions'] === 5 && count($d['content']['questions']) === 5
        && strpos($log, 'course_creator.test_created') !== false && strpos($log, 'DROP TABLE') === false && strpos($log, 'Safety test') !== false ? true : json_encode([$d['status'], $d['content']['tests'] ?? null, substr($log, 0, 300)]);
});

// ---- a failure leaves nothing behind: a trigger refuses one answer, the way a full disk or a lost connection would stop the work half way
$drop = function () use ($mssql) { Seed::exec($mssql ? 'IF OBJECT_ID(\'cc_test_fail\', \'TR\') IS NOT NULL DROP TRIGGER cc_test_fail' : 'DROP TRIGGER IF EXISTS cc_test_fail'); };
$drop();
Seed::exec($mssql ? "CREATE TRIGGER cc_test_fail ON learning_testquestanswer AFTER INSERT AS BEGIN IF EXISTS (SELECT 1 FROM inserted WHERE answer = 'FAIL_NOW') THROW 50001, 'refused', 1; END"
    : "CREATE TRIGGER cc_test_fail BEFORE INSERT ON learning_testquestanswer FOR EACH ROW BEGIN IF NEW.answer = 'FAIL_NOW' THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'refused'; END IF; END");
$badQuestions = [$questions[0], ['question' => 'Third question', 'options' => ['Yes', 'FAIL_NOW', 'c', 'd'], 'answer' => 0, 'explanation' => ''], $questions[2]];
$badDraft = $repo->save($course, 'questions', $god, ['questions' => $badQuestions], ['pasted' => false]);
check($A, 'when the LMS refuses an answer half way, the author is told, nothing of that test is left (test, questions, answers, object), the draft is open again and has no note', function () use ($service, $badDraft, $repo, $totals, $god, $drop, $fingerprint, $before) {
    $t0 = $totals();
    $message = '';
    try { $service->addToTest($god, $badDraft, 'Will fail', [0, 1, 2]); } catch (RuntimeException $e) { $message = $e->getMessage(); }
    $t1 = $totals();
    $d = $repo->find($badDraft);
    $drop();
    // the refusal is the error that was asked for: it is not a failure of the test
    $refused = array_filter($GLOBALS['sql_errors'], function ($e) { return strpos($e, 'refused') !== false; });
    $GLOBALS['sql_errors'] = array_values(array_diff($GLOBALS['sql_errors'], $refused));
    if (!$refused) { return 'the database did not refuse the answer, so this checked nothing'; }

    return $message !== '' && strpos($message, 'nothing was added') !== false && $t0 === $t1 && $d['status'] === 'draft' && empty($d['content']['tests']) && $fingerprint() === $before ? true : json_encode([$message, $t0, $t1, $d['status']]);
});
check($A, 'after that failure the same draft can be put in a test', function () use ($service, $badDraft, $god, $totals) {
    $t0 = $totals();
    $service->addToTest($god, $badDraft, 'Second try', [0, 2]);
    $t1 = $totals();

    return $t1[0] === $t0[0] + 1 && $t1[1] === $t0[1] + 2 ? true : json_encode([$t0, $t1]);
});

// ---- the LMS's own object code ends the request when it cannot add an object (it prints the error and exits): nothing may be left
check($A, 'when the LMS ends the request while adding the test to the course (as its object code does on an error), the test and its questions are taken away', function () use ($totals, $course, $god, $mssql, $questions) {
    $t0 = $totals();
    $script = sys_get_temp_dir() . '/cc_exit_child.php';
    file_put_contents($script, '<?php require ' . var_export(__DIR__ . '/harness.php', true) . '; set_tenant(null); set_user(' . $god . ', ADMIN_GROUP_GODADMIN);'
        . ' (new Plugin\CourseCreator\Content\TestBuilder())->create(' . $course . ', "Dies half way", ' . var_export([$questions[0], $questions[1]], true) . ', ' . $god . '); echo "NOT REACHED";');
    // make the object insert fail: a column that refuses the NULL the LMS's object code writes
    Seed::exec('UPDATE learning_organization SET publish_for = 0 WHERE publish_for IS NULL');
    Seed::exec($mssql ? 'ALTER TABLE learning_organization ALTER COLUMN publish_for INT NOT NULL' : 'ALTER TABLE learning_organization MODIFY publish_for INT NOT NULL DEFAULT 0');
    $out = (string)shell_exec('php ' . escapeshellarg($script) . ' 2>&1');
    Seed::exec($mssql ? 'ALTER TABLE learning_organization ALTER COLUMN publish_for INT NULL' : 'ALTER TABLE learning_organization MODIFY publish_for INT NULL');
    $GLOBALS['sql_errors'] = [];

    return strpos($out, 'NOT REACHED') === false && strpos($out, 'Error on _addFolder') !== false && $totals() === $t0 ? true : json_encode([substr($out, 0, 200), $t0, $totals()]);
});

// ---- two clicks make one test
check($A, 'the claim of a draft works once: the first click gets it, the second does not', function () use ($repo, $course, $god, $questions) {
    $id = $repo->save($course, 'questions', $god, ['questions' => $questions], ['pasted' => false]);
    $first = $repo->claim($id, 'draft', 'creating');
    $second = $repo->claim($id, 'draft', 'creating');
    $repo->setStatus($id, 'draft');

    return $first === true && $second === false ? true : json_encode([$first, $second]);
});
check($A, 'questions of another course go into a test of that course only', function () use ($repo, $other, $god, $questions, $service, $course) {
    $id = $repo->save($other, 'questions', $god, ['questions' => $questions], ['pasted' => false]);
    $m = $service->addToTest($god, $id, 'Other course test', [0]);
    $rows = Seed::all("SELECT idCourse FROM learning_organization WHERE objectType = 'test' AND idResource = " . $m['test_id']);

    return count($rows) === 1 && (int)$rows[0]['idCourse'] === $other ? true : json_encode($rows);
});

// ---- the real controller over HTTP
$port = 18087;
$env = array_merge(getenv(), ['TEST_USER' => (string)$god, 'EVENT_LOG' => sys_get_temp_dir() . '/cc_audit.log']);
$server = proc_open(['php', '-S', "127.0.0.1:$port", __DIR__ . '/cc_test_app.php'], [0 => ['file', '/dev/null', 'r'], 1 => ['file', sys_get_temp_dir() . "/cc_test_$port.log", 'w'], 2 => ['file', sys_get_temp_dir() . "/cc_test_$port.log", 'a']], $pipes, __DIR__, $env);
register_shutdown_function(function () use ($server) { proc_terminate($server); });
for ($i = 0; $i < 50; $i++) { if (@fsockopen('127.0.0.1', $port)) { break; } usleep(100000); }
function hit(string $path, array $cookies = [], ?array $post = null): array
{
    $ch = curl_init("http://127.0.0.1:18087$path");
    $headers = [];
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 60, CURLOPT_COOKIE => http_build_query($cookies, '', '; '), CURLOPT_HEADERFUNCTION => function ($c, $h) use (&$headers) { $headers[] = trim($h); return strlen($h); }]);
    if ($post !== null) { curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => http_build_query($post)]); }
    $body = (string)curl_exec($ch);
    $status = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    curl_close($ch);
    $loc = '';
    foreach ($headers as $h) { if (stripos($h, 'location:') === 0) { $loc = trim(substr($h, 9)); } }

    return ['status' => $status, 'body' => $body, 'location' => $loc];
}
$httpDraft = $repo->save($course, 'questions', $god, ['questions' => $questions], ['pasted' => false]);
check($A, 'over HTTP: the draft page is the test builder with the five questions, the title and the form that makes the test, and says what the AI does and does not do', function () use ($httpDraft) {
    $r = hit('/draft?id=' . $httpDraft);

    return $r['status'] === 200 && strpos($r['body'], 'id="ccx"') !== false && strpos($r['body'], 'id="cct-make"') !== false && substr_count($r['body'], '&quot;question&quot;') === 5
        && strpos($r['body'], 'action="index.php?r=alms/coursecreator/addtotest"') !== false && strpos($r['body'], 'hidden from learners') !== false && strpos($r['body'], 'name="title"') !== false ? true : $r['status'] . ' ' . substr(strip_tags($r['body']), 0, 300);
});
check($A, 'over HTTP: an administrator who may not change courses sees no form, and a request from them is refused (403) and makes nothing', function () use ($httpDraft, $totals) {
    $t0 = $totals();
    $page = hit('/draft?id=' . $httpDraft, ['perm' => 'no']);
    $r = hit('/addtotest', ['perm' => 'no'], ['token' => 'tok', 'id' => $httpDraft, 'title' => 'x', 'q' => [0]]);

    return strpos($page['body'], 'name="q[]"') === false && strpos($page['body'], 'do not have the permission') !== false && $r['status'] === 403 && $totals() === $t0 ? true : json_encode([$page['status'], $r['status']]);
});
check($A, 'over HTTP: a wrong token is refused (400) and makes nothing', function () use ($httpDraft, $totals) {
    $t0 = $totals();
    $r = hit('/addtotest', [], ['token' => 'wrong', 'id' => $httpDraft, 'title' => 'x', 'q' => [0]]);

    return $r['status'] === 400 && $totals() === $t0 ? true : $r['status'];
});
check($A, 'over HTTP: nothing ticked is an ordinary message and makes nothing', function () use ($httpDraft, $totals) {
    $t0 = $totals();
    $r = hit('/addtotest', [], ['token' => 'tok', 'id' => $httpDraft, 'title' => 'x']);

    return $r['status'] === 302 && strpos($r['location'], 'coursecreator/draft') !== false && $totals() === $t0 ? true : $r['status'] . ' ' . $r['location'];
});
check($A, 'over HTTP: ticking two questions makes one test with those two, and the page then says so (and asks before making another)', function () use ($httpDraft, $totals, $repo) {
    $t0 = $totals();
    $r = hit('/addtotest', [], ['token' => 'tok', 'id' => $httpDraft, 'title' => 'HTTP test', 'q' => [1, 3]]);
    $t1 = $totals();
    $page = hit('/draft?id=' . $httpDraft);
    $title = Seed::all("SELECT TOP 1 title FROM learning_test ORDER BY idTest DESC" === '' ? '' : (Seed::mssql() ? 'SELECT TOP 1 title FROM learning_test ORDER BY idTest DESC' : 'SELECT title FROM learning_test ORDER BY idTest DESC LIMIT 1'))[0]['title'];

    return $r['status'] === 302 && $t1 === [$t0[0] + 1, $t0[1] + 2, $t0[2] + 8, $t0[3] + 1] && $title === 'HTTP test' && strpos($page['body'], 'Already put in a test') !== false && strpos($page['body'], 'HTTP test') !== false && strpos($page['body'], 'Make another new test with them?') !== false ? true : json_encode([$r['status'], $t0, $t1, $title]);
});
check($A, 'over HTTP: a draft that is not of test questions is refused with a message and makes nothing', function () use ($repo, $course, $god, $totals) {
    $outline = $repo->save($course, 'outline', $god, ['description' => 'd', 'objectives' => ['a', 'b', 'c'], 'outline' => []], ['pasted' => false]);
    $t0 = $totals();
    $r = hit('/addtotest', [], ['token' => 'tok', 'id' => $outline, 'title' => 'x', 'q' => [0]]);

    return $r['status'] === 302 && $totals() === $t0 ? true : $r['status'];
});
// ---- questions added to a test that already exists (the "Draft with AI" button inside the test's own question list)
$testFp = function () use ($existing) { return md5(json_encode([Seed::all("SELECT * FROM learning_test WHERE idTest = $existing"), Seed::all("SELECT * FROM learning_organization WHERE objectType = 'test' AND idResource = $existing")])); };
$oldFp = $testFp();
$oldQuestions = Seed::all("SELECT * FROM learning_testquest WHERE idTest = $existing ORDER BY idQuest");
$appendDraft = $repo->save($course, 'questions', $god, ['questions' => $questions, 'level' => 'medium', 'target' => $existing], ['pasted' => false, 'lessons' => []]);
check($A, 'questions drafted from an open test are added at the end of that test: no new test, the old questions, the test row and its visibility untouched', function () use ($service, $appendDraft, $god, $totals, $existing, $oldFp, $testFp, $oldQuestions) {
    $t0 = $totals();
    $made = $service->addToTest($god, $appendDraft, '', [0, 2]);
    $t1 = $totals();
    $rows = Seed::all("SELECT sequence, page FROM learning_testquest WHERE idTest = $existing ORDER BY sequence");
    $oldNow = Seed::all("SELECT * FROM learning_testquest WHERE idTest = $existing AND idQuest IN (" . implode(',', array_column($oldQuestions, 'idQuest')) . ') ORDER BY idQuest');
    $seq = array_map(function ($r) { return (int)$r['sequence']; }, $rows);
    $okTotals = $t1 === [$t0[0], $t0[1] + 2, $t0[2] + 8, $t0[3]];

    return !empty($made['appended']) && $made['questions'] === 2 && $made['test_id'] === $existing && $okTotals && $seq === [1, 2, 3, 4] && $oldNow === $oldQuestions && $oldFp === $testFp() ? true : json_encode([$made, $t0, $t1, $seq]);
});
check($A, 'a draft aimed at a test of another course is refused and adds nothing', function () use ($repo, $course, $other, $god, $service, $questions, $totals) {
    $foreign = Seed::insert('learning_test', ['author' => $god, 'title' => 'Other course test', 'description' => '', 'obj_type' => 'test']);
    Seed::insert('learning_organization', ['idParent' => 0, 'path' => '/root/00000002', 'lev' => 1, 'title' => 'Other course test', 'objectType' => 'test', 'idResource' => $foreign, 'idCourse' => $other, 'visible' => 1, 'publish_for' => 0, 'ignoreScore' => 1]);
    $draft = $repo->save($course, 'questions', $god, ['questions' => $questions, 'level' => 'medium', 'target' => $foreign], ['pasted' => false, 'lessons' => []]);
    $t0 = $totals();
    $message = '';
    try { $service->addToTest($god, $draft, '', [0]); } catch (InvalidArgumentException $e) { $message = $e->getMessage(); }
    $draftAfter = Seed::all('SELECT status FROM coursecreator_drafts WHERE id = ' . $draft)[0]['status'];

    return strpos($message, 'not in this course') !== false && $totals() === $t0 && $draftAfter === 'draft' ? true : json_encode([$message, $draftAfter]);
});
check($A, 'the kinds of question and the options of the test: one right answer, several right answers, true or false; what is written is what the LMS reads (types, answers, points, options)', function () use ($course, $god) {
    $qs = \Plugin\CourseCreator\Test\Questions::normalize([
        ['type' => 'single', 'question' => 'Which leg position protects the back?', 'options' => ['Bent knees', 'Straight legs', 'Twisted hips', 'On one foot'], 'correct' => [0], 'explanation' => 'Lift with the legs.'],
        ['type' => 'multiple', 'question' => 'Which are safe lifting steps?', 'options' => ['Keep the load close', 'Twist while lifting', 'Bend the knees'], 'correct' => [0, 2]],
        ['type' => 'truefalse', 'question' => 'Twisting while lifting is safe.', 'correct' => [1], 'explanation' => 'It is not.'],
    ]);
    $made = (new \Plugin\CourseCreator\Content\TestBuilder())->create($course, 'Typed test', $qs, $god, ['pass_percent' => 70, 'time_minutes' => 30, 'max_attempts' => 2, 'shuffle_questions' => true, 'shuffle_answers' => true]);
    $id = $made['test_id'];
    $row = Seed::all('SELECT * FROM learning_test WHERE idTest = ' . $id)[0];
    $types = array_column(Seed::all('SELECT type_quest FROM learning_testquest WHERE idTest = ' . $id . ' ORDER BY sequence'), 'type_quest');
    $answers = Seed::all('SELECT q.sequence AS s, a.is_correct AS r, a.score_correct AS sc, a.score_incorrect AS pen FROM learning_testquestanswer a JOIN learning_testquest q ON q.idQuest = a.idQuest WHERE q.idTest = ' . $id . ' ORDER BY q.sequence, a.idAnswer');
    $perQuestion = [];
    foreach ($answers as $a) { $perQuestion[(int)$a['s']][] = [(int)$a['r'], (float)$a['sc'], (float)$a['pen']]; }
    $visible = (int)Seed::all("SELECT visible FROM learning_organization WHERE objectType = 'test' AND idResource = " . $id)[0]['visible'];
    $ok = $types === ['choice', 'choice_multiple', 'choice']
        && count($perQuestion[1]) === 4 && count($perQuestion[2]) === 3 && count($perQuestion[3]) === 2
        && array_column($perQuestion[1], 1) === [1.0, 0.0, 0.0, 0.0] && array_column($perQuestion[2], 1) === [1.0, 0.0, 1.0] && array_column($perQuestion[3], 1) === [0.0, 1.0]
        && array_sum(array_merge(...array_map(static function ($q) { return array_column($q, 2); }, $perQuestion))) == 0
        && (int)$row['score_max'] === 4 && abs((float)$row['point_required'] - 2.8) < 0.001 && (int)$row['time_dependent'] === 1 && (int)$row['time_assigned'] === 1800
        && (int)$row['max_attempt'] === 2 && (int)$row['order_type'] === 1 && (int)$row['shuffle_answer'] === 1 && $visible === 0;

    return $ok ? true : json_encode([$types, $perQuestion, $row['score_max'], $row['point_required'], $row['time_assigned'], $row['max_attempt'], $row['order_type'], $row['shuffle_answer'], $visible]);
});
check($A, 'a test made without options leaves the options as the LMS made them (only the points of the test are set)', function () use ($course, $god) {
    $qs = \Plugin\CourseCreator\Test\Questions::normalize([['type' => 'single', 'question' => 'One?', 'options' => ['a', 'b'], 'correct' => [0]]]);
    $id = (new \Plugin\CourseCreator\Content\TestBuilder())->create($course, 'Plain test', $qs, $god)['test_id'];
    $row = Seed::all('SELECT * FROM learning_test WHERE idTest = ' . $id)[0];

    return (int)$row['score_max'] === 1 && (int)($row['time_dependent'] ?? 0) === 0 && (int)($row['max_attempt'] ?? 0) === 0 && (int)($row['order_type'] ?? 0) === 0 && (int)($row['shuffle_answer'] ?? 0) === 0 ? true : json_encode($row);
});
proc_terminate($server);
finish(__DIR__ . '/out/cc_test_' . getDatabaseDriver() . '.json');
