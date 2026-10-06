<?php

namespace Plugin\Gamification\Reports;

/**
 * A report's date range as instants: [from 00:00, the day after "to"
 * 00:00) in the LMS timezone (PHP's default zone, DST-aware). The browser's
 * timezone never takes part. Columns written by PHP (badge awarded_at,
 * achievement unlocked_at, challenge / quiz / poll times) compare with these
 * instants as LMS-local wall times; the ledger's database-clock created_at
 * is converted by its own repository (DatabaseClock).
 */
final class ReportRange
{
    public \DateTimeImmutable $from;
    public \DateTimeImmutable $to;

    private function __construct(\DateTimeImmutable $from, \DateTimeImmutable $to)
    {
        $this->from = $from;
        $this->to = $to;
    }

    /** From validated Y-m-d days (from <= to), "to" inclusive as a day. */
    public static function of(string $fromDay, string $toDay): self
    {
        $tz = new \DateTimeZone(date_default_timezone_get());
        $from = new \DateTimeImmutable($fromDay . ' 00:00:00', $tz);
        $to = (new \DateTimeImmutable($toDay . ' 00:00:00', $tz))->modify('+1 day');
        return new self($from, $to);
    }
}
