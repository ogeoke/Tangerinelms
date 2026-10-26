<?php

namespace Plugin\Gamification\Services;

use Plugin\Gamification\Catalog\CatalogException;
use Plugin\Gamification\Infrastructure\Db;
use Plugin\Gamification\Repositories\AchievementRepository;
use Plugin\Gamification\Repositories\AuditLogRepository;
use Plugin\Gamification\Repositories\LearnerRepository;
use Plugin\Gamification\Repositories\NotificationRepository;
use Plugin\Gamification\Rewards\GrantResult;
use Plugin\Gamification\Rewards\IdempotencyKey;
use Plugin\Gamification\Rewards\RewardRequest;

/**
 * Unlocks achievements for learners. An achievement is unlocked at most
 * once per learner - the unique (achievement_id, user_id) row decides. One
 * unlock = one transaction:
 *
 *   lock the achievement row             (serialises its unlocks)
 *   already unlocked?  -> "duplicate" (automatic) / refused (manual)
 *   badge reward through BadgeService    (source achievement:<id>)
 *   XP reward through RewardEngine       (key achievement.unlocked /
 *                                          achievement:<id>: paid once ever)
 * (lock order everywhere: catalog rows, then the learner's state row)
 *   insert / complete the learner's row
 *   celebration outbox row, audit (manual unlocks)
 *
 * Everything rolls back together. Progress is computed by
 * AchievementEvaluator (M7) from trusted data only; an unlock records the
 * target as reached.
 */
final class AchievementService
{
    private Db $db;
    private AchievementRepository $achievements;
    private LearnerRepository $learners;
    private NotificationRepository $notifications;
    private AuditLogRepository $audit;
    private RewardEngine $rewards;
    private BadgeService $badges;

    public function __construct(Db $db, ?RewardEngine $rewards = null)
    {
        $this->db = $db;
        $this->achievements = new AchievementRepository($db);
        $this->learners = new LearnerRepository($db);
        $this->notifications = new NotificationRepository($db);
        $this->audit = new AuditLogRepository($db);
        $this->rewards = $rewards ?? new RewardEngine($db);
        $this->badges = new BadgeService($db, $this->rewards);
    }

    public static function current(): self
    {
        return new self(Db::current());
    }

    /**
     * An unlock decided by trusted server code (AchievementEvaluator).
     * Disabled / already unlocked are reported, never thrown. $earnedAt is the
     * trusted time the learner met the target (the delivered event's time);
     * it becomes unlocked_at and the reward's occurrence time. Without it, now.
     */
    public function unlockAutomatic(int $userId, int $achievementId, ?\DateTimeImmutable $earnedAt = null): GrantResult
    {
        return $this->unlock($userId, $achievementId, null, null, false, $earnedAt);
    }

    /**
     * A manual unlock by an admin (audited, reason required).
     *
     * @throws CatalogException for a disabled or already unlocked achievement
     */
    public function unlockManual(int $userId, int $achievementId, int $actorId, string $reason): GrantResult
    {
        $reason = trim($reason);
        if ($actorId <= 0 || $reason === '' || mb_strlen($reason) > 500 || !mb_check_encoding($reason, 'UTF-8')) {
            throw CatalogException::invalid(['reason' => 'Give a reason of at most 500 characters.']);
        }
        return $this->unlock($userId, $achievementId, $actorId, $reason, true);
    }

    /**
     * Revokes a learner's unlock (admin, audited, reason required). The row
     * stays as history, marked revoked; M7 never re-earns a revoked unlock
     * automatically. The XP and badge the unlock paid are NOT taken back (a
     * revoke is not a reversal). Serialised on the achievement row; an
     * achievement the learner has not unlocked (or already revoked) gets a
     * controlled refusal.
     *
     * @throws CatalogException
     */
    public function revokeManual(int $userId, int $achievementId, int $actorId, string $reason): GrantResult
    {
        $reason = trim($reason);
        if ($actorId <= 0 || $reason === '' || mb_strlen($reason) > 500 || !mb_check_encoding($reason, 'UTF-8')) {
            throw CatalogException::invalid(['reason' => 'Give a reason of at most 500 characters.']);
        }
        if ($userId <= 0 || !$this->learners->belongsToScope($userId)) {
            throw CatalogException::notFound('learner');
        }
        return $this->db->transaction(function () use ($userId, $achievementId, $actorId, $reason): GrantResult {
            $a = $this->achievements->lock($achievementId) ?? throw CatalogException::notFound('achievement');
            $row = $this->achievements->learnerRow($achievementId, $userId);
            if ($row === null || $row['unlocked_at'] === null || $row['revoked_at'] !== null
                || !$this->achievements->revokeUnlock((int)$row['id'], $actorId, $reason, new \DateTimeImmutable('now'))) {
                throw CatalogException::conflict('This learner has not unlocked "' . $a['name'] . '"' . ($row !== null && $row['revoked_at'] !== null ? ' (it was revoked already).' : '.'));
            }
            $this->audit->record('achievement.revoked', 'user_achievement', (string)$row['id'], $actorId,
                ['achievement_id' => $achievementId, 'unlocked_at' => substr((string)$row['unlocked_at'], 0, 19), 'revoked' => false],
                ['achievement_id' => $achievementId, 'revoked' => true, 'rewards_kept' => true], $reason, $userId);
            return new GrantResult(GrantResult::GRANTED, (int)$row['id'], 1, $row['ledger_id'] === null ? null : (int)$row['ledger_id']);
        });
    }

    /** @return array<int, array{current_progress: int, unlocked_at: ?string}> the learner's rows by achievement id */
    public function stateFor(int $userId): array
    {
        return $this->achievements->rowsForLearner($userId);
    }

    private function unlock(int $userId, int $achievementId, ?int $actorId, ?string $reason, bool $strict, ?\DateTimeImmutable $earnedAt = null): GrantResult
    {
        if ($userId <= 0 || !$this->learners->belongsToScope($userId)) {
            throw CatalogException::notFound('learner');
        }
        // Stored like every other plugin timestamp: the server's local time.
        $at = ($earnedAt ?? new \DateTimeImmutable('now'))->setTimezone(new \DateTimeZone(date_default_timezone_get()));
        return $this->db->transaction(function () use ($userId, $achievementId, $actorId, $reason, $strict, $at, $earnedAt): GrantResult {
            $a = $this->achievements->lock($achievementId) ?? throw CatalogException::notFound('achievement');
            $row = $this->achievements->learnerRow($achievementId, $userId);
            if ($row !== null && $row['unlocked_at'] !== null) {
                if ($strict) {
                    throw CatalogException::conflict($row['revoked_at'] !== null
                        ? '"' . $a['name'] . '" was revoked for this learner. A revoked achievement is not awarded again.'
                        : 'This learner has already unlocked "' . $a['name'] . '".');
                }
                return new GrantResult(GrantResult::DUPLICATE, (int)$row['id'], 1, $row['ledger_id'] === null ? null : (int)$row['ledger_id']);
            }
            if (!$a['active']) {
                if ($strict) {
                    throw CatalogException::conflict('"' . $a['name'] . '" is disabled, so it can\'t be unlocked. Enable it first.');
                }
                return new GrantResult(GrantResult::INACTIVE);
            }
            // Badge first: every path locks catalog rows (achievement, badge)
            // before the learner's state row, so concurrent grants cannot deadlock.
            $badge = null;
            if ($a['badge_id'] !== null) {
                $badge = $this->badges->grantAutomatic($userId, $a['badge_id'], 'achievement', 'achievement:' . $achievementId);
            }
            $ledgerId = null;
            $xp = 0;
            if ($a['xp_reward'] > 0) {
                $request = RewardRequest::automaticAward(
                    $userId, $a['xp_reward'],
                    IdempotencyKey::forEvent('achievement.unlocked', $userId, 'achievement', 'achievement:' . $achievementId),
                    'Achievement: ' . mb_substr($a['name'], 0, 230)
                );
                $reward = $this->rewards->award($earnedAt === null ? $request : $request->withOccurredAt($earnedAt));
                $ledgerId = $reward->transactionId;
                $xp = $reward->appliedAmount;
            }
            $progress = max(1, $a['target']);
            // Re-read: AchievementEvaluator may have created the learner's
            // progress row meanwhile (it serialises on the learner's state
            // row, which the XP reward above waited for).
            $row ??= $this->achievements->learnerRow($achievementId, $userId);
            if ($row === null) {
                try {
                    $rowId = $this->achievements->insertUnlock($achievementId, $userId, $progress, $actorId, $ledgerId, $at);
                } catch (\Plugin\Gamification\Infrastructure\DbException $e) {
                    // A progress row was inserted concurrently (unique (achievement, learner)).
                    $row = $this->achievements->learnerRow($achievementId, $userId) ?? throw $e;
                }
            }
            if ($row !== null) {
                $rowId = (int)$row['id'];
                $this->achievements->markUnlocked($rowId, $progress, $actorId, $ledgerId, $at);
            }
            $this->notifications->enqueue($userId, 'achievement', ['achievement_id' => $achievementId, 'name' => $a['name'], 'icon' => $a['icon'], 'xp' => $xp], $ledgerId);
            if ($actorId !== null) {
                $this->audit->record('achievement.unlocked', 'user_achievement', (string)$rowId, $actorId, null, ['achievement_id' => $achievementId, 'xp' => $xp, 'ledger_id' => $ledgerId, 'badge' => $badge?->status], $reason, $userId);
            }
            return new GrantResult(GrantResult::GRANTED, $rowId, 1, $ledgerId, $xp);
        });
    }
}
