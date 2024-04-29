<?php

use FormaLms\lib\Helpers\HelperTool;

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

class LdapuserLmsController extends LmsController
{
    public $name = 'ldapuser';

    protected $model;
    protected $json;
    protected $jump_url;
    protected $session;

    public function init()
    {
        $this->model = new LdapuserLms();

        require_once _base_ . '/lib/lib.json.php';
        $this->json = new Services_JSON();

        $this->session = \FormaLms\lib\Session\SessionManager::getInstance()->getSession();

        $this->jump_url = 'index.php?r=' . $this->model->getHomeUrl();
    }

    /**
     * The main screen, show the policy text if it has not been acccepted yet,
     * otherwise show the mandatory fields to compile (if set) then jump to Lms.
     */
    public function setupTask()
    {
        $result_message = '';
        $res = FormaLms\lib\Get::req('res', DOTY_MIXED, '');
        $msg= urldecode($res);
        switch ($msg) {
            case 'err':
                UIFeedback::notice(Lang::t('_SOME_MANDATORY_EMPTY', 'register'), true);
                $result_message = Lang::t('_SOME_MANDATORY_EMPTY', 'register');
                break;
            default:
                $result_message = $msg;

        }
        $curUser = \FormaLms\lib\FormaUser::getCurrentUser();
        $userid = $curUser->getUserId();

        $userInfo = $this->model->getLdapUserInfo($userid);

        if ($this->model->firstTimeLdapUser()) {
            //echo "YES";

            // HelperTool::logDebugData("I am a first time ldap user",'First time ldap user',true);
            $this->render('show', [
                'result_message' => $result_message,
                'userid' => $userid,
                'userinfo' => $userInfo
            ]);
        } elseif ($_REQUEST['r'] == 'ldapuser/setup') {
            Util::jump_to($this->jump_url);
        }
    }

    /**
     * Set the new fields and policy acceptance, than jump to the proper page.
     */
    public function register()
    {
        $redirection = _homepage_;
        $userData = FormaLms\lib\Get::req('ldapuserdata', DOTY_MIXED, []);
        $userid = $userData['userid'];

        $userInfo = $this->model->getLdapUserInfo($userid);

        if(!empty($userInfo)){
            $response = [
                "success" => true,
                "message" =>
                    "Your record has been updated successfully",
            ];
        }else{
            $response = $this->model->register($userData);
        }

        if($response['success'] === false){
            $redirection='ldapuser/setup&res='.$response['message'];
        }else{
            $this->session->remove('first_time_ldap_user');
            $this->session->remove('public_area_idst');
            $this->session->remove('user');
            $user = new  \FormaLms\lib\FormaUser($userid);

            // HelperTool::logDebugData($user,'New user data');
            $user->loadUserSectionST();
            $user->saveInSession();
            \FormaLms\lib\FormaUser::loadUserFromSession();
            $this->session->save();

            if (self::_checkMandatoryFields()) {
                $this->session->set('request_mandatory_fields_compilation', 1);
                $redirection='lms/precompile/show';
            }
            else{
                $redirection=_homepage_;
            }
        }

        Util::jump_to('index.php?r='.$redirection);
    }

    private static function _checkMandatoryFields()
    {
        $pcm = new PrecompileLms();

        return $pcm->compileRequired();
    }

}
