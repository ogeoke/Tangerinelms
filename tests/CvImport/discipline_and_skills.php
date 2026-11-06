<?php
// Usage: php tests/CvImport/discipline_and_skills.php
// Checks adding a discipline from a CV (pending, approval, notification, audit) and editing skills by hand.
// The database, the event manager and the audit log are faked: the test records the SQL, the alert and the
// audit events that would be produced, so no database is needed.

namespace Tangerine365\db {
    class DbConn
    {
        public static $log = [];
        public static function getInstance() { return new self(); }
        public function start_transaction() { self::$log[] = 'BEGIN'; }
        public function commit() { self::$log[] = 'COMMIT'; }
        public function rollback() { self::$log[] = 'ROLLBACK'; }
        public function query($q) { $GLOBALS['fakeDb'][] = $q; return false; }
    }
}

namespace Tangerine365\lib {
    class Get { public static function site_url() { return 'https://lms.example/'; } }
    class Forma { public static function getAclManager() { return new \FakeAcl(); } }
    class Tangerine365User { public static function getCurrentUser() { return new self(); } public function getIdSt() { return 5; } }
}

namespace Tangerine365\lib\Helpers {
    class HelperTool
    {
        public static function getSysVariable($parent, $code = '') { return []; }
    }
}

namespace {
    define('ACL_INFO_USERID', 0);
    define('ACL_INFO_FIRSTNAME', 1);
    define('ACL_INFO_LASTNAME', 2);
    define('ADMIN_GROUP_GODADMIN', 'god');
    define('ADMIN_GROUP_ADMIN', 'adm');
    define('_folder_adm_', 'appCore');
    $tmpBase = sys_get_temp_dir() . '/cvtest_' . getmypid();
    @mkdir($tmpBase . '/lib', 0777, true);
    file_put_contents($tmpBase . '/lib/lib.eventmanager.php', '<?php');
    define('_base_', $tmpBase);

    class Log { public static function add($m) { $GLOBALS['logged'][] = $m; } }
    class Events { public static function trigger($name, $payload) { $GLOBALS['audit'][] = $payload; } }
    class FakeAcl
    {
        public function getUser($id, $x) { return [ACL_INFO_USERID => '/' . ($id == 5 ? 'jane' : 'root'), ACL_INFO_FIRSTNAME => $id == 5 ? 'Jane <b>' : 'Root', ACL_INFO_LASTNAME => 'Doe']; }
        public function relativeId($id) { return ltrim($id, '/'); }
        public function getGroupST($g) { return $g; }
        public function getGroupAllUser($g) { return $g === 'god' ? [1, 2] : [2, 3]; }
    }
    class EventMessageComposer
    {
        public $subject; public $body; public $subst;
        public function setSubjectLangText($m, $key, $subst) { $this->subject = $key; $this->subst = $subst; }
        public function setBodyLangText($m, $key, $subst) { $this->body = $key; }
    }
    class FakeResult { public $rows; public function __construct(array $r) { $this->rows = $r; } }

    $GLOBALS['queries'] = [];
    $GLOBALS['select'] = [];          // 'substring of query' => rows
    $GLOBALS['tenantStamped'] = 0;
    $GLOBALS['approvalColumns'] = true;
    $GLOBALS['tenantColumns'] = false;
    $GLOBALS['cloud'] = false;
    $GLOBALS['currentTenant'] = null;
    $GLOBALS['requestTenant'] = null;
    $GLOBALS['learnerTenant'] = [];
    $GLOBALS['tenants'] = [];
    $GLOBALS['fakeDb'] = [];
    $GLOBALS['audit'] = [];
    $GLOBALS['alerts'] = [];
    $GLOBALS['logged'] = [];

    function sql_query($q)
    {
        $GLOBALS['queries'][] = $q;
        if (stripos(ltrim($q), 'SELECT') === 0) {
            foreach ($GLOBALS['select'] as $needle => $rows) {
                if (strpos($q, $needle) !== false) { return new FakeResult($rows); }
            }
            return new FakeResult([]);
        }
        return true;
    }
    function sql_num_rows($r) { return count($r->rows); }
    function sql_fetch_assoc($r) { return array_shift($r->rows) ?: false; }
    function sql_escape_string($s) { return addslashes($s); }
    function sql_insert_id() { return 77; }
    function sql_column_exists($t, $c) { return $c === 'tenant_id' ? !empty($GLOBALS['tenantColumns']) : !empty($GLOBALS['approvalColumns']); }
    function isCloudInstance() { return !empty($GLOBALS['cloud']); }
    function getCurrentTenantId() { return $GLOBALS['currentTenant']; }
    class TenantContext
    {
        public static function getTenantIdForUser($id) { return $GLOBALS['learnerTenant'][$id] ?? null; }
        public static function getTenantByOrgId($id) { return $GLOBALS['tenants'][$id] ?? null; }
    }
    function isMssql() { return false; }
    function getTenantQuery($t, $prefix = '')
    {
        $p = $prefix ? $prefix . '.' : '';

        return !empty($GLOBALS['requestTenant']) ? " AND {$p}tenant_id = " . (int) $GLOBALS['requestTenant'] . ' ' : " AND {$p}tenant_id IS NULL ";
    }
    function updateTenantIdAfterInsert($t) { $GLOBALS['tenantStamped']++; return true; }
    function createNewAlert($class, $module, $section, $prio, $desc, $recipients, $composer)
    {
        if (!empty($GLOBALS['alertThrows'])) { throw new \RuntimeException('mail down'); }
        $GLOBALS['alerts'][] = compact('class', 'module', 'section', 'recipients', 'composer', 'desc');
    }

    require_once __DIR__ . '/../../lib/Audit/AuditLog.php';
    require_once __DIR__ . '/../../lib/CvImport/SkillDictionary.php';
    require_once __DIR__ . '/../../lib/CvImport/Mapper.php';
    require_once __DIR__ . '/../../lib/CvImport/DisciplineApproval.php';
    require_once __DIR__ . '/../../lib/CvImport/CvImportService.php';
    require_once __DIR__ . '/../../lib/CvImport/CvImportView.php';

    use Tangerine365\lib\CvImport\{CvImportService as S, CvImportView, DisciplineApproval as D, Mapper};

    $fail = 0;
    $check = function ($ok, $msg) use (&$fail) { if (!$ok) { $fail++; echo "FAIL: $msg\n"; } };
    $reset = function () {
        $GLOBALS['queries'] = []; $GLOBALS['select'] = []; $GLOBALS['tenantStamped'] = 0;
        $GLOBALS['audit'] = []; $GLOBALS['alerts'] = []; $GLOBALS['logged'] = [];
        $GLOBALS['alertThrows'] = false; $GLOBALS['approvalColumns'] = true;
        $GLOBALS['tenantColumns'] = false; $GLOBALS['cloud'] = false; $GLOBALS['currentTenant'] = null; $GLOBALS['requestTenant'] = null;
        $GLOBALS['learnerTenant'] = []; $GLOBALS['tenants'] = []; $GLOBALS['fakeDb'] = [];
        D::resetAvailability();
        \Tangerine365\db\DbConn::$log = [];
    };
    $inserts = function ($table) { return array_values(array_filter($GLOBALS['queries'], function ($q) use ($table) { return stripos($q, 'INSERT INTO ' . $table) === 0; })); };
    $opts = function (array $p) { $r = []; foreach ($p as $c => $d) { $r[] = ['code' => $c, 'description' => $d]; } return $r; };
    $auditOf = function ($type) { foreach ($GLOBALS['audit'] as $a) { if (($a['event_type'] ?? '') === $type) { return $a; } } return null; };
    $flat = function ($a) { return json_encode($a); };

    // ---- cleaning the text -------------------------------------------------------------------
    $check(Mapper::normalizeDiscipline('  COMPUTER   SCIENCE (Hons) ') === 'Computer Science', 'text is tidied to Title Case without brackets');
    $check(Mapper::normalizeDiscipline('<b>Law</b>') === 'Law', 'markup is removed');
    $check(Mapper::normalizeDiscipline('electrical & electronic engineering') === 'Electrical & Electronic Engineering', '& is kept');
    $check(Mapper::normalizeDiscipline('IT') === 'IT', 'a short acronym is allowed');
    foreach (['N/A', 'none', 'B.S. 2018', 'x', '', 'a b c d e f g', str_repeat('Long ', 20)] as $bad) {
        $check(Mapper::normalizeDiscipline($bad) === null, 'rejected: ' . json_encode($bad));
    }
    $check(Mapper::codeFor('Computer Science', ['COMPUTER_SCIENCE']) === 'COMPUTER_SCIENCE_2', 'a taken code gets a suffix');
    $check(Mapper::codeFor('Mass Communication', []) === 'MASS_COMMUNICATION', 'code is upper case with underscores');
    $check(strlen(Mapper::codeFor(str_repeat('abcdefghij ', 10), [])) <= 40, 'code is at most 40 characters');

    // ---- suggestions (to avoid unnecessary new entries) --------------------------------------------
    $m = new Mapper();
    $list = $opts(['FIN' => 'Finance', 'ECO' => 'Economics', 'ITD' => 'Information Technology', 'CE' => 'Computer Engineering', 'ACC' => 'Accounting']);
    $sug = array_column($m->suggestDisciplines('Computer Science', $list), 'description');
    $check(in_array('Information Technology', $sug, true) && in_array('Computer Engineering', $sug, true), 'Computer Science suggests the IT and Computer Engineering options');
    $check(in_array('Accounting', array_column($m->suggestDisciplines('Accountancy', $list), 'description'), true), 'a different spelling suggests the existing option');
    $check($m->suggestDisciplines('Library Science', $list) === [], 'a genuinely new field gets no suggestion');
    $check(count($m->suggestDisciplines('Computer Science', $list, 1)) === 1, 'the suggestion limit is respected');

    // ---- adding a discipline: pending, with who added it --------------------------------------------
    $reset();
    $GLOBALS['select']['SELECT code, description FROM core_system_variables'] = [['code' => 'FIN', 'description' => 'Finance']];
    $r = S::findOrCreateDiscipline('library science', $opts(['FIN' => 'Finance', 'ECO' => 'Economics']), 5);
    $sv = $inserts('core_system_variables');
    $check($r !== null && $r['created'] === true && $r['code'] === 'LIBRARY_SCIENCE' && $r['description'] === 'Library Science', 'a new discipline is created');
    $check(count($sv) === 1 && strpos($sv[0], "VALUES (3, 'Library Science', 'LIBRARY_SCIENCE', 'pending', 5, NOW())") !== false, 'inserted under the Discipline group (3) as PENDING with who added it and when');
    $check($r['pending'] === true && $r['id'] === 77, 'the result says it is pending and carries the new id');
    $check($GLOBALS['tenantStamped'] === 0 && strpos($sv[0], 'tenant_id') === false, 'without tenants no tenant is written');
    $check(strpos(implode(' ', $GLOBALS['queries']), 'tenant_id') === false, 'without a tenant column the lookup has no tenant condition');

    $reset();
    $GLOBALS['approvalColumns'] = false;
    $r = S::findOrCreateDiscipline('Library Science', $opts([]), 5);
    $check($r['pending'] === false && strpos($inserts('core_system_variables')[0], 'status') === false, 'before the migration it falls back to the old insert (no status column)');

    $reset();
    $r = S::findOrCreateDiscipline('Computer Science', $opts(['FIN' => 'Finance', 'ITD' => 'Information Technology']), 5);
    $check($r !== null && $r['created'] === false && $r['code'] === 'ITD' && empty($inserts('core_system_variables')), 'an equivalent field reuses the existing option (no duplicate)');

    $reset();
    $r = S::findOrCreateDiscipline('finance', $opts(['FIN' => 'Finance']), 5);
    $check($r['created'] === false && $r['code'] === 'FIN' && empty($inserts('core_system_variables')), 'an exact match (any case) reuses the option');

    $reset();
    $GLOBALS['select']['SELECT code, description FROM core_system_variables'] = [['code' => 'LIBRARY_SCIENCE', 'description' => 'Library Science']];
    $r = S::findOrCreateDiscipline('library science', $opts([]), 6);
    $check($r['created'] === false && $r['code'] === 'LIBRARY_SCIENCE' && empty($inserts('core_system_variables')), 'a discipline another learner already added (still pending) is reused, not added twice');

    $reset();
    $check(S::findOrCreateDiscipline('N/A', $opts([]), 5) === null && empty($inserts('core_system_variables')), 'junk is not added');

    $reset();
    $GLOBALS['select']['SELECT code, description FROM core_system_variables'] = [['code' => 'COMPUTER_SCIENCE_X', 'description' => 'Other']];
    $r = S::findOrCreateDiscipline("Children's Education", $opts([]), 5);
    $check(strpos($inserts('core_system_variables')[0], "Children\\'s Education") !== false, 'an apostrophe is escaped in the insert');

    // ---- who sees what -----------------------------------------------------------------------------------
    $check(D::visibilityClause(5, false) === '', 'before the migration nothing is hidden');
    $clause = D::visibilityClause(5, true);
    $check(strpos($clause, "status <> 'pending'") !== false && strpos($clause, 'added_by = 5') !== false, 'a list hides pending rows except the ones the user added');
    $check(strpos(D::visibilityClause(0, true), 'added_by = 0') !== false, 'an anonymous user sees no pending row');

    // ---- the "added by" audit entry and the notification ------------------------------------------------------
    $reset();
    D::auditAdded(77, 'LIBRARY_SCIENCE', 'Library Science', 5);
    $a = $auditOf('cv.discipline_added');
    $check($a !== null, 'an "added by" audit entry is written');
    $json = $flat($a);
    $check($a !== null && strpos($json, 'jane') !== false && strpos($json, 'Library Science') !== false && strpos($json, 'pending') !== false, 'it records who added it, the discipline and that it is pending');

    $reset();
    D::notifyAdmins('Library Science', 5);
    $al = $GLOBALS['alerts'][0] ?? null;
    $check($al !== null && $al['class'] === 'DisciplineApproval', 'the DisciplineApproval event is raised');
    $check($al !== null && $al['recipients'] === [1, 2, 3], 'it goes to the super admins and admins, each once');
    $c = $al['composer'] ?? null;
    $check($c !== null && $c->subject === '_DISCIPLINE_APPROVAL_SUBJECT' && $c->body === '_DISCIPLINE_APPROVAL_TEXT', 'it uses the registered email template');
    $check($c !== null && strpos($c->subst['[added_by]'], 'jane') !== false && $c->subst['[discipline]'] === 'Library Science', 'it carries who added it and the discipline');
    $check($c !== null && $c->subst['[approval_link]'] === 'https://lms.example/appCore/index.php?r=adm/setting/disciplineapproval', 'it carries the link to the approval page');
    $check($c !== null && strpos($c->subst['[added_by]'], '<b>') === false && strpos($c->subst['[added_by]'], '&lt;b&gt;') !== false, 'the name is escaped in the email');

    $reset();
    $GLOBALS['alertThrows'] = true;
    $threw = false;
    try { D::notifyAdmins('Library Science', 5); } catch (\Throwable $e) { $threw = true; }
    $check(!$threw && !empty($GLOBALS['logged']), 'a failing notification never breaks the learner\'s save (it is logged)');

    // ---- the admin approval page -------------------------------------------------------------------------------
    $reset();
    $GLOBALS['select']['FROM core_system_variables sv'] = [[
        'id' => 77, 'code' => 'LIBRARY_SCIENCE', 'description' => 'Library Science', 'added_by' => 5, 'added_at' => '2026-10-08 11:00:00',
        'userid' => '/jane', 'firstname' => 'Jane', 'lastname' => 'Doe']];
    $list = D::listPending();
    $q = implode(' ', $GLOBALS['queries']);
    $check(count($list) === 1 && $list[0]['added_by_name'] === 'Jane Doe (jane)', 'the pending list shows who added each discipline');
    $check(strpos($q, "sv.status = 'pending'") !== false && strpos($q, 'sv.parent_id = 3') !== false && strpos($q, 'sv.tenant_id IS NULL') !== false, 'only pending disciplines of this tenant are listed');

    $reset();
    $GLOBALS['select']["status = 'pending' AND parent_id"] = [];
    $check(D::approve(77, 9) === false && empty(array_filter($GLOBALS['queries'], function ($x) { return stripos($x, 'UPDATE') === 0; })), 'approving something that is not pending changes nothing');

    $reset();
    $GLOBALS['select']['SELECT id, code, description, added_by FROM core_system_variables'] = [['id' => 77, 'code' => 'LIBRARY_SCIENCE', 'description' => 'Library Science', 'added_by' => 5]];
    $ok = D::approve(77, 9);
    $upd = array_values(array_filter($GLOBALS['queries'], function ($x) { return stripos($x, 'UPDATE core_system_variables') === 0; }));
    $check($ok === true && count($upd) === 1 && strpos($upd[0], "status = 'approved'") !== false && strpos($upd[0], 'approved_by = 9') !== false && strpos($upd[0], "status = 'pending'") !== false, 'approve marks it approved with who approved it (and only if still pending)');
    $a = $auditOf('cv.discipline_approved');
    $check($a !== null && strpos($flat($a), 'Approved by') !== false && strpos($flat($a), 'Added by') !== false && strpos($flat($a), 'jane') !== false, 'the approval is audited with the approver and who added it');

    $reset();
    $GLOBALS['select']['SELECT id, code, description, added_by FROM core_system_variables'] = [['id' => 77, 'code' => 'LIBRARY_SCIENCE', 'description' => 'Library Science', 'added_by' => 5]];
    $ok = D::reject(77, 9);
    $check($ok === true && in_array("DELETE FROM core_system_variables WHERE id = 77 AND status = 'pending' AND tenant_id IS NULL ", $GLOBALS['queries'], true), 'reject removes the pending discipline (only a pending one, only in the admin tenant)');
    $check(in_array("UPDATE core_user_profiledetail SET discipline = '' WHERE discipline = 'LIBRARY_SCIENCE'", $GLOBALS['queries'], true), 'reject clears it from the profiles that used it');
    $a = $auditOf('cv.discipline_rejected');
    $check($a !== null && strpos($flat($a), 'Rejected by') !== false && strpos($flat($a), 'jane') !== false, 'the rejection is audited');

    $reset();
    $GLOBALS['approvalColumns'] = false;
    $check(D::listPending() === [] && D::approve(77, 9) === false && D::reject(77, 9) === false, 'before the migration the approval actions do nothing');

    // ---- tenants ---------------------------------------------------------------------------------------------------
    $tenantOn = function ($learnerTenants = [5 => 7], $requestTenant = null) {
        $GLOBALS['cloud'] = true;
        $GLOBALS['tenantColumns'] = true;
        $GLOBALS['learnerTenant'] = $learnerTenants;
        $GLOBALS['requestTenant'] = $requestTenant;
        $GLOBALS['currentTenant'] = $requestTenant;
        $GLOBALS['tenants'] = [7 => ['tenant_id' => 7, 'admin_idst' => 9, 'tenant_url' => 'https://acme.lms.example'], 8 => ['tenant_id' => 8, 'admin_idst' => 19, 'tenant_url' => 'https://beta.lms.example']];
    };
    $allSql = function () { return implode(' | ', $GLOBALS['queries']); };

    // a learner of a tenant: the discipline is written with the learner's tenant, in the same statement
    $reset(); $tenantOn();
    $r = S::findOrCreateDiscipline('library science', $opts(['FIN' => 'Finance']), 5);
    $sv = $inserts('core_system_variables');
    $check($r !== null && $r['created'] === true && $r['tenant_id'] === 7, 'a tenant learner\'s new discipline carries the learner\'s tenant');
    $check(count($sv) === 1 && strpos($sv[0], 'status, added_by, added_at, tenant_id) VALUES') !== false && preg_match("/'pending', 5, NOW\(\), 7\)$/", $sv[0]) === 1, 'the tenant is part of the INSERT (a pending row, who added it, and the tenant)');
    $check($GLOBALS['tenantStamped'] === 0, 'no separate "stamp the tenant after" update is needed (it could miss when the id was not at hand)');
    $check(strpos($allSql(), '(tenant_id IS NULL OR tenant_id = 7)') !== false && strpos($allSql(), 'tenant_id = 8') === false, 'the lookup sees the tenant\'s own and the shared disciplines, not another tenant\'s');

    // the same, with the request on another domain: the learner's own tenant still wins
    $reset(); $tenantOn([5 => 7], 8);
    $r = S::findOrCreateDiscipline('library science', $opts([]), 5);
    $check($r['tenant_id'] === 7 && preg_match('/, 7\)$/', $inserts('core_system_variables')[0]) === 1, 'the discipline belongs to the learner\'s tenant, whatever domain the request came in on');

    // two tenants can have a discipline with the same name and code
    $reset(); $tenantOn([6 => 8]);
    $GLOBALS['select']['SELECT code, description FROM core_system_variables'] = [];   // tenant 8 has none of its own
    $r = S::findOrCreateDiscipline('library science', $opts([]), 6);
    $check($r['created'] === true && $r['code'] === 'LIBRARY_SCIENCE' && $r['tenant_id'] === 8 && preg_match('/, 8\)$/', $inserts('core_system_variables')[0]) === 1
        && strpos($allSql(), 'tenant_id = 7') === false, 'another tenant can add the same name: it is not mistaken for the first tenant\'s pending entry');

    // main instance on a cloud install: no tenant, only shared rows are looked at
    $reset(); $tenantOn([]);
    $r = S::findOrCreateDiscipline('library science', $opts([]), 5);
    $check($r['tenant_id'] === null && strpos($inserts('core_system_variables')[0], 'tenant_id') === false && strpos($allSql(), 'tenant_id IS NULL') !== false, 'a main-instance learner: no tenant on the row, and the lookup only sees the shared disciplines');

    // not a cloud install: nothing about tenants appears
    $reset();
    $GLOBALS['tenantColumns'] = true; $GLOBALS['cloud'] = false;
    $r = S::findOrCreateDiscipline('library science', $opts([]), 5);
    $check($r['tenant_id'] === null && strpos($inserts('core_system_variables')[0], ', tenant_id') === false, 'on an install that is not multi-tenant the row has no tenant');

    // before the approval migration, the old insert still gets the tenant
    $reset(); $tenantOn(); $GLOBALS['approvalColumns'] = false; D::resetAvailability();
    $r = S::findOrCreateDiscipline('library science', $opts([]), 5);
    $check(preg_match("/\\(parent_id, description, code, tenant_id\\) VALUES \\(3, 'Library Science', 'LIBRARY_SCIENCE', 7\\)$/", $inserts('core_system_variables')[0]) === 1, 'the fallback insert (no approval columns yet) carries the tenant too');

    // tenant clauses
    $reset(); $tenantOn();
    $check(D::tenantClause(7) === ' AND (tenant_id IS NULL OR tenant_id = 7) ' && D::tenantClause(null) === ' AND tenant_id IS NULL ' && D::tenantClause(7, 'sv') === ' AND (sv.tenant_id IS NULL OR sv.tenant_id = 7) ', 'the tenant clause: own plus shared for a tenant, shared only for the main instance, with an optional alias');
    $GLOBALS['tenantColumns'] = false;
    $check(D::tenantClause(7) === '', 'no clause when there is no tenant column');

    // the notification goes to the tenant's admins, with the tenant's own link
    $reset(); $tenantOn();
    $GLOBALS['select']['SELECT idst FROM core_user WHERE idst IN'] = [['idst' => 2]];
    D::notifyAdmins('Library Science', 5, 7);
    $al = $GLOBALS['alerts'][0] ?? null;
    $check($al !== null && $al['recipients'] === [2, 9], 'only the admins of the learner\'s tenant are told (plus the tenant\'s own admin account)');
    $check(strpos($allSql(), 'idst IN (1,2,3) AND tenant_id = 7') !== false, 'the admins of the groups are filtered by the learner\'s tenant');
    $check($al !== null && $al['composer']->subst['[approval_link]'] === 'https://acme.lms.example/appCore/index.php?r=adm/setting/disciplineapproval', 'the link opens the approval page on the tenant\'s own address');

    $reset(); $tenantOn([]);
    $GLOBALS['select']['SELECT idst FROM core_user WHERE idst IN'] = [['idst' => 1]];
    D::notifyAdmins('Library Science', 5, null);
    $al = $GLOBALS['alerts'][0] ?? null;
    $check($al !== null && $al['recipients'] === [1] && strpos($allSql(), 'AND tenant_id IS NULL') !== false, 'a main-instance learner: only the main instance\'s admins are told, not a tenant\'s');
    $check($al['composer']->subst['[approval_link]'] === 'https://lms.example/appCore/index.php?r=adm/setting/disciplineapproval', 'and the link is the main address');

    $reset(); $tenantOn();
    $GLOBALS['select']['SELECT idst FROM core_user WHERE idst IN'] = [];
    D::notifyAdmins('Library Science', 5, 7);
    $check(($GLOBALS['alerts'][0]['recipients'] ?? null) === [9], 'a tenant whose admin group is empty still reaches the tenant\'s own admin account');

    $reset();
    D::notifyAdmins('Library Science', 5, null);
    $check(($GLOBALS['alerts'][0]['recipients'] ?? null) === [1, 2, 3], 'without tenants the admins are the same as before');

    // approving and rejecting stay inside the tenant
    $reset(); $tenantOn([5 => 7], 7);
    $GLOBALS['select']['FROM core_system_variables WHERE id = 77'] = [['id' => 77, 'code' => 'LIBRARY_SCIENCE', 'description' => 'Library Science', 'added_by' => 5, 'tenant_id' => 7]];
    $check(D::approve(77, 9) === true, 'a tenant admin approves a pending discipline of the tenant');
    $upd = array_values(array_filter($GLOBALS['queries'], function ($x) { return stripos($x, 'UPDATE core_system_variables') === 0; }));
    $check(count($upd) === 1 && strpos($upd[0], 'tenant_id = 7') !== false, 'the approve statement is limited to the admin\'s tenant');
    $check(strpos($flat($auditOf('cv.discipline_approved')), 'Tenant: 7<br>') !== false, 'the approval audit entry says which tenant it was for');

    $reset(); $tenantOn([5 => 7], 7);
    $GLOBALS['select']['FROM core_system_variables WHERE id = 77'] = [['id' => 77, 'code' => 'LIBRARY_SCIENCE', 'description' => 'Library Science', 'added_by' => 5, 'tenant_id' => 7]];
    $check(D::reject(77, 9) === true, 'a tenant admin rejects a pending discipline of the tenant');
    $del = array_values(array_filter($GLOBALS['queries'], function ($x) { return stripos($x, 'DELETE FROM core_system_variables') === 0; }));
    $clr = array_values(array_filter($GLOBALS['queries'], function ($x) { return stripos($x, 'UPDATE core_user_profiledetail') === 0; }));
    $check(count($del) === 1 && strpos($del[0], 'tenant_id = 7') !== false, 'the delete is limited to the admin\'s tenant');
    $check(count($clr) === 1 && strpos($clr[0], "discipline = 'LIBRARY_SCIENCE'") !== false && strpos($clr[0], 'user_idst IN (SELECT idst FROM core_user WHERE tenant_id = 7)') !== false,
        'only the profiles of that tenant are cleared (another tenant may use the same code for its own discipline)');

    // an admin of another tenant cannot touch it: the lookup is scoped to the admin's own tenant
    $reset(); $tenantOn([5 => 7], 8);
    $GLOBALS['select']['FROM core_system_variables WHERE id = 77'] = [];
    $check(D::approve(77, 19) === false && D::reject(77, 19) === false, 'an admin of another tenant finds nothing to approve or reject');
    $check(strpos($allSql(), 'tenant_id = 8') !== false && strpos($allSql(), 'tenant_id = 7') === false && empty(array_filter($GLOBALS['queries'], function ($x) { return preg_match('/^(UPDATE|DELETE)/i', $x); })), 'and nothing is changed');

    // the learner's dropdown: the real HelperTool::getSysVariable, scoped by tenant
    $helperSrc = str_replace("\r\n", "\n", file_get_contents(__DIR__ . '/../../lib/Helpers/HelperTool.php'));
    preg_match('/    public static function getSysVariable\(.*?(?=\n    (?:public|private|protected) static function )/s', $helperSrc, $mm);
    $GLOBALS['fakeDb'] = [];
    eval('namespace Tangerine365\\lib\\Helpers; class SysVarProbe { ' . $mm[0] . ' }');
    $probe = function ($parent, $code = '') { \Tangerine365\lib\Helpers\SysVarProbe::getSysVariable($parent, $code); return end($GLOBALS['fakeDb']); };
    $reset(); $tenantOn([5 => 7], 7);
    $q = $probe(3);
    $check(strpos($q, '(tenant_id IS NULL OR tenant_id = 7)') !== false, 'the dropdown shows the tenant\'s own and the shared disciplines');
    $q = $probe(3, 'LIBRARY_SCIENCE');
    $check(strpos($q, "code IN('LIBRARY_SCIENCE')") !== false && strpos($q, '(tenant_id IS NULL OR tenant_id = 7)') !== false, 'a lookup by code (a profile showing its own value) is scoped to the tenant too');
    $q = $probe(1);
    $check(strpos($q, '(tenant_id IS NULL OR tenant_id = 7)') !== false, 'every other list (department, grade...) is scoped the same way: a tenant values are not shown to another tenant');
    $reset(); $tenantOn([], null);
    $check(strpos($probe(3), 'AND tenant_id IS NULL') !== false, 'on the main instance the list is the shared one only');
    $reset();
    $check(strpos($probe(3), 'tenant_id') === false, 'without tenants the list is unchanged');

    // ---- the review page ---------------------------------------------------------------------------------------------
    $block = new \ReflectionMethod(CvImportView::class, 'addDisciplineBlock');
    $block->setAccessible(true);
    $reset();
    $withSuggestions = $block->invoke(null, 'Computer Science', $opts(['ITD' => 'Information Technology']));
    $check(strpos($withSuggestions, 'data-code="ITD"') !== false && strpos($withSuggestions, '>Information Technology</button>') !== false, 'similar options are offered first');
    $check(preg_match('/name="add_discipline"[^>]*checked/', $withSuggestions) === 0, 'adding a new entry is unticked when something similar exists');
    $check(strpos($withSuggestions, 'administrator will review it first') !== false, 'the learner is told an administrator reviews a new entry');
    $none = $block->invoke(null, 'Library Science', $opts(['FIN' => 'Finance']));
    $check(strpos($none, 'data-code=') === false && preg_match('/name="add_discipline"[^>]*checked/', $none) === 0, 'even with nothing similar, adding is NOT ticked for the learner');
    $check(preg_match('/name="new_discipline"[^>]*disabled/', $none) === 1 && preg_match('/name="new_discipline"[^>]*disabled/', $withSuggestions) === 1, 'the new-discipline text starts disabled until the learner ticks the box');
    $check(strpos($none, 'Tick to add it as a new discipline') !== false, 'the wording says the learner has to tick to add it');
    $check($block->invoke(null, 'N/A', $opts([])) === '', 'junk gets no add option');

    // the save step: nothing is inserted unless the learner ticked "add"
    $reset();
    S::saveConfirmed(5, ['discipline' => '', 'new_discipline' => 'Library Science']);
    $check(empty($inserts('core_system_variables')), 'a discipline in the form is NOT added when the box was not ticked');
    $reset();
    S::saveConfirmed(5, ['discipline' => '', 'new_discipline' => 'Library Science', 'add_discipline' => '1']);
    $check(count($inserts('core_system_variables')) === 1, 'it is added when the learner ticked the box');
    $reset();
    S::saveConfirmed(5, ['discipline' => 'NOPE', 'new_discipline' => 'Library Science', 'add_discipline' => '1']);
    $check(count($inserts('core_system_variables')) === 1, 'an unknown picked code does not count as a choice, so the ticked box still adds');

    // ---- editing skills by hand ----------------------------------------------------------------
    $reset();
    $GLOBALS['select']['SELECT skill_name, source FROM core_user_skill'] = [['skill_name' => 'Python', 'source' => 'cv']];
    $post = [
        'skill_name' => ['0' => 'Python', 'n1' => 'Public Speaking', 'n2' => '  ', 'n3' => 'python'],
        'skill_level' => ['0' => 'expert', 'n1' => 'beginner', 'n3' => 'novice'],
        'skill_develop' => ['n1'],
        'desired_role' => 'Head of <b>Engineering</b>', 'desired_department' => 'NOPE', 'learning_goals' => 'Lead teams',
    ];
    $ok = S::saveSkillsAndPrefs(5, $post);
    $skillIns = $inserts('core_user_skill');
    $check($ok === true && \Tangerine365\db\DbConn::$log === ['BEGIN', 'COMMIT'], 'skills are saved in one transaction');
    $check(in_array('DELETE FROM core_user_skill WHERE user_idst = 5', $GLOBALS['queries'], true), 'the old list is replaced (all of it, not only CV skills)');
    $check(count($skillIns) === 2, 'blank rows and duplicates (case-insensitive) are dropped');
    $check(strpos($skillIns[0], "'Python', 'expert', 0, 'cv'") !== false, 'an existing CV skill keeps its origin and takes the new level');
    $check(strpos($skillIns[1], "'Public Speaking', 'beginner', 1, 'manual'") !== false, 'a new skill is manual and keeps "develop"');
    $pref = $inserts('core_user_career_pref');
    $check(count($pref) === 1 && strpos($pref[0], "'Head of Engineering'") !== false && strpos($pref[0], '<b>') === false, 'career preferences are saved without markup');
    $check(strpos($pref[0], "'', 'Lead teams'") !== false, 'an unknown department code is ignored');

    $reset();
    $GLOBALS['select']['SELECT 1 FROM core_user_career_pref'] = [['1' => 1]];
    S::saveSkillsAndPrefs(5, ['skill_name' => [], 'desired_role' => '', 'learning_goals' => '']);
    $check(in_array('DELETE FROM core_user_career_pref WHERE user_idst = 5', $GLOBALS['queries'], true), 'emptying the career fields clears them (the edit page allows it)');
    $check(empty($inserts('core_user_skill')), 'an empty skill list saves no skills');

    $reset();
    $tooMany = [];
    for ($i = 0; $i < 90; $i++) { $tooMany["k$i"] = "Skill $i"; }
    S::saveSkillsAndPrefs(5, ['skill_name' => $tooMany]);
    $check(count($inserts('core_user_skill')) === 60, 'at most 60 skills are kept');

    // ---- the table shown to the learner ---------------------------------------------------------
    $tbl = new \ReflectionMethod(CvImportView::class, 'skillsTable');
    $tbl->setAccessible(true);
    $html = $tbl->invoke(null, [
        ['name' => '<img src=x onerror=alert(1)>', 'level' => 'advanced', 'develop' => true],
        ['name' => 'SQL', 'level' => 'novice', 'develop' => false],
    ]);
    $check(strpos($html, '<img') === false && strpos($html, '&lt;img') !== false, 'skill names are escaped');
    $check(strpos($html, 'value="advanced" selected') !== false && strpos($html, 'value="novice" selected') !== false, 'each row shows its saved level');
    $check(preg_match('/name="skill_develop\[\]" value="0" checked/', $html) === 1 && preg_match('/name="skill_develop\[\]" value="1" checked/', $html) === 0, 'only the "develop" skill is ticked');
    $check(strpos($html, 'cv-skill-add') !== false && strpos($html, '__K__') !== false, 'rows can be added');
    $check(strpos($tbl->invoke(null, []), 'cv-skill-add') !== false, 'with no skills the table and the add button still show');

    // ---- recommendations: only the learner's own tenant's courses ---------------------------------------------------
    require_once __DIR__ . '/../../lib/CvImport/ProfileRecommender.php';
    class ElearningLms { public function getCourseList($conditions = [], $limit = '') { $GLOBALS['courseConditions'] = $conditions; return []; } }
    $reset(); $tenantOn([5 => 7], 7);
    $GLOBALS['select']['FROM core_user_skill'] = [['skill_name' => 'React', 'skill_level' => 'novice', 'want_to_develop' => 1]];
    $GLOBALS['courseConditions'] = null;
    \Tangerine365\lib\CvImport\ProfileRecommender::recommend(5, 4);
    $check(is_array($GLOBALS['courseConditions']) && in_array('tenant_id = 7', array_map('trim', $GLOBALS['courseConditions']), true), 'a tenant learner is only recommended the tenants own courses');
    $reset();
    $GLOBALS['select']['FROM core_user_skill'] = [['skill_name' => 'React', 'skill_level' => 'novice', 'want_to_develop' => 1]];
    \Tangerine365\lib\CvImport\ProfileRecommender::recommend(5, 4);
    $check(in_array('tenant_id IS NULL', array_map('trim', $GLOBALS['courseConditions']), true), 'a main-instance learner is only recommended the courses that belong to no tenant');

    echo $fail ? "$fail failure(s)\n" : "all discipline, approval and skills checks passed\n";
    exit($fail ? 1 : 0);
}
