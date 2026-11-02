<?php

namespace Plugin\Gamification\Admin;

use Plugin\Gamification\Infrastructure\GuardedInput;
use Plugin\Gamification\Infrastructure\RequestGuard;
use Plugin\Gamification\Services\QuizCatalogService;

/**
 * Quizzes page writes: save (create / edit / duplicate), close, activate,
 * delete (a quiz with attempts is archived, not removed). Nothing here
 * scores an attempt or pays a reward.
 */
final class QuizActionHandler extends CatalogActionHandler
{
    private QuizCatalogService $quizzes;

    public function __construct(RequestGuard $guard, QuizCatalogService $quizzes)
    {
        parent::__construct($guard);
        $this->quizzes = $quizzes;
    }

    protected function operations(): array
    {
        return ['save', 'close', 'activate', 'delete'];
    }

    protected function perform(string $op, GuardedInput $input, int $actorId): array
    {
        switch ($op) {
            case 'save':
                $id = $input->optionalInt('id', 1);
                $fields = self::fields($input, ['title', 'description', 'questions', 'pass_score', 'attempts_allowed', 'time_limit', 'time_unit', 'xp_reward', 'perfect_bonus', 'start_date', 'end_date', 'badge', 'leaderboard']);
                if ($id === null) {
                    $id = $this->quizzes->create($fields, $actorId);
                    $message = 'Quiz created.';
                } else {
                    $this->quizzes->update($id, $fields, $actorId);
                    $message = 'Quiz saved.';
                }
                break;
            case 'close':
                $id = $input->int('id', 1);
                $this->quizzes->close($id, $actorId);
                $message = 'Quiz closed.';
                break;
            case 'activate':
                $id = $input->int('id', 1);
                $this->quizzes->activate($id, $actorId);
                $message = 'Quiz activated.';
                break;
            default:
                $id = $input->int('id', 1);
                $message = $this->quizzes->delete($id, $actorId) === 'archived'
                    ? 'Quiz removed. Its attempts are kept for the audit trail.'
                    : 'Quiz deleted.';
        }
        return ['message' => $message, 'id' => $id];
    }
}
