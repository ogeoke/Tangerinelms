<?php
defined('IN_TANGERINE365') or exit('Direct access is forbidden');
use Plugin\TalentMarketplace\Support\Text;

$t = static function (string $s, array $v = []): string {
    return Text::t($s, $v);
};
$e = static function ($v): string {
    return Text::h($v);
};
// the LMS course enrolment status: 0 subscribed, 1 in progress, 2 completed
$progress = [0 => $t('Enrolled'), 1 => $t('In progress'), 2 => $t('Completed')];
$tmTab = 'plan';
echo getContentHeader($t('My development plan'), [['label' => $t('Talent Marketplace'), 'url' => 'index.php?r=lms/talentmarketplace/show'], ['label' => $t('My development plan'), 'url' => '#']], $t('Courses you chose to close a gap.'));
include __DIR__ . '/_nav.php';
?>
<div class="tm-page">
    <?php if (!$items): ?>
        <p class="tm-empty"><?= $e($t('Your plan is empty. Open a vacancy and add the courses that can help you.')) ?></p>
    <?php else: ?>
        <div class="tm-table-wrap"><table class="tm-table">
            <thead><tr><th><?= $e($t('Course')) ?></th><th><?= $e($t('Progress in the LMS')) ?></th><th></th></tr></thead>
            <tbody>
            <?php foreach ($items as $i): ?>
                <tr>
                    <td><?= $e($i['course_name']) ?><?= $i['course_code'] !== '' ? ' <span class="tm-muted">(' . $e($i['course_code']) . ')</span>' : '' ?></td>
                    <td><?= $i['enrolment_status'] === null ? $e($t('Not enrolled yet')) : $e($progress[(int)$i['enrolment_status']] ?? $t('Enrolled')) ?></td>
                    <td class="tm-actions">
                        <form method="post" action="index.php?r=lms/talentmarketplace/removeplan" class="tm-inline">
                            <input type="hidden" name="token" value="<?= $e($token) ?>"><?= \Plugin\TalentMarketplace\Support\Csrf::signatureField() ?>
                            <input type="hidden" name="item_id" value="<?= (int)$i['id'] ?>">
                            <button type="submit" class="forma-button forma-button--border"><?= $e($t('Remove')) ?></button>
                        </form>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table></div>
        <p class="tm-muted tm-small"><?= $e($t('Adding a course here does not enrol you. If the course allows it, you can enrol yourself from the course catalogue; otherwise your administrator will enrol you. Your progress is read from the course itself.')) ?></p>
    <?php endif; ?>
</div>
