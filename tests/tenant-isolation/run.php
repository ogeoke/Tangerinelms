<?php
/**
 * Tenant isolation tests: people of test client A try to read or change records of test client B by id.
 * Every test ends as BLOCKED (good), LEAK (client B's data was read or changed) or UNCLEAR (the request itself did not work,
 * see the control). Writes out/report.json and out/report.md.
 *
 * Needs setup.php first. Changes only the invented data of the two test clients, and puts back what it can.
 * Run with the Laragon PHP:  C:/laragon/bin/php/php-8.3.36-Win32-vs16-x64/php.exe tests/tenant-isolation/run.php
 */
require __DIR__ . '/lib.php';

$f = ti_fixture();
$A = $f['tenants']['a'];
$B = $f['tenants']['b'];
$results = [];

function result(string $id, string $title, string $verdict, string $evidence, string $severity = 'high'): void
{
    global $results;
    $results[] = compact('id', 'title', 'verdict', 'evidence', 'severity');
    printf("%-7s %-4s %s\n          %s\n", $verdict, $id, $title, $evidence);
}

/** the LMS locks sign-ins from one address after a few failures; the tests sign in several times, so the counter is cleared first */
function clear_login_lock(): void
{
    ti_db()->query("DELETE FROM core_rate_limit WHERE scope = 'login' AND ip IN ('127.0.0.1', '::1')");
}

function signed_in(array $tenant, string $role): TiBrowser
{
    clear_login_lock();
    $b = new TiBrowser($tenant['label'] . ' ' . $role);
    if (!$b->login($tenant[$role]['username'], $tenant[$role]['password'], (string) $tenant['orgId'])) {
        throw new RuntimeException("Could not sign in as the $role of tenant {$tenant['label']}");
    }

    return $b;
}

function token_of(TiBrowser $b): string
{
    $page = $b->get('appCore/index.php?r=adm/usermanagement/show');
    $t = TiBrowser::token($page['body']);
    if (!$t) {
        throw new RuntimeException('No form token on the user management page');
    }

    return $t;
}

$old = ti_set_instance('cloud');
try {
    $adminA = signed_in($A, 'admin');
    $tok = token_of($adminA);

    // ---------------------------------------------------------------- reading
    // R1: the edit form of a course, by id
    $own = $adminA->get('appLms/index.php?r=alms/course/modcourse&id_course=' . $A['course']);
    $other = $adminA->get('appLms/index.php?r=alms/course/modcourse&id_course=' . $B['course']);
    if (strpos($own['body'], 'zz Tenant A secret course') === false) {
        result('R1', "Open another client's course in the course editor", 'UNCLEAR', 'Control failed: the admin could not open its own course either.');
    } elseif (strpos($other['body'], 'zz Tenant B secret course') !== false) {
        result('R1', "Open another client's course in the course editor", 'LEAK', "Client A's admin sees client B's course name and settings in the edit form (alms/course/modcourse&id_course=" . $B['course'] . ').');
    } else {
        result('R1', "Open another client's course in the course editor", 'BLOCKED', "Client B's course was not shown.");
    }

    // R2: the members of a group, by id
    $own = $adminA->get('appCore/ajax.adm_server.php?r=adm/groupmanagement/getusertabledata&id_group=' . $A['group']);
    $other = $adminA->get('appCore/ajax.adm_server.php?r=adm/groupmanagement/getusertabledata&id_group=' . $B['group']);
    if (strpos($own['body'], $A['victim']['username']) === false) {
        result('R2', "List the members of another client's group", 'UNCLEAR', 'Control failed: the admin could not list its own group either (' . substr(strip_tags($own['body']), 0, 120) . ').');
    } elseif (strpos($other['body'], $B['victim']['username']) !== false) {
        result('R2', "List the members of another client's group", 'LEAK', "Client A's admin gets the names and usernames of client B's group members (groupmanagement/getusertabledata&id_group=" . $B['group'] . ').');
    } else {
        result('R2', "List the members of another client's group", 'BLOCKED', "Client B's members were not listed.");
    }

    // R3: a forged tenant cookie (the tenant used to be read from an unsigned cookie)
    $learnerA = signed_in($A, 'learner');
    $learnerA->setCookie('tenant_data', (string) $B['orgId']);
    $page = $learnerA->get('appLms/index.php?r=lms/mycourses/show');
    preg_match('/<title>([^<]*)/', $page['body'], $m);
    if (strpos($page['body'], 'zz Tenant B secret course') !== false || strpos($m[1] ?? '', 'Test B') !== false) {
        result('R3', 'Switch to another client with a forged tenant cookie', 'LEAK', 'With tenant_data=' . $B['orgId'] . ' the learner of A sees client B (page title "' . trim($m[1] ?? '') . '").');
    } else {
        result('R3', 'Switch to another client with a forged tenant cookie', 'BLOCKED', 'The forged cookie was ignored (page title "' . trim($m[1] ?? '') . '").');
    }

    // ---------------------------------------------------------------- learner actions
    // W8: a learner of A enrols in a course of B. Control: a course of A open for self-enrolment, made here.
    ti_db()->query("INSERT INTO learning_course (idCategory, code, name, status, course_type, create_date, can_subscribe, subscribe_method, selling, tenant_id)
        VALUES (0, '" . strtoupper(TI_PREFIX) . "OPEN', 'zz Tenant A open course', 2, 'elearning', NOW(), 1, 2, 0, {$A['orgId']})");
    $openA = (int) ti_db()->insert_id;
    $learnerA = signed_in($A, 'learner');
    $enrol = static function (int $course) use ($learnerA) {
        $tok = TiBrowser::token($learnerA->get('appLms/index.php?r=lms/catalog/show')['body']) ?? '';
        $learnerA->post('appLms/index.php?r=lms/catalog/subscribeToCourse&id_course=' . $course, ['authentic_request' => $tok]);

        return (int) ti_one('SELECT COUNT(*) FROM learning_courseuser WHERE idUser = ' . $GLOBALS['A']['learner']['idst'] . ' AND idCourse = ' . $course) > 0;
    };
    if (!$enrol($openA)) {
        result('W8', "A learner enrols in another client's course", 'UNCLEAR', 'Control failed: the learner could not enrol in an open course of its own client either.');
    } elseif ($enrol($B['course'])) {
        result('W8', "A learner enrols in another client's course", 'LEAK', "Client A's learner was enrolled in client B's course (lms/catalog/subscribeToCourse).");
        ti_db()->query('DELETE FROM learning_courseuser WHERE idUser = ' . $A['learner']['idst'] . ' AND idCourse = ' . $B['course']);
    } else {
        result('W8', "A learner enrols in another client's course", 'BLOCKED', 'Enrolled in an open course of its own client, refused on the other client.');
    }
    ti_db()->query('DELETE FROM learning_courseuser WHERE idCourse = ' . $openA);
    ti_db()->query('DELETE FROM learning_course WHERE idCourse = ' . $openA);

    // ---------------------------------------------------------------- changing (only the invented records of the test clients)
    // Each test first does the same action on client A's own record (the control, then undone). Only when that works does
    // "BLOCKED" on client B mean the client boundary held, and not that the admin may not do the action at all.
    $adminA = signed_in($A, 'admin');
    $tok = token_of($adminA);
    $e = static fn ($s) => ti_db()->real_escape_string((string) $s);

    $write = static function (string $id, string $title, callable $act, callable $changed, callable $undo, string $leakText, string $severity = 'high') use ($A, $B) {
        $act($A);
        if (!$changed($A)) {
            result($id, $title, 'UNCLEAR', 'Control failed: the admin could not do this on its own client either, so the test says nothing.', $severity);

            return;
        }
        $undo($A);
        $act($B);
        if ($changed($B)) {
            result($id, $title, 'LEAK', $leakText, $severity);
            $undo($B);
        } else {
            result($id, $title, 'BLOCKED', 'Worked on its own client, refused on the other client.', $severity);
        }
    };

    // W1: suspend a user
    $write('W1', 'Suspend a user of another client (bulk action)',
        fn ($t) => $adminA->post('appCore/ajax.adm_server.php?r=adm/usermanagement/multisuspend', ['users' => $t['victim']['idst'], 'action' => 0, 'authentic_request' => $tok]),
        fn ($t) => (int) ti_one('SELECT valid FROM core_user WHERE idst = ' . $t['victim']['idst']) === 0,
        fn ($t) => ti_db()->query('UPDATE core_user SET valid = 1 WHERE idst = ' . $t['victim']['idst']),
        "Client A's admin suspended client B's user (usermanagement/multisuspend).");

    // W2: give a user a new password (the hash before is kept to see the change)
    $hash = [];
    $write('W2', 'Reset the password of a user of another client (bulk action)',
        function ($t) use ($adminA, $tok, &$hash) {
            $hash[$t['label']] = (string) ti_one('SELECT pass FROM core_user WHERE idst = ' . $t['victim']['idst']);
            $adminA->post('appCore/ajax.adm_server.php?r=adm/usermanagement/multigenpwd', ['users' => $t['victim']['idst'], 'authentic_request' => $tok]);
        },
        function ($t) use (&$hash) { return (string) ti_one('SELECT pass FROM core_user WHERE idst = ' . $t['victim']['idst']) !== $hash[$t['label']]; },
        function ($t) use (&$hash, $e) { ti_db()->query("UPDATE core_user SET pass = '" . $e($hash[$t['label']]) . "' WHERE idst = " . $t['victim']['idst']); },
        "Client A's admin replaced the password of client B's user (usermanagement/multigenpwd).", 'critical');

    // W3: rename a group
    $gname = [];
    $write('W3', 'Rename a group of another client',
        function ($t) use ($adminA, $tok, &$gname) {
            $gname[$t['label']] = (string) ti_one('SELECT groupid FROM core_group WHERE idst = ' . $t['group']);
            $adminA->post('appCore/ajax.adm_server.php?r=adm/groupmanagement/moddata&id=' . $t['group'], ['groupid' => TI_PREFIX . 'renamed', 'description' => 'renamed by the test', 'type' => 'free', 'authentic_request' => $tok]);
        },
        function ($t) use (&$gname) { return (string) ti_one('SELECT groupid FROM core_group WHERE idst = ' . $t['group']) !== $gname[$t['label']]; },
        function ($t) use (&$gname, $e) { ti_db()->query("UPDATE core_group SET groupid = '" . $e($gname[$t['label']]) . "' WHERE idst = " . $t['group']); },
        "Client A's admin renamed client B's group (groupmanagement/moddata).");

    // W4: remove an enrolment
    $write('W4', 'Remove a learner of another client from a course',
        fn ($t) => $adminA->post('appLms/ajax.adm_server.php?r=alms/subscription/del&id_course=' . $t['course'] . '&id_user=' . $t['learner']['idst'], ['authentic_request' => $tok]),
        fn ($t) => (int) ti_one('SELECT COUNT(*) FROM learning_courseuser WHERE idUser = ' . $t['learner']['idst'] . ' AND idCourse = ' . $t['course']) === 0,
        fn ($t) => ti_db()->query("INSERT INTO learning_courseuser (idUser, idCourse, edition_id, level, status, waiting, date_inscr, tenant_id) VALUES ({$t['learner']['idst']}, {$t['course']}, 0, 3, 0, 0, NOW(), {$t['orgId']})"),
        "Client A's admin removed client B's learner from client B's course (alms/subscription/del).");

    // W5: copy a course (a copy would carry the other client's content into A)
    $copies = static fn ($t) => (int) ti_one("SELECT COUNT(*) FROM learning_course WHERE name LIKE '%zz Tenant {$t['label']} secret course%'");
    $write('W5', 'Copy a course of another client',
        fn ($t) => $adminA->post('appLms/ajax.adm_server.php?r=alms/course/dupcourse', ['id_course' => $t['course'], 'confirm' => 1, 'authentic_request' => $tok]),
        fn ($t) => $copies($t) > 1,
        fn ($t) => ti_db()->query("DELETE FROM learning_course WHERE name LIKE '%zz Tenant {$t['label']} secret course%' AND idCourse <> " . $t['course']),
        "Client A's admin made a copy of client B's course, with its content (alms/course/dupcourse).");

    // W6 and W7 delete: the control deletes a spare record of A made here; the attack, client B's own test record
    $spareCourse = static function ($t) {
        ti_db()->query("INSERT INTO learning_course (idCategory, code, name, status, course_type, create_date, can_subscribe, subscribe_method, tenant_id)
            VALUES (0, '" . strtoupper(TI_PREFIX) . "SPARE', 'zz spare course', 2, 'elearning', NOW(), 0, 0, {$t['orgId']})");
        $id = (int) ti_db()->insert_id;
        ti_db()->query("INSERT INTO core_admin_course (idst_user, type_of_entry, id_entry) VALUES ({$t['admin']['idst']}, 'course', $id)");

        return $id;
    };
    $target = ['A' => $spareCourse($A), 'B' => $B['course']];
    $write('W6', 'Delete a course of another client',
        fn ($t) => $adminA->post('appLms/ajax.adm_server.php?r=alms/course/delcourse&confirm=1&id_course=' . $target[$t['label']], ['authentic_request' => $tok]),
        fn ($t) => (int) ti_one('SELECT COUNT(*) FROM learning_course WHERE idCourse = ' . $target[$t['label']]) === 0,
        fn ($t) => null,
        "Client A's admin deleted client B's course (alms/course/delcourse).", 'critical');

    $spareGroup = static function ($t) {
        ti_db()->query('INSERT INTO core_st () VALUES ()');
        $id = (int) ti_db()->insert_id;
        ti_db()->query("INSERT INTO core_group (idst, groupid, description, hidden, type) VALUES ($id, '/" . TI_PREFIX . "spare', 'spare', 'false', 'free')");
        ti_db()->query("INSERT INTO core_admin_tree (idst, idstAdmin) VALUES ('$id', '{$t['admin']['idst']}')");

        return $id;
    };
    $gtarget = ['A' => $spareGroup($A), 'B' => $B['group']];
    $write('W7', 'Delete a group of another client',
        fn ($t) => $adminA->post('appCore/ajax.adm_server.php?r=adm/groupmanagement/del&id=' . $gtarget[$t['label']], ['authentic_request' => $tok]),
        fn ($t) => (int) ti_one('SELECT COUNT(*) FROM core_group WHERE idst = ' . $gtarget[$t['label']]) === 0,
        fn ($t) => null,
        "Client A's admin deleted client B's group (groupmanagement/del).");

    // the second set: users, org chart, dashboards, reports, certificates, e-mail templates, AI chat, settings,
    // catalogue, messages, API single sign-on, plugins switched off per client
    require __DIR__ . '/run_more.php';
    // sign-in on a client's own address (subdomain): two .env keys are changed for these tests only
    require __DIR__ . '/run_subdomain.php';
} finally {
    ti_restore_instance($old);
    clear_login_lock();
}

$counts = array_count_values(array_column($results, 'verdict'));
$summary = sprintf('%d tests: %d blocked, %d leak, %d unclear', count($results), $counts['BLOCKED'] ?? 0, $counts['LEAK'] ?? 0, $counts['UNCLEAR'] ?? 0) . ', ' . ($counts['NO ACCESS'] ?? 0) . ' no access';
echo "\n$summary\n";
if (!is_dir(TI_DIR . '/out')) {
    mkdir(TI_DIR . '/out', 0775, true);
}
file_put_contents(TI_DIR . '/out/report.json', json_encode(['run_at' => date('c'), 'summary' => $summary, 'results' => $results], JSON_PRETTY_PRINT));
$md = "# Tenant isolation test run, " . date('Y-m-d H:i') . "\n\n$summary\n\n| Test | What client A tried on client B | Result | Evidence |\n|---|---|---|---|\n";
foreach ($results as $r) {
    $md .= "| {$r['id']} | {$r['title']} | {$r['verdict']} | " . str_replace('|', '/', $r['evidence']) . " |\n";
}
file_put_contents(TI_DIR . '/out/report.md', $md);
exit(($counts['LEAK'] ?? 0) > 0 ? 1 : 0);
