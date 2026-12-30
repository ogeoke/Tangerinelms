<?php

use Plugin\AtRiskNudges\Csrf;
use Plugin\AtRiskNudges\Support\Settings;
use Plugin\AtRiskNudges\Text;

$e = static function ($v): string {
    return Text::h($v);
};
$title = $isAdmin ? Text::t('At-risk learners') : Text::t('Team reminders');
echo getContentHeader($title, $isAdmin ? [['label' => Text::t('Admin Insights'), 'url' => 'index.php?r=alms/admininsights/show'], ['label' => $title]] : [['label' => $title]]);
if ($isAdmin) {
    $arnTab = 'atrisk';
    require __DIR__ . '/admin_tabs.php';
} elseif ($isManager) {
    // managers reach it from Manager Tools' "My team"
    $mgtTab = 'reminders';
    require _plugins_ . '/ManagerTools/Features/appLms/views/managertools/_nav.php';
}
$messages = [
    'sent' => Text::t('The reminder was sent.'),
    'bell' => Text::t('The reminder is under the learner\'s bell. E-mail is switched off for it in the Event Manager.'),
    'many' => Text::t('Reminders sent: {n}.', ['{n}' => $n]),
    'skipped' => Text::t('Skipped.'),
    'gone' => Text::t('That reminder is no longer waiting.'),
    'reminded' => Text::t('Course Reminder already e-mailed this learner about this course today. Try again tomorrow.'),
    'failed' => Text::t('The reminder could not be sent.'),
    'checked' => Text::t('The list is up to date. New: {n}.', ['{n}' => $n]),
    'reworded' => Text::t('The message was reworded. Read it before sending.'),
    'busy' => Text::t('Too many messages were reworded. Please try again later.'),
    'noai' => Text::t('The AI is not available. The standard message is kept.'),
    'off' => Text::t('At-risk Nudges is switched off, or only the super administrator may do that.'),
];
$levels = ['overdue' => Text::t('Overdue'), 'high' => Text::t('High'), 'medium' => Text::t('Medium'), 'watch' => Text::t('Watch')];
$tabs = ['suggested' => Text::t('Waiting'), 'sent' => Text::t('Sent'), 'skipped' => Text::t('Skipped')];
$god = $isAdmin && \Plugin\AtRiskNudges\Access::isGodAdmin();
?>
<div class="arn">
    <?php if (isset($messages[$msg])) { ?><div class="alert alert-info" role="status"><?php echo $e($messages[$msg]); ?></div><?php } ?>

    <?php if (!$isManager) { ?>
        <p><?php echo $e(Text::t('This page is for managers. An administrator sets who is a manager under Users > Manager tools.')); ?></p></div>
    <?php return;
    } ?>

    <p class="arn-note"><?php echo $e(Text::t('Learners likely to miss a course deadline. Nothing is sent until you approve it.')); ?></p>

    <div class="arn-bar">
        <nav class="arn-tabs">
            <?php foreach ($tabs as $key => $label) { ?>
                <a class="<?php echo $tab === $key ? 'is-active' : ''; ?>" href="index.php?r=<?php echo $e($route); ?>/show&amp;tab=<?php echo $key; ?>"><?php echo $e($label); ?> <span><?php echo (int)$counts[$key]; ?></span></a>
            <?php } ?>
        </nav>
        <?php if ($god) { ?>
            <form method="post" action="index.php?r=alms/atrisknudges/check"><?php echo Csrf::fields(); ?><button class="btn btn-default"><?php echo $e(Text::t('Check now')); ?></button></form>
        <?php } ?>
        <?php if ($tab === 'suggested' && count($rows) > 1) { ?>
            <form method="post" action="index.php?r=<?php echo $e($route); ?>/sendall" onsubmit="return confirm(<?php echo $e(json_encode(Text::t('Send all {n} reminders shown on this page?', ['{n}' => count($rows)]))); ?>);">
                <?php echo Csrf::fields(); ?>
                <input type="hidden" name="ids" value="<?php echo $e(implode(',', array_column($rows, 'id'))); ?>">
                <button class="btn btn-primary"><?php echo $e(Text::t('Send all shown ({n})', ['{n}' => count($rows)])); ?></button>
            </form>
        <?php } ?>
    </div>

    <?php if (!$rows) { ?><p class="arn-empty"><?php echo $e(Text::t('Nothing here.')); ?></p><?php } ?>

    <?php foreach ($rows as $r) {
        $name = trim($r['firstname'] . ' ' . $r['lastname']) ?: ltrim((string)$r['userid'], '/');
        $days = (int)$r['days_left'];
        $state = (int)$r['progress'] === 1 ? Text::t('In progress') : Text::t('Not started');
        $when = $days < 0 ? Text::t('Days overdue: {n}', ['{n}' => -$days]) : Text::t('Days left: {n}', ['{n}' => $days]); ?>
        <article class="arn-card">
            <div class="arn-head">
                <span class="arn-level arn-level--<?php echo $e($r['level']); ?>"><?php echo $e($levels[$r['level']] ?? $r['level']); ?></span>
                <strong><?php echo $e($name); ?></strong>
            </div>
            <div><?php echo $e($r['course']); ?></div>
            <div class="arn-meta"><?php echo $e(Text::t('Due {date}', ['{date}' => date('j M Y', strtotime($r['due_date']))]) . ' · ' . $when . ' · ' . $state); ?></div>
            <?php if ($r['course_reminder']) { ?><div class="arn-meta"><?php echo $e(Text::t('Course Reminder last e-mailed: {date}', ['{date}' => date('j M Y', strtotime($r['course_reminder']))])); ?></div><?php } ?>
            <?php if ($tab === 'suggested') { ?>
                <form method="post" action="index.php?r=<?php echo $e($route); ?>/send">
                    <?php echo Csrf::fields(); ?>
                    <input type="hidden" name="id" value="<?php echo (int)$r['id']; ?>">
                    <details>
                        <summary><?php echo $e(Text::t('Read or change the message')); ?></summary>
                        <label><?php echo $e(Text::t('Subject')); ?><input type="text" class="form-control" name="subject" maxlength="200" value="<?php echo $e($r['subject']); ?>"></label>
                        <label><?php echo $e(Text::t('Message')); ?><textarea class="form-control" name="message" rows="4" maxlength="2000"><?php echo $e($r['message']); ?></textarea></label>
                    </details>
                    <div class="arn-actions">
                        <button class="btn btn-primary"><?php echo $e(Text::t('Approve and send')); ?></button>
                        <?php if (Settings::aiWording()) { ?><button class="btn btn-default" formaction="index.php?r=<?php echo $e($route); ?>/reword"><?php echo $e(Text::t('Improve wording with AI')); ?></button><?php } ?>
                        <button class="btn btn-default" formaction="index.php?r=<?php echo $e($route); ?>/skip"><?php echo $e(Text::t('Skip')); ?></button>
                    </div>
                </form>
            <?php } else { ?>
                <div class="arn-meta"><?php echo $e(($tab === 'sent' ? Text::t('Sent {date}', ['{date}' => date('j M Y', strtotime($r['acted_at']))]) : Text::t('Skipped {date}', ['{date}' => date('j M Y', strtotime($r['acted_at']))]))); ?></div>
            <?php } ?>
        </article>
    <?php } ?>

</div>
