<?php

/*
 * Tangerine365 - The E-Learning Suite
 *
 * Copyright (c) 2013-2026 (Tangerine365)
 * https://www.tangerinelms.com
 * License https://www.gnu.org/licenses/old-licenses/gpl-2.0.txt
 *
 * based on FORMA - The E-Learning Suite, Copyright (c) 2013-2023 (Forma), https://www.formalms.org
 * from docebo 4.0.5 CE 2008-2012 (c) docebo
 * License https://www.gnu.org/licenses/old-licenses/gpl-2.0.txt
 */

defined('IN_TANGERINE365') or exit('Direct access is forbidden.');

require_once \Tangerine365\lib\Tangerine365::inc(_lms_ . '/modules/organization/orglib.php');
require_once \Tangerine365\lib\Tangerine365::inc(_lms_ . '/modules/homerepo/homerepo.php');

class LoLms extends Model
{
    private $tdb = null;
    private $treeView = null;

    public function __construct()
    {
        $this->setTdb();
        parent::__construct();
    }

    public function setTdb($idCourse = false)
    {
        $this->tdb = new OrgDirDb($idCourse);
        $this->tdb->setFilterVisibility(true);
        $this->tdb->setFilterAccess(\Tangerine365\lib\Tangerine365User::getCurrentUser()->getArrSt());
        $this->treeView = new Org_TreeView($this->tdb, 'organization');

        return $this->tdb;
    }

    public function getLearningObjects($rootId)
    {
        return $this->treeView->getChildrensDataById($rootId);
    }

    public function getFolders($collection_id, $id = 0)
    {
        $learning_objects = $this->getLearningObjects($id);
        if (!isUserCourseSubcribed(\Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt(), $collection_id)) {
            foreach ($learning_objects as $index => $lo) {
                if (!$lo['isPublic']) {
                    $learning_objects[$index]['isPrerequisitesSatisfied'] = false;
                }
            }
        }

        return $learning_objects;
    }

    public function getCurrentState($idFolder = 0)
    {
        return $this->treeView->getCurrentState($idFolder);
    }

    public function getFolderTree()
    {
        $root_folder = $this->treeView->tdb->getFolderById(0);
        $tree = [$root_folder->id => []];
        $tree = $this->treeView->getFolderTree($tree);

        return $tree;
    }

}
