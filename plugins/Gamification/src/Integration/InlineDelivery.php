<?php

namespace Plugin\Gamification\Integration;

use Plugin\Gamification\Infrastructure\Db;
use Plugin\Gamification\Services\EventSubscribers;
use Plugin\Gamification\Services\RuleEngine;

/**
 * Processes outbox rows the plugin itself queued in a request (a poll
 * response's poll.completed) right after their transaction committed, the
 * same way LmsEventDispatcher processes LMS events inline: the production
 * OutboxProcessor (RuleEngine + plugin subscribers). Never throws: what
 * fails here stays in the outbox for the event worker (tools/process-events.php).
 */
final class InlineDelivery
{
    /** @return callable(Db, list<int>): void */
    public static function production(): callable
    {
        return static function (Db $db, array $ids): void {
            if ($ids === []) {
                return;
            }
            $log = static function (string $message): void {
                error_log('[Gamification] ' . $message);
            };
            try {
                (new OutboxProcessor($db, static fn(Db $scoped): RuleEngine => new RuleEngine($scoped), $log, null, [], null, [EventSubscribers::class, 'for']))->processIds($ids);
            } catch (\Throwable $e) {
                $log('Events left for the event worker (' . $e->getMessage() . ')');
            }
        };
    }
}
