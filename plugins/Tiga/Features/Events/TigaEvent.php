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
    public function run($methodName, $arguments = []) {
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
                echo '
                    toastr.options = {
                        "closeButton": true,
                        "debug": false,
                        "newestOnTop": false,
                        "progressBar": false,
                        "toastClass": "tiga_toastr",
                        "positionClass": "toast-bottom-right",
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
                    };
                    toastr.options.onCloseClick= function() {setCookie("tiga_incomplete_profile","false",1);};
                    setTimeout(function() {
                    var toast = toastr.warning("We noticed that your profile information is incomplete. To enhance your experience on our platform and unlock personalized features, please take a moment to complete your profile details. Click the button below to get started. Thank you!<br /><br /><div style=\"text-align:center;\"><a href=\"index.php?r=profile/show&ap=mod_profiledetail\" class=\"forma-button\">Complete profile</a> <button type=\"button\" style=\"margin-left:5px;\" class=\"btn btn-danger clear\" onclick=\"toastr.clear()\">Close</button></div>","<i class=\"fa fa-warning\"></i> Incomplete Profile Details");
                    if (toast.find(".clear").length) {
                        toast.delegate(".clear", "click", function () {
                            setCookie("tiga_incomplete_profile","false",1);
                            toastr.clear(toast, { force: true });
                        });
                    }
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
        $tigaPlugin = $pg->get_plugin("Tiga");
        if($tigaPlugin === false){
            return;
        }

        $controller = $pg::get_feature('alms', 'tiga');
        $controller->gamificationHandler($eventData);

    }

}
