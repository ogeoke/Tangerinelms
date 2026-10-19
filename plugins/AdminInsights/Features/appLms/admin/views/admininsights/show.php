<?php
defined('IN_FORMA') or exit('Direct access is forbidden');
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
echo getContentHeader('Admin Insights', [
    ['label' => Lang::t('_COURSE', 'course'), 'url' => 'index.php?r=alms/course/show'],
    ['label' => 'Admin Insights', 'url' => '#'],
], 'Ask about your learners and courses in plain words.');
?>
<link rel="stylesheet" href="<?= $e(\FormaLms\lib\Get::rel_path('base')) ?>/plugins/AdminInsights/assets/admininsights.css?v=<?= (int)@filemtime(__DIR__ . '/../../../../../assets/admininsights.css') ?>">
<div class="std_block ai-page">
    <p>Ask a question about your own learners and courses in plain words. The AI only picks which ready-made report answers it. The report is then run for the learners, courses and tenant <strong>you are allowed to see</strong>, and the AI never sees the results. Nothing is changed.</p>

    <?php if ($error !== '') { ?>
        <p class="alert alert-danger" role="alert"><?= $e($error) ?></p>
    <?php } ?>

    <form method="post" action="index.php?r=alms/admininsights/ask" id="ai-ask">
        <?= $hidden($token, []) ?>
        <p>
            <label for="ai-question"><strong>Your question</strong></label>
            <input type="text" name="question" id="ai-question" class="form-control" maxlength="<?= (int)$maxQuestion ?>" value="<?= $e($question) ?>" placeholder="<?= $e($examples[0] ?? '') ?>" <?= $aiReady ? '' : 'disabled' ?>>
        </p>
        <p class="ai-controls">
            <button type="submit" class="forma-button" <?= $aiReady ? '' : 'disabled' ?>>Ask</button>
            <small>For example: <?= implode(' &middot; ', array_map($e, $examples)) ?></small>
        </p>
        <?php if (!$aiReady) { ?>
            <p class="alert alert-warning">The AI has not been configured yet, so questions cannot be asked. Ask an administrator to enter the key in the Knowledge Assistant settings. You can still use every report below.</p>
        <?php } ?>
    <?= \Plugin\KnowledgeAssistant\Core\Support\Signature::field() ?></form>

    <?php if ($status === 'declined') { ?>
        <p class="alert alert-info" role="status"><?= $e($outcome['message']) ?></p>
    <?php } elseif ($status === 'choose') { ?>
        <div class="alert alert-info" role="status">
            <p>Which course did you mean by &ldquo;<?= $e($outcome['course_text']) ?>&rdquo;?</p>
            <?php foreach ($outcome['matches'] as $match) { ?>
                <form method="post" action="index.php?r=alms/admininsights/run" class="ai-inline">
                    <?= $hidden($token, ['report' => $outcome['report'], 'course' => $match['id'], 'days' => $outcome['days'], 'period' => $outcome['period']]) ?>
                    <button type="submit" class="forma-button forma-button--border thin"><?= $e($match['name']) ?></button>
                <?= \Plugin\KnowledgeAssistant\Core\Support\Signature::field() ?></form>
            <?php } ?>
        </div>
    <?php } elseif ($status === 'result') { ?>
        <?php $result = $outcome['result']; ?>
        <div id="ai-result" class="ai-result">
            <h3><?= $e($result['title']) ?></h3>
            <p><strong><?= $e($result['summary']) ?></strong></p>
            <?php foreach ($result['notes'] as $note) { ?>
                <p class="alert alert-warning"><?= $e($note) ?></p>
            <?php } ?>
            <?php if ($result['rows']) { ?>
                <div class="ai-scroll">
                    <table class="table table-striped table-condensed">
                        <thead><tr><?php foreach ($result['columns'] as $column) { ?><th><?= $e($column) ?></th><?php } ?></tr></thead>
                        <tbody>
                            <?php foreach ($result['rows'] as $row) { ?>
                                <tr><?php foreach ($row as $cell) { ?><td><?= $e($cell) ?></td><?php } ?></tr>
                            <?php } ?>
                        </tbody>
                    </table>
                </div>
                <?php if ($result['truncated']) { ?>
                    <p><small>Showing the first <?= (int)count($result['rows']) ?> of <?= (int)$result['total'] ?>. Download the report to get more of them.</small></p>
                <?php } ?>
                <form method="post" action="index.php?r=alms/admininsights/download">
                    <?= $hidden($token, ['report' => $result['report'], 'course' => $outcome['params']['course'] ?: null, 'days' => $outcome['params']['days'], 'period' => $outcome['params']['period']]) ?>
                    <button type="submit" class="forma-button forma-button--border">Download as CSV</button>
                <?= \Plugin\KnowledgeAssistant\Core\Support\Signature::field() ?></form>
            <?php } ?>
            <p style="margin-top:12px"><small><strong>How this was worked out:</strong> <?= $e($result['how']) ?></small></p>
        </div>
    <?php } ?>

    <hr>
    <h3>Reports</h3>
    <p>These work without the AI too. Pick one, set the options, and show it.</p>
    <?php foreach ($catalogue as $id => $def) { ?>
        <form method="post" action="index.php?r=alms/admininsights/run" class="ai-report">
            <?= $hidden($token, ['report' => $id]) ?>
            <p style="margin-bottom:6px"><strong><?= $e($def['title']) ?></strong><br><small><?= $e($def['about']) ?></small></p>
            <p>
                <?php if ($def['course']) { ?>
                    <label>Course
                        <select name="course" class="form-control" style="width:auto;display:inline-block;max-width:320px">
                            <option value="0">All my courses</option>
                            <?php foreach ($courses as $course) { ?>
                                <option value="<?= (int)$course['id'] ?>"><?= $e($course['name']) ?></option>
                            <?php } ?>
                        </select>
                    </label>
                <?php } ?>
                <?php if ($def['days'] !== false) { ?>
                    <label><?= $e($def['days'][0]) ?>
                        <input type="number" name="days" class="form-control" style="width:90px;display:inline-block" value="<?= (int)$def['days'][1] ?>" min="<?= (int)$def['days'][2] ?>" max="<?= (int)$def['days'][3] ?>">
                    </label>
                <?php } ?>
                <?php if ($def['period']) { ?>
                    <label>Period
                        <select name="period" class="form-control" style="width:auto;display:inline-block">
                            <?php foreach ($periods as $key => $label) { ?>
                                <option value="<?= $e($key) ?>"<?= $key === 'last_30_days' ? ' selected' : '' ?>><?= $e(ucfirst($label)) ?></option>
                            <?php } ?>
                        </select>
                    </label>
                <?php } ?>
                <button type="submit" class="forma-button forma-button--border">Show</button>
            </p>
        <?= \Plugin\KnowledgeAssistant\Core\Support\Signature::field() ?></form>
    <?php } ?>
</div>
