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

class SystemAdmController extends AdmController
{
    protected InstallAdm $installModel;

    protected SystemAdm $systemModel;

    public function init()
    {
        $debug =  $this->request->query->has('debug') ? (int) $this->request->query->get('debug') : 0;
        $lang = substr($this->request->server->get('HTTP_ACCEPT_LANGUAGE'), 0, 2);

        $this->installModel = new InstallAdm($debug);
        $this->systemModel = new SystemAdm($lang);
    
    }

    public function install()
    {
        if (!\FormaLms\lib\FormaUser::getCurrentUser()->isLoggedIn() || !isSpecialUser()) {
            Util::jump_to('index.php?r=adm/system/error&code=403');
        }
        $params = $this->installModel->getData($this->request);

        $params['steps'] = $this->installModel->getSteps();
        $params['languages'] = ['english' => 'English']; //Lang::getFileSystemCoreLanguages('language');
        $params['languagesToInstall'] = Lang::getFileSystemCoreLanguages('language');
        $params['setLang'] = Lang::getSelLang();


        $this->render('install', $params);

    }

    public function set()
    {

        $result = json_encode(array('success' => $this->installModel->setValue($this->request)));
        echo $result;

        exit;
    }

    public function checkDbData()
    {

        echo $this->installModel->checkDbData($this->request);
        exit;
    }

    public function testMigrations()
    {

        $params = $this->request->request->all();

        echo $this->installModel->testMigrate($params, true);


        exit;

    }

    public function getErrorMessages()
    {

        $result = json_encode(array('messages' =>  $this->installModel->getErrorMessages($this->request)));
        echo $result;
        exit;

    }

    public function checkFtp()
    {

        echo $this->installModel->checkFtp($this->request);

        exit;

    }


    public function checkAdminData()
    {
        echo $this->installModel->checkAdminData($this->request);

        exit;
    }

    public function checkSmtpData()
    {
        echo $this->installModel->checkSmtpData($this->request);

        exit;
    }

    public function finalize()
    {
        echo $this->installModel->finalize($this->request);

        exit;
    }

    public function formSave()
    {
        echo $this->installModel->saveFields($this->request);

        exit;
    }

    public function generateLock()
    {
        echo $this->installModel->generateLock();

        exit;
    }


    public function checkSystemStatus()
    {

        $params['checks'] = $this->systemModel->getChecks();
        $params['descriptions'] = $this->systemModel->getDescriptions();
        $errorStatus = $this->request->get('errorStatus');
        
        if($errorStatus) {
            $params['errorChecks'] = $this->systemModel->decodeErrorStatus($errorStatus);
        }
        
        $this->render('checkstatus', $params);

    }

    public function downloadConfigFile()
    {
        $this->installModel->downlodConfigFile();

    }

    public function downloadLockFile()
    {
        $this->installModel->downloadLockFile();

    }


    public function show()
    {
        $this->renderError();
    }

    public function error()
    {
        $this->renderError();
    }

    private function renderError()
    {
        $code = (int)FormaLms\lib\Get::req('code', DOTY_INT, 403);

        http_response_code($code);

        $params = [
            'code' => $code,
            'message' => $this->getErrorMessage($code)
        ];

        $this->render('error', $params);

    }

    private function getErrorMessage($code)
    {
        switch ($code) {
            case 400:
                return 'Bad request. The server could not understand the request.';
            case 401:
                return 'Unauthorized. Please login to continue.';
            case 403:
                return 'Forbidden. You do not have permission to access this resource.';
            case 404:
                return 'Page not found.';
            case 405:
                return 'Method not allowed for this endpoint.';
            case 408:
                return 'Request timeout. Please try again.';
            case 409:
                return 'Conflict. The request could not be completed due to a conflict.';
            case 410:
                return 'This resource is no longer available.';
            case 422:
                return 'Unprocessable request. Some data provided is invalid.';
            case 429:
                return 'Too many requests. Please slow down.';
            case 500:
                return 'Internal server error. Please contact the administrator.';
            case 502:
                return 'Bad gateway. Invalid response from upstream server.';
            case 503:
                return 'Service unavailable. The server is temporarily overloaded.';
            case 504:
                return 'Gateway timeout. The upstream server took too long to respond.';
            default:
                return 'An unexpected error occurred.';
        }
    }

}