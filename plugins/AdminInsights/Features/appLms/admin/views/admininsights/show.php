<?php
defined('IN_FORMA') or exit('Direct access is forbidden');
$tr = static function (string $s, array $v = []): string {
    return \Plugin\KnowledgeAssistant\Core\Support\Text::t($s, $v, 'admininsights');
};
$trm = static function (string $s): string {
    return \Plugin\KnowledgeAssistant\Core\Support\Text::message($s, 'admininsights');   // a message the code made (English), translated when a translation exists
};
$ta = static function (string $s) use ($tr): string {
    return htmlspecialchars($tr($s), ENT_QUOTES, 'UTF-8');
};
$e = static function ($v): string {
    return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
};
$examples = array_slice(array_column($catalogue, 'example'), 0, 4);
$status = is_array($outcome) ? $outcome['status'] : '';
$hidden = static function (string $token, array $fields) use ($e): string {
    $html = '<input type="hidden" name="token" value="' . $e($token) . '">';
    foreach ($fields as $name => $value) {
        if ($value !== null && $value !== '') {
            $html .= '<input type="hidden" name="' . $e($name) . '" value="' . $e($value) . '">';
        }
    }

    return $html;
};
echo getContentHeader($tr('Admin Insights'), [
    ['label' => Lang::t('_COURSE', 'course'), 'url' => 'index.php?r=alms/course/show'],
    ['label' => $tr('Admin Insights'), 'url' => '#'],
], $tr('Find answers about your learners and courses.'));

// the report library: groups, icons, the short line of each report and the label of its number of days
$groups = [
    $tr('Compliance') => ['overdue', 'due_soon', 'not_started', 'expiring'],
    $tr('Engagement') => ['inactive', 'never_logged_in'],
    $tr('Activity') => ['completions', 'enrolments', 'completion_rate'],
];
$icons = ['overdue' => 'clock', 'due_soon' => 'calendar', 'not_started' => 'circle-play', 'expiring' => 'file-text', 'inactive' => 'user', 'never_logged_in' => 'user-x', 'completions' => 'circle-check', 'enrolments' => 'users', 'completion_rate' => 'chart-column'];
$lines = [
    'overdue' => $tr('Find learners who have not completed a course by its due date.'),
    'due_soon' => $tr('Find learners whose course is due soon and not yet completed.'),
    'not_started' => $tr('Find learners who were enrolled but have not started the course.'),
    'expiring' => $tr('Find learners whose completion is about to expire.'),
    'inactive' => $tr('Find learners who have not logged in for a while.'),
    'never_logged_in' => $tr('Find learners who have never logged in.'),
    'completions' => $tr('See how many learners completed each course in a period.'),
    'enrolments' => $tr('See how many learners were enrolled in each course in a period.'),
    'completion_rate' => $tr('See, for each course, the learners enrolled, the completions and the percentage.'),
];
$dayLabels = [
    'overdue' => [$tr('Overdue by at least'), $tr('days')], 'due_soon' => [$tr('Due within'), $tr('days')], 'not_started' => [$tr('Enrolled at least'), $tr('days ago')],
    'expiring' => [$tr('Expires within'), $tr('days')], 'inactive' => [$tr('No login for at least'), $tr('days')],
];
$dueNote = $tr('Due dates use the earliest of enrolment expiry, course end, or first access plus days to complete.');
$notes = ['overdue' => $dueNote, 'due_soon' => $dueNote];
$chips = ['due_soon' => $tr('Due in the next 14 days'), 'not_started' => $tr('Enrolled but not started'), 'expiring' => $tr('Training expiring soon')];
$result = $status === 'result' ? $outcome['result'] : null;
$selected = $result !== null ? (string)$result['report'] : ($status === 'choose' ? (string)$outcome['report'] : 'overdue');
if (!isset($catalogue[$selected])) {
    $selected = (string)array_key_first($catalogue);
}
$icon = static function (string $name, string $class = 'ai-icon') use ($e): string {
    return '<i data-lucide="' . $e($name) . '" class="' . $e($class) . '" aria-hidden="true"></i>';
};
?>
<link rel="stylesheet" href="<?= $e(\FormaLms\lib\Get::rel_path('base')) ?>/plugins/AdminInsights/assets/admininsights.css?v=<?= (int)@filemtime(__DIR__ . '/../../../../../assets/admininsights.css') ?>">
<div class="std_block ai-page">

    <section class="ai-ask-card" aria-labelledby="ai-ask-title">
        <h2 id="ai-ask-title"><?= $icon('sparkles', 'ai-icon ai-icon--lg') ?> <?= $tr('What would you like to know?') ?></h2>
        <?php if ($error !== '') { ?>
            <p class="ai-alert ai-alert--error" role="alert"><?= $e($trm($error)) ?></p>
        <?php } ?>
        <form method="post" action="index.php?r=alms/admininsights/ask" id="ai-ask">
            <?= $hidden($token, []) ?>
            <label for="ai-question" class="ai-label"><?= $tr('Your question') ?></label>
            <div class="ai-ask-row">
                <input type="text" name="question" id="ai-question" class="ai-input" maxlength="<?= (int)$maxQuestion ?>" value="<?= $e($question) ?>" placeholder="<?= $ta($examples[0] ?? '') ?>" <?= $aiReady ? '' : 'disabled' ?>>
                <button type="submit" class="forma-button ai-ask-button" <?= $aiReady ? '' : 'disabled' ?>><?= $tr('Ask insights') ?></button>
            </div>
        <?= \Plugin\KnowledgeAssistant\Core\Support\Signature::field() ?></form>
        <div class="ai-chips">
            <?php foreach ($chips as $chipReport => $chipText) { ?>
                <?php if (!isset($catalogue[$chipReport])) { continue; } ?>
                <form method="post" action="index.php?r=alms/admininsights/run" class="ai-inline">
                    <?= $hidden($token, ['report' => $chipReport]) ?>
                    <button type="submit" class="ai-chip"><?= $icon('search', 'ai-icon ai-icon--sm') ?> <?= $e($chipText) ?></button>
                <?= \Plugin\KnowledgeAssistant\Core\Support\Signature::field() ?></form>
            <?php } ?>
        </div>
        <?php if (!$aiReady) { ?>
            <p class="ai-alert ai-alert--warn"><?= $tr('The AI has not been configured yet, so questions cannot be asked. Ask an administrator to enter the key in the Knowledge Assistant settings. You can still use every report below.') ?></p>
        <?php } ?>
        <p class="ai-note"><?= $icon('info', 'ai-icon ai-icon--sm') ?> <?= $tr('AI selects a ready-made report. Results stay within your permissions and are not shared with AI. Nothing is changed.') ?></p>

        <?php if ($status === 'declined') { ?>
            <p class="ai-alert ai-alert--info" role="status"><?= $e($trm($outcome['message'])) ?></p>
        <?php } elseif ($status === 'choose') { ?>
            <div class="ai-alert ai-alert--info" role="status">
                <p><?= $tr('Which course did you mean by &ldquo;{text}&rdquo;?', ['{text}' => $e($outcome['course_text'])]) ?></p>
                <?php foreach ($outcome['matches'] as $match) { ?>
                    <form method="post" action="index.php?r=alms/admininsights/run" class="ai-inline">
                        <?= $hidden($token, ['report' => $outcome['report'], 'course' => $match['id'], 'days' => $outcome['days'], 'period' => $outcome['period']]) ?>
                        <button type="submit" class="forma-button forma-button--border thin"><?= $e($match['name']) ?></button>
                    <?= \Plugin\KnowledgeAssistant\Core\Support\Signature::field() ?></form>
                <?php } ?>
            </div>
        <?php } ?>
    </section>

    <section class="ai-library" aria-labelledby="ai-library-title">
        <div class="ai-library-head">
            <div>
                <h2 id="ai-library-title"><?= $tr('Report library') ?></h2>
                <p class="ai-sub"><?= $tr('Run any report directly, without AI.') ?></p>
            </div>
            <label class="ai-find"><span class="ai-sr"><?= $tr('Find a report') ?></span><?= $icon('search') ?>
                <input type="search" id="ai-find" placeholder="<?= $ta('Find a report') ?>" autocomplete="off">
            </label>
        </div>

        <div class="ai-library-body">
            <nav class="ai-list" aria-label="<?= $ta('Report library') ?>">
                <?php foreach ($groups as $groupTitle => $members) { ?>
                    <?php $members = array_values(array_filter($members, static function ($r) use ($catalogue) { return isset($catalogue[$r]); })); ?>
                    <?php if (!$members) { continue; } ?>
                    <div class="ai-group">
                        <p class="ai-group-title"><?= $e($groupTitle) ?></p>
                        <?php foreach ($members as $id) { ?>
                            <button type="button" class="ai-item<?= $id === $selected ? ' is-active' : '' ?>" data-report="<?= $e($id) ?>" data-name="<?= $e(mb_strtolower($tr($catalogue[$id]['title']))) ?>" aria-pressed="<?= $id === $selected ? 'true' : 'false' ?>"><?= $icon($icons[$id] ?? 'file-text') ?> <span><?= $e($tr($catalogue[$id]['title'])) ?></span></button>
                        <?php } ?>
                    </div>
                <?php } ?>
                <p class="ai-none" hidden><?= $tr('No report matches.') ?></p>
            </nav>

            <div class="ai-panel">
                <?php foreach ($catalogue as $id => $def) { ?>
                    <form method="post" action="index.php?r=alms/admininsights/run" class="ai-report<?= $id === $selected ? ' is-active' : '' ?>" data-report="<?= $e($id) ?>">
                        <?= $hidden($token, ['report' => $id]) ?>
                        <h3><?= $e($tr($def['title'])) ?></h3>
                        <p class="ai-sub"><?= $e($lines[$id] ?? $tr($def['about'])) ?></p>
                        <div class="ai-fields">
                            <?php if ($def['course']) { ?>
                                <label class="ai-field"><span class="ai-label"><?= $tr('Course') ?></span>
                                    <select name="course" class="ai-input">
                                        <option value="0"><?= $tr('All my courses') ?></option>
                                        <?php foreach ($courses as $course) { ?>
                                            <option value="<?= (int)$course['id'] ?>"><?= $e($course['name']) ?></option>
                                        <?php } ?>
                                    </select>
                                </label>
                            <?php } ?>
                            <?php if ($def['days'] !== false) { ?>
                                <label class="ai-field"><span class="ai-label"><?= $e($dayLabels[$id][0] ?? $tr($def['days'][0])) ?></span>
                                    <span class="ai-addon"><input type="number" name="days" class="ai-input" value="<?= (int)$def['days'][1] ?>" min="<?= (int)$def['days'][2] ?>" max="<?= (int)$def['days'][3] ?>"><span class="ai-addon-text"><?= $e($dayLabels[$id][1] ?? $tr('days')) ?></span></span>
                                </label>
                            <?php } ?>
                            <?php if ($def['period']) { ?>
                                <label class="ai-field"><span class="ai-label"><?= $tr('Period') ?></span>
                                    <select name="period" class="ai-input">
                                        <?php foreach ($periods as $key => $label) { ?>
                                            <option value="<?= $e($key) ?>"<?= $key === 'last_30_days' ? ' selected' : '' ?>><?= $e($tr(ucfirst($label))) ?></option>
                                        <?php } ?>
                                    </select>
                                </label>
                            <?php } ?>
                        </div>
                        <?php if (isset($notes[$id])) { ?><p class="ai-note"><?= $icon('info', 'ai-icon ai-icon--sm') ?> <?= $e($notes[$id]) ?></p><?php } ?>
                        <div class="ai-buttons">
                            <button type="submit" class="forma-button"><?= $tr('View report') ?></button>
                            <button type="reset" class="forma-button forma-button--border"><?= $tr('Reset filters') ?></button>
                        </div>
                    <?= \Plugin\KnowledgeAssistant\Core\Support\Signature::field() ?></form>
                <?php } ?>

                <div class="ai-output">
                    <?php if ($result !== null) { ?>
                        <div id="ai-result" class="ai-result" data-report="<?= $e($result['report']) ?>">
                            <h3><?= $e($tr($result['title'])) ?></h3>
                            <p><strong><?= $e($result['summary']) ?></strong></p>
                            <?php foreach ($result['notes'] as $note) { ?>
                                <p class="ai-alert ai-alert--warn"><?= $e($trm($note)) ?></p>
                            <?php } ?>
                            <?php if ($result['rows']) { ?>
                                <div class="ai-scroll">
                                    <table class="ai-table">
                                        <thead><tr><?php foreach ($result['columns'] as $column) { ?><th><?= $e($tr($column)) ?></th><?php } ?></tr></thead>
                                        <tbody>
                                            <?php foreach ($result['rows'] as $row) { ?>
                                                <tr><?php foreach ($row as $cell) { ?><td><?= $e($cell) ?></td><?php } ?></tr>
                                            <?php } ?>
                                        </tbody>
                                    </table>
                                </div>
                                <?php if ($result['truncated']) { ?>
                                    <p class="ai-note"><?= $tr('Showing the first {shown} of {total}. Download the report to get more of them.', ['{shown}' => (int)count($result['rows']), '{total}' => (int)$result['total']]) ?></p>
                                <?php } ?>
                                <form method="post" action="index.php?r=alms/admininsights/download">
                                    <?= $hidden($token, ['report' => $result['report'], 'course' => $outcome['params']['course'] ?: null, 'days' => $outcome['params']['days'], 'period' => $outcome['params']['period']]) ?>
                                    <button type="submit" class="forma-button forma-button--border"><?= $icon('download', 'ai-icon ai-icon--sm') ?> <?= $tr('Download as CSV') ?></button>
                                <?= \Plugin\KnowledgeAssistant\Core\Support\Signature::field() ?></form>
                            <?php } ?>
                            <p class="ai-note"><strong><?= $tr('How this was worked out:') ?></strong> <?= $e($result['how']) ?></p>
                        </div>
                    <?php } ?>
                    <div class="ai-empty"<?= $result !== null ? ' hidden' : '' ?>>
                        <span class="ai-empty-icon"><?= $icon('chart-column', 'ai-icon ai-icon--xl') ?></span>
                        <p class="ai-empty-title"><?= $tr('Your report will appear here') ?></p>
                        <p class="ai-sub"><?= $tr('Set your filters, then select View report.') ?></p>
                    </div>
                </div>
                <p class="ai-note ai-foot"><?= $icon('info', 'ai-icon ai-icon--sm') ?> <?= $tr('Only learners and courses you are allowed to see are included.') ?></p>
            </div>
        </div>
    </section>
</div>
<noscript><style>.ai-page .ai-report { display: block !important; }</style></noscript>
<script>
(function () {
    var page = document.querySelector('.ai-page');
    if (!page) { return; }
    var items = page.querySelectorAll('.ai-item'), forms = page.querySelectorAll('.ai-report'), result = page.querySelector('.ai-result'), empty = page.querySelector('.ai-empty');
    function show(id) {
        items.forEach(function (b) { var on = b.getAttribute('data-report') === id; b.classList.toggle('is-active', on); b.setAttribute('aria-pressed', on ? 'true' : 'false'); });
        forms.forEach(function (f) { f.classList.toggle('is-active', f.getAttribute('data-report') === id); });
        var same = result && result.getAttribute('data-report') === id;
        if (result) { result.hidden = !same; }
        if (empty) { empty.hidden = !!same; }
    }
    items.forEach(function (b) { b.addEventListener('click', function () { show(b.getAttribute('data-report')); }); });
    var find = document.getElementById('ai-find'), none = page.querySelector('.ai-none');
    if (find) {
        find.addEventListener('input', function () {
            var q = find.value.trim().toLowerCase(), any = false;
            items.forEach(function (b) { var hit = q === '' || b.getAttribute('data-name').indexOf(q) !== -1; b.hidden = !hit; any = any || hit; });
            page.querySelectorAll('.ai-group').forEach(function (g) { g.hidden = !g.querySelector('.ai-item:not([hidden])'); });
            if (none) { none.hidden = any; }
        });
    }
})();
</script>
