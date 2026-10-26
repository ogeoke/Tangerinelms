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
$evidence = ['met_verified' => $t('Verified'), 'met_self' => $t('Self-declared'), 'gap' => $t('To develop'), 'unknown' => $t('Not known')];
$tmTab = 'show';
echo getContentHeader($e($vacancy['title']), [['label' => $t('Talent Marketplace'), 'url' => 'index.php?r=adm/talentmarketplace/show'], ['label' => $t('Applications'), 'url' => '#']], $t('Applications for {role}', ['{role}' => $vacancy['role_name']]));
include __DIR__ . '/_nav.php';
?>
<div class="tm-page">
    <p class="tm-summary">
        <?= $e($t('Places')) ?>: <strong><?= (int)$vacancy['places_taken'] ?> / <?= (int)$vacancy['places_total'] ?></strong>
        <?php foreach ($counts as $status => $n): ?>
            <?php if ($n > 0): ?><span class="tm-badge tm-badge--<?= $e($status) ?>"><?= $e(Notifier::label($status)) ?>: <?= (int)$n ?></span><?php endif; ?>
        <?php endforeach; ?>
    </p>
    <p class="tm-hint"><?= $e($t('Selecting someone does not change their company role or any permission. To give the role, use Company Roles.')) ?>
        <a href="index.php?r=adm/functionalroles/show"><?= $e($t('Go to Company Roles')) ?></a></p>

    <?php if (!$applications): ?>
        <p class="tm-empty"><?= $e($t('Nobody has applied yet.')) ?></p>
    <?php endif; ?>

    <?php foreach ($applications as $a): ?>
        <article class="tm-card">
            <header class="tm-card-head">
                <div>
                    <strong><?= $e($a['person']['name']) ?></strong>
                    <span class="tm-muted"><?= $e($a['person']['userid']) ?></span>
                </div>
                <span class="tm-badge tm-badge--<?= $e($a['status']) ?>"><?= $e(Notifier::label($a['status'])) ?></span>
            </header>

            <?php $s = $a['snapshot']; ?>
            <?php if ($s && $s['confirmed'] !== null): ?>
                <p class="tm-match">
                    <?= $e($t('Match when applying: confirmed {c}%, up to {p}%', ['{c}' => (int)$s['confirmed'], '{p}' => (int)$s['potential']])) ?>
                </p>
                <ul class="tm-reqlist">
                    <?php foreach ($s['requirements'] as $r): ?>
                        <li><span class="tm-pill tm-pill--<?= $e($r['status']) ?>"><?= $e($evidence[$r['status']] ?? $r['status']) ?></span> <?= $e($r['name']) ?><?= $r['importance'] === 'preferred' ? ' <span class="tm-muted">(' . $e($t('preferred')) . ')</span>' : '' ?></li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>

            <?php if ($a['motivation'] !== null && $a['motivation'] !== ''): ?>
                <p class="tm-motivation"><?= nl2br($e($a['motivation'])) ?></p>
            <?php endif; ?>
            <?php if (is_array($a['interests']) && implode('', $a['interests']) !== ''): ?>
                <p class="tm-muted"><?= $e($t('Shared career interests')) ?>: <?= $e(trim($a['interests']['desired_role'] . ' ' . $a['interests']['desired_department'])) ?></p>
            <?php endif; ?>

            <?php if ($a['events']): ?>
                <details class="tm-history">
                    <summary><?= $e($t('History')) ?></summary>
                    <ol>
                        <?php foreach ($a['events'] as $ev): ?>
                            <li><?= $e($ev['created_at']) ?>: <?= $e(Notifier::label((string)$ev['to_status'])) ?><?= $ev['note'] ? ' (' . $e($ev['note']) . ')' : '' ?></li>
                        <?php endforeach; ?>
                    </ol>
                </details>
            <?php endif; ?>

            <?php if ($a['moves']): ?>
                <form method="post" action="index.php?r=adm/talentmarketplace/review" class="tm-decide">
                    <input type="hidden" name="token" value="<?= $e($token) ?>"><?= \Plugin\TalentMarketplace\Support\Csrf::signatureField() ?>
                    <input type="hidden" name="application_id" value="<?= (int)$a['id'] ?>">
                    <label class="tm-sr" for="tm-note-<?= (int)$a['id'] ?>"><?= $e($t('Note for the employee (optional)')) ?></label>
                    <input id="tm-note-<?= (int)$a['id'] ?>" type="text" name="note" maxlength="500" placeholder="<?= $e($t('Note for the employee (optional)')) ?>">
                    <?php foreach ($a['moves'] as $to): ?>
                        <button type="submit" name="to" value="<?= $e($to) ?>" class="forma-button <?= $to === 'selected' ? 'forma-button--active' : 'forma-button--border' ?>"><?= $e(ucfirst(Notifier::label($to))) ?></button>
                    <?php endforeach; ?>
                </form>
            <?php endif; ?>
        </article>
    <?php endforeach; ?>
</div>
