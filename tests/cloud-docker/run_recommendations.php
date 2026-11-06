<?php
// Usage (DB_* set): php run_recommendations.php
require __DIR__ . '/harness.php';

// This test is for the course recommendations of the branch feature/better-recommendations. Where that branch is not merged (the classes do not exist) there
// is nothing to test: say so instead of stopping with a fatal error.
if (!class_exists(\Tangerine365\lib\Recommendation\RecommendationData::class) || !class_exists(\Tangerine365\lib\Recommendation\CourseSuggestions::class)) {
    $GLOBALS['results'][] = ['area' => 'recommendations', 'name' => 'needs the classes of feature/better-recommendations', 'status' => 'NOTE', 'detail' => 'skipped: that branch is not merged here'];
    finish(__DIR__ . '/out/recommendations_' . getDatabaseDriver() . '.json');
    exit(0);
}

use Tangerine365\lib\Recommendation\CourseSuggestions;
use Tangerine365\lib\Recommendation\RecommendationData;

wipe();
$W = ['m' => world('m', null), 'a' => world('a', 1), 'b' => world('b', 2)];
$contexts = ['main site' => [null, 'm'], 'tenant 1' => [1, 'a'], 'tenant 2' => [2, 'b']];

foreach ($contexts as $label => [$tenant, $p]) {
    $w = $W[$p];
    set_tenant($tenant);
    set_user($w['R'], ADMIN_GROUP_USER);
    $data = new RecommendationData();
    $area = "recommendations / $label";

    check($area, 'history', function () use ($data, $w) {
        $ids = array_column($data->history($w['R']), 'course');
        sort($ids);
        $want = [$w['rh'], $w['rB']];
        sort($want);

        return $ids === $want ? true : 'have ' . json_encode($ids) . ' want ' . json_encode($want);
    });
    check($area, 'enrolledIds', function () use ($data, $w) {
        $ids = $data->enrolledIds($w['R']);
        sort($ids);
        $want = [$w['rh'], $w['rB']];
        sort($want);

        return $ids === $want ? true : 'have ' . json_encode($ids);
    });
    check($area, 'supervisorIds (pending + rejected only)', function () use ($data, $w) {
        $ids = $data->supervisorIds($w['R']);
        sort($ids);
        $want = [$w['rC'], $w['rD']];
        sort($want);

        return $ids === $want ? true : 'have ' . json_encode($ids);
    });
    $cands = [];
    check($area, 'candidates', function () use ($data, $w, &$cands) {
        $cands = array_keys($data->candidates($w['R']));
        sort($cands);
        // open for self sign-up: rh rA rB rC rD rSkill rPeer (can_subscribe 2) and rI (method 2); never rF (not yet open), rH (no sign-up), rG (switched off)
        $want = [$w['rh'], $w['rA'], $w['rB'], $w['rC'], $w['rD'], $w['rSkill'], $w['rPeer'], $w['rI']];
        sort($want);

        return $cands === $want ? true : 'have ' . json_encode($cands) . ' want ' . json_encode($want);
    });
    check($area, 'gaps (role needs skill 2, learner has none)', function () use ($data, $w) {
        $g = $data->gaps($w['R']);

        return array_keys($g) === [$w['skill']] && abs($g[$w['skill']]['missing'] - 2.0) < 1e-9 && $g[$w['skill']]['name'] === "Skill $w[p]" ? true : json_encode($g);
    });
    check($area, 'skillCourses', function () use ($data, $w) {
        $c = $data->skillCourses([$w['skill']]);

        return count($c) === 1 && $c[0]['course'] === $w['rSkill'] ? true : json_encode($c);
    });
    check($area, 'peers', function () use ($data, $w) {
        $r = $data->peers($w['R'], $data->history($w['R']));

        return $r['count'] === 3 && isset($r['courses'][$w['rPeer']]) && $r['courses'][$w['rPeer']]['peers'] === 3 ? true : json_encode($r);
    });
    check($area, 'categoryNames', function () use ($data, $w) {
        $n = $data->categoryNames([1, 2, 3, 4, 5, 6, 7, 8, 9]);

        return is_array($n) ? true : 'not an array';
    });
    check($area, 'courseRows', function () use ($data, $w) {
        $r = $data->courseRows([$w['rA'], $w['rSkill']]);

        return array_keys($r) == [$w['rA'], $w['rSkill']] || array_keys($r) == [$w['rSkill'], $w['rA']] ? true : json_encode(array_keys($r));
    });

    $sug = [];
    check($area, 'suggestions run', function () use (&$sug, $w) {
        $sug = (new CourseSuggestions())->forUser($w['R'], 20);

        return $sug ? true : 'no suggestions at all';
    });
    $ids = array_map(function ($s) { return (int)$s['course']['idCourse']; }, $sug);
    check($area, 'never a course the learner already has', function () use ($ids, $w) {
        return array_intersect($ids, [$w['rh'], $w['rB']]) ? 'suggested ' . json_encode(array_intersect($ids, [$w['rh'], $w['rB']])) : true;
    });
    check($area, 'never a pending or rejected supervisor recommendation', function () use ($ids, $w) {
        return array_intersect($ids, [$w['rC'], $w['rD']]) ? 'suggested ' . json_encode(array_intersect($ids, [$w['rC'], $w['rD']])) : true;
    });
    check($area, 'never a closed / switched-off / not-open course', function () use ($ids, $w) {
        $bad = array_filter([$w['rF'], $w['rH'], $w['rG'] ?? null]);

        return array_intersect($ids, $bad) ? 'suggested ' . json_encode(array_intersect($ids, $bad)) : true;
    });
    check($area, 'suggests the skill course, the peers\' course and the open ones', function () use ($ids, $w) {
        $want = [$w['rSkill'], $w['rPeer'], $w['rA'], $w['rI']];
        $missing = array_diff($want, $ids);

        return $missing ? 'missing ' . json_encode(array_values($missing)) . ' got ' . json_encode($ids) : true;
    });
    check($area, 'every suggestion is of this site only', function () use ($ids, $W, $p) {
        foreach ($W as $q => $other) {
            if ($q === $p) {
                continue;
            }
            foreach (['rh', 'rA', 'rB', 'rC', 'rD', 'rF', 'rH', 'rI', 'rSkill', 'rPeer', 'c1', 'c2', 'c3', 'c5'] as $k) {
                if (in_array($other[$k], $ids, true)) {
                    return "suggests $k of site $q";
                }
            }
        }

        return true;
    });
    check($area, 'reasons are given (skill / peers)', function () use ($sug, $w) {
        $types = [];
        foreach ($sug as $s) {
            if ((int)$s['course']['idCourse'] === $w['rSkill'] || (int)$s['course']['idCourse'] === $w['rPeer']) {
                $types[(int)$s['course']['idCourse']] = array_column($s['reasons'], 'type');
            }
        }

        return count($types) === 2 && $types[$w['rSkill']] && $types[$w['rPeer']] ? true : json_encode($types);
    });
}
finish(__DIR__ . '/out/reco_' . getDatabaseDriver() . '.json');
