<?php
// Dashboard access charts and tag search, with data, so the results are checked and not only that the SQL runs.
// Usage (DB_* set): php run_group_by_fixes.php <label>
require __DIR__ . '/harness.php';

wipe();
$GLOBALS['framework']['visuItem'] = 25;
foreach (['learning_tracksession', 'core_tag', 'core_tag_relation', 'core_tag_resource'] as $t) {
    Seed::exec("DELETE FROM $t");
}
$W = world('m', null);
set_tenant(null);
$now = date('Y-m-d H:i:s');
// sessions today: l1 twice in c1 (in scope), l3 in c1 (learner outside the administrator's group), l2 in c3 (course outside the administrator's courses)
foreach ([['l1', 'c1'], ['l1', 'c1'], ['l3', 'c1'], ['l2', 'c3']] as [$u, $c]) {
    ins('learning_tracksession', ['idUser' => $W[$u], 'idCourse' => $W[$c], 'enterTime' => $now, 'lastTime' => $now, 'session_id' => bin2hex(random_bytes(8))]);
}
// the learner-per-day counts: one count per learner (the last visit of each), summed over the 30 days
$total = function (array $o): int { return array_sum(array_column($o, 'c')); };
$totalJs = function (array $o): int { return array_sum(json_decode($o['y_axis'], true)); };
foreach (['getUsersChartAccessData' => $total, 'getUsersChartAccessDataJS' => $totalJs] as $method => $sum) {
    foreach (['god administrator' => [$W['god'], ADMIN_GROUP_GODADMIN, 3], 'limited administrator' => [$W['adm'], ADMIN_GROUP_ADMIN, 1]] as $who => [$idst, $level, $want]) {
        check('DashboardAdm', "$method: $who sees $want learner(s) with a visit", function () use ($method, $sum, $idst, $level, $want) {
            set_user($idst, $level);
            require_once _adm_ . '/models/DashboardAdm.php';
            $have = $sum((new DashboardAdm())->$method(30));

            return $have === $want ? true : "have $have want $want";
        });
    }
    check('DashboardAdm', "$method: administrator with no learners sees nothing", function () use ($method, $sum) {
        set_user(mkuser('zeroadm' . mt_rand(100, 999), null), ADMIN_GROUP_ADMIN);
        $have = $sum((new DashboardAdm())->$method(30));

        return $have === 0 ? true : "have $have";
    });
}

// tags: tag 1 and 2 on resource 10 (in course 5 and 6), tag 1 on resource 11
$GLOBALS['framework']['use_tag'] = 'on';
$t1 = ins('core_tag', ['tag_name' => 'safety']);
$t2 = ins('core_tag', ['tag_name' => 'fire']);
ins('core_tag_resource', ['id_resource' => 10, 'resource_type' => 'course', 'title' => 'Fire drill', 'sample_text' => 'sample', 'permalink' => 'p10']);
ins('core_tag_resource', ['id_resource' => 11, 'resource_type' => 'course', 'title' => 'Safety basics', 'sample_text' => 'sample', 'permalink' => 'p11']);
foreach ([[$t1, 10, 5], [$t2, 10, 6], [$t1, 10, 6], [$t1, 11, 5]] as [$tag, $res, $course]) {
    ins('core_tag_relation', ['id_tag' => $tag, 'id_resource' => $res, 'resource_type' => 'course', 'id_user' => 1, 'id_course' => $course]);
}
check('Tags', 'getResourceByTags returns the tagged resources with their related tags', function () use ($t1) {
    require_once _adm_ . '/lib/lib.tags.php';
    $r = (new Tags('course'))->getResourceByTags($t1);
    $list = $r['list'] ?? [];
    ksort($list);
    if (array_keys($list) !== ['10_course', '11_course']) {
        return 'resources ' . json_encode(array_keys($list));
    }
    $n10 = count($list['10_course']['related_tags']);
    $n11 = count($list['11_course']['related_tags']);
    $occ = [(int)$list['10_course']['occurences'], (int)$list['11_course']['occurences']];
    $course10 = (int)$list['10_course']['id_course'];

    return $n10 === 2 && $n11 === 1 && $occ === [2, 1] && in_array($course10, [5, 6], true) && $list['10_course']['title'] === 'Fire drill' ? true
        : json_encode(['related' => [$n10, $n11], 'occurences' => $occ, 'course' => $course10]);
});
finish(__DIR__ . '/out/groupby_' . ($argv[1] ?? 'x') . '_' . getDatabaseDriver() . '.json');
