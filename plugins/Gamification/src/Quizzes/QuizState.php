<?php

namespace Plugin\Gamification\Quizzes;

/**
 * A quiz's effective state at an LMS-local time. Stored: status ("active",
 * "closed" by an admin, "draft"), archived_at (deleted with attempt history:
 * kept, hidden) and the window; everything else is derived:
 *
 *   archived   deleted by an admin but kept for its history: hidden
 *   draft      not published (status "draft")
 *   closed     closed by an admin
 *   ended      past its end date
 *   scheduled  before its start date
 *   active     open: learners may start and submit attempts
 *
 * Window: start date 00:00:00 to end date 23:59:59, LMS timezone.
 * Admin labels (the approved status filter): Active, Scheduled, Closed
 * (closed or ended), Draft.
 */
final class QuizState
{
    public const ACTIVE = 'active';
    public const SCHEDULED = 'scheduled';
    public const ENDED = 'ended';
    public const CLOSED = 'closed';
    public const DRAFT = 'draft';
    public const ARCHIVED = 'archived';

    public static function of(array $quiz, string $local): string
    {
        if ($quiz['archived_at'] !== null) {
            return self::ARCHIVED;
        }
        if ($quiz['status'] === 'draft') {
            return self::DRAFT;
        }
        if ($quiz['status'] !== 'active') {
            return self::CLOSED;
        }
        if ($quiz['end_at'] !== null && $local > $quiz['end_at']) {
            return self::ENDED;
        }
        if ($quiz['start_at'] !== null && $local < $quiz['start_at']) {
            return self::SCHEDULED;
        }
        return self::ACTIVE;
    }

    public static function adminLabel(string $state): string
    {
        return [self::ACTIVE => 'Active', self::SCHEDULED => 'Scheduled', self::DRAFT => 'Draft'][$state] ?? 'Closed';
    }

    /** @return list<string> the admin status filter */
    public static function adminLabels(): array
    {
        return ['Active', 'Scheduled', 'Closed', 'Draft'];
    }
}
