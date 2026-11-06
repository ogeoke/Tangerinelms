<?php

/*
 * Tangerine365 - The E-Learning Suite
 *
 * Copyright (c) 2013-2026 (Tangerine365)
 * https://www.tangerinelms.com
 * License https://www.gnu.org/licenses/old-licenses/gpl-2.0.txt
 *
 * based on FORMA - The E-Learning Suite, Copyright (c) 2013-2022 (Forma), https://www.formalms.org
 * from docebo 4.0.5 CE 2008-2012 (c) docebo
 * License https://www.gnu.org/licenses/old-licenses/gpl-2.0.txt
 */

namespace Tangerine365\plugins\Tiga\Features\Events;

/**
 * Class PluginEvent.
 */
class TigaEvent
{
    protected $toastrOptions;
    protected $cssPath;
    protected $jsPath;
    protected $pg;
    protected $tigaCtrl;
    protected $db;
    protected $session;
    protected $curUser;
    protected $userIdst;

    public function __construct(bool $initializeAssets = true)
    {
        $this->pg = new \PluginManager('Tiga');
        if (!$this->pg::is_plugin_active("Tiga")) {
            return;
        }

        $this->tigaCtrl = $this->pg::get_feature('alms', 'tiga');
        $this->cssPath = \Tangerine365\lib\Get::rel_path('base') . '/plugins/Tiga/Features/appLms/admin/views/tiga/tigacss.css?v=' . time();
        $this->jsPath = \Tangerine365\lib\Get::rel_path('base') . '/plugins/Tiga/Features/appLms/admin/views/tiga/tigascript.js?v=' . time();
        $this->db = \Tangerine365\db\DbConn::getInstance();
        $this->session = \Tangerine365\lib\Session\SessionManager::getInstance()->getSession();
        $this->curUser = \Tangerine365\lib\Tangerine365User::getCurrentUser();
        $this->userIdst = $this->curUser->getIdSt();

        if ($initializeAssets) {
            $this->initializeAssets();
        }
    }

    private function initializeAssets()
    {
        echo '<script>
            document.addEventListener("DOMContentLoaded", function() {
                if(!isStylesheetLoaded("tigacss.css")){
                    var cssLink = document.createElement("link");
                    cssLink.rel = "stylesheet";
                    cssLink.href = "' . $this->cssPath . '";
                    document.head.appendChild(cssLink);
                }
                if(!isScriptLoaded("tigascript.js")){
                    var jsScript = document.createElement("script");
                    jsScript.src = "' . $this->jsPath . '";
                    document.head.appendChild(jsScript);
                }
            });
        </script>';
    }

    public function run($methodName, $arguments = [])
    {
        if (!$this->pg::is_plugin_active("Tiga")) {
            return;
        }
        // Check if the method exists
        if (method_exists($this, $methodName)) {
            // Call the method dynamically with optional arguments
            return call_user_func_array([$this, $methodName], $arguments);
        }
    }

    public function renderPopup($options = [])
    {
        if ($this->dontShowPopup()) {
            return;
        }
        $id = $options['id'] ?? 'tigaPopup';
        $title = $options['title'] ?? '';
        $body = $options['body'] ?? '';
        $popupClass = $options['popupClass'] ?? '';
        $autoClose = $options['autoClose'] ?? 'false';
        $autoCloseTime = $options['autoCloseTime'] ?? 5000;
        $showCloseButton = $options['showCloseButton'] ?? 'true';
        $position = $options['position'] ?? 'tiga-bottom-right';
        $delay = $options['delay'] ?? 0;
        $onClose = $options['onClose'] ?? 'null';

        echo "<script>
            function loadTigaScript(callback) {
                if (!isScriptLoaded('tigascript.js')) {
                    var jsScript = document.createElement('script');
                    jsScript.src = '" . $this->jsPath . "';
                    jsScript.onload = callback;
                    document.head.appendChild(jsScript);
                } else {
                    callback();
                }
            }

            loadTigaScript(function() {
                showTigaPopup({
                    id: `" . addslashes($id) . "`,
                    title: `" . addslashes($title) . "`,
                    body: `" . addslashes($body) . "`,
                    popupClass: '" . addslashes($popupClass) . "',
                    autoClose: {$autoClose},
                    autoCloseTime: {$autoCloseTime},
                    showCloseButton: {$showCloseButton},
                    position: '" . addslashes($position) . "',
                    delay: {$delay},
                    onClose: {$onClose}
                });
            });
        </script>";
    }

    public function incompleteProfile()
    {
        // Skip incomplete profile notification for 1Gov instances
        if (\Tangerine365\lib\OneGov\OneGovAuthService::is1Gov() || is1GovSource()) {
            return;
        }
        
        if (empty($this->userIdst)) {
            return;
        }
        //check if there is any quiz or poll to render
        $itemData = $this->tigaCtrl->getItemToRender();
        if (!empty($itemData)) {
            return;
        }
        $profileStatus = self::isProfileIncomplete($this->userIdst);

        $completionPercentage = $profileStatus['percentage'];
        $isIncomplete = $profileStatus['isIncomplete'];

        if ($isIncomplete) {
            if (!$this->session->has('tiga_incomplete_profile')) {
                $this->session->set('tiga_incomplete_profile', true);
                unset($_COOKIE['tiga_incomplete_profile']);
                echo "<script>document.cookie = 'tiga_incomplete_profile=; expires=Thu, 01 Jan 1970 00:00:00 UTC; path=/';</script>";
            }

            if (isset($_COOKIE['tiga_incomplete_profile'])) {
                $tiga_cookieval = $_COOKIE['tiga_incomplete_profile'] === 'true';
                $this->session->set('tiga_incomplete_profile', $tiga_cookieval);
            }

            if ($this->session->get('tiga_incomplete_profile') === true) {
                $this->renderPopup([
                    'id' => 'incompleteprofilePopup',
                    'title' => '<i data-lucide="triangle-alert"></i> Incomplete Profile Details',
                    'body' => '<p>Please complete your profile to enhance your experience. <br>A complete profile helps us provide better services tailored to your needs. <br>It only takes a few minutes!</p><div class="progress mb-1 primary-bg"><div class="progress-bar progress-bar-primary primary-bg" role="progressbar" aria-valuenow="' . $completionPercentage . '" aria-valuemin="0" aria-valuemax="100" style="width: ' . $completionPercentage . '%;">' . $completionPercentage . '% Complete</div></div><div style="text-align: center; margin-top: 10px;"><a href="index.php?r=profile/show&ap=mod_profiledetail" class="forma-button auth-page__btn">Complete profile</a></div>',
                    'popupClass' => 'tiga-incompleteprofile-popup',
                    'autoClose' => 'false',
                    'showCloseButton' => 'true',
                    'position' => 'tiga-bottom-right',
                    'delay' => 1000,
                    'onClose' => 'function() { document.cookie = "tiga_incomplete_profile=false; max-age=" + (60*60*24) + "; path=/"; }'
                ]);
            }
        }
    }

    private function isProfileIncomplete($userIdst)
    {
        // 1. Check if the user record exists
        $sqlUserExists = "SELECT COUNT(*) AS user_exists 
                      FROM core_user_profiledetail 
                      WHERE user_idst = '$userIdst'";
        $resultUserExists = sql_query($sqlUserExists);
        $userExists = ($resultUserExists && $this->db->fetch_assoc($resultUserExists)['user_exists'] > 0);

        if (!$userExists) {
            return ['percentage' => 0, 'isIncomplete' => true];
        }

        // 2. Get all column names (excluding the ID and user_idst)
        $sqlGetColumns = "
        SELECT COLUMN_NAME 
        FROM INFORMATION_SCHEMA.COLUMNS 
        WHERE TABLE_NAME = 'core_user_profiledetail'
        AND COLUMN_NAME NOT IN ('id', 'user_idst')
    ";
        $resultGetColumns = sql_query($sqlGetColumns);
        $fields = [];
        while ($row = $this->db->fetch_assoc($resultGetColumns)) {
            $fields[] = $row['COLUMN_NAME'];
        }

        $requiredFieldsCount = count($fields);
        if ($requiredFieldsCount === 0) {
            return ['percentage' => 0, 'isIncomplete' => true];
        }

        // 3. Build the WHERE clause safely for both MySQL and MSSQL
        $conditions = [];

        foreach ($fields as $field) {
            if (isMssql()) {
                $conditions[] = "($field IS NULL OR CAST($field AS VARCHAR(255)) = '')";
            } else { // default MySQL
                $conditions[] = "($field IS NULL OR CAST($field AS CHAR) = '')";
            }
        }

        $whereClause = implode(' OR ', $conditions);

        // 4. Check if any field is incomplete
        $sqlIncomplete = "
            SELECT CASE 
                     WHEN ($whereClause) THEN 1 
                     ELSE 0 
                   END AS is_incomplete
            FROM core_user_profiledetail 
            WHERE user_idst = '$userIdst'
        ";
        $resultIncomplete = sql_query($sqlIncomplete);
        $isIncomplete = false;

        if ($resultIncomplete && $this->db->num_rows($resultIncomplete) > 0) {
            $row = $this->db->fetch_assoc($resultIncomplete);
            $isIncomplete = ($row['is_incomplete'] == 1);
        }

        // 5. Estimate completion percentage (simple ratio)
        $completionPercentage = $isIncomplete ? 80 : 100; // or custom logic

        return ['percentage' => $completionPercentage, 'isIncomplete' => $isIncomplete];
    }

    public function gamificationHandler($eventData)
    {
        $this->tigaCtrl->gamificationHandler($eventData);
    }

    public function tigaHandler()
    {
        $itemData = $this->tigaCtrl->getItemToRender();
        if (!empty($itemData)) {
            switch ($itemData['item_type']) {
                case 'quiz':
                    $quizForm = '<input type="hidden" name="authentic_quizreq" id="authentic_quizreq" value="' . \Util::getSignature() . '"><div class="tiga-question-container">' . $itemData['title'] . '</div><h4 class="text-center py-3">' . $itemData['description'] . '</h4><div class="form-check"><button type="button" id="startquizbtn" class="forma-button forma-button-v1 w-p100" onclick="startQuiz(' . $itemData['id'] . ', \'quizPopup\');">Start Quiz</button><a href="javascript:void(0);" class="tiga-quick-link mt-5 w-p100" onclick="closeTigaPopupById(\'quizPopup\');">No. Thanks! Ask later</a></div>';
                    $this->renderPopup([
                        'id' => 'quizPopup',
                        'title' => '<div class="tiga-title">QUIZ</div>',
                        'body' => $quizForm,
                        'popupClass' => 'tiga-quiz-popup',
                        'autoClose' => 'false',
                        'showCloseButton' => 'true',
                        'position' => 'tiga-bottom-right',
                        'delay' => 1000
                    ]);
                    break;
                case 'poll':
                    $pollForm = '<div class="tiga-question-container">' . $itemData['question'] . '</div><div class="options-container mt-4"><input type="hidden" name="pollId" id="pollId" value="' . $itemData['id'] . '"><input type="hidden" name="authentic_pollreq" id="authentic_pollreq" value="' . \Util::getSignature() . '">';
                    foreach ($itemData['options'] as $indx => $optionRec) {
                        $pollForm .= '<div class="form-check"><input class="form-check-input" type="radio" name="pollOption" id="pollOption_' . $indx . '" value="' . $optionRec['id'] . '"><label class="form-check-label options-label" for="pollOption_' . $indx . '">' . $optionRec['option_text'] . '</label></div>';
                    }
                    $pollForm .= '</div><div class="text-center mt-2"><button type="button" id="pollvotebtn" class="forma-button  w-p100" onclick="submitPoll(\'pollPopup\');">Submit Vote</button></div>';

                    $this->renderPopup([
                        'id' => 'pollPopup',
                        'title' => '<div class="tiga-title">POLL</div>',
                        'body' => $pollForm,
                        'popupClass' => 'tiga-poll-popup',
                        'autoClose' => 'false',
                        'showCloseButton' => 'true',
                        'position' => 'tiga-bottom-right',
                        'delay' => 1000
                    ]);
                    break;
            }
        }
    }

    public function getCongratsMessage($userName, $badgeData)
    {
        $badgeType = $badgeData['type'];
        $threshold = $badgeData['threshold'];

        $message = "Congrats, $userName! You just<br>";

        switch ($badgeType) {
            case 'activity':
                $message .= "logged in $threshold times.";
                break;
            case 'learning':
                $message .= "completed $threshold " . ($threshold === 1 ? 'course' : 'courses') . ".";
                break;
            case 'certification':
                $message .= "achieved $threshold " . ($threshold === 1 ? 'certification' : 'certifications') . ".";
                break;
            case 'test':
                $message .= "passed $threshold " . ($threshold === 1 ? 'test' : 'tests') . ".";
                break;
            case 'communication':
                $message .= "made $threshold " . ($threshold === 1 ? 'discussion topic or comment' : 'discussion topics or comments') . ".";
                break;
            default:
                $message .= "achieved a new milestone.";
                break;
        }

        return $message;
    }

    public function getCongratsMessage2($badgeData)
    {
        $badgeType = $badgeData['type'];
        $threshold = $badgeData['threshold'];
        $badgeTitle = $badgeData['title'];

        $message = "You just unlocked $badgeTitle by ";


        switch ($badgeType) {
            case 'activity':
                $message .= "logging in $threshold times.";
                break;
            case 'learning':
                $message .= "completing $threshold " . ($threshold == 1 ? "course" : "courses") . ".";
                break;
            case 'certification':
                $message .= "achieving $threshold " . ($threshold == 1 ? "certification" : "certifications") . ".";
                break;
            case 'test':
                $message .= "passing $threshold " . ($threshold == 1 ? "test" : "tests") . ".";
                break;
            case 'communication':
                $message .= "making $threshold " . ($threshold == 1 ? "discussion topic or comment" : "discussion topics or comments") . ".";
                break;
            default:
                $message .= "achieving a new milestone.";
                break;
        }

        return $message;
    }

    public function badgeNotifier($eventData)
    {
        $badgeId = $eventData['badgeId'];
        $userIdst = $eventData['userIdst'];

        $badgeRec = $this->tigaCtrl->getBadge($badgeId, $userIdst);
        $badgeData = $badgeRec['badgeData'];
        $siteUrl = $badgeRec['siteUrl'];
        $user_firstname = $badgeRec['user_firstname'];
        if (!empty($badgeData)) {
            $congratsMessage = $this->getCongratsMessage($user_firstname, $badgeData);
            $notifyHtml = '<div class="pyro"><div class="before"></div><div class="after"></div></div><div class="d-flex flex-column justify-content-center align-items-center text-center py-3"><h4 class="mt-0 ">New badge unlocked!</h4><p class="mt-2 mb-5 ">' . $congratsMessage . '</p><image class="img-fluid trophy-img" id="trophy-img" src="' . $badgeData['badgepath'] . '" /><h5 class="fw-bold primary-color mt-1 mb-4">' . $badgeData['title'] . '</h5><div class="text-center mt-3 mb-3 px-3"><a href="' . (!empty($siteUrl) ? $siteUrl . 'appLms/index.php?r=alms/tiga/mybadges' : 'index.php?r=alms/tiga/mybadges') . '" class="forma-button" >View Badges</a></div></div>';

            $this->renderPopup([
                'id' => 'badgePopup',
                'title' => '',
                'body' => $notifyHtml,
                'popupClass' => 'tiga-badge-popup',
                'autoClose' => 'false',
                'showCloseButton' => 'true',
                'position' => 'tiga-bottom-right',
                'delay' => 1000
            ]);
        }
    }

    private function dontShowPopup()
    {
        $sessionChecks = [
            'request_mandatory_fields_compilation',
            'must_renew_pwd',
            'first_time_ldap_user',
            'validateotp',
            'validateoperator'
        ];

        foreach ($sessionChecks as $key) {
            if ($this->session->has($key) && $this->session->get($key) == 1) {
                return true;
            }
        }

        return false;
    }

    public function createDefaultTigaBadgesForTenant(int $tenantId)
    {
        return $this->tigaCtrl->createDefaultTigaBadgesForTenant($tenantId);
    }


}
