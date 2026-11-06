<?php
/**
 * INVENTED data, three separate "worlds" with the same shape: the main site (tenant_id NULL), tenant 1 and tenant 2.
 * "Today" is 2026-10-14. Every world has: a god administrator, a limited administrator who administers group A and courses c1, c2, c5,
 * learners l1, l2 (in group A), l3 (not in the administrator's group), l4 (suspended, in group A), l5 (in group A, never logged in), l6 (outside, never logged in).
 */
const TODAY = '2026-10-14';

function ins(string $table, array $v, ?int $tenant = null): int
{
    if (Seed::has($table, 'tenant_id')) {
        $v['tenant_id'] = $tenant;
    }

    return Seed::insert($table, $v);
}

function wipe(): void
{
    foreach (['learning_courseuser', 'learning_course', 'learning_category', 'learning_course_recommendations', 'learning_competence', 'learning_competence_lang', 'learning_competence_user',
        'learning_competence_course', 'core_fncrole', 'core_fncrole_group', 'core_fncrole_competence', 'core_admin_tree', 'core_admin_course', 'core_group_members', 'core_group', 'core_user', 'core_st',
        'learning_catalogue', 'learning_catalogue_entry', 'aicore_rate_limits', 'knowledge_chat_rate_limits', 'aicore_usage'] as $t) {
        Seed::exec("DELETE FROM $t");
    }
    // a test that sets the monthly AI allowance must not leave it set for the next one
    Seed::exec("UPDATE core_setting SET param_value = '0' WHERE param_name = 'knowledgeassistant_monthly_token_limit'");
}

function mkuser(string $userid, ?int $tenant, array $extra = []): int
{
    $idst = ins('core_st', [], null);
    ins('core_user', array_merge(['idst' => $idst, 'userid' => '/' . $userid, 'firstname' => ucfirst($userid), 'lastname' => 'Tester', 'valid' => 1, 'lastenter' => '2026-10-13 09:00:00'], $extra), $tenant);

    return $idst;
}

function mkgroup(string $groupid, ?int $tenant): int
{
    $idst = ins('core_st', [], null);
    ins('core_group', ['idst' => $idst, 'groupid' => $groupid, 'type' => 'free'], $tenant);

    return $idst;
}

function mkcourse(string $p, string $code, ?int $tenant, array $extra = []): int
{
    return ins('learning_course', array_merge(['idCategory' => 0, 'code' => "$p-$code", 'name' => "Course $p-$code", 'status' => 2, 'course_type' => 'elearning', 'create_date' => '2026-01-01 00:00:00',
        'can_subscribe' => 0, 'subscribe_method' => 0], $extra), $tenant);
}

function enrol(int $user, int $course, ?int $tenant, array $extra = []): int
{
    return ins('learning_courseuser', array_merge(['edition_id' => 0, 'idUser' => $user, 'idCourse' => $course, 'level' => 3, 'status' => 1, 'waiting' => 0, 'date_inscr' => '2026-09-01 00:00:00'], $extra), $tenant);
}

/** @return array ids and the answers worked out by hand */
function world(string $p, ?int $tenant): array
{
    $w = ['p' => $p, 'tenant' => $tenant];
    $w['god'] = mkuser("{$p}god", $tenant);
    $w['adm'] = mkuser("{$p}adm", $tenant);
    $w['l1'] = mkuser("{$p}l1", $tenant, ['lastenter' => '2026-06-01 10:00:00']);
    $w['l2'] = mkuser("{$p}l2", $tenant, ['lastenter' => '2026-10-10 10:00:00']);
    $w['l3'] = mkuser("{$p}l3", $tenant, ['lastenter' => '2026-01-01 10:00:00']);
    $w['l4'] = mkuser("{$p}l4", $tenant, ['valid' => 0, 'lastenter' => '2026-01-01 10:00:00']);
    $w['l5'] = mkuser("{$p}l5", $tenant, ['lastenter' => null]);
    $w['l6'] = mkuser("{$p}l6", $tenant, ['lastenter' => null]);
    if ($tenant === null) {
        // the LMS has one guest account; the reports must leave it out
        $w['anon'] = mkuser('Anonymous', null, ['lastenter' => null]);
    }
    $w['grpA'] = mkgroup("/{$p}/groupA", $tenant);
    foreach (['l1', 'l2', 'l4', 'l5'] as $l) {
        ins('core_group_members', ['idst' => $w['grpA'], 'idstMember' => $w[$l], 'filter' => ''], $tenant);
    }
    ins('core_admin_tree', ['idst' => (string)$w['grpA'], 'idstAdmin' => (string)$w['adm']], $tenant);

    $w['c1'] = mkcourse($p, 'c1', $tenant);
    $w['c2'] = mkcourse($p, 'c2', $tenant, ['date_end' => '2026-09-20', 'valid_time' => 30]);
    $w['c3'] = mkcourse($p, 'c3', $tenant);
    $w['c4'] = mkcourse($p, 'c4', $tenant, ['course_type' => 'assessment']);
    $w['c5'] = mkcourse($p, 'c5', $tenant, ['valid_time' => 10]);
    foreach (['c1', 'c2', 'c5'] as $c) {
        ins('core_admin_course', ['idst_user' => $w['adm'], 'id_entry' => $w[$c], 'type_of_entry' => 'course'], $tenant);
    }
    $w['e'] = [];
    $e = function (string $name, string $l, string $c, array $x) use (&$w, $tenant) {
        $w['e'][$name] = enrol($w[$l], $w[$c], $tenant, $x);
    };
    // overdue by hand: E1 due 10-01 (13 days), E3 earliest of 10-30 / 09-20 / 09-01+30=10-01 is 09-20 (24 days), E4 09-20 (24), E5 09-01+10=09-11 (33)
    $e('E1', 'l1', 'c1', ['status' => 1, 'date_expire_validity' => '2026-10-01 00:00:00', 'date_inscr' => '2026-10-02 00:00:00']);
    $e('E2', 'l2', 'c1', ['status' => 0, 'date_inscr' => '2026-08-01 00:00:00']);
    $e('E3', 'l1', 'c2', ['status' => 1, 'date_first_access' => '2026-09-01 00:00:00', 'date_expire_validity' => '2026-10-30 00:00:00']);
    $e('E4', 'l2', 'c2', ['status' => 0, 'date_inscr' => '2026-09-30 00:00:00']);
    $e('E5', 'l1', 'c5', ['status' => 1, 'date_first_access' => '2026-09-01 00:00:00']);
    $e('E6', 'l2', 'c5', ['status' => 1, 'date_first_access' => '2026-10-10 00:00:00']);
    $e('E7', 'l5', 'c1', ['status' => 2, 'date_expire_validity' => '2026-10-20 00:00:00', 'date_complete' => '2026-10-05 00:00:00']);
    $e('E8', 'l3', 'c1', ['status' => 1, 'date_expire_validity' => '2026-09-01 00:00:00']);
    $e('E9', 'l4', 'c1', ['status' => 1, 'date_expire_validity' => '2026-09-01 00:00:00']);
    $e('E10', 'l1', 'c3', ['status' => 1, 'date_expire_validity' => '2026-09-01 00:00:00']);
    $e('E11', 'l2', 'c3', ['status' => 1, 'date_expire_validity' => '2026-09-01 00:00:00', 'waiting' => 1]);
    $e('E12', 'l1', 'c4', ['status' => 1, 'date_expire_validity' => '2026-09-01 00:00:00']);
    $e('E13', 'l2', 'c3', ['status' => 2, 'date_complete' => '2026-10-07 00:00:00', 'date_inscr' => '2026-10-03 00:00:00']);

    // recommendations: learner R, who took rh (started), and the candidate courses
    $w['R'] = mkuser("{$p}R", $tenant);
    $w['P'] = [];
    foreach (['1', '2', '3'] as $n) {
        $w['P'][] = mkuser("{$p}peer$n", $tenant);
    }
    $cat = ins('learning_category', ['idParent' => 0, 'lev' => 1, 'iLeft' => 1, 'iRight' => 2, 'path' => '/root/Safety'], $tenant);
    $sub = ['can_subscribe' => 2, 'idCategory' => $cat];
    $w['rh'] = mkcourse($p, 'rh', $tenant, $sub);
    $w['rA'] = mkcourse($p, 'rA', $tenant, $sub);
    $w['rB'] = mkcourse($p, 'rB', $tenant, $sub);
    $w['rC'] = mkcourse($p, 'rC', $tenant, $sub);
    $w['rD'] = mkcourse($p, 'rD', $tenant, $sub);
    $w['rF'] = mkcourse($p, 'rF', $tenant, ['status' => 0] + $sub);
    $w['rH'] = mkcourse($p, 'rH', $tenant, ['can_subscribe' => 0, 'idCategory' => $cat]);
    $w['rI'] = mkcourse($p, 'rI', $tenant, ['can_subscribe' => 1, 'subscribe_method' => 2, 'idCategory' => $cat]);
    $w['rSkill'] = mkcourse($p, 'rSkill', $tenant, $sub);
    $w['rPeer'] = mkcourse($p, 'rPeer', $tenant, $sub);
    if (Seed::has('learning_course', 'enable_recommendation')) {
        $w['rG'] = mkcourse($p, 'rG', $tenant, ['enable_recommendation' => 0] + $sub);
    }
    enrol($w['R'], $w['rh'], $tenant, ['status' => 1]);
    enrol($w['R'], $w['rB'], $tenant, ['status' => 0]);
    foreach ($w['P'] as $peer) {
        enrol($peer, $w['rh'], $tenant, ['status' => 1]);
        enrol($peer, $w['rPeer'], $tenant, ['status' => 2]);
    }
    $recommender = Seed::has('learning_course_recommendations', 'recommender_id') ? 'recommender_id' : 'recommeder_id';
    ins('learning_course_recommendations', [$recommender => $w['adm'], 'user_id' => $w['R'], 'course_id' => $w['rC'], 'status' => 'pending']);
    ins('learning_course_recommendations', [$recommender => $w['adm'], 'user_id' => $w['R'], 'course_id' => $w['rD'], 'status' => 'rejected']);
    // a skill the learner's role needs (score 2) and lacks; one course gives it
    $role = mkgroup("/fncroles/{$p}analyst", $tenant);
    $fg = ins('core_fncrole_group', []);
    ins('core_fncrole', ['id_fncrole' => $role, 'id_group' => $fg]);
    ins('core_group_members', ['idst' => $role, 'idstMember' => $w['R'], 'filter' => ''], $tenant);
    $w['skill'] = ins('learning_competence', ['score' => 0, 'type' => 'score', 'typology' => 'skill'], $tenant);
    ins('learning_competence_lang', ['id_competence' => $w['skill'], 'lang_code' => 'english', 'name' => "Skill $p"]);
    ins('core_fncrole_competence', ['id_fncrole' => $role, 'id_competence' => $w['skill'], 'score' => 2, 'expiration' => 0]);
    ins('learning_competence_course', ['id_competence' => $w['skill'], 'id_course' => $w['rSkill'], 'score' => 2, 'retraining' => 0]);

    return $w;
}

function set_user(int $idst, string $level): void
{
    $ref = new ReflectionClass(\Tangerine365\lib\Tangerine365User::class);
    $u = $ref->newInstanceWithoutConstructor();
    foreach (['idst' => $idst, 'user_level' => $level] as $prop => $val) {
        $p = $ref->getProperty($prop);
        $p->setAccessible(true);
        $p->setValue($u, $val);
    }
    // the user's saved preferences are not read in this harness
    $pref = $ref->getProperty('userPreference');
    $pref->setAccessible(true);
    $pref->setValue($u, new class {
        public function getPreference($path)
        {
            // a signed-in user always has a language; the rest of the preferences are not read here
            return $path === 'ui.language' ? 'english' : null;
        }
    });
    \Tangerine365\lib\Tangerine365User::setCurrentUser($u);
}

/** the LMS reads APP_INSTANCE from the .env file in the site root (EnvUtil); the file is a throwaway of this harness, removed at the end */
function set_tenant(?int $tenant): void
{
    static $tick = 0;
    $env = _base_ . '/.env';
    // a web server process of a test also writes this file; the modification time must differ from everything written before, by any process
    clearstatcache(true, $env);
    $stamp = max($tick + 1, (int)microtime(true), is_file($env) ? (int)filemtime($env) + 1 : 0);
    $tick = $stamp;
    file_put_contents($env, 'APP_INSTANCE=' . ($tenant === null ? 'main' : 'cloud') . "\n");
    // EnvUtil caches by modification time in whole seconds: give each switch its own time
    touch($env, $stamp);
    clearstatcache(true, $env);
    $session = \Tangerine365\lib\Session\SessionManager::getInstance()->getSession();
    if ($tenant === null) {
        unset($_COOKIE['tenant_data']);
        $session && $session->remove('tenant');
    } else {
        $data = ['tenant_id' => $tenant, 'orgId' => $tenant];
        $_COOKIE['tenant_data'] = json_encode($data);
        $session && $session->set('tenant', $data);
    }
}
