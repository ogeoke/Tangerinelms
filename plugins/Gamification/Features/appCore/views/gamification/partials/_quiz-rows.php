<?php
defined('IN_TANGERINE365') or exit('Direct access is forbidden.');
// The Quizzes table rows (also re-rendered by the server after a write).
// $quizzes: QuizPresenter::rows() - admin-only, so each row's JSON carries
// the answer key for Edit / Duplicate; $perPage: rows shown on page one.
?>
            <?php foreach ($quizzes as $i => $quiz): ?>
                <tr data-gmf-quiz-row data-gmf-quiz="<?= gmf_e(json_encode($quiz)) ?>"<?= $i >= $perPage ? ' hidden' : '' ?>>
                    <td data-label="Quiz" class="gmf-quizzes-table__quiz">
                        <div class="gmf-cell-stack">
                            <strong><?= gmf_e($quiz['title']) ?></strong>
                            <span><?= gmf_e($quiz['description']) ?></span>
                        </div>
                    </td>
                    <td data-label="Questions"><?= (int)$quiz['question_count'] ?></td>
                    <td data-label="Pass score"><?= (int)$quiz['pass_score'] ?>%</td>
                    <td data-label="Attempts"><?= (int)$quiz['attempts_allowed'] ?></td>
                    <td data-label="Time" class="gmf-quizzes-table__nowrap"><?= $quiz['time_limit'] === null ? 'Unlimited' : (int)$quiz['time_limit'] . ' min' ?></td>
                    <td data-label="Reward" class="gmf-quizzes-table__reward">
                        <div>
                            <strong>+<?= number_format($quiz['xp_reward']) ?> XP</strong>
                            <?php if ($quiz['perfect_bonus']): ?><span>+<?= number_format($quiz['perfect_bonus']) ?> perfect</span><?php endif; ?>
                        </div>
                    </td>
                    <td data-label="Participants"><?= number_format($quiz['participants']) ?></td>
                    <td data-label="Avg. score"><?= $quiz['average_score'] === null ? '&mdash;' : (int)$quiz['average_score'] . '%' ?></td>
                    <td data-label="Status" data-gmf-quiz-status><span class="gmf-chip gmf-chip--dot <?= gmf_status_class($quiz['status']) ?>"><?= gmf_e($quiz['status']) ?></span></td>
                    <td data-label="Actions" class="gmf-table__actions-col">
                        <div class="gmf-table-actions">
                            <button type="button" class="gmf-btn gmf-btn--ghost gmf-btn--sm" data-gmf-open-modal="gmf-modal-quiz" aria-label="Edit <?= gmf_e($quiz['title']) ?>">Edit</button>
                            <div class="gmf-row-menu-wrap">
                                <button type="button" class="gmf-btn gmf-btn--ghost gmf-btn--sm gmf-btn--icon" data-gmf-row-menu-trigger aria-haspopup="true" aria-expanded="false" aria-label="More actions for <?= gmf_e($quiz['title']) ?>"><i data-lucide="ellipsis-vertical" aria-hidden="true"></i></button>
                                <ul class="dropdown-menu gmf-row-menu" role="menu" aria-label="More actions" data-gmf-quiz-menu></ul>
                            </div>
                        </div>
                    </td>
                </tr>
            <?php endforeach; ?>
