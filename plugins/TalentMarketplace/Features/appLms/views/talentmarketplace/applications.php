<?php
defined('IN_FORMA') or exit('Direct access is forbidden');
use Plugin\TalentMarketplace\Service\Notifier;
use Plugin\TalentMarketplace\Support\Text;

$t = static function (string $s, array $v = []): string {
    return Text::t($s, $v);
};
$e = static function ($v): string {
    return Text::h($v);
};
$tmTab = 'applications';
echo getContentHeader($t('My applications'), [['label' => $t('Talent Marketplace'), 'url' => 'index.php?r=lms/talentmarketplace/show'], ['label' => $t('My applications'), 'url' => '#']], $t('Where each application stands.'));
include __DIR__ . '/_nav.php';
?>
<div class="tm-page">
    <?php if (!$applications): ?>
        <p class="tm-empty"><?= $e($t('You have not applied for anything yet.')) ?></p>
    <?php endif; ?>
    <?php foreach ($applications as $a): ?>
        <article class="tm-card">
            <header class="tm-card-head">
                <div>
                    <a class="tm-card-title" href="index.php?r=lms/talentmarketplace/detail&amp;id=<?= (int)$a['id_opportunity'] ?>"><?= $e($a['title']) ?></a>
                    <div class="tm-muted"><?= $e($a['role_name']) ?></div>
                </div>
                <span class="tm-badge tm-badge--<?= $e($a['status']) ?>"><?= $e(ucfirst(Notifier::label($a['status']))) ?></span>
            </header>
            <ol class="tm-timeline">
                <?php foreach ($a['events'] as $ev): ?>
                    <li><?= $e($ev['created_at']) ?>: <?= $e(ucfirst(Notifier::label((string)$ev['to_status']))) ?><?= $ev['note'] ? ' (' . $e($ev['note']) . ')' : '' ?></li>
                <?php endforeach; ?>
            </ol>
            <?php if (in_array($a['status'], ['submitted', 'in_review', 'shortlisted', 'selected'], true)): ?>
                <form method="post" action="index.php?r=lms/talentmarketplace/withdraw" onsubmit="return confirm('<?= $e($t('Withdraw this application?')) ?>');">
                    <input type="hidden" name="token" value="<?= $e($token) ?>"><?= \Plugin\TalentMarketplace\Support\Csrf::signatureField() ?>
                    <input type="hidden" name="application_id" value="<?= (int)$a['id'] ?>">
                    <button type="submit" class="forma-button forma-button--border"><?= $e($t('Withdraw')) ?></button>
                </form>
            <?php endif; ?>
        </article>
    <?php endforeach; ?>
</div>
