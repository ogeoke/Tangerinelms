<?php

namespace Plugin\Gamification\Admin;

use Plugin\Gamification\Infrastructure\GuardedInput;
use Plugin\Gamification\Infrastructure\RequestGuard;
use Plugin\Gamification\Services\AchievementCatalogService;

/** Achievements page writes: save (create / edit), toggle, delete. */
final class AchievementActionHandler extends CatalogActionHandler
{
    private const FIELDS = ['name', 'description', 'icon', 'type', 'target', 'level', 'course_scope', 'object_scope', 'object_type', 'assessment_scope', 'min_score', 'badge_scope', 'scope_badge', 'badge_category', 'xp_reward', 'badge'];

    private AchievementCatalogService $achievements;

    public function __construct(RequestGuard $guard, AchievementCatalogService $achievements)
    {
        parent::__construct($guard);
        $this->achievements = $achievements;
    }

    protected function operations(): array
    {
        return ['save', 'toggle', 'delete'];
    }

    protected function perform(string $op, GuardedInput $input, int $actorId): array
    {
        switch ($op) {
            case 'save':
                $id = $input->optionalInt('id', 1);
                $fields = self::fields($input, self::FIELDS) + ['active' => $input->bool('active')];
                if ($id === null) {
                    $id = $this->achievements->create($fields, $actorId);
                    $message = 'Achievement created.';
                } else {
                    $this->achievements->update($id, $fields, $actorId);
                    $message = 'Achievement saved.';
                }
                break;
            case 'toggle':
                $id = $input->int('id', 1);
                $active = $input->bool('active');
                $this->achievements->setActive($id, $active, $actorId);
                $message = $active ? 'Achievement enabled.' : 'Achievement disabled.';
                break;
            default:
                $this->achievements->delete($input->int('id', 1), $actorId);
                $message = 'Achievement deleted.';
                $id = null;
        }
        return ['message' => $message, 'id' => $id];
    }
}
