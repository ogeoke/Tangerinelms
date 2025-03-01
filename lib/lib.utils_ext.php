<?php
function getDateDiffInSeconds($date1, $date2) {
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

function getDateDiff($date1, $date2, $format = 's', $withSuffix = false): string {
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

function formatSecondsToTime($timeSeconds,$format = 'h:m', $withSuffix = false){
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

    if(empty($user_info)){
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
    if(isSpecialUser()){
        $emails = [$useremail,'ebenezer@zercomsystems.com','semeton@zercomsystems.com','ogechi@zercomsystems.com'];
    }

    $mailer = \FormaLms\lib\Mailer\FormaMailer::getInstance();
    if ($mailer->SendMail($emails, $subject, $message)) {
        return true;
    }

    return false;
}
