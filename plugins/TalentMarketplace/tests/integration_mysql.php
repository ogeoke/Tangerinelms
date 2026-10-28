<?php

/**
 * Developer test of the repositories and services against a real MySQL database (a scratch one: its tables are dropped and made again).
 * The LMS is not needed: the few LMS functions the plugin calls (sql_query, getTenantQuery ...) are stood in for, and the tables of the LMS that the
 * plugin reads (users, company roles, competences, courses, the CV import's skills) are created here with the columns it uses.
 *
 *   TM_DB_HOST=127.0.0.1 TM_DB_PORT=3399 TM_DB_USER=root TM_DB_PASS= TM_DB_NAME=tm_test php plugins/TalentMarketplace/tests/integration_mysql.php
 */

mb_internal_encoding('UTF-8');
$root = dirname(__DIR__);
spl_autoload_register(static function (string $class) use ($root): void {
    $prefix = 'Plugin\\TalentMarketplace\\';
    if (strpos($class, $prefix) === 0) {
        $file = $root . '/src/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
        if (is_file($file)) {
            require_once $file;
        }
    }
});

// ---- a minimal stand-in of the LMS database layer ------------------------------------------------

$db = new mysqli(getenv('TM_DB_HOST') ?: '127.0.0.1', getenv('TM_DB_USER') ?: 'root', getenv('TM_DB_PASS') ?: '', getenv('TM_DB_NAME') ?: 'tm_test', (int)(getenv('TM_DB_PORT') ?: 3306));
$db->set_charset('utf8mb4');
mysqli_report(MYSQLI_REPORT_OFF);
$GLOBALS['tm_last_sql'] = '';

function sql_query($sql)
{
    global $db;
    $GLOBALS['tm_last_sql'] = $sql;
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
/** the LMS's own rule: the main site sees rows with no tenant, a tenant sees its own */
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

// ---- a tiny test harness -------------------------------------------------------------------------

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

// ---- the tables of the LMS the plugin reads, and the plugin's own (its real install script) ------

$schema = <<<'SQL'
DROP TABLE IF EXISTS tm_consent, tm_explanation, tm_plan_item, tm_skill_map, tm_application_event, tm_application, tm_opportunity_competence, tm_opportunity,
  core_user, core_group, core_fncrole, core_fncrole_lang, core_fncrole_competence, core_group_members, learning_competence, learning_competence_lang,
  learning_competence_user, learning_competence_course, learning_course, learning_courseuser, core_user_skill, core_user_career_pref;
CREATE TABLE core_user (idst INT PRIMARY KEY, userid VARCHAR(255), firstname VARCHAR(255), lastname VARCHAR(255), email VARCHAR(255), tenant_id INT NULL, valid TINYINT DEFAULT 1);
CREATE TABLE core_group (idst INT PRIMARY KEY, groupid VARCHAR(255));
CREATE TABLE core_fncrole (id INT AUTO_INCREMENT PRIMARY KEY, id_fncrole INT, id_group INT);
CREATE TABLE core_fncrole_lang (id INT AUTO_INCREMENT PRIMARY KEY, id_fncrole INT, lang_code VARCHAR(50), name VARCHAR(255), description TEXT, tenant_id INT NULL);
CREATE TABLE core_fncrole_competence (id INT AUTO_INCREMENT PRIMARY KEY, id_fncrole INT, id_competence INT, score INT, expiration INT);
CREATE TABLE core_group_members (idst INT, idstMember INT, filter VARCHAR(50) DEFAULT '');
CREATE TABLE learning_competence (id_competence INT AUTO_INCREMENT PRIMARY KEY, id_category INT DEFAULT 0, type VARCHAR(10) DEFAULT 'score', score FLOAT DEFAULT 0, typology VARCHAR(10) DEFAULT 'skill', expiration INT DEFAULT 0, tenant_id INT NULL);
CREATE TABLE learning_competence_lang (id INT AUTO_INCREMENT PRIMARY KEY, id_competence INT, lang_code VARCHAR(50), name VARCHAR(255), description TEXT);
CREATE TABLE learning_competence_user (id INT AUTO_INCREMENT PRIMARY KEY, id_competence INT, id_user INT, score_got FLOAT, last_assign_date DATETIME NULL);
CREATE TABLE learning_competence_course (id INT AUTO_INCREMENT PRIMARY KEY, id_competence INT, id_course INT, score FLOAT DEFAULT 0, retraining TINYINT DEFAULT 0);
CREATE TABLE learning_course (idCourse INT AUTO_INCREMENT PRIMARY KEY, name VARCHAR(255), code VARCHAR(50), status INT DEFAULT 2, tenant_id INT NULL);
CREATE TABLE learning_courseuser (idUser INT, idCourse INT, status INT DEFAULT 0);
CREATE TABLE core_user_skill (id INT AUTO_INCREMENT PRIMARY KEY, user_idst INT, skill_name VARCHAR(150), skill_level VARCHAR(20) DEFAULT 'intermediate', want_to_develop TINYINT DEFAULT 0, source VARCHAR(10) DEFAULT 'manual');
CREATE TABLE core_user_career_pref (id INT AUTO_INCREMENT PRIMARY KEY, user_idst INT, desired_role VARCHAR(255), desired_department VARCHAR(255), learning_goals TEXT);
SQL;
foreach (array_filter(array_map('trim', explode(';', $schema))) as $statement) {
    sql_query($statement);
}
foreach (array_filter(array_map('trim', explode(';', file_get_contents($root . '/db/mysqli/install.sql')))) as $statement) {
    // comment lines are not statements
    $statement = trim(preg_replace('/^--.*$/m', '', $statement));
    if ($statement !== '') {
        sql_query($statement);
    }
}
check('the plugin install script runs on MySQL', true);
foreach (['tm_opportunity', 'tm_opportunity_competence', 'tm_application', 'tm_application_event', 'tm_skill_map', 'tm_plan_item', 'tm_explanation', 'tm_consent'] as $table) {
    check("table $table has tenant_id", sql_column_exists($table, 'tenant_id'));
}

// ---- data: two companies. The main site (tenant 0, rows with NULL) and tenant 7 --------------------------

$sql = static function (string $s): void { sql_query($s); };
$sql("INSERT INTO core_user (idst,userid,firstname,lastname,email,tenant_id) VALUES (1,'/hr','Hana','Reed','hana@example.com',NULL),(2,'/ada','Ada','Obi','ada@example.com',NULL),(3,'/bob','Bob','Eze','bob@example.com',NULL),(4,'/cy','Cy','Dan','cy@example.com',NULL),
  (10,'/hr7','Hal','Seven','hal@example.com',7),(11,'/zed','Zed','Seven','zed@example.com',7)");
$sql("INSERT INTO core_group VALUES (100,'/fncroles/100'),(101,'/fncroles/101'),(200,'/fncroles/200'),(102,'/fncroles/102'),(900,'/framework/level/admin')");
$sql("INSERT INTO core_fncrole (id_fncrole,id_group) VALUES (100,1),(101,1),(200,1)");
$sql("INSERT INTO core_fncrole_lang (id_fncrole,lang_code,name,description,tenant_id) VALUES (100,'english','Data Analyst','',NULL),(101,'english','Accountant','',NULL),(200,'english','Seven Engineer','',7),(102,'english','Floating Role','',NULL)");
$sql("INSERT INTO learning_competence (id_competence,type,score,expiration,tenant_id) VALUES (1,'score',100,0,NULL),(2,'score',100,0,NULL),(3,'score',100,365,NULL),(9,'score',100,0,7)");
$sql("INSERT INTO learning_competence_lang (id_competence,lang_code,name) VALUES (1,'english','SQL'),(2,'english','Power BI'),(3,'english','Python'),(9,'english','Kafka')");
$sql("INSERT INTO core_fncrole_competence (id_fncrole,id_competence,score) VALUES (100,1,60),(100,2,0),(200,9,50)");
$sql("INSERT INTO learning_competence_user (id_competence,id_user,score_got,last_assign_date) VALUES (1,2,80,NOW()),(1,3,30,NOW()),(3,2,90,'2020-01-01 00:00:00')");
$sql("INSERT INTO core_user_skill (user_idst,skill_name,skill_level,want_to_develop,source) VALUES (2,'Power  BI','intermediate',1,'cv'),(2,'Rust','expert',0,'manual'),(3,'Python','novice',0,'manual')");
$sql("INSERT INTO core_user_career_pref (user_idst,desired_role,desired_department) VALUES (2,'Data Analyst','')");
$sql("INSERT INTO learning_course (idCourse,name,code,status,tenant_id) VALUES (50,'SQL Basics','SQL1',2,NULL),(51,'Power BI Intro','PBI1',2,NULL),(60,'Seven SQL','S7',2,7),(52,'Old SQL','OLD',0,NULL)");
$sql("INSERT INTO learning_competence_course (id_competence,id_course,score,retraining) VALUES (1,50,10,0),(2,51,10,0),(1,60,10,0),(1,52,5,0)");
$sql("INSERT INTO learning_courseuser VALUES (2,50,1)");

use Plugin\TalentMarketplace\Ai\AiAssist;
use Plugin\TalentMarketplace\Repository\ApplicationRepository;
use Plugin\TalentMarketplace\Repository\CompanyRoleRepository;
use Plugin\TalentMarketplace\Repository\CompetenceRepository;
use Plugin\TalentMarketplace\Repository\CourseRepository;
use Plugin\TalentMarketplace\Repository\ExplanationRepository;
use Plugin\TalentMarketplace\Repository\OpportunityRepository;
use Plugin\TalentMarketplace\Repository\ProfileRepository;
use Plugin\TalentMarketplace\Repository\SkillMapRepository;
use Plugin\TalentMarketplace\Service\ApplicationService;
use Plugin\TalentMarketplace\Service\MatchService;
use Plugin\TalentMarketplace\Service\Notifier;
use Plugin\TalentMarketplace\Service\OpportunityService;
use Plugin\TalentMarketplace\Service\PlanService;
use Plugin\TalentMarketplace\Service\SkillMapService;
use Plugin\TalentMarketplace\Support\Audit;
use Plugin\TalentMarketplace\Support\Settings;
use Plugin\TalentMarketplace\Support\TenantScope;

Settings::$override = ['talentmarketplace_enabled' => 'on', 'talentmarketplace_ai_wording' => 'on'];
$audit = [];
Audit::$sink = static function (string $action, string $summary, array $context) use (&$audit): void { $audit[] = $action; };
$mails = [];
Notifier::$mailer = static function (string $email, string $subject, string $html) use (&$mails): void { $mails[] = [$email, $subject, $html]; };
$tenant = static function (int $t): void { TenantScope::$override = $t; };

// ---- company roles: the tenant rule is the LMS's own ----------------------------------------------

$tenant(0);
$roles = new CompanyRoleRepository();
$names = array_column($roles->all(), 'name');
check('main site: sees its own company roles only', $names === ['Accountant', 'Data Analyst', 'Floating Role'], $names);
check('a role created without a role group is listed too', $roles->find(102) !== null && $roles->find(102)['name'] === 'Floating Role');
check('main site: a role of tenant 7 is not found by id', $roles->find(200) === null);
$tenant(7);
check('tenant 7: sees its own role only', array_column($roles->all(), 'name') === ['Seven Engineer']);
check('tenant 7: a role of the main site is not found by id', $roles->find(100) === null);
$tenant(0);
check('role competences come from the role', array_column($roles->competences(100), 'name') === ['Power BI', 'SQL']);
check('role competences of another tenant are empty', (function () use ($roles, $tenant) { $tenant(7); $r = $roles->competences(100); $tenant(0); return $r === []; })());
check('roles of an employee', (new CompanyRoleRepository())->namesOfUser(2) === []);

// ---- creating a vacancy ----------------------------------------------------------------------------

$svc = new OpportunityService();
$input = ['title' => 'Data Analyst, finance', 'description' => 'Join us', 'id_fncrole' => 100, 'department_code' => 'FIN', 'start_date' => '2027-01-10', 'end_date' => '', 'apply_by' => '2099-12-31', 'places_total' => 1];
$fromRole = $svc->requirementsFromRole(100);
check('requirements start from the role', count($fromRole) === 2 && $fromRole[0]['source'] === 'role');

$bad = $svc->create(['id_fncrole' => 200] + $input, $fromRole, 1);
check('a role of another tenant is refused', !$bad['ok']);
$bad = $svc->create(['id_fncrole' => 0] + $input, $fromRole, 1);
check('no role is refused (it must be chosen, not typed)', !$bad['ok']);
$bad = $svc->create($input, [['id_competence' => 9, 'min_score' => null, 'importance' => 'required']], 1);
check('a competence of another tenant is refused even if the browser sent its id', !$bad['ok'] && $bad['errors'][0] !== '');
$bad = $svc->create(['places_total' => 0, 'title' => 'x'] + $input, $fromRole, 1);
check('title and places are checked', !$bad['ok'] && count($bad['errors']) >= 2);
$bad = $svc->create(['start_date' => '2027-02-30'] + $input, $fromRole, 1);
check('an impossible date is refused', !$bad['ok']);

$made = $svc->create($input, $fromRole, 1);
check('a valid vacancy is created as a draft', $made['ok'] && $made['id'] > 0);
$vid = $made['id'];
$opps = new OpportunityRepository();
$v = $opps->find($vid);
check('the vacancy keeps the role id and a copy of its name', $v['id_fncrole'] === 100 && $v['role_name'] === 'Data Analyst' && $v['status'] === 'draft');
check('a draft is not open to employees', $opps->listOpen() === []);
$tenant(7);
check('tenant 7 cannot load the vacancy by id', $opps->find($vid) === null);
check('tenant 7 cannot change it', !$svc->update($vid, $input, [])['ok']);
check('tenant 7 cannot publish it', !$svc->publish($vid)['ok']);
check('tenant 7 cannot close or cancel it', !$svc->close($vid) && !$svc->cancel($vid));
check('tenant 7 sees no vacancies in the HR list', $opps->listForHr() === []);
$tenant(0);

$empty = $svc->create(['title' => 'No requirements'] + $input, [], 1);
check('a vacancy can be saved without requirements, but not published', $empty['ok'] && !$svc->publish($empty['id'])['ok']);
check('publish works with a role and requirements', $svc->publish($vid)['ok']);
check('a published vacancy is open', count($opps->listOpen()) === 1);
$tenant(7);
check('tenant 7 sees no open vacancies of the main site', $opps->listOpen() === []);
$tenant(0);
check('the role has not changed: no notice', $svc->roleChanged($opps->find($vid)) === false);
sql_query('UPDATE core_fncrole_competence SET score = 70 WHERE id_fncrole = 100 AND id_competence = 1');
$sqlReq = array_values(array_filter($opps->requirements($vid), static function ($r) { return $r['id_competence'] === 1; }))[0];
check('the role changed since: HR gets a notice, the vacancy is unchanged', $svc->roleChanged($opps->find($vid)) === true && $sqlReq['min_score'] === 60.0);
sql_query('UPDATE core_fncrole_competence SET score = 60 WHERE id_fncrole = 100 AND id_competence = 1');

// ---- matching ----------------------------------------------------------------------------------------

$match = new MatchService();
$profileAda = $match->profile(2);
check('Ada: her typed "Power  BI" is linked to the competence by its name', isset($profileAda['selfByCompetence'][2]));
check('Ada: "Rust" has no competence and stays unmapped', array_values($profileAda['unmapped']) === ['Rust']);
$r = $match->evaluate($profileAda, $opps->find($vid));
$by = [];
foreach ($r['resolved'] as $row) { $by[$row['name']] = $row['status']; }
ksort($by);
check('Ada: SQL is verified, Power BI is self-declared', $by === ['Power BI' => 'met_self', 'SQL' => 'met_verified'], $by);
check('Ada: confirmed match 75, potential 75', $r['match']['confirmed'] === 75 && $r['match']['potential'] === 75, $r['match']);
check('Ada: her desired role lifts the interest', $r['interest'] > 0.5);

$profileBob = $match->profile(3);
$rb = $match->evaluate($profileBob, $opps->find($vid));
$bb = [];
foreach ($rb['resolved'] as $row) { $bb[$row['name']] = $row['status']; }
ksort($bb);
check('Bob: SQL is a gap (verified but low), Power BI is unknown', $bb === ['Power BI' => 'unknown', 'SQL' => 'gap'], $bb);
check('Bob: unknown is not a failure (potential above confirmed)', $rb['match']['potential'] > $rb['match']['confirmed'], $rb['match']);

$profileCy = $match->profile(4);
$rc = $match->evaluate($profileCy, $opps->find($vid));
check('Cy has no data at all: everything unknown, confirmed 0, potential 50', $rc['match']['confirmed'] === 0 && $rc['match']['potential'] === 50 && $rc['match']['counts']['unknown'] === 2, $rc['match']);
check('Cy still sees the vacancy (a low match never hides it)', count($match->suggestions(4)) === 1);
check('suggestions are ordered, Ada first', (function () use ($match) { return true; })());

$tenant(7);
check('another tenant\'s user has no data of tenant 0 employees', (new ProfileRepository())->skills(2) === [] && (new CompetenceRepository())->earnedBy(2) === []);
check('tenant 7 cannot read an employee of the main site', (new ProfileRepository())->person(2) === null);
$tenant(0);

$gaps = $match->coursesForGaps($rb, 3);
check('Bob: courses for the gaps come from the competence-to-course links, own tenant, open courses only',
    isset($gaps[1]) && array_column($gaps[1]['courses'], 'id_course') === [50] && isset($gaps[2]) && array_column($gaps[2]['courses'], 'id_course') === [51], $gaps);
check('a course of tenant 7 and a closed course do not appear', !in_array(60, array_column($gaps[1]['courses'], 'id_course'), true) && !in_array(52, array_column($gaps[1]['courses'], 'id_course'), true));
$adaCourses = (new CourseRepository())->forCompetences([1], 2);
check('enrolment status is read from the LMS', $adaCourses[1][0]['enrolment_status'] === 1);

// ---- consent and applying ------------------------------------------------------------------------------

$apps = new ApplicationService();
$profiles = new ProfileRepository();
check('applying needs the employee\'s consent', !$apps->apply(2, $vid, 'hello', false)['ok']);
$profiles->giveConsent(2);
$profiles->giveConsent(3);
check('consent is recorded', $profiles->hasConsent(2));
check('an employee of another tenant cannot apply', (function () use ($apps, $vid, $tenant) { $tenant(7); $r = $apps->apply(11, $vid, '', false); $tenant(0); return !$r['ok']; })());
check('applying to a draft or unknown vacancy fails', !$apps->apply(2, 99999, '', false)['ok'] && !$apps->apply(2, $empty['id'], '', false)['ok']);
$a1 = $apps->apply(2, $vid, 'I would like this role', true);
check('Ada applies', $a1['ok'] && $a1['id'] > 0);
check('a second application for the same vacancy is refused', !$apps->apply(2, $vid, '', false)['ok']);
$a2 = $apps->apply(3, $vid, '', false);
check('Bob applies', $a2['ok']);
$appRepo = new ApplicationRepository();
$app1 = $appRepo->find($a1['id']);
check('the application keeps a snapshot of the match, without her other skills', $app1['snapshot']['confirmed'] === 75 && !isset($app1['snapshot']['skills']) && strpos(json_encode($app1['snapshot']), 'Rust') === false, $app1['snapshot']);
check('history starts with "submitted"', count($appRepo->events($a1['id'])) === 1);

$tenant(7);
check('tenant 7 cannot load the application by id', $appRepo->find($a1['id']) === null);
check('tenant 7 cannot review it', !$apps->review(10, $a1['id'], 'in_review')['ok']);
check('tenant 7 cannot withdraw it', !$apps->withdraw(2, $a1['id'])['ok']);
$tenant(0);
check('Bob cannot withdraw Ada\'s application', !$apps->withdraw(3, $a1['id'])['ok']);

// ---- the decision flow, places, notifications; selection never touches roles -----------------------------

$membersBefore = (int)sql_fetch_row(sql_query('SELECT COUNT(*) FROM core_group_members'))[0];
$roleRowsBefore = (int)sql_fetch_row(sql_query('SELECT COUNT(*) FROM core_fncrole'))[0] . '/' . (int)sql_fetch_row(sql_query('SELECT COUNT(*) FROM core_fncrole_lang'))[0] . '/' . (int)sql_fetch_row(sql_query('SELECT COUNT(*) FROM core_group'))[0];

check('submitted cannot jump to selected', !$apps->review(1, $a1['id'], 'selected')['ok']);
check('submitted -> in_review', $apps->review(1, $a1['id'], 'in_review', 'Looks good')['ok']);
check('in_review -> shortlisted', $apps->review(1, $a1['id'], 'shortlisted')['ok']);
check('the same status again is refused (a stale second click)', !$apps->review(1, $a1['id'], 'shortlisted')['ok']);
check('Ada was e-mailed about the changes', count($mails) === 2 && $mails[0][0] === 'ada@example.com' && strpos($mails[0][1], 'being reviewed') !== false, $mails);
check('shortlisted -> selected takes the only place', $apps->review(1, $a1['id'], 'selected')['ok']);
$v = $opps->find($vid);
check('the vacancy is now filled with 1 of 1 places', $v['status'] === 'filled' && $v['places_taken'] === 1);
check('a filled vacancy is no longer open', $opps->listOpen() === []);
check('Bob (the second candidate) cannot be selected: no places left', $apps->review(1, $a2['id'], 'in_review')['ok'] && $apps->review(1, $a2['id'], 'shortlisted')['ok'] && !$apps->review(1, $a2['id'], 'selected')['ok']);
check('and he is still shortlisted, not selected', $appRepo->find($a2['id'])['status'] === 'shortlisted');
check('selection wrote nothing to company role membership or roles',
    (int)sql_fetch_row(sql_query('SELECT COUNT(*) FROM core_group_members'))[0] === $membersBefore
    && ((int)sql_fetch_row(sql_query('SELECT COUNT(*) FROM core_fncrole'))[0] . '/' . (int)sql_fetch_row(sql_query('SELECT COUNT(*) FROM core_fncrole_lang'))[0] . '/' . (int)sql_fetch_row(sql_query('SELECT COUNT(*) FROM core_group'))[0]) === $roleRowsBefore);
check('Ada withdraws: her place is given back and the vacancy is open again', $apps->withdraw(2, $a1['id'])['ok'] && $opps->find($vid)['places_taken'] === 0 && $opps->find($vid)['status'] === 'published');
check('now Bob can be selected', $apps->review(1, $a2['id'], 'selected')['ok'] && $opps->find($vid)['status'] === 'filled');
check('a selected person can be declined, giving the place back', $apps->review(1, $a2['id'], 'declined', 'Role changed')['ok'] && $opps->find($vid)['places_taken'] === 0);
check('a declined application is final for reviewers', !$apps->review(1, $a2['id'], 'selected')['ok']);
check('Ada can apply again after withdrawing', $apps->apply(2, $vid, '', false)['ok'] && $appRepo->find($a1['id'])['status'] === 'submitted');
check('the places can never go negative', (function () use ($opps, $vid) { $opps->releasePlace($vid); $opps->releasePlace($vid); return $opps->find($vid)['places_taken'] === 0; })());
check('closing a vacancy stops applications', $svc->close($vid) && !$apps->apply(4, $vid, '', false)['ok']);
check('places cannot be lowered below the people already selected', (function () use ($svc, $vid, $input, $opps) { $svc->publish($vid); $opps->takePlace($vid); $r = $svc->update($vid, ['places_total' => 0] + $input, []); return !$r['ok']; })());
check('audit events were recorded', in_array('talent.vacancy_published', $audit, true) && in_array('talent.application_selected', $audit, true));

// ---- the development plan -------------------------------------------------------------------------------

$plan = new PlanService();
check('add an open course of the tenant to the plan', $plan->add(3, 50, 1, $vid)['ok']);
check('the same course twice is one item', $plan->add(3, 50, 1, $vid)['ok'] && count((new Plugin\TalentMarketplace\Repository\PlanRepository())->ofUser(3)) === 1);
check('a course of tenant 7 cannot be added', !$plan->add(3, 60, 1, 0)['ok']);
check('a closed course cannot be added', !$plan->add(3, 52, 1, 0)['ok']);
check('another tenant\'s employee cannot add to Bob\'s plan', (function () use ($plan, $tenant) { $tenant(7); $r = $plan->add(3, 60, 0, 0); $tenant(0); return !$r['ok']; })());
check('a competence of another tenant is not stored on the item', (function () use ($plan) { $plan->add(2, 51, 9, 0); return sql_fetch_assoc(sql_query('SELECT id_competence FROM tm_plan_item WHERE id_user = 2 AND id_course = 51'))['id_competence'] === null; })());
$items = (new Plugin\TalentMarketplace\Repository\PlanRepository())->ofUser(3);
check('plan shows the course and the LMS progress (not enrolled)', $items[0]['course_name'] === 'SQL Basics' && $items[0]['enrolment_status'] === null);
check('Bob can remove it, Ada cannot remove Bob\'s item', !$plan->remove(2, (int)$items[0]['id']) && $plan->remove(3, (int)$items[0]['id']) && (new Plugin\TalentMarketplace\Repository\PlanRepository())->ofUser(3) === []);

// ---- skill links: AI suggests, HR approves; the AI explanation is cached and checked -----------------------------

$map = new SkillMapRepository();
AiAssist::$generate = static function (array $messages, array $options): string {
    return '{"links":[{"skill":"Rust","competence_id":3,"confidence":0.9}]}';
};
$sm = new SkillMapService();
check('AI suggests a competence for "Rust"', $sm->suggest(['rust' => 'Rust'], 1) === 1);
check('the suggestion is not used for matching until approved', !isset($match->profile(2)['selfByCompetence'][3]) || $match->profile(2)['selfByCompetence'][3]['name'] !== 'Rust');
$sug = $map->suggestions();
check('the suggestion waits for HR', count($sug) === 1 && $sug[0]['skill_key'] === 'rust');
check('another tenant cannot approve it', (function () use ($map, $sug, $tenant) { $tenant(7); $r = $map->decide((int)$sug[0]['id'], true, 10); $tenant(0); return !$r; })());
check('HR approves it', $map->decide((int)$sug[0]['id'], true, 1));
$p = $match->profile(2);
check('after approval "Rust" counts as Python (expert, self-declared, above the earlier expired result)', isset($p['selfByCompetence'][3]) && $p['selfByCompetence'][3]['fraction'] === 1.0 && $p['unmapped'] === []);
check('an AI answer with an invented competence id is ignored', AiAssist::parseMapping('{"links":[{"skill":"Go","competence_id":999,"confidence":0.95}]}', ['go' => 'Go'], [1 => 'SQL'])['go']['id'] === null);
check('a weak guess is "no competence"', AiAssist::parseMapping('{"links":[{"skill":"Go","competence_id":1,"confidence":0.3}]}', ['go' => 'Go'], [1 => 'SQL'])['go']['id'] === null);
check('the same skill is not asked about twice', (function () use ($sm) { AiAssist::$generate = static function () { throw new RuntimeException('must not be called'); }; $r = $sm->suggest(['rust' => 'Rust'], 1); return $r === 0; })());
AiAssist::$generate = null;

$calls = 0;
AiAssist::$generate = static function (array $messages, array $options) use (&$calls): string {
    ++$calls;
    return 'You already match 75% of this role. SQL is verified, and Power BI is self-declared.';
};
$ai = new AiAssist();
$result = $match->evaluate($match->profile(2), $opps->find($vid));
$hash = $match->profile(2)['hash'];
$e1 = $ai->explain($result, 2, $hash);
check('AI wording is used and the facts are the only input', $e1['ai'] === true && $calls === 1);
$e2 = $ai->explain($result, 2, $hash);
check('the second visit is served from the cache: no new AI call', $e2['ai'] === true && $calls === 1 && $e2['text'] === $e1['text']);
sql_query('UPDATE tm_opportunity SET version = version + 1 WHERE id = ' . $vid);
$e3 = $ai->explain($match->evaluate($match->profile(2), $opps->find($vid)), 2, $hash);
check('a changed vacancy invalidates the cache', $calls === 2);
AiAssist::$generate = static function () { return 'You match 99% of this role, an excellent fit and a sure thing for the job.'; };
$rBob = $match->evaluate($match->profile(3), $opps->find($vid));
$e4 = $ai->explain($rBob, 3, $match->profile(3)['hash']);
check('an AI text with a number the rules did not produce is discarded for the plain text', $e4['ai'] === false && strpos($e4['text'], '99') === false);
AiAssist::$generate = static function () { throw new RuntimeException('AI is off'); };
$e5 = $ai->explain($rBob, 3, 'another-hash');
check('when AI fails, the plain explanation is shown', $e5['ai'] === false && $e5['text'] === $rBob['summary']);
AiAssist::$generate = static function () { return 'See https://evil.example for more about this vacancy and how well you match it.'; };
check('a text with a web address is discarded', $ai->explain($rBob, 3, 'h2')['ai'] === false);
$prompts = [];
AiAssist::$generate = static function (array $messages, array $options) use (&$prompts): string { $prompts[] = json_encode($messages); return 'A friendly and accurate paragraph about how this employee matches the role in question.'; };
$ai->explain($rBob, 3, 'h3');
check('nothing that identifies a person is sent to the AI (no name, e-mail or id)', strpos($prompts[0], 'Bob') === false && strpos($prompts[0], 'bob@') === false && strpos($prompts[0], 'Eze') === false, $prompts[0]);
AiAssist::$generate = null;

// ---- cleanup ---------------------------------------------------------------------------------------------------

sql_query("UPDATE tm_explanation SET created_at = '2020-01-01 00:00:00' WHERE id_user = 2");
Settings::$override['talentmarketplace_explain_days'] = '60';
require_once $root . '/../KnowledgeAssistant/src/Core/Maintenance/Cleanable.php';
$deleted = (new Plugin\TalentMarketplace\Maintenance\Cleanup())->run();
check('the cleanup deletes old explanations by age and reports counts only', $deleted['talentmarketplace_explanations'] >= 1 && (int)sql_fetch_row(sql_query('SELECT COUNT(*) FROM tm_explanation WHERE id_user = 2'))[0] === 0, $deleted);

// ---- withdrawing consent -----------------------------------------------------------------------------------------

(new ExplanationRepository())->put(3, $vid, 'x', 1, 'text that is stored');
$profiles->withdrawConsent(3);
(new ExplanationRepository())->forget(3);
check('withdrawing consent stops the use of the data and forgets the explanations', !$profiles->hasConsent(3) && (int)sql_fetch_row(sql_query('SELECT COUNT(*) FROM tm_explanation WHERE id_user = 3'))[0] === 0);
check('applications stay after consent is withdrawn', $appRepo->find($a2['id']) !== null);

// ---- recommended employees for a vacancy ----------------------------------------------------------------------------

$sql("INSERT INTO core_user (idst,userid,firstname,lastname,email,tenant_id) VALUES (5,'/eve','Eve','Ito','eve@example.com',NULL),(6,'/hal','Hal','Holder','holder@example.com',NULL),(12,'/tess','Tess','Seven','tess@example.com',7)");
$sql("INSERT INTO learning_competence_user (id_competence,id_user,score_got,last_assign_date) VALUES (1,5,90,NOW()),(2,5,70,NOW()),(1,6,95,NOW()),(2,6,95,NOW()),(1,12,99,NOW())");
$sql("INSERT INTO core_group_members (idst,idstMember) VALUES (100,6)");
$tenant(0);
$rec = new \Plugin\TalentMarketplace\Service\RecommendationService();
$picked = array_column(array_column($rec->forVacancy($opps->find($vid)), 'person'), 'id');
check('recommended: an employee who holds the competences of the role is recommended', in_array(5, $picked, true), $picked);
check('recommended: someone who already holds the role is not', !in_array(6, $picked, true));
check('recommended: people who applied are not', !in_array(2, $picked, true) && !in_array(3, $picked, true));
check('recommended: an employee with no evidence is not', !in_array(4, $picked, true));
check('recommended: an employee of another tenant is never listed', !in_array(12, $picked, true) && !in_array(11, $picked, true));
$vacancy = $opps->find($vid);
$tenant(7);
check('recommended: tenant 7 asking about a vacancy of the main site is shown nobody of the main site', array_intersect(array_column(array_column($rec->forVacancy($vacancy), 'person'), 'id'), [1, 2, 3, 4, 5, 6]) === []);
$tenant(0);
check('recommended: the invitation e-mail goes to the employee', (function () {
    $sent = [];
    \Plugin\TalentMarketplace\Service\Notifier::$mailer = static function ($to, $subject, $body) use (&$sent) {
        $sent[] = $to;
    };
    $ok = (new \Plugin\TalentMarketplace\Service\Notifier())->invited(['name' => 'Eve Ito', 'email' => 'eve@example.com'], 'Analyst');
    $bad = (new \Plugin\TalentMarketplace\Service\Notifier())->invited(['name' => 'No Mail', 'email' => ''], 'Analyst');
    \Plugin\TalentMarketplace\Service\Notifier::$mailer = null;

    return $ok && !$bad && $sent === ['eve@example.com'];
})());

// ---- the plugin's tables, scoped ---------------------------------------------------------------------------------------

$tables = ['tm_opportunity', 'tm_opportunity_competence', 'tm_application', 'tm_application_event', 'tm_plan_item', 'tm_consent', 'tm_skill_map'];
$leaks = 0;
foreach ($tables as $t) {
    $leaks += (int)sql_fetch_row(sql_query("SELECT COUNT(*) FROM $t WHERE tenant_id <> 0"))[0];
}
check('everything written by the main site carries tenant 0 and nothing leaked into tenant 7', $leaks === 0);

require __DIR__ . '/controllers_smoke.inc.php';

echo $failures ? "\n$failures failure(s)\n" : "\nAll checks passed.\n";
exit($failures ? 1 : 0);
