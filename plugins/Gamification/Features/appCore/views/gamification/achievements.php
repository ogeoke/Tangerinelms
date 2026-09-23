<?php
defined('IN_FORMA') or exit('Direct access is forbidden.');
include __DIR__ . '/partials/_page-open.php';
?>
<?php
$gmfStats = $achievementSummary;
$gmfStatsLabel = 'Achievement summary';
include __DIR__ . '/partials/_stat-cards.php';

$achievementCount = count($achievements);
?>
<section class="gmf-card gmf-manage-card" aria-labelledby="gmf-achievements-title">
    <div class="gmf-card__header gmf-manage-card__header">
        <div>
            <h3 id="gmf-achievements-title">Achievements</h3>
            <p>Milestones learners work towards. A badge can be attached as the collectible.</p>
        </div>
        <div class="gmf-manage-card__tools">
            <label class="gmf-search-field">
                <i data-lucide="search" aria-hidden="true"></i>
                <input type="search" id="gmf-achievements-search" placeholder="Search achievements&hellip;" aria-label="Search achievements" autocomplete="off">
            </label>
            <select id="gmf-achievements-status" class="gmf-manage-card__filter" aria-label="Filter by status">
                <option value="">All statuses</option>
                <option value="active">Active</option>
                <option value="disabled">Disabled</option>
            </select>
            <button type="button" class="gmf-btn" data-gmf-open-modal="gmf-modal-achievement"><i data-lucide="plus" aria-hidden="true"></i> Create Achievement</button>
        </div>
    </div>

    <div class="gmf-table-wrap" data-gmf-achievements-wrap>
        <table class="gmf-table gmf-achievements-table" data-gmf-achievements-table data-per-page="<?= (int)$achievementsPerPage ?>">
            <colgroup>
                <col class="gmf-achievements-col--name">
                <col class="gmf-achievements-col--target">
                <col class="gmf-achievements-col--reward">
                <col class="gmf-achievements-col--badge">
                <col class="gmf-achievements-col--unlocked">
                <col class="gmf-achievements-col--status">
                <col class="gmf-table__actions-col">
            </colgroup>
            <thead>
            <tr>
                <th scope="col">Achievement</th>
                <th scope="col">Target</th>
                <th scope="col">Reward</th>
                <th scope="col">Badge</th>
                <th scope="col">Learners Unlocked</th>
                <th scope="col">Status</th>
                <th scope="col" class="gmf-table__actions-col">Actions</th>
            </tr>
            </thead>
            <tbody>
            <?php foreach ($achievements as $a): ?>
                <?php
                $active = $a['status'] === 'Active';
                $badge = $a['badge'] !== null ? ($badgesByName[$a['badge']] ?? null) : null;
                ?>
                <tr data-gmf-achievement-row
                    data-status="<?= $active ? 'active' : 'disabled' ?>"
                    data-search="<?= gmf_e(strtolower(implode(' ', [$a['name'], $a['description'], (string)$a['badge'], $a['target_unit']]))) ?>"
                    data-gmf-achievement-config="<?= gmf_e(json_encode(['id' => $a['id'], 'name' => $a['name'], 'description' => $a['description'], 'target' => $a['target'], 'xp_reward' => $a['xp_reward'], 'badge' => $a['badge'], 'active' => $active])) ?>">
                    <td data-label="Achievement">
                        <div class="gmf-icon-cell">
                            <span class="gmf-icon-cell__icon gmf-pastel-<?= gmf_e($a['tone']) ?>"><i data-lucide="<?= gmf_e($a['icon']) ?>" aria-hidden="true"></i></span>
                            <div class="gmf-cell-stack">
                                <strong><?= gmf_e($a['name']) ?></strong>
                                <span><?= gmf_e($a['description']) ?></span>
                            </div>
                        </div>
                    </td>
                    <td data-label="Target"><div class="gmf-cell-stack gmf-cell-stack--figure"><strong><?= number_format($a['target']) ?></strong><span><?= gmf_e($a['target_unit']) ?></span></div></td>
                    <td data-label="Reward" class="gmf-cell-figure">+<?= gmf_e(\Plugin\Gamification\Support\GamificationMockData::formatXp($a['xp_reward'])) ?></td>
                    <td data-label="Badge">
                        <?php if ($badge): ?>
                            <div class="gmf-icon-cell gmf-achievement-badge">
                                <span class="gmf-achievement-badge__icon gmf-pastel-<?= gmf_e($badge['tone']) ?>"><i data-lucide="<?= gmf_e($badge['icon']) ?>" aria-hidden="true"></i></span>
                                <span><?= gmf_e($badge['name']) ?></span>
                            </div>
                        <?php else: ?>
                            <span class="gmf-muted" aria-label="No badge">&mdash;</span>
                        <?php endif; ?>
                    </td>
                    <td data-label="Learners Unlocked"><div class="gmf-cell-stack"><strong><?= number_format($a['unlocked_count']) ?></strong><span><?= (int)$a['unlocked_pct'] ?>% of learners</span></div></td>
                    <td data-label="Status"><span class="gmf-chip gmf-chip--dot <?= gmf_status_class($a['status']) ?>" data-gmf-achievement-status-pill><?= gmf_e($a['status']) ?></span></td>
                    <td data-label="Actions" class="gmf-table__actions-col">
                        <div class="gmf-table-actions">
                            <button type="button" class="gmf-btn gmf-btn--ghost gmf-btn--sm" data-gmf-open-modal="gmf-modal-achievement" aria-label="Edit <?= gmf_e($a['name']) ?>">Edit</button>
                            <div class="gmf-row-menu-wrap">
                                <button type="button" class="gmf-btn gmf-btn--ghost gmf-btn--sm gmf-btn--icon" data-gmf-row-menu-trigger aria-haspopup="true" aria-expanded="false" aria-label="More actions for <?= gmf_e($a['name']) ?>"><i data-lucide="ellipsis-vertical" aria-hidden="true"></i></button>
                                <ul class="dropdown-menu gmf-row-menu" role="menu" aria-label="More actions for <?= gmf_e($a['name']) ?>">
                                    <li role="none">
                                        <button type="button" class="dropdown-item w-p100" role="menuitem" data-gmf-open-modal="gmf-modal-achievement" data-gmf-achievement-duplicate><i data-lucide="copy" aria-hidden="true"></i> <span>Duplicate</span></button>
                                    </li>
                                    <li role="none">
                                        <button type="button" class="dropdown-item w-p100" role="menuitem" data-gmf-achievement-action="toggle-status"><i data-lucide="<?= $active ? 'pause' : 'play' ?>" aria-hidden="true"></i> <span><?= $active ? 'Disable' : 'Enable' ?></span></button>
                                    </li>
                                </ul>
                            </div>
                        </div>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <div data-gmf-achievements-empty hidden>
        <?php gmf_empty_state('search-x', 'No achievements found', 'Try a different search or status.'); ?>
    </div>
    <div class="gmf-table-footer">
        <span class="gmf-table-footer__count" data-gmf-achievements-count aria-live="polite">Showing <?= min($achievementCount, (int)$achievementsPerPage) ?> of <?= $achievementCount ?> achievements</span>
        <nav class="gmf-pagination gmf-pagination--compact" aria-label="Achievements pagination" data-gmf-achievements-pager></nav>
    </div>
</section>

<?php gmf_modal_open('gmf-modal-achievement', 'Achievement'); ?>
<form data-gmf-demo-form="Achievement saved" data-gmf-achievement-form>
    <div class="gmf-field"><label>Name</label><input type="text" name="name" placeholder="e.g. Complete 10 Courses"></div>
    <div class="gmf-field"><label>Description</label><textarea name="description" rows="2"></textarea></div>
    <div class="gmf-field-row">
        <div class="gmf-field"><label>Target (progress goal)</label><input type="number" name="target" min="1" value="10"></div>
        <div class="gmf-field"><label>XP reward</label><input type="number" name="xp_reward" min="0" step="10" value="500"></div>
    </div>
    <div class="gmf-field"><label>Linked badge (optional)</label>
        <select name="badge"><option value="">No linked badge</option><?php foreach ($badges as $b): ?><option><?= gmf_e($b['name']) ?></option><?php endforeach; ?></select>
    </div>
    <div class="gmf-toggle-row"><div><strong>Active</strong><span>Achievement is tracked for learners</span></div><label class="gmf-switch"><input type="checkbox" name="active" checked><span class="gmf-switch__track"></span></label></div>
    <div class="gmf-modal__foot" style="padding:16px 0 0;border-top:none;">
        <button type="button" class="gmf-btn gmf-btn--ghost" data-gmf-close-modal>Cancel</button>
        <button class="gmf-btn" type="submit">Save Achievement</button>
    </div>
</form>
<?php gmf_modal_close(); ?>
<?php include __DIR__ . '/partials/_page-close.php'; ?>
