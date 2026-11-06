<?php

use Tangerine365\lib\Helpers\HelperTool;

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

class LomanagerLmsController extends LmsController
{
    public $name = 'lo-manager';

    /** @var Services_JSON */
    protected $json;

    /**
     * @var LomanagerLms
     */
    protected $model;

    protected $idCourse;

    public function init()
    {
        $this->idCourse = (int) $this->session->get('idCourse');
        checkPerm('view', false, 'storage');
        $this->json = new Services_JSON();
        $this->model = new LomanagerLms();
        $this->setTab();
    }

    protected function setTab()
    {
    }

    /**
     * @param $idCourse
     * @param false $idFolder
     *
     * @return array|void
     */
    protected function getFolders($idCourse, $idFolder = false)
    {
        $folders = array_values($this->model->getFolders($idCourse, $idFolder));
        $loData = $this->filterLoByAuthor($folders);
        $results = [];
        if(count($loData)){
            switch ($loData[0]['typeId']) {
                case LomanagerLms::ORGDIRDB:
                    $results = LomanagerorganizationLmsController::formatLoData($loData);
                    break;
                case LomanagerLms::REPODIRDB:
                    $results = LomanagerrepoLmsController::formatLoData($loData);
                    break;
                case LomanagerLms::HOMEREPODIRDB:
                    $results = LomanagerhomerepoLmsController::formatLoData($loData);
                    break;
                default:
            }
        }


        if (!empty($loData)) {
            $eventData = Events::trigger(sprintf('lms.course_lo_%s.folder_listing', $loData[0]['typeId']), ['teacher' => true, 'idCourse' => $idCourse, 'idFolder' => $idFolder, 'learningObjects' => $results]);
            $results = $eventData['learningObjects'];
        }

        return $results;
    }

    protected function getCurrentState($idFolder = false)
    {
        return $this->model->getCurrentState($idFolder);
    }

    public function show()
    {

        if (\Tangerine365\lib\Tangerine365::errorsExists()) {
            UIFeedback::error(\Tangerine365\lib\Tangerine365::getFormattedErrors(true));
        }

        $lo_types = $this->model->getLoTypes();

        // plugins may add entries to the "Create new" list of the course's own content (each: title, url, type = the icon of a learning object type, hint)
        $createMenu = Events::trigger('lms.lomanager.create_menu', ['idCourse' => $this->idCourse, 'items' => []]);

        $tabsControllers = [];

        if (checkPerm('home', true, 'storage')) {
            $tabsControllers[] = new LomanagerhomerepoLmsController();
        }

        if (checkPerm('lesson', true, 'storage')) {
            $tabsControllers[] = new LomanagerorganizationLmsController();
        }

        if (checkPerm('public', true, 'storage')) {
            $tabsControllers[] = new LomanagerrepoLmsController();
        }

        $tabs = [];

        /** @var LomanagerLmsController $controller */
        foreach ($tabsControllers as $controller) {
            $tabs[] = $controller->getTab();
        }

        $this->render('show', [
            'tabs' => $tabs,
            'lo_types' => $lo_types,
            'extra_items' => $createMenu['items'] ?? [],
            'new_objects_prompt' => $this->getNewObjectsPrompt(),
        ]);
    }

    /**
     * Question for the admin when objects were added to a course that learners already completed.
     *
     * @return array|null
     */
    protected function getNewObjectsPrompt()
    {
        if ($this->idCourse <= 0 || !checkPerm('lesson', true, 'storage')) {
            return null;
        }

        require_once _lms_ . '/lib/lib.coursecompletion.php';
        $newObjects = CourseCompletion::getRememberedNewObjects($this->idCourse);
        if (empty($newObjects)) {
            return null;
        }

        $learners = count(CourseCompletion::getCompletedLearnersMissingObjects($this->idCourse, $newObjects));
        if ($learners === 0) {
            CourseCompletion::forgetNewObjects($this->idCourse);

            return null;
        }

        return [
            'text' => Lang::t('_NEW_LO_COMPLETED_LEARNERS', 'storage', ['[count]' => $learners], false,
                '[count] learner(s) have already completed this course. Do they need to take the new learning object(s)? '
                . 'If yes, their course status goes back to "In progress" until they complete the new object(s). '
                . 'Certificates already issued are kept.'),
            'yes' => Lang::t('_NEW_LO_REQUIRE_YES', 'storage', [], false, 'Yes, they must take it'),
            'no' => Lang::t('_NEW_LO_REQUIRE_NO', 'storage', [], false, 'No, keep them completed'),
        ];
    }

    /**
     * Admin's answer to the new objects question.
     */
    public function requireNewObjects()
    {
        checkPerm('lesson', false, 'storage');
        require_once _lms_ . '/lib/lib.coursecompletion.php';

        $newObjects = CourseCompletion::getRememberedNewObjects($this->idCourse);
        CourseCompletion::forgetNewObjects($this->idCourse);

        if (Tangerine365\lib\Get::req('require', DOTY_INT, 0) === 1 && !empty($newObjects)) {
            $reopened = CourseCompletion::reopenForNewObjects($this->idCourse, $newObjects);
            UIFeedback::info(Lang::t('_NEW_LO_LEARNERS_REOPENED', 'storage', ['[count]' => $reopened], false,
                '[count] learner(s) moved back to "In progress".'));
            \Tangerine365\lib\Audit\AuditLog::record('Course Completion Reopened For New Learning Objects', [
                'summary' => 'Learners who completed the course must take the new learning object(s)',
                'event_type' => 'course.completion_reopened',
                'category' => 'course',
                'resource' => \Tangerine365\lib\Audit\AuditLog::course($this->idCourse),
                'context' => ['Learners Moved Back To In Progress' => (int) $reopened, 'New Learning Object IDs' => implode(',', (array) $newObjects)],
            ]);
        }

        Util::jump_to('index.php?r=lms/lomanager/show');
    }

    public function setCurrentTab()
    {
        echo $this->json->encode(false);
        exit;
    }

    public function get()
    {
        $id = Tangerine365\lib\Get::req('id', DOTY_INT, false);
        $responseData = [];
        $responseData['data'] = $this->getFolders($this->idCourse, $id);
        $responseData['currentState'] = serialize([$this->getCurrentState(0)]);
        echo $this->json->encode($responseData);
        exit;
    }

    public function getFolderTree()
    {
        $responseData = [];
        $responseData['data'] = $this->model->getFolderTree();
        echo $this->json->encode($responseData);
        exit;
    }

    public function delete()
    {
        $idsString = Tangerine365\lib\Get::req('ids', DOTY_MIXED, false);
        $ids = explode(',', $idsString);

        $responseData = [];
        $id = Tangerine365\lib\Get::req('id', DOTY_INT, false);
        if ($id !== '' && $id !== false) {
            $ids = [$id];
        }

        foreach ($ids as $id) {
            if ($id !== '' && $id !== false) {
                $res = $this->model->deleteFolder($id);
                $responseData[] = ['success' => $res, 'id' => $id];
            }
        }
        echo $this->json->encode($res);
        exit;
    }

    public function rename()
    {
        $id = Tangerine365\lib\Get::req('id', DOTY_INT, false);
        $newName = Tangerine365\lib\Get::req('newName', DOTY_STRING, false);
        echo $this->json->encode($this->model->renameFolder($id, $newName));
        exit;
    }

    public function move()
    {
        $idsString = Tangerine365\lib\Get::req('ids', DOTY_MIXED, false);
        $ids = explode(',', $idsString);
        $newParent = Tangerine365\lib\Get::req('newParent', DOTY_INT, false);

        $responseData = [];

        if ($ids && $newParent !== false) {
            foreach ($ids as $id) {
                $res = $this->model->moveFolder($id, $newParent);
                $responseData[] = ['success' => $res, 'id' => $id];
            }
        }
        exit($this->json->encode($responseData));
    }

    public function reorder()
    {
        $newParent = Tangerine365\lib\Get::req('newParent', DOTY_INT, false);
        $newOrderString = Tangerine365\lib\Get::req('newOrder', DOTY_STRING, false);
        $newOrder = explode(',', $newOrderString);
        $newOrder = array_filter($newOrder);

        $responseData = [];

        if ($id = Tangerine365\lib\Get::req('id', DOTY_INT, false)) {
            $res = $this->model->reorder($id, $newParent, $newOrder ? $newOrder : null);
            $responseData = ['success' => $res, 'id' => $id];
        }
        exit($this->json->encode($responseData));
    }

    public function edit()
    {
        $id = Tangerine365\lib\Get::req('id', DOTY_INT, false);
        $edit_mode = Tangerine365\lib\Get::req('edit_mode', DOTY_STRING, '');

        require_once \Tangerine365\lib\Tangerine365::inc(_adm_ . '/lib/lib.sessionsave.php');
        $saveObj = new Session_Save();
        $saveName = $saveObj->getName('organization' . $this->idCourse, true);
        $saveObj->save($saveName, $this->model->getTreeView()->getState());

        $folder = $this->model->getTdb()->getFolderById((string) $id);
        $lo = createLO($folder->otherValues[REPOFIELDOBJECTTYPE]);

        if($edit_mode === 'scorm_edit'){
            $lo->edit($folder->otherValues[REPOFIELDIDRESOURCE], 'index.php?r=lms/lomanager/completeAction',$edit_mode);
        }
        else{
            $lo->edit($folder->otherValues[REPOFIELDIDRESOURCE], 'index.php?r=lms/lomanager/completeAction');
        }
    }

    public function createFolder()
    {
        $selectedNode = Tangerine365\lib\Get::req('selectedNode', DOTY_INT, false);
        $folderName = Tangerine365\lib\Get::req('folderName', DOTY_STRING, false);

        if (!$folderName) {
            header('HTTP/1.1 400');
            echo $this->json->encode(['error' => Lang::t('_NAME_REQUIRED', 'storage')]);
        } else {
            $this->model->addFolderById($selectedNode, $folderName, $this->idCourse);
            echo $this->json->encode(true);
        }
        exit;
    }

    public function copy()
    {
        $fromType = Tangerine365\lib\Get::req('type', DOTY_STRING, false);
        $newtype = Tangerine365\lib\Get::req('newtype', DOTY_STRING, false);

        if ($ids = Tangerine365\lib\Get::req('ids', DOTY_MIXED, false)) {
            $ids_arr = explode(',', $ids);
            $this->model->setTdb($fromType);
            foreach ($ids_arr as $id) {
                if ($id > 0 && $this->model->copy($id, $fromType)) {
                    $this->model->setTdb($newtype);
                    $this->model->paste(0);
                    $this->model->setTdb($fromType);
                }
            }
        }
        exit($this->json->encode(true));
    }

    public function completeAction()
    {
        $this->model->completeAction();
        Util::jump_to($this->getCompleteActionUrl());
    }

    /**
     * Where to land once completeAction has been processed.
     *
     * @return string
     */
    protected function getCompleteActionUrl()
    {
        return 'index.php?r=lms/lomanager/show';
    }

    public static function getLearningObjectIcon($learningObject)
    {
        switch ($learningObject['type']) {
            case 'item':
                $resource = \Tangerine365\db\DbConn::getInstance()->query('SELECT  title, path FROM %lms_materials_lesson WHERE idLesson = ' . (int) $learningObject['resource']);

                $result = \Tangerine365\db\DbConn::getInstance()->fetch_assoc($resource);
                $fileTypeArray = explode('.', $result['path']);

                return strtolower(end($fileTypeArray));
            default:
                return $learningObject['image_type'];
        }
    }

    public function filterLoByAuthor($loData) {
        $pg = new \PluginManager('Contentapproval');
        foreach ($loData as $indx => $lo) {
            if (!$lo['isApproved'] && $lo['loAuthor'] != \Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt() && $pg::is_plugin_active("Contentapproval")) {
                unset($loData[$indx]);
            }
        }

        return array_values($loData);
    }

}
