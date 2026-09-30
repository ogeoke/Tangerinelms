<?php

namespace Plugin\Gamification\Admin;

use Plugin\Gamification\Infrastructure\GuardedInput;
use Plugin\Gamification\Infrastructure\RequestGuard;
use Plugin\Gamification\Services\RuleCatalogService;

/**
 * Rules page writes: save (create / edit), toggle, delete. Nothing here can
 * trigger a reward: rules are only configured; RuleEngine runs them on
 * normalized events from trusted server code.
 */
final class RuleActionHandler extends CatalogActionHandler
{
    private RuleCatalogService $rules;

    public function __construct(RequestGuard $guard, RuleCatalogService $rules)
    {
        parent::__construct($guard);
        $this->rules = $rules;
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
                $fields = self::fields($input, ['name', 'description', 'event', 'conditions', 'rewards', 'frequency', 'max_per_learner', 'cooldown_hours']);
                if ($id === null) {
                    $id = $this->rules->create($fields, $actorId);
                    $message = 'Rule created.';
                } else {
                    $this->rules->update($id, $fields, $actorId);
                    $message = 'Rule saved.';
                }
                break;
            case 'toggle':
                $id = $input->int('id', 1);
                $active = $input->bool('active');
                $this->rules->setActive($id, $active, $actorId);
                $message = $active ? 'Rule enabled.' : 'Rule disabled.';
                break;
            default:
                $this->rules->delete($input->int('id', 1), $actorId);
                $message = 'Rule deleted.';
                $id = null;
        }
        return ['message' => $message, 'id' => $id];
    }
}
