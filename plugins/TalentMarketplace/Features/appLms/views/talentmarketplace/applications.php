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
$tmTab = 'applications';
// what the employee reads in the banner under the title
$banner = [
    'submitted' => $t('Your application was received. A reviewer will look at it.'),
    'in_review' => $t('Your application is being reviewed.'),
    'shortlisted' => $t('You are on the shortlist. A reviewer will make the final decision.'),
    'selected' => $t('Your application has been selected.'),
    'declined' => $t('Your application was not taken forward this time.'),
    'withdrawn' => $t('You withdrew this application.'),
];
$when = static function (?string $stamp, bool $withTime = true): string {
    $time = $stamp ? strtotime($stamp) : false;

    return $time ? date($withTime ? 'j M Y H:i:s' : 'j F Y', $time) : '';
};
echo getContentHeader($t('My applications'), [['label' => $t('Talent Marketplace'), 'url' => 'index.php?r=lms/talentmarketplace/show'], ['label' => $t('My applications'), 'url' => '#']], $t('Track the progress of your applications.'));
include __DIR__ . '/_nav.php';
?>
<div class="tm-page">
    <?php if (!$applications): ?>
        <p class="tm-empty"><?= $e($t('You have not applied for anything yet.')) ?></p>
    <?php endif; ?>
    <?php foreach ($applications as $a): ?>
        <?php
        $events = $a['events'];
        $last = $events ? end($events) : null;
        $updated = $last['created_at'] ?? ($a['decided_at'] ?? $a['applied_at']);
        $lastNote = $last['note'] ?? '';
        $open = in_array($a['status'], ['submitted', 'in_review', 'shortlisted', 'selected'], true);
        $currentIndex = count($events) - 1;
        ?>
        <article class="tm-card tm-app">
            <header class="tm-app-head">
                <div>
                    <a class="tm-card-title" href="index.php?r=lms/talentmarketplace/detail&amp;id=<?= (int)$a['id_opportunity'] ?>"><?= $e($a['title']) ?></a>
                    <div class="tm-muted"><?= $e($a['role_name']) ?></div>
                </div>
                <span class="tm-status tm-status--<?= $e($a['status']) ?>">
                    <?php if ($a['status'] === 'selected'): ?>
                        <svg viewBox="0 0 24 24" width="18" height="18" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10" fill="currentColor" stroke="none"/><path d="M8 12.5l3 3 5-6" stroke="#fff"/></svg>
                    <?php endif; ?>
                    <?= $e(ucfirst(Notifier::label($a['status']))) ?>
                </span>
            </header>

            <div class="tm-app-banner tm-app-banner--<?= $e($a['status']) ?>" role="status">
                <?= $e($banner[$a['status']] ?? '') ?><?= $lastNote !== '' ? ' <span class="tm-app-note">' . $e($t('Note from the reviewer: {note}', ['{note}' => $lastNote])) . '</span>' : '' ?>
            </div>

            <div class="tm-app-body">
                <section class="tm-app-details" aria-label="<?= $e($t('Application details')) ?>">
                    <h3><?= $e($t('Application details')) ?></h3>
                    <dl>
                        <dt><?= $e($t('Applied')) ?></dt>
                        <dd><?= $e($when($a['applied_at'])) ?></dd>
                        <dt><?= $e($t('Last updated')) ?></dt>
                        <dd><?= $e($when($updated)) ?></dd>
                    </dl>
                    <?php if ($open): ?>
                        <form method="post" action="index.php?r=lms/talentmarketplace/withdraw" class="tm-app-withdraw" onsubmit="return confirm('<?= $e($t('Withdraw this application?')) ?>');">
                            <input type="hidden" name="token" value="<?= $e($token) ?>"><?= \Plugin\TalentMarketplace\Support\Csrf::signatureField() ?>
                            <input type="hidden" name="application_id" value="<?= (int)$a['id'] ?>">
                            <button type="submit" class="forma-button forma-button--border"><?= $e($t('Withdraw application')) ?></button>
                        </form>
                    <?php endif; ?>
                </section>

                <section class="tm-app-history" aria-label="<?= $e($t('Application history')) ?>">
                    <h3><?= $e($t('Application history')) ?></h3>
                    <?php $day = ''; ?>
                    <ol class="tm-steps">
                        <?php foreach ($events as $n => $ev): ?>
                            <?php
                            $stamp = $ev['created_at'] ? strtotime((string)$ev['created_at']) : false;
                            $thisDay = $stamp ? date('j F Y', $stamp) : '';
                            ?>
                            <?php if ($thisDay !== $day): $day = $thisDay; ?>
                                <li class="tm-steps-day" aria-hidden="true"><?= $e($day) ?></li>
                            <?php endif; ?>
                            <li class="tm-step<?= $n === $currentIndex ? ' is-current is-last' : '' ?><?= $n === 0 ? ' is-first' : '' ?>">
                                <span class="tm-step-dot" aria-hidden="true"></span>
                                <time class="tm-step-time"><?= $e($stamp ? date('H:i:s', $stamp) : '') ?></time>
                                <span class="tm-step-what"><?= $e(ucfirst(Notifier::label((string)$ev['to_status']))) ?></span>
                                <?php if ($ev['note']): ?><span class="tm-step-note"><?= $e($ev['note']) ?></span><?php endif; ?>
                            </li>
                        <?php endforeach; ?>
                    </ol>
                    <p class="tm-hint"><?= $e($t('Status changes are shown in the order they occurred.')) ?></p>
                </section>
            </div>
        </article>
    <?php endforeach; ?>
</div>
