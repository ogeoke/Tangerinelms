<?php

/*
 * TIGA - Training Incentive Gamification Application
 * Copyright (c) [2024] [Zercom Systems]
 * License: https://www.gnu.org/licenses/old-licenses/gpl-2.0.txt
 */

class TigaEventListeners {

    public static function initializeListeners($tigaEventHandler) {
        $tigaEventHandler->listen('tiga_incomplete_profile', [self::class, 'incompleteProfile']);
        $tigaEventHandler->listen('tiga_gamification_handler', [self::class, 'gamificationHandler']);


    }

    public static function incompleteProfile($event) {
        // Skip incomplete profile notification for 1Gov instances
        if (\Tangerine365\lib\OneGov\OneGovAuthService::is1Gov() || is1GovSource()) {
            return;
        }
        
        $data = $event->getArguments();
        $eventName = "tiga_incomplete_profile";
        $session = \Tangerine365\lib\Session\SessionManager::getInstance()->getSession();
        $userId = $session->get('user')->getIdSt();

        if(!empty($userId) && self::isProfileIncomplete($userId)){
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
                $message =  "User with id: $userId profile is Incomplete :: ".$eventName;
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
                    var toast = toastr.warning("We noticed that your profile information is incomplete. To enhance your experience on our platform and unlock personalized features, please take a moment to complete your profile details. Click the button below to get started. Thank you!<br /><br /><div style=\"text-align:center;\"><a href=\"index.php?r=profile/show&ap=mod_profiledetail\" class=\"forma-button\">Complete profile</a> <button type=\"button\" style=\"margin-left:5px;\" class=\"btn btn-danger clear\" onclick=\"toastr.clear()\">Close</button></div>","<h4><i data-lucide=\"triangle-alert\"></i> Incomplete Profile Details</h4>");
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

    private static function isProfileIncomplete($userId){
        $db = \Tangerine365\db\DbConn::getInstance();

        // Check if the user record exists in the profile detail table
        $sqlUserExists = "SELECT COUNT(*) AS user_exists FROM core_user_profiledetail WHERE user_idst = '$userId'";
        $resultUserExists = $db->query($sqlUserExists);
        $userExists = ($resultUserExists && $db->fetch_assoc($resultUserExists)['user_exists'] > 0);

        // Define the required profile elements
        $requiredFields = array(
            'department',
            'education_level',
            'discipline',
            'professional_cert',
            'learning_interest',
            'hobby',
            'organization_grade',
            'years_in_org'
        );

        $incompleteFieldsCount = count($requiredFields);

        // If the user doesn't exist or any required field is empty, treat it as incomplete profile
        if (!$userExists) {
            return true;
        } else {
            $sql = "SELECT COUNT(*) AS incomplete_fields_count FROM core_user_profiledetail WHERE user_idst ='$userId'";
            $sql .= " AND (";
            foreach ($requiredFields as $field) {
                // $sql .= "$field IS NULL OR $field = '' OR ";
                $sql .= "COALESCE($field, '') = '' OR "; //MSSQL compliant
            }
            $sql = rtrim($sql, " OR ") . ")";
            // echo "QUERY = ". $sql;
            $result = $db->query($sql);
            if ($result && $db->num_rows($result) > 0) {
                $row = $db->fetch_assoc($result);
                $incompleteFieldsCount = $row['incomplete_fields_count'];
            }
        }

        return $incompleteFieldsCount > 0;
    }

    public static function gamificationHandler($event){
        $data = $event->getArguments();

        $pg = new PluginManager('Tiga');
        if (!$pg::is_plugin_active("Tiga")) {
            return;
        }

        $controller = $pg::get_feature('alms', 'tiga');
        $controller->gamificationHandler($data);

    }


}
