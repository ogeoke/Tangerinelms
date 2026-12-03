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
    protected function getFolders($idCourse, $idFolder = false, $reorder = true)
    {
        $folders = array_values($this->model->getFolders($idCourse, $idFolder, $reorder));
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
            'no_course_open' => ($this->idCourse <= 0 && checkPerm('lesson', true, 'storage')) ? self::noCourseOpenText() : '',
            'no_course_link' => Lang::t('_LO_GO_TO_MY_COURSES', 'storage', [], false, 'Go to My courses'),
        ]);
    }

    /** Shown when the course objects tab is open with no course in the session (e.g. after signing in again from a saved link). */
    public static function noCourseOpenText()
    {
        return Lang::t('_LO_NO_COURSE_OPEN', 'storage', [], false,
            'No course is open. To add content to a course, open the course from My courses first.');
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
        if (useNewUi() && Tangerine365\lib\Get::req('og', DOTY_INT, 0) === 1) {
            // 1Gov toolbar (lomanager/show.html.twig): search, filters, sort and page applied to this same listing
            [$responseData['data'], $responseData['og']] = $this->ogList((int) $id, $responseData['data']);
        }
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

    /** rows of the list before paging: the 1Gov "Course order" view pages nothing, so drag-and-drop reorder sees every sibling */
    public const OG_PAGE_SIZE = 10;

    /**
     * 1Gov: the toolbar's search, type, status and owner filters, sort and page, applied on the server to the listing
     * get() built, and the data the design shows that the listing lacks (updated date, owner, status, folder counts).
     * A search or filter looks through the whole selected folder, sub-folders included, through the same listing
     * code (getFolders), so what a user may see and do is unchanged.
     *
     * @return array [items of the page, meta]
     */
    protected function ogList(int $idFolder, array $items): array
    {
        $get = static fn ($name, $default = '') => trim((string) Tangerine365\lib\Get::req($name, DOTY_STRING, $default));
        $q = mb_strtolower($get('og_q'));
        $type = $get('og_type');
        $status = $get('og_status');
        $owner = (int) Tangerine365\lib\Get::req('og_owner', DOTY_INT, 0);
        $sort = in_array($get('og_sort', 'order'), ['order', 'updated_desc', 'updated_asc', 'name_asc', 'name_desc', 'type'], true) ? $get('og_sort', 'order') : 'order';
        $page = max(1, (int) Tangerine365\lib\Get::req('og_page', DOTY_INT, 1));
        $filtered = $q !== '' || $type !== '' || $status !== '' || $owner > 0;

        $scope = $this->ogScope();
        $rows = $scope['rows'];
        if ($idFolder > 0 && !in_array($idFolder, $scope['folders'], true)) {
            // main.js keeps one selected folder for all three tabs (localStorage), so a tab can be asked for a folder
            // of another tab; the listing then falls back to this tab's root, and so do the counts
            $idFolder = 0;
        }

        if ($filtered) {
            // the selected folder and everything below it
            $all = [];
            $queue = $items;
            while ($queue) {
                $item = array_shift($queue);
                $all[] = $item;
                if (!empty($item['is_folder'])) {
                    foreach ($this->getFolders($this->idCourse, (int) $item['id'], false) as $child) {
                        $queue[] = $child;
                    }
                }
            }
            $items = $all;
        }

        foreach ($items as &$item) {
            $row = $rows[(int) $item['id']] ?? [];
            $isFolder = !empty($item['is_folder']);
            $item['og'] = [
                'type' => $isFolder ? 'folder' : (string) ($item['type'] ?? ''),
                'ext' => $isFolder ? '' : strtolower((string) ($item['image_type'] ?? '')),
                'updated' => $row['updated'] ?? '',
                'owner' => (int) ($row['author'] ?? 0),
                'ownerName' => $scope['owners'][(int) ($row['author'] ?? 0)] ?? '',
                'status' => $row['status'] ?? '',
                'count' => $isFolder ? (int) ($scope['counts'][(int) $item['id']] ?? 0) : null,
                // where a search result lives, under the selected folder
                'where' => $filtered ? $this->ogTrail($row['path'] ?? '', $scope, $idFolder) : '',
            ];
        }
        unset($item);

        if ($filtered) {
            $items = array_values(array_filter($items, static function ($item) use ($q, $type, $status, $owner) {
                return ($q === '' || mb_strpos(mb_strtolower(strip_tags((string) $item['title'])), $q) !== false)
                    && ($type === '' || $item['og']['type'] === $type)
                    && ($status === '' || $item['og']['status'] === $status)
                    && ($owner === 0 || $item['og']['owner'] === $owner);
            }));
        }

        $title = static fn ($item) => mb_strtolower(strip_tags((string) $item['title']));
        switch ($sort) {
            case 'updated_desc':
            case 'updated_asc':
                usort($items, static fn ($a, $b) => $sort === 'updated_desc' ? strcmp($b['og']['updated'], $a['og']['updated']) : strcmp($a['og']['updated'], $b['og']['updated']));
                break;
            case 'name_asc':
            case 'name_desc':
                usort($items, static fn ($a, $b) => $sort === 'name_asc' ? strcmp($title($a), $title($b)) : strcmp($title($b), $title($a)));
                break;
            case 'type':
                usort($items, static fn ($a, $b) => strcmp($a['og']['type'], $b['og']['type']) ?: strcmp($title($a), $title($b)));
                break;
        }

        $total = count($items);
        $reorderable = !$filtered && $sort === 'order';
        $per = $reorderable ? max(1, $total) : self::OG_PAGE_SIZE;
        $pages = max(1, (int) ceil($total / $per));
        $page = min($page, $pages);
        $items = array_slice($items, ($page - 1) * $per, $per);

        return [$items, [
            'total' => $total,
            'page' => $page,
            'pages' => $pages,
            'from' => $total ? ($page - 1) * $per + 1 : 0,
            'to' => ($page - 1) * $per + count($items),
            'filtered' => $filtered,
            'reorderable' => $reorderable,
            'folderCount' => (int) ($scope['counts'][$idFolder] ?? 0),
            'counts' => $scope['counts'],
            'types' => $scope['types'],
            'owners' => array_map(static fn ($id, $name) => ['id' => $id, 'name' => $name], array_keys($scope['owners']), array_values($scope['owners'])),
            'statuses' => $scope['hasStatus'] ? ['visible', 'hidden', 'scheduled', 'expired'] : [],
        ]];
    }

    /**
     * Every row of this tab's tree in one query, scoped by the tree's own filter (course, owner, ...): updated date,
     * author and status per id, learning objects per folder (sub-folders included), and the types and owners in use.
     */
    protected function ogScope(): array
    {
        $tdb = $this->model->getTdb();
        $table = $tdb->table;
        $fields = $tdb->_getArrBaseFields($table);
        $hasStatus = $table === $GLOBALS['prefix_lms'] . '_organization';
        $rs = sql_query('SELECT ' . $fields['id'] . ' AS id, ' . $fields['path'] . ' AS path, ' . $table . '.objectType AS objectType, ' . $table . '.title AS title, '
            . $table . '.idAuthor AS author, ' . $table . '.updated_at AS updated_at'
            . ($hasStatus ? ', ' . $table . '.visible AS visible, ' . $table . '.publish_from AS publish_from, ' . $table . '.publish_to AS publish_to' : '')
            . ' FROM ' . $table . $tdb->_getOtherTables() . $tdb->_outJoinFilter($table)
            . ' WHERE (1 = 1' . $tdb->_getFilter($table) . ')');

        $now = date('Y-m-d H:i:s');
        $date = static fn ($v) => ($v && strpos((string) $v, '0000') !== 0) ? (string) $v : '';
        $rows = $folders = $titles = $counts = $types = $authors = [];
        while ($rs && ($r = sql_fetch_assoc($rs))) {
            $status = '';
            if ($hasStatus) {
                $from = $date($r['publish_from']);
                $to = $date($r['publish_to']);
                $status = !(int) $r['visible'] ? 'hidden' : ($from !== '' && $from > $now ? 'scheduled' : ($to !== '' && $to < $now ? 'expired' : 'visible'));
            }
            $isFolder = (string) $r['objectType'] === '';
            $rows[(int) $r['id']] = ['path' => (string) $r['path'], 'updated' => $date($r['updated_at']), 'author' => $isFolder ? 0 : (int) $r['author'], 'status' => $status];
            if ($isFolder) {
                $folders[(string) $r['path']] = (int) $r['id'];
                $titles[(int) $r['id']] = (string) $r['title'];
                $types['folder'] = true;
            } else {
                $types[(string) $r['objectType']] = true;
                if ((int) $r['author'] > 0) {
                    $authors[(int) $r['author']] = true;
                }
            }
        }
        $counts = [0 => 0];
        foreach ($rows as $row) {
            if (isset($folders[$row['path']])) {
                continue;
            }
            ++$counts[0];
            for ($path = $row['path']; ($cut = strrpos($path, '/')) > 0;) {
                $path = substr($path, 0, $cut);
                if (isset($folders[$path])) {
                    $counts[$folders[$path]] = ($counts[$folders[$path]] ?? 0) + 1;
                }
            }
        }

        $owners = [];
        if ($authors) {
            $rs = sql_query('SELECT idst, userid, firstname, lastname FROM %adm_user WHERE idst IN (' . implode(',', array_map('intval', array_keys($authors))) . ')');
            while ($rs && ($u = sql_fetch_assoc($rs))) {
                $name = trim($u['firstname'] . ' ' . $u['lastname']);
                $owners[(int) $u['idst']] = $name !== '' ? $name : ltrim((string) $u['userid'], '/');
            }
            asort($owners, SORT_NATURAL | SORT_FLAG_CASE);
        }

        return ['rows' => $rows, 'folders' => $folders, 'titles' => $titles, 'counts' => $counts, 'types' => array_keys($types), 'owners' => $owners, 'hasStatus' => $hasStatus];
    }

    /** "Sample Folder › Unit 2": the folders between the selected folder and this row */
    protected function ogTrail(string $path, array $scope, int $idFolder): string
    {
        $names = [];
        for ($p = $path; ($cut = strrpos($p, '/')) > 0;) {
            $p = substr($p, 0, $cut);
            $id = $scope['folders'][$p] ?? null;
            if ($id === null || $id === $idFolder) {
                break;
            }
            $names[] = $scope['titles'][$id] ?? '';
        }

        return implode(' › ', array_reverse(array_filter($names)));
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
