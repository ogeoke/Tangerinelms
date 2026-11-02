<?php
defined('IN_TANGERINE365') or exit('Direct access is forbidden.');

use Plugin\Gamification\Support\GamificationMockData;

// Learner Achievements: "Still to unlock" and "Unlocked" sections of compact
// achievement cards (two per row on a normal width, one when narrow - see
// .gmf-achievements), from LearnerCatalogService::achievements(). Rewards use
// the configured point terminology. The card state (locked / in_progress /
// earned) and progress are decided server-side from the progress
// AchievementEvaluator recorded; a locked card shows its goal, never an
// estimated percentage. Icon tones rotate through the shared
// pastel palette for variety.
$gmfTitle = 'Achievements';
$gmfSubtitle = 'Track your progress toward long-term goals.';
include __DIR__ . '/partials/_page-open.php';
$inProgress = array_values(array_filter($achievements, static fn($a) => $a['state'] !== 'earned'));
$unlocked = array_values(array_filter($achievements, static fn($a) => $a['state'] === 'earned'));
$tones = ['green', 'blue', 'orange', 'purple', 'cyan', 'pink', 'amber'];
$tone = static fn(array $a): string => $tones[$a['id'] % count($tones)];
$reward = static fn(array $a): string => '+' . GamificationMockData::formatXp((int)$a['xp_reward']);
?>
<div class="gmf-achievements">
    <section class="gmf-achievements__section" aria-labelledby="gmf-ach-progress-title">
        <div class="gmf-section-head">
            <h2 id="gmf-ach-progress-title">Still to unlock</h2>
            <p>Achievements you haven't unlocked yet.</p>
        </div>
        <?php if ($inProgress): ?>
            <ul class="gmf-ach-grid">
                <?php foreach ($inProgress as $a): $pct = (int)min(100, round(($a['current'] / max(1, $a['target'])) * 100)); ?>
                    <li class="gmf-ach-card">
                        <span class="gmf-ach-card__icon gmf-pastel-<?= gmf_e($tone($a)) ?>" aria-hidden="true"><i data-lucide="<?= gmf_e($a['icon']) ?>"></i></span>
                        <div class="gmf-ach-card__body">
                            <div class="gmf-ach-card__top">
                                <div class="gmf-ach-card__text">
                                    <h3 class="gmf-ach-card__title"><?= gmf_e($a['name']) ?></h3>
                                    <p class="gmf-ach-card__desc"><?= gmf_e($a['description']) ?></p>
                                </div>
                                <span class="gmf-xp-pill gmf-ach-card__reward"><?= gmf_e($reward($a)) ?></span>
                            </div>
                            <?php if ($a['state'] === 'in_progress'): ?>
                                <div class="gmf-meter" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="<?= $pct ?>" aria-label="<?= gmf_e($a['name']) ?> progress"><span style="width:<?= $pct ?>%"></span></div>
                                <div class="gmf-ach-card__progress"><span><?= (int)$a['current'] ?> / <?= (int)$a['target'] ?></span><span><?= $pct ?>%</span></div>
                            <?php else: ?>
                                <div class="gmf-ach-card__progress"><span><i data-lucide="lock" aria-hidden="true"></i> Locked</span><span>Goal: <?= number_format((int)$a['target']) ?></span></div>
                            <?php endif; ?>
                        </div>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php else: ?>
            <div class="gmf-card"><?php gmf_empty_state('party-popper', 'Nothing left to unlock', "You've unlocked every available achievement."); ?></div>
        <?php endif; ?>
    </section>

    <section class="gmf-achievements__section" aria-labelledby="gmf-ach-unlocked-title">
        <div class="gmf-section-head">
            <h2 id="gmf-ach-unlocked-title">Unlocked</h2>
            <p>Achievements you've earned. Keep going!</p>
        </div>
        <?php if ($unlocked): ?>
            <ul class="gmf-ach-grid">
                <?php foreach ($unlocked as $a): $earnedAt = !empty($a['unlocked_at']) ? strtotime($a['unlocked_at']) : null; ?>
                    <li class="gmf-ach-card gmf-ach-card--unlocked">
                        <span class="gmf-ach-card__icon gmf-pastel-<?= gmf_e($tone($a)) ?>" aria-hidden="true"><i data-lucide="<?= gmf_e($a['icon']) ?>"></i></span>
                        <div class="gmf-ach-card__body">
                            <div class="gmf-ach-card__top">
                                <div class="gmf-ach-card__text">
                                    <h3 class="gmf-ach-card__title"><?= gmf_e($a['name']) ?> <span class="gmf-ach-card__check"><i data-lucide="circle-check" aria-hidden="true"></i><span class="gmf-sr-only">Unlocked</span></span></h3>
                                    <p class="gmf-ach-card__desc"><?= gmf_e($a['description']) ?></p>
                                </div>
                                <?php if ($earnedAt): ?>
                                    <p class="gmf-ach-card__earned">Earned <time datetime="<?= gmf_e(date('Y-m-d', $earnedAt)) ?>"><?= gmf_e(date('M j, Y', $earnedAt)) ?></time></p>
                                <?php endif; ?>
                            </div>
                            <span class="gmf-xp-pill gmf-xp-pill--earned"><?= gmf_e($reward($a)) ?> earned</span>
                        </div>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php else: ?>
            <div class="gmf-card"><?php gmf_empty_state('trophy', 'No achievements unlocked yet', "Here's how to start: complete a course or pass an assessment."); ?></div>
        <?php endif; ?>
    </section>
</div>
<?php include __DIR__ . '/partials/_page-close.php'; ?>
