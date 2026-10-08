<?php
// Usage: php tests/CvImport/discipline_and_skills.php
// Checks adding a discipline from a CV (pending, approval, notification, audit) and editing skills by hand.
// The database, the event manager and the audit log are faked: the test records the SQL, the alert and the
// audit events that would be produced, so no database is needed.

namespace FormaLms\db {
    class DbConn
    {
        public static $log = [];
        public static function getInstance() { return new self(); }
        public function start_transaction() { self::$log[] = 'BEGIN'; }
        public function commit() { self::$log[] = 'COMMIT'; }
        public function rollback() { self::$log[] = 'ROLLBACK'; }
    }
}

namespace FormaLms\lib {
    class Get { public static function site_url() { return 'https://lms.example/'; } }
    class Forma { public static function getAclManager() { return new \FakeAcl(); } }
}

namespace FormaLms\lib\Helpers {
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
    function sql_column_exists($t, $c) { return !empty($GLOBALS['approvalColumns']); }
    function isMssql() { return false; }
    function getTenantQuery($t, $prefix = '') { return ' AND ' . ($prefix ? $prefix . '.' : '') . 'tenant_id IS NULL '; }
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

    use FormaLms\lib\CvImport\{CvImportService as S, CvImportView, DisciplineApproval as D, Mapper};

    $fail = 0;
    $check = function ($ok, $msg) use (&$fail) { if (!$ok) { $fail++; echo "FAIL: $msg\n"; } };
    $reset = function () {
        $GLOBALS['queries'] = []; $GLOBALS['select'] = []; $GLOBALS['tenantStamped'] = 0;
        $GLOBALS['audit'] = []; $GLOBALS['alerts'] = []; $GLOBALS['logged'] = [];
        $GLOBALS['alertThrows'] = false; $GLOBALS['approvalColumns'] = true;
        D::resetAvailability();
        \FormaLms\db\DbConn::$log = [];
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
    $check($GLOBALS['tenantStamped'] === 1, 'the new row is stamped with the tenant, like the admin screen does');
    $check(strpos(implode(' ', $GLOBALS['queries']), 'tenant_id IS NULL') !== false, 'the lookup is limited to the tenant scope');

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
    $check($ok === true && in_array("DELETE FROM core_system_variables WHERE id = 77 AND status = 'pending'", $GLOBALS['queries'], true), 'reject removes the pending discipline (and only a pending one)');
    $check(in_array("UPDATE core_user_profiledetail SET discipline = '' WHERE discipline = 'LIBRARY_SCIENCE'", $GLOBALS['queries'], true), 'reject clears it from the profiles that used it');
    $a = $auditOf('cv.discipline_rejected');
    $check($a !== null && strpos($flat($a), 'Rejected by') !== false && strpos($flat($a), 'jane') !== false, 'the rejection is audited');

    $reset();
    $GLOBALS['approvalColumns'] = false;
    $check(D::listPending() === [] && D::approve(77, 9) === false && D::reject(77, 9) === false, 'before the migration the approval actions do nothing');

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
    $check($ok === true && \FormaLms\db\DbConn::$log === ['BEGIN', 'COMMIT'], 'skills are saved in one transaction');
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

    echo $fail ? "$fail failure(s)\n" : "all discipline, approval and skills checks passed\n";
    exit($fail ? 1 : 0);
}
