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
            case 'ok': UIFeedback::info(Lang::t('_OPERATION_SUCCESSFUL', 'standard')); break;
            case 'err': UIFeedback::error(Lang::t('_OPERATION_FAILURE', 'standard')); break;
        }

        $model = new SettingAdm();
        $regroup = $model->getRegroupUnit();

        $active_tab = FormaLms\lib\Get::req('active_tab', DOTY_MIXED, 1);
        $this->render('show', [
            'model' => $model,
            'regroup' => $regroup,
            'active_tab' => $active_tab, ]
        );
    }
    public function sysvariablesTask()
    {
        switch (FormaLms\lib\Get::req('result', DOTY_ALPHANUM, '')) {
            case 'ok': UIFeedback::info(Lang::t('_OPERATION_SUCCESSFUL', 'standard')); break;
            case 'err': UIFeedback::error(Lang::t('_OPERATION_FAILURE', 'standard')); break;
        }

        $model = new SettingAdm();
        $regroup = $model->getSystemVariablesGroup();

        $active_tab = FormaLms\lib\Get::req('active_tab', DOTY_MIXED, 1);
        $this->render('systemvariables', [
            'model' => $model,
            'regroup' => $regroup,
            'active_tab' => $active_tab, ]
        );
    }
    public function savesysvariables(){
        $response = [
            'success' => false,
            'message' => 'Sorry an error occured',
        ];
        $id = isset($this->queryString['id']) ? $this->queryString['id'] : '';
        $parent_id = isset($this->queryString['parent_id']) ? $this->queryString['parent_id'] : '0';
        $code = isset($this->queryString['code']) ? $this->queryString['code'] : '';
        $description = isset($this->queryString['description']) ? $this->queryString['description'] : '';

        $requestData= [
            'id' => $id,
            'parent_id' => $parent_id,
            'code' => $code,
            'description' => $description,
        ];
        $response = $this->model->saveSysVariables($requestData);
        echo json_encode($response);
    }
    public function deletesysvariable(){
        $response = [
            'success' => false,
            'message' => 'Sorry an error occured',
        ];
        $id = isset($this->queryString['id']) ? $this->queryString['id'] : '';
        $res = $this->model->deleteSysVariables($id);
        if($res){
            $response = [
                'success' => true,
                'message' => 'Record deleted successfully',
            ];
        }
        else{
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

    public function bulkimport(){
        $templateArr = [
            ['name' => 'User Creation Template','filepath' => FormaLms\lib\Get::rel_path('files_lms') . "/templates/users_import.csv"],
            ['name' => 'Course Creation Template','filepath' => FormaLms\lib\Get::rel_path('files_lms') . "/templates/CourseImport.csv"],
            ['name' => 'Course Enrollment Template','filepath' => FormaLms\lib\Get::rel_path('files_lms') . "/templates/CourseUserImport.csv"],
            ['name' => 'Bulk Question Upload Template (With Feedback Option)','filepath' => FormaLms\lib\Get::rel_path('files_lms') . "/templates/bulk_question_gift_maker_feedback.xlsx"],
            ['name' => 'Bulk Question Upload Template (Without Feedback Option)','filepath' => FormaLms\lib\Get::rel_path('files_lms') . "/templates/bulk_question_gift_maker_no_feedback.xlsx"],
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
            case 'ok': UIFeedback::info(Lang::t('_OPERATION_SUCCESSFUL', 'standard')); break;
            case 'err': UIFeedback::error(Lang::t('_OPERATION_FAILURE', 'standard')); break;
            default:
        }

        $this->render('banners', [
                'banners' => $banners,
            ]
        );
    }


    public function manage_banner(){
        $bannerId = FormaLms\lib\Get::req('bannerid', DOTY_INT);
        $msg_code = FormaLms\lib\Get::req('msg_code', DOTY_STRING, '');
        $message = '';
        if(!empty($msg_code)){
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
            if(!empty($message)){
                UIFeedback::info($message);
            }
        }
        $banner = [];
        $action = 'create';
        if(!empty($bannerId)){
            $banner = $this->model->getBannerById($bannerId);
            $action = 'edit';
        }

        $this->render('bannerform', [
                'banner' => $banner,
                'action' => $action
            ]
        );
    }

    public function savebanner(){
        $bannerid = $this->requestObj['bannerid'] ?? '';
        $title = $this->requestObj['title'] ?? '';
        $link = $this->requestObj['link'] ?? '';
        $status = $this->requestObj['status'] ?? 'active';
        $bannerFilename = '';

        $bannerRedirect= !empty($bannerid) ? "&bannerid=$bannerid" : '';

        if(empty($title)){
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
                $bannerFilename = $this->uploadbanner($_FILES['image_path'],$bannerid);
            }
        } else {
            $oldBannerData = $this->model->getBannerById($bannerid);
            $oldBannerFile = $oldBannerData['image_path'] ?? '';
            $path = _files_ .  '/common/banners/';

            // Banner ID is not empty, so the banner image is not required
            if (!empty($_FILES['image_path']['tmp_name'])) {
                $banner_resp = $this->isValidBanner($_FILES['image_path']);
                if ($banner_resp !== 'SUCCESS') {
                    Util::jump_to("index.php?r=adm/setting/manage_banner$bannerRedirect&msg_code=$banner_resp");
                    exit;
                } else {
                    $bannerFilename = $this->uploadbanner($_FILES['image_path']);
                    if(!empty($bannerFilename) && !empty($oldBannerFile)){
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

    public function uploadbanner($file,$bannerId=null) {
        require_once _base_ . '/lib/lib.upload.php';

        $bannerRedirect= $bannerId !==null ? "&bannerid=$bannerId" : '';

        if (!isset($file) || $file['tmp_name'] == '') {
            $msg_code = 'ERR_NO_FILE';
            Util::jump_to("index.php?r=adm/setting/manage_banner$bannerRedirect&msg_code=$msg_code");
            exit;
        }

        sl_open_fileoperations();
        $path = '/common/banners/';
        if (!is_dir(_files_ . $path)) {
            mkdir(_files_ . $path, 0777, true);
        }
        $path = $path . (substr($path, -1) != '/' && substr($path, -1) != '\\' ? '/' : '');

        $bannerFile = $file['name'];
        $extension = strtolower(pathinfo($bannerFile, PATHINFO_EXTENSION));
        $filename = "footerbanner_" . time() . '.' . $extension;
        $scrFile = $file['tmp_name'];
        $dstFile = "$path$filename";

        if (!sl_upload($scrFile, $dstFile)) {
            $msg_code = 'ERR_UPLOAD_FAILED';
            Util::jump_to("index.php?r=adm/setting/manage_banner$bannerRedirect&msg_code=$msg_code");
            exit;
        }
        sl_close_fileoperations();

        return $filename;
    }

    public function isValidBanner($file) {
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

    public function getBanner() {
        $bannerId = FormaLms\lib\Get::req('bannerid', DOTY_INT);
        $banner = $this->model->getBannerById($bannerId);

        echo $this->json->encode($banner);
        exit;
    }

    public function delete_banner() {
        $bannerId = FormaLms\lib\Get::req('bannerid', DOTY_INT);

        if ($this->model->deleteBanner($bannerId)) {
            Util::jump_to("index.php?r=adm/setting/banners&result=ok");
        } else {
            Util::jump_to("index.php?r=adm/setting/banners&result=err");
        }
    }

    public function resetAppearance()
    {
        $query = "UPDATE core_setting SET param_value='' where pack IN('appearace_settings','logo_and_favicon','background_sett') AND param_name !='Reset_Appearance'";

        sql_query($query);

        $this->clearTwigCache();
    }

}
