<?php

namespace Plugin\Gamification\Services;

use Plugin\Gamification\Infrastructure\Db;
use Plugin\Gamification\Repositories\EventLogRepository;
use Plugin\Gamification\Repositories\OutboxRepository;
use Plugin\Gamification\Streaks\StreakCategory;

/**
 * Streak Tracking S3: controlled historical backfill - the audit and the
 * decision. Historical streak days may only come from a source that proves,
 * for every record: the original event type, the trusted tenant, the
 * subject learner, the original occurrence time, that the learner caused it
 * (approved decision 1.6: mandatory, fail closed), that it was accepted and
 * processed, and a deduplicated occurrence identity.
 *
 * The plugin's stored history does not:
 *
 *   event_log     type, tenant, learner and occurrence time - but NO actor
 *                 (the column never existed), so no row can be shown to be
 *                 learner-initiated; one row per processing ATTEMPT (results
 *                 rewarded / no_rules / no_match / duplicate / skipped /
 *                 failed / rejected),
 *                 without the occurrence identity, so repeated deliveries
 *                 cannot be deduplicated reliably; written best-effort (a
 *                 failed log write never stopped processing), so it is not
 *                 complete either; and it only starts when the plugin was
 *                 installed.
 *   event_outbox  has the identity and, since S2, the actor - but every row
 *                 with a learner actor was delivered to StreakTracker when it
 *                 was processed (the actor columns and the tracker shipped
 *                 together), so it holds no day that is not already
 *                 recorded; earlier rows have no actor (unknown); processed
 *                 rows are deleted after 14 days.
 *
 * So no authoritative backfill is possible: backfill() is an explicit no-op
 * that writes nothing and explains why, with read-only counts of what was
 * examined. It never invents a day, never treats an unattributed event as
 * learner-initiated, never reads a Poll (no Poll event is a streak event)
 * and never awards anything. Streak history starts with S2 recording.
 */
final class StreakBackfillService
{
    private Db $db;

    public function __construct(Db $db)
    {
        $this->db = $db;
    }

    /**
     * @return array{supported: bool, written: int, reason: string, requirements: array<string, array<string, string>>, examined: array<string, mixed>}
     */
    public function backfill(): array
    {
        $events = StreakCategory::events();
        return [
            'supported' => false,
            'written' => 0,
            'reason' => 'No stored source proves learner actor attribution and a deduplicated, accepted occurrence for historical events: '
                . 'event_log has no actor and one row per processing attempt; the outbox actor exists only since S2, whose events are already recorded. '
                . 'Nothing was written; streak history starts with live recording (S2).',
            'requirements' => [
                'event_log' => [
                    'event_type' => 'yes', 'tenant' => 'yes', 'learner' => 'yes', 'occurrence_time' => 'yes (LMS time zone)',
                    'learner_actor' => 'no - not stored', 'accepted_processing' => 'partial - one row per attempt, written best-effort',
                    'deduplicated_identity' => 'no - occurrence identity not stored',
                ],
                'event_outbox' => [
                    'event_type' => 'yes', 'tenant' => 'yes', 'learner' => 'yes', 'occurrence_time' => 'yes (UTC)',
                    'learner_actor' => 'only since S2 - already recorded live', 'accepted_processing' => 'yes (status)',
                    'deduplicated_identity' => 'yes (dedupe_hash) - processed rows kept 14 days',
                ],
            ],
            'examined' => [
                'events' => $events,
                'event_log_by_result' => (new EventLogRepository($this->db))->countsByResult($events),
                'outbox_by_actor' => (new OutboxRepository($this->db))->actorCounts($events, $this->db->scope()),
            ],
        ];
    }
}
