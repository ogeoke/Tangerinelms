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
 *   limit?      active grants >= max      -> "limit", nothing written
 *   next grant number (grant_seq)
 *   XP reward through RewardEngine        (joins this transaction; key
 *                                          badge.awarded / badge:<id> /
 *                                          grant:<n>, so a grant's XP can
 *                                          never be paid twice)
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
            if ($this->grants->activeCount($badgeId, $userId) >= $badge['max_obtainable']) {
                if ($strict) {
                    throw CatalogException::conflict('This learner already holds "' . $badge['name'] . '"' . ($badge['max_obtainable'] > 1 ? ' the maximum ' . $badge['max_obtainable'] . ' times' : '') . '.');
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
