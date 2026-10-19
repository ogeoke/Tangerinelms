<?php

namespace Plugin\Gamification\Services;

use Plugin\Gamification\Catalog\AchievementOptions;
use Plugin\Gamification\Catalog\BadgeOptions;
use Plugin\Gamification\Catalog\CatalogException;
use Plugin\Gamification\Infrastructure\Db;
use Plugin\Gamification\Repositories\AchievementRepository;
use Plugin\Gamification\Repositories\AuditLogRepository;
use Plugin\Gamification\Repositories\BadgeRepository;
use Plugin\Gamification\Repositories\LevelRepository;

/**
 * Admin management of the tenant's achievement catalog (definitions only:
 * evaluating progress is a later milestone, so nothing here invents
 * progress). Create / edit / enable / disable / delete-if-unused; an
 * achievement any learner has a row for (unlocked or tracked) is never
 * deleted - disable it instead. Linked badges and levels must be the
 * tenant's own. Every change is audited.
 *
 * Stored shape: progress_type; target (1 for "Level reached"); scope_type
 * + scope_ref for the scope field of the type:
 *   course      NULL ref (all courses)
 *   object      NULL (any) | "type:<object type key>"
 *   assessment  "any" | "gamification" | "course_tests"   (+ min_score in config_json)
 *   badge       NULL (any) | "badge:<id>" | "category:<badge category>"
 *   level       "level:<id>"                               ("Level reached")
 */
final class AchievementCatalogService
{
    public const NAME_MAX = 100;
    public const DESCRIPTION_MAX = 255;
    public const XP_MAX = 100000;

    private Db $db;
    private AchievementRepository $achievements;
    private BadgeRepository $badges;
    private LevelRepository $levels;
    private AuditLogRepository $audit;

    public function __construct(Db $db)
    {
        $this->db = $db;
        $this->achievements = new AchievementRepository($db);
        $this->badges = new BadgeRepository($db);
        $this->levels = new LevelRepository($db);
        $this->audit = new AuditLogRepository($db);
    }

    public static function current(): self
    {
        return new self(Db::current());
    }

    public function catalog(): array
    {
        return $this->achievements->all();
    }

    public function find(int $id): ?array
    {
        return $this->achievements->find($id);
    }

    public function stats(): array
    {
        return $this->achievements->stats();
    }

    /**
     * Validates raw editor input and returns the values to store.
     *
     * @throws CatalogException 422 with per-field messages (keys = form field names)
     */
    public function validate(array $in): array
    {
        $errors = [];
        $text = static function ($v): ?string {
            if (!is_string($v) && !is_int($v)) {
                return null;
            }
            $v = trim((string)$v);
            return mb_check_encoding($v, 'UTF-8') ? $v : null;
        };
        $whole = static fn($v): ?int => is_int($v) ? ($v >= 0 ? $v : null) : (is_string($v) && preg_match('/^\d{1,9}$/', trim($v)) ? (int)trim($v) : null);

        $name = $text($in['name'] ?? null);
        if ($name === null || $name === '') {
            $errors['name'] = 'Achievement name is required.';
        } elseif (mb_strlen($name) > self::NAME_MAX) {
            $errors['name'] = 'Keep the name to ' . self::NAME_MAX . ' characters or fewer.';
        }
        $description = $text($in['description'] ?? null);
        if ($description === null || $description === '') {
            $errors['description'] = 'Describe what learners need to do.';
        } elseif (mb_strlen($description) > self::DESCRIPTION_MAX) {
            $errors['description'] = 'Keep the description to ' . self::DESCRIPTION_MAX . ' characters or fewer.';
        }
        $icon = $text($in['icon'] ?? null);
        if ($icon === null || $icon === '' || strlen($icon) > 64 || !preg_match(LevelCatalogService::ICON_PATTERN, $icon)) {
            $errors['icon'] = 'Choose an icon from the list.';
        }
        $type = $text($in['type'] ?? null) ?? '';
        $scopeType = null;
        $scopeRef = null;
        $config = [];
        $target = 1;
        if (!AchievementOptions::has($type)) {
            $errors['type'] = 'Select a progress type.';
        } elseif (AchievementOptions::isLevelTarget($type)) {
            $levelId = $whole($in['level'] ?? null);
            if ($levelId === null || $this->levels->find($levelId) === null) {
                $errors['level'] = 'Select the level learners must reach.';
            } else {
                [$scopeType, $scopeRef] = ['level', 'level:' . $levelId];
            }
        } else {
            $target = $whole($in['target'] ?? null);
            if ($target === null || $target < 1 || $target > AchievementOptions::TARGET_MAX) {
                $errors['target'] = 'Enter a whole number from 1 to ' . number_format(AchievementOptions::TARGET_MAX) . '.';
            }
            $kind = AchievementOptions::scopeKind($type);
            if ($kind !== null) {
                $field = $kind . '_scope';
                $scope = $text($in[$field] ?? null);
                $scope = $scope === null || $scope === '' ? array_key_first(AchievementOptions::SCOPES[$kind]) : $scope;
                if (!isset(AchievementOptions::SCOPES[$kind][$scope])) {
                    $errors[$field] = 'Select a valid scope.';
                } else {
                    $scopeType = $kind;
                    switch ($kind . ':' . $scope) {
                        case 'object:type':
                            $objectType = $text($in['object_type'] ?? null);
                            if (!isset(AchievementOptions::OBJECT_TYPES[$objectType])) {
                                $errors['object_type'] = 'Select an object type.';
                            }
                            $scopeRef = 'type:' . $objectType;
                            break;
                        case 'assessment:any':
                        case 'assessment:gamification':
                        case 'assessment:course_tests':
                            $scopeRef = $scope;
                            $minScore = $text($in['min_score'] ?? '');
                            if ($minScore !== null && $minScore !== '') {
                                $score = $whole($minScore);
                                if ($score === null || $score < 1 || $score > 100) {
                                    $errors['min_score'] = 'Enter a score between 1 and 100, or leave it blank.';
                                } else {
                                    $config['min_score'] = $score;
                                }
                            }
                            break;
                        case 'badge:specific':
                            $badgeId = $whole($in['scope_badge'] ?? null);
                            if ($badgeId === null || $this->badges->find($badgeId) === null) {
                                $errors['scope_badge'] = 'Select a badge.';
                            }
                            $scopeRef = 'badge:' . $badgeId;
                            break;
                        case 'badge:category':
                            $category = $text($in['badge_category'] ?? null);
                            if (!in_array($category, BadgeOptions::CATEGORIES, true)) {
                                $errors['badge_category'] = 'Select a badge category.';
                            }
                            $scopeRef = 'category:' . $category;
                            break;
                    }
                }
            }
        }
        $xp = $whole($in['xp_reward'] ?? null);
        if ($xp === null || $xp > self::XP_MAX) {
            $errors['xp_reward'] = 'Enter a whole number from 0 to ' . number_format(self::XP_MAX) . '.';
        }
        $badgeReward = $text($in['badge'] ?? '');
        $badgeId = null;
        if ($badgeReward !== null && $badgeReward !== '') {
            $badgeId = $whole($badgeReward);
            if ($badgeId === null || $this->badges->find($badgeId) === null) {
                $errors['badge'] = 'Select a badge from the list.';
            }
        }
        if ($errors) {
            throw CatalogException::invalid($errors);
        }
        $active = $in['active'] ?? false;
        return [
            'name' => $name, 'description' => $description, 'icon' => $icon, 'type' => $type, 'target' => $target,
            'scope_type' => $scopeType, 'scope_ref' => $scopeRef, 'config' => $config, 'xp_reward' => $xp, 'badge_id' => $badgeId,
            'active' => $active === true || in_array(is_string($active) ? strtolower($active) : $active, ['1', 'true', 'on', 1], true),
        ];
    }

    public function create(array $input, int $actorId): int
    {
        $values = $this->validate($input);
        return $this->db->transaction(function () use ($values, $actorId): int {
            $id = $this->achievements->insert($values, $actorId);
            $this->audit->record('achievement.created', 'achievement', (string)$id, $actorId, null, $values);
            $this->streakChanged($values['type'], $values['active']);
            return $id;
        });
    }

    public function update(int $id, array $input, int $actorId): void
    {
        $values = $this->validate($input);
        $this->db->transaction(function () use ($id, $values, $actorId): void {
            $before = $this->achievements->lock($id) ?? throw CatalogException::notFound('achievement');
            $this->achievements->update($id, $values, $actorId);
            unset($before['unlocked_count']);
            $this->audit->record('achievement.updated', 'achievement', (string)$id, $actorId, $before, $values);
            $this->streakChanged($values['type'], $values['active']);
        });
    }

    public function setActive(int $id, bool $active, int $actorId): void
    {
        $this->db->transaction(function () use ($id, $active, $actorId): void {
            $before = $this->achievements->lock($id) ?? throw CatalogException::notFound('achievement');
            $this->achievements->setActive($id, $active, $actorId);
            $this->audit->record($active ? 'achievement.enabled' : 'achievement.disabled', 'achievement', (string)$id, $actorId, ['active' => $before['active']], ['active' => $active]);
            $this->streakChanged($before['type'], $active);
        });
    }

    /**
     * Streak Tracking S6: an active learning-streak achievement created,
     * edited or enabled may already be met by learners' recorded days - the
     * event worker reconciles it (a flag here; no evaluation in the request).
     */
    private function streakChanged(string $type, bool $active): void
    {
        if ($type === 'learning_streak' && $active) {
            (new StreakSummaryStatus($this->db))->requestReconcile();
        }
    }

    public function delete(int $id, int $actorId): void
    {
        $this->db->transaction(function () use ($id, $actorId): void {
            $a = $this->achievements->lock($id) ?? throw CatalogException::notFound('achievement');
            if (($rows = $this->achievements->historyRows($id)) > 0) {
                throw CatalogException::conflict('"' . $a['name'] . '" has learner history (' . $rows . ' learner' . ($rows === 1 ? '' : 's') . '), so it can\'t be deleted. Disable it instead - learners keep what they unlocked.');
            }
            $this->achievements->delete($id);
            unset($a['unlocked_count']);
            $this->audit->record('achievement.deleted', 'achievement', (string)$id, $actorId, $a, null);
        });
    }
}
