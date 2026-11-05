<?php

namespace Plugin\Gamification\Events;

/**
 * Who caused an event (Streak Tracking S2, approved decision 1.6) - as
 * opposed to its subject, the learner the event is about
 * (NormalizedEvent::userId()).
 *
 * Captured on the server at the moment the event is raised, never from the
 * request (Infrastructure\Tangerine365Actor::current()): the authenticated Tangerine365
 * session user (Tangerine365User, the same source RequestGuard trusts), the command
 * line (an import, a scheduled task, the event worker), or unknown. It never carries a tenant: the event's tenant
 * stays the TenantScope captured with it.
 *
 * Relative to the subject an actor is:
 *
 *   learner        the authenticated subject themselves
 *   administrator  another authenticated user acting on the learner (an
 *                  administrator, instructor or manager changing a status,
 *                  a bulk action...)
 *   system         no user session: command line, import, scheduled task
 *   unknown        no reliable evidence (no authenticated session in a web
 *                  request, an event queued before attribution existed, an
 *                  unreadable stored value)
 *
 * Only "learner" counts as learner-initiated; everything else fails closed.
 * The actor is metadata: it is not part of the event's identity, so it
 * never changes deduplication, receipts or rewards.
 */
final class Actor
{
    public const USER = 'user';
    public const SYSTEM = 'system';
    public const UNKNOWN = 'unknown';

    public const LEARNER = 'learner';
    public const ADMINISTRATOR = 'administrator';

    private string $kind;
    private ?int $userId;

    private function __construct(string $kind, ?int $userId)
    {
        $this->kind = $kind;
        $this->userId = $userId;
    }

    public static function user(int $userId): self
    {
        if ($userId <= 0) {
            throw new \InvalidArgumentException('An actor user id must be positive.');
        }
        return new self(self::USER, $userId);
    }

    public static function system(): self
    {
        return new self(self::SYSTEM, null);
    }

    public static function unknown(): self
    {
        return new self(self::UNKNOWN, null);
    }

    /** From the outbox columns; anything not exactly valid is unknown (never trusted upwards). */
    public static function fromStored($kind, $userId): self
    {
        if ($kind === self::SYSTEM && ($userId === null || $userId === '')) {
            return self::system();
        }
        if ($kind === self::USER && is_scalar($userId) && preg_match('/^[1-9][0-9]{0,9}$/', (string)$userId)) {
            return self::user((int)$userId);
        }
        return self::unknown();
    }

    public function kind(): string
    {
        return $this->kind;
    }

    public function userId(): ?int
    {
        return $this->userId;
    }

    /** learner / administrator / system / unknown, relative to the event's subject. */
    public function typeFor(int $subjectUserId): string
    {
        if ($this->kind === self::USER) {
            return $this->userId === $subjectUserId ? self::LEARNER : self::ADMINISTRATOR;
        }
        return $this->kind;
    }

    /** True only when the subject learner caused the event themselves. */
    public function isLearner(int $subjectUserId): bool
    {
        return $subjectUserId > 0 && $this->typeFor($subjectUserId) === self::LEARNER;
    }
}
