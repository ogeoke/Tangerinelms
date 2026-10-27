<?php

namespace Plugin\Gamification\Polls;

/**
 * A poll's effective state at an LMS-local time. Stored: status ("active"),
 * closed_at (closed early by an admin), archived_at (deleted with response
 * history: kept, hidden) and the window; everything else is derived:
 *
 *   archived   deleted by an admin but kept for its history: hidden
 *   closed     closed early by an admin
 *   ended      past its end date
 *   scheduled  before its start date
 *   active     open: learners may respond
 *
 * Window: start date 00:00:00 to end date 23:59:59, LMS timezone.
 * Admin labels: Active, Scheduled, Completed (ended), Closed (closed early).
 * Learner states: active, upcoming (scheduled), closed (ended or closed).
 */
final class PollState
{
    public const ACTIVE = 'active';
    public const SCHEDULED = 'scheduled';
    public const ENDED = 'ended';
    public const CLOSED = 'closed';
    public const ARCHIVED = 'archived';

    public static function of(array $poll, string $local): string
    {
        if ($poll['archived_at'] !== null) {
            return self::ARCHIVED;
        }
        if ($poll['closed_at'] !== null) {
            return self::CLOSED;
        }
        if ($poll['end_at'] !== null && $local > $poll['end_at']) {
            return self::ENDED;
        }
        if ($poll['start_at'] !== null && $local < $poll['start_at']) {
            return self::SCHEDULED;
        }
        return self::ACTIVE;
    }

    public static function adminLabel(string $state): string
    {
        return [self::ACTIVE => 'Active', self::SCHEDULED => 'Scheduled', self::ENDED => 'Completed', self::CLOSED => 'Closed', self::ARCHIVED => 'Closed'][$state] ?? 'Active';
    }

    public static function learnerState(string $state): string
    {
        return [self::ACTIVE => 'active', self::SCHEDULED => 'upcoming'][$state] ?? 'closed';
    }
}
