<?php

namespace Tangerine365\lib\Processors\Access;

/*
 * The people selector for the required reading of a book (plugin Ebooks): what is chosen with
 *   index.php?r=adm/userselector/show&instance=ebookassign&id=<the book's id>
 * is kept by EbookAssignAccessModel (plugins/Ebooks/src/Service/EbookAssignAccessModel.php) and the administrator comes back to the book's page.
 */
class EbookassignAccessProcessor extends AccessProcessor
{
    public const NAME = 'ebookassign';

    public function getAccessList($resourceId): array
    {
        return $this->accessModel->getAccessList($resourceId);
    }

    public function setAccessList($resourceId, array $selection): self
    {
        $url = 'index.php?r=adm/ebooks/assign&id=' . (int) $resourceId . '&msg=' . ($this->accessModel->setAccessList($resourceId, $selection) ? 'saved' : 'refused');
        $this->setRedirect($url);

        return $this;
    }
}
