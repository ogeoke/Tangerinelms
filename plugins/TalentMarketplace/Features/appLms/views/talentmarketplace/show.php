<?php
defined('IN_TANGERINE365') or exit('Direct access is forbidden');
use Plugin\TalentMarketplace\Service\Notifier;
use Plugin\TalentMarketplace\Support\Text;

$t = static function (string $s, array $v = []): string {
    return Text::t($s, $v);
};
$e = static function ($v): string {
    return Text::h($v);
};
$tmTab = 'show';
echo getContentHeader($t('Talent Marketplace'), [['label' => $t('Talent Marketplace'), 'url' => '#']], $t('Vacancies in your company.'));
include __DIR__ . '/_nav.php';
?>
<div class="tm-page">
    <?php if (!$personal): ?>
        <section class="tm-consent">
            <h3><?= $e($t('Get suggestions that fit you')) ?></h3>
            <p><?= $e($t('If you allow it, the marketplace compares your skills (from your CV import and your profile), your earned competences and your career interests with each vacancy, and shows you how well you match and which courses could help.')) ?></p>
            <ul>
                <li><?= $e($t('Only people who review applications can see your skills, and only when you apply.')) ?></li>
                <li><?= $e($t('Skills you listed yourself are marked "self-declared". Only competences earned in the LMS count as "verified".')) ?></li>
                <li><?= $e($t('Something we have no information about is never counted against you.')) ?></li>
                <li><?= $e($t('You can turn this off at any time.')) ?></li>
            </ul>
            <form method="post" action="index.php?r=lms/talentmarketplace/consent">
                <input type="hidden" name="token" value="<?= $e($token) ?>"><?= \Plugin\TalentMarketplace\Support\Csrf::signatureField() ?>
                <button type="submit" class="forma-button forma-button--active"><?= $e($t('Allow and show my matches')) ?></button>
            </form>
        </section>
    <?php endif; ?>

    <?php if (!$items): ?>
        <p class="tm-empty"><?= $e($t('There are no open vacancies right now.')) ?></p>
    <?php endif; ?>

    <div class="tm-cards">
        <?php foreach ($items as $item): ?>
            <?php $o = $item['opportunity']; $m = $item['match']; ?>
            <article class="tm-card">
                <header class="tm-card-head">
                    <div>
                        <a class="tm-card-title" href="index.php?r=lms/talentmarketplace/detail&amp;id=<?= (int)$o['id'] ?>"><?= $e($o['title']) ?></a>
                        <div class="tm-muted"><?= $e($o['role_name']) ?><?= $o['department_code'] !== '' ? ' · ' . $e($o['department_code']) : '' ?></div>
                    </div>
                    <?php if (isset($applied[$o['id']])): ?>
                        <span class="tm-badge tm-badge--<?= $e($applied[$o['id']]) ?>"><?= $e(ucfirst(Notifier::label($applied[$o['id']]))) ?></span>
                    <?php endif; ?>
                </header>

                <?php if ($m !== null && $m['confirmed'] !== null): ?>
                    <div class="tm-meter" role="img" aria-label="<?= $e($t('Confirmed match {c}%, up to {p}%', ['{c}' => (int)$m['confirmed'], '{p}' => (int)$m['potential']])) ?>">
                        <span class="tm-meter-confirmed" style="width: <?= (int)$m['confirmed'] ?>%"></span>
                        <span class="tm-meter-potential" style="width: <?= max(0, (int)$m['potential'] - (int)$m['confirmed']) ?>%"></span>
                    </div>
                    <p class="tm-match"><?= $e($t('Confirmed match {c}%', ['{c}' => (int)$m['confirmed']])) ?> <span class="tm-muted"><?= $e($t('(up to {p}% when unknown skills are confirmed)', ['{p}' => (int)$m['potential']])) ?></span></p>
                <?php endif; ?>

                <p class="tm-muted">
                    <?= $e($t('Places')) ?>: <?= (int)($o['places_total'] - $o['places_taken']) ?> / <?= (int)$o['places_total'] ?>
                    <?php if ($o['apply_by'] !== ''): ?> · <?= $e($t('Apply by {date}', ['{date}' => $o['apply_by']])) ?><?php endif; ?>
                </p>
                <a class="forma-button forma-button--border" href="index.php?r=lms/talentmarketplace/detail&amp;id=<?= (int)$o['id'] ?>"><?= $e($t('See details')) ?></a>
            </article>
        <?php endforeach; ?>
    </div>

    <?php if ($personal): ?>
        <form method="post" action="index.php?r=lms/talentmarketplace/consent" class="tm-consent-off" onsubmit="return confirm('<?= $e($t('Stop using my skills and interests for suggestions?')) ?>');">
            <input type="hidden" name="token" value="<?= $e($token) ?>"><?= \Plugin\TalentMarketplace\Support\Csrf::signatureField() ?>
            <input type="hidden" name="do" value="withdraw">
            <button type="submit" class="tm-link"><?= $e($t('Stop using my skills and interests for suggestions')) ?></button>
        </form>
    <?php endif; ?>
</div>
