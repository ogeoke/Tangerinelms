<?php
defined('IN_TANGERINE365') or exit('Direct access is forbidden.');

use Plugin\Gamification\Support\GamificationMockData;

// Learner Hub: level / XP card, compact summary cards, then a 2/3 + 1/3 grid
// (Featured Challenge, Seven-Day Streak, Recent Activity | Mini Leaderboard,
// Recent Badges). Level, balance, level progress, badges and achievements
// are the learner's stored data (M5), challenges (5A), rank and the mini
// leaderboard (M7, LeaderboardService), recent activity (M8a,
// ActivityService), the streak tile and Seven-Day Streak card (Streak
// Tracking S4, StreakService + StreakPresenter); the rest still comes from
// GamificationMockData::learnerHub() until its milestone;
// a section whose module is switched off arrives as false / null / [] and is
// left out, and empty data gets a short empty state instead.
$gmfTitle = 'Hub';
$gmfSubtitle = 'Your gamification overview.';
include __DIR__ . '/partials/_page-open.php';

$points = GamificationMockData::terminology()['plural'];
$challengeIcons = ['Streak' => 'flame', 'Score' => 'target', 'Milestone' => 'flag', 'First to Complete' => 'trophy'];
$activityIcons = [
    'xp' => ['zap', 'green'], 'badge' => ['award', 'blue'], 'challenge' => ['flag', 'cyan'],
    'level' => ['crown', 'yellow'], 'achievement' => ['trophy', 'orange'], 'quiz' => ['circle-help', 'cyan'], 'poll' => ['chart-no-axes-column', 'violet'],
];
$thisMonth = static fn(int $n, string $none): string => $n > 0 ? '+' . $n . ' this month' : $none;

$stats = [];
if ($rank !== false) {
    $stats[] = ['Rank', $rank ? '#' . $rank : '—', $rank ? 'Out of ' . number_format($rankedTotal) . ' learners' : 'Not ranked yet', 'trophy', 'amber'];
}
if ($streak) {
    $stats[] = ['Learning Streak', $streak['value'], $streak['note'], 'flame', 'red'];
}
$stats[] = ['Badges', (string)$badgeCount, $badgeCount ? $thisMonth($badgesThisMonth, 'None new this month') : 'Earn your first badge', 'star', 'blue'];
if ($achievementCount !== null) {
    $stats[] = ['Achievements', (string)$achievementCount, $achievementCount ? $thisMonth($achievementsThisMonth, 'None new this month') : 'Unlock your first achievement', 'medal', 'purple'];
}
?>
<div class="gmf-hub">
<section class="gmf-hub-hero" aria-labelledby="gmf-hub-level">
    <div class="gmf-hub-hero__emblem" aria-hidden="true">
        <span class="gmf-hub-hero__shield"><i data-lucide="<?= gmf_e($level['icon']) ?>"></i></span>
        <i data-lucide="sparkle" class="gmf-hub-hero__spark gmf-hub-hero__spark--1"></i>
        <i data-lucide="sparkle" class="gmf-hub-hero__spark gmf-hub-hero__spark--2"></i>
        <i data-lucide="sparkle" class="gmf-hub-hero__spark gmf-hub-hero__spark--3"></i>
    </div>
    <div class="gmf-hub-hero__body">
        <p class="gmf-hub-hero__level" id="gmf-hub-level">Level <?= (int)$level['number'] ?> &mdash; <?= gmf_e($level['name']) ?></p>
        <p class="gmf-hub-hero__xp"><?= gmf_e(GamificationMockData::formatXp($learner['xp'])) ?></p>
        <p class="gmf-hub-hero__next">
            <?php if ($nextLevel): ?>
                <?= number_format($learner['xp']) ?> / <?= gmf_e(GamificationMockData::formatXp($nextLevel['min_xp'])) ?> to <?= gmf_e($nextLevel['name']) ?>
            <?php else: ?>
                Maximum level reached
            <?php endif; ?>
        </p>
    </div>
    <?php if ($resumeChallenge): ?>
        <a class="gmf-btn gmf-btn--outline gmf-hub-hero__cta" href="index.php?r=lms/gamification/challenges#gmf-challenge-<?= (int)$resumeChallenge['id'] ?>" aria-label="Continue challenge: <?= gmf_e($resumeChallenge['title']) ?>">
            <i data-lucide="flag" aria-hidden="true"></i> Continue Challenge <i data-lucide="arrow-right" aria-hidden="true"></i>
        </a>
    <?php endif; ?>
    <div class="gmf-hub-hero__progress">
        <div class="gmf-meter" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="<?= (int)$levelProgress ?>" aria-label="<?= $nextLevel ? 'Progress to ' . gmf_e($nextLevel['name']) : 'Level progress' ?>"><span style="width:<?= (int)$levelProgress ?>%"></span></div>
        <span class="gmf-hub-hero__pct"><?= (int)$levelProgress ?>%</span>
    </div>
</section>

<section class="gmf-hub-stats" aria-label="Your progress">
    <?php foreach ($stats as [$label, $value, $context, $icon, $tone]): ?>
        <div class="gmf-hub-stat">
            <span class="gmf-hub-stat__icon gmf-pastel-<?= gmf_e($tone) ?>" aria-hidden="true"><i data-lucide="<?= gmf_e($icon) ?>"></i></span>
            <div class="gmf-hub-stat__body">
                <p class="gmf-hub-stat__label"><?= gmf_e($label) ?></p>
                <p class="gmf-hub-stat__value"><?= gmf_e($value) ?></p>
                <p class="gmf-hub-stat__context"><?= gmf_e($context) ?></p>
            </div>
        </div>
    <?php endforeach; ?>
</section>

<div class="gmf-hub-grid">
    <div class="gmf-hub-col">
        <?php if ($featuredChallenge !== false): ?>
            <section class="gmf-card gmf-hub-card" aria-labelledby="gmf-hub-challenge-title">
                <div class="gmf-hub-card__head">
                    <h3 id="gmf-hub-challenge-title">Featured Challenge</h3>
                    <a class="gmf-hub-link" href="index.php?r=lms/gamification/challenges">All Challenges <i data-lucide="arrow-right" aria-hidden="true"></i></a>
                </div>
                <?php if ($featuredChallenge): $c = $featuredChallenge; $pct = (int)$c['percent']; // ChallengeLearnerService card ?>
                    <div class="gmf-hub-challenge">
                        <div class="gmf-hub-challenge__main">
                            <span class="gmf-hub-tag"><i data-lucide="<?= gmf_e($challengeIcons[$c['type']] ?? 'flag') ?>" aria-hidden="true"></i> <?= gmf_e($c['type']) ?></span>
                            <h4 class="gmf-hub-challenge__title"><?= gmf_e($c['title']) ?></h4>
                            <p class="gmf-hub-challenge__desc"><?= gmf_e($c['description']) ?></p>
                        </div>
                        <div class="gmf-hub-reward">
                            <i data-lucide="trophy" aria-hidden="true"></i>
                            <div>
                                <strong><?= gmf_e($c['reward_label']) ?></strong>
                                <?php if ($c['reward_badge']): ?><span><?= gmf_e($c['reward_badge']) ?></span><?php endif; ?>
                            </div>
                        </div>
                    </div>
                    <div class="gmf-hub-progress-meta"><span><?= gmf_e($c['progress_label']) ?></span><span><?= $pct ?>%</span></div>
                    <div class="gmf-meter" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="<?= $pct ?>" aria-label="<?= gmf_e($c['title']) ?> progress"><span style="width:<?= $pct ?>%"></span></div>
                <?php else: ?>
                    <p class="gmf-hub-empty"><i data-lucide="flag" aria-hidden="true"></i> No active challenges right now. <a href="index.php?r=lms/gamification/challenges">See upcoming challenges</a></p>
                <?php endif; ?>
            </section>
        <?php endif; ?>

        <?php if ($streak): ?>
            <section class="gmf-card gmf-hub-card" aria-labelledby="gmf-hub-streak-title">
                <div class="gmf-hub-card__head">
                    <h3 id="gmf-hub-streak-title">Seven-Day Streak</h3>
                    <span class="gmf-hub-streak__longest">Longest: <?= (int)$streak['longest'] ?> <?= $streak['longest'] === 1 ? 'day' : 'days' ?></span>
                </div>
                <?php if ($streak['at_risk'] || !$streak['tracked']): ?>
                    <p class="gmf-hub-streak__note<?= $streak['at_risk'] ? ' is-at-risk' : '' ?>"><?php if ($streak['at_risk']): ?><i data-lucide="triangle-alert" aria-hidden="true"></i><?php endif; ?><?= gmf_e($streak['note']) ?></p>
                <?php endif; ?>
                <ol class="gmf-hub-week">
                    <?php foreach ($streak['days'] as $day):
                        $status = $day['state'] === 'done' ? 'qualifying activity' : ($day['state'] === 'pending' ? 'no activity yet' : 'no activity'); ?>
                        <li class="gmf-hub-week__day is-<?= gmf_e($day['state']) ?><?= $day['today'] ? ' is-today' : '' ?>">
                            <span class="gmf-hub-week__label" aria-hidden="true"><?= gmf_e($day['label']) ?></span>
                            <span class="gmf-hub-week__cell" aria-hidden="true">
                                <?php if ($day['state'] === 'done'): ?>
                                    <span class="gmf-hub-week__mark"><i data-lucide="check"></i></span>
                                <?php elseif ($day['today']): ?>
                                    <span class="gmf-hub-week__mark">Today</span>
                                <?php else: ?>
                                    <span class="gmf-hub-week__mark"><i data-lucide="minus"></i></span>
                                <?php endif; ?>
                            </span>
                            <span class="gmf-sr-only"><?= gmf_e(($day['today'] ? 'Today, ' : '') . $day['name'] . ': ' . $status) ?></span>
                        </li>
                    <?php endforeach; ?>
                </ol>
            </section>
        <?php endif; ?>

        <section class="gmf-card gmf-hub-card" aria-labelledby="gmf-hub-activity-title">
            <div class="gmf-hub-card__head">
                <h3 id="gmf-hub-activity-title">Recent Activity</h3>
                <a class="gmf-hub-link" href="index.php?r=lms/gamification/activity">View All <i data-lucide="arrow-right" aria-hidden="true"></i></a>
            </div>
            <?php if ($activity): ?>
                <ul class="gmf-hub-activity">
                    <?php foreach ($activity as $item): [$icon, $tone] = $activityIcons[$item['kind']] ?? ['sparkles', 'slate']; ?>
                        <li>
                            <span class="gmf-hub-activity__icon gmf-pastel-<?= gmf_e($tone) ?>" aria-hidden="true"><i data-lucide="<?= gmf_e($icon) ?>"></i></span>
                            <span class="gmf-hub-activity__text"><strong><?= gmf_e($item['title']) ?></strong> <span><?= gmf_e($item['detail']) ?></span></span>
                            <time class="gmf-hub-activity__time" datetime="<?= gmf_e(date('c', strtotime($item['at']))) ?>"><?= gmf_e(date('M j', strtotime($item['at']))) ?></time>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php else: ?>
                <p class="gmf-hub-empty"><i data-lucide="history" aria-hidden="true"></i> No activity yet &mdash; complete a course, quiz or poll to earn <?= gmf_e($points) ?>.</p>
            <?php endif; ?>
        </section>
    </div>

    <div class="gmf-hub-col">
        <?php if ($rank !== false): ?>
            <section class="gmf-card gmf-hub-card" aria-labelledby="gmf-hub-leaders-title">
                <div class="gmf-hub-card__head">
                    <h3 id="gmf-hub-leaders-title">Mini Leaderboard</h3>
                    <a class="gmf-hub-link" href="index.php?r=lms/gamification/leaderboard">Full Leaderboard <i data-lucide="arrow-right" aria-hidden="true"></i></a>
                </div>
                <?php if ($leaders): ?>
                    <ol class="gmf-hub-leaders">
                        <?php foreach ($leaders as $row): $isYou = $row['is_you']; ?>
                            <li class="<?= $isYou ? 'is-you' : '' ?>"<?= $isYou ? ' aria-current="true"' : '' ?>>
                                <span class="gmf-rank gmf-rank--<?= (int)$row['rank'] ?>"><?= (int)$row['rank'] ?></span>
                                <span class="gmf-avatar"><?= gmf_e($row['initials']) ?></span>
                                <span class="gmf-hub-leaders__name"><?= $isYou ? 'You' : gmf_e($row['name']) ?></span>
                                <span class="gmf-hub-leaders__xp"><?= number_format($row['xp']) ?></span>
                            </li>
                        <?php endforeach; ?>
                        <?php if ($you && $you['pinned']): ?>
                            <li class="is-you gmf-hub-leaders__you" aria-current="true">
                                <span class="gmf-hub-leaders__rank">#<?= (int)$you['rank'] ?></span>
                                <span class="gmf-avatar"><?= gmf_e($you['initials']) ?></span>
                                <span class="gmf-hub-leaders__name">You</span>
                                <span class="gmf-hub-leaders__xp"><?= number_format($you['xp']) ?></span>
                            </li>
                        <?php endif; ?>
                    </ol>
                    <?php if (!$you): ?>
                        <p class="gmf-hub-empty gmf-hub-empty--note">You're not on the leaderboard yet &mdash; earn <?= gmf_e($points) ?> to join it.</p>
                    <?php endif; ?>
                <?php else: ?>
                    <p class="gmf-hub-empty"><i data-lucide="trophy" aria-hidden="true"></i> No one is ranked yet.</p>
                <?php endif; ?>
            </section>
        <?php endif; ?>

        <section class="gmf-card gmf-hub-card gmf-hub-card--badges" aria-labelledby="gmf-hub-badges-title">
            <div class="gmf-hub-card__head">
                <h3 id="gmf-hub-badges-title">Recent Badges</h3>
                <a class="gmf-hub-link" href="index.php?r=lms/gamification/badges">All Badges <i data-lucide="arrow-right" aria-hidden="true"></i></a>
            </div>
            <?php if ($recentBadges): ?>
                <ul class="gmf-hub-badges">
                    <?php foreach ($recentBadges as $badge): ?>
                        <li class="gmf-hub-badge">
                            <?php if (!empty($badge['artwork_url'])): ?>
                                <span class="gmf-hub-badge__icon gmf-has-artwork" aria-hidden="true"><img src="<?= gmf_e($badge['artwork_url']) ?>" alt=""></span>
                            <?php else: ?>
                                <span class="gmf-hub-badge__icon gmf-pastel-<?= gmf_e($badge['tone']) ?>" aria-hidden="true"><i data-lucide="<?= gmf_e($badge['icon']) ?>"></i></span>
                            <?php endif; ?>
                            <span class="gmf-hub-badge__name" title="<?= gmf_e($badge['name']) ?>"><?= gmf_e($badge['name']) ?></span>
                            <span class="gmf-hub-badge__rarity"><?= gmf_e($badge['rarity']) ?></span>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php else: ?>
                <p class="gmf-hub-empty"><i data-lucide="award" aria-hidden="true"></i> No badges yet &mdash; <a href="index.php?r=lms/gamification/badges">see what you can earn</a></p>
            <?php endif; ?>
        </section>
    </div>
</div>
</div>
<?php include __DIR__ . '/partials/_page-close.php'; ?>
