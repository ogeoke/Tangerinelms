<?php
defined('IN_TANGERINE365') or exit('Direct access is forbidden.');
// The Polls table rows (also re-rendered by the server after a write).
// $polls: PollPresenter::rows().
$formatDate = static fn(string $date): string => date('d M Y', strtotime($date));
?>
            <?php foreach ($polls as $poll): ?>
                <tr data-gmf-poll-row data-gmf-poll="<?= gmf_e(json_encode($poll)) ?>">
                    <td data-label="Poll" class="gmf-polls-table__poll">
                        <div class="gmf-cell-stack">
                            <strong><?= gmf_e($poll['question']) ?></strong>
                            <?php if ($poll['description'] !== ''): ?><span><?= gmf_e($poll['description']) ?></span><?php endif; ?>
                        </div>
                        <span class="gmf-chip gmf-polls-table__type"><i data-lucide="<?= gmf_e(['single_choice' => 'circle-dot', 'multiple_choice' => 'list-checks', 'rating_scale' => 'star'][$poll['type']]) ?>" aria-hidden="true"></i> <?= gmf_e($poll['type_label']) ?></span>
                        <?php if ($poll['anonymous']): ?><span class="gmf-chip gmf-polls-table__anon"><i data-lucide="eye-off" aria-hidden="true"></i> Anonymous</span><?php endif; ?>
                    </td>
                    <td data-label="Options" class="gmf-polls-table__options">
                        <ul class="gmf-poll-bars" aria-label="Results">
                            <?php foreach ($poll['results'] as $result): ?>
                                <li>
                                    <span class="gmf-poll-bars__label"><span><?= gmf_e($result['label']) ?></span><span><?= (int)$result['pct'] ?>%</span></span>
                                    <span class="gmf-poll-bars__track" aria-hidden="true"><span class="gmf-poll-bars__fill" style="width:<?= (int)$result['pct'] ?>%"></span></span>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                        <?php if ($poll['average'] !== null): ?><p class="gmf-polls-table__avg">Average <?= number_format($poll['average'], 1) ?> / <?= (int)$poll['rating']['max'] ?></p><?php endif; ?>
                    </td>
                    <td data-label="Votes" class="gmf-cell-figure"><?= number_format($poll['votes']) ?></td>
                    <td data-label="Reward" class="gmf-cell-figure">+<?= (int)$poll['xp_reward'] ?> XP</td>
                    <td data-label="Window" class="gmf-muted-ink gmf-polls-table__window"><?= gmf_e($formatDate($poll['start_date'])) ?> &ndash; <?= gmf_e($formatDate($poll['end_date'])) ?></td>
                    <td data-label="Status" data-gmf-poll-status><?= gmf_poll_status_chip($poll['status']) ?></td>
                    <td data-label="Actions" class="gmf-table__actions-col">
                        <div class="gmf-table-actions">
                            <button type="button" class="gmf-btn gmf-btn--ghost gmf-btn--sm" data-gmf-open-modal="gmf-modal-poll" aria-label="Edit poll: <?= gmf_e($poll['question']) ?>">Edit</button>
                            <div class="gmf-row-menu-wrap">
                                <button type="button" class="gmf-btn gmf-btn--ghost gmf-btn--sm gmf-btn--icon" data-gmf-row-menu-trigger aria-haspopup="true" aria-expanded="false" aria-label="More actions for poll: <?= gmf_e($poll['question']) ?>"><i data-lucide="ellipsis-vertical" aria-hidden="true"></i></button>
                                <ul class="dropdown-menu gmf-row-menu" role="menu" aria-label="More actions" data-gmf-poll-menu></ul>
                            </div>
                        </div>
                    </td>
                </tr>
            <?php endforeach; ?>
