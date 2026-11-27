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
$dash = function ($v, $suffix = '') use ($e) { return $v === null ? '-' : $e($v . $suffix); };
$f = $data['funnel'];

Util::get_js(Tangerine365\lib\Get::rel_path('base') . '/templates/modern/assets/vendor_components/chart.js-master/Chart.min.js', true, true);

$tiles = [
    ['label' => $t('_ANALYTICS_ENROLLED', 'Enrolled'), 'value' => $f['enrolled'], 'class' => '', 'icon' => 'users'],
    ['label' => $t('_ANALYTICS_START_RATE', 'Start rate (%)'), 'value' => $f['start_rate'] . '%', 'class' => 'text-info', 'icon' => 'play'],
    ['label' => $t('_COMPLIANCE_COMPLETION_RATE', 'Completion rate (%)'), 'value' => $f['completion_rate'] . '%', 'class' => 'text-success', 'icon' => 'circle-check'],
    ['label' => $t('_ANALYTICS_CERTIFICATES', 'Certificates'), 'value' => array_sum(array_column($data['courses'], 'certificates')), 'class' => '', 'icon' => 'award'],
];

$charts = [
    ['id' => 'an_funnel', 'title' => $t('_ANALYTICS_FUNNEL', 'Enrolled, started, completed'), 'type' => 'horizontalBar', 'height' => 200,
        'labels' => [$t('_ANALYTICS_ENROLLED', 'Enrolled'), $t('_ANALYTICS_STARTED', 'Started'), $t('_COMPLIANCE_COMPLETED', 'Completed')],
        'datasets' => [['label' => $t('_ANALYTICS_LEARNERS', 'Learners'), 'data' => [$f['enrolled'], $f['started'], $f['completed']], 'color' => ['#6b7280', '#2563eb', '#16a34a']]]],
    ['id' => 'an_lowest', 'title' => $t('_ANALYTICS_LOWEST', 'Lowest completion rates (%)'), 'type' => 'horizontalBar', 'height' => max(200, 34 * count($lowest) + 60), 'max' => 100,
        'labels' => array_column($lowest, 'name'),
        'datasets' => [['label' => $t('_COMPLIANCE_COMPLETION_RATE', 'Completion rate (%)'), 'data' => array_column($lowest, 'completion_rate'), 'color' => '#ef4444']]],
];
?>
<div class="content-header"></div>
<div class="row">
    <div class="col-12">
        <div class="box">
            <div class="box-header">
                <?php
                $title = $t('_ANALYTICS_EFFECTIVENESS', 'Course effectiveness');
                $subtitle = $t('_ANALYTICS_EFFECTIVENESS_SUBTITLE', 'Learners enrolled from [from] to [to], and what became of them. Courses with a low completion rate come first; a course with fewer than [min] enrolments goes last because its rate says little. Test results cover all learners in the filter, whenever they were enrolled.',
                    ['[from]' => $data['from'], '[to]' => $data['to'], '[min]' => $min_enrolled]);
                $what = 'effectiveness';
                include __DIR__ . '/_header.php';
                ?>
            </div>

            <div class="box-body">
                <?php
                $route = 'alms/analytics/effectiveness';
                include __DIR__ . '/_filters.php';
                include __DIR__ . '/_tiles.php';
                include __DIR__ . '/_chart.php';
                ?>

                <?php if ($courses_total > count($courses)): ?>
                    <div class="alert alert-info"><?php echo $e($t('_COMPLIANCE_TRUNCATED', 'Showing the first [shown] of [total] rows. Use the Excel or CSV export for the full list.', ['[shown]' => count($courses), '[total]' => $courses_total])); ?></div>
                <?php endif; ?>

                <div class="table-responsive">
                    <table class="table table-striped table-hover align-middle">
                        <thead>
                            <tr>
                                <th><?php echo $e(Lang::t('_COURSE', 'standard')); ?></th>
                                <th class="text-end"><?php echo $e($t('_ANALYTICS_ENROLLED', 'Enrolled')); ?></th>
                                <th class="text-end"><?php echo $e($t('_ANALYTICS_STARTED', 'Started')); ?></th>
                                <th class="text-end"><?php echo $e($t('_COMPLIANCE_COMPLETED', 'Completed')); ?></th>
                                <th class="text-end"><?php echo $e($t('_ANALYTICS_START_RATE', 'Start rate (%)')); ?></th>
                                <th class="text-end"><?php echo $e($t('_COMPLIANCE_COMPLETION_RATE', 'Completion rate (%)')); ?></th>
                                <th class="text-end"><?php echo $e($t('_ANALYTICS_AVG_DAYS', 'Average days to complete')); ?></th>
                                <th class="text-end"><?php echo $e($t('_COMPLIANCE_AVG_SCORE', 'Average score')); ?></th>
                                <th class="text-end"><?php echo $e($t('_ANALYTICS_TEST_PASS_RATE', 'Test pass rate (%)')); ?></th>
                                <th class="text-end"><?php echo $e($t('_ANALYTICS_ATTEMPTS', 'Test attempts')); ?></th>
                                <th class="text-end"><?php echo $e($t('_ANALYTICS_CERTIFICATES', 'Certificates')); ?></th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($courses)): ?>
                                <tr><td colspan="11" class="text-center text-muted"><?php echo $e($t('_ANALYTICS_NO_ENROLMENTS', 'No enrolment was made in this period for these filters.')); ?></td></tr>
                            <?php endif; ?>
                            <?php foreach ($courses as $c): ?>
                                <?php $low = $c['enrolled'] >= $min_enrolled && $c['completion_rate'] < 50; ?>
                                <tr>
                                    <td><?php echo $e($c['name']); ?></td>
                                    <td class="text-end"><?php echo (int) $c['enrolled']; ?></td>
                                    <td class="text-end"><?php echo (int) $c['started']; ?></td>
                                    <td class="text-end"><?php echo (int) $c['completed']; ?></td>
                                    <td class="text-end"><?php echo $e($c['start_rate']); ?></td>
                                    <td class="text-end"><span class="badge bg-<?php echo $low ? 'danger' : 'success'; ?>"><?php echo $e($c['completion_rate']); ?></span></td>
                                    <td class="text-end"><?php echo $dash($c['avg_days']); ?></td>
                                    <td class="text-end"><?php echo $dash($c['avg_score']); ?></td>
                                    <td class="text-end"><?php echo $dash($c['test_pass_rate']); ?></td>
                                    <td class="text-end"><?php echo $c['attempts'] > 0 ? (int) $c['attempts'] . ($c['attempts_per_learner'] !== null ? ' (' . $e($c['attempts_per_learner']) . ' ' . $e($t('_ANALYTICS_PER_LEARNER', 'per learner')) . ')' : '') : '-'; ?></td>
                                    <td class="text-end"><?php echo (int) $c['certificates']; ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>
