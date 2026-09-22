<?php
defined('IN_FORMA') or exit('Direct access is forbidden.');
include __DIR__ . '/partials/_page-open.php';
$summary = $analytics['summary'];
$metrics = [
    ['icon' => 'zap', 'label' => 'Total XP Awarded', 'value' => number_format($summary['total_xp_awarded'])],
    ['icon' => 'users', 'label' => 'Active Users', 'value' => number_format($summary['active_users'])],
    ['icon' => 'medal', 'label' => 'Badges Awarded', 'value' => number_format($summary['badges_awarded'])],
    ['icon' => 'trophy', 'label' => 'Achievements Unlocked', 'value' => number_format($summary['achievements_unlocked'])],
    ['icon' => 'flag', 'label' => 'Active Challenges', 'value' => number_format($summary['active_challenges'])],
    ['icon' => 'percent', 'label' => 'Challenge Completion Rate', 'value' => $summary['challenge_completion_rate'] . '%'],
    ['icon' => 'trending-up', 'label' => 'Average XP / Learner', 'value' => number_format($summary['average_xp_per_learner'])],
    ['icon' => 'flame', 'label' => 'Active Streaks', 'value' => number_format($summary['active_streaks'])],
];
$xpMax = max($analytics['xp_over_time']);
$ruleMax = max(array_column($analytics['most_triggered_rules'], 'count'));
$badgeMax = max(array_column($analytics['most_earned_badges'], 'count'));
?>
<section class="gmf-grid gmf-grid--metrics" aria-label="Gamification summary">
    <?php foreach ($metrics as $m): ?>
        <div class="gmf-metric-card">
            <div class="gmf-metric-card__label"><i data-lucide="<?= gmf_e($m['icon']) ?>" aria-hidden="true"></i><?= gmf_e($m['label']) ?></div>
            <div class="gmf-metric-card__value"><?= gmf_e($m['value']) ?></div>
        </div>
    <?php endforeach; ?>
</section>

<div class="gmf-grid gmf-grid--2" style="margin-top:16px;">
    <section class="gmf-card">
        <div class="gmf-card__header"><div><h3>XP Activity Over Time</h3><p>Last 14 days</p></div></div>
        <div class="gmf-bars" role="img" aria-label="XP awarded per day over the last 14 days">
            <?php foreach ($analytics['xp_over_time'] as $day): $h = $xpMax ? max(4, round(($day / $xpMax) * 100)) : 0; ?>
                <span title="<?= (int)$day ?> XP" style="height:<?= (int)$h ?>%"><i></i></span>
            <?php endforeach; ?>
        </div>
    </section>
    <section class="gmf-card">
        <div class="gmf-card__header"><div><h3>Top Learners</h3><p>By total XP</p></div><a class="gmf-card__link" href="index.php?r=adm/gamification/leaderboards">View Leaderboard &rarr;</a></div>
        <div class="gmf-table-wrap">
            <table class="gmf-table">
                <thead><tr><th>Rank</th><th>Learner</th><th>Level</th><th>XP</th></tr></thead>
                <tbody>
                <?php foreach ($leaderboard as $row): ?>
                    <tr>
                        <td data-label="Rank"><span class="gmf-rank gmf-rank--<?= (int)$row['rank'] ?>"><?= (int)$row['rank'] ?></span></td>
                        <td data-label="Learner"><span class="gmf-avatar"><?= gmf_e($row['initials']) ?></span> <?= gmf_e($row['name']) ?></td>
                        <td data-label="Level">Lvl <?= (int)$row['level']['number'] ?> &mdash; <?= gmf_e($row['level']['name']) ?></td>
                        <td data-label="XP"><span class="gmf-xp-pill"><?= number_format($row['xp']) ?> XP</span></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </section>
</div>

<div class="gmf-grid gmf-grid--2" style="margin-top:16px;">
    <section class="gmf-card">
        <div class="gmf-card__header"><div><h3>Most Triggered Rules</h3><p>All time</p></div><a class="gmf-card__link" href="index.php?r=adm/gamification/rules">Manage Rules &rarr;</a></div>
        <div class="gmf-bars gmf-bars--horizontal">
            <?php foreach ($analytics['most_triggered_rules'] as $rule): ?>
                <div class="gmf-bar-row"><span><?= gmf_e($rule['name']) ?></span><span class="gmf-bar-track"><span class="gmf-bar-fill" style="width:<?= $ruleMax ? round(($rule['count'] / $ruleMax) * 100) : 0 ?>%"></span></span><strong><?= number_format($rule['count']) ?></strong></div>
            <?php endforeach; ?>
        </div>
    </section>
    <section class="gmf-card">
        <div class="gmf-card__header"><div><h3>Most Earned Badges</h3><p>All time</p></div><a class="gmf-card__link" href="index.php?r=adm/gamification/badges">Manage Badges &rarr;</a></div>
        <div class="gmf-bars gmf-bars--horizontal">
            <?php foreach ($analytics['most_earned_badges'] as $badge): ?>
                <div class="gmf-bar-row"><span><?= gmf_e($badge['name']) ?></span><span class="gmf-bar-track"><span class="gmf-bar-fill" style="width:<?= $badgeMax ? round(($badge['count'] / $badgeMax) * 100) : 0 ?>%"></span></span><strong><?= number_format($badge['count']) ?></strong></div>
            <?php endforeach; ?>
        </div>
    </section>
</div>

<div class="gmf-grid gmf-grid--2" style="margin-top:16px;">
    <section class="gmf-card">
        <div class="gmf-card__header"><div><h3>Challenge Participation</h3><p>Active &amp; recent challenges</p></div><a class="gmf-card__link" href="index.php?r=adm/gamification/challenges">View Challenges &rarr;</a></div>
        <div class="gmf-bars gmf-bars--horizontal">
            <?php $partMax = max(array_column($analytics['challenge_participation'], 'participants')); ?>
            <?php foreach ($analytics['challenge_participation'] as $c): ?>
                <div class="gmf-bar-row"><span><?= gmf_e($c['name']) ?></span><span class="gmf-bar-track"><span class="gmf-bar-fill" style="width:<?= $partMax ? round(($c['participants'] / $partMax) * 100) : 0 ?>%"></span></span><strong><?= number_format($c['participants']) ?></strong></div>
            <?php endforeach; ?>
        </div>
    </section>
    <section class="gmf-card">
        <div class="gmf-card__header"><div><h3>Poll &amp; Quiz Engagement</h3><p>All time</p></div></div>
        <div class="gmf-grid gmf-grid--3">
            <div class="gmf-metric-card"><div class="gmf-metric-card__label">Poll Responses</div><div class="gmf-metric-card__value"><?= number_format($analytics['poll_quiz_engagement']['poll_responses']) ?></div></div>
            <div class="gmf-metric-card"><div class="gmf-metric-card__label">Quiz Attempts</div><div class="gmf-metric-card__value"><?= number_format($analytics['poll_quiz_engagement']['quiz_attempts']) ?></div></div>
            <div class="gmf-metric-card"><div class="gmf-metric-card__label">Quiz Pass Rate</div><div class="gmf-metric-card__value"><?= (int)$analytics['poll_quiz_engagement']['quiz_pass_rate'] ?>%</div></div>
        </div>
    </section>
</div>
<?php include __DIR__ . '/partials/_page-close.php'; ?>
