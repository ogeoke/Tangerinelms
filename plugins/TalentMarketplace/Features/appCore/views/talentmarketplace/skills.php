<?php
defined('IN_FORMA') or exit('Direct access is forbidden');
use Plugin\TalentMarketplace\Support\Text;

$t = static function (string $s, array $v = []): string {
    return Text::t($s, $v);
};
$e = static function ($v): string {
    return Text::h($v);
};
$tmTab = 'skills';
echo getContentHeader($t('Skills'), [['label' => $t('Talent Marketplace'), 'url' => 'index.php?r=adm/talentmarketplace/show'], ['label' => $t('Skills'), 'url' => '#']], $t('Which competence a typed skill stands for.'));
include __DIR__ . '/_nav.php';
?>
<div class="tm-page">
    <p><?= $e($t('Employees type skills in their own words. A skill with exactly the name of a competence is linked automatically. For the others, AI can suggest a competence; a suggestion counts only after you approve it.')) ?></p>

    <p><strong><?= (int)$pending ?></strong> <?= $e($t('skills have no competence yet.')) ?></p>
    <?php if ($pending > 0): ?>
        <form method="post" action="index.php?r=adm/talentmarketplace/suggestskills">
            <input type="hidden" name="token" value="<?= $e($token) ?>"><?= \Plugin\TalentMarketplace\Support\Csrf::signatureField() ?>
            <button type="submit" class="forma-button forma-button--active"<?= $aiAvailable ? '' : ' disabled' ?>><?= $e($t('Suggest competences with AI')) ?></button>
            <?php if (!$aiAvailable): ?><span class="tm-hint"><?= $e($t('AI is not available right now.')) ?></span><?php endif; ?>
            <p class="tm-hint"><?= $e($t('Only the skill names and the names of your competences are sent. Up to 60 skills at a time.')) ?></p>
        </form>
    <?php endif; ?>

    <h3><?= $e($t('Suggestions waiting for you')) ?></h3>
    <?php if (!$suggestions): ?>
        <p class="tm-empty"><?= $e($t('There are no suggestions to approve.')) ?></p>
    <?php else: ?>
        <div class="tm-table-wrap"><table class="tm-table">
            <thead><tr><th><?= $e($t('Skill')) ?></th><th><?= $e($t('Suggested competence')) ?></th><th><?= $e($t('Confidence')) ?></th><th></th></tr></thead>
            <tbody>
            <?php foreach ($suggestions as $s): ?>
                <tr>
                    <td><?= $e($s['skill']) ?></td>
                    <td><?= $e($s['competence']) ?></td>
                    <td><?= (int)$s['confidence'] ?>%</td>
                    <td class="tm-actions">
                        <?php foreach (['approve' => $t('Approve'), 'reject' => $t('Reject')] as $decision => $label): ?>
                            <form method="post" action="index.php?r=adm/talentmarketplace/decideskill" class="tm-inline">
                                <input type="hidden" name="token" value="<?= $e($token) ?>"><?= \Plugin\TalentMarketplace\Support\Csrf::signatureField() ?>
                                <input type="hidden" name="id" value="<?= (int)$s['id'] ?>">
                                <input type="hidden" name="decision" value="<?= $e($decision) ?>">
                                <button type="submit" class="forma-button <?= $decision === 'approve' ? 'forma-button--active' : 'forma-button--border' ?>"><?= $e($label) ?></button>
                            </form>
                        <?php endforeach; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table></div>
    <?php endif; ?>
</div>
