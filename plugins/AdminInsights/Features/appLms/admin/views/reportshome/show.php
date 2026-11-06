<?php
defined('IN_TANGERINE365') or exit('Direct access is forbidden');
$tr = static function (string $s, array $v = []): string {
    return \Plugin\KnowledgeAssistant\Core\Support\Text::t($s, $v, 'admininsights');
};
$e = static function ($v): string {
    return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
};
$icon = static function (string $name) use ($e): string {
    return '<i data-lucide="' . $e($name) . '" class="rh-icon" aria-hidden="true"></i>';
};
echo getContentHeader($tr('Reports'), [['label' => $tr('Reports'), 'url' => '#']], $tr('Build your own report, open a saved one, or run a ready-made report.'));

// the reports that are ready-made, in groups (the same groups as the Admin Insights screen)
$groups = [
    $tr('Compliance') => ['overdue', 'due_soon', 'not_started', 'expiring', 'long_in_progress'],
    $tr('Learners') => ['learner_progress', 'group_progress', 'new_learners'],
    $tr('Engagement') => ['active_learners', 'inactive', 'never_logged_in'],
    $tr('Activity') => ['completions', 'enrolments', 'completion_rate'],
    $tr('Courses and tests') => ['unused_courses', 'test_results', 'question_difficulty'],
    $tr('Certificates') => ['certificates_issued', 'no_certificate'],
];
$icons = ['overdue' => 'clock', 'due_soon' => 'calendar', 'not_started' => 'circle-play', 'expiring' => 'file-text', 'inactive' => 'user', 'never_logged_in' => 'user-x', 'completions' => 'circle-check', 'enrolments' => 'users', 'completion_rate' => 'chart-column',
    'learner_progress' => 'trending-up', 'long_in_progress' => 'hourglass', 'new_learners' => 'user-plus', 'active_learners' => 'activity', 'unused_courses' => 'book-open',
    'test_results' => 'clipboard-check', 'question_difficulty' => 'circle-help', 'certificates_issued' => 'award', 'no_certificate' => 'file-x', 'group_progress' => 'users-round'];
$lines = [
    'overdue' => $tr('Find learners who have not completed a course by its due date.'),
    'due_soon' => $tr('Find learners whose course is due soon and not yet completed.'),
    'not_started' => $tr('Find learners who were enrolled but have not started the course.'),
    'expiring' => $tr('Find courses that are about to expire.'),
    'inactive' => $tr('Find learners who have not logged in for a while.'),
    'never_logged_in' => $tr('Find learners who have never logged in.'),
    'completions' => $tr('See how many learners completed each course in a period.'),
    'enrolments' => $tr('See how many learners were enrolled in each course in a period.'),
    'completion_rate' => $tr('See, for each course, the learners enrolled, the completions and the percentage.'),
    'learner_progress' => $tr('See how far along each learner is, the least progress first.'),
    'long_in_progress' => $tr('Find learners who started a course a while ago and have not finished it.'),
    'new_learners' => $tr('See who registered in a period.'),
    'active_learners' => $tr('See who logged in during a period.'),
    'unused_courses' => $tr('Find open courses that have no learners.'),
    'test_results' => $tr('See, for each test, the attempts, the average score and how many reached the pass mark.'),
    'question_difficulty' => $tr('Find the test questions that most learners get wrong.'),
    'certificates_issued' => $tr('See how many certificates were issued for each course in a period.'),
    'no_certificate' => $tr('Find learners who completed a course but have not generated the certificate.'),
    'group_progress' => $tr('See, for each group, the enrolments, the completions and the percentage.'),
];
$builder = 'index.php?modname=report&amp;op=';
?>
<link rel="stylesheet" href="<?= $e(\Tangerine365\lib\Get::rel_path('base')) ?>/plugins/AdminInsights/assets/reportshome.css?v=<?= (int)@filemtime(__DIR__ . '/../../../../../assets/reportshome.css') ?>">
<div class="std_block rh-page">
    <section class="rh-section">
        <div class="rh-head"><h2><?= $tr('Build your own report') ?></h2><p><?= $tr('Choose the rows and the columns you need. You can save it, run it again, schedule it by e-mail and download it.') ?></p></div>
        <div class="rh-grid rh-grid--three">
            <?php if ($canCreate) { ?>
                <a class="rh-card rh-card--main" href="<?= $builder ?>report_category"><?= $icon('file-plus') ?><span><strong><?= $tr('Create a report') ?></strong><small><?= $tr('Learners, courses or groups of courses, with the columns you tick.') ?></small></span></a>
            <?php } ?>
            <a class="rh-card" href="<?= $builder ?>reportlist"><?= $icon('folder-open') ?><span><strong><?= $tr('Saved reports') ?></strong><small><?= $tr('Open, run, change, schedule or delete a report you made.') ?></small></span></a>
            <div class="rh-card rh-card--info"><?= $icon('info') ?><span><strong><?= $tr('Three kinds of report') ?></strong><small><?= $tr('Learner reports (one row per learner), course reports (one row per course) and aggregate reports (courses and learning paths together).') ?></small></span></div>
        </div>
    </section>

    <section class="rh-section">
        <div class="rh-head"><h2><?= $tr('Ready-made reports') ?></h2><p><?= $tr('Open one to see the result at once, or ask a question in plain words in Admin Insights. Only the learners and courses you are allowed to see are included.') ?></p></div>
        <?php if (!$insights) { ?>
            <p class="rh-empty"><?= $icon('info') ?> <?= $tr('The ready-made reports need Admin Insights, which is not available for you at the moment.') ?></p>
        <?php } else { ?>
            <div class="rh-find"><?= $icon('search') ?><input type="search" id="rh-find" placeholder="<?= $e($tr('Search the ready-made reports')) ?>" aria-label="<?= $e($tr('Search the ready-made reports')) ?>"></div>
            <?php foreach ($groups as $label => $ids) { ?>
                <div class="rh-group" data-rh-group>
                    <h3><?= $e($label) ?></h3>
                    <div class="rh-grid">
                        <?php foreach ($ids as $id) { if (!isset($catalogue[$id])) { continue; } ?>
                            <a class="rh-card" data-rh-item data-text="<?= $e(mb_strtolower($tr($catalogue[$id]['title']) . ' ' . ($lines[$id] ?? ''))) ?>" href="index.php?r=alms/admininsights/show&amp;report=<?= $e($id) ?>">
                                <?= $icon($icons[$id] ?? 'chart-column') ?><span><strong><?= $e($tr($catalogue[$id]['title'])) ?></strong><small><?= $e($lines[$id] ?? $tr($catalogue[$id]['about'])) ?></small></span>
                            </a>
                        <?php } ?>
                    </div>
                </div>
            <?php } ?>
            <p class="rh-empty" id="rh-none" hidden><?= $tr('No report matches your search.') ?></p>
            <p class="rh-ask"><a class="forma-button" href="index.php?r=alms/admininsights/show"><?= $tr('Ask a question in Admin Insights') ?></a></p>
        <?php } ?>
    </section>
</div>
<script>
(function () {
    var box = document.getElementById('rh-find');
    if (!box) { return; }
    var items = [].slice.call(document.querySelectorAll('[data-rh-item]'));
    var groups = [].slice.call(document.querySelectorAll('[data-rh-group]'));
    var none = document.getElementById('rh-none');
    box.addEventListener('input', function () {
        var q = box.value.trim().toLowerCase(), shown = 0;
        items.forEach(function (a) { var ok = q === '' || a.getAttribute('data-text').indexOf(q) !== -1; a.hidden = !ok; if (ok) { shown++; } });
        groups.forEach(function (g) { g.hidden = !g.querySelector('[data-rh-item]:not([hidden])'); });
        none.hidden = shown !== 0;
    });
    if (window.lucide) { lucide.createIcons(); }
})();
</script>
