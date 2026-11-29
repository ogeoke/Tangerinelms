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

defined('IN_TANGERINE365') or exit('Direct access is forbidden');

class LabelAlmsController extends AlmsController
{
    protected $json;
    protected $acl_man;
    protected $model;
    protected $permissions;
    public $data;

    public function init()
    {
        parent::init();
        require_once _base_ . '/lib/lib.json.php';
        $this->json = new Services_JSON();
        $this->acl_man = \Tangerine365\lib\Tangerine365::getAclManager();
        $this->model = new LabelAlms();
        $this->permissions = [
            'view' => checkPerm('view', true, 'label', 'lms'),
            'add' => true, //checkPerm('mod', true, 'label', 'lms'),
            'mod' => true, //checkPerm('mod', true, 'label', 'lms'),
            'del' => true, //checkPerm('mod', true, 'label', 'lms')
        ];
    }

    protected function _getMessage($code)
    {
        $message = '';
        switch ($code) {
            case 'no permission': $message = ''; break;
        }

        return $message;
    }

    public function showTask()
    {
        if (isset($_GET['res']) && $_GET['res'] !== '') {
            UIFeedback::info(Lang::t(strtoupper($_GET['res']), 'label'));
        }

        if (isset($_GET['err']) && $_GET['err'] !== '') {
            UIFeedback::error(Lang::t(strtoupper($_GET['err']), 'label'));
        }

        $params = [
            'model' => $this->model,
            'permissions' => $this->permissions,
        ];

        $this->render('show', $params);
    }

    protected function _formatDescription($description, $length = 200)
    {
        $description = Util::purge($description); //strip html tags
        $description = html_entity_decode($description, ENT_QUOTES);
        if (strlen($description) > $length) {
            $description = substr($description, 0, $length - 3) . '...';
        }
        $description = htmlentities($description, ENT_QUOTES);

        return $description;
    }

    public function getLabelsTask()
    {
        $start_index = Tangerine365\lib\Get::req('startIndex', DOTY_INT, 0);
        $results = Tangerine365\lib\Get::req('results', DOTY_MIXED, Tangerine365\lib\Get::sett('visuItem', 25));
        $sort = Tangerine365\lib\Get::req('sort', DOTY_MIXED, 'title');
        $dir = Tangerine365\lib\Get::req('dir', DOTY_MIXED, 'asc');

        $labels = $this->model->getLabels($start_index, $results, $sort, $dir);
        $total_label = $this->model->getTotalLabelsCount();

        $list = [];

        $first = true;
        $count = count($labels);
        $counter = 0;

        foreach ($labels as $value) {
            $position = '';
            if ($first) {
                $position .= 'first';
                $first = false;
            }
            ++$counter;
            if ($counter == $count) {
                $position .= 'last';
            }

            $list[] = ['id_common_label' => $value[LABEL_ID_COMMON],
                            'title' => $value[LABEL_TITLE],
                            'description' => $this->_formatDescription($value[LABEL_DESCRIPTION], 100),
                            'position' => $position,
                            'sequence' => $value[LABEL_SEQUENCE],
                            'mod' => '<a href="index.php?r=alms/label/mod&amp;id_common_label=' . $value[LABEL_ID_COMMON] . '" title="' . Lang::t('_MOD', 'label') . '">' . Tangerine365\lib\Get::img('standard/edit.png', Lang::t('_MOD', 'label')) . '</a>',
                            'del' => 'ajax.adm_server.php?r=alms/label/dellabel&id_common_label=' . $value[LABEL_ID_COMMON], ];
        }

        $result = ['totalRecords' => $total_label,
                        'startIndex' => $start_index,
                        'sort' => $sort,
                        'dir' => $dir,
                        'rowsPerPage' => $results,
                        'results' => count($list),
                        'records' => $list, ];

        echo $this->json->encode($result);
    }

    public function move()
    {
        $id_common_label = Tangerine365\lib\Get::req('id_common_label', DOTY_INT, 0);
        $direction = Tangerine365\lib\Get::req('dir', DOTY_MIXED, 'down');
        if ($direction == 'up') {
            $re = $this->model->move_up($id_common_label);
        } else {
            $re = $this->model->move_down($id_common_label);
        }
        $res = ['success' => $re];
        if ($re) {
            $this->auditLabel('Label Order Change', 'Label moved ' . ($direction == 'up' ? 'up' : 'down'), 'label.reordered', $id_common_label, $this->getLabelName($this->model->getLabelInfo($id_common_label)));
        }
        echo $this->json->encode($res);
    }

    /** Send the user back to the form, before anything is saved or deleted, if the chosen image is not acceptable. */
    private function requireValidLabelImage(string $formUrl): void
    {
        $file = $_FILES['label_image'];
        if ($file['error'] == 0 && ($rejection = Validator::imageUploadRejection($file['tmp_name'], $file['name'])) !== null) {
            UIFeedback::error("Error: The file type is not allowed. Please upload a valid file. ($rejection)");
            Util::jump_to($formUrl);
        }
    }

    private function failLabelUpload(string $formUrl): void
    {
        sl_close_fileoperations();
        \Tangerine365\lib\Tangerine365::removeErrors(); // reported here, must not resurface on a later page
        UIFeedback::error(Lang::t('_ERROR_UPLOAD', 'standard'));
        Util::jump_to($formUrl);
    }

    public function add()
    {
        if (!$this->permissions['add']) {
            $this->render('invalid', [
                'message' => $this->_getMessage('no permission'),
                'back_url' => 'index.php?r=alms/label/show',
            ]);

            return;
        }

        if (isset($_POST['undo'])) {
            Util::jump_to('index.php?r=alms/label/show');
        }

        $all_languages = \Tangerine365\lib\Tangerine365::langManager()->getAllLangCode();

        $res = true;

        if (isset($_POST['insert'])) {
            $this->requireValidLabelImage('index.php?r=alms/label/add');

            $id_common_label = $this->model->getNewIdCommon();
            $file_name = '';

            require_once _base_ . '/lib/lib.upload.php';
            if ($_FILES['label_image']['error'] == 0) {
                $extension = end(explode('.', $_FILES['label_image']['name']));
                $file_name = 'label_image_' . $id_common_label . '.' . $extension;

                $path = '/appLms/label/';

                sl_open_fileoperations();

                if (sl_file_exists($path . $file_name)) {
                    sl_unlink($path . $file_name);
                }
                if (is_writable(_files_ . $path)) {
                    echo 'writable';
                } else {
                    echo 'not writable';
                }
                if (!sl_upload($_FILES['label_image']['tmp_name'], $path . $file_name)) {
                    $this->failLabelUpload('index.php?r=alms/label/add');
                }

                sl_close_fileoperations();
            }

            foreach ($all_languages as $lang_code) {
                $title = Tangerine365\lib\Get::req($lang_code . '_title', DOTY_MIXED, '');
                $description = Tangerine365\lib\Get::req($lang_code . '_description', DOTY_MIXED, '');

                $tmp_res = $this->model->insertLabel($id_common_label, $lang_code, $title, $description, $file_name);

                if (!$tmp_res) {
                    $res = false;
                }
            }

            $names = [];
            foreach ($all_languages as $lang_code) {
                $names[$lang_code] = [LABEL_TITLE => Tangerine365\lib\Get::req($lang_code . '_title', DOTY_MIXED, '')];
            }
            $this->auditLabel('Label Creation', 'Label created', 'label.created', $id_common_label, $this->getLabelName($names), $res);

            if ($res) {
                Util::jump_to('index.php?r=alms/label/show&res=_ok_insert');
            }
            Util::jump_to('index.php?r=alms/label/show&err=_err_insert');
        }

        $params = ['model' => $this->model,
                        'all_languages' => $all_languages, ];

        $this->render('add', $params);
    }

    public function mod()
    {
        if (!$this->permissions['mod']) {
            $this->render('invalid', [
                'message' => $this->_getMessage('no permission'),
                'back_url' => 'index.php?r=alms/label/show',
            ]);

            return;
        }

        $id_common_label = Tangerine365\lib\Get::req('id_common_label', DOTY_INT, 0);

        if (isset($_POST['undo'])) {
            Util::jump_to('index.php?r=alms/label/show');
        }

        $all_languages = \Tangerine365\lib\Tangerine365::langManager()->getAllLangCode();

        $res = true;

        if (isset($_POST['update'])) {
            require_once _base_ . '/lib/lib.upload.php';
            $path = '/appLms/label/';
            $form_url = 'index.php?r=alms/label/mod&id_common_label=' . (int) $id_common_label;

            $this->requireValidLabelImage($form_url);

            // a new image replaces the old one below, and only once it has been stored
            if (isset($_POST['del_label_image']) && $_FILES['label_image']['error'] != 0) {
                $file_name = $this->model->getLabelFile($id_common_label);

                if ($file_name !== '' && sl_file_exists($path . $file_name)) {
                    sl_open_fileoperations();
                    sl_unlink($path . $file_name);
                    sl_close_fileoperations();
                }

                $file_name = '';
            } else {
                $file_name = $this->model->getLabelFile($id_common_label);
            }

            if ($_FILES['label_image']['error'] == 0) {
                $extension = end(explode('.', $_FILES['label_image']['name']));
                $file_name = 'label_image_' . $id_common_label . '.' . $extension;

                sl_open_fileoperations();

                if (!sl_upload($_FILES['label_image']['tmp_name'], $path . $file_name)) {
                    $this->failLabelUpload($form_url);
                }

                $file_name_del = $this->model->getLabelFile($id_common_label);

                if ($file_name_del !== '' && $file_name_del !== $file_name && sl_file_exists($path . $file_name_del)) {
                    sl_unlink($path . $file_name_del);
                }

                sl_close_fileoperations();
            }

            $old_info = $this->model->getLabelInfo($id_common_label);
            $changes = [];
            foreach ($all_languages as $lang_code) {
                $title = Tangerine365\lib\Get::req($lang_code . '_title', DOTY_MIXED, '');
                $description = Tangerine365\lib\Get::req($lang_code . '_description', DOTY_MIXED, '');

                $changes += \Tangerine365\lib\Audit\AuditLog::diff(
                    [$lang_code . '_title' => $old_info[$lang_code][LABEL_TITLE] ?? '', $lang_code . '_description' => $old_info[$lang_code][LABEL_DESCRIPTION] ?? ''],
                    [$lang_code . '_title' => $title, $lang_code . '_description' => $description],
                    ['labels' => [$lang_code . '_title' => 'Title (' . $lang_code . ')', $lang_code . '_description' => 'Description (' . $lang_code . ')']]
                );

                $tmp_res = $this->model->updateLabel($id_common_label, $lang_code, $title, $description, $file_name);

                if (!$tmp_res) {
                    $res = false;
                }
            }

            $this->auditLabel('Label Edit', 'Label updated', 'label.updated', $id_common_label, $this->getLabelName($old_info), $res, $changes);

            if ($res) {
                Util::jump_to('index.php?r=alms/label/show&res=_ok_mod');
            }
            Util::jump_to('index.php?r=alms/label/show&err=_err_mod');
        }

        $label_info = $this->model->getLabelInfo($id_common_label);

        $params = ['model' => $this->model,
                        'all_languages' => $all_languages,
                        'label_info' => $label_info,
                        'id_common_label' => $id_common_label, ];

        $this->render('mod', $params);
    }

    /**
     * Label name: title in the current language, otherwise the first available one.
     */
    private function getLabelName($label_info)
    {
        $lang = Lang::get();
        if (!empty($label_info[$lang][LABEL_TITLE])) {
            return $label_info[$lang][LABEL_TITLE];
        }
        foreach ((array) $label_info as $info) {
            if (!empty($info[LABEL_TITLE])) {
                return $info[LABEL_TITLE];
            }
        }

        return '';
    }

    /**
     * Audit event for a label change.
     */
    private function auditLabel($action, $summary, $eventType, $id_common_label, $name, $ok = true, array $changes = [])
    {
        \Tangerine365\lib\Audit\AuditLog::record($action, [
            'summary' => $ok ? $summary : $summary . ' (operation failed)',
            'event_type' => $eventType,
            'category' => 'course',
            'result' => $ok ? \Tangerine365\lib\Audit\AuditLog::RESULT_SUCCESS : \Tangerine365\lib\Audit\AuditLog::RESULT_FAILED,
            'resource' => \Tangerine365\lib\Audit\AuditLog::resource('label', $id_common_label, $name),
            'changes' => $changes,
        ]);
    }

    protected function dellabel()
    {
        if (!$this->permissions['del']) {
            $output = ['success' => false, 'message' => $this->_getMessage('no permission')];
            echo $this->json->encode($output);

            return;
        }

        $id_common_label = Tangerine365\lib\Get::req('id_common_label', DOTY_INT, 0);

        $label_name = $this->getLabelName($this->model->getLabelInfo($id_common_label)); // read before it is deleted
        $res = ['success' => $this->model->delLabel($id_common_label)];
        $this->auditLabel('Label Deletion', 'Label deleted', 'label.deleted', $id_common_label, $label_name, (bool) $res['success']);

        $this->data = $this->json->encode($res);

        echo $this->data;
    }
}
