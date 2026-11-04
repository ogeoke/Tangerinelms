<?php

/**
 * Developer test of the team logic of Manager Tools against a real MySQL database (a scratch one: its tables are dropped and made again).
 * The LMS is not needed: the few LMS functions the plugin calls (sql_query, getTenantQuery ...) are stood in for, the tables of the LMS the plugin reads are
 * created here with the columns it uses, and the plugin's own tables come from its real install script.
 *
 *   MGT_DB_HOST=127.0.0.1 MGT_DB_PORT=3306 MGT_DB_USER=root MGT_DB_PASS= MGT_DB_NAME=mgt_test php plugins/ManagerTools/tests/integration_mysql.php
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

// ---- a minimal stand-in of the LMS database layer ------------------------------------------------

mysqli_report(MYSQLI_REPORT_OFF);
$admin = new mysqli(getenv('MGT_DB_HOST') ?: '127.0.0.1', getenv('MGT_DB_USER') ?: 'root', getenv('MGT_DB_PASS') ?: '', '', (int)(getenv('MGT_DB_PORT') ?: 3306));
$name = getenv('MGT_DB_NAME') ?: 'mgt_test';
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
DROP TABLE IF EXISTS mgt_assignment, mgt_manager, core_user, core_group, core_group_members, core_org_chart_tree, core_org_chart, core_fncrole_lang;
CREATE TABLE core_user (idst INT PRIMARY KEY, userid VARCHAR(255), firstname VARCHAR(255), lastname VARCHAR(255), email VARCHAR(255), tenant_id INT NULL, valid TINYINT DEFAULT 1);
CREATE TABLE core_group (idst INT PRIMARY KEY, groupid VARCHAR(255));
CREATE TABLE core_group_members (idst INT, idstMember INT);
CREATE TABLE core_org_chart_tree (idOrg INT PRIMARY KEY, idst_oc INT, idst_ocd INT);
CREATE TABLE core_org_chart (id INT AUTO_INCREMENT PRIMARY KEY, id_dir INT, lang_code VARCHAR(50), translation VARCHAR(255));
CREATE TABLE core_fncrole_lang (id INT AUTO_INCREMENT PRIMARY KEY, id_fncrole INT, lang_code VARCHAR(50), name VARCHAR(255), tenant_id INT NULL);
SQL;
foreach (array_filter(array_map('trim', explode(';', $schema))) as $statement) {
    sql_query($statement);
}
foreach (array_filter(array_map('trim', explode(';', file_get_contents($root . '/db/mysqli/install.sql')))) as $statement) {
    $statement = trim(preg_replace('/^--.*$/m', '', $statement));
    if ($statement !== '') {
        sql_query($statement);
    }
}
check('the plugin install script runs on MySQL', true);
foreach (['mgt_manager', 'mgt_assignment'] as $table) {
    check("table $table has tenant_id", sql_column_exists($table, 'tenant_id'));
}
foreach (array_filter(array_map('trim', explode(';', file_get_contents($root . '/db/mysqli/install.sql')))) as $statement) {
    $statement = trim(preg_replace('/^--.*$/m', '', $statement));
    if ($statement !== '') {
        sql_query($statement);
    }
}
check('the install script can run again without error', true);

// ---- data: the main site (tenant 0, rows with NULL) and tenant 7 ----------------------------------
// users 1..: 101 manager Ada, 102 Bola, 103 Chidi, 104 Dayo, 105 Emeka (inactive), 106 Funke, 107 Gozie (tenant 7), 201 manager of tenant 7
$u = static function (int $id, string $first, string $last, ?int $tenant = null, int $valid = 1): void {
    $t = $tenant === null ? 'NULL' : $tenant;
    sql_query("INSERT INTO core_user (idst, userid, firstname, lastname, email, tenant_id, valid) VALUES ($id, '/" . strtolower($first) . "', '$first', '$last', '" . strtolower($first) . "@x.test', $t, $valid)");
};
$u(101, 'Ada', 'Obi');
$u(102, 'Bola', 'Eze');
$u(103, 'Chidi', 'Nwosu');
$u(104, 'Dayo', 'Ade');
$u(105, 'Emeka', 'Obi', null, 0);
$u(106, 'Funke', 'Bello');
$u(107, 'Gozie', 'Eke', 7);
$u(201, 'Hauwa', 'Musa', 7);
sql_query("INSERT INTO core_group (idst, groupid) VALUES (500, '/Interns'), (501, '/oc_5'), (502, '/ocd_5'), (503, '/fncroles/riskofficer'), (6, '/framework/level/user'), (3, '/framework/level/godadmin')");
sql_query("INSERT INTO core_org_chart_tree (idOrg, idst_oc, idst_ocd) VALUES (5, 501, 502)");
sql_query("INSERT INTO core_org_chart (id_dir, lang_code, translation) VALUES (5, 'english', 'Credit Risk'), (5, 'italian', 'Rischio')");
sql_query("INSERT INTO core_fncrole_lang (id_fncrole, lang_code, name, tenant_id) VALUES (503, 'english', 'Risk officer', NULL)");
// members: Interns = Bola, Chidi; Credit Risk (node) = Chidi, Dayo, Emeka(inactive), Gozie(tenant 7); Risk officer = Funke; level user = everybody
sql_query("INSERT INTO core_group_members (idst, idstMember) VALUES (500, 102), (500, 103), (501, 103), (502, 103), (502, 104), (502, 105), (502, 107), (503, 106), (6, 102), (6, 103), (6, 104), (6, 106)");

// the LMS expands users, groups, nodes, roles and levels into people; here a group is its members
\Plugin\ManagerTools\Team\TeamResolver::$expand = static function (array $ids): array {
    $out = [];
    foreach ($ids as $id) {
        $id = (int)$id;
        $isUser = (int)sql_fetch_row(sql_query("SELECT COUNT(*) FROM core_user WHERE idst = $id"))[0] > 0;
        if ($isUser) {
            $out[] = $id;
            continue;
        }
        $r = sql_query("SELECT idstMember FROM core_group_members WHERE idst = $id");
        while ($row = sql_fetch_row($r)) {
            $out[] = (int)$row[0];
        }
    }

    return $out;
};

use Plugin\ManagerTools\Support\Audit;
use Plugin\ManagerTools\Team\Assignments;
use Plugin\ManagerTools\Team\ManagerRepository;
use Plugin\ManagerTools\Team\SelectionLabels;
use Plugin\ManagerTools\Team\TeamResolver;
use Plugin\TalentMarketplace\Support\TenantScope;

TenantScope::$override = 0;   // the main site
$repo = new ManagerRepository();
$resolver = new TeamResolver($repo);
$events = [];
Audit::$sink = static function (string $type, string $summary, array $context, array $related) use (&$events): void {
    $events[] = ['type' => $type, 'context' => $context, 'related' => $related];
};
$assign = new Assignments($repo, $resolver);

// ---- managers ----------------------------------------------------------------------------------------------
check('nobody is a manager at first', $repo->managers() === [] && !$repo->isManager(101));
check('a person is made a manager', $assign->addManager(1, 101) && $repo->isManager(101));
check('making the same person a manager again changes nothing', !$assign->addManager(1, 101) && count($repo->managers()) === 1);
check('a person of another company cannot be made a manager', !$assign->addManager(1, 201) && !$repo->isManager(201));
check('a person who does not exist cannot be made a manager', !$assign->addManager(1, 99999));
check('a manager with nothing chosen has an empty team', $resolver->usersOf(101) === [] && $repo->managers()[0]['chosen'] === 0);

// ---- the team: users, groups, organization nodes, roles, levels --------------------------------------------
$r = $assign->saveSelection(1, 101, [102]);
check('one user chosen: the team is that person', $r['ok'] && $r['team'] === 1 && $resolver->usersOf(101) === [102], $resolver->usersOf(101));
$r = $assign->saveSelection(1, 101, [102, 500]);
check('a user and a group they belong to: the person counts once', $resolver->usersOf(101) === [102, 103], $resolver->usersOf(101));
$assign->saveSelection(1, 101, [502]);
check('an organization node: inactive people and people of another company are left out', $resolver->usersOf(101) === [103, 104], $resolver->usersOf(101));
$assign->saveSelection(1, 101, [503, 6]);
check('a role and a level together', $resolver->usersOf(101) === [102, 103, 104, 106], $resolver->usersOf(101));
$assign->saveSelection(1, 101, [101, 102]);
check('a manager is never in their own team', $resolver->usersOf(101) === [102] && !$resolver->manages(101, 101));
$assign->saveSelection(1, 101, [1, 0, -4, 102, 102]);
check('the root of the organization chart, zero, negative numbers and repeats are not choices', $repo->selection(101) === [102], $repo->selection(101));

// a group changes: the team follows without anybody editing it
$assign->saveSelection(1, 101, [500]);
$before = $resolver->usersOf(101);
sql_query('INSERT INTO core_group_members (idst, idstMember) VALUES (500, 106)');
TeamResolver::reset();
$after = $resolver->usersOf(101);
check('a person who joins a chosen group is in the team at once', $before === [102, 103] && $after === [102, 103, 106], [$before, $after]);
sql_query('DELETE FROM core_group_members WHERE idst = 500 AND idstMember = 102');
TeamResolver::reset();
check('a person who leaves it is out', $resolver->usersOf(101) === [103, 106]);
sql_query('UPDATE core_user SET valid = 0 WHERE idst = 106');
TeamResolver::reset();
check('a person who is deactivated is out', $resolver->usersOf(101) === [103]);
sql_query('UPDATE core_user SET valid = 1 WHERE idst = 106');
TeamResolver::reset();

// ---- who may see whom --------------------------------------------------------------------------------------
$assign->saveSelection(1, 101, [500, 503]);
check('manages(): a person of the team', $resolver->manages(101, 103) && $resolver->manages(101, 106));
check('manages(): a person who is not in the team', !$resolver->manages(101, 104));
check('manages(): somebody of another company', !$resolver->manages(101, 107));
check('manages(): nobody, or nonsense', !$resolver->manages(101, 0) && !$resolver->manages(101, -3) && !$resolver->manages(999, 103));
check('a person who is not a manager has no team', $resolver->usersOf(102) === []);

// ---- more than one manager: "reports to" -------------------------------------------------------------------
$assign->addManager(1, 104);
$assign->saveSelection(1, 104, [502, 503]);
check('"reports to": the managers of a person are all those who have them in a team', $resolver->managersOf(103) === [101, 104] && $resolver->managersOf(106) === [101, 104] && $resolver->managersOf(104) === [], [$resolver->managersOf(103), $resolver->managersOf(104)]);
check('a person with no manager', $resolver->managersOf(102) === []);

// ---- who may change a team: the part of the company an administrator manages -------------------------------
$r = $assign->saveSelection(7, 101, [500, 503], [103]);
check('an administrator limited to some people cannot choose a group with people outside them', !$r['ok'] && strpos($r['error'], 'outside') !== false, $r);
check('...and nothing was changed by the refused save', $repo->selection(101) === [500, 503]);
$r = $assign->saveSelection(7, 101, [500, 503], [102, 103, 106]);
check('...but can choose a group whose people are all inside', $r['ok']);
$r = $assign->saveSelection(1, 555, [102]);
check('the team of somebody who is not a manager cannot be set', !$r['ok']);

// ---- what is written to the audit log ---------------------------------------------------------------------
$types = array_column($events, 'type');
check('audit: manager added is recorded', in_array('manager_tools.manager_added', $types, true));
check('audit: a team change is recorded with counts and the manager, never names', in_array('manager_tools.team_changed', $types, true) && isset(array_values(array_filter($events, static function ($e) { return $e['type'] === 'manager_tools.team_changed'; }))[0]['context']['People in the team']));
$eventsBefore = count($events);
$assign->saveSelection(1, 101, [500, 503]);
check('audit: a save that changes nothing writes nothing', count($events) === $eventsBefore);

// ---- the labels of what was chosen -------------------------------------------------------------------------
$labels = (new SelectionLabels())->describe([102, 500, 501, 502, 503, 6, 3]);
check('labels: a person', $labels['user'][0]['label'] === 'Bola Eze');
check('labels: a group', $labels['group'][0]['label'] === 'Interns');
check('labels: organization nodes, with and without sub-departments', count($labels['org']) === 2 && $labels['org'][0]['label'] === 'Credit Risk', $labels['org']);
check('labels: a company role', $labels['role'][0]['label'] === 'Risk officer');
check('labels: levels have their names', array_column($labels['level'], 'label') === ['Super administrator', 'User'], $labels['level']);
check('labels: nothing chosen, nothing shown', array_filter((new SelectionLabels())->describe([])) === []);

// ---- tenant separation -------------------------------------------------------------------------------------
TenantScope::$override = 7;
$repo7 = new ManagerRepository();
check('another company sees none of these managers', $repo7->managers() === [] && !$repo7->isManager(101));
check('another company cannot read their choices', $repo7->selection(101) === []);
check('another company cannot change their team', !$repo7->remove(101) && (new Assignments($repo7))->saveSelection(9, 101, [201])['ok'] === false);
check('another company has its own manager', (new Assignments($repo7))->addManager(9, 201) && $repo7->isManager(201));
(new Assignments($repo7))->saveSelection(9, 201, [502]);
TeamResolver::reset();
check('the team of that manager contains only people of that company', (new TeamResolver($repo7))->usersOf(201) === [107], (new TeamResolver($repo7))->usersOf(201));
TenantScope::$override = 0;
TeamResolver::reset();
check('the main site is unchanged', $repo->isManager(101) && !$repo->isManager(201) && $resolver->usersOf(101) === [103, 106]);

// ---- removing a manager ------------------------------------------------------------------------------------
check('removing a manager removes their choices too', $assign->removeManager(1, 104) && !$repo->isManager(104) && $repo->selection(104) === []);
check('...and they have no team', $resolver->usersOf(104) === []);
check('removing somebody who is not a manager does nothing', !$assign->removeManager(1, 104));

echo $failures === 0 ? "\nall checks passed\n" : "\n$failures check(s) FAILED\n";
exit($failures === 0 ? 0 : 1);
