<?php

namespace Plugin\Gamification\Admin;

use Plugin\Gamification\Infrastructure\GuardedInput;
use Plugin\Gamification\Infrastructure\RequestGuard;
use Plugin\Gamification\Services\LevelCatalogService;

/** Levels page writes: save (create / edit), toggle, move, delete. */
final class LevelActionHandler extends CatalogActionHandler
{
    private LevelCatalogService $levels;

    public function __construct(RequestGuard $guard, LevelCatalogService $levels)
    {
        parent::__construct($guard);
        $this->levels = $levels;
    }

    protected function operations(): array
    {
        return ['save', 'toggle', 'move', 'delete'];
    }

    protected function perform(string $op, GuardedInput $input, int $actorId): array
    {
        switch ($op) {
            case 'save':
                $id = $input->optionalInt('id', 1);
                $fields = self::fields($input, ['name', 'description', 'min_xp', 'icon']) + ['active' => $input->bool('active')];
                if ($id === null) {
                    $id = $this->levels->create($fields, $actorId);
                    $message = 'Level created.';
                } else {
                    $this->levels->update($id, $fields, $actorId);
                    $message = 'Level saved.';
                }
                break;
            case 'toggle':
                $id = $input->int('id', 1);
                $active = $input->bool('active');
                $this->levels->setActive($id, $active, $actorId);
                $message = $active ? 'Level enabled.' : 'Level disabled.';
                break;
            case 'move':
                $id = $input->int('id', 1);
                $this->levels->move($id, $input->enum('direction', ['up', 'down']), $actorId);
                $message = 'Level moved.';
                break;
            default:
                $id = $input->int('id', 1);
                $this->levels->delete($id, $actorId);
                $message = 'Level deleted.';
                $id = null;
        }
        return ['message' => $message, 'id' => $id, 'levels' => $this->levels->ladder()];
    }
}
