<?php
defined('IN_TANGERINE365') or exit('Direct access is forbidden');
use Plugin\TalentMarketplace\Service\SuccessionService;
use Plugin\TalentMarketplace\Support\Csrf;
use Plugin\TalentMarketplace\Support\Text;

$t = static function (string $s, array $v = []): string {
    return Text::t($s, $v);
};
$e = static function ($v): string {
    return Text::h($v);
};
$evidence = ['met_verified' => $t('Verified'), 'met_self' => $t('Self-declared'), 'gap' => $t('To develop'), 'unknown' => $t('Not known')];
$titles = [
    SuccessionService::READY_NOW => $t('Ready now'),
    SuccessionService::READY_SOON => $t('Ready in about a year'),
    SuccessionService::DEVELOPING => $t('Needs development'),
];
$tmTab = 'pool';
echo getContentHeader($t('Talent pool'), [['label' => $t('Talent Marketplace'), 'url' => 'index.php?r=adm/talentmarketplace/show'], ['label' => $t('Talent pool'), 'url' => '#']], $t('Key roles and the employees who could take them over.'));
include __DIR__ . '/_nav.php';
?>
<div class="tm-page">
    <div class="tm-info" role="note">
        <span><?= $e($t('For each key role the employees who do not hold it yet are placed by how much of its competences the LMS can confirm: from {now}% ready now, from {soon}% ready in about a year, below that needs development. The limits are in Settings. Skills an employee typed themselves count only if they allowed the marketplace to use them.', ['{now}' => $ready[0], '{soon}' => $ready[1]])) ?></span>
    </div>

    <?php if ($canManage): ?>
        <form method="post" action="index.php?r=adm/talentmarketplace/markkey" class="tm-pool-add">
            <input type="hidden" name="token" value="<?= $e($token) ?>"><?= Csrf::signatureField() ?>
            <label for="tm-key-role"><?= $e($t('Mark a company role as a key role')) ?></label>
            <select id="tm-key-role" name="id_fncrole" required>
                <option value=""><?= $e($t('Choose a company role')) ?></option>
                <?php foreach ($options as $o): ?><option value="<?= (int)$o['id'] ?>"><?= $e($o['name']) ?></option><?php endforeach; ?>
            </select>
            <button type="submit" class="forma-button forma-button--active"><?= $e($t('Mark as key role')) ?></button>
        </form>
    <?php endif; ?>
    <?php if ($keyRoles): ?>
        <form method="post" action="index.php?r=adm/talentmarketplace/refreshpool" class="tm-pool-add">
            <input type="hidden" name="token" value="<?= $e($token) ?>"><?= Csrf::signatureField() ?>
            <button type="submit" class="forma-button forma-button--border"><?= $e($t('Check now and tell HR what changed')) ?></button>
            <span class="tm-hint"><?= $e($t('This also runs every day on its own.')) ?></span>
        </form>
    <?php endif; ?>

    <?php if (!$keyRoles): ?>
        <p class="tm-empty"><?= $e($t('No key roles yet. Mark the company roles that need a successor.')) ?></p>
    <?php endif; ?>

    <?php foreach ($keyRoles as $k): ?>
        <section class="tm-card tm-pool-role">
            <div class="tm-card-head">
                <h3 class="tm-card-title"><?= $e($k['role']['name']) ?></h3>
                <?php if ($canManage): ?>
                    <form method="post" action="index.php?r=adm/talentmarketplace/unmarkkey" onsubmit="return confirm('<?= $e($t('Stop treating this role as a key role?')) ?>');">
                        <input type="hidden" name="token" value="<?= $e($token) ?>"><?= Csrf::signatureField() ?>
                        <input type="hidden" name="id_fncrole" value="<?= (int)$k['role']['id'] ?>">
                        <button type="submit" class="forma-button forma-button--border"><?= $e($t('Remove from key roles')) ?></button>
                    </form>
                <?php endif; ?>
            </div>
            <p class="tm-hint">
                <?= $e($t('Held now by')) ?>:
                <?= $k['holders'] ? $e(implode(', ', array_column($k['holders'], 'name'))) : $e($t('nobody')) ?>.
                <?php if (!$k['competences']): ?> <?= $e($t('This role has no competences in Company Roles, so nobody can be placed.')) ?><?php endif; ?>
            </p>
            <div class="tm-pool-groups">
                <?php foreach ($titles as $level => $title): ?>
                    <div class="tm-pool-group tm-pool-group--<?= $e($level) ?>">
                        <h4><?= $e($title) ?> (<?= count($k['groups'][$level]) ?>)</h4>
                        <?php if (!$k['groups'][$level]): ?><p class="tm-muted"><?= $e($t('Nobody')) ?></p><?php endif; ?>
                        <?php foreach ($k['groups'][$level] as $p): ?>
                            <div class="tm-pool-person">
                                <span><strong><?= $e($p['person']['name']) ?></strong><br><span class="tm-muted"><?= $e($p['person']['userid']) ?></span></span>
                                <span class="tm-match-figure"><strong><?= (int)$p['match']['confirmed'] ?>%</strong></span>
                            </div>
                            <?php
                            $todo = array_filter($p['resolved'], static function (array $q): bool {
                                return $q['status'] !== 'met_verified';
                            });
                            ?>
                            <?php if ($todo): ?>
                                <div class="tm-recommended-skills">
                                    <?php foreach ($todo as $q): ?><span class="tm-pill tm-pill--<?= $e($q['status']) ?>"><?= $e($q['name']) ?>: <?= $e($evidence[$q['status']] ?? $q['status']) ?></span><?php endforeach; ?>
                                </div>
                            <?php endif; ?>
                        <?php endforeach; ?>
                    </div>
                <?php endforeach; ?>
            </div>
        </section>
    <?php endforeach; ?>
</div>
