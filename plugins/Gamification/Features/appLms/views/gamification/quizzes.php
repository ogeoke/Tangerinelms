<?php
defined('IN_FORMA') or exit('Direct access is forbidden.');
$gmfTitle = 'Quizzes'; $gmfSubtitle = 'Quick, lightweight quizzes for bonus XP.';
include __DIR__ . '/partials/_page-open.php';
$available = array_values(array_filter($quizzes, static fn($q) => $q['status'] === 'Active'));
?>
<?php if ($available): ?>
<div class="gmf-grid gmf-grid--2">
    <?php foreach ($available as $quiz): ?>
        <div class="gmf-quiz-card">
            <p class="gmf-poll-card__question"><?= gmf_e($quiz['title']) ?></p>
            <p class="gmf-poll-card__desc"><?= gmf_e($quiz['description']) ?></p>
            <div class="gmf-quiz-runner__stat-grid" style="margin:12px 0;">
                <div class="gmf-quiz-runner__stat"><span>Questions</span><strong><?= count($quiz['questions']) ?></strong></div>
                <div class="gmf-quiz-runner__stat"><span>Pass score</span><strong><?= (int)$quiz['pass_score'] ?>%</strong></div>
                <div class="gmf-quiz-runner__stat"><span>Attempts</span><strong><?= (int)$quiz['attempts_allowed'] ?></strong></div>
                <div class="gmf-quiz-runner__stat"><span>Reward</span><strong>+<?= (int)$quiz['xp_reward'] ?></strong></div>
            </div>
            <button type="button" class="gmf-btn gmf-btn--block" data-gmf-quiz-launch="<?= (int)$quiz['id'] ?>">Start Quiz</button>
        </div>
        <script type="application/json" data-gmf-quiz-data="<?= (int)$quiz['id'] ?>"><?= json_encode($quiz) ?></script>
    <?php endforeach; ?>
</div>
<?php else: ?>
    <?php gmf_empty_state('zap', 'No quizzes available', 'Check back soon for a new gamification quiz.'); ?>
<?php endif; ?>

<div class="gmf-modal-overlay" id="gmf-quiz-runner-overlay" hidden>
    <div class="gmf-modal gmf-modal--lg" role="dialog" aria-modal="true" aria-labelledby="gmf-quiz-runner-title">
        <div class="gmf-modal__head"><div><h3 id="gmf-quiz-runner-title">Gamification Quiz</h3></div><button type="button" class="gmf-modal__close" data-gmf-close-modal aria-label="Close"><i data-lucide="x" aria-hidden="true"></i></button></div>
        <div class="gmf-modal__body" data-gmf-quiz-body></div>
    </div>
</div>
<?php include __DIR__ . '/partials/_page-close.php'; ?>
