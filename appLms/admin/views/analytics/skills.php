<?php

/*
 * FORMA - The E-Learning Suite
 *
 * Copyright (c) 2013-2023 (Forma)
 * https://www.formalms.org
 * License https://www.gnu.org/licenses/old-licenses/gpl-2.0.txt
 */

$e = function ($v) { return htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8'); };
$t = function ($key, $default, $replace = []) { return Lang::t($key, 'report', $replace, false, $default); };

$title = $t('_ANALYTICS_SKILLS', 'Skills gap');
$subtitle = $t('_ANALYTICS_SKILLS_SUBTITLE', 'The skills learners listed on their profile or CV against the courses on offer. A course matches a skill when its name or description has every word of the skill.');
$what = 'skills';
?>
<div class="content-header"></div>
<div class="row">
    <div class="col-12">
        <div class="box">
            <div class="box-header">
                <?php include __DIR__ . '/_header.php'; ?>
            </div>

            <div class="box-body">
                <?php if (!$available): ?>
                    <div class="alert alert-info"><?php echo $e($t('_ANALYTICS_SKILLS_UNAVAILABLE', 'The skills gap is not available yet. It needs the learner skills that come with the CV import, and this site does not have them yet.')); ?></div>
                <?php else: ?>
                    <?php
                    Util::get_js(Tangerine365\lib\Get::rel_path('base') . '/templates/modern/assets/vendor_components/chart.js-master/Chart.min.js', true, true);

                    $skills_all = $data['skills'];
                    $wantedSkills = array_filter($skills_all, function ($s) { return $s['wanted'] > 0; });
                    $noCourse = count(array_filter($wantedSkills, function ($s) { return $s['no_course']; }));
                    $top = array_slice(array_values($wantedSkills), 0, 10);

                    $tiles = [
                        ['label' => $t('_ANALYTICS_SKILL_LEARNERS', 'Learners with skills listed'), 'value' => $data['learners'], 'class' => '', 'icon' => 'users'],
                        ['label' => $t('_ANALYTICS_SKILLS_LISTED', 'Different skills'), 'value' => count($skills_all), 'class' => '', 'icon' => 'list'],
                        ['label' => $t('_ANALYTICS_SKILLS_WANTED', 'Skills learners want to develop'), 'value' => count($wantedSkills), 'class' => 'text-info', 'icon' => 'target'],
                        ['label' => $t('_ANALYTICS_SKILLS_NO_COURSE', 'Wanted skills with no course'), 'value' => $noCourse, 'class' => $noCourse > 0 ? 'text-danger' : 'text-success', 'icon' => 'book-x'],
                    ];
                    $charts = [
                        ['id' => 'an_skills', 'title' => $t('_ANALYTICS_TOP_WANTED', 'Most wanted skills and the courses that match them'), 'type' => 'horizontalBar', 'width' => 12,
                            'height' => max(220, 56 * count($top) + 60),
                            'labels' => array_column($top, 'skill'),
                            'datasets' => [
                                ['label' => $t('_ANALYTICS_WANTED', 'Learners who want to develop it'), 'data' => array_column($top, 'wanted'), 'color' => '#e8710a'],
                                ['label' => $t('_ANALYTICS_COURSES', 'Matching courses'), 'data' => array_column($top, 'courses'), 'color' => '#2563eb'],
                            ]],
                    ];

                    $route = 'alms/analytics/skills';
                    include __DIR__ . '/_filters.php';
                    include __DIR__ . '/_tiles.php';
                    include __DIR__ . '/_chart.php';
                    ?>

                    <?php if (count($skills_all) > count($skills)): ?>
                        <div class="alert alert-info"><?php echo $e($t('_COMPLIANCE_TRUNCATED', 'Showing the first [shown] of [total] rows. Use the Excel or CSV export for the full list.', ['[shown]' => count($skills), '[total]' => count($skills_all)])); ?></div>
                    <?php endif; ?>

                    <div class="table-responsive">
                        <table class="table table-striped table-hover align-middle">
                            <thead>
                                <tr>
                                    <th><?php echo $e($t('_ANALYTICS_SKILL', 'Skill')); ?></th>
                                    <th class="text-end"><?php echo $e($t('_ANALYTICS_WANTED', 'Learners who want to develop it')); ?></th>
                                    <th class="text-end"><?php echo $e($t('_ANALYTICS_HAVE', 'Learners who have it')); ?></th>
                                    <th><?php echo $e($t('_ANALYTICS_LEVELS', 'By level')); ?></th>
                                    <th class="text-end"><?php echo $e($t('_ANALYTICS_COURSES', 'Matching courses')); ?></th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (empty($skills)): ?>
                                    <tr><td colspan="5" class="text-center text-muted"><?php echo $e($t('_ANALYTICS_NO_SKILLS', 'No learner has listed a skill yet.')); ?></td></tr>
                                <?php endif; ?>
                                <?php foreach ($skills as $s): ?>
                                    <tr>
                                        <td><?php echo $e($s['skill']); ?></td>
                                        <td class="text-end"><?php echo (int) $s['wanted']; ?></td>
                                        <td class="text-end"><?php echo (int) $s['have']; ?></td>
                                        <td><?php echo $e(AnalyticsMath::levelsText($s['levels'])); ?></td>
                                        <td class="text-end">
                                            <?php if ($s['no_course']): ?>
                                                <span class="badge bg-<?php echo $s['wanted'] > 0 ? 'danger' : 'secondary'; ?>"><?php echo $e($t('_ANALYTICS_NO_COURSE', 'No course')); ?></span>
                                            <?php else: ?>
                                                <?php echo (int) $s['courses']; ?>
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>
