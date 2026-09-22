<?php
defined('IN_FORMA') or exit('Direct access is forbidden.');
include __DIR__ . '/partials/_page-open.php';
?>
<div class="gmf-grid gmf-grid--sidebar">
    <section>
        <div class="gmf-filters"><input type="search" placeholder="Search learners&hellip;" aria-label="Search learners"></div>
        <div class="gmf-table-wrap">
            <table class="gmf-table">
                <thead><tr><th>Learner</th><th>Level</th><th>XP</th><th>Streak</th><th></th></tr></thead>
                <tbody>
                <?php foreach ($learners as $row): ?>
                    <tr class="<?= $selected && $selected['id'] === $row['id'] ? 'is-you' : '' ?>">
                        <td data-label="Learner"><span class="gmf-avatar"><?= gmf_e($row['initials']) ?></span> <?= gmf_e($row['name']) ?><br><span class="gmf-muted" style="font-size:11.5px;"><?= gmf_e($row['department']) ?></span></td>
                        <td data-label="Level">Lvl <?= (int)$row['level']['number'] ?></td>
                        <td data-label="XP"><?= number_format($row['xp']) ?> XP</td>
                        <td data-label="Streak"><?= (int)$row['streak'] ?>d</td>
                        <td data-label=""><a class="gmf-btn gmf-btn--ghost gmf-btn--sm" href="index.php?r=adm/gamification/learners&id=<?= (int)$row['id'] ?>">View</a></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </section>

    <aside>
    <?php if (!$selected): ?>
        <?php gmf_empty_state('user-search', 'Select a learner', 'Choose a learner from the list to view their profile.'); ?>
    <?php else: $level = $selected['level']; $next = \Plugin\Gamification\Support\GamificationMockData::nextLevel($level); $pct = $next ? min(100, round((($selected['xp'] - $level['min_xp']) / max(1, $next['min_xp'] - $level['min_xp'])) * 100)) : 100; ?>
        <div class="gmf-card">
            <div class="gmf-profile-head">
                <span class="gmf-avatar"><?= gmf_e($selected['initials']) ?></span>
                <div><h2><?= gmf_e($selected['name']) ?></h2><p><?= gmf_e($selected['department']) ?> &middot; Rank #<?= (int)$selected['rank'] ?></p></div>
            </div>
            <div class="gmf-progress"><div class="gmf-progress__bar" style="width:<?= $pct ?>%"></div></div>
            <div class="gmf-progress__label"><span>Lvl <?= (int)$level['number'] ?> &mdash; <?= gmf_e($level['name']) ?></span><span><?= number_format($selected['xp']) ?> XP<?= $next ? ' / ' . number_format($next['min_xp']) . ' XP' : ' (max level)' ?></span></div>

            <div class="gmf-grid gmf-grid--2" style="margin-top:16px;">
                <div class="gmf-metric-card"><div class="gmf-metric-card__label">Streak</div><div class="gmf-metric-card__value"><?= (int)$selected['streak'] ?>d</div><div class="gmf-metric-card__foot">Longest: <?= (int)$selected['longest_streak'] ?>d</div></div>
                <div class="gmf-metric-card"><div class="gmf-metric-card__label">Badges</div><div class="gmf-metric-card__value"><?= (int)$selected['badges'] ?></div></div>
            </div>

            <h4 style="margin:18px 0 8px;">Badges</h4>
            <div class="gmf-grid gmf-grid--4">
                <?php foreach (array_filter($badges, static fn($b) => $b['earned']) as $badge): ?>
                    <div class="gmf-badge-card" style="padding:10px;"><span class="gmf-badge-card__icon" style="width:38px;height:38px;margin-bottom:4px;"><i data-lucide="<?= gmf_e($badge['icon']) ?>" aria-hidden="true" style="width:18px;height:18px;"></i></span><div style="font-size:11px;font-weight:700;"><?= gmf_e($badge['name']) ?></div></div>
                <?php endforeach; ?>
            </div>

            <h4 style="margin:18px 0 8px;">Achievement Progress</h4>
            <?php foreach (array_slice($achievements, 0, 3) as $a): $pctA = $a['target'] ? min(100, round(($a['current'] / $a['target']) * 100)) : 0; ?>
                <div style="margin-bottom:10px;">
                    <div class="gmf-progress__label"><span><?= gmf_e($a['name']) ?></span><span><?= (int)$a['current'] ?> / <?= (int)$a['target'] ?></span></div>
                    <div class="gmf-progress gmf-progress--sm"><div class="gmf-progress__bar" style="width:<?= $pctA ?>%"></div></div>
                </div>
            <?php endforeach; ?>

            <h4 style="margin:18px 0 8px;">Recent XP Transactions</h4>
            <div class="gmf-table-wrap">
                <table class="gmf-table">
                    <thead><tr><th>Reward</th><th>Source</th><th>Date</th></tr></thead>
                    <tbody>
                    <?php foreach (array_slice($transactions, 0, 4) as $t): ?>
                        <tr><td data-label="Reward"><?= gmf_e($t['reward']) ?></td><td data-label="Source"><?= gmf_e($t['source']) ?></td><td data-label="Date"><?= gmf_e($t['at']) ?></td></tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <div class="gmf-grid gmf-grid--2" style="margin-top:18px;">
                <button type="button" class="gmf-btn" data-gmf-open-modal="gmf-modal-award-xp"><i data-lucide="plus-circle" aria-hidden="true"></i> Award XP</button>
                <button type="button" class="gmf-btn gmf-btn--outline" data-gmf-open-modal="gmf-modal-deduct-xp"><i data-lucide="minus-circle" aria-hidden="true"></i> Deduct XP</button>
                <button type="button" class="gmf-btn gmf-btn--outline" data-gmf-open-modal="gmf-modal-award-badge"><i data-lucide="medal" aria-hidden="true"></i> Award Badge</button>
                <button type="button" class="gmf-btn gmf-btn--outline" data-gmf-open-modal="gmf-modal-revoke-badge"><i data-lucide="shield-off" aria-hidden="true"></i> Revoke Badge</button>
                <button type="button" class="gmf-btn gmf-btn--outline" data-gmf-open-modal="gmf-modal-award-achievement"><i data-lucide="trophy" aria-hidden="true"></i> Award Achievement</button>
                <button type="button" class="gmf-btn gmf-btn--outline" data-gmf-open-modal="gmf-modal-revoke-achievement"><i data-lucide="octagon-x" aria-hidden="true"></i> Revoke Achievement</button>
            </div>
        </div>

        <?php
        $adjustments = [
            'gmf-modal-award-xp' => ['Award XP', 'Award XP recorded', ['label' => 'Amount', 'type' => 'number', 'value' => '100']],
            'gmf-modal-deduct-xp' => ['Deduct XP', 'XP deduction recorded', ['label' => 'Amount', 'type' => 'number', 'value' => '100']],
            'gmf-modal-award-badge' => ['Award Badge', 'Badge award recorded', ['label' => 'Badge', 'type' => 'select', 'options' => array_column($badges, 'name')]],
            'gmf-modal-revoke-badge' => ['Revoke Badge', 'Badge revocation recorded', ['label' => 'Badge', 'type' => 'select', 'options' => array_column(array_filter($badges, static fn($b) => $b['earned']), 'name')]],
            'gmf-modal-award-achievement' => ['Award Achievement', 'Achievement award recorded', ['label' => 'Achievement', 'type' => 'select', 'options' => array_column($achievements, 'name')]],
            'gmf-modal-revoke-achievement' => ['Revoke Achievement', 'Achievement revocation recorded', ['label' => 'Achievement', 'type' => 'select', 'options' => array_column($achievements, 'name')]],
        ];
        foreach ($adjustments as $modalId => [$title, $actionLabel, $field]):
            gmf_modal_open($modalId, $title . ': ' . $selected['name'], 'A reason is required for every manual adjustment.');
            ?>
            <form data-gmf-adjust-form data-gmf-adjust-action="<?= gmf_e($actionLabel) ?>">
                <div class="gmf-field">
                    <label><?= gmf_e($field['label']) ?></label>
                    <?php if ($field['type'] === 'select'): ?>
                        <select name="target"><?php foreach ($field['options'] as $opt): ?><option><?= gmf_e($opt) ?></option><?php endforeach; ?></select>
                    <?php else: ?>
                        <input type="number" name="target" min="0" step="10" value="<?= gmf_e($field['value']) ?>">
                    <?php endif; ?>
                </div>
                <div class="gmf-field"><label>Reason <span style="color:var(--gmf-danger);">*</span></label><textarea name="reason" rows="2" required placeholder="Required &mdash; explain why this adjustment is being made"></textarea></div>
                <div class="gmf-modal__foot" style="padding:16px 0 0;border-top:none;">
                    <button type="button" class="gmf-btn gmf-btn--ghost" data-gmf-close-modal>Cancel</button>
                    <button class="gmf-btn" type="submit">Confirm</button>
                </div>
            </form>
            <?php gmf_modal_close(); ?>
        <?php endforeach; ?>
    <?php endif; ?>
    </aside>
</div>
<?php include __DIR__ . '/partials/_page-close.php'; ?>
