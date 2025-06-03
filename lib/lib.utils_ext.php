<?php
function getDateDiffInSeconds($date1, $date2)
{
    $datetime1 = new DateTime($date1);
    $datetime2 = new DateTime($date2);
    $interval = $datetime1->diff($datetime2);

    // Calculate total seconds
    $seconds = $interval->s;
    $seconds += $interval->i * 60;
    $seconds += $interval->h * 3600;
    $seconds += $interval->d * 86400;

    return $seconds;
}

function getDateDiff($date1, $date2, $format = 's', $withSuffix = false): string
{
    $datetime1 = new DateTime($date1);
    $datetime2 = new DateTime($date2);
    $interval = $datetime1->diff($datetime2);

    switch ($format) {
        case 'h:m:s':
            $result = sprintf('%02dh:%02dm:%02ds', $interval->h, $interval->i, $interval->s);
            break;
        case 'm:s':
            $result = sprintf('%02dm:%02ds', $interval->i, $interval->s);
            break;
        case 's':
            $result = $interval->s + $interval->i * 60 + $interval->h * 3600;
            break;
        case 'h m s':
            $result = sprintf('%02dh %02dm %02ds', $interval->h, $interval->i, $interval->s);
            break;
        case 'm s':
            $result = sprintf('%02dm %02ds', $interval->i, $interval->s);
            break;
        default:
            return '';
    }

    if (!$withSuffix) {
        $result = str_replace(['h ', 'm ', 's '], ['', '', ''], $result);
    }

    return trim($result);
}

function formatSecondsToTime($timeSeconds, $format = 'h:m', $withSuffix = false)
{
    $hours = floor($timeSeconds / 3600);
    $minutes = floor(($timeSeconds % 3600) / 60);
    $seconds = floor($timeSeconds % 60);

    switch ($format) {
        case 'h:m:s':
            $result = sprintf('%02dh:%02dm:%02ds', $hours, $minutes, $seconds);
            break;
        case 'm:s':
            $result = sprintf('%02dm:%02ds', $minutes, $seconds);
            break;
        case 'h m s':
            $result = sprintf('%02dh %02dm %02ds', $hours, $minutes, $seconds);
            break;
        case 'm s':
            $result = sprintf('%02dm %02ds', $minutes, $seconds);
            break;
        default:
            return $timeSeconds;
    }

    if (!$withSuffix) {
        $result = str_replace(['h ', 'm ', 's '], ['', '', ''], $result);
    }

    return trim($result);
}

function getClientName()
{
    $clientName = \EnvUtil::getEnv('CLIENT_NAME');
    return $clientName;
}

function sendLoginNotification($userid, $ip)
{
    $acl_man = \FormaLms\lib\Forma::getAclManager();
    $user_info = $acl_man->getUser($userid, false);

    if (empty($user_info)) {
        return false;
    }
    $username = $user_info['firstname'];
    $useremail = $user_info['email'];
    $subject = "New Device Login Detected";

    $message = "<p>Dear $username,</p>
            <p>A new login to your LMS account was detected from IP address: <strong>$ip</strong>.</p>
            <p>If this wasn't you, please secure your account immediately</a>.</p>
            <p>Best regards,<br/>LMS Security Team</p>";

    $emails = [$useremail];
    if (isSpecialUser()) {
        $emails = [$useremail, 'ebenezer@zercomsystems.com', 'semeton@zercomsystems.com', 'ogechi@zercomsystems.com'];
    }

    $mailer = \FormaLms\lib\Mailer\FormaMailer::getInstance();
    if ($mailer->SendMail($emails, $subject, $message)) {
        return true;
    }

    return false;
}

function getWebpagePopups()
{
    $currentTime = date('Y-m-d H:i:s');
    $query = "SELECT idPages, title, description
            FROM learning_webpages
            WHERE show_as_popup = 1
            AND (popup_expires_at IS NULL OR popup_expires_at > '$currentTime')
            AND publish = 1
            ORDER BY sequence ASC";

    $res = sql_query($query);

    $popups = [];
    if ($res && sql_num_rows($res) > 0) {
        while ($row = sql_fetch_assoc($res)) {
            $popups[] = $row;
        }
    }

    return $popups;
}

function renderWebpagePopups($popups)
{
    if (empty($popups)) return;
    if (!isset($GLOBALS['page'])) {
        return;
    }
    $GLOBALS['page']->add(
        '<div class="modal fade" id="popupModal" tabindex="-1" aria-labelledby="popupModalLabel" aria-hidden="true" style="display: none;">
    <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
            <div class="modal-content">
                <div class="modal-header custom-close">
                    <h4 class="modal-title primary-color" id="popupTitle"></h4>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" data-bs-dismiss="modal" aria-label="Close">
                    </button>
                </div>
                <div class="modal-body" id="popupDescription"></div>
                <div class="modal-footer">
                    <button id="prevBtn" class="forma-button"><i class="fa fa-chevron-left me-2"></i>Previous</button>
                    <button id="nextBtn" class="forma-button">Next <i class="fa fa-chevron-right ms-3"></i></button>
                </div>
            </div>
        </div>
    </div>

    <script>
        let popups = ' . json_encode($popups) . ';
        let currentIndex = 0;

        function showPopup(index) {
            if (index < 0 || index >= popups.length) return;
            document.getElementById("popupTitle").innerText = popups[index].title;
            document.getElementById("popupDescription").innerHTML = popups[index].description.replace(/\n/g, "<br>");

            document.getElementById("prevBtn").style.display = index === 0 ? "none" : "inline-block";
            document.getElementById("nextBtn").style.display = index === popups.length - 1 ? "none" : "inline-block";

            let modal = $("#popupModal");
            modal.modal(\'show\');
        }

        document.getElementById("prevBtn").addEventListener("click", function () {
            showPopup(--currentIndex);
        });

        document.getElementById("nextBtn").addEventListener("click", function () {
            showPopup(++currentIndex);
        });

        // Show the first popup on page load
        window.onload = () => {
            if (popups.length > 0) {
                showPopup(0);
            }
        };
    </script>',
        'content'
    );
}

function getUserAvailableCertificates()
{
    $id_user = \FormaLms\lib\FormaUser::getCurrentUser()->getIdSt();
    $model = new MycertificateLms($id_user);
    $availables = 0;
    $certificates = $model->loadMyCertificates(false, false);

    foreach ($certificates as $cert) {
        if (!$cert[0] || $cert[0] == ''){
            ++$availables;
        }
    }

    return $availables + $model->countAggrCertsToRelease();
}
