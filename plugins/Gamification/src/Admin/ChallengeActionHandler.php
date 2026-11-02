<?php

namespace Plugin\Gamification\Admin;

use Plugin\Gamification\Infrastructure\GuardedInput;
use Plugin\Gamification\Infrastructure\RequestGuard;
use Plugin\Gamification\Services\ChallengeCatalogService;

/**
 * Challenges page writes: save (create / edit / duplicate), enable, disable,
 * end early. No delete (a challenge with history is disabled, never
 * removed). Nothing here counts progress or pays a reward.
 */
final class ChallengeActionHandler extends CatalogActionHandler
{
    private ChallengeCatalogService $challenges;

    public function __construct(RequestGuard $guard, ChallengeCatalogService $challenges)
    {
        parent::__construct($guard);
        $this->challenges = $challenges;
    }

    protected function operations(): array
    {
        return ['save', 'enable', 'disable', 'end'];
    }

    protected function perform(string $op, GuardedInput $input, int $actorId): array
    {
        switch ($op) {
            case 'save':
                $id = $input->optionalInt('id', 1);
                $fields = self::fields($input, ['type', 'title', 'icon', 'description', 'trigger', 'conditions', 'target', 'xp', 'badge', 'gift', 'gift_instructions', 'max_winners', 'eligibility', 'opt_in', 'start_date', 'end_date']);
                if ($id === null) {
                    $id = $this->challenges->create($fields, $actorId);
                    $message = 'Challenge created.';
                } else {
                    $this->challenges->update($id, $fields, $actorId);
                    $message = 'Challenge saved.';
                }
                break;
            case 'enable':
            case 'disable':
                $id = $input->int('id', 1);
                $this->challenges->setEnabled($id, $op === 'enable', $actorId);
                $message = $op === 'enable' ? 'Challenge enabled.' : 'Challenge disabled.';
                break;
            default:
                $id = $input->int('id', 1);
                $this->challenges->endEarly($id, $actorId);
                $message = 'Challenge ended.';
        }
        return ['message' => $message, 'id' => $id];
    }
}
