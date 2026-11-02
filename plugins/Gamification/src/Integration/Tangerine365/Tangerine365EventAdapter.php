<?php

namespace Plugin\Gamification\Integration\Tangerine365;

use Plugin\Gamification\Events\NormalizedEvent;
use Plugin\Gamification\Repositories\LmsSourceRepository;

/**
 * Maps one Tangerine365 event to Gamification's normalized vocabulary - and does
 * nothing else. In two steps:
 *
 *   capture()    at dispatch time, from the Tangerine365 payload only (no database,
 *                no session): the scalars that identify what happened, one
 *                capture per learner, or nothing when the payload is not a
 *                case this adapter maps (wrong status, 2FA pending, ...).
 *   normalize()  when the event is processed (see LmsEventDispatcher): reads
 *                the PERSISTED Tangerine365 state through LmsSourceRepository
 *                (read-only) and builds the NormalizedEvents, with a
 *                deterministic occurrence identity taken from that state.
 *
 * Time: every NormalizedEvent occurs at $observedAt, the instant Tangerine365 raised
 * the event (application clock, taken by the bridge at dispatch). Persisted
 * Tangerine365 dates are used only as identity, verbatim: Tangerine365 writes them with
 * PHP date() or the database's NOW(), whose timezones differ when
 * set_mysql_tz is off, so they are not trusted as instants.
 *
 * Adapters never calculate XP, read rules, write the ledger / balances /
 * grants, apply conditions or frequency, or touch the database other than
 * through LmsSourceRepository. RuleEngine decides everything else.
 */
interface Tangerine365EventAdapter
{
    /** @return list<array<string, int|string|null>> */
    public function capture(string $tangerine365Event, array $args): array;

    /** @return list<NormalizedEvent> */
    public function normalize(array $capture, LmsSourceRepository $source, \DateTimeImmutable $observedAt): array;
}
