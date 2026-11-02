<?php
// Usage: php plugins/Tangerine365Logger/tests/tenant_separation.php
// Checks that the audit log keeps tenants apart, with a small in-memory stand-in for core_auditlogs (no database):
// who sees which entries, which tenant a new entry is written with, what "clear system logs" and the data cleanup remove.

define('IN_TANGERINE365', 1);
require_once __DIR__ . '/../../../lib/Audit/AuditTenantScope.php';

use Tangerine365\lib\Audit\AuditTenantScope;

// ---- the environment the code asks about ------------------------------------------------------------
$env = ['cloud' => true, 'tenantSite' => false, 'tenantId' => null, 'column' => true, 'user' => 'platform_admin'];
function isCloudInstance() { return $GLOBALS['env']['cloud']; }
function isTenantInstance() { return $GLOBALS['env']['cloud'] && $GLOBALS['env']['tenantSite']; }
function getCurrentTenantId() { return $GLOBALS['env']['tenantId']; }
function isSuperAdmin() { return $GLOBALS['env']['user'] === 'platform_admin'; }
function sql_column_exists($table, $column) { return $GLOBALS['env']['column']; }
function sql_escape_string($s) { return addslashes($s); }
function sql_get_limit($n, $o = 0, $p = false) { return ''; }

file_put_contents(sys_get_temp_dir() . '/ka_forma_user_' . getmypid() . '.php', '<?php namespace Tangerine365\lib; class Tangerine365User { public static function getCurrentUser() { $u = $GLOBALS["env"]["user"]; return new class($u) { private $u; public function __construct($u) { $this->u = $u; } public function isTenantUser() { return strpos($this->u, "tenant") === 0; } public function getTenantId() { return strpos($this->u, "tenant") === 0 ? (int)substr($this->u, 6) : null; } }; } }');
require_once sys_get_temp_dir() . '/ka_forma_user_' . getmypid() . '.php';
class Model { public function __construct() {} }

// ---- a stand-in for the table ------------------------------------------------------------------------
$GLOBALS['rows'] = [];
$GLOBALS['nextId'] = 1;
$GLOBALS['queries'] = [];
function seed($tenant, $action, $logtype = 1)
{
    $GLOBALS['rows'][] = ['id' => $GLOBALS['nextId']++, 'tenant_id' => $tenant, 'action' => $action, 'logtype' => $logtype, 'userid' => 'u', 'severity' => 'info', 'created_at' => '2026-10-08 10:00:00', 'ip' => '', 'url' => '', 'detail' => ''];
}
function matching($sql)
{
    $where = strpos($sql, 'WHERE') !== false ? substr($sql, strpos($sql, 'WHERE')) : '';
    $out = [];
    foreach ($GLOBALS['rows'] as $row) {
        if (strpos($where, '1 = 0') !== false) { continue; }
        if (preg_match('/tenant_id = (\d+)/', $where, $m) && (int)$row['tenant_id'] !== (int)$m[1]) { continue; }
        if (strpos($where, 'tenant_id IS NULL') !== false && $row['tenant_id'] !== null) { continue; }
        if (preg_match('/logtype=(\d)/', $where, $m) && (int)$row['logtype'] !== (int)$m[1]) { continue; }
        if (preg_match('/a\.id=(\d+)/', $where, $m) && (int)$row['id'] !== (int)$m[1]) { continue; }
        $out[] = $row;
    }
    return $out;
}
function sql_query($sql)
{
    $GLOBALS['queries'][] = $sql;
    if (strpos($sql, 'INSERT INTO core_auditlogs') === 0) {
        preg_match('/\(([^)]*)\) VALUES \((.*)\)$/s', $sql, $m);
        $cols = array_map('trim', explode(',', $m[1]));
        $vals = str_getcsv($m[2], ',', "'");
        $row = array_combine($cols, array_map('trim', $vals)) + ['tenant_id' => null];
        $row['id'] = $GLOBALS['nextId']++;
        $row['tenant_id'] = isset($row['tenant_id']) && $row['tenant_id'] !== '' ? (int)$row['tenant_id'] : null;
        $row['logtype'] = (int)$row['logtype'];
        $GLOBALS['rows'][] = $row;
        return true;
    }
    if (strpos($sql, 'DELETE FROM core_auditlogs') === 0) {
        $gone = array_column(matching($sql), 'id');
        $GLOBALS['rows'] = array_values(array_filter($GLOBALS['rows'], function ($r) use ($gone) { return !in_array($r['id'], $gone, true); }));
        return true;
    }
    $rows = matching($sql);
    if (strpos($sql, 'COUNT(*) total ') !== false) { return new ArrayIterator([['total' => count($rows)]]); }
    if (strpos($sql, 'total_count') !== false) {
        return new ArrayIterator([['total_count' => count($rows), 'activity_count' => count(array_filter($rows, function ($r) { return $r['logtype'] === 1; })), 'system_count' => count(array_filter($rows, function ($r) { return $r['logtype'] === 2; })), 'issue_count' => 0]]);
    }
    if (strpos($sql, 'DISTINCT a.action') !== false) { return new ArrayIterator(array_map(function ($r) { return ['action' => $r['action']]; }, $rows)); }
    return new ArrayIterator($rows);
}
function sql_fetch_assoc($res) { $row = $res->current(); $res->next(); return $row === null ? null : $row; }

require_once __DIR__ . '/../Features/appLms/admin/models/LmsloggerAlms.php';

$fail = 0;
$check = function ($ok, $msg) use (&$fail) { if (!$ok) { $fail++; echo "FAIL: $msg\n"; } };
$setEnv = function (array $over) { $GLOBALS['env'] = $over + ['cloud' => true, 'tenantSite' => false, 'tenantId' => null, 'column' => true, 'user' => 'platform_admin']; AuditTenantScope::reset(); };
$visible = function () { return array_column((new LmsloggerAlms())->getAuditLogs('activity', [], 1, 100)['data'], 'action'); };

function fresh()
{
    $GLOBALS['rows'] = [];
    $GLOBALS['nextId'] = 1;
    seed(null, 'Platform: plugin installed for tenant 1');
    seed(null, 'Platform: user suspended');
    seed(1, 'T1: course created');
    seed(1, 'T1: plugin disabled for tenant', 1);
    seed(2, 'T2: course created');
    seed(2, 'T2: user deleted');
    seed(1, 'T1: system error', 2);
    seed(2, 'T2: system error', 2);
    seed(null, 'Platform: system error', 2);
}

// ---- who sees what ---------------------------------------------------------------------------------------
fresh();
$setEnv(['cloud' => false]);
$check(count($visible()) === 6 && AuditTenantScope::readCondition('a') === '', 'not multi-tenant: one log, nothing filtered');

$setEnv(['cloud' => true, 'tenantSite' => false]);
$check($visible() === ['Platform: plugin installed for tenant 1', 'Platform: user suspended'] || count($visible()) === 2, 'the platform site sees only its own entries (got ' . implode(' | ', $visible()) . ')');
$check(!in_array('T1: course created', $visible(), true) && !in_array('T2: user deleted', $visible(), true), 'the platform site does not see tenant entries');

$setEnv(['tenantSite' => true, 'tenantId' => 1, 'user' => 'tenant1']);
$seen = $visible();
$check($seen === ['T1: course created', 'T1: plugin disabled for tenant'], 'tenant 1 sees only tenant 1 entries (got ' . implode(' | ', $seen) . ')');
$check(!in_array('Platform: plugin installed for tenant 1', $seen, true), "a plugin installed for a tenant by the platform is not in the tenant's log");

$setEnv(['tenantSite' => true, 'tenantId' => 2, 'user' => 'tenant2']);
$seen = $visible();
$check($seen === ['T2: course created', 'T2: user deleted'], 'tenant 2 sees only tenant 2 entries (got ' . implode(' | ', $seen) . ')');
$check(!in_array('T1: plugin disabled for tenant', $seen, true), "tenant 2 does not see tenant 1's plugin change");

$setEnv(['tenantSite' => true, 'tenantId' => null, 'user' => 'tenant1']);
$check($visible() === [] && AuditTenantScope::readCondition('a') === ' AND 1 = 0', 'a tenant site that cannot tell which tenant it is sees nothing (fails closed)');

$setEnv(['tenantSite' => true, 'tenantId' => 1, 'column' => false, 'user' => 'tenant1']);
$check($visible() === [], 'tenant site on a log without the tenant column sees nothing');
$setEnv(['tenantSite' => false, 'column' => false]);
$check(count($visible()) === 6, 'the platform site on a log without the tenant column still sees its log');

// single log, statistics, action list, system tab
$setEnv(['tenantSite' => true, 'tenantId' => 1, 'user' => 'tenant1']);
$model = new LmsloggerAlms();
$check($model->getStatistics() === ['total' => 3, 'activity' => 2, 'system' => 1, 'issues' => 0], 'statistics count only the tenant (got ' . json_encode($model->getStatistics()) . ')');
$check($model->getLogActions(1) === ['T1: course created', 'T1: plugin disabled for tenant'], 'the action filter lists only the tenant\'s actions');
$check($model->getLogById(5) === null && $model->getLogById(6) === null && $model->getLogById(1) === null, "a tenant cannot open another tenant's entry, or the platform's, by id");
$check($model->getLogById(3)['action'] === 'T1: course created', 'a tenant can open its own entry by id');
$check(array_column($model->getAuditLogs('system', [], 1, 100)['data'], 'action') === ['T1: system error'], 'the system tab shows only the tenant\'s system entries');

// ---- who an entry is written for ------------------------------------------------------------------------
fresh();
$write = function (array $env) use ($setEnv) { $setEnv($env); (new LmsloggerAlms())->insLogRecord(['action' => 'New event', 'logtype' => 'activity', 'userid' => 'u']); $rows = $GLOBALS['rows']; return end($rows); };
$check($write(['cloud' => false])['tenant_id'] === null, 'not multi-tenant: no tenant written');
$check($write(['tenantSite' => false])['tenant_id'] === null, 'a platform super admin writes platform entries (no tenant)');
$check($write(['tenantSite' => true, 'tenantId' => 2, 'user' => 'tenant2'])['tenant_id'] === 2, "a tenant user's entry is written with the tenant (in the same insert)");
$check($write(['tenantSite' => true, 'tenantId' => 2, 'user' => 'anonymous'])['tenant_id'] === 2, 'an event with no logged-in user on a tenant site (a failed login) is written for that tenant');
$check($write(['tenantSite' => true, 'tenantId' => 2, 'user' => 'platform_admin'])['tenant_id'] === null, 'platform staff (a super admin of the main site) write platform entries even when a tenant is selected');
$check($write(['cloud' => false, 'tenantId' => 5, 'user' => 'someone'])['tenant_id'] === null, 'not multi-tenant: a leftover tenant cookie writes no tenant');
$check($write(['tenantSite' => false, 'user' => 'anonymous'])['tenant_id'] === null, 'an event with no logged-in user on the platform site belongs to the platform');
$check($write(['tenantSite' => true, 'tenantId' => 7, 'user' => 'tenant7', 'column' => false])['tenant_id'] === null, 'a log without the tenant column is written as before');
$insert = array_values(array_filter($GLOBALS['queries'], function ($q) { return strpos($q, 'INSERT INTO core_auditlogs') === 0; }));
$withTenant = array_values(array_filter($insert, function ($q) { return strpos($q, 'tenant_id') !== false; }));
$check(count($withTenant) === 2, 'the tenant column is part of the insert for tenant entries only');

// a plugin installed by the platform, then a plugin turned off by tenant 2: neither shows up for the other
fresh();
$setEnv(['tenantSite' => false]);
(new LmsloggerAlms())->insLogRecord(['action' => 'Plugin Installation', 'logtype' => 'activity', 'userid' => 'root']);
$setEnv(['tenantSite' => true, 'tenantId' => 2, 'user' => 'tenant2']);
(new LmsloggerAlms())->insLogRecord(['action' => 'Plugin Deactivation', 'logtype' => 'activity', 'userid' => 'boss2']);
$setEnv(['tenantSite' => true, 'tenantId' => 1, 'user' => 'tenant1']);
$seen = $visible();
$check(!in_array('Plugin Installation', $seen, true) && !in_array('Plugin Deactivation', $seen, true), 'tenant 1 sees neither the platform\'s plugin installation nor tenant 2\'s plugin deactivation');
$setEnv(['tenantSite' => true, 'tenantId' => 2, 'user' => 'tenant2']);
$seen = $visible();
$check(in_array('Plugin Deactivation', $seen, true) && !in_array('Plugin Installation', $seen, true), 'tenant 2 sees its own plugin deactivation and not the platform\'s installation');
$setEnv(['tenantSite' => false]);
$check(in_array('Plugin Installation', $visible(), true) && !in_array('Plugin Deactivation', $visible(), true), 'the platform sees its own plugin installation');

// ---- deleting -----------------------------------------------------------------------------------------------
fresh();
$setEnv(['tenantSite' => true, 'tenantId' => 1, 'user' => 'tenant1']);
(new LmsloggerAlms())->clearSystemLogs();
$left = array_column($GLOBALS['rows'], 'action');
$check(!in_array('T1: system error', $left, true) && in_array('T2: system error', $left, true) && in_array('Platform: system error', $left, true), 'clearing system logs as a tenant removes only that tenant\'s system logs');
fresh();
$setEnv(['tenantSite' => false]);
(new LmsloggerAlms())->clearSystemLogs();
$left = array_column($GLOBALS['rows'], 'action');
$check(!in_array('Platform: system error', $left, true) && in_array('T1: system error', $left, true) && in_array('T2: system error', $left, true) && count($left) === 8, 'clearing system logs on the platform removes only the platform\'s');
fresh();
$setEnv(['tenantSite' => true, 'tenantId' => null, 'user' => 'tenant1']);
(new LmsloggerAlms())->clearSystemLogs();
$check(count($GLOBALS['rows']) === 9, 'a tenant site that cannot tell which tenant it is deletes nothing');

// the data cleanup tool
require_once __DIR__ . '/../../../lib/lib.cleanuphelper.php';
$clear = new ReflectionMethod('CleanupHelper', 'clearAuditLogs');
$clear->setAccessible(true);
fresh();
$setEnv(['tenantSite' => true, 'tenantId' => 2, 'user' => 'tenant2']);
$clear->invoke(null);
$left = array_column($GLOBALS['rows'], 'action');
$check(count($GLOBALS['rows']) === 6 && !in_array('T2: user deleted', $left, true) && in_array('T1: course created', $left, true) && in_array('Platform: user suspended', $left, true), 'the data cleanup on a tenant removes only that tenant\'s audit entries (left ' . count($GLOBALS['rows']) . ')');
fresh();
$setEnv(['tenantSite' => false]);
$clear->invoke(null);
$check(count($GLOBALS['rows']) === 6 && !in_array('Platform: user suspended', array_column($GLOBALS['rows'], 'action'), true), 'the data cleanup on the platform leaves the tenants\' entries');

echo $fail ? "$fail failure(s)\n" : "all audit tenant separation checks passed\n";
exit($fail ? 1 : 0);
