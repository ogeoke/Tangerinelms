<?php

namespace Plugin\Gamification\Challenges;

/**
 * A challenge's effective state at an LMS-local time. Stored: status
 * ("active" = enabled / "disabled"), ended_at (ended early), the window and
 * max_winners; everything else is derived, never stored:
 *
 *   disabled   an admin disabled it: hidden from learners, counts nothing
 *   ended      ended early, or past its end date
 *   closed     every winner slot is taken (max_winners > 0)
 *   scheduled  before its start
 *   active     open: learners take part, events count
 *
 * Admin labels: Active, Scheduled, Completed (ended / closed), Disabled.
 */
final class ChallengeState
{
    public const ACTIVE = 'active';
    public const SCHEDULED = 'scheduled';
    public const ENDED = 'ended';
    public const CLOSED = 'closed';
    public const DISABLED = 'disabled';

    public static function of(array $challenge, string $local, ?int $completed = null): string
    {
        if ($challenge['status'] === 'disabled') {
            return self::DISABLED;
        }
        if ($challenge['ended_at'] !== null || ($challenge['end_at'] !== null && $local > $challenge['end_at'])) {
            return self::ENDED;
        }
        $done = $completed ?? (int)($challenge['completed'] ?? 0);
        if ($challenge['max_winners'] > 0 && $done >= $challenge['max_winners']) {
            return self::CLOSED;
        }
        if ($challenge['start_at'] !== null && $local < $challenge['start_at']) {
            return self::SCHEDULED;
        }
        return self::ACTIVE;
    }

    public static function adminLabel(string $state): string
    {
        return [self::ACTIVE => 'Active', self::SCHEDULED => 'Scheduled', self::ENDED => 'Completed', self::CLOSED => 'Completed', self::DISABLED => 'Disabled'][$state] ?? 'Active';
    }

    /** "Y-m-d H:i:s" in the LMS timezone. */
    public static function local(\DateTimeImmutable $at, \DateTimeZone $zone): string
    {
        return $at->setTimezone($zone)->format('Y-m-d H:i:s');
    }
}
