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

class LomanagerLms extends Model
{
    public const ORGDIRDB = 'organization';
    public const REPODIRDB = 'pubrepo';
    public const HOMEREPODIRDB = 'homerepo';

    public const STORAGE_HOMEREPODIRDB = 'storage_home';
    public const STORAGE_ORGDIRDB = 'storage_course';
    public const STORAGE_REPODIRDB = 'storage_pubrepo';

    private $tdb = null;
    private $treeView = null;
    private $module = null;
    private $tdbType = self::ORGDIRDB;

    public function __construct()
    {
        $this->setTdb();
        parent::__construct();
    }

    public function setTdb($type = self::ORGDIRDB, $idCourse = false, $idUser = false)
    {
        if ($idUser === false) {
            $idUser = \Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt();
        }

        switch ($type) {
            case self::ORGDIRDB:
                require_once \Tangerine365\lib\Tangerine365::inc(_lms_ . '/modules/organization/orglib.php');
                require_once \Tangerine365\lib\Tangerine365::inc(_lms_ . '/class.module/class.organization.php');
                $this->tdb = new OrgDirDb($idCourse);
                $this->module = new Module_Organization();
                break;
            case self::REPODIRDB:
                require_once \Tangerine365\lib\Tangerine365::inc(_lms_ . '/lib/lib.repo.php');
                require_once \Tangerine365\lib\Tangerine365::inc(_lms_ . '/class.module/class.pubrepo.php');
                $this->tdb = new RepoDirDb($GLOBALS['prefix_lms'] . '_repo', $idUser);
                $this->module = new Module_Pubrepo();
                break;
            case self::HOMEREPODIRDB:
                require_once \Tangerine365\lib\Tangerine365::inc(_lms_ . '/modules/homerepo/homerepo.php');
                require_once \Tangerine365\lib\Tangerine365::inc(_lms_ . '/class.module/class.homerepo.php');
                $this->tdb = new HomerepoDirDb($GLOBALS['prefix_lms'] . '_homerepo', $idUser);
                $this->module = new Module_Homerepo();
                break;
            default:
                throw new Error('Missing directory type in self constructor');
        }
        $this->treeView = new Org_TreeView($this->tdb, $type);
        $this->tdbType = $type;

        return $this->tdb;
    }

    /**
     * Audit log entry for a change made from the learning object manager (course organization,
     * public repository or personal repository). Best effort, never alters the operation.
     *
     * @param Folder|null $folder the tree node, read before the change when the node is removed or renamed
     */
    private function auditLo(string $action, string $summary, string $eventType, $folder, array $event = [], $title = null)
    {
        $repositories = [
            self::ORGDIRDB => 'Course organization',
            self::REPODIRDB => 'Public repository',
            self::HOMEREPODIRDB => 'My files repository',
        ];
        $objectType = $folder ? (string) $folder->otherValues[REPOFIELDOBJECTTYPE] : '';
        $event['context'] = ($event['context'] ?? []) + ['Repository' => $repositories[$this->tdbType] ?? $this->tdbType];
        if ($this->tdbType !== self::ORGDIRDB) {
            $event['related'] = [];
        }
        \Tangerine365\lib\Audit\AuditLog::recordLearningObject(
            $action,
            $summary,
            $eventType,
            $objectType !== '' ? $objectType : 'folder',
            $folder ? $folder->id : null,
            $title ?? ($folder ? $folder->otherValues[REPOFIELDTITLE] : null),
            $event
        );
    }

    public function getTdb()
    {
        return $this->tdb;
    }

    public function getTreeView()
    {
        return $this->treeView;
    }

    public function getLearningObjects($rootId, $reorder = true)
    {
        if ($reorder) {
            $this->treeView->reoderTree(); // walks the whole tree: once per request is enough
        }

        return $this->treeView->getChildrensDataById($rootId);
    }

    public function getFolders($collection_id, $id = 0, $reorder = true)
    {
        $learning_objects = $this->getLearningObjects($id, $reorder);
        if (!isUserCourseSubcribed(\Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt(), $collection_id)) {
            foreach ($learning_objects as $index => $lo) {
                if (!$lo['isPublic']) {
                    $learning_objects[$index]['isPrerequisitesSatisfied'] = false;
                }
            }
        }

        return $learning_objects;
    }

    public function getFolderTree()
    {
        $root_folder = $this->treeView->tdb->getFolderById(0);
        $tree = [$root_folder->id => []];
        $tree = $this->treeView->getFolderTree($tree);

        return $tree;
    }

    public function getCurrentState($idFolder = 0)
    {
        return $this->treeView->getCurrentState($idFolder);
    }

    public function setCurrentTab($tab)
    {
        $storage = ['tabview_storage_status' => $tab];
        $this->session->set('storage', $storage);
        $this->session->save();

        return serialize($storage);
    }

    public function getCurrentTab()
    {
        $tab = self::STORAGE_ORGDIRDB;
        $storage = $this->session->get('storage');
        if ($storage) {
            $tab = $storage['tabview_storage_status'];
        } else {
            $this->setCurrentTab($tab);
        }

        return $tab;
    }

    public function deleteFolder($id)
    {
        $folder = $this->tdb->getFolderById((string) $id);
        $lo = createLO($folder->otherValues[REPOFIELDOBJECTTYPE]);
        if ($lo) {
            // delete categorized resource
            require_once _lms_ . '/lib/lib.kbres.php';
            $kbres = new KbRes();
            $kbres->deleteResourceFromItem(
                $folder->otherValues[REPOFIELDIDRESOURCE],
                $folder->otherValues[REPOFIELDOBJECTTYPE],
                'course_lo'
            );
            // ---------------------------
            $lo->del($folder->otherValues[REPOFIELDIDRESOURCE]);
        }

        $result = $this->tdb->_deleteTree($folder);

        // SCORM packages are already audited by the SCORM deletion itself
        if ($result && $folder && $folder->otherValues[REPOFIELDOBJECTTYPE] !== 'scormorg') {
            $isFolder = (string) $folder->otherValues[REPOFIELDOBJECTTYPE] === '';
            $this->auditLo($isFolder ? 'Learning Object Folder Deletion' : 'Learning Object Deletion', $isFolder ? 'Folder deleted' : 'Learning object deleted', 'learning_object.deleted', $folder);
        }

        return $result;
    }

    public function renameFolder($id, $newName)
    {
        $folder = $this->tdb->getFolderById((string) $id);
        $oldTitle = $folder ? $folder->otherValues[REPOFIELDTITLE] : null;

        $result = $this->tdb->renameFolder($folder, $newName);

        if ($folder && $result !== false) {
            $this->auditLo('Learning Object Rename', 'Learning object renamed', 'learning_object.updated', $folder, [
                'changes' => \Tangerine365\lib\Audit\AuditLog::diff(['title' => $oldTitle], ['title' => $newName]),
            ], $newName);
        }

        return $result;
    }

    public function moveFolder($id, $newParentId)
    {
        $folder = $this->tdb->getFolderById((string) $id);
        $newParent = $this->tdb->getFolderById((string) $newParentId);

        $result = $folder->move($newParent);

        if ($folder && $result !== false) {
            $this->auditLo('Learning Object Move', 'Learning object moved to another folder', 'learning_object.moved', $folder, [
                'context' => ['New Parent Folder' => $newParent ? $newParent->otherValues[REPOFIELDTITLE] : $newParentId],
            ]);
        }

        return $result;
    }

    public function reorder($idToMove, $newParent, $newOrder)
    {
        $folder = $this->tdb->getFolderById((string) $idToMove);

        $result = $folder->reorder($newParent, $newOrder);

        if ($folder && $result !== false) {
            $this->auditLo('Learning Object Reorder', 'Learning object order changed', 'learning_object.moved', $folder, [
                'context' => ['New Parent Folder ID' => $newParent],
            ]);
        }

        return $result;
    }

    public function copy($id, $fromType)
    {
        require_once _adm_ . '/lib/lib.sessionsave.php';
        $saveObj = new Session_Save();
        $saveName = $saveObj->getName('crepo', true);
        $folder = $this->tdb->getFolderById((string) $id);
        $saveData = [
            'repo' => $fromType,
            'id' => $id,
            'objectType' => $folder->otherValues[REPOFIELDOBJECTTYPE],
            'name' => $folder->otherValues[REPOFIELDTITLE],
            'idResource' => $folder->otherValues[REPOFIELDIDRESOURCE],
        ];
        $saveObj->save($saveName, $saveData);

        return true;
    }

    public function paste($folderId)
    {
        require_once _adm_ . '/lib/lib.sessionsave.php';
        $saveObj = new Session_Save();
        if ($saveObj->nameExists('crepo')) {
            $saveData = $saveObj->load('crepo');

            if ($saveData['objectType']) {
                $lo = createLO($saveData['objectType']);
                $idResource = $lo->copy((int) $saveData['idResource']);
                if ($idResource != 0) {
                    $idReference = $this->tdb->addItem($folderId,
                        $saveData['name'],
                        $saveData['objectType'],
                        $idResource,
                        0, /* idCategory */
                        0, /* idUser */
                        \Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt(), /* idAuthor */
                        '1.0' /* version */,
                        '_DIFFICULT_MEDIUM', /* difficult */
                        '', /* description */
                        '', /* language */
                        '', /* resource */
                        '', /* objective */
                        date('Y-m-d H:i:s')
                    );

                    if ($saveData['objectType'] !== 'scormorg') { // SCORM cloning is audited by the SCORM copy itself
                        $this->auditLo('Learning Object Copy', 'Learning object copied', 'learning_object.copied', null, [
                            'context' => ['Copied From Object ID' => $saveData['idResource'], 'New Object ID' => $idResource, 'Copied From' => $saveData['repo'] ?? ''],
                        ], $saveData['name']);
                    }

                    return $idReference;
                }
            } elseif ($this->session->get('idCourse')) {
                // It's a directory
                $result = $this->tdb->addFolderById(0, $saveData['name'], $this->session->get('idCourse'));
                $this->auditLo('Learning Object Folder Creation', 'Folder created (pasted)', 'learning_object.created', null, [], $saveData['name']);

                return $result;
            }
        }

        return false;
    }

    public function addFolderById($selectedNode, $folderName, $idCourse)
    {
        $result = $this->tdb->addFolderById($selectedNode, $folderName, $idCourse);
        $this->auditLo('Learning Object Folder Creation', 'Folder created', 'learning_object.created', null, [], $folderName);

        return $result;
    }

    public function getLoTypes()
    {
        $query = 'SELECT objectType AS type FROM %lms_lo_types';
        $rs = sql_query($query);

        $lo_types = [
            [
                'type' => 'folder',
                'title' => Lang::t('_DIRECTORY', 'organization_chart'),
            ],
        ];
        while ($lo_type = sql_fetch_assoc($rs)) {
            $lo_type['title'] = Lang::t("_LONAME_{$lo_type['type']}", 'storage');
            $lo_types[] = $lo_type;
        }

        return $lo_types;
    }

    public function formatLoData($loData)
    {
        $results = [];
        foreach ($loData as $lo) {
            $type = $lo['typeId'];
            $id = $lo['id'];
            $lo['actions'] = [];
            if (!$lo['is_folder']) {
                if ($lo['play'] && !$lo['canEdit']) {
                    $lo['actions'][] = [
                        'name' => 'play',
                        'active' => true,
                        'type' => 'link',
                        'content' => 'index.php?modname=' . $this->module->module_name . "&op=custom_playitem&id_item=$id",
                        'showIcon' => false,
                        'icon' => 'icon-play',
                        'label' => 'Play',
                    ];
                } elseif ($lo['canEdit']) {
                    $lo['actions'][] = [
                        'name' => 'play',
                        'active' => true,
                        'type' => 'link',
                        'content' => 'index.php?modname=' . $this->module->module_name . "&op=custom_playitem&edit=1&id_item=$id",
                        'showIcon' => false,
                        'icon' => 'icon-play',
                        'label' => 'Play',
                    ];
                }
            }
            if ($lo['canEdit']) {
                if (!$lo['is_folder']) {
                    $lo['actions'][] = [
                        'name' => 'edit',
                        'active' => true,
                        'type' => 'link',
                        'content' => "index.php?r=lms/lomanager/edit&id=$id&type=$type",
                        'showIcon' => true,
                        'icon' => 'icon-edit',
                        'label' => 'Edit',
                    ];
                }

                $lo['actions'][] = [
                    'name' => 'properties',
                    'active' => true,
                    'type' => 'submit',
                    'content' => "${type}[org_opproperties][$id]",
                    'showIcon' => true,
                    'icon' => 'icon-properties',
                    'label' => 'Properties',
                ];

                $lo['actions'][] = [
                     'name' => 'access',
                     'active' => true,
                     'type' => 'link',
                     'content' => "/appCore/index.php?r=adm/userselector/show&id=$id&instance=$type",
                     'showIcon' => true,
                     'icon' => 'icon-access',
                     'label' => 'Access',
                 ];

               // $lo['actions'][] = [
               //     'name' => 'access',
               //     'active' => true,
               //     'type' => 'submit',
               //     'content' => "${type}[org_opaccess][$id]",
               //     'showIcon' => true,
               //     'icon' => 'icon-access',
               //     'label' => 'Access',
               // ];

                if ($lo['canBeCategorized']) {
                    $lo['actions'][] = [
                        'name' => 'categorize',
                        'active' => true,
                        'type' => 'submit',
                        'content' => "${type}[org_opcategorize][$id]",
                        'showIcon' => true,
                        'icon' => 'icon-categorize',
                        'label' => 'Categorize',
                    ];
                }

                if (!$lo['is_folder']) {
                    $lo['actions'][] = [
                        'name' => 'copy',
                        'active' => true,
                        'type' => 'ajax',
                        'content' => "index.php?r=lms/lomanager/copy&id=$id&type=$type&newType=",
                        'showIcon' => true,
                        'icon' => 'icon-copy',
                        'label' => 'Copy',
                    ];
                }

                $lo['actions'][] = [
                    'name' => 'delete',
                    'active' => true,
                    'type' => 'link',
                    'content' => "index.php?r=lms/lomanager/delete&id=$id&type=$type",
                    'showIcon' => true,
                    'icon' => 'icon-delete',
                    'label' => 'Delete',
                ];
            }
            $results[] = $lo;
        }

        return $results;
    }

    public function completeAction()
    {
        $this->module->initialize();
    }

    /**
     * Id of the tree node created by the completeAction just run, if it created an object of the given type.
     *
     * @param string $objectType
     *
     * @return int 0 if no object of that type was created
     */
    public function getCreatedItemId($objectType)
    {
        $treeView = $this->module->treeView ?? null;
        if ($treeView instanceof RepoTreeView
            && $treeView->op === 'createLOEnd'
            && $treeView->creatingObjectType === $objectType) {
            return (int) $treeView->createdItemId;
        }

        return 0;
    }
}
