<?php

namespace Plugin\Gamification\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Plugin\Gamification\Polls\PollResults;
use Plugin\Gamification\Polls\PollState;
use Plugin\Gamification\Polls\PollTypes;

/**
 * Poll vocabulary, results arithmetic and derived state (Phase 5B).
 */
final class PollTypesTest extends TestCase
{
    public function testOnlyTheBuilderTypesExist(): void
    {
        $this->assertSame(['single_choice', 'multiple_choice', 'rating_scale'], array_keys(PollTypes::TYPES));
        $this->assertFalse(PollTypes::has('ranking'));
        $this->assertSame([1, 5], [PollTypes::RATING_MIN, PollTypes::RATING_MAX]);
        $this->assertSame('Select up to 2.', PollTypes::hint(PollTypes::MULTIPLE, 2));
        $this->assertSame('Select all that apply.', PollTypes::hint(PollTypes::MULTIPLE, null));
    }

    public function testResultsDivideByRespondents(): void
    {
        $options = [['id' => 10, 'label' => 'A'], ['id' => 11, 'label' => 'B'], ['id' => 12, 'label' => 'C']];
        $single = PollResults::of(['type' => 'single_choice'], $options, [10 => 2, 11 => 1], 3);
        $this->assertSame([[2, 67], [1, 33], [0, 0]], array_map(static fn($r) => [$r['votes'], $r['pct']], $single['rows']));
        $multi = PollResults::of(['type' => 'multiple_choice'], $options, [10 => 3, 11 => 2, 12 => 1], 4);
        $this->assertSame([75, 50, 25], array_column($multi['rows'], 'pct'), 'share of respondents, may total over 100%');
        $rating = PollResults::of(['type' => 'rating_scale'], [], [5 => 1, 4 => 2], 3);
        $this->assertSame([5, 4, 3, 2, 1], array_column($rating['rows'], 'score'));
        $this->assertSame(4.3, $rating['average']);
        $empty = PollResults::of(['type' => 'rating_scale'], [], [], 0);
        $this->assertSame([null, [0, 0, 0, 0, 0]], [$empty['average'], array_column($empty['rows'], 'pct')], 'no division by zero, no invented figures');
    }

    private static function poll(array $o = []): array
    {
        return $o + ['archived_at' => null, 'closed_at' => null, 'start_at' => '2026-03-01 00:00:00', 'end_at' => '2026-03-31 23:59:59'];
    }

    public function testStateAtTheBoundaries(): void
    {
        $p = self::poll();
        $this->assertSame(PollState::SCHEDULED, PollState::of($p, '2026-02-28 23:59:59'));
        $this->assertSame(PollState::ACTIVE, PollState::of($p, '2026-03-01 00:00:00'));
        $this->assertSame(PollState::ACTIVE, PollState::of($p, '2026-03-31 23:59:59'));
        $this->assertSame(PollState::ENDED, PollState::of($p, '2026-04-01 00:00:00'));
        $this->assertSame(PollState::CLOSED, PollState::of(self::poll(['closed_at' => '2026-03-05 10:00:00']), '2026-03-10 10:00:00'));
        $this->assertSame(PollState::ARCHIVED, PollState::of(self::poll(['archived_at' => '2026-03-05 10:00:00']), '2026-03-10 10:00:00'));
        $this->assertSame(['Active', 'Scheduled', 'Completed', 'Closed'], array_map([PollState::class, 'adminLabel'], [PollState::ACTIVE, PollState::SCHEDULED, PollState::ENDED, PollState::CLOSED]));
        $this->assertSame(['active', 'upcoming', 'closed', 'closed'], array_map([PollState::class, 'learnerState'], [PollState::ACTIVE, PollState::SCHEDULED, PollState::ENDED, PollState::CLOSED]));
    }
}
