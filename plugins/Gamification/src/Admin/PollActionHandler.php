<?php

namespace Plugin\Gamification\Admin;

use Plugin\Gamification\Infrastructure\GuardedInput;
use Plugin\Gamification\Infrastructure\RequestGuard;
use Plugin\Gamification\Services\PollCatalogService;

/**
 * Polls page writes: save (create / edit / duplicate), close, delete (a poll
 * with responses is archived, not removed). Nothing here records a response
 * or pays a reward.
 */
final class PollActionHandler extends CatalogActionHandler
{
    private PollCatalogService $polls;

    public function __construct(RequestGuard $guard, PollCatalogService $polls)
    {
        parent::__construct($guard);
        $this->polls = $polls;
    }

    protected function operations(): array
    {
        return ['save', 'close', 'delete'];
    }

    protected function perform(string $op, GuardedInput $input, int $actorId): array
    {
        switch ($op) {
            case 'save':
                $id = $input->optionalInt('id', 1);
                $fields = self::fields($input, ['question', 'description', 'type', 'options', 'max_selections', 'low_label', 'high_label', 'start_date', 'end_date', 'xp', 'anonymous', 'show_results']);
                if ($id === null) {
                    $id = $this->polls->create($fields, $actorId);
                    $message = 'Poll created.';
                } else {
                    $this->polls->update($id, $fields, $actorId);
                    $message = 'Poll saved.';
                }
                break;
            case 'close':
                $id = $input->int('id', 1);
                $this->polls->close($id, $actorId);
                $message = 'Poll closed.';
                break;
            default:
                $id = $input->int('id', 1);
                $message = $this->polls->delete($id, $actorId) === 'archived'
                    ? 'Poll removed. Its responses are kept for the audit trail.'
                    : 'Poll deleted.';
        }
        return ['message' => $message, 'id' => $id];
    }
}
