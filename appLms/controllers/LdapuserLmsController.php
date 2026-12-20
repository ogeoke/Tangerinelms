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

        $this->session = \Tangerine365\lib\Session\SessionManager::getInstance()->getSession();

        $this->jump_url = 'index.php?r=' . $this->model->getHomeUrl();
    }

    /**
     * The main screen, show the policy text if it has not been acccepted yet,
     * otherwise show the mandatory fields to compile (if set) then jump to Lms.
     */
    public function setupTask()
    {
        $result_message = '';
        $res = Tangerine365\lib\Get::req('res', DOTY_MIXED, '');
        $msg= urldecode($res);
        switch ($msg) {
            case 'err':
                UIFeedback::notice(Lang::t('_SOME_MANDATORY_EMPTY', 'register'), true);
                $result_message = Lang::t('_SOME_MANDATORY_EMPTY', 'register');
                break;
            default:
                $result_message = $msg;

        }
        $curUser = \Tangerine365\lib\Tangerine365User::getCurrentUser();
        $userid = $curUser->getUserId();

        $userInfo = $this->model->getLdapUserInfo($userid);

        if ($this->model->firstTimeLdapUser()) {
            //echo "YES";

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
        // Only a user who just passed LDAP bind may register, and only as themselves.
        if ($this->session->get('first_time_ldap_user') != 1) {
            Util::jump_to('index.php?r=' . $redirection);
        }
        $userData = Tangerine365\lib\Get::req('ldapuserdata', DOTY_MIXED, []);
        $userid = \Tangerine365\lib\Tangerine365User::getCurrentUser()->getUserId();
        $userData['userid'] = $userid;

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
            $user = new  \Tangerine365\lib\Tangerine365User($userid);

            $user->loadUserSectionST();
            $user->saveInSession();
            \Tangerine365\lib\Tangerine365User::loadUserFromSession();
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

    public function sendsupport(){
        refuseSupportFormOn1Gov();

        $result = [
            'success' => false,
            'message' => 'Sorry there was an error sending your message! please try again',
        ];

        $sender = NULL;
        $usermail = Tangerine365\lib\Get::req('email', DOTY_MIXED, null);
        $username = Tangerine365\lib\Get::req('userid', DOTY_MIXED, '');
        $firstname = Tangerine365\lib\Get::req('firstname', DOTY_MIXED, '');
        $lastname = Tangerine365\lib\Get::req('lastname', DOTY_MIXED, '');
        $content = nl2br(Tangerine365\lib\Get::req('msg', DOTY_MIXED, ''));

        $error = \Validator::supportRequestError(['Username' => $username, 'Message' => $content], (string) $usermail);
        if ($error !== null) {
            echo $this->json->encode(['success' => false, 'message' => $error]);
            exit;
        }

        $subject = "SUPPORT REQUEST";

        $headers = "From: \"$username\" <" . strip_tags($usermail) . ">\r\n";
        $headers .= "MIME-Version: 1.0\r\n";
        $headers .= "Content-Type: text/html;charset=utf-8 \r\n";

        $msg = "<h2 style='font-weight:bold;border-bottom:1px dotted #ccc;'>Support Request</h2>\r\n";
        $msg .= '<p><strong>' . Lang::t('_USER', 'standard') . ':</strong> ' . $username . "</p>\r\n";
        $msg .= '<p><strong>' . Lang::t('_EMAIL', 'menu') . ':</strong> ' . $usermail . "</p>\r\n";
        $msg .= '<p><strong>Firstname :</strong> ' . $firstname . "</p>\r\n";
        $msg .= '<p><strong>Lastname :</strong> ' . $lastname . "</p>\r\n";

        $msg .= '<p><strong>Message Content:</strong> ' . $content . "</p>\r\n";

        $mailer = Tangerine365\lib\Mailer\Tangerine365Mailer::getInstance();
        $sendto = 'info@zercomsystems.com';
        $mailer->addReplyTo(strip_tags($usermail));
        try{
            if ($mailer->SendMail([$sendto], $subject, $msg, $sender, [], [MAIL_HEADERS => $headers])) {
                $result = [
                    'success' => true,
                    'message' => 'Your message has been sent successfully! We will get back to you shortly',
                ];
            }
        }
        catch(\Exception $ex){
            $result = [
                'success' => false,
                'message' => 'There was an error sending your message: ('.$ex->getMessage().')',
            ];
        }

        $data = $this->json->encode($result);
        echo $data;
        exit();
    }


}
