<?php

defined('IN_TANGERINE365') or defined('CERT_DATE_TEST') or exit('Direct access is forbidden.');

/**
 * The dates shown on the certificate pages. An empty date, a "zero" date of the database and a text that is not a date are shown as nothing, never as
 * 1 January 1970 (what strtotime() and date() make of an empty value).
 */
class CertificateDate
{
    /** @return string the date as Y-m-d H:i:s (24 hours), or '' when there is no real date */
    public static function format($value, string $format = 'Y-m-d H:i:s'): string
    {
        if ($value === null || $value === false) {
            return '';
        }
        $text = trim((string)$value);
        // empty, or a zero date of the database (0000-00-00, 0000/00/00, 0000-00-00 00:00:00)
        if ($text === '' || preg_match('/^0{4}[-\/]0{2}[-\/]0{2}/', $text)) {
            return '';
        }
        $time = strtotime($text);
        // false: not a date; 0 or less: 1970 or earlier, which is what an empty value turns into
        if ($time === false || $time <= 86400) {
            return '';
        }

        return date($format, $time);
    }
}
