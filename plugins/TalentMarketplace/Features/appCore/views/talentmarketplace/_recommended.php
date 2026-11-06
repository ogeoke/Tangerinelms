<?php
defined('IN_TANGERINE365') or exit('Direct access is forbidden');
/**
 * The panel of recommended employees, on the applications page and on the vacancy form.
 * In: $vacancy, $recommended, $invited [id_user => date], $filters, $departments, $canInvite, $token, $panelRoute ('applicants' | 'edit')
 */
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
$canInvite = $vacancy['status'] === 'published' && checkPerm('review', true, 'talentmarketplace', 'framework');
$filterActive = !empty($filters['min_confirmed']) || !empty($filters['only_verified']) || !empty($filters['department']);
?>
<section class="tm-card tm-recommended">
    <h3><?= $e($t('Recommended employees')) ?></h3>
    <p class="tm-hint"><?= $e($t('Employees of your company who have the skills this vacancy asks for. The match uses what the LMS holds and, only for employees who allowed it, their own skills. Nobody who holds the role or has applied is listed.')) ?></p>
    <form method="get" action="index.php" class="tm-filter tm-recommended-filter">
        <input type="hidden" name="r" value="adm/talentmarketplace/<?= $e($panelRoute) ?>">
        <input type="hidden" name="id" value="<?= (int)$vacancy['id'] ?>">
        <label for="tm-rec-min"><?= $e($t('Confirmed match of at least')) ?></label>
        <select id="tm-rec-min" name="min_confirmed">
            <?php foreach ([0 => $t('Any'), 30 => '30%', 50 => '50%', 70 => '70%', 90 => '90%'] as $v => $label): ?>
                <option value="<?= (int)$v ?>"<?= (int)($filters['min_confirmed'] ?? 0) === $v ? ' selected' : '' ?>><?= $e($label) ?></option>
            <?php endforeach; ?>
        </select>
        <?php if ($departments): ?>
            <label for="tm-rec-dept"><?= $e($t('Department')) ?></label>
            <select id="tm-rec-dept" name="department">
                <option value="0"><?= $e($t('All departments')) ?></option>
                <?php foreach ($departments as $d): ?>
                    <option value="<?= (int)$d['id'] ?>"<?= (int)($filters['department'] ?? 0) === $d['id'] ? ' selected' : '' ?>><?= $e($d['name']) ?></option>
                <?php endforeach; ?>
            </select>
        <?php endif; ?>
        <label class="tm-check"><input type="checkbox" name="only_verified" value="1"<?= !empty($filters['only_verified']) ? ' checked' : '' ?>> <?= $e($t('Only people whose skills are all confirmed by the LMS')) ?></label>
        <button type="submit" class="forma-button forma-button--border"><?= $e($t('Apply filters')) ?></button>
        <?php if ($filterActive): ?><a href="index.php?r=adm/talentmarketplace/<?= $e($panelRoute) ?>&amp;id=<?= (int)$vacancy['id'] ?>"><?= $e($t('Clear filters')) ?></a><?php endif; ?>
    </form>
    <?php if (!$recommended): ?>
        <p class="tm-empty"><?= $e($filterActive ? $t('Nobody matches these filters.') : $t('No employee with a matching skill was found.')) ?></p>
    <?php endif; ?>
    <?php foreach ($recommended as $r): ?>
        <?php $when = $invited[$r['person']['id']] ?? null; ?>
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
            <?php if ($when !== null): ?>
                <span class="tm-badge tm-badge--invited"><?= $e($t('Invited on {date}', ['{date}' => date('j M Y', (int)strtotime($when))])) ?></span>
            <?php elseif ($canInvite): ?>
                <form method="post" action="index.php?r=adm/talentmarketplace/invite">
                    <input type="hidden" name="token" value="<?= $e($token) ?>"><?= \Plugin\TalentMarketplace\Support\Csrf::signatureField() ?>
                    <input type="hidden" name="id" value="<?= (int)$vacancy['id'] ?>">
                    <input type="hidden" name="user_id" value="<?= (int)$r['person']['id'] ?>">
                    <button type="submit" class="forma-button forma-button--border"><?= $e($t('Invite to apply')) ?></button>
                </form>
            <?php else: ?>
                <span class="tm-muted"><?= $e($t('Publish the vacancy to invite')) ?></span>
            <?php endif; ?>
        </div>
    <?php endforeach; ?>
</section>
