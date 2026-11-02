<?php

namespace Plugin\Gamification\Admin;

use Plugin\Gamification\Infrastructure\GuardException;
use Plugin\Gamification\Infrastructure\GuardedInput;
use Plugin\Gamification\Infrastructure\RequestGuard;
use Plugin\Gamification\Services\LearnerAdministrationService;
use Plugin\Gamification\Services\LearnerDirectoryService;

/**
 * The admin Learners page's six manual operations (M8b):
 *
 *   RequestGuard::adminWrite()  POST + signed in + "manage" + CSRF, first
 *     -> server-owned fields refused (tenant, actor, ...)
 *     -> "op" from the allow-list below
 *     -> LearnerAdministrationService (learner resolved in the trusted
 *        tenant; the actor is the signed-in admin)
 *
 * Answers the refreshed learner profile, so the page shows the stored
 * result. Nothing here touches a table.
 */
final class LearnerActionHandler extends CatalogActionHandler
{
    public const OPERATIONS = ['award_xp', 'deduct_xp', 'award_badge', 'revoke_badge', 'award_achievement', 'revoke_achievement'];

    private LearnerAdministrationService $admin;
    private LearnerDirectoryService $directory;

    public function __construct(RequestGuard $guard, LearnerAdministrationService $admin, LearnerDirectoryService $directory)
    {
        parent::__construct($guard);
        $this->admin = $admin;
        $this->directory = $directory;
    }

    protected function operations(): array
    {
        return self::OPERATIONS;
    }

    protected function perform(string $op, GuardedInput $input, int $actorId): array
    {
        $user = $input->int('user', 1);
        $reason = $input->string('reason', 500);
        $token = $input->optionalString('token', 64);
        switch ($op) {
            case 'award_xp':
                $result = $this->admin->awardXp($user, $input->int('amount', 1, LearnerAdministrationService::MAX_AMOUNT), $reason, $actorId, $token);
                break;
            case 'deduct_xp':
                $result = $this->admin->deductXp($user, $input->int('amount', 1, LearnerAdministrationService::MAX_AMOUNT), $reason, $actorId, $token);
                break;
            case 'award_badge':
                $result = $this->admin->awardBadge($user, $input->int('target', 1), $reason, $actorId, $token);
                break;
            case 'revoke_badge':
                $result = $this->admin->revokeBadge($user, $input->int('target', 1), $reason, $actorId);
                break;
            case 'award_achievement':
                $result = $this->admin->awardAchievement($user, $input->int('target', 1), $reason, $actorId);
                break;
            case 'revoke_achievement':
                $result = $this->admin->revokeAchievement($user, $input->int('target', 1), $reason, $actorId);
                break;
            default:
                // Unreachable through the allow-list; never fall through to an operation.
                throw new GuardException('Please check the highlighted fields.', GuardException::INVALID, ['op' => 'Choose a valid option.']);
        }
        return ['message' => $result['message'], 'profile' => $this->directory->profile($user)];
    }
}
