<?php

/*
 * FORMA - The E-Learning Suite
 *
 * Copyright (c) 2013-2023 (Forma)
 * https://www.formalms.org
 * License https://www.gnu.org/licenses/old-licenses/gpl-2.0.txt
 *
 * from docebo 4.0.5 CE 2008-2012 (c) docebo
 * License https://www.gnu.org/licenses/old-licenses/gpl-2.0.txt
 */

defined('IN_FORMA') or exit('Direct access is forbidden.');

class SettingAdmController extends AdmController
{
    protected $model;
    protected $queryString;
    protected $requestObj;
    public Services_JSON $json;

    public function init()
    {
        parent::init();

        $this->model = new SettingAdm();

        $this->requestObj = $this->request->request->all();

        $this->queryString = $this->request->query->all();

        $this->json = new Services_JSON();

    }

    public function showTask()
    {
        switch (FormaLms\lib\Get::req('result', DOTY_ALPHANUM, '')) {
            case 'ok':
                UIFeedback::info(Lang::t('_OPERATION_SUCCESSFUL', 'standard'));
                break;
            case 'err':
                UIFeedback::error(Lang::t('_OPERATION_FAILURE', 'standard'));
                break;
        }

        $model = new SettingAdm();
        $regroup = $model->getRegroupUnit();

        $active_tab = FormaLms\lib\Get::req('active_tab', DOTY_MIXED, 1);
        $this->render('show', [
                'model' => $model,
                'regroup' => $regroup,
                'active_tab' => $active_tab,]
        );
    }

    public function sysvariablesTask()
    {
        switch (FormaLms\lib\Get::req('result', DOTY_ALPHANUM, '')) {
            case 'ok':
                UIFeedback::info(Lang::t('_OPERATION_SUCCESSFUL', 'standard'));
                break;
            case 'err':
                UIFeedback::error(Lang::t('_OPERATION_FAILURE', 'standard'));
                break;
        }

        $model = new SettingAdm();
        $regroup = $model->getSystemVariablesGroup();

        $active_tab = FormaLms\lib\Get::req('active_tab', DOTY_MIXED, 1);
        $this->render('systemvariables', [
                'model' => $model,
                'regroup' => $regroup,
                'active_tab' => $active_tab,]
        );
    }

    public function savesysvariables()
    {
        $response = [
            'success' => false,
            'message' => 'Sorry an error occured',
        ];
        $id = isset($this->queryString['id']) ? $this->queryString['id'] : '';
        $parent_id = isset($this->queryString['parent_id']) ? $this->queryString['parent_id'] : '0';
        $code = isset($this->queryString['code']) ? $this->queryString['code'] : '';
        $description = isset($this->queryString['description']) ? $this->queryString['description'] : '';

        $requestData = [
            'id' => $id,
            'parent_id' => $parent_id,
            'code' => $code,
            'description' => $description,
        ];
        $response = $this->model->saveSysVariables($requestData);
        echo json_encode($response);
    }

    public function deletesysvariable()
    {
        $response = [
            'success' => false,
            'message' => 'Sorry an error occured',
        ];
        $id = isset($this->queryString['id']) ? $this->queryString['id'] : '';
        $res = $this->model->deleteSysVariables($id);
        if ($res) {
            $response = [
                'success' => true,
                'message' => 'Record deleted successfully',
            ];
        } else {
            $response = ['message' => 'Unable to delete the selected record Try again!'];
        }

        echo json_encode($response);
    }

    public function saveTask()
    {
        $model = new SettingAdm();

        $active_tab = importVar('active_tab', false, 1);
        $plugin = FormaLms\lib\Get::req('plugin');

        if (isset($_POST['undo'])) {
            if ($plugin) {
                Util::jump_to('index.php?r=adm/pluginmanager/showSettings&plugin=' . $plugin);
            } else {
                Util::jump_to('index.php?r=adm/setting/show&active_tab=' . $active_tab);
            }
        } elseif ($model->saveElement($active_tab)) {
            // User updated system settings
            Events::trigger('core.logger.activitylog', [
                'action' => 'User updated system settings',
                'details' => "User updated system settings: <br>",
                'page_url' => isset($_SERVER['HTTP_REFERER']) ? $_SERVER['HTTP_REFERER'] : '',
                'debuginfo' => debug_backtrace(DEBUG_BACKTRACE_PROVIDE_OBJECT, 3)
            ]);

            if ($plugin) {
                Util::jump_to('index.php?r=adm/pluginmanager/showSettings&plugin=' . $plugin . '&result=ok');
            } else {
                Util::jump_to('index.php?r=adm/setting/show&active_tab=' . $active_tab . '&result=ok');
            }
        } else {
            if ($plugin) {
                Util::jump_to('index.php?r=adm/pluginmanager/showSettings&plugin=' . $plugin . '&result=err');
            } else {
                Util::jump_to('index.php?r=adm/setting/show&active_tab=' . $active_tab . '&result=err');
            }
        }
    }

    public function clearTwigCache()
    {
        $twigCacheDir = FormaLms\appCore\Template\TwigManager::getCacheDir();

        $this->rrmdir($twigCacheDir);

        Util::jump_to('index.php?r=adm/setting/show&result=ok');
    }

    public function rrmdir($dir)
    {
        return recursiveRmdir($dir);
    }

    public function bulkimport()
    {
        $templateArr = [
            ['name' => 'User Creation Template', 'filepath' => FormaLms\lib\Get::rel_path('files_lms') . "/templates/users_import.csv"],
            ['name' => 'Course Creation Template', 'filepath' => FormaLms\lib\Get::rel_path('files_lms') . "/templates/CourseImport.csv"],
            ['name' => 'Course Enrollment Template', 'filepath' => FormaLms\lib\Get::rel_path('files_lms') . "/templates/CourseUserImport.csv"],
            ['name' => 'Test Question Upload Template (CSV)', 'filepath' => FormaLms\lib\Get::rel_path('files_lms') . "/templates/test_question_template.csv"],
            ['name' => 'Bulk Question Upload Template (With Feedback Option)', 'filepath' => FormaLms\lib\Get::rel_path('files_lms') . "/templates/bulk_question_gift_maker_feedback.xlsx"],
            ['name' => 'Bulk Question Upload Template (Without Feedback Option)', 'filepath' => FormaLms\lib\Get::rel_path('files_lms') . "/templates/bulk_question_gift_maker_no_feedback.xlsx"],
        ];

        $this->render('bulkimport', [
                'import_templates' => $templateArr,
            ]
        );
    }

    public function banners()
    {
        $banners = $this->model->getBanners();
        switch ($res = FormaLms\lib\Get::req('result', DOTY_STRING, '')) {
            case 'ok':
                UIFeedback::info(Lang::t('_OPERATION_SUCCESSFUL', 'standard'));
                break;
            case 'err':
                UIFeedback::error(Lang::t('_OPERATION_FAILURE', 'standard'));
                break;
            default:
        }

        $this->render('banners', [
                'banners' => $banners,
            ]
        );
    }


    public function manage_banner()
    {
        $bannerId = FormaLms\lib\Get::req('bannerid', DOTY_INT);
        $msg_code = FormaLms\lib\Get::req('msg_code', DOTY_STRING, '');
        $message = '';
        if (!empty($msg_code)) {
            switch ($msg_code) {
                case 'ERR_INVALID_TYPE':
                    $message = 'Invalid file type.';
                    break;
                case 'ERR_FILE_TOO_LARGE':
                    $message = 'File size exceeds the limit (2mb).';
                    break;
                case 'ERR_DIMENSIONS_TOO_LARGE':
                    $message = 'Image dimensions are too large (expected dimensions: 1260px by 162px).';
                    break;
                case 'ERR_NO_FILE':
                    $message = 'No file was uploaded. Please select a banner to upload.';
                    break;
                case 'ERR_UPLOAD_FAILED':
                    $message = 'Failed to upload the banner. Please try again.';
                    break;
                case 'ERR_TITLE_REQUIRED':
                    $message = 'Banner Title cannot be empty.';
                    break;
                case 'ERR_INVALID_LINK':
                    $message = 'Please provide a valid link url.';
                    break;
                case 'ERR_BANNER_REQUIRED':
                    $message = 'Banner image is required.';
                    break;
            }
            if (!empty($message)) {
                UIFeedback::info($message);
            }
        }
        $banner = [];
        $action = 'create';
        if (!empty($bannerId)) {
            $banner = $this->model->getBannerById($bannerId);
            $action = 'edit';
        }

        $this->render('bannerform', [
                'banner' => $banner,
                'action' => $action
            ]
        );
    }

    public function savebanner()
    {
        $bannerid = $this->requestObj['bannerid'] ?? '';
        $title = $this->requestObj['title'] ?? '';
        $link = $this->requestObj['link'] ?? '';
        $status = $this->requestObj['status'] ?? 'active';
        $bannerFilename = '';

        $bannerRedirect = !empty($bannerid) ? "&bannerid=$bannerid" : '';

        if (empty($title)) {
            Util::jump_to("index.php?r=adm/setting/manage_banner$bannerRedirect&msg_code=ERR_TITLE_REQUIRED");
            exit;
        }

        if (!empty($link) && filter_var($link, FILTER_VALIDATE_URL) === false) {
            Util::jump_to("index.php?r=adm/setting/manage_banner$bannerRedirect&msg_code=ERR_INVALID_LINK");
            exit;
        }

        if (empty($bannerid)) {
            // Banner ID is empty, so the banner image is required
            if (empty($_FILES['image_path']['tmp_name'])) {
                Util::jump_to("index.php?r=adm/setting/manage_banner&msg_code=ERR_BANNER_REQUIRED");
                exit;
            }
            $banner_resp = $this->isValidBanner($_FILES['image_path']);
            if ($banner_resp !== 'SUCCESS') {
                Util::jump_to("index.php?r=adm/setting/manage_banner&msg_code=$banner_resp");
                exit;
            } else {
                $bannerFilename = $this->uploadbanner($_FILES['image_path'], $bannerid);
            }
        } else {
            $oldBannerData = $this->model->getBannerById($bannerid);
            $oldBannerFile = $oldBannerData['image_path'] ?? '';
            $path = (fsMethod()) ? \FormaLms\lib\Get::cfg("fsfilepath") . '/common/banners/' :_files_ . '/common/banners/';

            // Banner ID is not empty, so the banner image is not required
            if (!empty($_FILES['image_path']['tmp_name'])) {
                $banner_resp = $this->isValidBanner($_FILES['image_path']);
                if ($banner_resp !== 'SUCCESS') {
                    Util::jump_to("index.php?r=adm/setting/manage_banner$bannerRedirect&msg_code=$banner_resp");
                    exit;
                } else {
                    $bannerFilename = $this->uploadbanner($_FILES['image_path']);
                    if (!empty($bannerFilename) && !empty($oldBannerFile)) {
                        if (is_file("$path$oldBannerFile")) {
                            unlink("$path$oldBannerFile");
                        }
                    }
                }
            }
        }

        if ($this->model->saveBanner($bannerid, $title, $bannerFilename, $link, $status)) {
            Util::jump_to("index.php?r=adm/setting/banners&result=ok");
        } else {
            Util::jump_to("index.php?r=adm/setting/banners&result=err");
        }
    }

    public function uploadbanner($file, $bannerId = null)
    {
        require_once _base_ . '/lib/lib.upload.php';

        $bannerRedirect = $bannerId !== null ? "&bannerid=$bannerId" : '';

        if (!isset($file) || $file['tmp_name'] == '') {
            $msg_code = 'ERR_NO_FILE';
            Util::jump_to("index.php?r=adm/setting/manage_banner$bannerRedirect&msg_code=$msg_code");
            exit;
        }

        sl_open_fileoperations();
        $path = '/common/banners/';
        if(!fsMethod()){
            if (!is_dir(_files_ . $path)) {
                mkdir(_files_ . $path, 0777, true);
            }
        }
        $path = $path . (substr($path, -1) != '/' && substr($path, -1) != '\\' ? '/' : '');

        $bannerFile = $file['name'];
        $extension = strtolower(pathinfo($bannerFile, PATHINFO_EXTENSION));
        $filename = "footerbanner_" . time() . '.' . $extension;
        $scrFile = $file['tmp_name'];
        $dstFile = "$path$filename";
        if(fsMethod()){
            $uploadResult = api_sl_upload($scrFile, $dstFile);
            if(!$uploadResult['success']){
                $msg_code = $uploadResult['message'];
                Util::jump_to("index.php?r=adm/setting/manage_banner$bannerRedirect&msg_code=$msg_code");
                exit;
            }
        }else{
            if (!sl_upload($scrFile, $dstFile)) {
                $msg_code = 'ERR_UPLOAD_FAILED';
                Util::jump_to("index.php?r=adm/setting/manage_banner$bannerRedirect&msg_code=$msg_code");
                exit;
            }
            sl_close_fileoperations();
        }

        return $filename;
    }

    public function isValidBanner($file)
    {
        $allowed_extensions = ['jpg', 'jpeg', 'png'];
        $bannerFile = $file['name'];
        $tmp_name = $file['tmp_name'];
        $extension = strtolower(pathinfo($bannerFile, PATHINFO_EXTENSION));

        if (!in_array($extension, $allowed_extensions)) {
            return 'ERR_INVALID_TYPE';
        }

        $maxFileSize = 2 * 1024 * 1024; // 2MB
        if ($file['size'] > $maxFileSize) {
            return 'ERR_FILE_TOO_LARGE';
        }

        list($width, $height) = getimagesize($tmp_name);
        if ($width > 1260 || $height > 162) {
            return 'ERR_DIMENSIONS_TOO_LARGE';
        }

        return 'SUCCESS';
    }

    public function getBanner()
    {
        $bannerId = FormaLms\lib\Get::req('bannerid', DOTY_INT);
        $banner = $this->model->getBannerById($bannerId);

        echo $this->json->encode($banner);
        exit;
    }

    public function delete_banner()
    {
        $bannerId = FormaLms\lib\Get::req('bannerid', DOTY_INT);

        if ($this->model->deleteBanner($bannerId)) {
            Util::jump_to("index.php?r=adm/setting/banners&result=ok");
        } else {
            Util::jump_to("index.php?r=adm/setting/banners&result=err");
        }
    }

    public function resetAppearance()
    {
        $tenantConditions = getTenantSettingsQuery('core_setting');
        $query = "UPDATE core_setting SET param_value='' where pack IN('appearace_settings','logo_and_favicon','background_sett') AND param_name !='Reset_Appearance' $tenantConditions";

        sql_query($query);

        $this->clearTwigCache();
    }

    public function restore_user_courses()
    {
        require_once \FormaLms\lib\Forma::inc(_lms_ . '/lib/lib.course.php');
        $acl_man = \FormaLms\lib\Forma::getAclManager();
        $courses = [];
        $uniqueUsers = [];
        $totalAssignments = 0;

        $queries = [
            "SELECT t.idUser, o.idCourse, 3 as courselevel FROM learning_commontrack t JOIN learning_organization o ON t.idReference = o.idOrg WHERE t.idUser IN (SELECT idst FROM core_user) AND NOT EXISTS (SELECT 1 FROM learning_courseuser cu WHERE cu.idUser = t.idUser AND cu.idCourse = o.idCourse)",
            "SELECT t.idUser, o.idCourse, 3 as courselevel FROM learning_scorm_items_track t JOIN learning_organization o ON t.idReference = o.idOrg WHERE t.idUser IN (SELECT idst FROM core_user) AND NOT EXISTS (SELECT 1 FROM learning_courseuser cu WHERE cu.idUser = t.idUser AND cu.idCourse = o.idCourse)"
        ];
        foreach ($queries as $query) {
            $res = sql_query($query);

            if ($res && sql_num_rows($res) > 0) {
                while ($row = sql_fetch_assoc($res)) {
                    $userId = $row['idUser'];
                    $courseId = $row['idCourse'];
                    $courseLevel = $row['courselevel'];

                    if (!isset($courses[$courseId])) {
                        $courses[$courseId] = [];
                    }

                    if (!isset($courses[$courseId][$userId])) {
                        $courses[$courseId][$userId] = $courseLevel;
                        $uniqueUsers[$userId] = true;
                    }
                }
            }
        }
        if (!empty($courses)) {
            foreach ($courses as $id_course => $user_selected) {
                $course_man = new Man_Course();

                $course_info = $course_man->getCourseInfo($id_course);

                if ($course_info['course_type'] !== 'classroom' && $course_info['course_edition'] == 0) {
                    $model = new SubscriptionAlms($id_course);

                    $course_info = $model->getCourseInfoForSubscription();

                    $can_subscribe = true;
                    $max_num_subscribe = $course_info['max_num_subscribe'];
                    $subscribe_method = $course_info['subscribe_method'];

                    if ($can_subscribe) {
                        $formaCourse = new FormaCourse($id_course);

                        $level_idst = $formaCourse->getCourseLevel($id_course);
                        if (count($level_idst) == 0 || $level_idst[1] == '') {
                            $level_idst = FormaCourse::createCourseLevel($id_course);
                        }

                        $waiting = 0;
                        $user_subscribed = [];
                        $user_waiting = [];
                        $limited_subscribe = false;
                        $max_subscribe = 0;
                        $direct_subscribe = true;


                        foreach ($user_selected as $id_user => $lv_sel) {
                            if ($lv_sel != 0) {
                                $model->_addToCourseGroup($level_idst[$lv_sel], $id_user);

                                if ($model->subscribeUser($id_user, $lv_sel, $waiting)) {
                                    $totalAssignments++;
                                } else {
                                    $acl_man->removeFromGroup($level_idst[$lv_sel], $id_user);
                                }
                            }
                        }
                    }
                }
            }
        }

//        logDebugData([
//            'total_users' => count($uniqueUsers),
//            'total_assignments' => $totalAssignments
//        ],'Result',false,'admin');
    }

    public function restore_user_group_role(){
        $acl_man = \FormaLms\lib\Forma::getAclManager();
        $idst_user = FormaLms\lib\Get::req('idst', DOTY_INT);
        $arrUserGroups = $acl_man->getGroupsContainer($idst_user);
        $allUserRoles = $acl_man->getRolesContainer($idst_user);

        $usersToUpdate = [];
        if(!empty($arrUserGroups)){
            $query = "select idst from core_user WHERE idst NOT IN (SELECT idstMember FROM core_group_members WHERE idst IN(".implode(',', $arrUserGroups)."))";
            $res = sql_query($query);

            if ($res && sql_num_rows($res) > 0) {
                while ($row = sql_fetch_assoc($res)) {
                    $usersToUpdate[] = $row['idst'];
                }
            }
        }

        if(!empty($usersToUpdate) && !empty($arrUserGroups)){
            $acl_man->addToGroups($arrUserGroups,$usersToUpdate);
        }


//        logDebugData(
//            [
//                'Total Groups '=>count($arrUserGroups),
//                'Total User updated'=>count($usersToUpdate)
//            ],'Groups updated',false,'admin');

    }

}
