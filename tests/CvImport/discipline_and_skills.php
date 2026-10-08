<?php
// Usage: php tests/CvImport/discipline_and_skills.php
// Checks auto-adding a discipline and editing skills by hand. The database is faked: the test records
// the SQL that would run, so escaping, tenant stamping and the transaction can be checked without a DB.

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

namespace FormaLms\lib\Helpers {
    class HelperTool
    {
        public static function getSysVariable($parent, $code = '') { return []; }
    }
}

namespace {
    class Log { public static function add($m) {} }
    class FakeResult { public $rows; public function __construct(array $r) { $this->rows = $r; } }

    $GLOBALS['queries'] = [];
    $GLOBALS['select'] = [];          // 'substring of query' => rows
    $GLOBALS['tenantStamped'] = 0;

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
    function getTenantQuery($t) { return ' AND tenant_id IS NULL '; }
    function updateTenantIdAfterInsert($t) { $GLOBALS['tenantStamped']++; return true; }

    require_once __DIR__ . '/../../lib/Audit/AuditLog.php';
    require_once __DIR__ . '/../../lib/CvImport/SkillDictionary.php';
    require_once __DIR__ . '/../../lib/CvImport/Mapper.php';
    require_once __DIR__ . '/../../lib/CvImport/CvImportService.php';
    require_once __DIR__ . '/../../lib/CvImport/CvImportView.php';

    use FormaLms\lib\CvImport\{CvImportService as S, CvImportView, Mapper};

    $fail = 0;
    $check = function ($ok, $msg) use (&$fail) { if (!$ok) { $fail++; echo "FAIL: $msg\n"; } };
    $reset = function () { $GLOBALS['queries'] = []; $GLOBALS['select'] = []; $GLOBALS['tenantStamped'] = 0; \FormaLms\db\DbConn::$log = []; };
    $inserts = function ($table) { return array_values(array_filter($GLOBALS['queries'], function ($q) use ($table) { return stripos($q, 'INSERT INTO ' . $table) === 0; })); };
    $opts = function (array $p) { $r = []; foreach ($p as $c => $d) { $r[] = ['code' => $c, 'description' => $d]; } return $r; };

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

    // ---- adding a discipline -----------------------------------------------------------------
    $reset();
    $GLOBALS['select']['SELECT code FROM core_system_variables'] = [['code' => 'FIN']];
    $r = S::findOrCreateDiscipline('library science', $opts(['FIN' => 'Finance', 'ECO' => 'Economics']));
    $sv = $inserts('core_system_variables');
    $check($r !== null && $r['created'] === true && $r['code'] === 'LIBRARY_SCIENCE' && $r['description'] === 'Library Science', 'a new discipline is created');
    $check(count($sv) === 1 && strpos($sv[0], "VALUES (3, 'Library Science', 'LIBRARY_SCIENCE')") !== false, 'inserted under the Discipline group (3) with description and code');
    $check($GLOBALS['tenantStamped'] === 1, 'the new row is stamped with the tenant, like the admin screen does');
    $check(strpos(implode(' ', $GLOBALS['queries']), 'tenant_id IS NULL') !== false, 'the code check is limited to the tenant scope');

    $reset();
    $r = S::findOrCreateDiscipline('Computer Science', $opts(['FIN' => 'Finance', 'ITD' => 'Information Technology']));
    $check($r !== null && $r['created'] === false && $r['code'] === 'ITD' && empty($inserts('core_system_variables')), 'an equivalent field reuses the existing option (no duplicate)');

    $reset();
    $r = S::findOrCreateDiscipline('finance', $opts(['FIN' => 'Finance']));
    $check($r['created'] === false && $r['code'] === 'FIN' && empty($inserts('core_system_variables')), 'an exact match (any case) reuses the option');

    $reset();
    $check(S::findOrCreateDiscipline('N/A', $opts([])) === null && empty($GLOBALS['queries']), 'junk is not added and nothing is queried');

    $reset();
    $GLOBALS['select']['SELECT code FROM core_system_variables'] = [['code' => 'COMPUTER_SCIENCE']];
    $r = S::findOrCreateDiscipline('Computer Science', $opts([]));
    $check($r['code'] === 'COMPUTER_SCIENCE_2', 'a code already used in the group is not reused');

    $reset();
    $r = S::findOrCreateDiscipline("Children's Education", $opts([]));
    $check(strpos($inserts('core_system_variables')[0], "Children\\'s Education") !== false, "an apostrophe is escaped in the insert");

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
    $m = new \ReflectionMethod(CvImportView::class, 'skillsTable');
    $m->setAccessible(true);
    $html = $m->invoke(null, [
        ['name' => '<img src=x onerror=alert(1)>', 'level' => 'advanced', 'develop' => true],
        ['name' => 'SQL', 'level' => 'novice', 'develop' => false],
    ]);
    $check(strpos($html, '<img') === false && strpos($html, '&lt;img') !== false, 'skill names are escaped');
    $check(strpos($html, 'value="advanced" selected') !== false && strpos($html, 'value="novice" selected') !== false, 'each row shows its saved level');
    $check(preg_match('/name="skill_develop\[\]" value="0" checked/', $html) === 1 && preg_match('/name="skill_develop\[\]" value="1" checked/', $html) === 0, 'only the "develop" skill is ticked');
    $check(strpos($html, 'cv-skill-add') !== false && strpos($html, '__K__') !== false, 'rows can be added');
    $empty = $m->invoke(null, []);
    $check(strpos($empty, 'cv-skill-add') !== false, 'with no skills the table and the add button still show');

    echo $fail ? "$fail failure(s)\n" : "all discipline and skills checks passed\n";
    exit($fail ? 1 : 0);
}
