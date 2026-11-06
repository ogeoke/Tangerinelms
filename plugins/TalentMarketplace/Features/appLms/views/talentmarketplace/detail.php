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
$status = [
    'met_verified' => [$t('Verified'), 'met_verified'],
    'met_self' => [$t('Self-declared'), 'met_self'],
    'gap' => [$t('To develop'), 'gap'],
    'unknown' => [$t('Not known yet'), 'unknown'],
    'none' => ['', 'none'],
];
$day = static function (?string $date): string {
    $time = $date ? strtotime($date) : false;

    return $time ? date('j M Y', $time) : '';
};
$m = $result['match'];
$tmTab = 'show';
echo getContentHeader($e($o['title']), [['label' => $t('Talent Marketplace'), 'url' => 'index.php?r=lms/talentmarketplace/show'], ['label' => $o['title'], 'url' => '#']], $e($o['role_name']));
include __DIR__ . '/_nav.php';
$open = $application && $application['status'] !== 'withdrawn';
$meta = [
    ['briefcase', $t('Company role'), $o['role_name']],
    ['users', $t('Places'), (int)($o['places_total'] - $o['places_taken']) . ' / ' . (int)$o['places_total']],
];
if ($o['start_date'] !== '') {
    $meta[] = ['calendar', $t('Starts'), $day($o['start_date'])];
}
if ($o['end_date'] !== '') {
    $meta[] = ['calendar', $t('Ends'), $day($o['end_date'])];
}
if ($o['apply_by'] !== '') {
    $meta[] = ['calendar', $t('Apply by'), $day($o['apply_by'])];
}
$icons = [
    'briefcase' => '<rect x="3" y="7" width="18" height="13" rx="2"/><path d="M8 7V5a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2M3 13h18"/>',
    'users' => '<circle cx="9" cy="8" r="3.5"/><path d="M2.5 20c0-3.6 2.9-6 6.5-6s6.5 2.4 6.5 6"/><path d="M16 4.6a3.5 3.5 0 0 1 0 6.8M18 14.4c2.2.7 3.5 2.6 3.5 5.6"/>',
    'calendar' => '<rect x="3" y="5" width="18" height="16" rx="2"/><path d="M8 3v4M16 3v4M3 10h18"/>',
];
?>
<div class="tm-page">
    <section class="tm-detail tm-vhead">
        <div class="tm-vhead-text">
            <?php if ($o['description'] !== ''): ?><div class="tm-rich"><?= Text::rich($o['description']) ?></div><?php endif; ?>
        </div>
        <dl class="tm-vmeta">
            <?php foreach ($meta as [$icon, $label, $value]): ?>
                <div class="tm-vmeta-item">
                    <svg viewBox="0 0 24 24" width="26" height="26" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><?= $icons[$icon] ?></svg>
                    <div><dt><?= $e($label) ?></dt><dd><?= $e($value) ?></dd></div>
                </div>
            <?php endforeach; ?>
        </dl>
    </section>

    <div class="tm-dgrid">
        <div class="tm-dmain">
            <?php if ($personal && $m !== null && $m['confirmed'] !== null): ?>
                <section class="tm-explain">
                    <h3><?= $e($t('How you match')) ?></h3>
                    <p class="tm-match-big">
                        <span class="tm-match-pct"><?= (int)$m['confirmed'] ?>%</span> <span class="tm-match-label"><?= $e($t('confirmed match')) ?></span>
                        <span class="tm-muted tm-small"><?= $e($t('Up to {p}% when unknown skills are confirmed.', ['{p}' => (int)$m['potential']])) ?></span>
                    </p>
                    <div class="tm-meter" role="img" aria-label="<?= $e($t('Confirmed match {c}%, up to {p}%', ['{c}' => (int)$m['confirmed'], '{p}' => (int)$m['potential']])) ?>">
                        <span class="tm-meter-confirmed" style="width: <?= (int)$m['confirmed'] ?>%"></span>
                        <span class="tm-meter-potential" style="width: <?= max(0, (int)$m['potential'] - (int)$m['confirmed']) ?>%"></span>
                    </div>
                    <p class="tm-explain-text"><?= $e($explanation['text']) ?></p>
                    <?php if ($explanation['ai']): ?><p class="tm-muted tm-small"><?= $e($t('AI-written summary. Match scores use fixed rules.')) ?></p><?php endif; ?>
                </section>
            <?php elseif (!$personal): ?>
                <div class="tm-flash tm-flash--warn">
                    <?= $e($t('Allow the marketplace to use your skills to see how you match.')) ?>
                    <a href="index.php?r=lms/talentmarketplace/show"><?= $e($t('Go to the vacancy list to allow it')) ?></a>
                </div>
            <?php endif; ?>

            <section class="tm-requirements-list">
                <h3><?= $e($t('What the role asks for')) ?></h3>
                <div class="tm-table-wrap tm-table-wrap--flat"><table class="tm-table tm-table--compact">
                    <thead><tr>
                        <th><?= $e($t('Skill')) ?></th>
                        <th><?= $e($t('Minimum')) ?></th>
                        <?php if ($personal): ?><th><?= $e($t('Evidence')) ?></th><?php endif; ?>
                    </tr></thead>
                    <tbody>
                    <?php foreach ($result['resolved'] as $r): ?>
                        <tr>
                            <td><?= $e($r['name']) ?><?= $r['importance'] === 'preferred' ? ' <span class="tm-muted">(' . $e($t('preferred')) . ')</span>' : '' ?></td>
                            <td><?= !empty($r['need']) ? $e($r['need']) : '<span class="tm-muted">-</span>' ?></td>
                            <?php if ($personal): ?>
                                <td><?php if ($status[$r['status']][0] !== ''): ?><span class="tm-pill tm-pill--<?= $e($status[$r['status']][1]) ?>"><?= $e($status[$r['status']][0]) ?></span><?php endif; ?></td>
                            <?php endif; ?>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table></div>
                <?php if ($personal): ?>
                    <p class="tm-muted tm-small"><?= $e($t('Unknown skills mean no information is available and are not counted against you.')) ?></p>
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
                                    <span class="tm-course-name"><?= $e($c['name']) ?><?= $c['code'] !== '' ? ' <span class="tm-muted">(' . $e($c['code']) . ')</span>' : '' ?><?= $c['retraining'] ? ' <span class="tm-muted">(' . $e($t('refresher')) . ')</span>' : '' ?></span>
                                    <?php if ($c['enrolment_status'] !== null): ?>
                                        <span class="tm-badge"><?= $e($t('You are enrolled')) ?></span>
                                    <?php endif; ?>
                                    <?php if (in_array($c['id_course'], $inPlan, true)): ?>
                                        <span class="tm-badge tm-badge--published"><?= $e($t('In your plan')) ?></span>
                                    <?php else: ?>
                                        <form method="post" action="index.php?r=lms/talentmarketplace/addplan" class="tm-inline tm-course-add">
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
        </div>

        <aside class="tm-dside">
            <section class="tm-apply">
                <h3><?= $e($t('Your application')) ?></h3>
                <?php if ($open): ?>
                    <p><span class="tm-status tm-status--<?= $e($application['status']) ?>"><?= $e(ucfirst(Notifier::label($application['status']))) ?></span></p>
                    <?php if ($events): ?>
                        <?php $currentIndex = count($events) - 1; $dayShown = ''; ?>
                        <ol class="tm-steps">
                            <?php foreach ($events as $n => $ev): ?>
                                <?php $stamp = $ev['created_at'] ? strtotime((string)$ev['created_at']) : false; $thisDay = $stamp ? date('j F Y', $stamp) : ''; ?>
                                <?php if ($thisDay !== $dayShown): $dayShown = $thisDay; ?><li class="tm-steps-day" aria-hidden="true"><?= $e($dayShown) ?></li><?php endif; ?>
                                <li class="tm-step<?= $n === $currentIndex ? ' is-current is-last' : '' ?><?= $n === 0 ? ' is-first' : '' ?>">
                                    <span class="tm-step-dot" aria-hidden="true"></span>
                                    <time class="tm-step-time"><?= $e($stamp ? date('H:i', $stamp) : '') ?></time>
                                    <span class="tm-step-what"><?= $e(ucfirst(Notifier::label((string)$ev['to_status']))) ?></span>
                                    <?php if ($ev['note']): ?><span class="tm-step-note"><?= $e($ev['note']) ?></span><?php endif; ?>
                                </li>
                            <?php endforeach; ?>
                        </ol>
                    <?php endif; ?>
                    <?php if (in_array($application['status'], ['submitted', 'in_review', 'shortlisted', 'selected'], true)): ?>
                        <form method="post" action="index.php?r=lms/talentmarketplace/withdraw" class="tm-app-withdraw" onsubmit="return confirm('<?= $e($t('Withdraw this application?')) ?>');">
                            <input type="hidden" name="token" value="<?= $e($token) ?>"><?= \Plugin\TalentMarketplace\Support\Csrf::signatureField() ?>
                            <input type="hidden" name="application_id" value="<?= (int)$application['id'] ?>">
                            <button type="submit" class="forma-button forma-button--border"><?= $e($t('Withdraw application')) ?></button>
                        </form>
                    <?php endif; ?>
                <?php elseif ($o['status'] !== 'published'): ?>
                    <p class="tm-muted"><?= $e($t('This vacancy is no longer open.')) ?></p>
                <?php elseif (!$personal): ?>
                    <p class="tm-muted"><?= $e($t('Allow the marketplace to use your skills first, then you can apply.')) ?></p>
                <?php else: ?>
                    <form method="post" action="index.php?r=lms/talentmarketplace/apply" class="tm-apply-form">
                        <input type="hidden" name="token" value="<?= $e($token) ?>"><?= \Plugin\TalentMarketplace\Support\Csrf::signatureField() ?>
                        <input type="hidden" name="id" value="<?= (int)$o['id'] ?>">
                        <div class="tm-apply-box">
                            <label for="tm-motivation" class="tm-apply-label"><?= $e($t('Why are you interested?')) ?> <span class="tm-optional"><?= $e($t('Optional')) ?></span></label>
                            <textarea id="tm-motivation" name="motivation" rows="5" maxlength="2000" placeholder="<?= $e($t('Tell reviewers about your interest in this role...')) ?>"></textarea>
                            <label class="tm-check-row"><input type="checkbox" name="share_interests" value="1"> <span><?= $e($t('Also share my career interests with the reviewers')) ?></span></label>
                            <div class="tm-privacy">
                                <svg viewBox="0 0 24 24" width="22" height="22" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="M12 3l7 3v5c0 4.5-3 8-7 10-4-2-7-5.5-7-10V6l7-3z"/><path d="M9 12l2 2 4-4"/></svg>
                                <span><?= $e($t('Reviewers see your name, skills match and what you write here. They do not see your CV file or contact details.')) ?></span>
                            </div>
                        </div>
                        <button type="submit" class="forma-button forma-button--active"><?= $e($t('Apply')) ?></button>
                    </form>
                <?php endif; ?>
            </section>
        </aside>
    </div>
</div>
