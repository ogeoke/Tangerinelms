<?php

/*
 * FORMA - The E-Learning Suite
 *
 * Copyright (c) 2013-2022 (Forma)
 * https://www.formalms.org
 * License https://www.gnu.org/licenses/old-licenses/gpl-2.0.txt
 *
 * from docebo 4.0.5 CE 2008-2012 (c) docebo
 * License https://www.gnu.org/licenses/old-licenses/gpl-2.0.txt
 */

namespace FormaLms\plugins\Tiga\Features\Events;

/**
 * Class PluginEvent.
 */

class TigaEvent
{
    protected $toastrOptions;
    protected $cssPath;
    protected $jsPath;

    public function __construct(){
        $this->getToastrOptions();
        $cssPath = \FormaLms\lib\Get::rel_path('base') . '/plugins/Tiga/Features/appLms/admin/views/tiga/tigacss.css';
        $jsPath = \FormaLms\lib\Get::rel_path('base') . '/plugins/Tiga/Features/appLms/admin/views/tiga/tigascript.js';
        echo '<script>
            document.addEventListener("DOMContentLoaded", function() {
                var cssLink = document.createElement("link");
                cssLink.rel = "stylesheet";
                cssLink.href = "'.$cssPath.'";
                document.head.appendChild(cssLink);

                var jsScript = document.createElement("script");
                jsScript.src = "'.$jsPath.'";
                document.head.appendChild(jsScript);
            });
        </script>';
    }

    private function getToastrOptions($toastClass='',$position='toast-bottom-right',$closeButton=true){
        $position = !empty($position) ? $position : 'toast-bottom-right';
        $this->toastrOptions = 'toastr.options = {
            "closeButton": '.json_encode($closeButton).',
            "debug": false,
            "newestOnTop": false,
            "progressBar": false,
            "toastClass": "tiga_toastr ' . $toastClass . '",
            "positionClass": "'.$position.'",
            "preventDuplicates": false,
            "onclick": null,
            "showDuration": "2000",
            "hideDuration": "1000",
            "timeOut": 0,
            "extendedTimeOut": 0,
            "showEasing": "swing",
            "hideEasing": "linear",
            "showMethod": "fadeIn",
            "hideMethod": "fadeOut",
            "tapToDismiss": false
        };';

        return $this->toastrOptions;
    }
    public function run($methodName, $arguments = []) {
        // Check if the method exists
        if (method_exists($this, $methodName)) {
            // Call the method dynamically with optional arguments
            return call_user_func_array([$this, $methodName], $arguments);
        }
    }

    public function incompleteProfile() {
        $session = \FormaLms\lib\Session\SessionManager::getInstance()->getSession();
        $curUser = \FormaLms\lib\FormaUser::getCurrentUser();
        $userIdst = $curUser->getIdSt();

        if(!empty($userIdst) && self::isProfileIncomplete($userIdst)){
            if(!$session->has('tiga_incomplete_profile')){
                $session->set('tiga_incomplete_profile',true);
                unset($_COOKIE['tiga_incomplete_profile']);
                echo "<script>setCookie('tiga_incomplete_profile', '', -1);</script>";
            }

            if (isset($_COOKIE['tiga_incomplete_profile'])) {
                $tiga_cookieval = ($_COOKIE['tiga_incomplete_profile'] === 'true');
                $session->set('tiga_incomplete_profile',$tiga_cookieval);
            }

            if($session->get('tiga_incomplete_profile')===true){
                // $message =  "User with id: $userIdst profile is Incomplete :: ".$eventName;
                //display a toastr
                echo "<script>";
                echo $this->toastrOptions . '
                    toastr.options.onCloseClick= function() {setCookie("tiga_incomplete_profile","false",1);};
                    setTimeout(function() {
                    var toast = toastr.warning("We noticed that your profile information is incomplete. To enhance your experience on our platform and unlock personalized features, please take a moment to complete your profile details. Click the button below to get started. Thank you!<br /><br /><div style=\"text-align: center; margin-top: 10px;\"><a href=\"index.php?r=profile/show&ap=mod_profiledetail\" class=\"forma-button auth-page__btn\">Complete profile</a> </div>","<i class=\"fa fa-warning fa-lg\" style=\"color: var(--color-primary); margin-right: 8px;\"></i> Incomplete Profile Details");
                }, 3000);';
                echo "</script>";

            }

        }

    }
    private static function isProfileIncomplete($userIdst){
        $db = \FormaLms\db\DbConn::getInstance();

        // Check if the user record exists in the profile detail table
        $sqlUserExists = "SELECT COUNT(*) AS user_exists FROM core_user_profiledetail WHERE user_idst = '$userIdst'";
        $resultUserExists = $db->query($sqlUserExists);
        $userExists = ($resultUserExists && $db->fetch_assoc($resultUserExists)['user_exists'] > 0);

        $whereClause = '';
        $requiredFields = [];
        // Define the required profile elements
        if (empty($requiredFields)) {
            // Get all column names from core_user_profiledetail table
            $sqlGetColumns = "SELECT COLUMN_NAME FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_NAME = 'core_user_profiledetail'";
            $resultGetColumns = $db->query($sqlGetColumns);
            $requiredFields = array();
            while ($row = $db->fetch_assoc($resultGetColumns)) {
                $requiredFields[] = $row['COLUMN_NAME'];
            }
        }
        foreach ($requiredFields as $field) {
            $whereClause .= "OR $field IS NULL OR $field = '' ";
        }
        $whereClause = ltrim($whereClause, 'OR');

        $incompleteFieldsCount = count($requiredFields);

        // If the user doesn't exist or any required field is empty, treat it as incomplete profile
        if (!$userExists) {
            return true;
        } else {
            $sql = "SELECT COUNT(*) AS incomplete_fields_count FROM core_user_profiledetail WHERE user_idst ='$userIdst'";
            $sql .= " AND (".$whereClause.")";
            $result = $db->query($sql);
            if ($result && $db->num_rows($result) > 0) {
                $row = $db->fetch_assoc($result);
                $incompleteFieldsCount = $row['incomplete_fields_count'];
            }
        }

        return $incompleteFieldsCount > 0;
    }

    public function gamificationHandler($eventData){
        $pg = new \PluginManager('Tiga');
        if (!$pg::is_plugin_active("Tiga")) {
            return;
        }

        $controller = $pg::get_feature('alms', 'tiga');
        $controller->gamificationHandler($eventData);

    }

    public function tigaHandler(){
        $pg = new \PluginManager('Tiga');
        if (!$pg::is_plugin_active("Tiga")) {
            return;
        }

        $tigaCtrl = $pg::get_feature('alms', 'tiga');
        $itemData = $tigaCtrl->getItemToRender();
        if(!empty($itemData)){
            switch($itemData['item_type']){
                case 'quiz':
                    $quizForm = "<script>";
                    $quizForm .= $this->getToastrOptions('tiga-dialog') . '
                    var toast = toastr.warning("<input type=\"hidden\" name=\"authentic_quizreq\" id=\"authentic_quizreq\" value=\"'.\Util::getSignature().'\"><div class=\"tiga-question-container\">'.$itemData['title'].'</div><h4 class=\"text-center py-3\">'.$itemData['description'].'</h4><div class=\"text-center mt-2\"><button type=\"button\" id=\"startquizbtn\" class=\"forma-button forma-button-v1 w-100 mb-3\" onclick=\"startQuiz('.$itemData['id'].');\">Start Quiz</button><a href=\"javascript:void(0);\" class=\"tiga-quick-link mt-5\" onclick=\"closeTigaDialog();\">No. Thanks! Ask later</a></div>","<div class=\"tiga-title\">QUIZ</div>");';
                    $quizForm .= "</script>";

                    echo $quizForm;
                    break;
                case 'poll':
                    $pollForm = "<script>";
                    $pollForm .= $this->getToastrOptions('tiga-dialog') . '
                    var toast = toastr.warning("<div class=\"tiga-question-container\">'.$itemData['question'].'</div><div class=\"options-container mt-4\"><input type=\"hidden\" name=\"pollId\" id=\"pollId\" value=\"'.$itemData['id'].'\"><input type=\"hidden\" name=\"authentic_pollreq\" id=\"authentic_pollreq\" value=\"'.\Util::getSignature().'\">';
                    foreach($itemData['options'] as $indx => $optionRec){
                        $pollForm .='<div class=\"form-check\"><input class=\"form-check-input\" type=\"radio\" name=\"pollOption\" id=\"pollOption_'.$indx.'\" value=\"'.$optionRec['id'].'\"><label class=\"form-check-label options-label\" for=\"pollOption_'.$indx.'\">'.$optionRec['option_text'].'</label></div>';
                    }
                    $pollForm .='</div><div class=\"text-center mt-2\"><button type=\"button\" id=\"pollvotebtn\" class=\"forma-button  w-100\" onclick=\"submitPoll();\">Submit Vote</button></div>","<div class=\"tiga-title\">POLL</div>");';
                    $pollForm .= "</script>";

                    echo $pollForm;
                    break;
            }
        }
    }

    public function getCongratsMessage($userName,$badgeData) {
        $badgeType = $badgeData['type'];
        $threshold = $badgeData['threshold'];

        $message = "Congrats, ${userName}! You just<br>";

        switch ($badgeType) {
            case 'activity':
                $message .= "logged in $threshold times.";
                break;
            case 'learning':
                $message .= "completed $threshold " . ($threshold === 1 ? 'course' : 'courses'). ".";
                break;
            case 'certification':
                $message .= "achieved $threshold " . ($threshold === 1 ? 'certification' : 'certifications'). ".";
                break;
            case 'test':
                $message .= "passed $threshold " . ($threshold === 1 ? 'test' : 'tests'). ".";
                break;
            case 'communication':
                $message .= "made $threshold " . ($threshold === 1 ? 'discussion topic or comment' : 'discussion topics or comments'). ".";
                break;
            default:
                $message .= "achieved a new milestone.";
                break;
        }

        return $message;
    }
    public function badgeNotifier($eventData){
        $badgeId = $eventData['badgeId'];
        $userIdst = $eventData['userIdst'];
        $pg = new \PluginManager('Tiga');
        if (!$pg::is_plugin_active("Tiga")) {
            return;
        }

        $tigaCtrl = $pg::get_feature('alms', 'tiga');
        $badgeRec = $tigaCtrl->getBadge($badgeId,$userIdst);
        $badgeData = $badgeRec['badgeData'];
        $siteUrl = $badgeRec['siteUrl'];
        $user_firstname = $badgeRec['user_firstname'];
        if(!empty($badgeData)){
            $congratsMessage = $this->getCongratsMessage($user_firstname, $badgeData);
            $notifyHtml = "<script>";
            $notifyHtml .= $this->getToastrOptions('tiga-dialog') . '
            var toast = toastr.warning(\'<div class="pyro"><div class="before"></div><div class="after"></div></div><div class="d-flex flex-column justify-content-center align-items-center text-center py-3"><h4 class="mt-0 ">New badge unlocked!</h4><p class="mt-2 mb-5 ">'.$congratsMessage.'</p><image class="img-fluid trophy-img" id="trophy-img" src="'.$badgeData['badgepath'].'" /><h5 class="fw-bold primary-color mt-1 mb-4">'.$badgeData['title'].'</h5><div class="text-center mt-3 mb-3 px-3"><a href="'.(!empty($siteUrl) ? $siteUrl . 'appLms/index.php?r=alms/tiga/mybadges' : 'index.php?r=alms/tiga/mybadges').'" class="forma-button" >View Badges</a></div></div>\',"");';
            $notifyHtml .= "</script>";

            echo $notifyHtml;
        }
    }


}
