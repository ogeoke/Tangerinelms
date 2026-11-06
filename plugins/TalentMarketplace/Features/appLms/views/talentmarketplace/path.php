<?php
defined('IN_TANGERINE365') or exit('Direct access is forbidden');
use Plugin\TalentMarketplace\Support\Csrf;
use Plugin\TalentMarketplace\Support\Text;

$t = static function (string $s, array $v = []): string {
    return Text::t($s, $v);
};
$e = static function ($v): string {
    return Text::h($v);
};
// the LMS course enrolment status: 0 subscribed, 1 in progress, 2 completed
$progress = [0 => $t('Enrolled'), 1 => $t('In progress'), 2 => $t('Completed')];
$why = ['gap' => $t('To develop'), 'unknown' => $t('Not shown yet'), 'met_self' => $t('Self-declared, not confirmed')];
$tmTab = 'path';
echo getContentHeader($t('Path to a role'), [['label' => $t('Talent Marketplace'), 'url' => 'index.php?r=lms/talentmarketplace/show'], ['label' => $t('Path to a role'), 'url' => '#']], $t('The courses that take you from where you are to a company role.'));
include __DIR__ . '/_nav.php';
?>
<div class="tm-page">
    <form method="get" action="index.php" class="tm-filter">
        <input type="hidden" name="r" value="lms/talentmarketplace/path">
        <label for="tm-path-role"><?= $e($t('I want to work towards')) ?></label>
        <select id="tm-path-role" name="role" onchange="this.form.submit()">
            <option value="0"><?= $e($t('Choose a company role')) ?></option>
            <?php foreach ($roles as $r): ?><option value="<?= (int)$r['id'] ?>"<?= $lpath && $lpath['role']['id'] === $r['id'] ? ' selected' : '' ?>><?= $e($r['name']) ?></option><?php endforeach; ?>
        </select>
        <noscript><button type="submit" class="forma-button forma-button--border"><?= $e($t('Show')) ?></button></noscript>
    </form>

    <?php if ($lpath === null): ?>
        <p class="tm-empty"><?= $e($t('Choose a role to see the courses that lead to it.')) ?></p>
    <?php else: ?>
        <section class="tm-card">
            <h3><?= $e($lpath['role']['name']) ?></h3>
            <?php if ($lpath['total'] === 0): ?>
                <p class="tm-muted"><?= $e($t('This role has no competences set in Company Roles yet, so there is no path to show.')) ?></p>
            <?php else: ?>
                <p class="tm-match-figure"><?= $e($t('You already show {covered} of the {total} competences of this role.', ['{covered}' => $lpath['covered'], '{total}' => $lpath['total']])) ?>
                    <?php if ($lpath['match']['confirmed'] !== null): ?> <strong><?= (int)$lpath['match']['confirmed'] ?>% <?= $e($t('confirmed')) ?></strong><?php endif; ?></p>
                <?php if (!$lpath['steps'] && !$lpath['no_course']): ?>
                    <p class="tm-flash tm-flash--ok"><?= $e($t('You already meet every competence of this role.')) ?></p>
                <?php endif; ?>
                <ol class="tm-path">
                    <?php foreach ($lpath['steps'] as $n => $s): ?>
                        <li class="tm-path-step">
                            <strong><?= (int)($n + 1) ?>. <?= $e($s['competence']) ?></strong>
                            <span class="tm-pill tm-pill--<?= $e($s['status']) ?>"><?= $e($why[$s['status']] ?? $s['status']) ?></span>
                            <ul class="tm-path-courses">
                                <?php foreach ($s['courses'] as $c): ?>
                                    <li>
                                        <?= $e($c['name']) ?><?= $c['code'] !== '' ? ' <span class="tm-muted">(' . $e($c['code']) . ')</span>' : '' ?>
                                        <span class="tm-muted"> - <?= $c['enrolment_status'] === null ? $e($t('Not enrolled yet')) : $e($progress[$c['enrolment_status']] ?? $t('Enrolled')) ?></span>
                                        <?php if ($c['in_plan']): ?>
                                            <span class="tm-badge"><?= $e($t('In my plan')) ?></span>
                                        <?php elseif ($c['enrolment_status'] !== 2): ?>
                                            <form method="post" action="index.php?r=lms/talentmarketplace/addplan" class="tm-inline">
                                                <input type="hidden" name="token" value="<?= $e($token) ?>"><?= Csrf::signatureField() ?>
                                                <input type="hidden" name="course_id" value="<?= (int)$c['id_course'] ?>">
                                                <input type="hidden" name="competence_id" value="<?= (int)$s['competence_id'] ?>">
                                                <button type="submit" class="forma-button forma-button--border"><?= $e($t('Add to my plan')) ?></button>
                                            </form>
                                        <?php endif; ?>
                                    </li>
                                <?php endforeach; ?>
                            </ul>
                        </li>
                    <?php endforeach; ?>
                </ol>
                <?php if ($lpath['no_course']): ?>
                    <p class="tm-muted tm-small"><?= $e($t('No course is linked yet for: {names}. Ask your administrator.', ['{names}' => implode(', ', $lpath['no_course'])])) ?></p>
                <?php endif; ?>
                <?php if ($lpath['steps']): ?>
                    <form method="post" action="index.php?r=lms/talentmarketplace/addpath">
                        <input type="hidden" name="token" value="<?= $e($token) ?>"><?= Csrf::signatureField() ?>
                        <input type="hidden" name="role" value="<?= (int)$lpath['role']['id'] ?>">
                        <button type="submit" class="forma-button forma-button--active"><?= $e($t('Add the whole path to my plan')) ?></button>
                    </form>
                    <p class="tm-muted tm-small"><?= $e($t('Adding a course here does not enrol you. If the course allows it, you can enrol yourself from the course catalogue; otherwise your administrator will enrol you.')) ?></p>
                <?php endif; ?>
            <?php endif; ?>
        </section>
    <?php endif; ?>
</div>
