<?php

namespace Plugin\Gamification\Services;

use Plugin\Gamification\Catalog\CatalogException;
use Plugin\Gamification\Infrastructure\Db;
use Plugin\Gamification\Repositories\AuditLogRepository;
use Plugin\Gamification\Repositories\LmsSourceRepository;
use Plugin\Gamification\Repositories\RewardRepository;

/**
 * The shared reward catalogue admin (points redemption and challenge gifts):
 * create / edit / activate / archive, the private image (RewardImageStorage),
 * validation and the history snapshot. Rewards are archived, never deleted,
 * so redemptions and gift awards keep their history. Every change is audited.
 */
final class RewardCatalogService
{
    public const TYPES = ['physical' => 'Physical gift', 'course' => 'Course', 'custom' => 'Custom reward'];
    public const POINTS_MAX = 1000000;
    public const STOCK_MAX = 1000000;

    private Db $db;
    private RewardRepository $rewards;
    private AuditLogRepository $audit;
    private RewardImageStorage $images;

    public function __construct(Db $db, RewardImageStorage $images)
    {
        $this->db = $db;
        $this->rewards = new RewardRepository($db);
        $this->audit = new AuditLogRepository($db);
        $this->images = $images;
    }

    public static function current(): self
    {
        $db = Db::current();
        return new self($db, RewardImageStorage::forTenant($db->scope()->tenantId()));
    }

    public function images(): RewardImageStorage
    {
        return $this->images;
    }

    /** @return list<array> non-archived rewards, newest first */
    public function catalog(): array
    {
        return $this->rewards->all();
    }

    public function find(int $id): ?array
    {
        return $this->rewards->find($id);
    }

    /** What a redemption or gift award keeps of a reward, whatever happens to the catalogue entry later. */
    public static function snapshot(array $reward): array
    {
        return [
            'snap_type' => (string)$reward['reward_type'], 'snap_name' => (string)$reward['name'], 'snap_description' => $reward['description'],
            'snap_image_path' => $reward['image_path'], 'snap_image_hash' => $reward['image_hash'], 'snap_instructions' => $reward['instructions'],
            'snap_course_id' => $reward['course_id'] === null ? null : (int)$reward['course_id'],
        ];
    }

    /** @return array<string, mixed> clean values for the repository */
    public function validate(array $in): array
    {
        $errors = [];
        $name = trim((string)($in['name'] ?? ''));
        if ($name === '' || mb_strlen($name) > 150) {
            $errors['name'] = 'Enter a name of up to 150 characters.';
        }
        $description = trim((string)($in['description'] ?? ''));
        if (mb_strlen($description) > 1000) {
            $errors['description'] = 'Use at most 1,000 characters.';
        }
        $instructions = trim((string)($in['instructions'] ?? ''));
        if (mb_strlen($instructions) > 1000) {
            $errors['instructions'] = 'Use at most 1,000 characters.';
        }
        $type = (string)($in['reward_type'] ?? '');
        if (!isset(self::TYPES[$type])) {
            $errors['reward_type'] = 'Choose a reward type.';
        }
        $challengeOnly = self::flag($in['challenge_only'] ?? false);
        $points = null;
        if (!$challengeOnly) {
            $points = self::whole($in['points_cost'] ?? null, 1, self::POINTS_MAX);
            if ($points === null) {
                $errors['points_cost'] = 'Enter the points needed, from 1 to ' . number_format(self::POINTS_MAX) . ', or mark the reward as challenge-only.';
            }
        }
        $courseId = null;
        if ($type === 'course') {
            $courseId = self::whole($in['course_id'] ?? null, 1, 2147483647);
            $known = $courseId === null ? [] : array_filter((new LmsSourceRepository($this->db))->courses(), static fn(array $c): bool => $c['id'] === $courseId);
            if ($courseId === null || $known === []) {
                $errors['course_id'] = 'Choose one of your courses.';
            }
        }
        $stock = null;
        if (($in['stock_remaining'] ?? '') !== '' && ($in['stock_remaining'] ?? null) !== null) {
            $stock = self::whole($in['stock_remaining'], 0, self::STOCK_MAX);
            if ($stock === null) {
                $errors['stock_remaining'] = 'Enter a whole number of units, or leave blank for unlimited.';
            }
        }
        $limit = null;
        if (($in['max_per_learner'] ?? '') !== '' && ($in['max_per_learner'] ?? null) !== null) {
            $limit = self::whole($in['max_per_learner'], 1, 1000);
            if ($limit === null) {
                $errors['max_per_learner'] = 'Enter a whole number from 1 to 1,000, or leave blank for no limit.';
            }
        }
        $from = self::date($in['available_from'] ?? null, $errors, 'available_from');
        $until = self::date($in['available_until'] ?? null, $errors, 'available_until', true);
        if ($from !== null && $until !== null && $until < $from) {
            $errors['available_until'] = 'The end must be after the start.';
        }
        $minLevel = null;
        if (($in['min_level'] ?? '') !== '' && ($in['min_level'] ?? null) !== null) {
            $minLevel = self::whole($in['min_level'], 1, 1000);
            if ($minLevel === null) {
                $errors['min_level'] = 'Enter a level number, or leave blank.';
            }
        }
        if ($errors) {
            throw CatalogException::invalid($errors);
        }
        return [
            'name' => $name, 'description' => $description === '' ? null : $description, 'reward_type' => $type, 'points_cost' => $points,
            'instructions' => $instructions === '' ? null : $instructions, 'course_id' => $courseId, 'stock_remaining' => $stock,
            'max_per_learner' => $limit, 'available_from' => $from, 'available_until' => $until,
            'eligibility_json' => $minLevel === null ? null : json_encode(['min_level' => $minLevel]),
            'active' => self::flag($in['active'] ?? false), 'auto_approve' => $type === 'course' && self::flag($in['auto_approve'] ?? false),
        ];
    }

    /** @param array|null $upload an entry of $_FILES */
    public function create(array $input, ?array $upload, int $actorId): int
    {
        $values = $this->validate($input);
        if ($upload !== null) {
            $this->images->validate($upload);
        }
        $stored = null;
        try {
            return $this->db->transaction(function () use ($values, $upload, $actorId, &$stored): int {
                $id = $this->rewards->insert($values, $actorId);
                if ($upload !== null) {
                    $stored = $this->images->store($upload, $id);
                    $this->rewards->setImage($id, $stored, $this->images->hash($stored));
                }
                $this->rewards->event('reward', $id, null, 'created', 'admin', $actorId);
                $this->audit->record('reward.created', 'reward', (string)$id, $actorId, null, $values + ['image_path' => $stored]);
                return $id;
            });
        } catch (\Throwable $e) {
            $this->images->remove($stored);
            throw $e;
        }
    }

    /**
     * Edits a reward (including its stock). Returns true when the stock went up
     * so the caller can run the waiting-gift allocation after the commit.
     */
    public function update(int $id, array $input, ?array $upload, bool $removeImage, int $actorId): bool
    {
        $values = $this->validate($input);
        if ($upload !== null) {
            $this->images->validate($upload);
        }
        $stored = null;
        $old = null;
        try {
            $raised = $this->db->transaction(function () use ($id, $values, $upload, $removeImage, $actorId, &$stored, &$old): bool {
                $before = $this->rewards->lock($id) ?? throw CatalogException::notFound('reward');
                if ($before['archived_at'] !== null) {
                    throw CatalogException::conflict('This reward is archived. Restore it by creating a new one.');
                }
                $this->rewards->update($id, $values, $actorId);
                $path = $before['image_path'];
                if ($upload !== null) {
                    $stored = $this->images->store($upload, $id);
                    [$old, $path] = [$before['image_path'], $stored];
                    $this->rewards->setImage($id, $path, $this->images->hash($path));
                } elseif ($removeImage && $before['image_path'] !== null) {
                    [$old, $path] = [$before['image_path'], null];
                    $this->rewards->setImage($id, null, null);
                }
                $raised = $values['stock_remaining'] !== null && ($before['stock_remaining'] === null || (int)$values['stock_remaining'] > (int)$before['stock_remaining']);
                if ($before['stock_remaining'] !== $values['stock_remaining']) {
                    $this->rewards->event('reward', $id, null, null, 'admin', $actorId, 'Stock changed from ' . ($before['stock_remaining'] ?? 'unlimited') . ' to ' . ($values['stock_remaining'] ?? 'unlimited'));
                }
                $this->audit->record('reward.updated', 'reward', (string)$id, $actorId, $before, $values + ['image_path' => $path]);
                return $raised;
            });
        } catch (\Throwable $e) {
            $this->images->remove($stored);
            throw $e;
        }
        $this->removeUnreferenced($old, $id);
        return $raised;
    }

    public function setActive(int $id, bool $active, int $actorId): void
    {
        $this->db->transaction(function () use ($id, $active, $actorId): void {
            $before = $this->rewards->lock($id) ?? throw CatalogException::notFound('reward');
            if ($before['archived_at'] !== null) {
                throw CatalogException::conflict('This reward is archived.');
            }
            $this->rewards->setActive($id, $active, $actorId);
            $this->rewards->event('reward', $id, null, $active ? 'active' : 'inactive', 'admin', $actorId);
            $this->audit->record($active ? 'reward.enabled' : 'reward.disabled', 'reward', (string)$id, $actorId, ['active' => (bool)$before['is_active']], ['active' => $active]);
        });
    }

    /** Hides a reward for good; redemptions and gift awards keep their snapshots (and images). */
    public function archive(int $id, int $actorId): void
    {
        $this->db->transaction(function () use ($id, $actorId): void {
            $before = $this->rewards->lock($id) ?? throw CatalogException::notFound('reward');
            $this->rewards->archive($id, $actorId);
            $this->rewards->event('reward', $id, null, 'archived', 'admin', $actorId);
            $this->audit->record('reward.archived', 'reward', (string)$id, $actorId, $before, null);
        });
    }

    /** Deletes an image file only when no reward, redemption or gift award still references it. */
    private function removeUnreferenced(?string $path, int $rewardId): void
    {
        if ($path !== null && $this->rewards->imageReferences($path, $rewardId) === 0) {
            $this->images->remove($path);
        }
    }

    private static function whole($value, int $min, int $max): ?int
    {
        if (is_int($value)) {
            return $value >= $min && $value <= $max ? $value : null;
        }
        if (is_string($value) && preg_match('/^\d{1,9}$/', trim($value))) {
            $n = (int)trim($value);
            return $n >= $min && $n <= $max ? $n : null;
        }
        return null;
    }

    private static function flag($value): bool
    {
        return $value === true || in_array(is_string($value) ? strtolower($value) : $value, ['1', 'true', 'on', 1], true);
    }

    /** "YYYY-MM-DD" (or with a time) to a database date-time; the end date runs to the end of that day. */
    private static function date($value, array &$errors, string $field, bool $endOfDay = false): ?string
    {
        $value = trim((string)($value ?? ''));
        if ($value === '') {
            return null;
        }
        $d = \DateTimeImmutable::createFromFormat('!Y-m-d', substr($value, 0, 10));
        if ($d === false || $d->format('Y-m-d') !== substr($value, 0, 10)) {
            $errors[$field] = 'Enter a valid date.';
            return null;
        }
        return $d->setTime($endOfDay ? 23 : 0, $endOfDay ? 59 : 0, $endOfDay ? 59 : 0)->format('Y-m-d H:i:s');
    }
}
