<?php

namespace Plugin\Gamification\Services;

use Plugin\Gamification\Catalog\CatalogException;
use Plugin\Gamification\Infrastructure\Db;
use Plugin\Gamification\Infrastructure\SqlValue;
use Plugin\Gamification\Infrastructure\TenantScope;
use Plugin\Gamification\Repositories\RedemptionRepository;
use Plugin\Gamification\Repositories\RewardRepository;
use Plugin\Gamification\Repositories\RewardWorkerRepository;

/**
 * The after-commit work of a course redemption: enrolling the learner through
 * Tangerine365's own, idempotent CourseSubscribe_Manager::subscribeUserToCourse().
 *
 * attempt() is three steps and never holds a plugin transaction around the
 * LMS call (the LMS fires its own events and writes through its own code):
 *   1. short transaction: lock the redemption, require status approved and
 *      points still held, lease the operation (status processing);
 *   2. the LMS call, outside any plugin transaction;
 *   3. short transaction: operation done + redemption approved -> fulfilled
 *      (guarded), or the failure bookkeeping.
 * Retries are therefore safe: the LMS call is idempotent, points were held
 * at submit and are never touched here, and a redemption can only leave
 * "approved" once.
 *
 * Schedule: attempt 1 is inline right after the commit; after failed
 * attempts 1..7 the wait is 1, 2, 5, 10, 20, 30 and 45 minutes (capped at
 * 60); the 8th failure marks the operation failed. An admin can retry a
 * failed operation (guarded: only from "failed"); that restarts the count.
 */
final class RewardOperationService
{
    public const MAX_ATTEMPTS = 8;
    public const WAIT_MINUTES = [1, 2, 5, 10, 20, 30, 45];
    public const WAIT_CAP_MINUTES = 60;
    public const LEASE_MINUTES = 5;

    private Db $db;
    private RedemptionRepository $redemptions;
    private RewardRepository $rewards;
    /** @var callable(int, int): bool */
    private $enrol;
    /** @var callable(): \DateTimeImmutable */
    private $clock;

    public function __construct(Db $db, ?callable $enrol = null, ?callable $clock = null)
    {
        $this->db = $db;
        $this->redemptions = new RedemptionRepository($db);
        $this->rewards = new RewardRepository($db);
        $this->enrol = $enrol ?? [self::class, 'enrolInLms'];
        $this->clock = $clock ?? static fn(): \DateTimeImmutable => new \DateTimeImmutable('now');
    }

    /** Minutes to wait after the $failed-th failed automatic attempt (1-based). */
    public static function waitMinutes(int $failed): int
    {
        return min(self::WAIT_CAP_MINUTES, self::WAIT_MINUTES[max(0, min($failed, count(self::WAIT_MINUTES)) - 1)]);
    }

    /** Tangerine365's idempotent subscription (level 3 = student); true when the learner is enrolled afterwards. */
    public static function enrolInLms(int $userId, int $courseId): bool
    {
        require_once _lms_ . '/lib/lib.subscribe.php';
        return (bool)(new \CourseSubscribe_Manager())->subscribeUserToCourse($userId, $courseId, 3);
    }

    /** @return string 'done' | 'retry' | 'failed' | 'skipped' */
    public function attempt(int $redemptionId): string
    {
        $now = ($this->clock)();
        $lease = $this->db->transaction(function () use ($redemptionId, $now): ?array {
            $d = $this->redemptions->lock($redemptionId);
            $op = $d === null ? null : $this->redemptions->lockOperation($redemptionId);
            if ($d === null || $op === null || $d['status'] !== RewardStatus::APPROVED || $d['refunded_at'] !== null || !in_array($op['status'], ['pending', 'processing'], true)) {
                return null;
            }
            if ($op['status'] === 'processing' && substr((string)$op['available_at'], 0, 19) > $now->format('Y-m-d H:i:s')) {
                return null; // another worker holds a live lease
            }
            $token = bin2hex(random_bytes(8));
            $this->redemptions->updateOperation((int)$op['id'], ['pending', 'processing'], [
                'status' => SqlValue::string('processing', 16), 'lock_token' => SqlValue::string($token, 32),
                'available_at' => SqlValue::dateTime($now->modify('+' . self::LEASE_MINUTES . ' minutes')), 'last_attempt_at' => SqlValue::dateTime($now),
            ]);
            return ['op' => (int)$op['id'], 'user' => (int)$d['user_id'], 'course' => (int)$d['snap_course_id'], 'attempts' => (int)$op['attempts']];
        });
        if ($lease === null) {
            return 'skipped';
        }
        $error = null;
        try {
            if (!($this->enrol)($lease['user'], $lease['course'])) {
                $error = 'The LMS did not enrol the learner.';
            }
        } catch (\Throwable $e) {
            $error = get_class($e) . ': ' . $e->getMessage();
        }
        return $this->db->transaction(function () use ($redemptionId, $lease, $error): string {
            $at = ($this->clock)();
            $stamp = SqlValue::dateTime($at);
            $d = $this->redemptions->lock($redemptionId);
            if ($error === null) {
                $this->redemptions->updateOperation($lease['op'], ['processing'], ['status' => SqlValue::string('done', 16), 'done_at' => $stamp, 'last_error' => SqlValue::null()]);
                if ($d !== null && $this->redemptions->transition($redemptionId, [RewardStatus::APPROVED], RewardStatus::FULFILLED, ['enrolled_at' => $stamp, 'fulfilled_at' => $stamp], true) === 1) {
                    $this->rewards->event('redemption', $redemptionId, RewardStatus::APPROVED, RewardStatus::FULFILLED, 'system', null, 'Learner enrolled in the course');
                }
                $this->rewards->event('operation', $lease['op'], 'processing', 'done', 'system', null);
                return 'done';
            }
            $attempts = $lease['attempts'] + 1;
            $text = mb_substr($error, 0, 500);
            if ($attempts >= self::MAX_ATTEMPTS) {
                $this->redemptions->updateOperation($lease['op'], ['processing'], ['status' => SqlValue::string('failed', 16), 'attempts' => SqlValue::int($attempts), 'failed_at' => $stamp, 'last_error' => SqlValue::string($text, 500)]);
                $this->rewards->event('operation', $lease['op'], 'processing', 'failed', 'system', null, 'Attempt ' . $attempts . ': ' . $text);
                return 'failed';
            }
            $this->redemptions->updateOperation($lease['op'], ['processing'], [
                'status' => SqlValue::string('pending', 16), 'attempts' => SqlValue::int($attempts), 'last_error' => SqlValue::string($text, 500),
                'available_at' => SqlValue::dateTime($at->modify('+' . self::waitMinutes($attempts) . ' minutes')),
            ]);
            $this->rewards->event('operation', $lease['op'], 'processing', 'pending', 'system', null, 'Attempt ' . $attempts . ': ' . $text);
            return 'retry';
        });
    }

    /**
     * Admin "Retry enrolment": only a failed operation restarts (one guarded UPDATE, so two clicks or two
     * admins retry once). Returns false when nothing was failed. Then runs one attempt.
     */
    public function retry(int $redemptionId, int $actorId): bool
    {
        $restarted = $this->db->transaction(function () use ($redemptionId, $actorId): bool {
            $op = $this->redemptions->lockOperation($redemptionId);
            if ($op === null || $op['status'] !== 'failed') {
                return false;
            }
            $n = $this->db->execute(
                'UPDATE {reward_operations} SET status = :p, attempts = 0, manual_retries = manual_retries + 1, available_at = :now, lock_token = NULL, failed_at = NULL WHERE {tenant} AND id = :id AND status = :f',
                ['p' => 'pending', 'now' => SqlValue::dateTime(($this->clock)()), 'id' => (int)$op['id'], 'f' => 'failed']
            );
            if ($n !== 1) {
                return false;
            }
            $this->rewards->event('operation', (int)$op['id'], 'failed', 'pending', 'admin', $actorId, 'Manual retry');
            return true;
        });
        if ($restarted) {
            $this->attempt($redemptionId);
        }
        return $restarted;
    }

    /** Cron: runs every due operation of every tenant, each under its own tenant scope. @return int attempts made */
    public static function runDue(Db $system, int $limit = 50, ?callable $enrol = null): int
    {
        $n = 0;
        foreach ((new RewardWorkerRepository($system))->dueOperations(new \DateTimeImmutable('now'), $limit) as $row) {
            try {
                $db = $system->withScope(TenantScope::forTenant($row['tenant_id'] === null ? null : (int)$row['tenant_id']));
                if ((new self($db, $enrol))->attempt((int)$row['redemption_id']) !== 'skipped') {
                    $n++;
                }
            } catch (\Throwable $e) {
                error_log('[Gamification] Reward operation failed: ' . get_class($e) . ': ' . $e->getMessage());
            }
        }
        return $n;
    }
}
