<?php

namespace Tangerine365\lib\Services\Courses;

use Tangerine365ACLManager;
use Tangerine365\lib\Services\BaseService;
use Tangerine365\lib\Interfaces\Accessible;



require_once _lms_.'/lib/lib.course.php';


class LearningGroupService extends BaseService implements Accessible
{

    protected Tangerine365ACLManager $aclManager;

    public function __construct() {

        $this->aclManager = new Tangerine365ACLManager();
        parent::__construct();
    }

    public function getAccessList($resourceId) : array {

        return $this->aclManager->getGroupUMembers($resourceId);
    }

    public function setAccessList($resourceId, array $selection) : bool {

        $old_users = $this->aclManager->getGroupUMembers($resourceId);

        $add_members = array_diff($selection, $old_users);
        $del_members = array_diff($old_users, $selection);

        if ($selection === $old_users) {
           return true;
        }

        if (count($add_members)) {
            foreach ($add_members as $idst_user) {
                $this->aclManager->addToGroup($resourceId, $idst_user);
            }
        }
        if (count($del_members)) {
            foreach ($del_members as $idst_user) {
                $this->aclManager->removeFromGroup($resourceId, $idst_user);
            }
        }

        return true;
    }
}