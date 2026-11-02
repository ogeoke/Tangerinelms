<?php
defined('IN_TANGERINE365') or exit('Direct access is forbidden.');
// Challenge table rows (ChallengePresenter::rows()): the page and every
// write's JSON answer render them the same way.
?>
            <?php foreach ($challenges as $c): ?>
                <?php $statusKey = strtolower($c['status']); ?>
                <tr data-gmf-challenge-row
                    data-status="<?= gmf_e($statusKey) ?>"
                    data-type="<?= gmf_e($c['type']) ?>"
                    data-search="<?= gmf_e(strtolower(implode(' ', [$c['title'], $c['description'], $c['requirement'], $c['type']]))) ?>"
                    data-gmf-challenge='<?= gmf_e(json_encode(['id' => $c['id'], 'title' => $c['title'], 'type' => $c['type'], 'participants' => $c['participants'], 'max_winners' => $c['max_winners'], 'completed' => $c['completed'], 'status' => $c['status']])) ?>'
                    data-gmf-challenge-config="<?= gmf_e(json_encode($c['config'])) ?>">
                    <td data-label="Challenge">
                        <div class="gmf-icon-cell">
                            <span class="gmf-icon-cell__icon gmf-pastel-<?= gmf_e($c['tone']) ?>"><i data-lucide="<?= gmf_e($c['icon']) ?>" aria-hidden="true"></i></span>
                            <div class="gmf-cell-stack">
                                <strong><?= gmf_e($c['title']) ?></strong>
                                <span><?= gmf_e($c['description']) ?></span>
                            </div>
                        </div>
                    </td>
                    <td data-label="Type"><?= gmf_e($c['type']) ?></td>
                    <td data-label="Requirement" class="gmf-muted-ink"><?= gmf_e($c['requirement']) ?></td>
                    <td data-label="Reward" class="gmf-cell-figure"<?= $c['reward_badge'] ? ' title="Also awards the ' . gmf_e($c['reward_badge']) . ' badge"' : '' ?>>+<?= gmf_e(ltrim($c['reward_label'], '+')) ?><?php if ($c['reward_gift']): ?><span class="gmf-muted-ink" style="display:flex;align-items:center;gap:6px;margin-top:4px"><?php if ($c['reward_gift']['image']): ?><img src="<?= gmf_e($c['reward_gift']['image']) ?>" alt="" width="24" height="24" style="object-fit:cover;border-radius:4px"><?php else: ?><i data-lucide="gift" aria-hidden="true"></i><?php endif; ?> <?= gmf_e($c['reward_gift']['name']) ?></span><?php endif; ?></td>
                    <td data-label="Winners" class="gmf-muted-ink"><?= gmf_e($c['winners_label']) ?></td>
                    <td data-label="Window" class="gmf-muted-ink gmf-challenges-table__window"><?= gmf_e(date('d M Y', strtotime($c['start_date']))) ?> &ndash;<br><?= gmf_e(date('d M Y', strtotime($c['end_date']))) ?></td>
                    <td data-label="Participants" class="gmf-cell-figure"><?= number_format($c['participants']) ?></td>
                    <td data-label="Status"><span class="gmf-chip gmf-chip--dot <?= gmf_status_class($c['status']) ?>" data-gmf-challenge-status-pill><?= gmf_e($c['status']) ?></span></td>
                    <td data-label="Actions" class="gmf-table__actions-col">
                        <div class="gmf-table-actions">
                            <button type="button" class="gmf-btn gmf-btn--ghost gmf-btn--sm" data-gmf-open-modal="gmf-modal-challenge" aria-label="Edit <?= gmf_e($c['title']) ?>">Edit</button>
                            <div class="gmf-row-menu-wrap">
                                <button type="button" class="gmf-btn gmf-btn--ghost gmf-btn--sm gmf-btn--icon" data-gmf-row-menu-trigger aria-haspopup="true" aria-expanded="false" aria-label="More actions for <?= gmf_e($c['title']) ?>"><i data-lucide="ellipsis-vertical" aria-hidden="true"></i></button>
                                <ul class="dropdown-menu gmf-row-menu" role="menu" aria-label="More actions for <?= gmf_e($c['title']) ?>" data-gmf-challenge-menu></ul>
                            </div>
                        </div>
                    </td>
                </tr>
            <?php endforeach; ?>
