<?php

namespace Plugin\Gamification\Rules;

/**
 * Historical completion protection: whether an activity's ORIGINAL
 * completion time (NormalizedEvent::completedAt(), from the persisted LMS
 * record) makes it eligible for something that became active at
 * $activeSince (a rule's or an achievement's active_since).
 *
 *   activeSince null       legacy item without a cutoff: always eligible
 *                          (its behaviour before this protection existed)
 *   completedAt null       the original time could not be established:
 *                          NOT eligible (fail closed, never guessed)
 *   completedAt < since    completed before the item became active: NOT
 *                          eligible - Tangerine365 reporting an old completion again
 *                          (a re-opened learning object...) earns nothing
 *   otherwise              eligible
 *
 * Times are compared as instants (UTC). The reason is safe to show and to
 * log: it names no learner.
 */
final class ActivationCutoff
{
    /** @var (callable(): \DateTimeImmutable)|null TESTS ONLY (useClock): the time new activations get; null = the real clock. */
    private static $clock = null;

    /**
     * TESTS ONLY: pins the time rules and achievements become active (the
     * behaviour suites replay fixed historical dates against fixtures that
     * must count as active long before). Production code never calls it
     * (DefaultsLifecycleArchitectureTest); null restores the real clock.
     */
    public static function useClock(?callable $clock): void
    {
        self::$clock = $clock;
    }

    /** @return string|null why the activity is not eligible, or null when it is */
    public static function reason(?\DateTimeImmutable $activeSince, ?\DateTimeImmutable $completedAt, string $what = 'rule'): ?string
    {
        if ($activeSince === null) {
            return null;
        }
        if ($completedAt === null) {
            return 'historical protection: the original completion time is unknown, so it is not counted for this ' . $what;
        }
        if ($completedAt < $activeSince) {
            return 'historical protection: completed ' . self::utc($completedAt) . ', before this ' . $what . ' became active (' . self::utc($activeSince) . ')';
        }
        return null;
    }

    /** A stored UTC 'Y-m-d H:i:s' (active_since) as an instant; null when empty or unusable. */
    public static function fromStored($value): ?\DateTimeImmutable
    {
        if ($value === null || $value === '') {
            return null;
        }
        $at = \DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', substr((string)$value, 0, 19), new \DateTimeZone('UTC'));
        return $at === false ? null : $at;
    }

    /** The current instant as stored in active_since (UTC, whole seconds). */
    public static function now(?\DateTimeImmutable $now = null): \DateTimeImmutable
    {
        $at = ($now ?? (self::$clock !== null ? (self::$clock)() : new \DateTimeImmutable('now')))->setTimezone(new \DateTimeZone('UTC'));
        return $at->setTime((int)$at->format('H'), (int)$at->format('i'), (int)$at->format('s'));
    }

    private static function utc(\DateTimeImmutable $at): string
    {
        return $at->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s') . ' UTC';
    }
}
