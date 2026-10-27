<?php

namespace Plugin\Gamification\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Plugin\Gamification\Streaks\StreakPresenter;

/** Streak Tracking S4: the Hub streak tile and Seven-Day card text. */
final class StreakPresenterTest extends TestCase
{
    private static function view(bool $tracked, int $current, int $longest, bool $risk, array $states = ['missed', 'missed', 'missed', 'missed', 'missed', 'missed', 'pending']): array
    {
        $week = [];
        foreach ($states as $i => $state) {
            $week[] = ['date' => sprintf('2026-10-%02d', 9 + $i), 'state' => $state, 'today' => $i === 6];
        }
        return ['tracked' => $tracked, 'current' => $current, 'longest' => $longest, 'at_risk' => $risk, 'last_day' => null, 'week' => $week];
    }

    public function testEmptyStateTellsHowToStartInEachMode(): void
    {
        foreach (StreakPresenter::START as $mode => $text) {
            $hub = StreakPresenter::hub(self::view(false, 0, 0, false), $mode);
            $this->assertSame(['0 days', $text, false], [$hub['value'], $hub['note'], $hub['tracked']], $mode);
        }
        $this->assertSame(StreakPresenter::START['course_progress'], StreakPresenter::hub(self::view(false, 0, 0, false), 'unknown')['note'], 'unknown mode: the default text');
    }

    public function testActiveAtRiskAndExpired(): void
    {
        $this->assertSame(['1 day', 'Longest: 1 day'], array_values(array_intersect_key(StreakPresenter::hub(self::view(true, 1, 1, false), 'any'), ['value' => 1, 'note' => 1])));
        $this->assertSame(['4 days', StreakPresenter::AT_RISK], array_values(array_intersect_key(StreakPresenter::hub(self::view(true, 4, 9, true), 'any'), ['value' => 1, 'note' => 1])));
        $this->assertSame(['0 days', 'Longest: 9 days'], array_values(array_intersect_key(StreakPresenter::hub(self::view(true, 0, 9, false), 'any'), ['value' => 1, 'note' => 1])), 'expired: 0, never the old run');
        $this->assertSame('0 days', StreakPresenter::hub(self::view(true, -5, 2, false), 'any')['value'], 'never negative');
    }

    public function testWeekLabelsAndStates(): void
    {
        $hub = StreakPresenter::hub(self::view(true, 2, 2, false, ['done', 'missed', 'bogus', 'missed', 'missed', 'done', 'done']), 'any');
        $this->assertSame(['Fri', 'Sat', 'Sun', 'Mon', 'Tue', 'Wed', 'Thu'], array_column($hub['days'], 'label'));
        $this->assertSame('Thursday', $hub['days'][6]['name']);
        $this->assertSame(['done', 'missed', 'missed', 'missed', 'missed', 'done', 'done'], array_column($hub['days'], 'state'), 'an unknown state is never shown as activity');
        $this->assertSame([false, false, false, false, false, false, true], array_column($hub['days'], 'today'));
    }
}
