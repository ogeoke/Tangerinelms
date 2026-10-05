<?php

namespace Plugin\Gamification\Services;

use Plugin\Gamification\Catalog\BadgeOptions;
use Plugin\Gamification\Infrastructure\Db;
use Plugin\Gamification\Repositories\AchievementRepository;
use Plugin\Gamification\Repositories\AchievementSourceRepository;
use Plugin\Gamification\Repositories\BadgeRepository;
use Plugin\Gamification\Repositories\LearnerProgressRepository;
use Plugin\Gamification\Repositories\UserBadgeRepository;

/**
 * What the signed-in learner sees of levels, badges and achievements -
 * from stored data only. Nothing is estimated: a badge or achievement the
 * learner has not been awarded is shown as locked or with the progress
 * AchievementEvaluator recorded from trusted sources (M7); nothing is
 * computed or evaluated on a page view.
 *
 * A disabled badge / achievement stays visible to learners who earned it
 * (it is part of their history) and is hidden from everyone else.
 */
final class LearnerCatalogService
{
    /** A badge counts as "recently earned" for this many days. */
    public const RECENT_DAYS = 14;

    private Db $db;
    private BadgeCatalogService $badgeCatalog;
    private string $filesBaseUrl;

    public function __construct(Db $db, BadgeCatalogService $badgeCatalog, string $filesBaseUrl)
    {
        $this->db = $db;
        $this->badgeCatalog = $badgeCatalog;
        $this->filesBaseUrl = $filesBaseUrl;
    }

    /** Level, balance and progress to the next level. */
    public function level(int $userId): array
    {
        $xp = (new LearnerProgressRepository($this->db))->balance($userId);
        $p = (new LevelService($this->db))->progress($xp);
        $shape = static fn(?array $l): ?array => $l === null ? null : ['id' => $l['id'], 'number' => $l['level_number'], 'name' => $l['name'], 'min_xp' => $l['min_xp'], 'icon' => $l['icon'] ?? 'star', 'tone' => $l['tone'] ?? 'blue'];
        return ['xp' => $xp, 'level' => $shape($p['current']), 'next' => $shape($p['next']), 'percent' => $p['percent'], 'remaining' => $p['remaining']];
    }

    /**
     * The learner Badges gallery: one view model per visible badge (grid
     * and list share it) plus the filter counts.
     */
    public function badgeGallery(int $userId, TerminologyService $terms): array
    {
        $held = (new UserBadgeRepository($this->db))->heldBy($userId);
        $ruleNames = $this->badgeCatalog->ruleNames();
        $recentFrom = strtotime('-' . self::RECENT_DAYS . ' days', strtotime('today'));
        $items = [];
        foreach ((new BadgeRepository($this->db))->all() as $b) {
            $h = $held[$b['id']] ?? null;
            if ($h === null && !$b['active']) {
                continue;
            }
            $earnedAt = $h ? substr($h['earned_at'], 0, 10) : null;
            $items[] = [
                'id' => $b['id'], 'name' => $b['name'], 'description' => $b['description'],
                'requirement' => $this->badgeCatalog->criteriaText($b, $ruleNames),
                'icon' => $b['icon'], 'tone' => BadgeOptions::tone($b['rarity']), 'rarity' => $b['rarity'],
                'rarity_rank' => BadgeOptions::rarityRank($b['rarity']),
                'artwork_url' => $this->badgeCatalog->artwork()->url($b['image_path'], $this->filesBaseUrl),
                'xp' => $b['xp_reward'], 'xp_label' => $terms->formatXp($b['xp_reward']),
                'earned' => $h !== null, 'times' => $h['times'] ?? 0,
                'earned_at' => $earnedAt,
                'earned_long' => $earnedAt ? date('j M Y', strtotime($earnedAt)) : null,
                'earned_short' => $earnedAt ? date('M j, Y', strtotime($earnedAt)) : null,
                'recent' => $h !== null && strtotime($h['earned_at']) >= $recentFrom,
                'progress' => null,
            ];
        }
        $count = static fn(callable $test): int => count(array_filter($items, $test));
        return [
            'badges' => $items,
            'counts' => ['all' => count($items), 'earned' => $count(static fn($b) => $b['earned']), 'recent' => $count(static fn($b) => $b['recent']), 'locked' => $count(static fn($b) => !$b['earned'])],
            'recentDays' => self::RECENT_DAYS,
        ];
    }

    /** Badges the learner holds, most recent first (Hub "Recent Badges"). */
    public function recentBadges(int $userId, int $limit, TerminologyService $terms): array
    {
        $earned = array_values(array_filter($this->badgeGallery($userId, $terms)['badges'], static fn($b) => $b['earned']));
        usort($earned, static fn($a, $b) => strcmp((string)$b['earned_at'], (string)$a['earned_at']) ?: $b['id'] <=> $a['id']);
        return array_slice($earned, 0, $limit);
    }

    /**
     * The learner Achievements page: active achievements plus disabled ones
     * the learner unlocked. Everything is decided here, from stored data:
     *   state        'earned' (an unlock row), 'in_progress' (recorded
     *                progress above 0) or 'locked'
     *   current      the progress AchievementEvaluator recorded from trusted
     *                sources (the target once earned), never estimated here
     *   unlocked_at  the trusted earned time
     * Types with no trusted source yet (streaks, learning hours) stay locked.
     */
    public function achievements(int $userId): array
    {
        $repo = new AchievementRepository($this->db);
        $mine = $repo->rowsForLearner($userId);
        $out = [];
        foreach ($repo->all() as $a) {
            $row = $mine[$a['id']] ?? null;
            $unlocked = $row !== null && $row['unlocked_at'] !== null;
            if (!$unlocked && !$a['active']) {
                continue;
            }
            $target = max(1, $a['target']);
            $tracked = !in_array($a['type'], AchievementSourceRepository::UNTRACKED, true);
            // An admin-revoked unlock (M8b) is history that is never re-earned (M7): shown locked, without progress.
            $revoked = $row !== null && !empty($row['revoked']);
            $current = $unlocked ? $target : ($tracked && !$revoked ? max(0, min($target - 1, $row['current_progress'] ?? 0)) : 0);
            $out[] = [
                'id' => $a['id'], 'name' => $a['name'], 'description' => $a['description'], 'icon' => $a['icon'],
                'target' => $target, 'current' => $current,
                'state' => $unlocked ? 'earned' : ($current > 0 ? 'in_progress' : 'locked'),
                'tracked' => $tracked, 'xp_reward' => $a['xp_reward'], 'unlocked_at' => $unlocked ? $row['unlocked_at'] : null,
            ];
        }
        return $out;
    }

    /** Hub counters. */
    public function counts(int $userId): array
    {
        $month = date('Y-m');
        $held = (new UserBadgeRepository($this->db))->heldBy($userId);
        $unlocked = array_filter((new AchievementRepository($this->db))->rowsForLearner($userId), static fn($r) => $r['unlocked_at'] !== null);
        return [
            'badges' => count($held),
            'badges_this_month' => count(array_filter($held, static fn($h) => str_starts_with($h['earned_at'], $month))),
            'achievements' => count($unlocked),
            'achievements_this_month' => count(array_filter($unlocked, static fn($r) => str_starts_with((string)$r['unlocked_at'], $month))),
        ];
    }
}
