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
$status = [
    'met_verified' => [$t('Verified'), 'met_verified'],
    'met_self' => [$t('Self-declared'), 'met_self'],
    'gap' => [$t('To develop'), 'gap'],
    'unknown' => [$t('Not known yet'), 'unknown'],
    'none' => ['', 'none'],
];
$m = $result['match'];
$tmTab = 'show';
echo getContentHeader($e($o['title']), [['label' => $t('Talent Marketplace'), 'url' => 'index.php?r=lms/talentmarketplace/show'], ['label' => $o['title'], 'url' => '#']], $e($o['role_name']));
include __DIR__ . '/_nav.php';
?>
<div class="tm-page">
    <section class="tm-detail">
        <?php if ($o['description'] !== ''): ?><div class="tm-rich"><?= Text::rich($o['description']) ?></div><?php endif; ?>
        <p class="tm-muted">
            <?= $e($t('Company role')) ?>: <?= $e($o['role_name']) ?>
            · <?= $e($t('Places')) ?>: <?= (int)($o['places_total'] - $o['places_taken']) ?> / <?= (int)$o['places_total'] ?>
            <?php if ($o['start_date'] !== ''): ?> · <?= $e($t('Starts {date}', ['{date}' => $o['start_date']])) ?><?php endif; ?>
            <?php if ($o['end_date'] !== ''): ?> · <?= $e($t('Ends {date}', ['{date}' => $o['end_date']])) ?><?php endif; ?>
            <?php if ($o['apply_by'] !== ''): ?> · <?= $e($t('Apply by {date}', ['{date}' => $o['apply_by']])) ?><?php endif; ?>
        </p>
    </section>

    <?php if ($personal && $m !== null && $m['confirmed'] !== null): ?>
        <section class="tm-explain">
            <h3><?= $e($t('How you match')) ?></h3>
            <div class="tm-meter" role="img" aria-label="<?= $e($t('Confirmed match {c}%, up to {p}%', ['{c}' => (int)$m['confirmed'], '{p}' => (int)$m['potential']])) ?>">
                <span class="tm-meter-confirmed" style="width: <?= (int)$m['confirmed'] ?>%"></span>
                <span class="tm-meter-potential" style="width: <?= max(0, (int)$m['potential'] - (int)$m['confirmed']) ?>%"></span>
            </div>
            <p class="tm-match"><?= $e($t('Confirmed match {c}%', ['{c}' => (int)$m['confirmed']])) ?> <span class="tm-muted"><?= $e($t('(up to {p}% when unknown skills are confirmed)', ['{p}' => (int)$m['potential']])) ?></span></p>
            <p><?= $e($explanation['text']) ?></p>
            <?php if ($explanation['ai']): ?><p class="tm-muted tm-small"><?= $e($t('This wording was written by AI from the facts below. The match itself is worked out by fixed rules.')) ?></p><?php endif; ?>
        </section>
    <?php elseif (!$personal): ?>
        <div class="tm-flash tm-flash--warn">
            <?= $e($t('Allow the marketplace to use your skills to see how you match.')) ?>
            <a href="index.php?r=lms/talentmarketplace/show"><?= $e($t('Go to the vacancy list to allow it')) ?></a>
        </div>
    <?php endif; ?>

    <section class="tm-requirements-list">
        <h3><?= $e($t('What the role asks for')) ?></h3>
        <ul class="tm-reqlist">
            <?php foreach ($result['resolved'] as $r): ?>
                <li>
                    <?php if ($status[$r['status']][0] !== ''): ?><span class="tm-pill tm-pill--<?= $e($status[$r['status']][1]) ?>"><?= $e($status[$r['status']][0]) ?></span><?php endif; ?>
                    <?= $e($r['name']) ?>
                    <?php if (!empty($r['need'])): ?><span class="tm-muted">(<?= $e($t('minimum {n}', ['{n}' => $r['need']])) ?>)</span><?php endif; ?>
                    <?php if ($r['importance'] === 'preferred'): ?><span class="tm-muted">(<?= $e($t('preferred')) ?>)</span><?php endif; ?>
                </li>
            <?php endforeach; ?>
        </ul>
        <?php if ($personal): ?>
            <p class="tm-muted tm-small"><?= $e($t('"Not known yet" means we have no information. It is not counted against you. Add skills to your profile or complete a course to change it.')) ?></p>
        <?php endif; ?>
    </section>

    <?php if ($courses): ?>
        <section class="tm-courses">
            <h3><?= $e($t('Courses that can help')) ?></h3>
            <?php foreach ($courses as $competenceId => $group): ?>
                <h4><?= $e($group['name']) ?></h4>
                <ul class="tm-courselist">
                    <?php foreach ($group['courses'] as $c): ?>
                        <li>
                            <span><?= $e($c['name']) ?><?= $c['code'] !== '' ? ' <span class="tm-muted">(' . $e($c['code']) . ')</span>' : '' ?><?= $c['retraining'] ? ' <span class="tm-muted">(' . $e($t('refresher')) . ')</span>' : '' ?></span>
                            <?php if ($c['enrolment_status'] !== null): ?>
                                <span class="tm-badge"><?= $e($t('You are enrolled')) ?></span>
                            <?php endif; ?>
                            <?php if (in_array($c['id_course'], $inPlan, true)): ?>
                                <span class="tm-badge tm-badge--published"><?= $e($t('In your plan')) ?></span>
                            <?php else: ?>
                                <form method="post" action="index.php?r=lms/talentmarketplace/addplan" class="tm-inline">
                                    <input type="hidden" name="token" value="<?= $e($token) ?>"><?= \Plugin\TalentMarketplace\Support\Csrf::signatureField() ?>
                                    <input type="hidden" name="course_id" value="<?= (int)$c['id_course'] ?>">
                                    <input type="hidden" name="competence_id" value="<?= (int)$competenceId ?>">
                                    <input type="hidden" name="opportunity_id" value="<?= (int)$o['id'] ?>">
                                    <button type="submit" class="forma-button forma-button--border"><?= $e($t('Add to my development plan')) ?></button>
                                </form>
                            <?php endif; ?>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php endforeach; ?>
        </section>
    <?php endif; ?>

    <section class="tm-apply">
        <h3><?= $e($t('Your application')) ?></h3>
        <?php if ($application && $application['status'] !== 'withdrawn'): ?>
            <p><span class="tm-badge tm-badge--<?= $e($application['status']) ?>"><?= $e(ucfirst(Notifier::label($application['status']))) ?></span></p>
            <?php if ($events): ?>
                <ol class="tm-timeline">
                    <?php foreach ($events as $ev): ?>
                        <li><?= $e($ev['created_at']) ?>: <?= $e(ucfirst(Notifier::label((string)$ev['to_status']))) ?><?= $ev['note'] ? ' (' . $e($ev['note']) . ')' : '' ?></li>
                    <?php endforeach; ?>
                </ol>
            <?php endif; ?>
            <?php if (in_array($application['status'], ['submitted', 'in_review', 'shortlisted', 'selected'], true)): ?>
                <form method="post" action="index.php?r=lms/talentmarketplace/withdraw" onsubmit="return confirm('<?= $e($t('Withdraw this application?')) ?>');">
                    <input type="hidden" name="token" value="<?= $e($token) ?>"><?= \Plugin\TalentMarketplace\Support\Csrf::signatureField() ?>
                    <input type="hidden" name="application_id" value="<?= (int)$application['id'] ?>">
                    <button type="submit" class="forma-button forma-button--border"><?= $e($t('Withdraw my application')) ?></button>
                </form>
            <?php endif; ?>
        <?php elseif ($o['status'] !== 'published'): ?>
            <p class="tm-muted"><?= $e($t('This vacancy is no longer open.')) ?></p>
        <?php elseif (!$personal): ?>
            <p class="tm-muted"><?= $e($t('Allow the marketplace to use your skills first, then you can apply.')) ?></p>
        <?php else: ?>
            <form method="post" action="index.php?r=lms/talentmarketplace/apply" class="tm-form">
                <input type="hidden" name="token" value="<?= $e($token) ?>"><?= \Plugin\TalentMarketplace\Support\Csrf::signatureField() ?>
                <input type="hidden" name="id" value="<?= (int)$o['id'] ?>">
                <div class="tm-field">
                    <label for="tm-motivation"><?= $e($t('Why are you interested? (optional)')) ?></label>
                    <textarea id="tm-motivation" name="motivation" rows="4" maxlength="2000"></textarea>
                </div>
                <div class="tm-field">
                    <label><input type="checkbox" name="share_interests" value="1"> <?= $e($t('Also share my career interests with the reviewers')) ?></label>
                </div>
                <p class="tm-muted tm-small"><?= $e($t('Reviewers will see your name, how you match each requirement (verified, self-declared or not known) and what you write here. They will not see your CV file or contact details.')) ?></p>
                <button type="submit" class="forma-button forma-button--active"><?= $e($t('Apply')) ?></button>
            </form>
        <?php endif; ?>
    </section>
</div>
