<?php

namespace Tangerine365\lib\Processors\Access;

/*
 * The people selector for the team of a manager (plugin Manager Tools): what is chosen with
 *   index.php?r=adm/userselector/show&instance=managerteam&id=<the manager's idst>
 * is kept by ManagerTeamAccessModel (plugins/ManagerTools/src/Team/ManagerTeamAccessModel.php) and the administrator comes back to the team page.
 */
class ManagerteamAccessProcessor extends AccessProcessor
{
    public const NAME = 'managerteam';

    public function getAccessList($resourceId): array
    {
        return $this->accessModel->getAccessList($resourceId);
    }

    public function setAccessList($resourceId, array $selection): self
    {
        $url = 'index.php?r=adm/managertools/team&manager=' . (int) $resourceId . '&msg=' . ($this->accessModel->setAccessList($resourceId, $selection) ? 'saved' : 'refused');
        $this->setRedirect($url);

        return $this;
    }
}
