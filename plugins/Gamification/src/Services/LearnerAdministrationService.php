<?php

namespace Plugin\Gamification\Services;

use Plugin\Gamification\Catalog\CatalogException;
use Plugin\Gamification\Infrastructure\Db;
use Plugin\Gamification\Repositories\LearnerDirectoryRepository;
use Plugin\Gamification\Rewards\GrantResult;
use Plugin\Gamification\Rewards\RewardException;
use Plugin\Gamification\Rewards\RewardRequest;

/**
 * The admin Learners page's six manual operations (M8b) - award / deduct
 * XP, award / revoke a badge, award / revoke an achievement - as commands
 * over the established domain services. Nothing here writes a table:
 *
 *   XP           RewardEngine::award / deduct (ledger entry manual_award /
 *                manual_deduction, source "manual", balance and level in
 *                the same transaction, audit row xp.manual_*)
 *   badges       BadgeService::grantManual / revokeManual
 *   achievements AchievementService::unlockManual / revokeManual
 *
 * Every command first resolves the target learner in the trusted tenant
 * (LearnerDirectoryRepository: a core_user of the Db scope, not
 * /Anonymous); the actor is the signed-in admin passed by the handler, never
 * a request value. After a committed change the learner's achievements are
 * re-evaluated from authoritative data (AchievementEvaluator, M7): XP, level
 * and badge achievements progress or unlock at once. The leaderboard and
 * every M8a read model read the same persisted state, so they change too.
 */
final class LearnerAdministrationService
{
    public const MAX_AMOUNT = RewardRequest::MAX_AMOUNT;

    private Db $db;
    private TerminologyService $terms;
    private RewardEngine $rewards;
    private BadgeService $badges;
    private AchievementService $achievements;
    private \DateTimeImmutable|null $now;

    public function __construct(Db $db, TerminologyService $terms, ?\DateTimeImmutable $now = null)
    {
        $this->db = $db;
        $this->terms = $terms;
        $this->rewards = new RewardEngine($db);
        $this->badges = new BadgeService($db, $this->rewards);
        $this->achievements = new AchievementService($db, $this->rewards);
        $this->now = $now;
    }

    /** @return array{message: string, user: int} */
    public function awardXp(int $userId, int $amount, string $reason, int $actorId, ?string $token): array
    {
        $learner = $this->learner($userId);
        $result = $this->xp(fn(): \Plugin\Gamification\Rewards\RewardResult => $this->rewards->award(RewardRequest::manualAward($userId, self::amount($amount), $actorId, $reason, self::token($token))));
        $this->evaluate($userId);
        return ['message' => ($result->duplicate ? 'Already recorded: ' : '') . $this->terms->formatSigned($result->appliedAmount) . ' awarded to ' . $learner, 'user' => $userId];
    }

    /**
     * A manual deduction. The balance never goes below 0 (RewardEngine): a
     * deduction larger than the balance is applied only down to 0, and the
     * ledger keeps both the requested and the applied amount.
     */
    public function deductXp(int $userId, int $amount, string $reason, int $actorId, ?string $token): array
    {
        $learner = $this->learner($userId);
        $result = $this->xp(fn(): \Plugin\Gamification\Rewards\RewardResult => $this->rewards->deduct(RewardRequest::manualDeduction($userId, self::amount($amount), $actorId, $reason, self::token($token))));
        $this->evaluate($userId);
        $partial = -$result->appliedAmount < $amount;
        return ['message' => ($result->duplicate ? 'Already recorded: ' : '') . $this->terms->formatSigned($result->appliedAmount) . ' deducted from ' . $learner
            . ($partial ? ' (requested ' . $this->terms->formatXp($amount) . '; the balance cannot go below 0)' : ''), 'user' => $userId];
    }

    public function awardBadge(int $userId, int $badgeId, string $reason, int $actorId, ?string $token): array
    {
        $learner = $this->learner($userId);
        $result = $this->badges->grantManual($userId, $badgeId, $actorId, $reason, self::token($token));
        $this->evaluate($userId);
        return ['message' => $result->status === GrantResult::DUPLICATE ? 'This badge award was already recorded for ' . $learner : 'Badge awarded to ' . $learner . ($result->xpAwarded > 0 ? ' (' . $this->terms->formatSigned($result->xpAwarded) . ')' : ''), 'user' => $userId];
    }

    public function revokeBadge(int $userId, int $badgeId, string $reason, int $actorId): array
    {
        $learner = $this->learner($userId);
        $this->badges->revokeManual($userId, $badgeId, $actorId, $reason);
        $this->evaluate($userId);
        return ['message' => 'Badge revoked from ' . $learner, 'user' => $userId];
    }

    public function awardAchievement(int $userId, int $achievementId, string $reason, int $actorId): array
    {
        $learner = $this->learner($userId);
        $result = $this->achievements->unlockManual($userId, $achievementId, $actorId, $reason);
        $this->evaluate($userId);
        return ['message' => 'Achievement awarded to ' . $learner . ($result->xpAwarded > 0 ? ' (' . $this->terms->formatSigned($result->xpAwarded) . ')' : ''), 'user' => $userId];
    }

    public function revokeAchievement(int $userId, int $achievementId, string $reason, int $actorId): array
    {
        $learner = $this->learner($userId);
        $this->achievements->revokeManual($userId, $achievementId, $actorId, $reason);
        $this->evaluate($userId);
        return ['message' => 'Achievement revoked from ' . $learner, 'user' => $userId];
    }

    /**
     * The target learner's display name, after checking the learner is an
     * eligible learner of the trusted tenant (not another tenant's user, not
     * /Anonymous, not unknown). Suspended learners are eligible: RewardEngine
     * accepts any user of the tenant and the directory lists them.
     */
    private function learner(int $userId): string
    {
        $row = $userId > 0 ? (new LearnerDirectoryRepository($this->db))->find($userId) : null;
        if ($row === null) {
            throw CatalogException::notFound('learner');
        }
        $name = trim($row['firstname'] . ' ' . $row['lastname']);
        return $name !== '' ? $name : ($row['username'] !== '' ? $row['username'] : 'the learner');
    }

    /** A form's submission token (double-submit protection), or null; anything else is refused. */
    private static function token(?string $token): ?string
    {
        if ($token !== null && !preg_match('/^[A-Za-z0-9_\-]{8,64}$/', $token)) {
            throw CatalogException::invalid(['token' => 'Invalid submission. Reload the page and try again.']);
        }
        return $token;
    }

    private static function amount(int $amount): int
    {
        if ($amount < 1 || $amount > self::MAX_AMOUNT) {
            throw CatalogException::invalid(['amount' => 'Enter a whole number from 1 to ' . number_format(self::MAX_AMOUNT) . '.']);
        }
        return $amount;
    }

    /** Runs a RewardEngine call, turning its validation / domain refusals into controlled errors. */
    private function xp(callable $work): \Plugin\Gamification\Rewards\RewardResult
    {
        try {
            return $work();
        } catch (\InvalidArgumentException $e) {
            throw CatalogException::invalid(['reason' => 'Give a reason of at most 500 characters.']);
        } catch (RewardException $e) {
            throw CatalogException::conflict($e->getMessage());
        }
    }

    /**
     * Re-evaluates the learner's achievements after the committed change
     * (M7 integration requirement). The change itself is already committed:
     * if evaluation fails it is logged, and the learner's next event
     * evaluates again.
     */
    private function evaluate(int $userId): void
    {
        try {
            (new AchievementEvaluator($this->db, $this->rewards))->evaluate($userId, $this->now ?? new \DateTimeImmutable('now'));
        } catch (\Throwable $e) {
            error_log('[Gamification] Achievement evaluation after an admin change failed: ' . $e->getMessage());
        }
    }
}
