<?php
// Draft FAQs from unanswered questions, on real databases: the AiCore store of unanswered questions (what is kept and what is never kept, retention,
// tenants, the cap), the new FAQ made with the LMS's own object code (hidden, nothing left on failure, an existing FAQ untouched), and the real
// Course Creator controller over HTTP with a stand-in model server. INVENTED data only; no real AI. Usage (DB_* set): php run_course_creator_faq.php
require __DIR__ . '/harness.php';

use Plugin\KnowledgeAssistant\Core\Unanswered\UnansweredStore;
use Plugin\CourseCreator\Content\FaqBuilder;
use Plugin\CourseCreator\Draft\DraftRepository;
use Plugin\CourseCreator\Service\CourseCreatorService;

$mssql = Seed::mssql();
Seed::exec("DELETE FROM learning_lo_types WHERE objectType IN ('faq', 'htmlpage')");
Seed::exec("INSERT INTO learning_lo_types (objectType, className, fileName, classNameTrack, fileNameTrack) VALUES ('faq', 'Learning_Faq', 'learning.faq.php', 'Track_Faq', 'track.faq.php')");
Seed::exec('DELETE FROM learning_organization');
Seed::exec($mssql ? 'ALTER TABLE learning_organization ALTER COLUMN publish_for INT NULL' : 'ALTER TABLE learning_organization MODIFY publish_for INT NULL');
Seed::exec($mssql ? "IF OBJECT_ID('cc_faq_fail', 'TR') IS NOT NULL DROP TRIGGER cc_faq_fail" : 'DROP TRIGGER IF EXISTS cc_faq_fail');
if ($mssql) {
    foreach ([['learning_faq', 'question'], ['learning_faq', 'title'], ['learning_faq', 'answer'], ['learning_faq', 'keyword'], ['learning_faq_cat', 'title'], ['learning_faq_cat', 'description']] as [$table, $column]) {
        Seed::exec("IF OBJECT_ID('df_{$table}_$column') IS NOT NULL ALTER TABLE $table DROP CONSTRAINT df_{$table}_$column");
        Seed::exec("ALTER TABLE $table ALTER COLUMN $column NVARCHAR(MAX) NOT NULL");
    }
    foreach (['learning_faq', 'learning_faq_cat', 'learning_htmlpage', 'learning_kb_res'] as $table) {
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
foreach (['aicore_unanswered', 'learning_faq', 'learning_faq_cat', 'learning_htmlpage', 'coursecreator_drafts', 'aicore_usage', 'aicore_rate_limits'] as $t) { Seed::exec("DELETE FROM $t"); }
$W = world('m', null);
$god = $W['god'];
$course = $W['c1'];
$other = $W['c2'];
set_tenant(null);
set_user($god, ADMIN_GROUP_GODADMIN);
$days = function (int $n) { $GLOBALS['framework']['knowledgeassistant_unanswered_days'] = (string)$n; };
$count = function (string $sql): int { return (int)array_values(Seed::all($sql)[0])[0]; };
$store = new UnansweredStore();
$A = 'unanswered questions';

// ---- off by default
$days(0);
check($A, 'with the setting at 0 (the default) nothing is kept, and the call says so', function () use ($store, $course, $count) {
    $kept = $store->record('courseassistant', $course, 'Where do we meet when the alarm sounds?');

    return $kept === false && $count('SELECT COUNT(*) FROM aicore_unanswered') === 0 ? true : 'kept ' . json_encode($kept);
});
unset($GLOBALS['framework']['knowledgeassistant_unanswered_days']);
check($A, 'with no setting at all it is also off', function () use ($store, $course, $count) {
    return $store->record('courseassistant', $course, 'Where do we meet when the alarm sounds?') === false && $count('SELECT COUNT(*) FROM aicore_unanswered') === 0 ? true : 'kept';
});
$days(30);
check($A, 'the table holds no user, name or answer: only the question, the course, counts and dates', function () {
    $cols = array_keys(Seed::columns('aicore_unanswered'));
    sort($cols);

    return $cols === ['course_id', 'draft_id', 'first_seen', 'id', 'last_seen', 'plugin', 'question', 'question_key', 'status', 'tenant_id', 'times'] ? true : json_encode($cols);
});
check($A, 'a question is kept cleaned: addresses, e-mail and numbers are replaced, and the same question in other capitals counts again', function () use ($store, $course) {
    $store->record('courseassistant', $course, "Where do we meet?  Mail me at jane.doe@example.com or call +44 20 7946 0958, card 4111111111111111 see https://example.com/x?id=1");
    $first = Seed::all('SELECT question, times, status, tenant_id, plugin FROM aicore_unanswered')[0];
    $store->record('courseassistant', $course, 'WHERE DO WE MEET? mail me at [email] or call [number], card [number] see [link]');
    $rows = Seed::all('SELECT question, times FROM aicore_unanswered');
    $bad = ['jane.doe', '@', '4111', '7946', 'https', 'example.com'];
    foreach ($bad as $b) { if (stripos($first['question'], $b) !== false) { return "kept '$b': " . $first['question']; } }

    return count($rows) === 1 && (int)$rows[0]['times'] === 2 && $first['status'] === 'open' && $first['tenant_id'] === null && $first['plugin'] === 'courseassistant'
        && strpos($first['question'], '[email]') !== false && strpos($first['question'], '[number]') !== false && strpos($first['question'], '[link]') !== false ? true : json_encode([$rows, $first]);
});
check($A, 'a question that is too short, or only numbers and symbols, is not kept; a zero or negative course is not kept', function () use ($store, $course, $count) {
    $n = $count('SELECT COUNT(*) FROM aicore_unanswered');
    $store->record('courseassistant', $course, 'Why?');
    $store->record('courseassistant', $course, '12345 67890 ??? !!!');
    $store->record('courseassistant', 0, 'A perfectly good question with no course');
    $store->record('courseassistant', -3, 'A perfectly good question with no course');

    return $count('SELECT COUNT(*) FROM aicore_unanswered') === $n ? true : 'something was kept';
});
check($A, 'quotes, SQL, markup, accents and Chinese are kept as typed and read back exactly (and do nothing to the database)', function () use ($store, $course) {
    $texts = ["Robert'); DROP TABLE aicore_unanswered;-- is this allowed here", 'Is it "required" to use <b>bold</b> & R&D terms?', 'Café — naïve question 中文 about the exit route', "It's the one with a 100% rule; what then?"];
    foreach ($texts as $t) { $store->record('courseassistant', $course, $t); }
    $have = array_column($store->forCourse($course), 'question');
    foreach ($texts as $t) {
        if (!in_array($t, $have, true)) { return 'missing: ' . $t . ' in ' . json_encode($have); }
    }

    return true;
});
check($A, 'a backslash is kept as a slash, the same on both databases', function () use ($store, $course) {
    $store->record('courseassistant', $course, 'What does C:\\temp\\new mean for the exit plan?');
    $have = array_column($store->forCourse($course), 'question');

    return in_array('What does C:/temp/new mean for the exit plan?', $have, true) ? true : json_encode($have);
});
check($A, 'a long question is cut at a word and marked', function () use ($store, $course) {
    $store->record('courseassistant', $course, str_repeat('what happens when the alarm sounds twice ', 20));
    $long = array_filter(array_column($store->forCourse($course), 'question'), function ($q) { return mb_strlen($q) > 250; });

    return count($long) === 1 && mb_strlen(array_values($long)[0]) <= 301 && mb_substr(array_values($long)[0], -1) === '…' ? true : json_encode(array_map('mb_strlen', $long));
});
check($A, 'questions of one course are listed for that course only, most asked first', function () use ($store, $course, $other) {
    $store->record('courseassistant', $other, 'A question that belongs to the other course');
    $store->record('courseassistant', $course, 'Where do we meet?');
    $list = $store->forCourse($course);
    $times = array_column($list, 'times');
    $sorted = $times;
    rsort($sorted);

    return !in_array('A question that belongs to the other course', array_column($list, 'question'), true) && $times === $sorted && $store->countOpen($course) === count($list) && $store->countOpen($other) === 1 ? true : json_encode($list);
});

// ---- tenants
check($A, 'a tenant keeps its own questions: it does not see, open, change or count those of the platform, and the platform does not see its', function () use ($store, $course, $count, $god, $days) {
    $platformIds = array_map('intval', array_column($store->forCourse($course), 'id'));
    set_tenant(1);
    $days(30);
    $store->record('courseassistant', $course, 'Where do we meet?');
    $store->record('courseassistant', $course, 'A tenant only question about parking');
    $mine = $store->forCourse($course);
    $sees = array_column($mine, 'question');
    $opened = $store->open($course, $platformIds);
    $changed = $store->mark($course, $platformIds, 'dismissed');
    $tenantIds = array_map('intval', array_column($mine, 'id'));
    set_tenant(null);
    $back = array_column($store->forCourse($course), 'question');
    $platformChanged = $store->mark($course, $tenantIds, 'dismissed');
    $rows = $count('SELECT COUNT(*) FROM aicore_unanswered WHERE tenant_id = 1');

    return count($mine) === 2 && !in_array('Café — naïve question 中文 about the exit route', $sees, true) && $opened === [] && $changed === 0 && $platformChanged === 0 && !in_array('A tenant only question about parking', $back, true) && $rows === 2
        && $count("SELECT COUNT(*) FROM aicore_unanswered WHERE status <> 'open'") === 0 ? true : json_encode([$sees, $opened, $changed, $platformChanged, $back]);
});

// ---- the cap
check($A, 'at most 300 questions are kept for one course: a new one makes the one not asked for the longest go', function () use ($store, $count, $other) {
    Seed::exec('DELETE FROM aicore_unanswered WHERE course_id = ' . $other);
    for ($i = 1; $i <= 300; $i++) {
        Seed::insert('aicore_unanswered', ['tenant_id' => null, 'plugin' => 'courseassistant', 'course_id' => $other, 'question_key' => sha1("q$i"), 'question' => "Seeded question number $i", 'times' => 1, 'status' => 'open', 'first_seen' => date('Y-m-d H:i:s', time() - 5000 + $i), 'last_seen' => date('Y-m-d H:i:s', time() - 5000 + $i)]);
    }
    $store->record('courseassistant', $other, 'A brand new question that comes after the cap');
    $total = $count('SELECT COUNT(*) FROM aicore_unanswered WHERE tenant_id IS NULL AND course_id = ' . $other);
    $first = $count("SELECT COUNT(*) FROM aicore_unanswered WHERE course_id = $other AND question = 'Seeded question number 1'");
    $new = $count("SELECT COUNT(*) FROM aicore_unanswered WHERE course_id = $other AND question = 'A brand new question that comes after the cap'");

    return $total === 300 && $first === 0 && $new === 1 ? true : json_encode([$total, $first, $new]);
});

// ---- retention
check($A, 'questions older than the days are deleted; a tenant is never touched by the platform', function () use ($store, $count, $other, $days) {
    $days(10);
    Seed::exec("UPDATE aicore_unanswered SET last_seen = '" . date('Y-m-d H:i:s', time() - 20 * 86400) . "' WHERE course_id = $other AND question LIKE 'Seeded question number 1%'");
    $old = $count("SELECT COUNT(*) FROM aicore_unanswered WHERE course_id = $other AND last_seen < '" . date('Y-m-d H:i:s', time() - 10 * 86400) . "'");
    $tenantBefore = $count('SELECT COUNT(*) FROM aicore_unanswered WHERE tenant_id = 1');
    $deleted = $store->purge();
    $tenantAfter = $count('SELECT COUNT(*) FROM aicore_unanswered WHERE tenant_id = 1');

    return $old > 0 && $deleted >= $old && $count("SELECT COUNT(*) FROM aicore_unanswered WHERE course_id = $other AND last_seen < '" . date('Y-m-d H:i:s', time() - 10 * 86400) . "'") === 0 && $tenantBefore === $tenantAfter ? true : json_encode([$old, $deleted, $tenantBefore, $tenantAfter]);
});
check($A, 'switching to 0 days deletes everything of the platform and nothing of the tenant', function () use ($store, $count, $days) {
    $days(0);
    $store->purge();
    $left = $count('SELECT COUNT(*) FROM aicore_unanswered WHERE tenant_id IS NULL');
    $tenant = $count('SELECT COUNT(*) FROM aicore_unanswered WHERE tenant_id = 1');
    $days(30);

    return $left === 0 && $tenant === 2 ? true : json_encode([$left, $tenant]);
});
Seed::exec('DELETE FROM aicore_unanswered');

// ---- open / mark / release
check($A, 'open lists only open questions of the course asked for, mark changes only those, release gives back the ones of that draft', function () use ($store, $course, $other) {
    foreach (['First open question here', 'Second open question here', 'Third open question here'] as $q) { $store->record('courseassistant', $course, $q); }
    $store->record('courseassistant', $other, 'Question of the other course');
    $ids = array_map('intval', array_column($store->forCourse($course), 'id'));
    $otherId = (int)$store->forCourse($other)[0]['id'];
    sort($ids);
    $opened = $store->open($course, array_merge($ids, [$otherId, 999999, 0]));
    $m = $store->mark($course, [$ids[0], $ids[1], $otherId], 'drafted', 77);
    $afterMark = array_column($store->forCourse($course), 'id');
    $after = $store->open($course, $ids);
    $released = $store->release($course, 77);
    $dis = $store->mark($course, [$ids[2]], 'dismissed');
    $r2 = $store->release($course, 77);
    $final = array_map('intval', array_column($store->forCourse($course), 'id'));
    sort($final);

    return count($opened) === 3 && $m === 2 && count($afterMark) === 1 && count($after) === 1 && $released === 2 && $dis === 1 && $r2 === 0 && $final === [$ids[0], $ids[1]] && $store->countOpen($other) === 1 ? true : json_encode([$opened, $m, $afterMark, $released, $dis, $r2, $final]);
});

// ---- the new FAQ
$B = 'faq builder';
$specials = ['Is 1 < 2 & "x" true?' => "It's a 'quote' & <b>tag</b>\n\nSecond paragraph.", 'Café — naïve 中文?' => 'Réponse — 答案 with a % sign and 100% of it', "Robert'); DROP TABLE learning_faq;--" => 'Nothing happens: it is only text.'];
$items = [];
foreach ($specials as $q => $a) { $items[] = ['question' => $q, 'answer' => $a]; }
$existingCat = Seed::insert('learning_faq_cat', ['title' => 'Existing FAQ', 'description' => 'By hand', 'author' => $god]);
Seed::insert('learning_faq', ['idCategory' => $existingCat, 'question' => 'Old question?', 'title' => 'Old question?', 'keyword' => '', 'answer' => 'Old answer', 'sequence' => 1]);
Seed::insert('learning_organization', ['idParent' => 0, 'path' => '/root/00000001', 'lev' => 1, 'title' => 'Existing FAQ', 'objectType' => 'faq', 'idResource' => $existingCat, 'idCourse' => $course, 'visible' => 1, 'publish_for' => 0, 'ignoreScore' => 1]);
$fingerprint = function () use ($existingCat) {
    return md5(json_encode([Seed::all("SELECT * FROM learning_faq_cat WHERE idCategory = $existingCat"), Seed::all("SELECT * FROM learning_faq WHERE idCategory = $existingCat ORDER BY idFaq"), Seed::all("SELECT * FROM learning_organization WHERE objectType = 'faq' AND idResource = $existingCat")]));
};
$before = $fingerprint();
$totals = function () use ($count) { return [$count('SELECT COUNT(*) FROM learning_faq_cat'), $count('SELECT COUNT(*) FROM learning_faq'), $count("SELECT COUNT(*) FROM learning_organization WHERE objectType = 'faq'")]; };
$plain = function ($v) { return Seed::mssql() ? str_replace('\\\\', '\\', $v) : $v; };
$builder = new FaqBuilder();
$t0 = $totals();
$made = null;
check($B, 'the answers go into a new FAQ of the course: one category, one entry for each, and one object in the course', function () use ($builder, $course, $items, $god, &$made, $totals, $t0) {
    $made = $builder->create($course, 'Fire safety FAQ', $items, $god);
    $t = $totals();

    return $made['items'] === 3 && $t === [$t0[0] + 1, $t0[1] + 3, $t0[2] + 1] && $made['faq_id'] > 0 ? true : json_encode([$made, $t, $t0]);
});
check($B, 'the FAQ is a hidden object of the course, at the top, with the given title', function () use (&$made, $course) {
    $rows = Seed::all("SELECT idOrg, idParent, title, objectType, idCourse, visible FROM learning_organization WHERE objectType = 'faq' AND idResource = " . $made['faq_id']);

    return count($rows) === 1 && (int)$rows[0]['idCourse'] === $course && (int)$rows[0]['idParent'] === 0 && (int)$rows[0]['visible'] === 0 && $rows[0]['title'] === 'Fire safety FAQ' && (int)$rows[0]['idOrg'] === $made['organization_id'] ? true : json_encode($rows);
});
check($B, 'the entries are in order with the question and the answer (the answer as paragraphs), whatever characters they hold', function () use (&$made, $specials, $plain) {
    $rows = Seed::all('SELECT question, title, answer, sequence FROM learning_faq WHERE idCategory = ' . $made['faq_id'] . ' ORDER BY sequence');
    $i = 0;
    foreach ($specials as $q => $a) {
        $r = $rows[$i] ?? null;
        if ($r === null || (int)$r['sequence'] !== $i + 1) { return "entry $i: " . json_encode($r); }
        if ($plain($r['question']) !== htmlspecialchars($q, ENT_NOQUOTES, 'UTF-8')) { return "question $i: " . json_encode([$r['question'], $q]); }
        $text = trim(html_entity_decode(strip_tags(str_replace(['</p>', '<br>', '<br />'], "\n", $plain($r['answer']))), ENT_QUOTES, 'UTF-8'));
        if (preg_replace('/\s+/', ' ', $text) !== preg_replace('/\s+/', ' ', $a)) { return "answer $i: " . json_encode([$r['answer'], $a]); }
        if (strpos($r['answer'], '<script') !== false || strpos($plain($r['answer']), '<b>') !== false) { return "answer $i holds markup: " . $r['answer']; }
        $i++;
    }

    return count($rows) === 3 ? true : count($rows) . ' entries';
});
check($B, 'an FAQ that exists is exactly as it was', function () use ($fingerprint, $before) {
    return $fingerprint() === $before ? true : 'the existing FAQ changed';
});
$drop = function () use ($mssql) { Seed::exec($mssql ? "IF OBJECT_ID('cc_faq_fail', 'TR') IS NOT NULL DROP TRIGGER cc_faq_fail" : 'DROP TRIGGER IF EXISTS cc_faq_fail'); };
$drop();
Seed::exec($mssql ? "CREATE TRIGGER cc_faq_fail ON learning_faq AFTER INSERT AS BEGIN IF EXISTS (SELECT 1 FROM inserted WHERE question = 'FAIL_NOW') THROW 50001, 'refused', 1; END"
    : "CREATE TRIGGER cc_faq_fail BEFORE INSERT ON learning_faq FOR EACH ROW BEGIN IF NEW.question = 'FAIL_NOW' THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'refused'; END IF; END");
check($B, 'when the LMS refuses an entry half way, nothing of that FAQ is left (category, entries, object) and the other FAQs are unchanged', function () use ($builder, $course, $god, $totals, $drop, $fingerprint, $before) {
    $t0 = $totals();
    $message = '';
    try { $builder->create($course, 'Will fail', [['question' => 'Fine first one?', 'answer' => 'Yes it is fine.'], ['question' => 'FAIL_NOW', 'answer' => 'No']], $god); } catch (RuntimeException $e) { $message = $e->getMessage(); }
    $t1 = $totals();
    $drop();
    $refused = array_filter($GLOBALS['sql_errors'], function ($e) { return strpos($e, 'refused') !== false; });
    $GLOBALS['sql_errors'] = array_values(array_diff($GLOBALS['sql_errors'], $refused));
    if (!$refused) { return 'the database did not refuse the entry, so this checked nothing'; }

    return strpos($message, 'nothing was added') !== false && $t0 === $t1 && $fingerprint() === $before ? true : json_encode([$message, $t0, $t1]);
});
check($B, 'when the LMS ends the request while adding the FAQ to the course (as its object code does on an error), the FAQ is taken away', function () use ($totals, $course, $god, $mssql, $items) {
    $t0 = $totals();
    $script = sys_get_temp_dir() . '/cc_faq_exit_child.php';
    file_put_contents($script, '<?php require ' . var_export(__DIR__ . '/harness.php', true) . '; set_tenant(null); set_user(' . $god . ', ADMIN_GROUP_GODADMIN);'
        . ' (new Plugin\CourseCreator\Content\FaqBuilder())->create(' . $course . ', "Dies half way", ' . var_export($items, true) . ', ' . $god . '); echo "NOT REACHED";');
    Seed::exec('UPDATE learning_organization SET publish_for = 0 WHERE publish_for IS NULL');
    Seed::exec($mssql ? 'ALTER TABLE learning_organization ALTER COLUMN publish_for INT NOT NULL' : 'ALTER TABLE learning_organization MODIFY publish_for INT NOT NULL DEFAULT 0');
    $out = (string)shell_exec('php ' . escapeshellarg($script) . ' 2>&1');
    Seed::exec($mssql ? 'ALTER TABLE learning_organization ALTER COLUMN publish_for INT NULL' : 'ALTER TABLE learning_organization MODIFY publish_for INT NULL');
    $GLOBALS['sql_errors'] = [];

    return strpos($out, 'NOT REACHED') === false && strpos($out, 'Error on _addFolder') !== false && $totals() === $t0 ? true : json_encode([substr($out, 0, 200), $t0, $totals()]);
});

// ---- the real controller over HTTP, with a stand-in model server
Seed::insert('learning_htmlpage', ['title' => 'Evacuation', 'textof' => '<p>' . str_repeat('The fire warden counts everyone at the assembly point in the car park. ', 6) . '</p>']);
$pageId = (int)Seed::all('SELECT MAX(idPage) FROM learning_htmlpage')[0][array_keys(Seed::all('SELECT MAX(idPage) FROM learning_htmlpage')[0])[0]];
Seed::insert('learning_organization', ['idParent' => 0, 'path' => '/root/00000009', 'lev' => 1, 'title' => 'Evacuation', 'objectType' => 'htmlpage', 'idResource' => $pageId, 'idCourse' => $course, 'visible' => 1, 'publish_for' => 0, 'ignoreScore' => 1]);
Seed::exec('DELETE FROM aicore_unanswered');
$days(30);
foreach (['Where do we meet when the alarm sounds?', 'Who pays for my parking at the site?', 'Can I bring my dog to the fire drill?'] as $q) { $store->record('courseassistant', $course, $q); }
$store->record('courseassistant', $course, 'Where do we meet when the alarm sounds?');
$ids = array_map('intval', array_column($store->forCourse($course), 'id'));
$store->record('courseassistant', $other, 'A question of a course the lessons do not cover');
$otherQ = (int)$store->forCourse($other)[0]['id'];
@unlink(sys_get_temp_dir() . '/faq_upstream.log');
@unlink(sys_get_temp_dir() . '/cc_audit.log');
$upPort = 18082; $appPort = 18088;
$env = array_merge(getenv(), ['TEST_USER' => (string)$god, 'EVENT_LOG' => sys_get_temp_dir() . '/cc_audit.log', 'UPSTREAM_PORT' => (string)$upPort]);
$servers = [];
foreach ([[$upPort, 'faq_upstream.php'], [$appPort, 'faq_app.php']] as [$port, $router]) {
    $servers[] = proc_open(['php', '-S', "127.0.0.1:$port", __DIR__ . '/' . $router], [0 => ['file', '/dev/null', 'r'], 1 => ['file', sys_get_temp_dir() . "/faq_$port.log", 'w'], 2 => ['file', sys_get_temp_dir() . "/faq_$port.log", 'a']], $pipes, __DIR__, $env);
}
register_shutdown_function(function () use ($servers) { foreach ($servers as $s) { proc_terminate($s); } });
for ($i = 0; $i < 50; $i++) { if (@fsockopen('127.0.0.1', $appPort) && @fsockopen('127.0.0.1', $upPort)) { break; } usleep(100000); }
function hit(string $path, array $cookies = [], ?array $post = null): array
{
    $ch = curl_init("http://127.0.0.1:18088$path");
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
$H = 'faq over HTTP';
check($H, 'the course page lists the waiting questions with tick boxes and how many times each was asked, and none of another course', function () use ($course, $ids) {
    $r = hit('/show?course_id=' . $course);
    $b = $r['body'];

    return $r['status'] === 200 && substr_count($b, 'name="q[]"') >= 3 && strpos($b, 'Where do we meet when the alarm sounds?') !== false && strpos($b, 'Who pays for my parking') !== false && strpos($b, 'of a course the lessons do not cover') === false ? true : $r['status'] . ' ' . substr(strip_tags($b), 0, 400);
});
check($H, 'a wrong token is refused (400) and nothing is drafted', function () use ($ids, $course, $count) {
    $r = hit('/faqs', [], ['token' => 'wrong', 'course_id' => $course, 'q' => $ids]);

    return $r['status'] === 400 && $count('SELECT COUNT(*) FROM coursecreator_drafts') === 0 ? true : $r['status'];
});
check($H, 'nothing ticked is an ordinary message, with no AI call', function () use ($course) {
    @unlink(sys_get_temp_dir() . '/faq_upstream.log');
    $r = hit('/faqs', [], ['token' => 'tok', 'course_id' => $course]);

    return $r['status'] === 302 && strpos($r['location'], 'coursecreator/show') !== false && !file_exists(sys_get_temp_dir() . '/faq_upstream.log') ? true : $r['status'] . ' ' . $r['location'];
});
$draftId = 0;
check($H, 'ticking questions drafts the answers: the model gets the questions and the lessons and nothing about who asked, and the questions are marked drafted', function () use ($course, $ids, $otherQ, $god, &$draftId, $count) {
    @unlink(sys_get_temp_dir() . '/faq_upstream.log');
    $r = hit('/faqs', [], ['token' => 'tok', 'course_id' => $course, 'q' => array_merge($ids, [$otherQ])]);
    preg_match('/id=(\d+)/', $r['location'], $m);
    $draftId = (int)($m[1] ?? 0);
    $log = (string)@file_get_contents(sys_get_temp_dir() . '/faq_upstream.log');
    $userid = Seed::all("SELECT userid FROM core_user WHERE idst = $god")[0]['userid'] ?? 'no-such-user';
    $drafted = $count("SELECT COUNT(*) FROM aicore_unanswered WHERE status = 'drafted' AND draft_id = $draftId");
    $other = $count("SELECT COUNT(*) FROM aicore_unanswered WHERE id = $otherQ AND status = 'open'");

    return $r['status'] === 302 && $draftId > 0 && substr_count($log, "\n") === 1 && strpos($log, 'fire warden counts everyone') !== false && strpos($log, 'Who pays for my parking') !== false && strpos($log, 'of a course the lessons do not cover') === false
        && stripos($log, (string)$userid) === false && $drafted === 3 && $other === 1 ? true : json_encode([$r['status'], $r['location'], $draftId, substr_count($log, "\n"), $drafted, $other]);
});
check($H, 'the draft page shows the covered answer with its lesson, ticks only that one, and lists the others for a person to answer', function () use (&$draftId) {
    $r = hit('/draft?id=' . $draftId);
    $b = $r['body'];

    return $r['status'] === 200 && strpos($b, 'Where is the assembly point?') !== false && strpos($b, 'warden counts them there') !== false && strpos($b, 'Evacuation') !== false && substr_count($b, 'name="f[]"') === 1
        && strpos($b, 'Make a new FAQ') !== false && strpos($b, 'hidden from learners') !== false ? true : $r['status'] . ' ' . substr(strip_tags($b), 0, 600);
});
check($H, 'an administrator who may not change courses sees no form, and a request from them is refused (403) and makes nothing', function () use (&$draftId, $totals) {
    $t0 = $totals();
    $page = hit('/draft?id=' . $draftId, ['perm' => 'no']);
    $r = hit('/addtofaq', ['perm' => 'no'], ['token' => 'tok', 'id' => $draftId, 'title' => 'x', 'f' => [0]]);

    return strpos($page['body'], 'name="f[]"') === false && $r['status'] === 403 && $totals() === $t0 ? true : json_encode([$page['status'], $r['status']]);
});
check($H, 'an answer the AI did not find in the material cannot be put in an FAQ (nothing made)', function () use (&$draftId, $totals) {
    $t0 = $totals();
    $r = hit('/addtofaq', [], ['token' => 'tok', 'id' => $draftId, 'title' => 'x', 'f' => [1, 2]]);

    return $r['status'] === 302 && $totals() === $t0 ? true : $r['status'];
});
$faqCat = 0;
check($H, 'ticking the covered answer makes one hidden FAQ in the course with that answer, and the draft says so', function () use (&$draftId, $totals, $course, &$faqCat) {
    $t0 = $totals();
    $r = hit('/addtofaq', [], ['token' => 'tok', 'id' => $draftId, 'title' => 'Fire drill FAQ', 'f' => [0]]);
    $t1 = $totals();
    $faqCat = (int)(Seed::all("SELECT MAX(idCategory) AS c FROM learning_faq_cat")[0]['c']);
    $obj = Seed::all("SELECT visible, idCourse, title FROM learning_organization WHERE objectType = 'faq' AND idResource = $faqCat");
    $entry = Seed::all("SELECT question, answer FROM learning_faq WHERE idCategory = $faqCat");
    $page = hit('/draft?id=' . $draftId);

    return $r['status'] === 302 && $t1 === [$t0[0] + 1, $t0[1] + 1, $t0[2] + 1] && count($obj) === 1 && (int)$obj[0]['visible'] === 0 && (int)$obj[0]['idCourse'] === $course && $obj[0]['title'] === 'Fire drill FAQ'
        && count($entry) === 1 && strpos($entry[0]['answer'], 'warden counts them there') !== false && strpos($page['body'], 'Fire drill FAQ') !== false ? true : json_encode([$r['status'], $t0, $t1, $obj, $entry]);
});
check($H, 'the audit has the counts and titles, never a question or an answer', function () {
    $log = (string)@file_get_contents(sys_get_temp_dir() . '/cc_audit.log');
    foreach (['course_creator.faqs_drafted', 'course_creator.faq_created'] as $e) { if (strpos($log, $e) === false) { return "no $e"; } }
    foreach (['alarm sounds', 'parking', 'warden counts', 'assembly point'] as $leak) { if (stripos($log, $leak) !== false) { return "the log holds '$leak'"; } }

    return true;
});
check($H, 'throwing the draft away gives its questions back to the waiting list', function () use (&$draftId, $god, $count, $course) {
    set_user($god, ADMIN_GROUP_GODADMIN);
    $GLOBALS['framework']['knowledgeassistant_unanswered_days'] = '30';
    (new CourseCreatorService())->discard($god, $draftId);
    $open = $count("SELECT COUNT(*) FROM aicore_unanswered WHERE course_id = $course AND status = 'open'");
    $drafted = $count("SELECT COUNT(*) FROM aicore_unanswered WHERE draft_id IS NOT NULL");

    return $open === 3 && $drafted === 0 ? true : json_encode([$open, $drafted]);
});
check($H, 'setting questions aside takes them off the page for good, and only those of this course', function () use ($ids, $course, $otherQ, $count) {
    $r = hit('/dismissquestions', [], ['token' => 'tok', 'course_id' => $course, 'q' => [$ids[0], $otherQ]]);
    $page = hit('/show?course_id=' . $course);
    $dismissed = $count("SELECT COUNT(*) FROM aicore_unanswered WHERE status = 'dismissed'");
    $otherStill = $count("SELECT COUNT(*) FROM aicore_unanswered WHERE id = $otherQ AND status = 'open'");

    return $r['status'] === 302 && $dismissed === 1 && $otherStill === 1 && substr_count($page['body'], 'name="q[]"') === 2 ? true : json_encode([$r['status'], $dismissed, $otherStill, substr_count($page['body'], 'name="q[]"')]);
});
check($H, 'with the setting off the course page says nothing is kept, and offers no questions', function () use ($course) {
    $r = hit('/show?course_id=' . $course, ['keep' => 'off']);

    return $r['status'] === 200 && strpos($r['body'], 'is not keeping the questions it could not answer') !== false && substr_count($r['body'], 'name="q[]"') === 0 && strpos($r['body'], 'Draft FAQ answers') === false ? true : $r['status'] . ' ' . substr(strip_tags($r['body']), 0, 300);
});
// ---- answers added to an FAQ that already exists (the "Draft with AI" link inside the FAQ's own list)
$appendTotals = $totals();
check($B, 'answers drafted from an open FAQ are added at the end of that FAQ: no new FAQ, the old entry untouched, the new ones numbered after it', function () use ($builder, $course, $existingCat, $items, $totals, $appendTotals) {
    $oldEntry = Seed::all("SELECT * FROM learning_faq WHERE idCategory = $existingCat ORDER BY idFaq");
    $catBefore = Seed::all("SELECT * FROM learning_faq_cat WHERE idCategory = $existingCat");
    $orgBefore = Seed::all("SELECT * FROM learning_organization WHERE objectType = 'faq' AND idResource = $existingCat");
    $made = $builder->append($course, $existingCat, $items);
    $t = $totals();
    $rows = Seed::all("SELECT sequence FROM learning_faq WHERE idCategory = $existingCat ORDER BY sequence");
    $first = Seed::all("SELECT * FROM learning_faq WHERE idCategory = $existingCat ORDER BY idFaq")[0];

    return $made['items'] === 3 && $made['faq_id'] === $existingCat && $t === [$appendTotals[0], $appendTotals[1] + 3, $appendTotals[2]]
        && array_map(function ($r) { return (int)$r['sequence']; }, $rows) === [1, 2, 3, 4] && $first === $oldEntry[0]
        && $catBefore === Seed::all("SELECT * FROM learning_faq_cat WHERE idCategory = $existingCat") && $orgBefore === Seed::all("SELECT * FROM learning_organization WHERE objectType = 'faq' AND idResource = $existingCat") ? true : json_encode([$made, $t, $appendTotals]);
});
check($B, 'an FAQ of another course cannot be added to', function () use ($builder, $course, $other, $items, $totals, $god) {
    $cat = Seed::insert('learning_faq_cat', ['title' => 'Other FAQ', 'description' => '', 'author' => $god]);
    Seed::insert('learning_organization', ['idParent' => 0, 'path' => '/root/00000009', 'lev' => 1, 'title' => 'Other FAQ', 'objectType' => 'faq', 'idResource' => $cat, 'idCourse' => $other, 'visible' => 1, 'publish_for' => 0, 'ignoreScore' => 1]);
    $t0 = $totals();
    $message = '';
    try { $builder->append($course, $cat, $items); } catch (InvalidArgumentException $e) { $message = $e->getMessage(); }

    return strpos($message, 'not in this course') !== false && $totals() === $t0 ? true : $message;
});
foreach ($servers as $s) { proc_terminate($s); }
finish(__DIR__ . '/out/cc_faq_' . getDatabaseDriver() . '.json');
