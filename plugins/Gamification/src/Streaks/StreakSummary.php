<?php

namespace Plugin\Gamification\Streaks;

/**
 * A learner's streak, as cached on the user_state row:
 *
 *   lastDay   last_activity_date - the most recent qualifying day (LMS
 *             timezone), null when the learner has none (untracked)
 *   run       current_streak - the length of the run of consecutive
 *             qualifying days ENDING ON lastDay. It is NOT the streak as of
 *             today: a run whose last day is before yesterday has expired.
 *   longest   longest_streak - the longest run ever recorded
 *
 * The effective current streak (what every screen, report and sort shows)
 * is current($today): the run while lastDay is today or yesterday (the grace
 * day: a streak breaks only once a full calendar day passed without
 * qualifying activity), else 0. One definition, used everywhere.
 */
final class StreakSummary
{
    public ?string $lastDay;
    public int $run;
    public int $longest;

    public function __construct(?string $lastDay, int $run, int $longest)
    {
        if ($lastDay === null) {
            $run = 0;
            $longest = 0;
        }
        if ($run < 0 || $longest < $run) {
            throw new \InvalidArgumentException('A streak run is never negative or longer than the longest run.');
        }
        $this->lastDay = $lastDay === null ? null : StreakCalculator::date($lastDay);
        $this->run = $run;
        $this->longest = $longest;
    }

    public static function none(): self
    {
        return new self(null, 0, 0);
    }

    /** A user_state row (last_activity_date, current_streak, longest_streak), or none for null. */
    public static function fromState(?array $state): self
    {
        if ($state === null || ($state['last_activity_date'] ?? null) === null || $state['last_activity_date'] === '') {
            return self::none();
        }
        // A stored row is read defensively (a cache is never trusted to be consistent; rebuild corrects it).
        $run = max(0, (int)$state['current_streak']);
        return new self((string)$state['last_activity_date'], $run, max($run, (int)$state['longest_streak']));
    }

    /** False before the first qualifying day: show "No streak yet", never a verified 0. */
    public function tracked(): bool
    {
        return $this->lastDay !== null;
    }

    /** The effective current streak on $today (Y-m-d, LMS timezone). */
    public function current(string $today): int
    {
        return $this->active($today) ? $this->run : 0;
    }

    /** Active under the grace rule: the last qualifying day is today or yesterday. */
    public function active(string $today): bool
    {
        if ($this->lastDay === null) {
            return false;
        }
        $today = StreakCalculator::date($today);
        return $this->lastDay === $today || $this->lastDay === StreakCalculator::previousDay($today);
    }

    /** Qualified yesterday, not yet today: the streak breaks if today ends without qualifying activity. */
    public function atRisk(string $today): bool
    {
        return $this->lastDay !== null && $this->lastDay === StreakCalculator::previousDay(StreakCalculator::date($today));
    }

    public function equals(self $other): bool
    {
        return $this->lastDay === $other->lastDay && $this->run === $other->run && $this->longest === $other->longest;
    }
}
