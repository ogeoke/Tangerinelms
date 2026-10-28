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
$initials = static function (string $name): string {
    $parts = preg_split('/\s+/u', trim($name)) ?: [];
    $out = '';
    foreach (array_slice(array_filter($parts), 0, 2) as $p) {
        $out .= mb_strtoupper(mb_substr($p, 0, 1, 'UTF-8'), 'UTF-8');
    }

    return $out !== '' ? $out : '?';
};
$tmTab = 'show';
echo getContentHeader($e($vacancy['title']), [['label' => $t('Talent Marketplace'), 'url' => 'index.php?r=adm/talentmarketplace/show'], ['label' => $t('Applications'), 'url' => '#']], $t('Applications for {role}', ['{role}' => $vacancy['role_name']]));
include __DIR__ . '/_nav.php';
?>
<div class="tm-page">
    <p class="tm-summary tm-places">
        <?= $e($t('Places filled')) ?>: <strong><?= (int)$vacancy['places_taken'] ?> / <?= (int)$vacancy['places_total'] ?></strong>
        <?php foreach ($counts as $status => $n): ?>
            <?php if ($n > 0): ?><span class="tm-badge tm-badge--<?= $e($status) ?>"><?= $e(ucfirst(Notifier::label($status))) ?>: <?= (int)$n ?></span><?php endif; ?>
        <?php endforeach; ?>
    </p>
    <div class="tm-info" role="note">
        <svg viewBox="0 0 24 24" width="18" height="18" aria-hidden="true" fill="currentColor"><circle cx="12" cy="12" r="10"/><path d="M12 11v6M12 7.5v.01" stroke="#fff" stroke-width="2.2" stroke-linecap="round" fill="none"/></svg>
        <span><?= $e($t('Selection does not change company roles or any permission. To give the role, use Company Roles.')) ?></span>
        <a href="index.php?r=adm/functionalroles/show"><?= $e($t('Go to Company Roles')) ?> &rsaquo;</a>
    </div>

    <?php if ($vacancy['status'] === 'published'): ?>
        <section class="tm-card tm-recommended">
            <h3><?= $e($t('Recommended employees')) ?></h3>
            <p class="tm-hint"><?= $e($t('Employees of your company who have the skills this vacancy asks for. The match uses what the LMS holds and, only for employees who allowed it, their own skills. Nobody who holds the role or has applied is listed.')) ?></p>
            <?php if (!$recommended): ?>
                <p class="tm-empty"><?= $e($t('No employee with a matching skill was found.')) ?></p>
            <?php endif; ?>
            <?php foreach ($recommended as $r): ?>
                <div class="tm-recommended-row">
                    <span class="tm-avatar" aria-hidden="true"><?= $e($initials($r['person']['name'])) ?></span>
                    <div class="tm-applicant-who">
                        <strong><?= $e($r['person']['name']) ?></strong>
                        <span class="tm-muted"><?= $e($r['person']['userid']) ?></span>
                    </div>
                    <p class="tm-match-figure"><strong><?= (int)$r['match']['confirmed'] ?>% <?= $e($t('confirmed')) ?></strong>, <?= $e($t('up to')) ?> <strong><?= (int)$r['match']['potential'] ?>%</strong></p>
                    <div class="tm-recommended-skills">
                        <?php foreach ($r['resolved'] as $q): ?>
                            <span class="tm-pill tm-pill--<?= $e($q['status']) ?>"><?= $e($q['name']) ?>: <?= $e($evidence[$q['status']] ?? $q['status']) ?></span>
                        <?php endforeach; ?>
                    </div>
                    <form method="post" action="index.php?r=adm/talentmarketplace/invite">
                        <input type="hidden" name="token" value="<?= $e($token) ?>"><?= \Plugin\TalentMarketplace\Support\Csrf::signatureField() ?>
                        <input type="hidden" name="id" value="<?= (int)$vacancy['id'] ?>">
                        <input type="hidden" name="user_id" value="<?= (int)$r['person']['id'] ?>">
                        <button type="submit" class="forma-button forma-button--border"><?= $e($t('Invite to apply')) ?></button>
                    </form>
                </div>
            <?php endforeach; ?>
        </section>
    <?php endif; ?>

    <?php if (!$applications): ?>
        <p class="tm-empty"><?= $e($t('Nobody has applied yet.')) ?></p>
    <?php endif; ?>

    <?php foreach ($applications as $a): ?>
        <?php
        $s = $a['snapshot'];
        $events = $a['events'];
        $currentIndex = count($events) - 1;
        $chips = [];
        if (is_array($a['interests'])) {
            foreach (['desired_role', 'desired_department'] as $k) {
                if (trim((string)($a['interests'][$k] ?? '')) !== '') {
                    $chips[] = trim((string)$a['interests'][$k]);
                }
            }
        }
        $hasLeft = ($s && $s['confirmed'] !== null) || ($a['motivation'] !== null && $a['motivation'] !== '') || $chips;
        ?>
        <article class="tm-card tm-applicant">
            <header class="tm-applicant-head">
                <span class="tm-avatar" aria-hidden="true"><?= $e($initials($a['person']['name'])) ?></span>
                <div class="tm-applicant-who">
                    <strong><?= $e($a['person']['name']) ?></strong>
                    <span class="tm-muted"><?= $e($a['person']['userid']) ?></span>
                </div>
                <span class="tm-status tm-status--<?= $e($a['status']) ?>">
                    <?php if ($a['status'] === 'selected'): ?>
                        <svg viewBox="0 0 24 24" width="18" height="18" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10" fill="currentColor" stroke="none"/><path d="M8 12.5l3 3 5-6" stroke="#fff"/></svg>
                    <?php endif; ?>
                    <?= $e(ucfirst(Notifier::label($a['status']))) ?>
                </span>
            </header>

            <div class="tm-app-body tm-applicant-body">
                <section class="tm-applicant-left">
                    <?php if ($s && $s['confirmed'] !== null): ?>
                        <h3><?= $e($t('Skills match')) ?></h3>
                        <p class="tm-hint tm-match-when"><?= $e($t('At application')) ?></p>
                        <p class="tm-match-figure"><strong><?= (int)$s['confirmed'] ?>% <?= $e($t('confirmed')) ?></strong>, <?= $e($t('up to')) ?> <strong><?= (int)$s['potential'] ?>%</strong></p>
                        <div class="tm-table-wrap tm-table-wrap--flat"><table class="tm-table tm-table--compact">
                            <thead><tr><th><?= $e($t('Skill')) ?></th><th><?= $e($t('Evidence')) ?></th></tr></thead>
                            <tbody>
                            <?php foreach ($s['requirements'] as $r): ?>
                                <tr>
                                    <td><?= $e($r['name']) ?><?= $r['importance'] === 'preferred' ? ' <span class="tm-muted">(' . $e($t('preferred')) . ')</span>' : '' ?></td>
                                    <td><span class="tm-pill tm-pill--<?= $e($r['status']) ?>"><?= $e($evidence[$r['status']] ?? $r['status']) ?></span></td>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table></div>
                    <?php endif; ?>

                    <?php if ($a['motivation'] !== null && $a['motivation'] !== ''): ?>
                        <h3 class="tm-sub"><?= $e($t('Application statement')) ?></h3>
                        <p class="tm-motivation"><?= nl2br($e($a['motivation'])) ?></p>
                    <?php endif; ?>

                    <?php if ($chips): ?>
                        <div class="tm-chips">
                            <strong><?= $e($t('Shared career interests')) ?></strong>
                            <?php foreach ($chips as $chip): ?><span class="tm-chip"><?= $e($chip) ?></span><?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                    <?php if (!$hasLeft): ?><p class="tm-muted"><?= $e($t('The employee did not share a match or a statement.')) ?></p><?php endif; ?>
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

            <?php if ($a['moves']): ?>
                <form method="post" action="index.php?r=adm/talentmarketplace/review" class="tm-decide tm-decide--bar">
                    <input type="hidden" name="token" value="<?= $e($token) ?>"><?= \Plugin\TalentMarketplace\Support\Csrf::signatureField() ?>
                    <input type="hidden" name="application_id" value="<?= (int)$a['id'] ?>">
                    <label class="tm-decide-label" for="tm-note-<?= (int)$a['id'] ?>"><?= $e($t('Note for the employee')) ?> <span class="tm-optional"><?= $e($t('Optional')) ?></span></label>
                    <div class="tm-decide-row">
                        <input id="tm-note-<?= (int)$a['id'] ?>" type="text" name="note" maxlength="500" placeholder="<?= $e($t('Add a note about your decision...')) ?>">
                        <?php foreach ($a['moves'] as $to): ?>
                            <button type="submit" name="to" value="<?= $e($to) ?>" class="forma-button <?= $to === 'selected' ? 'forma-button--active' : 'forma-button--border' ?>"><?= $e(ucfirst(Notifier::label($to))) ?></button>
                        <?php endforeach; ?>
                    </div>
                </form>
            <?php endif; ?>
        </article>
    <?php endforeach; ?>
</div>
