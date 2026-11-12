<?php
/*
 * 1Gov Curricula list (loaded into #div_course by coursepath/all): one card per learning path with its
 * progress summary, current activity and the courses as an ordered path. Same data and rules as the
 * legacy markup in coursepath.php (see OneGovLearner::coursepathSteps).
 */
defined('IN_TANGERINE365') or exit('Direct access is forbidden.');

require_once _lms_ . '/lib/lib.onegov_learner.php';

$ogIdUser = (int) \Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt();
$ogE = static fn ($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
$ogStates = [
    'completed' => ['Completed', 'success', 'circle-check-big'],
    'in_progress' => ['In progress', 'info', 'loader'],
    'not_started' => ['Not started', 'warning', 'circle'],
    'locked' => ['Locked', 'muted', 'lock'],
    'not_enrolled' => ['Not enrolled', 'muted', 'circle-dashed'],
];
$ogActions = ['completed' => 'Review', 'in_progress' => 'Continue', 'not_started' => 'Start'];
$ogReasons = [
    'waiting' => 'Your enrolment is awaiting approval',
    'time_elapsed' => 'Your access time for this course has ended',
    'subscription_not_started' => 'Your enrolment has not started yet',
    'subscription_expired' => 'Your enrolment has expired',
    'prerequisites' => 'Complete the course prerequisites first',
];
?>
<p class="og-cpaths__count" role="status"><?= count($user_coursepath) ?> <?= count($user_coursepath) === 1 ? 'curriculum' : 'curricula' ?></p>
<div class="og-cpaths" data-og-paged data-og-per-page="5"><?php /* pager: OneGovTheme.initLists (1gov-theme.js), shown only past 5 curricula */ ?>
<?php
$ogFirst = true;
foreach ($user_coursepath as $idPath => $path) {
    $path_steps = OneGovLearner::coursepathSteps($ogIdUser, (int) $idPath, $coursepath_courses[$idPath] ?? []);
    $steps = $path_steps['steps'];
    $current = $path_steps['current'] !== null ? $steps[$path_steps['current']] : null;
    // totals and percentage as computed by CoursepathLms::getCoursepath
    $total = (int) ($path['coursepath_courses'] ?? count($steps));
    $done = (int) ($path['course_completed'] ?? 0);
    $percent = (int) ($path['percentage'] ?? 0); // unset when the path has no courses
    $pathState = $percent >= 100 ? 'completed' : ($percent > 0 ? 'in_progress' : 'not_started');
    $descr = trim(html_entity_decode(strip_tags((string) $path['path_descr']), ENT_QUOTES, 'UTF-8'));
    $listId = 'og-cpath-' . (int) $idPath;
    ?>
    <article class="og-cpath" data-og-page-item aria-labelledby="<?= $listId ?>-name">
        <header class="og-cpath__head">
            <span class="og-cpath__icon" aria-hidden="true"><i data-lucide="route"></i></span>
            <div class="og-cpath__titles">
                <h2 class="og-cpath__name" id="<?= $listId ?>-name"><?= $ogE(html_entity_decode((string) $path['path_name'], ENT_QUOTES, 'UTF-8')) ?></h2>
                <?php if ($descr !== '') { ?><p class="og-cpath__desc" title="<?= $ogE($descr) ?>"><?= $ogE($descr) ?></p><?php } ?>
            </div>
            <span class="og-badge og-badge--<?= $ogStates[$pathState][1] ?>"><i data-lucide="<?= $ogStates[$pathState][2] ?>" aria-hidden="true"></i><?= $ogStates[$pathState][0] ?></span>
        </header>

        <div class="og-cpath__summary">
            <div class="og-cpath__progress">
                <div class="og-cpath__progress-top">
                    <strong><?= $percent ?>%</strong>
                    <span><?= $done ?> of <?= $total ?> courses completed</span>
                </div>
                <span class="og-cpath__bar" role="progressbar" aria-label="Curriculum progress" aria-valuemin="0" aria-valuemax="100" aria-valuenow="<?= $percent ?>"><span style="width: <?= $percent ?>%"></span></span>
                <dl class="og-cpath__stats">
                    <div><dt>Courses</dt><dd><?= $total ?></dd></div>
                    <div><dt>Completed</dt><dd><?= $done ?></dd></div>
                    <div><dt>Remaining</dt><dd><?= max(0, $total - $done) ?></dd></div>
                </dl>
            </div>
            <div class="og-cpath__now">
                <?php if ($current) { ?>
                    <span class="og-cpath__now-label"><i data-lucide="play-circle" aria-hidden="true"></i> Current activity</span>
                    <p class="og-cpath__now-name" title="<?= $ogE($current['name']) ?>"><?= $ogE($current['name']) ?></p>
                    <?php if ($current['can']) { ?>
                        <a class="btn btn-primary og-cpath__now-btn" href="<?= $ogE($current['url']) ?>"><?= $ogActions[$current['state']] ?> <i data-lucide="arrow-right" aria-hidden="true"></i></a>
                    <?php } else { ?>
                        <span class="og-cpath__now-note"><?= $ogE($ogReasons[$current['reason']] ?? 'This course is not available to open right now') ?></span>
                    <?php } ?>
                <?php } elseif (!$steps) { ?>
                    <span class="og-cpath__now-label"><i data-lucide="info" aria-hidden="true"></i> No courses yet</span>
                    <p class="og-cpath__now-name">Courses added to this curriculum will appear here.</p>
                <?php } elseif ($percent >= 100) { ?>
                    <span class="og-cpath__now-label"><i data-lucide="award" aria-hidden="true"></i> All done</span>
                    <p class="og-cpath__now-name">You have completed every course in this curriculum.</p>
                <?php } else { ?>
                    <span class="og-cpath__now-label"><i data-lucide="lock" aria-hidden="true"></i> Nothing to open yet</span>
                    <p class="og-cpath__now-name">The remaining courses are locked or you are not enrolled on them.</p>
                <?php } ?>
            </div>
        </div>

        <?php if ($steps) { ?>
        <details class="og-cpath__courses"<?= $ogFirst ? ' open' : '' ?>>
            <summary>
                <span>Learning path <span class="og-cpath__count"><?= count($steps) ?></span></span>
                <i data-lucide="chevron-down" aria-hidden="true"></i>
            </summary>
            <ol class="og-cpath__steps">
                <?php foreach ($steps as $n => $step) {
                    [$label, $tone, $icon] = $ogStates[$step['state']];
                    $isCurrent = $current && $current['id'] === $step['id'];
                    ?>
                    <li class="og-step og-step--<?= $step['state'] ?><?= $isCurrent ? ' is-current' : '' ?>"<?= $isCurrent ? ' aria-current="step"' : '' ?>>
                        <span class="og-step__marker" aria-hidden="true">
                            <?php if ($step['state'] === 'completed') { ?><i data-lucide="check"></i><?php } elseif ($step['state'] === 'locked') { ?><i data-lucide="lock"></i><?php } else { echo $n + 1; } ?>
                        </span>
                        <div class="og-step__body">
                            <p class="og-step__title">
                                <span class="screenreader">Step <?= $n + 1 ?>: </span>
                                <?php if ($step['can']) { ?><a href="<?= $ogE($step['url']) ?>"><?= $ogE($step['name']) ?></a><?php } else { echo $ogE($step['name']); } ?>
                            </p>
                            <p class="og-step__meta">
                                <span class="og-badge og-badge--<?= $tone ?>"><i data-lucide="<?= $icon ?>" aria-hidden="true"></i><?= $label ?></span>
                                <?php if ($isCurrent) { ?><span class="og-badge og-badge--success og-step__now">Current</span><?php } ?>
                                <span class="og-step__type"><i data-lucide="<?= $step['type'] === 'classroom' ? 'presentation' : 'monitor-play' ?>" aria-hidden="true"></i><?= $step['type'] === 'classroom' ? Lang::t('_CLASSROOM_COURSE', 'cart') : Lang::t('_COURSE_TYPE_ELEARNING', 'course') ?></span>
                                <?php if ($step['begin'] || $step['end']) { ?>
                                    <span class="og-step__dates"><i data-lucide="calendar" aria-hidden="true"></i><?= $ogE($step['begin'] ?: '…') ?> → <?= $ogE($step['end'] ?: '…') ?></span>
                                <?php } ?>
                            </p>
                            <?php if ($step['requires']) { ?>
                                <p class="og-step__requires<?= $step['pending'] ? ' is-pending' : '' ?>">
                                    <i data-lucide="<?= $step['pending'] ? 'lock' : 'link' ?>" aria-hidden="true"></i>
                                    Requires <?= $ogE(implode(', ', $step['requires'])) ?>
                                </p>
                            <?php } ?>
                        </div>
                        <div class="og-step__action">
                            <?php if ($step['can'] && isset($ogActions[$step['state']])) { ?>
                                <a class="btn <?= $step['state'] === 'completed' ? 'btn-default og-btn-outline' : 'btn-primary' ?> btn-sm" href="<?= $ogE($step['url']) ?>"><?= $ogActions[$step['state']] ?><span class="screenreader"> <?= $ogE($step['name']) ?></span></a>
                            <?php } elseif ($step['state'] === 'locked') { ?>
                                <span class="og-step__note">Complete <?= $step['pending'] ?> prerequisite<?= $step['pending'] === 1 ? '' : 's' ?></span>
                            <?php } elseif ($step['state'] === 'not_enrolled') { ?>
                                <span class="og-step__note">Not on your course list</span>
                            <?php } elseif (!$step['can']) { ?>
                                <span class="og-step__note"><?= $ogE($ogReasons[$step['reason']] ?? 'Not available') ?></span>
                            <?php } ?>
                        </div>
                    </li>
                <?php } ?>
            </ol>
        </details>
        <?php } ?>
    </article>
    <?php
    $ogFirst = false;
}
?>
</div>
