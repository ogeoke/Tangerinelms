<?php

namespace Plugin\ManagerTools\Team;

use Plugin\ManagerTools\Support\Audit;

/**
 * The changes to who is a manager and who is in a manager's team, with the checks and the audit log. Used by the administrator screen and by the people
 * selector (ManagerTeamAccessModel). A person who is allowed to change teams only through "manage" may change any team of the tenant; an administrator
 * who is limited to a part of the company ($allowedUsers) can only put people of that part in a team.
 */
class Assignments
{
    private $managers;
    private $resolver;

    public function __construct(?ManagerRepository $managers = null, ?TeamResolver $resolver = null)
    {
        $this->managers = $managers ?: new ManagerRepository();
        $this->resolver = $resolver ?: new TeamResolver($this->managers);
    }

    public function addManager(int $actorId, int $userId): bool
    {
        $added = $this->managers->add($userId, $actorId);
        if ($added) {
            TeamResolver::reset();
            Audit::record('Manager Added', 'A person was made a manager', 'manager_tools.manager_added', [$userId]);
        }

        return $added;
    }

    public function removeManager(int $actorId, int $managerId): bool
    {
        $removed = $this->managers->remove($managerId);
        if ($removed) {
            TeamResolver::reset();
            Audit::record('Manager Removed', 'A person is no longer a manager', 'manager_tools.manager_removed', [$managerId]);
        }

        return $removed;
    }

    /**
     * Makes the team of a manager what the people selector chose.
     *
     * @param int[]      $idsts        the idst values chosen (users, groups, nodes, roles, levels)
     * @param int[]|null $allowedUsers when the person who saves is limited to part of the company: the people they may put in a team; null = no limit
     * @return array ['ok' => bool, 'error' => string, 'added' => int, 'removed' => int, 'team' => int (people in the team now)]
     */
    public function saveSelection(int $actorId, int $managerId, array $idsts, ?array $allowedUsers = null): array
    {
        $fail = static function (string $error): array {
            return ['ok' => false, 'error' => $error, 'added' => 0, 'removed' => 0, 'team' => 0];
        };
        if (!$this->managers->isManager($managerId)) {
            return $fail('This person is not a manager.');
        }
        if ($allowedUsers !== null) {
            $people = $this->resolver->peopleOf($idsts);
            if (array_diff($people, array_map('intval', $allowedUsers))) {
                return $fail('Some of the people chosen are outside the part of the company you manage.');
            }
        }
        $changed = $this->managers->replaceSelection($managerId, $idsts, $actorId);
        TeamResolver::reset();
        $team = count($this->resolver->usersOf($managerId));
        if ($changed['added'] || $changed['removed']) {
            Audit::record(
                'Manager Team Changed',
                'The team of a manager was changed',
                'manager_tools.team_changed',
                [$managerId],
                ['Choices added' => count($changed['added']), 'Choices removed' => count($changed['removed']), 'People in the team' => $team]
            );
        }

        return ['ok' => true, 'error' => '', 'added' => count($changed['added']), 'removed' => count($changed['removed']), 'team' => $team];
    }
}
