<?php

/**
 * Developer test of the skills side of Manager Tools (team matrix, role match, employee page, recommendations) against a real MySQL scratch database.
 * Same stand-ins as integration_mysql.php; the tables of the LMS and of the Talent Marketplace (its real install script) are created here.
 *
 *   MGT_DB_HOST=127.0.0.1 MGT_DB_PORT=3306 MGT_DB_USER=root MGT_DB_PASS= MGT_DB_NAME=mgt_skills_test php plugins/ManagerTools/tests/integration_skills_mysql.php
 */

mb_internal_encoding('UTF-8');
$root = dirname(__DIR__);
spl_autoload_register(static function (string $class) use ($root): void {
    $map = ['Plugin\\ManagerTools\\' => $root . '/src/', 'Plugin\\TalentMarketplace\\' => dirname($root) . '/TalentMarketplace/src/'];
    foreach ($map as $prefix => $dir) {
        if (strpos($class, $prefix) === 0) {
            $file = $dir . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
            if (is_file($file)) {
                require_once $file;
            }
        }
    }
});

mysqli_report(MYSQLI_REPORT_OFF);
$admin = new mysqli(getenv('MGT_DB_HOST') ?: '127.0.0.1', getenv('MGT_DB_USER') ?: 'root', getenv('MGT_DB_PASS') ?: '', '', (int)(getenv('MGT_DB_PORT') ?: 3306));
$name = getenv('MGT_DB_NAME') ?: 'mgt_skills_test';
$admin->query('CREATE DATABASE IF NOT EXISTS `' . $name . '` CHARACTER SET utf8mb4');
$db = new mysqli(getenv('MGT_DB_HOST') ?: '127.0.0.1', getenv('MGT_DB_USER') ?: 'root', getenv('MGT_DB_PASS') ?: '', $name, (int)(getenv('MGT_DB_PORT') ?: 3306));
$db->set_charset('utf8mb4');

function sql_query($sql)
{
    global $db;
    $r = $db->query($sql);
    if ($r === false) {
        throw new RuntimeException('SQL error: ' . $db->error . ' in: ' . $sql);
    }

    return $r;
}
function sql_fetch_assoc($r) { return $r instanceof mysqli_result ? $r->fetch_assoc() : null; }
function sql_fetch_row($r) { return $r instanceof mysqli_result ? $r->fetch_row() : null; }
function sql_escape_string($s) { global $db; return $db->real_escape_string((string)$s); }
function sql_insert_id() { global $db; return $db->insert_id; }
function sql_affected_rows($l = null) { global $db; return $db->affected_rows; }
function sql_get_current_date() { return 'NOW()'; }
function sql_get_limit($count, $offset = 0) { return ' LIMIT ' . (int)$count . ' OFFSET ' . (int)$offset . ' '; }
function sql_column_exists($table, $column): bool
{
    global $db;
    $r = $db->query("SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = '" . $db->real_escape_string($table) . "' AND COLUMN_NAME = '" . $db->real_escape_string($column) . "'");

    return $r && (int)$r->fetch_row()[0] > 0;
}
function getTenantQuery($table, $alias = '')
{
    if (!sql_column_exists($table, 'tenant_id')) {
        return '';
    }
    $p = $alias ? rtrim($alias, '.') . '.' : '';
    $t = \Plugin\TalentMarketplace\Support\TenantScope::id();

    return $t === 0 ? " AND {$p}tenant_id IS NULL " : " AND {$p}tenant_id = {$t} ";
}
class Lang { public static function get() { return 'english'; } }

$failures = 0;
function check(string $what, bool $ok, $detail = ''): void
{
    global $failures;
    if (!$ok) {
        ++$failures;
        echo 'FAIL: ' . $what . ($detail !== '' ? ' (' . (is_string($detail) ? $detail : json_encode($detail)) . ')' : '') . "\n";
    } else {
        echo 'ok: ' . $what . "\n";
    }
}

// ---- tables ----------------------------------------------------------------------------------------
$tmTables = 'tm_invitation, tm_key_role, tm_readiness, tm_consent, tm_explanation, tm_plan_item, tm_skill_map, tm_application_event, tm_application, tm_opportunity_competence, tm_opportunity';
$schema = <<<SQL
DROP TABLE IF EXISTS mgt_assignment, mgt_manager, $tmTables,
  core_user, core_group, core_group_members, core_fncrole_lang, core_fncrole_competence, learning_competence, learning_competence_lang, learning_competence_user,
  learning_competence_course, learning_course, learning_courseuser, core_user_skill, core_user_career_pref, core_user_time_tracking, learning_certificate,
  learning_certificate_assign, learning_course_recommendations;
CREATE TABLE core_user (idst INT PRIMARY KEY, userid VARCHAR(255), firstname VARCHAR(255), lastname VARCHAR(255), email VARCHAR(255), tenant_id INT NULL, valid TINYINT DEFAULT 1);
CREATE TABLE core_group (idst INT PRIMARY KEY, groupid VARCHAR(255));
CREATE TABLE core_group_members (idst INT, idstMember INT, filter VARCHAR(50) DEFAULT '');
CREATE TABLE core_fncrole_lang (id INT AUTO_INCREMENT PRIMARY KEY, id_fncrole INT, lang_code VARCHAR(50), name VARCHAR(255), description TEXT, tenant_id INT NULL);
CREATE TABLE core_fncrole_competence (id INT AUTO_INCREMENT PRIMARY KEY, id_fncrole INT, id_competence INT, score INT, expiration INT);
CREATE TABLE learning_competence (id_competence INT AUTO_INCREMENT PRIMARY KEY, id_category INT DEFAULT 0, type VARCHAR(10) DEFAULT 'score', score FLOAT DEFAULT 0, typology VARCHAR(20) DEFAULT '', expiration INT DEFAULT 0, tenant_id INT NULL);
CREATE TABLE learning_competence_lang (id INT AUTO_INCREMENT PRIMARY KEY, id_competence INT, lang_code VARCHAR(50), name VARCHAR(255), description TEXT);
CREATE TABLE learning_competence_user (id INT AUTO_INCREMENT PRIMARY KEY, id_competence INT, id_user INT, score_got FLOAT, last_assign_date DATETIME NULL);
CREATE TABLE learning_competence_course (id INT AUTO_INCREMENT PRIMARY KEY, id_competence INT, id_course INT, score FLOAT DEFAULT 0, retraining TINYINT DEFAULT 0);
CREATE TABLE learning_course (idCourse INT AUTO_INCREMENT PRIMARY KEY, name VARCHAR(255), code VARCHAR(50), status INT DEFAULT 2, tenant_id INT NULL);
CREATE TABLE learning_courseuser (idUser INT, idCourse INT, status INT DEFAULT 0, date_inscr DATETIME NULL, date_first_access DATETIME NULL, date_complete DATETIME NULL);
CREATE TABLE core_user_skill (id INT AUTO_INCREMENT PRIMARY KEY, user_idst INT, skill_name VARCHAR(150), skill_level VARCHAR(20) DEFAULT 'intermediate', want_to_develop TINYINT DEFAULT 0, source VARCHAR(20) DEFAULT 'manual');
CREATE TABLE core_user_career_pref (id INT AUTO_INCREMENT PRIMARY KEY, user_idst INT, desired_role VARCHAR(255), desired_department VARCHAR(255), learning_goals TEXT);
CREATE TABLE core_user_time_tracking (id INT AUTO_INCREMENT PRIMARY KEY, useridst INT, `date` DATE, time_spent INT);
CREATE TABLE learning_certificate (id_certificate INT PRIMARY KEY, name VARCHAR(255), tenant_id INT NULL);
CREATE TABLE learning_certificate_assign (id INT AUTO_INCREMENT PRIMARY KEY, id_certificate INT, id_course INT, id_user INT, on_date DATETIME NULL);
CREATE TABLE learning_course_recommendations (id INT AUTO_INCREMENT PRIMARY KEY, recommender_id INT, user_id INT, course_id INT, status VARCHAR(10) DEFAULT 'pending', created_at DATETIME DEFAULT CURRENT_TIMESTAMP);
SQL;
foreach (array_filter(array_map('trim', explode(';', $schema))) as $statement) {
    sql_query($statement);
}
foreach ([dirname($root) . '/TalentMarketplace/db/mysqli/install.sql', $root . '/db/mysqli/install.sql'] as $file) {
    foreach (array_filter(array_map('trim', explode(';', file_get_contents($file)))) as $statement) {
        $statement = trim(preg_replace('/^--.*$/m', '', $statement));
        if ($statement !== '') {
            sql_query($statement);
        }
    }
}
check('the tables are made (Talent Marketplace and Manager Tools install scripts)', true);

// ---- data -------------------------------------------------------------------------------------------
$u = static function (int $id, string $first, string $last, ?int $tenant = null): void {
    sql_query("INSERT INTO core_user (idst, userid, firstname, lastname, email, tenant_id, valid) VALUES ($id, '/" . strtolower($first) . "', '$first', '$last', '" . strtolower($first) . "@x.test', " . ($tenant === null ? 'NULL' : $tenant) . ', 1)');
};
$u(101, 'Ada', 'Obi');        // the manager
$u(102, 'Bola', 'Eze');       // credit analyst
$u(103, 'Chidi', 'Nwosu');    // credit analyst
$u(104, 'Dayo', 'Ade');       // risk officer
$u(105, 'Emeka', 'Obi');      // no role
$u(201, 'Hauwa', 'Musa', 7);  // another company
sql_query("INSERT INTO core_group (idst, groupid) VALUES (700, '/fncroles/analyst'), (701, '/fncroles/riskofficer')");
sql_query("INSERT INTO core_fncrole_lang (id_fncrole, lang_code, name, tenant_id) VALUES (700, 'english', 'Credit analyst', NULL), (701, 'english', 'Risk officer', NULL)");
sql_query("INSERT INTO core_group_members (idst, idstMember) VALUES (700, 102), (700, 103), (701, 104)");
sql_query("INSERT INTO learning_competence (id_competence, tenant_id) VALUES (1, NULL), (2, NULL), (3, NULL)");
sql_query("INSERT INTO learning_competence_lang (id_competence, lang_code, name) VALUES (1, 'english', 'Credit analysis'), (2, 'english', 'Data protection'), (3, 'english', 'Risk reporting')");
sql_query("INSERT INTO core_fncrole_competence (id_fncrole, id_competence, score) VALUES (700, 1, 80), (700, 2, 60), (701, 2, 60), (701, 3, 50)");
sql_query("INSERT INTO learning_competence_user (id_competence, id_user, score_got, last_assign_date) VALUES (1, 102, 85, NOW()), (2, 102, 55, NOW()), (1, 103, 50, NOW()), (2, 104, 70, NOW())");
sql_query("INSERT INTO core_user_skill (user_idst, skill_name, skill_level) VALUES (103, 'Data protection', 'advanced'), (104, 'Risk reporting', 'expert')");
sql_query("INSERT INTO tm_consent (tenant_id, id_user, consent_at) VALUES (0, 103, NOW())");   // Chidi agreed to share; Dayo did not
sql_query("INSERT INTO learning_course (idCourse, name, code, status, tenant_id) VALUES (900, 'Credit analysis essentials', 'CA1', 2, NULL), (901, 'Data protection basics', 'DP1', 2, NULL), (902, 'Old credit course', 'CA0', 0, NULL), (903, 'Foreign course', 'X', 2, 7)");
sql_query("INSERT INTO learning_competence_course (id_competence, id_course, score) VALUES (1, 900, 80), (2, 901, 60), (1, 902, 80)");
$now = strtotime('2026-11-04 12:00:00');
$day = static function (int $ago) use ($now): string { return gmdate('Y-m-d', $now - $ago * 86400); };
sql_query("INSERT INTO core_user_time_tracking (useridst, `date`, time_spent) VALUES (102, '" . $day(1) . "', 3600), (102, '" . $day(0) . "', 7200), (102, '" . $day(120) . "', 1800), (103, '" . $day(2) . "', 600)");
sql_query("INSERT INTO learning_courseuser (idUser, idCourse, status, date_inscr, date_first_access, date_complete) VALUES (102, 900, 1, '2026-10-01', '2026-10-02', NULL), (102, 901, 2, '2026-01-10', '2026-01-11', '2026-02-01'), (102, 902, 2, '2024-01-10', '2024-01-11', '2024-02-01'), (103, 901, 0, '2026-10-20', NULL, NULL)");
sql_query("INSERT INTO learning_certificate (id_certificate, name, tenant_id) VALUES (1, 'Data protection certificate', NULL)");
sql_query("INSERT INTO learning_certificate_assign (id_certificate, id_course, id_user, on_date) VALUES (1, 901, 102, '2026-02-01')");
sql_query("INSERT INTO learning_course_recommendations (recommender_id, user_id, course_id, status) VALUES (101, 102, 900, 'rejected'), (101, 102, 901, 'accepted')");

use Plugin\ManagerTools\Employee\EmployeePage;
use Plugin\ManagerTools\Recommend\Recommendations;
use Plugin\ManagerTools\Skills\Explain;
use Plugin\ManagerTools\Skills\RoleMatch;
use Plugin\ManagerTools\Skills\SkillsService;
use Plugin\ManagerTools\Skills\TeamMatrix;
use Plugin\ManagerTools\Support\Audit;
use Plugin\ManagerTools\Team\Assignments;
use Plugin\ManagerTools\Team\ManagerRepository;
use Plugin\ManagerTools\Team\TeamResolver;
use Plugin\TalentMarketplace\Support\Settings as TalentSettings;
use Plugin\TalentMarketplace\Support\TenantScope;

TenantScope::$override = 0;
TalentSettings::$override = [];                       // the defaults of the Talent Marketplace
\Plugin\ManagerTools\Support\Settings::$override = [];  // the defaults of this plugin
TeamResolver::$expand = static function (array $ids): array { return $ids; };
$events = [];
Audit::$sink = static function (string $type, string $summary, array $context, array $related) use (&$events): void {
    $events[] = ['type' => $type, 'context' => $context, 'related' => $related];
};
$repo = new ManagerRepository();
$assign = new Assignments($repo);
$assign->addManager(1, 101);
$assign->saveSelection(1, 101, [102, 103, 104, 105]);
$team = (new TeamResolver($repo))->usersOf(101);
check('the team is the four people', $team === [102, 103, 104, 105], $team);

// ---- the state of one requirement --------------------------------------------------------------------
$row = static function (string $status, string $evidence, string $reason, ?float $need, ?float $have): array {
    return ['status' => $status, 'evidence' => $evidence, 'reason' => $reason, 'need' => $need, 'have' => $have];
};
check('state: verified and enough is met', SkillsService::stateOf($row('met_verified', 'verified', 'earned', 80, 90), 75) === 'met');
check('state: declared at the right level is "self"', SkillsService::stateOf($row('met_self', 'self', 'self_declared', 60, 0.8), 75) === 'self');
check('state: 75 percent of the level or more, verified, is close', SkillsService::stateOf($row('gap', 'verified', 'score_too_low', 80, 60), 75) === 'close');
check('state: below that share is a gap', SkillsService::stateOf($row('gap', 'verified', 'score_too_low', 80, 59), 75) === 'gap');
check('state: the close share can be changed', SkillsService::stateOf($row('gap', 'verified', 'score_too_low', 80, 48), 60) === 'close' && SkillsService::stateOf($row('gap', 'verified', 'score_too_low', 80, 48), 75) === 'gap');
check('state: an expired result is a gap, never close', SkillsService::stateOf($row('gap', 'verified', 'expired', 80, 79), 75) === 'gap');
check('state: a self-declared level that is too low is a gap', SkillsService::stateOf($row('gap', 'self', 'level_too_low', 60, 0.4), 75) === 'gap');
check('state: no information is unknown, not a gap', SkillsService::stateOf($row('unknown', 'none', 'no_information', 80, null), 75) === 'unknown');

// ---- the team matrix ---------------------------------------------------------------------------------
$matrix = (new TeamMatrix())->build($team);
$byName = [];
foreach ($matrix['rows'] as $r) {
    $byName[$r['name']] = $r;
}
check('matrix: one column for each skill a role of the team asks for', array_column($matrix['columns'], 'id') !== [] && count($matrix['columns']) === 3 && !array_diff(array_column($matrix['columns'], 'id'), [1, 2, 3]), $matrix['columns']);
check('matrix: a verified level that is enough is met; 55 of 60 is close', ($byName['Bola Eze']['cells'][1] ?? '') === 'met' && ($byName['Bola Eze']['cells'][2] ?? '') === 'close', $byName['Bola Eze']['cells']);
check('matrix: 50 of 80 is a gap; a skill the person agreed to share counts as declared', ($byName['Chidi Nwosu']['cells'][1] ?? '') === 'gap' && ($byName['Chidi Nwosu']['cells'][2] ?? '') === 'self', $byName['Chidi Nwosu']['cells']);
check('matrix: a skill the person did not agree to share is NOT used (unknown, not met)', ($byName['Dayo Ade']['cells'][3] ?? '') === 'unknown' && ($byName['Dayo Ade']['cells'][2] ?? '') === 'met', $byName['Dayo Ade']['cells']);
check('matrix: a person with no company role has no cells and is counted in the set-up', $byName['Emeka Obi']['cells'] === [] && $matrix['setup']['people_without_role'] === 1);
check('matrix: only the skills of the person\'s own roles are asked (Dayo is not asked for credit analysis)', !array_key_exists(1, $byName['Dayo Ade']['cells']));
check('matrix: people who need attention come first', in_array($matrix['rows'][0]['name'], ['Bola Eze', 'Chidi Nwosu'], true) && $matrix['rows'][0]['attention'] === 1 && end($matrix['rows'])['attention'] === 0);
check('matrix: summary counts', $matrix['summary']['people'] === 4 && $matrix['summary']['with_attention'] === 2 && $matrix['summary']['totals']['gap'] === 1 && $matrix['summary']['totals']['close'] === 1, $matrix['summary']);
check('matrix: nobody outside the list is shown', count($matrix['rows']) === 4 && !isset($byName['Hauwa Musa']));
sql_query("INSERT INTO core_fncrole_competence (id_fncrole, id_competence, score) SELECT 700, 1, 80 WHERE 1 = 0");
sql_query("INSERT INTO core_group (idst, groupid) VALUES (702, '/fncroles/empty')");
sql_query("INSERT INTO core_fncrole_lang (id_fncrole, lang_code, name, tenant_id) VALUES (702, 'english', 'Intern', NULL)");
sql_query("INSERT INTO core_group_members (idst, idstMember) VALUES (702, 105)");
$matrix = (new TeamMatrix())->build($team);
check('matrix: a role that asks for nothing is named in the set-up', $matrix['setup']['roles_without_requirements'] === ['Intern'] && $matrix['setup']['people_without_role'] === 0, $matrix['setup']);

// ---- role match --------------------------------------------------------------------------------------
$result = (new RoleMatch())->rank(700, $team);
$rows = [];
foreach ($result['rows'] as $r) {
    $rows[$r['name']] = $r;
}
check('role match: ranked by what is confirmed, best first', array_column($result['rows'], 'name') === ['Bola Eze', 'Chidi Nwosu', 'Dayo Ade', 'Emeka Obi'], array_column($result['rows'], 'name'));
check('role match: Bola 95-95 (one verified, one close)', $rows['Bola Eze']['confirmed'] === 95 && $rows['Bola Eze']['potential'] === 95, [$rows['Bola Eze']['confirmed'], $rows['Bola Eze']['potential']]);
check('role match: Chidi 56 (a gap and a declared skill, which counts half)', $rows['Chidi Nwosu']['confirmed'] === 56, $rows['Chidi Nwosu']['confirmed']);
check('role match: a person with unknowns has a range', $rows['Dayo Ade']['confirmed'] === 50 && $rows['Dayo Ade']['potential'] === 75, [$rows['Dayo Ade']['confirmed'], $rows['Dayo Ade']['potential']]);
check('role match: a person with nothing recorded is included, with a range from 0', $rows['Emeka Obi']['confirmed'] === 0 && $rows['Emeka Obi']['potential'] === 50);
check('role match: ranks run 1 to 4', array_column($result['rows'], 'rank') === [1, 2, 3, 4]);
check('role match: who holds the role already is said', $rows['Bola Eze']['holds_role'] === true && $rows['Dayo Ade']['holds_role'] === false);
check('role match: the reason is in words and names the facts', strpos($rows['Bola Eze']['text'], 'Bola') === 0 && strpos($rows['Dayo Ade']['text'], 'missing data, not a lack of skill') !== false, $rows['Dayo Ade']['text']);
check('role match: a role of another company or nonsense is not found', (new RoleMatch())->rank(99999, $team) === null && (new RoleMatch())->rank(101, $team) === null);
check('role match: only the people given are ranked', count($result['rows']) === 4);

// ---- the explanation ---------------------------------------------------------------------------------
check('explain: nothing listed', strpos(Explain::match('Bola', [], 'Intern'), 'no listed skills') !== false);
$text = Explain::match('Chidi', (new SkillsService())->assess(103, (new SkillsService())->requirements([700])), 'Credit analyst');
check('explain: declared, not verified, and below the level', strpos($text, 'lists Data protection') !== false && strpos($text, 'Below the level the role needs: Credit analysis') !== false, $text);

// ---- the employee page -------------------------------------------------------------------------------
$page = (new EmployeePage())->build(102, $now);
check('page: the person, the role', $page['person']['name'] === 'Bola Eze' && $page['roles'] === ['Credit analyst']);
check('page: skills against the role, with a summary', $page['skills_summary']['met'] === 1 && $page['skills_summary']['by_state']['close'] === 1 && $page['skills_summary']['total'] === 2, $page['skills_summary']);
check('page: learning time of the last 90 days (3600 + 7200, not the 120-day-old one)', $page['hours']['seconds'] === 10800 && $page['hours']['days'] === 90, $page['hours']);
check('page: a shorter window counts less', (new EmployeePage())->seconds(102, 0, $now) === 7200 && (new EmployeePage())->seconds(102, 1, $now) === 10800 && (new EmployeePage())->seconds(102, 365, $now) === 12600);
check('page: courses in progress and completed (this year / in all)', count($page['courses']['in_progress']) === 1 && $page['courses']['in_progress'][0]['name'] === 'Credit analysis essentials' && $page['courses']['completed_year'] === 1 && $page['courses']['completed_total'] === 2, $page['courses']);
check('page: certificates', count($page['certificates']) === 1 && $page['certificates'][0]['name'] === 'Data protection certificate' && $page['certificates'][0]['on'] === '2026-02-01');
check('page: recommendations with their status (rejected = not interested)', array_column($page['recommendations'], 'status', 'course') === ['Credit analysis essentials' => 'rejected', 'Data protection basics' => 'accepted'] || array_column($page['recommendations'], 'status', 'course') === ['Data protection basics' => 'accepted', 'Credit analysis essentials' => 'rejected'], $page['recommendations']);
check('page: badges are not offered when Gamification is not there', $page['badges'] === ['available' => false, 'items' => []]);
check('page: the managers of the person', $page['managers'] === ['Ada Obi'], $page['managers']);
check('page: a person who did not agree to share has that said', $page['shared'] === false && (new EmployeePage())->build(103, $now)['shared'] === true);
check('page: no role, no skills, no failure', (new EmployeePage())->build(105, $now)['skills'] === []);

// ---- recommendations ---------------------------------------------------------------------------------
$rec = new Recommendations();
$sug = $rec->suggestionsFor(103, [1, 2]);
check('suggestions: courses linked to the competence, open ones only', array_column($sug[1] ?? [], 'id_course') === [900] && !in_array(902, array_column($sug[1] ?? [], 'id_course'), true), $sug);
check('suggestions: a course the person is already enrolled in is left out', !isset($sug[2]), $sug);
check('suggestions: a course of another company is never offered', !in_array(903, array_merge(...array_map(static function ($c) { return array_column($c, 'id_course'); }, $sug ?: [[]])), true));
$added = [];
Recommendations::$adder = static function (int $manager, array $users, array $courses) use (&$added): bool {
    $added[] = [$manager, $users, $courses];

    return true;
};
$r = $rec->recommend(101, 103, [900]);
check('recommend: a manager recommends a course to a person of their team', $r['ok'] && $added === [[101, [103], [900]]], $r);
check('recommend: it is written to the audit log (counts and people, no words)', in_array('manager_tools.course_recommended', array_column($events, 'type'), true));
$r = $rec->recommend(101, 201, [900]);
check('recommend: not to a person outside the team (another company)', !$r['ok'] && count($added) === 1, $r);
$r = $rec->recommend(101, 102, [900, 903]);
check('recommend: not a course of another company', !$r['ok'] && count($added) === 1, $r);
$r = $rec->recommend(101, 102, [902]);
check('recommend: not a closed course', !$r['ok'] && count($added) === 1, $r);
$r = $rec->recommend(101, 102, []);
check('recommend: at least one course', !$r['ok']);
$r = $rec->recommend(102, 103, [900]);
check('recommend: a person who is not a manager cannot recommend', !$r['ok'] && count($added) === 1);
$r = $rec->recommend(101, 101, [900]);
check('recommend: not to oneself', !$r['ok'] && count($added) === 1);
Recommendations::$adder = static function (): bool { return false; };
$r = $rec->recommend(101, 104, [901]);
check('recommend: when the recommendation plugin adds nothing (already enrolled) it is said', !$r['ok'] && strpos($r['message'], 'already be enrolled') !== false);

echo $failures === 0 ? "\nall checks passed\n" : "\n$failures check(s) FAILED\n";
exit($failures === 0 ? 0 : 1);
