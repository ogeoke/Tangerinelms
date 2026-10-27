<?php

namespace Plugin\Gamification\Services;

use Plugin\Gamification\Infrastructure\Db;
use Plugin\Gamification\Repositories\LevelRepository;

/**
 * Level for an effective XP balance, from the tenant's persistent ladder
 * (active, non-archived rows of learning_gamification_levels).
 *
 * The level is the highest threshold not above the balance: with thresholds
 * 0 / 1,000 / 2,500, a balance of 999 is level 1, 1,000 is level 2, 2,499 is
 * level 2 and 2,500 is level 3. Levels follow the balance both ways, so a
 * deduction or reversal can move a learner down. With no levels configured,
 * or a balance below the lowest threshold, the learner has no level (null).
 * Equal thresholds are resolved by the higher level number.
 */
final class LevelService
{
    private LevelRepository $levels;
    private ?array $ladder = null;

    public function __construct(Db $db)
    {
        $this->levels = new LevelRepository($db);
    }

    /** @return array{id: int, level_number: int, name: string, min_xp: int}|null */
    public function levelFor(int $xp): ?array
    {
        $current = null;
        foreach ($this->ladder() as $level) {
            if ($level['min_xp'] <= $xp) {
                $current = $level;
            }
        }
        return $current;
    }

    /** The next level above the balance, or null at the top / with no ladder. */
    public function nextLevelFor(int $xp): ?array
    {
        foreach ($this->ladder() as $level) {
            if ($level['min_xp'] > $xp) {
                return $level;
            }
        }
        return null;
    }

    /**
     * Progress toward the next level: percent 0-100 (100 at the top level),
     * XP still needed (0 at the top).
     *
     * @return array{current: ?array, next: ?array, percent: int, remaining: int}
     */
    public function progress(int $xp): array
    {
        $current = $this->levelFor($xp);
        $next = $this->nextLevelFor($xp);
        if ($next === null) {
            return ['current' => $current, 'next' => null, 'percent' => 100, 'remaining' => 0];
        }
        $floor = $current['min_xp'] ?? 0;
        $span = max(1, $next['min_xp'] - $floor);
        return ['current' => $current, 'next' => $next, 'percent' => (int)floor(max(0, $xp - $floor) * 100 / $span), 'remaining' => $next['min_xp'] - $xp];
    }

    /** @return array<int, array{id: int, level_number: int, name: string, min_xp: int}> */
    private function ladder(): array
    {
        return $this->ladder ??= $this->levels->activeLadder();
    }
}
