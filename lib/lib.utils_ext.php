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