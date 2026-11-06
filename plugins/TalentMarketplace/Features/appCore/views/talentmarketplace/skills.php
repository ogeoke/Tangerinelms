<?php
defined('IN_TANGERINE365') or exit('Direct access is forbidden');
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
        <form method="post" action="index.php?r=adm/talentmarketplace/decideskills" id="tm-bulk" class="tm-bulk">
        <input type="hidden" name="token" value="<?= $e($token) ?>"><?= \Plugin\TalentMarketplace\Support\Csrf::signatureField() ?>
        <div class="tm-bulkbar">
            <span class="tm-hint" id="tm-bulk-count" data-one="<?= $e($t('{n} selected')) ?>"><?= $e($t('{n} selected', ['{n}' => '0'])) ?></span>
            <button type="submit" name="decision" value="approve" class="forma-button forma-button--active" data-needs-selection disabled><?= $e($t('Approve selected')) ?></button>
            <button type="submit" name="decision" value="reject" class="forma-button forma-button--border" data-needs-selection disabled><?= $e($t('Reject selected')) ?></button>
        </div>
        <div class="tm-table-wrap"><table class="tm-table tm-paged" id="tm-suggestions"<?= Text::pagerAttrs('Showing {from} - {to} of {total} suggestions.') ?>>
            <thead><tr><th class="tm-check"><input type="checkbox" id="tm-select-all" aria-label="<?= $e($t('Select all')) ?>" title="<?= $e($t('Select all')) ?>"></th><th><?= $e($t('Skill')) ?></th><th><?= $e($t('Suggested competence')) ?></th><th><?= $e($t('Confidence')) ?></th><th></th></tr></thead>
            <tbody>
            <?php foreach ($suggestions as $s): ?>
                <tr>
                    <td class="tm-check"><input type="checkbox" name="ids[]" value="<?= (int)$s['id'] ?>" class="tm-pick" aria-label="<?= $e($t('Select {skill}', ['{skill}' => $s['skill']])) ?>"></td>
                    <td><?= $e($s['skill']) ?></td>
                    <td><?= $e($s['competence']) ?></td>
                    <td><?= (int)$s['confidence'] ?>%</td>
                    <td class="tm-actions">
                        <?php foreach (['approve' => $t('Approve'), 'reject' => $t('Reject')] as $decision => $label): ?>
                            <button type="submit" name="one" value="<?= (int)$s['id'] ?>:<?= $e($decision) ?>" class="forma-button <?= $decision === 'approve' ? 'forma-button--active' : 'forma-button--border' ?>" formnovalidate><?= $e($label) ?></button>
                        <?php endforeach; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table></div>
        </form>
    <?php endif; ?>

    <h3 class="tm-sub-h"><?= $e($t('Skills without a competence')) ?></h3>
    <p class="tm-hint"><?= $e($t('These skills were typed or imported from a CV by your employees, but no competence of your company stands for them (AI found none, or a suggestion was rejected). They do not count when employees are matched. If one of them matters, link it to a competence, or create the competence first.')) ?>
        <a href="index.php?r=adm/competences/show"><?= $e($t('Open Competences to create one')) ?></a></p>
    <?php if (!$unlinked): ?>
        <p class="tm-empty"><?= $e($t('Every skill your employees have is linked to a competence.')) ?></p>
    <?php else: ?>
        <div class="tm-table-wrap"><table class="tm-table tm-paged" id="tm-unlinked"<?= Text::pagerAttrs('Showing {from} - {to} of {total} skills.') ?>>
            <thead><tr><th><?= $e($t('Skill')) ?></th><th><?= $e($t('Employees')) ?></th><th><?= $e($t('Link to a competence')) ?></th></tr></thead>
            <tbody>
            <?php foreach ($unlinked as $key => $u): ?>
                <tr>
                    <td><strong><?= $e($u['name']) ?></strong></td>
                    <td><?= (int)$u['employees'] ?></td>
                    <td class="tm-actions">
                        <form method="post" action="index.php?r=adm/talentmarketplace/linkskill" class="tm-linkform">
                            <input type="hidden" name="token" value="<?= $e($token) ?>"><?= \Plugin\TalentMarketplace\Support\Csrf::signatureField() ?>
                            <input type="hidden" name="skill_key" value="<?= $e($key) ?>">
                            <label class="tm-sr" for="tm-link-<?= $e(md5($key)) ?>"><?= $e($t('Competence for {skill}', ['{skill}' => $u['name']])) ?></label>
                            <select id="tm-link-<?= $e(md5($key)) ?>" name="competence_id" required>
                                <option value=""><?= $e($t('Choose a competence')) ?></option>
                                <?php foreach ($competences as $c): ?>
                                    <option value="<?= (int)$c['id'] ?>"><?= $e($c['name']) ?></option>
                                <?php endforeach; ?>
                            </select>
                            <button type="submit" class="forma-button forma-button--active"><?= $e($t('Link')) ?></button>
                        </form>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table></div>
    <?php endif; ?>
</div>
