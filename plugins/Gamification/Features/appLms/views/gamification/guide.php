<?php
defined('IN_TANGERINE365') or exit('Direct access is forbidden.');
// "How it works": a learner dashboard built only from the tenant's live configuration - the active XP rules, the
// level ladder with the learner's own standing, the badges with real achievement progress and the real reward
// counts. Nothing here is a hard-coded earning method; disabled rules are never listed.
$gmfTitle = 'How it works';
$gmfSubtitle = 'Learn how to earn points, collect badges, level up and get rewards.';
include __DIR__ . '/partials/_page-open.php';
$hero = \Tangerine365\lib\Get::rel_path('base') . '/plugins/Gamification/assets/img/gamification-guide-hero.webp?v=' . (int)@filemtime(_plugins_ . '/Gamification/assets/img/gamification-guide-hero.webp');
$rewardsUrl = 'index.php?r=lms/gamification/rewards';
$lvl = $levels;
?>
<div class="gmf-gd">
<section class="gmf-gd-hero" aria-labelledby="gmf-gd-hero-title">
    <div class="gmf-gd-hero__text">
        <h2 id="gmf-gd-hero-title">Learn, participate and achieve</h2>
        <p>Earn points as you learn and participate, collect badges, level up and get rewards. There are two ways to receive rewards: redeem your points or earn gifts through challenges.</p>
        <a class="gmf-btn" href="<?= gmf_e($rewardsUrl) ?>">View available rewards</a>
    </div>
    <img class="gmf-gd-hero__art" src="<?= gmf_e($hero) ?>" alt="" width="1626" height="967" decoding="async">
</section>

<section class="gmf-gd-card" aria-labelledby="gmf-gd-points">
    <div class="gmf-gd-head">
        <div><h2 id="gmf-gd-points">Ways to earn points</h2><p>Here are the main activities that can earn you points.</p></div>
        <a class="gmf-gd-link" href="index.php?r=lms/gamification/activity">See all activities <i data-lucide="arrow-right" aria-hidden="true"></i></a>
    </div>
    <?php if (!$points): ?>
        <div class="gmf-gd-empty"><i data-lucide="sparkles" aria-hidden="true"></i><div><strong>No point-earning activities are set up yet</strong><span>Check back soon, or ask your administrator.</span></div></div>
    <?php else: ?>
    <div class="gmf-gd-grid gmf-gd-grid--3">
        <?php foreach ($points as $p): ?>
            <article class="gmf-gd-activity">
                <span class="gmf-gd-icon" aria-hidden="true"><i data-lucide="<?= gmf_e($p['icon']) ?>"></i></span>
                <div class="gmf-gd-activity__body">
                    <h3><?= gmf_e($p['name']) ?></h3>
                    <p><?= gmf_e($p['description'] !== '' ? $p['description'] : $p['what']) ?></p>
                    <?php if ($p['conditions'] !== '' || $p['limits'] !== ''): ?><small><?= gmf_e(trim(($p['conditions'] !== '' ? $p['conditions'] . ' · ' : '') . $p['limits'], ' ·')) ?></small><?php endif; ?>
                </div>
                <span class="gmf-gd-xp">+<?= gmf_e(number_format($p['amount'])) ?> XP</span>
            </article>
        <?php endforeach; ?>
    </div>
    <?php endif; ?>
</section>

<section class="gmf-gd-card" aria-labelledby="gmf-gd-levels">
    <div class="gmf-gd-levels-head">
        <div><h2 id="gmf-gd-levels">Levels</h2><p>Gain XP to level up. Higher levels unlock more opportunities and recognition.</p></div>
        <?php if ($lvl['ladder']): ?>
        <div class="gmf-gd-current">
            <span class="gmf-gd-current__badge" aria-hidden="true"><i data-lucide="star"></i></span>
            <div>
                <small>Your current level</small>
                <strong><?= $lvl['current'] ? 'Level ' . (int)$lvl['current']['number'] : 'No level yet' ?></strong>
                <span><?= $lvl['current'] ? gmf_e($lvl['current']['name']) : 'Keep earning XP to reach the first level' ?></span>
            </div>
            <div class="gmf-gd-current__progress">
                <strong><?= gmf_e($lvl['xp_label']) ?></strong>
                <span><?= $lvl['next'] ? gmf_e($lvl['remaining_label']) . ' to reach Level ' . (int)$lvl['next']['number'] : 'You have reached the top level' ?></span>
                <div class="gmf-meter" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="<?= (int)$lvl['percent'] ?>" aria-label="Progress to the next level"><span style="width:<?= (int)$lvl['percent'] ?>%"></span></div>
            </div>
        </div>
        <?php endif; ?>
    </div>
    <?php if (!$lvl['ladder']): ?>
        <div class="gmf-gd-empty"><i data-lucide="chart-no-axes-column-increasing" aria-hidden="true"></i><div><strong>No levels are set up yet</strong><span>Levels appear here once your administrator defines them.</span></div></div>
    <?php else: ?>
    <?php
    // the line from the current level to the next fills with the progress to it: the current step's right half first,
    // then the next step's left half (--gmf-gd-fill, % of that half)
    $toNext = $lvl['next'] ? max(0, min(100, (int)$lvl['percent'])) : 0;
    $afterCurrent = false;
    ?>
    <ol class="gmf-gd-ladder" aria-label="Level ladder">
        <?php foreach ($lvl['ladder'] as $l):
            $fill = $l['current'] ? min(100, 2 * $toNext) : ($afterCurrent ? max(0, 2 * $toNext - 100) : null);
            $afterCurrent = $l['current']; ?>
            <li class="gmf-gd-step gmf-gd-step--<?= gmf_e($l['state']) ?>"<?= $l['current'] ? ' aria-current="step"' : '' ?><?= $fill !== null ? ' style="--gmf-gd-fill: ' . $fill . '%"' : '' ?>>
                <span class="gmf-gd-step__dot" aria-hidden="true"><i data-lucide="<?= $l['state'] === 'completed' ? 'check' : 'star' ?>"></i></span>
                <strong>Level <?= (int)$l['number'] ?></strong>
                <span><?= gmf_e($l['name']) ?></span>
                <small><?= gmf_e($l['min_label']) ?></small>
            </li>
        <?php endforeach; ?>
    </ol>
    <?php endif; ?>
</section>

<section class="gmf-gd-card" aria-labelledby="gmf-gd-badges">
    <div class="gmf-gd-head">
        <div><h2 id="gmf-gd-badges">Badges</h2><p>Collect badges by completing specific activities. Each badge has a unique requirement.</p></div>
        <a class="gmf-gd-link" href="index.php?r=lms/gamification/badges">See all badges <i data-lucide="arrow-right" aria-hidden="true"></i></a>
    </div>
    <?php if (!$badges): ?>
        <div class="gmf-gd-empty"><i data-lucide="award" aria-hidden="true"></i><div><strong>No badges yet</strong><span>Badges appear here once they are created.</span></div></div>
    <?php else: ?>
    <div class="gmf-gd-grid gmf-gd-grid--4">
        <?php foreach ($badges as $b): ?>
            <article class="gmf-gd-badge<?= $b['earned'] ? ' is-earned' : '' ?>">
                <div class="gmf-gd-badge__top">
                    <span class="gmf-gd-icon gmf-gd-icon--badge" aria-hidden="true"><?php if ($b['artwork_url']): ?><img src="<?= gmf_e($b['artwork_url']) ?>" alt="" width="40" height="40" loading="lazy"><?php else: ?><i data-lucide="<?= gmf_e($b['icon'] ?: 'award') ?>"></i><?php endif; ?></span>
                    <div><h3><?= gmf_e($b['name']) ?></h3><?php if ($b['earned']): ?><span class="gmf-gd-chip gmf-gd-chip--earned"><i data-lucide="check" aria-hidden="true"></i> Earned</span><?php endif; ?></div>
                </div>
                <p><?= gmf_e($b['description']) ?></p>
                <?php if ($b['manual']): ?>
                    <small class="gmf-gd-note"><i data-lucide="user-check" aria-hidden="true"></i> Awarded by an administrator. You can't unlock it on your own.</small>
                <?php else: ?>
                    <small class="gmf-gd-note"><?= gmf_e($b['requirement']) ?></small>
                    <?php if ($b['progress']): ?>
                        <div class="gmf-gd-progress"><div class="gmf-meter" role="progressbar" aria-valuemin="0" aria-valuemax="<?= (int)$b['progress']['target'] ?>" aria-valuenow="<?= (int)$b['progress']['current'] ?>" aria-label="<?= gmf_e($b['name']) ?> progress"><span style="width:<?= (int)$b['progress']['percent'] ?>%"></span></div><span><?= (int)$b['progress']['current'] ?>/<?= (int)$b['progress']['target'] ?></span></div>
                    <?php endif; ?>
                <?php endif; ?>
            </article>
        <?php endforeach; ?>
    </div>
    <?php endif; ?>
</section>

<section class="gmf-gd-card" aria-labelledby="gmf-gd-rewards">
    <h2 id="gmf-gd-rewards" class="gmf-gd-plain-title">Rewards: two different ways</h2>
    <div class="gmf-gd-two">
        <article class="gmf-gd-way gmf-gd-way--points">
            <span class="gmf-gd-way__icon" aria-hidden="true"><i data-lucide="coins"></i></span>
            <div>
                <h3>Redeem your points</h3>
                <p>Spend points you have earned on items in the reward catalogue. Points are reserved when you request a reward and returned if the request is rejected or cancelled. Your level and rank don't change.</p>
                <?php if ((int)$rewards['redeemable'] > 0): ?><p class="gmf-gd-way__count"><?= (int)$rewards['redeemable'] ?> reward<?= (int)$rewards['redeemable'] === 1 ? '' : 's' ?> available now</p><?php endif; ?>
                <a class="gmf-btn" href="<?= gmf_e($rewardsUrl) ?>">View available rewards</a>
            </div>
        </article>
        <article class="gmf-gd-way gmf-gd-way--gifts">
            <span class="gmf-gd-way__icon" aria-hidden="true"><i data-lucide="gift"></i></span>
            <div>
                <h3>Earn gifts in challenges</h3>
                <p>Some challenges award a gift when you complete them. These gifts don't cost any points, and joining or starting a challenge isn't enough: you earn it by completing it, and some gifts go to the first few who finish.</p>
                <?php if ((int)$rewards['gift_challenges'] > 0): ?><p class="gmf-gd-way__count"><?= (int)$rewards['gift_challenges'] ?> challenge<?= (int)$rewards['gift_challenges'] === 1 ? '' : 's' ?> offering a gift</p><?php endif; ?>
                <a class="gmf-btn gmf-btn--accent" href="index.php?r=lms/gamification/challenges">See challenges</a>
            </div>
        </article>
    </div>
</section>
</div>
<?php include __DIR__ . '/partials/_page-close.php'; ?>
