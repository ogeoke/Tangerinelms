<?php
defined('IN_FORMA') or exit('Direct access is forbidden.');
$gmfTitle = 'Hub'; $gmfSubtitle = 'Your gamification overview.';
include __DIR__ . '/partials/_page-open.php';
$level = $learner['level'];
$next = \Plugin\Gamification\Support\GamificationMockData::nextLevel($level);
$pct = $next ? min(100, round((($learner['xp'] - $level['min_xp']) / max(1, $next['min_xp'] - $level['min_xp'])) * 100)) : 100;
?>
<div class="gmf-hero">
    <div class="gmf-hero__top">
        <div>
            <p class="gmf-hero__level">Level <?= (int)$level['number'] ?> &mdash; <?= gmf_e($level['name']) ?></p>
            <p class="gmf-hero__xp"><?= number_format($learner['xp']) ?> XP</p>
        </div>
        <div class="gmf-hero__actions">
            <a class="gmf-btn" style="background:#fff;color:var(--gmf-primary-ink);" href="index.php?r=lms/gamification/challenges"><i data-lucide="flag" aria-hidden="true"></i> Continue Challenge</a>
            <a class="gmf-btn gmf-btn--outline" style="border-color:rgba(255,255,255,.6);color:#fff;" href="index.php?r=lms/gamification/activity"><i data-lucide="check" aria-hidden="true"></i> Log Today's Learning</a>
        </div>
    </div>
    <div class="gmf-progress"><div class="gmf-progress__bar" style="width:<?= $pct ?>%"></div></div>
    <div class="gmf-hero__meta"><span><?= number_format($learner['xp']) ?> / <?= $next ? number_format($next['min_xp']) . ' XP to ' . gmf_e($next['name']) : 'Max level reached' ?></span><span><?= $pct ?>%</span></div>
    <div class="gmf-hero__stats">
        <div class="gmf-hero__stat"><span>Rank</span><strong>#<?= (int)$learner['rank'] ?></strong></div>
        <div class="gmf-hero__stat"><span>Streak</span><strong><i data-lucide="flame" aria-hidden="true" style="width:14px;height:14px;"></i> <?= (int)$learner['streak'] ?> days</strong></div>
        <div class="gmf-hero__stat"><span>Badges</span><strong><?= (int)$learner['badges'] ?></strong></div>
        <div class="gmf-hero__stat"><span>Achievements</span><strong><?= (int)$learner['achievements'] ?></strong></div>
    </div>
</div>

<div class="gmf-grid gmf-grid--sidebar">
    <div>
        <?php if ($challenges): $c = $challenges[0]; ?>
        <section class="gmf-card" style="margin-bottom:16px;">
            <div class="gmf-card__header"><div><h3>Featured Challenge</h3><p><?= gmf_e($c['title']) ?></p></div><a class="gmf-card__link" href="index.php?r=lms/gamification/challenges">All Challenges &rarr;</a></div>
            <p class="gmf-muted" style="font-size:13px;"><?= gmf_e($c['description']) ?></p>
            <div class="gmf-progress"><div class="gmf-progress__bar" style="width:<?= $c['target'] ? min(100, round(($c['progress'] / $c['target']) * 100)) : 0 ?>%"></div></div>
            <div class="gmf-progress__label"><span><?= (int)$c['progress'] ?> / <?= (int)$c['target'] ?></span><span>+<?= (int)$c['reward_xp'] ?> XP</span></div>
        </section>
        <?php endif; ?>

        <section class="gmf-card" style="margin-bottom:16px;">
            <div class="gmf-card__header"><div><h3>Seven-Day Streak</h3></div></div>
            <div class="gmf-streak-week">
                <?php foreach ($streakWeek as $i => $done): ?>
                    <span class="<?= $done ? 'is-done' : '' ?>"><i data-lucide="<?= $done ? 'flame' : 'circle' ?>" aria-hidden="true" style="width:16px;height:16px;"></i></span>
                <?php endforeach; ?>
            </div>
        </section>

        <section class="gmf-card">
            <div class="gmf-card__header"><div><h3>Recent Activity</h3></div><a class="gmf-card__link" href="index.php?r=lms/gamification/activity">View All &rarr;</a></div>
            <div class="gmf-timeline">
                <?php foreach ($activity as $item): ?>
                    <div class="gmf-timeline__item">
                        <span class="gmf-timeline__icon"><i data-lucide="<?= $item['kind'] === 'xp' ? 'zap' : ($item['kind'] === 'badge' ? 'medal' : ($item['kind'] === 'level' ? 'crown' : ($item['kind'] === 'achievement' ? 'trophy' : 'flag'))) ?>" aria-hidden="true"></i></span>
                        <span class="gmf-timeline__body"><span class="gmf-timeline__title"><?= gmf_e($item['title']) ?></span><span class="gmf-timeline__desc"><?= gmf_e($item['detail']) ?></span></span>
                        <span class="gmf-timeline__time"><?= gmf_e(date('M j', strtotime($item['at']))) ?></span>
                    </div>
                <?php endforeach; ?>
            </div>
        </section>
    </div>

    <aside>
        <section class="gmf-card" style="margin-bottom:16px;">
            <div class="gmf-card__header"><div><h3>Mini Leaderboard</h3></div><a class="gmf-card__link" href="index.php?r=lms/gamification/leaderboard">Full Leaderboard &rarr;</a></div>
            <?php foreach ($leaderboard as $row): ?>
                <div style="display:flex;align-items:center;gap:8px;padding:6px 0;">
                    <span class="gmf-rank gmf-rank--<?= (int)$row['rank'] ?>"><?= (int)$row['rank'] ?></span>
                    <span class="gmf-avatar"><?= gmf_e($row['initials']) ?></span>
                    <span style="flex:1;font-size:13px;"><?= gmf_e($row['name']) ?></span>
                    <span class="gmf-xp-pill"><?= number_format($row['xp']) ?></span>
                </div>
            <?php endforeach; ?>
            <div style="display:flex;align-items:center;gap:8px;padding:6px 0;border-top:1px dashed var(--gmf-border);margin-top:6px;">
                <span class="gmf-rank">#<?= (int)$learner['rank'] ?></span>
                <span class="gmf-avatar"><?= gmf_e($learner['initials']) ?></span>
                <span style="flex:1;font-size:13px;font-weight:700;">You</span>
                <span class="gmf-xp-pill"><?= number_format($learner['xp']) ?></span>
            </div>
        </section>

        <section class="gmf-card">
            <div class="gmf-card__header"><div><h3>Recent Badges</h3></div><a class="gmf-card__link" href="index.php?r=lms/gamification/badges">All Badges &rarr;</a></div>
            <div class="gmf-grid gmf-grid--2">
                <?php foreach ($badges as $badge): ?>
                    <div class="gmf-badge-card" style="padding:10px;"><span class="gmf-badge-card__icon" style="width:40px;height:40px;margin-bottom:6px;"><i data-lucide="<?= gmf_e($badge['icon']) ?>" aria-hidden="true" style="width:18px;height:18px;"></i></span><div style="font-size:11.5px;font-weight:700;"><?= gmf_e($badge['name']) ?></div></div>
                <?php endforeach; ?>
            </div>
        </section>

        <section class="gmf-card" style="margin-top:16px;">
            <div class="gmf-card__header"><div><h3>Main Dashboard Widget &mdash; Preview</h3><p>This is what appears on your LMS dashboard.</p></div></div>
            <p class="gmf-muted" style="font-size:12px;margin:0 0 10px;"><i data-lucide="info" aria-hidden="true" style="width:13px;height:13px;"></i> Shown here as a preview only in Phase 2 &mdash; embedding it on the real LMS homepage needs a small, separately-approved change (see Event.php).</p>
            <?php echo gmf_dashboard_widget_html($learner); ?>
        </section>
    </aside>
</div>
<?php include __DIR__ . '/partials/_page-close.php'; ?>
