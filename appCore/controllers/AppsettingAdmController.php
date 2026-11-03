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

class AppsettingAdmController extends AdmController
{
    public Services_JSON $json;
    public AppsettingAdm $model;
    protected $queryString;
    protected $requestObj;

    public function init()
    {
        $this->requireGodAdmin();
        $this->model = new AppsettingAdm();
        $this->json = new Services_JSON();
        $this->requestObj = $this->request->request->all();
        $this->queryString = $this->request->query->all();
    }

    public function showTask()
    {
        $banners = $this->model->getBanners();
        $appSettings = $this->model->getSettings();
        $active_tab = Tangerine365\lib\Get::req('active_tab', DOTY_STRING, 'appsettings');
        switch ($res = Tangerine365\lib\Get::req('result', DOTY_STRING, '')) {
            case 'ok': UIFeedback::info(Lang::t('_OPERATION_SUCCESSFUL', 'standard')); break;
            case 'err': UIFeedback::error(Lang::t('_OPERATION_FAILURE', 'standard')); break;
            default:
        }

        $this->render('show', [
                'banners' => $banners,
                'appSettings' => $appSettings,
                'active_tab' => $active_tab,
            ]
        );
    }


    public function savesettings(){
        $active_tab = Tangerine365\lib\Get::req('active_tab', DOTY_STRING, 'appsettings');

        $app_name = $this->requestObj['app_name'] ?? '';
        $app_description = $this->requestObj['app_description'] ?? '';
        $app_support_email = $this->requestObj['app_support_email'] ?? '';
        $enable_banner = $this->requestObj['enable_banner'] ?? '';
        $maintenance_mode = $this->requestObj['maintenance_mode'] ?? '';

        $settingsObj = [
            'app_name' => $app_name,
            'app_description' => $app_description,
            'app_support_email' => $app_support_email,
            'enable_banner' => $enable_banner,
            'maintenance_mode' => $maintenance_mode
        ];
        $oldSettings = $this->model->getSettings();
        if ($this->model->saveSettings($settingsObj)){
            $oldAudit = [];
            foreach ($settingsObj as $auditKey => $auditValue) {
                $oldAudit[$auditKey] = $oldSettings[$auditKey] ?? '';
            }
            $auditChanges = \Tangerine365\lib\Audit\AuditLog::diff($oldAudit, $settingsObj);
            if ($auditChanges) {
                \Tangerine365\lib\Audit\AuditLog::record('Application Setting Update', [
                    'summary' => 'Application settings updated',
                    'event_type' => 'settings.updated',
                    'category' => 'settings',
                    'resource' => \Tangerine365\lib\Audit\AuditLog::resource('settings', 'appsetting', 'Application settings', ['label' => 'Settings']),
                    'changes' => $auditChanges,
                ]);
            }
            Util::jump_to('index.php?r=adm/appsetting/show&active_tab=' . $active_tab . '&result=ok');
        }else {
            Util::jump_to('index.php?r=adm/appsetting/show&active_tab=' . $active_tab . '&result=err');
        }
    }

    public function banner(){
        $bannerId = Tangerine365\lib\Get::req('bannerid', DOTY_INT);
        $msg_code = Tangerine365\lib\Get::req('msg_code', DOTY_STRING, '');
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
                    $message = 'Image dimensions are too large (expected dimensions: 360px by 180px).';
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
                if (strpos($msg_code, 'ERR_') === 0) {
                    UIFeedback::error($message);
                } else {
                    UIFeedback::info($message);
                }
            }
        }
        $banner = [];
        $action = 'create';
        if(!empty($bannerId)){
            $banner = $this->model->getBannerById($bannerId);
            $action = 'edit';
        }

        $this->render('banner', [
                'banner' => $banner,
                'action' => $action
            ]
        );
    }

    public function savebanner(){
        $active_tab = Tangerine365\lib\Get::req('active_tab', DOTY_STRING, 'appsettings');

        $bannerid = $this->requestObj['bannerid'] ?? '';
        $title = $this->requestObj['title'] ?? '';
        $link = $this->requestObj['link'] ?? '';
        $status = $this->requestObj['status'] ?? 'active';
        $bannerFilename = '';

        $bannerRedirect= !empty($bannerid) ? "&bannerid=$bannerid" : '';

        if(empty($title)){
            Util::jump_to("index.php?r=adm/appsetting/banner$bannerRedirect&msg_code=ERR_TITLE_REQUIRED");
            exit;
        }

        if (!empty($link) && filter_var($link, FILTER_VALIDATE_URL) === false) {
            Util::jump_to("index.php?r=adm/appsetting/banner$bannerRedirect&msg_code=ERR_INVALID_LINK");
            exit;
        }

        if (empty($bannerid)) {
            // Banner ID is empty, so the banner image is required
            if (empty($_FILES['image_path']['tmp_name'])) {
                Util::jump_to("index.php?r=adm/appsetting/banner&msg_code=ERR_BANNER_REQUIRED");
                exit;
            }
            $banner_resp = $this->isValidBanner($_FILES['image_path']);
            if ($banner_resp !== 'SUCCESS') {
                Util::jump_to("index.php?r=adm/appsetting/banner&msg_code=$banner_resp");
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
                    Util::jump_to("index.php?r=adm/appsetting/banner$bannerRedirect&msg_code=$banner_resp");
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
            \Tangerine365\lib\Audit\AuditLog::record(empty($bannerid) ? 'Application Banner Creation' : 'Application Banner Edit', [
                'summary' => empty($bannerid) ? 'Application banner created' : 'Application banner updated',
                'event_type' => empty($bannerid) ? 'banner.created' : 'banner.updated',
                'category' => 'settings',
                'resource' => \Tangerine365\lib\Audit\AuditLog::resource('banner', empty($bannerid) ? null : $bannerid, $title, ['label' => 'Banner']),
                'context' => ['Link' => $link, 'Status' => $status, 'Image Replaced' => $bannerFilename !== '' ? 'yes' : 'no'],
            ]);
            Util::jump_to("index.php?r=adm/appsetting/show&active_tab=$active_tab&result=ok");
        } else {
            Util::jump_to("index.php?r=adm/appsetting/show&active_tab=$active_tab&result=err");
        }
    }

    public function uploadbanner($file,$bannerId=null) {
        require_once _base_ . '/lib/lib.upload.php';

        $bannerRedirect= $bannerId !==null ? "&bannerid=$bannerId" : '';

        if (!isset($file) || $file['tmp_name'] == '') {
            $msg_code = 'ERR_NO_FILE';
            Util::jump_to("index.php?r=adm/appsetting/banner$bannerRedirect&msg_code=$msg_code");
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
        $filename = "banner_" . time() . '.' . $extension;
        $scrFile = $file['tmp_name'];
        $dstFile = "$path$filename";
        $strategy = UploadStrategyFactory::getStrategy();
        $uploadBanner = $strategy->upload($scrFile, $dstFile);
        if(!$uploadBanner['success']){
            $msg_code = $uploadBannner['message'] ?? 'ERR_UPLOAD_FAILED';
            Util::jump_to("index.php?r=adm/appsetting/banner$bannerRedirect&msg_code=$msg_code");
            exit;
        }
        $filename = (fsMethod()) ? $uploadBanner['data']['file']['url'] : $filename;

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
        if ($width > 360 || $height > 180) {
            return 'ERR_DIMENSIONS_TOO_LARGE';
        }

        return 'SUCCESS';
    }

    public function getBanner() {
        $bannerId = Tangerine365\lib\Get::req('bannerid', DOTY_INT);
        $banner = $this->model->getBannerById($bannerId);

        echo $this->json->encode($banner);
        exit;
    }

    public function delete_banner() {
        $bannerId = Tangerine365\lib\Get::req('bannerid', DOTY_INT);

        $bannerData = $this->model->getBannerById($bannerId);
        if ($this->model->deleteBanner($bannerId)) {
            \Tangerine365\lib\Audit\AuditLog::record('Application Banner Deletion', [
                'summary' => 'Application banner deleted',
                'event_type' => 'banner.deleted',
                'category' => 'settings',
                'resource' => \Tangerine365\lib\Audit\AuditLog::resource('banner', $bannerId, is_array($bannerData) ? ($bannerData['title'] ?? null) : null, ['label' => 'Banner']),
            ]);
            Util::jump_to("index.php?r=adm/appsetting/show&active_tab=appbanners&result=ok");
        } else {
            Util::jump_to("index.php?r=adm/appsetting/show&active_tab=appbanners&result=err");
        }
    }

}
