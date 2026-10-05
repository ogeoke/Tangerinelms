<?php

namespace Plugin\Gamification\Services;

use Plugin\Gamification\Catalog\CatalogException;
use Plugin\Gamification\Infrastructure\Db;
use Plugin\Gamification\Repositories\AuditLogRepository;
use Plugin\Gamification\Repositories\BadgeRepository;
use Plugin\Gamification\Repositories\LearnerRepository;
use Plugin\Gamification\Repositories\NotificationRepository;
use Plugin\Gamification\Repositories\UserBadgeRepository;
use Plugin\Gamification\Rewards\GrantResult;
use Plugin\Gamification\Rewards\IdempotencyKey;
use Plugin\Gamification\Rewards\RewardRequest;

/**
 * Awards badges to learners. One grant = one transaction:
 *
 *   lock the badge row                    (serialises grants of that badge)
 *   duplicate?  grant_key already stored  -> "duplicate", nothing written
 *               (revoked grants included: a replay stays a replay)
 *   limit?      grants ever made >= max   -> "limit", nothing written
 *               (revoked grants included: max_obtainable is how many
 *               times a learner can earn the badge, so a revoke never
 *               reopens a slot)
 *   next grant number (grant_seq)         (MAX + 1 over all grants: never
 *                                          reused)
 *   XP reward through RewardEngine        (joins this transaction; key
 *                                          badge.awarded / badge:<id> /
 *                                          grant:<n>, so each grant
 *                                          occurrence's XP is paid at most
 *                                          once, and a revoke cannot make
 *                                          it payable again)
 *   insert the grant row                  (unique (badge, learner, seq) and
 *                                          unique grant_key back this up)
 *   celebration outbox row, audit (manual grants)
 *
 * If anything fails, the grant and its XP roll back together. The badge is
 * resolved only through the tenant-scoped repository and the learner must
 * belong to the tenant, so ids from a request cannot reach another tenant.
 *
 * Grant identity (grant_key): automatic grants are identified by
 * (tenant, badge, learner, source type, source ref, occurrence) - replaying
 * the same event never grants twice. A manual grant has an identity only
 * when the form sends a submission token (double-submit protection).
 */
final class BadgeService
{
    private Db $db;
    private BadgeRepository $badges;
    private UserBadgeRepository $grants;
    private LearnerRepository $learners;
    private NotificationRepository $notifications;
    private AuditLogRepository $audit;
    private RewardEngine $rewards;

    public function __construct(Db $db, ?RewardEngine $rewards = null)
    {
        $this->db = $db;
        $this->badges = new BadgeRepository($db);
        $this->grants = new UserBadgeRepository($db);
        $this->learners = new LearnerRepository($db);
        $this->notifications = new NotificationRepository($db);
        $this->audit = new AuditLogRepository($db);
        $this->rewards = $rewards ?? new RewardEngine($db);
    }

    public static function current(): self
    {
        return new self(Db::current());
    }

    /**
     * An automatic grant (rule, challenge, achievement, ...). A disabled
     * badge or a reached limit is reported, not thrown.
     *
     * @param string $sourceType one of RewardRequest::AUTOMATIC_SOURCES
     * @param string $sourceRef  what caused it, e.g. "achievement:12"
     * @param string $occurrence what makes a repeat distinct ("" = once per source)
     */
    public function grantAutomatic(int $userId, int $badgeId, string $sourceType, string $sourceRef, string $occurrence = ''): GrantResult
    {
        // Reuses IdempotencyKey's validation of the source parts.
        IdempotencyKey::forEvent('badge.granted', max(1, $userId), $sourceType, $sourceRef, null, $occurrence);
        $key = $this->key($badgeId, $userId, $sourceType, $sourceRef, $occurrence);
        return $this->grant($userId, $badgeId, $sourceType, $sourceRef, $key, null, null, false);
    }

    /**
     * A manual grant by an admin (audited, reason required). Refuses a
     * disabled badge or a learner who already holds it the maximum times.
     *
     * @param string|null $token the form's submission token (double-submit protection)
     * @throws CatalogException
     */
    public function grantManual(int $userId, int $badgeId, int $actorId, string $reason, ?string $token = null): GrantResult
    {
        $reason = trim($reason);
        if ($actorId <= 0 || $reason === '' || mb_strlen($reason) > 500 || !mb_check_encoding($reason, 'UTF-8')) {
            throw CatalogException::invalid(['reason' => 'Give a reason of at most 500 characters.']);
        }
        if ($token !== null && !preg_match('/^[A-Za-z0-9_\-]{8,64}$/', $token)) {
            throw CatalogException::invalid(['token' => 'Invalid submission.']);
        }
        $key = $token === null ? null : $this->key($badgeId, $userId, 'manual', 'submission:' . $token, '');
        return $this->grant($userId, $badgeId, 'manual', null, $key, $actorId, $reason, true);
    }

    /**
     * Revokes a learner's badge (admin, audited, reason required): the most
     * recent active grant of that badge is marked revoked - the grant row
     * stays as history. The XP the grant paid is NOT taken back (a revoke is
     * not a reversal), and achievements it helped unlock stay unlocked (M7:
     * unlocks are historical). Serialised on the badge row like grants; a
     * learner who does not hold the badge (or a second, concurrent revoke of
     * the same grant) gets a controlled refusal.
     *
     * @throws CatalogException
     */
    public function revokeManual(int $userId, int $badgeId, int $actorId, string $reason): GrantResult
    {
        $reason = trim($reason);
        if ($actorId <= 0 || $reason === '' || mb_strlen($reason) > 500 || !mb_check_encoding($reason, 'UTF-8')) {
            throw CatalogException::invalid(['reason' => 'Give a reason of at most 500 characters.']);
        }
        if ($userId <= 0) {
            throw CatalogException::notFound('learner');
        }
        return $this->db->transaction(function () use ($userId, $badgeId, $actorId, $reason): GrantResult {
            $badge = $this->badges->lock($badgeId) ?? throw CatalogException::notFound('badge');
            if (!$this->learners->belongsToScope($userId)) {
                throw CatalogException::notFound('learner');
            }
            $grant = $this->grants->latestActive($badgeId, $userId);
            if ($grant === null || !$this->grants->revoke((int)$grant['id'], $actorId, $reason, new \DateTimeImmutable('now'))) {
                throw CatalogException::conflict('This learner does not hold "' . $badge['name'] . '" (it may have been revoked already).');
            }
            $this->audit->record('badge.revoked', 'user_badge', (string)$grant['id'], $actorId,
                ['badge_id' => $badgeId, 'grant_seq' => (int)$grant['grant_seq'], 'revoked' => false],
                ['badge_id' => $badgeId, 'grant_seq' => (int)$grant['grant_seq'], 'revoked' => true, 'xp_kept' => true], $reason, $userId);
            return new GrantResult(GrantResult::GRANTED, (int)$grant['id'], (int)$grant['grant_seq'], $grant['ledger_id'] === null ? null : (int)$grant['ledger_id']);
        });
    }

    /** Badges a learner holds, keyed by badge id (times held, latest award date). */
    public function heldBy(int $userId): array
    {
        return $this->grants->heldBy($userId);
    }

    private function grant(int $userId, int $badgeId, string $sourceType, ?string $sourceRef, ?string $key, ?int $actorId, ?string $reason, bool $strict): GrantResult
    {
        if ($userId <= 0) {
            throw CatalogException::notFound('learner');
        }
        return $this->db->transaction(function () use ($userId, $badgeId, $sourceType, $sourceRef, $key, $actorId, $reason, $strict): GrantResult {
            // The badge lock comes first: when a caller's transaction is already open (RuleEngine,
            // AchievementService), no plain read may run before it, or MySQL's REPEATABLE READ
            // snapshot would predate a concurrent grant and the checks below would read stale rows.
            $badge = $this->badges->lock($badgeId) ?? throw CatalogException::notFound('badge');
            if (!$this->learners->belongsToScope($userId)) {
                throw CatalogException::notFound('learner');
            }
            if ($key !== null && ($existing = $this->grants->findByKey($key)) !== null) {
                return new GrantResult(GrantResult::DUPLICATE, (int)$existing['id'], (int)$existing['grant_seq'], $existing['ledger_id'] === null ? null : (int)$existing['ledger_id']);
            }
            if (!$badge['active']) {
                if ($strict) {
                    throw CatalogException::conflict('"' . $badge['name'] . '" is disabled, so it can\'t be awarded. Enable it first.');
                }
                return new GrantResult(GrantResult::INACTIVE);
            }
            // Historical: revoked grants count too, so a revoke never reopens a slot (or its reward).
            if ($this->grants->grantCount($badgeId, $userId) >= $badge['max_obtainable']) {
                if ($strict) {
                    throw CatalogException::conflict('The maximum number of awards of "' . $badge['name'] . '" for this learner (' . $badge['max_obtainable'] . ') has already been reached, including revoked awards.');
                }
                return new GrantResult(GrantResult::LIMIT);
            }
            $seq = $this->grants->nextSeq($badgeId, $userId);
            $ledgerId = null;
            $xp = 0;
            if ($badge['xp_reward'] > 0) {
                $reward = $this->rewards->award(RewardRequest::automaticAward(
                    $userId, $badge['xp_reward'],
                    IdempotencyKey::forEvent('badge.awarded', $userId, 'badge', 'badge:' . $badgeId, null, 'grant:' . $seq),
                    'Badge: ' . mb_substr($badge['name'], 0, 240)
                ));
                $ledgerId = $reward->transactionId;
                $xp = $reward->appliedAmount;
            }
            $grantId = $this->grants->insert($userId, $badgeId, $seq, $key, $sourceType, $sourceRef, $actorId, $ledgerId);
            $this->notifications->enqueue($userId, 'badge', ['badge_id' => $badgeId, 'name' => $badge['name'], 'icon' => $badge['icon'], 'xp' => $xp], $ledgerId);
            if ($actorId !== null) {
                $this->audit->record('badge.granted', 'user_badge', (string)$grantId, $actorId, null, ['badge_id' => $badgeId, 'grant_seq' => $seq, 'xp' => $xp, 'ledger_id' => $ledgerId], $reason, $userId);
            }
            return new GrantResult(GrantResult::GRANTED, $grantId, $seq, $ledgerId, $xp);
        });
    }

    /** Deterministic, tenant-bound grant identity (stored in user_badges.grant_key). */
    private function key(int $badgeId, int $userId, string $sourceType, string $sourceRef, string $occurrence): string
    {
        $tenant = $this->db->scope()->tenantId();
        return hash('sha256', implode('|', ['gmf1-badge', $tenant === null ? 'enterprise' : 't' . $tenant, $badgeId, $userId, $sourceType, $sourceRef, $occurrence]));
    }
}
