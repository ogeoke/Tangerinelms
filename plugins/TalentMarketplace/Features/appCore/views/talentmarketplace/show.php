<?php
defined('IN_FORMA') or exit('Direct access is forbidden');
use Plugin\TalentMarketplace\Support\Text;

$t = static function (string $s, array $v = []): string {
    return Text::t($s, $v);
};
$e = static function ($v): string {
    return Text::h($v);
};
$statusLabel = [
    'draft' => $t('Draft'), 'published' => $t('Published'), 'closed' => $t('Closed'), 'filled' => $t('Filled'), 'cancelled' => $t('Cancelled'),
];
$tmTab = 'show';
echo getContentHeader($t('Talent Marketplace'), [['label' => $t('Talent Marketplace'), 'url' => '#']], $t('Internal vacancies for the company roles of your company.'));
include __DIR__ . '/_nav.php';
?>
<div class="tm-page">
    <?php if (!$enabled): ?>
        <div class="tm-flash tm-flash--warn"><?= $e($t('The marketplace is switched off, so employees do not see it yet. Switch it on under Settings when your company roles and competences are ready.')) ?></div>
    <?php endif; ?>

    <div class="tm-toolbar">
        <form method="get" action="index.php" class="tm-filter">
            <input type="hidden" name="r" value="adm/talentmarketplace/show">
            <label for="tm-status"><?= $e($t('Show')) ?></label>
            <select id="tm-status" name="status" onchange="this.form.submit()">
                <option value=""><?= $e($t('All vacancies')) ?></option>
                <?php foreach ($statusLabel as $key => $label): ?>
                    <option value="<?= $e($key) ?>"<?= $filter === $key ? ' selected' : '' ?>><?= $e($label) ?></option>
                <?php endforeach; ?>
            </select>
            <noscript><button type="submit" class="forma-button forma-button--border"><?= $e($t('Show')) ?></button></noscript>
        </form>
        <?php if ($canManage): ?>
            <a class="forma-button forma-button--active" href="index.php?r=adm/talentmarketplace/edit"><?= $e($t('New vacancy')) ?></a>
        <?php endif; ?>
    </div>

    <?php if (!$vacancies): ?>
        <p class="tm-empty"><?= $e($t('There are no vacancies yet.')) ?></p>
    <?php else: ?>
        <div class="tm-table-wrap">
            <table class="tm-table">
                <thead>
                    <tr>
                        <th><?= $e($t('Vacancy')) ?></th>
                        <th><?= $e($t('Company role')) ?></th>
                        <th><?= $e($t('Status')) ?></th>
                        <th><?= $e($t('Places')) ?></th>
                        <th><?= $e($t('Apply by')) ?></th>
                        <th><?= $e($t('Applications')) ?></th>
                        <th><span class="tm-sr"><?= $e($t('Actions')) ?></span></th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($vacancies as $v): ?>
                    <tr>
                        <td>
                            <strong><?= $e($v['title']) ?></strong>
                            <?php if (!empty($v['role_changed'])): ?>
                                <div class="tm-note"><?= $e($t('The company role has changed since the requirements were copied. Open the vacancy to review them.')) ?></div>
                            <?php endif; ?>
                        </td>
                        <td><?= $e($v['role_name']) ?></td>
                        <td><span class="tm-badge tm-badge--<?= $e($v['status']) ?>"><?= $e($statusLabel[$v['status']] ?? $v['status']) ?></span></td>
                        <td><?= (int)$v['places_taken'] ?> / <?= (int)$v['places_total'] ?></td>
                        <td><?= $e($v['apply_by'] ?: '-') ?></td>
                        <td>
                            <?php if ($canReview): ?>
                                <a href="index.php?r=adm/talentmarketplace/applicants&amp;id=<?= (int)$v['id'] ?>"><?= (int)$v['applications'] ?></a>
                            <?php else: ?>
                                <?= (int)$v['applications'] ?>
                            <?php endif; ?>
                        </td>
                        <td class="tm-actions">
                            <?php if ($canManage): ?>
                                <?php if (!in_array($v['status'], ['closed', 'cancelled'], true)): ?>
                                    <a class="forma-button forma-button--border" href="index.php?r=adm/talentmarketplace/edit&amp;id=<?= (int)$v['id'] ?>"><?= $e($t('Edit')) ?></a>
                                <?php endif; ?>
                                <?php foreach ([['publish', in_array($v['status'], ['draft', 'closed'], true), $t('Publish')], ['close', in_array($v['status'], ['published', 'filled'], true), $t('Close')], ['cancel', $v['status'] !== 'cancelled', $t('Cancel')]] as $action): ?>
                                    <?php if ($action[1]): ?>
                                        <form method="post" action="index.php?r=adm/talentmarketplace/<?= $e($action[0]) ?>" class="tm-inline"<?= $action[0] === 'cancel' ? ' onsubmit="return confirm(\'' . $e($t('Cancel this vacancy?')) . '\');"' : '' ?>>
                                            <input type="hidden" name="token" value="<?= $e($token) ?>"><?= \Plugin\TalentMarketplace\Support\Csrf::signatureField() ?>
                                            <input type="hidden" name="id" value="<?= (int)$v['id'] ?>">
                                            <button type="submit" class="forma-button forma-button--border"><?= $e($action[2]) ?></button>
                                        </form>
                                    <?php endif; ?>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>
