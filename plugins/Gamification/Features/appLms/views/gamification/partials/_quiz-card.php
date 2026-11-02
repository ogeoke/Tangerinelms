<?php
defined('IN_TANGERINE365') or exit('Direct access is forbidden.');
// One learner quiz card (Quizzes page, and the card the server re-renders
// after a submission). $q: a QuizAttemptService card view model - it never
// contains questions or answers: the runner fetches the questions (without
// the answer key) when the learner starts the quiz.
if (function_exists('gmf_quiz_card')) {
    return;
}

function gmf_quiz_card(array $q): void
{
    $pills = [
        'available' => ['active', 'Active'], 'retry' => ['active', 'Active'], 'passed' => ['completed', 'Completed'],
        'exhausted' => ['failed', 'Not passed'], 'upcoming' => ['upcoming', 'Upcoming'], 'closed' => ['closed', 'Closed'],
    ];
    $duration = static function (?int $seconds): ?string {
        if ($seconds === null) {
            return null;
        }
        $m = intdiv($seconds, 60);
        $s = $seconds % 60;
        return $m ? $m . ' min' . ($s ? ' ' . $s . 's' : '') : $s . 's';
    };
    $state = $q['state'];
    $finished = in_array($state, ['passed', 'exhausted'], true);
    $canStart = in_array($state, ['available', 'retry'], true);
    // The four figures: what the learner needs before a quiz, their result after it.
    if ($state === 'passed') {
        $stats = [[$q['best_score'] . '%', 'Your score'], [$duration($q['time_taken']), 'Time taken'], [$q['attempts_used'] . ' of ' . $q['attempts_allowed'], 'Attempts used']];
    } elseif ($state === 'exhausted') {
        $stats = [[$q['best_score'] . '%', 'Best score'], [$q['pass_score'] . '%', 'Pass score'], [$q['attempts_used'] . ' of ' . $q['attempts_allowed'], 'Attempts used']];
    } else {
        $stats = [[$q['pass_score'] . '%', 'Pass score'], [$q['time_limit'] !== null ? $q['time_limit'] . ' min' : null, 'Time limit'],
            $state === 'retry' ? [$q['attempts_used'] . ' of ' . $q['attempts_allowed'], 'Attempts used'] : [(string)$q['attempts_allowed'], $q['attempts_allowed'] === 1 ? 'Attempt allowed' : 'Attempts allowed']];
    }
    array_unshift($stats, [(string)$q['question_count'], $q['question_count'] === 1 ? 'Question' : 'Questions']);
    $stats = array_values(array_filter($stats, static fn($s) => $s[0] !== null));
    $data = array_intersect_key($q, array_flip(['id', 'title', 'description', 'question_count', 'state', 'pass_score', 'attempts_allowed', 'attempts_used', 'best_score', 'xp_reward', 'perfect_bonus', 'xp_earned', 'earned_label', 'time_limit', 'attempts']));
    [$pillClass, $pillLabel] = $pills[$state]; ?>
    <li class="gmf-poll-card gmf-quiz-tile gmf-quiz-tile--<?= gmf_e($state) ?>" id="gmf-quiz-<?= (int)$q['id'] ?>" data-gmf-quiz-card
        data-group="<?= gmf_e($q['group']) ?>" data-state="<?= gmf_e($state) ?>" data-category="<?= gmf_e($q['category'] ?? '') ?>"
        data-start="<?= gmf_e($q['start_date']) ?>" data-end="<?= gmf_e($q['end_date'] ?? '') ?>" data-xp="<?= (int)$q['xp_reward'] ?>"
        data-search="<?= gmf_e(mb_strtolower($q['title'] . ' ' . $q['description'] . ' ' . ($q['category'] ?? ''))) ?>"
        data-gmf-quiz="<?= gmf_e(json_encode($data)) ?>">
        <div class="gmf-poll-card__top">
            <span class="gmf-chl-card__icon gmf-pastel-<?= gmf_e($q['tone']) ?>" aria-hidden="true"><i data-lucide="<?= gmf_e($q['icon']) ?>"></i></span>
            <div class="gmf-chl-card__pills">
                <span class="gmf-chl-pill gmf-chl-pill--<?= gmf_e($pillClass) ?>" data-gmf-quiz-pill><?= gmf_e($pillLabel) ?></span>
                <?php if ($q['category']): ?><span class="gmf-chl-pill gmf-pastel-blue"><?= gmf_e($q['category']) ?></span><?php endif; ?>
            </div>
            <?php if (!$finished): ?>
                <div class="gmf-chl-reward">
                    <i data-lucide="trophy" aria-hidden="true"></i>
                    <span class="gmf-chl-reward__text">
                        <span class="gmf-chl-reward__xp"><?= gmf_e($q['reward_label']) ?></span>
                        <?php if ($q['perfect_label']): ?><span class="gmf-chl-reward__badge"><?= gmf_e($q['perfect_label']) ?></span><?php endif; ?>
                    </span>
                </div>
            <?php endif; ?>
        </div>
        <h3 class="gmf-poll-card__question"><?= gmf_e($q['title']) ?></h3>
        <?php if ($q['description'] !== ''): ?><p class="gmf-poll-card__desc"><?= gmf_e($q['description']) ?></p><?php endif; ?>

        <dl class="gmf-quiz-stats gmf-quiz-stats--<?= count($stats) ?>" data-gmf-quiz-stats>
            <?php foreach ($stats as [$value, $label]): ?>
                <div<?= str_starts_with($label, 'Attempt') ? ' data-gmf-quiz-attempts' : '' ?>><dt><?= gmf_e($label) ?></dt><dd><?= gmf_e($value) ?></dd></div>
            <?php endforeach; ?>
        </dl>

        <p class="gmf-poll-card__note" data-gmf-quiz-note<?= $state === 'retry' ? '' : ' hidden' ?>>
            <i data-lucide="rotate-ccw" aria-hidden="true"></i>
            <span data-gmf-quiz-note-text><?php if ($state === 'retry'): ?>Best score <?= (int)$q['best_score'] ?>% &middot; <?= (int)$q['pass_score'] ?>% needed to pass &middot; <?= (int)$q['attempts_left'] ?> <?= $q['attempts_left'] === 1 ? 'attempt' : 'attempts' ?> left<?php endif; ?></span>
        </p>

        <div class="gmf-poll-card__footer gmf-quiz-tile__footer">
            <p class="gmf-poll-card__meta">
                <?php if ($q['category']): ?><span><i data-lucide="tag" aria-hidden="true"></i> <?= gmf_e($q['category']) ?></span><?php endif; ?>
                <?php if ($q['date_label']): ?><span data-gmf-quiz-date><i data-lucide="calendar" aria-hidden="true"></i> <?= gmf_e($q['date_label']) ?></span><?php endif; ?>
                <?php if ($finished): ?>
                    <?php if ($q['earned_label']): ?><span class="gmf-xp-pill gmf-xp-pill--earned gmf-quiz-tile__earned"><i data-lucide="trophy" aria-hidden="true"></i> <?= gmf_e($q['earned_label']) ?></span><?php endif; ?>
                <?php elseif ($state !== 'upcoming'): ?>
                    <span><i data-lucide="users" aria-hidden="true"></i> <?= number_format($q['participants']) ?> <?= $q['participants'] === 1 ? 'participant' : 'participants' ?></span>
                <?php endif; ?>
            </p>
            <?php if ($canStart): ?>
                <button type="button" class="gmf-btn gmf-btn--outline gmf-quiz-tile__start" data-gmf-quiz-launch="<?= (int)$q['id'] ?>" aria-label="<?= gmf_e(($state === 'retry' ? 'Retry quiz: ' : 'Start quiz: ') . $q['title']) ?>"><?= $state === 'retry' ? 'Retry Quiz' : 'Start Quiz' ?></button>
            <?php elseif ($finished): ?>
                <button type="button" class="gmf-btn gmf-btn--outline gmf-btn--sm gmf-poll-card__cta" data-gmf-quiz-results aria-label="View results: <?= gmf_e($q['title']) ?>">View Results</button>
            <?php endif; ?>
        </div>
    </li>
<?php
}
