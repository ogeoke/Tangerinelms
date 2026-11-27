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
$s = $data['summary'];

Util::get_js(Tangerine365\lib\Get::rel_path('base') . '/templates/modern/assets/vendor_components/chart.js-master/Chart.min.js', true, true);

$tiles = [
    ['label' => $t('_ANALYTICS_ACTIVE_LEARNERS', 'Active learners'), 'value' => $s['active'], 'class' => 'text-success', 'icon' => 'user-check'],
    ['label' => $t('_ANALYTICS_INACTIVE', 'Inactive [days]+ days', ['[days]' => $inactive_days]), 'value' => $s['inactive'], 'class' => 'text-warning', 'icon' => 'user-x'],
    ['label' => $t('_ANALYTICS_NEVER', 'Never logged in'), 'value' => $s['never'], 'class' => 'text-danger', 'icon' => 'user-minus'],
    ['label' => $t('_ANALYTICS_AVG_HOURS', 'Average learning hours per active learner'), 'value' => $s['avg_hours'], 'class' => '', 'icon' => 'clock'],
];

$weekLabels = array_map(function ($d) { return date('d M', strtotime($d)); }, array_keys($data['weeks']));
$dayNames = [$t('_ANALYTICS_MON', 'Mon'), $t('_ANALYTICS_TUE', 'Tue'), $t('_ANALYTICS_WED', 'Wed'), $t('_ANALYTICS_THU', 'Thu'),
    $t('_ANALYTICS_FRI', 'Fri'), $t('_ANALYTICS_SAT', 'Sat'), $t('_ANALYTICS_SUN', 'Sun')];
$sessionsLabel = $t('_ANALYTICS_SESSIONS', 'Sessions');
$charts = [
    ['id' => 'an_logins', 'title' => $t('_ANALYTICS_LOGIN_RECENCY', 'Last login'), 'type' => 'bar',
        'labels' => [$t('_ANALYTICS_D7', '7 days or less'), $t('_ANALYTICS_D30', '8-30 days'), $t('_ANALYTICS_D90', '31-90 days'), $t('_ANALYTICS_OLDER', 'Over 90 days'), $t('_ANALYTICS_NEVER', 'Never logged in')],
        'datasets' => [['label' => $t('_ANALYTICS_LEARNERS', 'Learners'), 'data' => array_values($data['logins']), 'color' => ['#16a34a', '#84cc16', '#f59e0b', '#ef4444', '#6b7280']]]],
    ['id' => 'an_weeks', 'title' => $t('_ANALYTICS_SESSIONS_WEEK', 'Learning sessions per week'), 'type' => 'line',
        'labels' => $weekLabels, 'datasets' => [['label' => $sessionsLabel, 'data' => array_values($data['weeks']), 'color' => '#e8710a']]],
    ['id' => 'an_weekdays', 'title' => $t('_ANALYTICS_BY_WEEKDAY', 'Activity by day of the week'), 'type' => 'bar',
        'labels' => $dayNames, 'datasets' => [['label' => $sessionsLabel, 'data' => $data['weekdays'], 'color' => '#2563eb']]],
    ['id' => 'an_hours', 'title' => $t('_ANALYTICS_BY_HOUR', 'Activity by hour of the day'), 'type' => 'bar',
        'labels' => array_map(function ($h) { return sprintf('%02d', $h); }, range(0, 23)),
        'datasets' => [['label' => $sessionsLabel, 'data' => $data['hours'], 'color' => '#2563eb']]],
];
?>
<div class="content-header"></div>
<div class="row">
    <div class="col-12">
        <div class="box">
            <div class="box-header">
                <?php
                $title = $t('_ANALYTICS_ENGAGEMENT', 'Learner engagement');
                $subtitle = $t('_ANALYTICS_ENGAGEMENT_SUBTITLE', 'Who logs in and learns, from [from] to [to]. Last login is as of today; sessions, learning time and the busy days and hours are for the period. Times are the server time.',
                    ['[from]' => $data['from'], '[to]' => $data['to']]);
                $what = 'engagement';
                include __DIR__ . '/_header.php';
                ?>
            </div>

            <div class="box-body">
                <?php
                $route = 'alms/analytics/engagement';
                include __DIR__ . '/_filters.php';
                include __DIR__ . '/_tiles.php';
                include __DIR__ . '/_chart.php';
                ?>

                <h5 class="fw-bold"><?php echo $e($t('_ANALYTICS_IDLE_TITLE', 'Overdue learners who have gone quiet')); ?></h5>
                <p class="text-muted"><?php echo $e($t('_ANALYTICS_IDLE_TEXT', 'Learners with an overdue course and no login or learning session for more than [days] days, or never. Longest overdue first. The export has the full list.', ['[days]' => $inactive_days])); ?></p>

                <?php if ($idle_total > count($idle)): ?>
                    <div class="alert alert-info"><?php echo $e($t('_COMPLIANCE_TRUNCATED', 'Showing the first [shown] of [total] rows. Use the Excel or CSV export for the full list.', ['[shown]' => count($idle), '[total]' => $idle_total])); ?></div>
                <?php endif; ?>

                <div class="table-responsive">
                    <table class="table table-striped table-hover align-middle">
                        <thead>
                            <tr>
                                <th><?php echo $e(Lang::t('_NAME', 'standard')); ?></th>
                                <th class="text-end"><?php echo $e($t('_ANALYTICS_OVERDUE_COURSES', 'Overdue courses')); ?></th>
                                <th class="text-end"><?php echo $e($t('_COMPLIANCE_DAYS_OVERDUE', 'Days overdue')); ?></th>
                                <th><?php echo $e($t('_ANALYTICS_LAST_ACTIVITY', 'Last activity')); ?></th>
                                <th class="text-end"><?php echo $e($t('_ANALYTICS_DAYS_IDLE', 'Days without activity')); ?></th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($idle)): ?>
                                <tr><td colspan="5" class="text-center text-muted"><?php echo $e($t('_ANALYTICS_IDLE_NONE', 'No overdue learner has gone quiet.')); ?></td></tr>
                            <?php endif; ?>
                            <?php foreach ($idle as $row): ?>
                                <tr>
                                    <td><?php echo $e($row['name'] !== '' ? $row['name'] : $row['userid']); ?><br /><small class="text-muted"><?php echo $e($row['userid']); ?></small></td>
                                    <td class="text-end"><?php echo (int) $row['courses']; ?></td>
                                    <td class="text-end"><?php echo (int) $row['max_days_overdue']; ?></td>
                                    <td><?php echo $e($row['last_activity'] ?? '-'); ?></td>
                                    <td class="text-end"><?php echo $row['idle_days'] === null ? $e($t('_ANALYTICS_NEVER_ACTIVE', 'Never')) : (int) $row['idle_days']; ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>
