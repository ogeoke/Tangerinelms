<?php

/*
 * Proctoring
 *
 * The messages of the Proctoring plugin. Every one is an event of the Event Manager (see ProctoringEvents): listed there, switched on or off there, and worded
 * in a mail template. The learner is told once when an attempt was ended and failed for its violations (never for each violation); the platform is told when
 * something broke or a client has no space left (once a day for each kind of problem); the administrators have a line in the bell of the top bar while attempts
 * are flagged. The administrators of a client are not told one by one: ProctoringSummary sends them one message, with a CSV file, for a whole test.
 * Nothing in a message is what a learner typed or said, and a message to a learner never lists other learners.
 */

defined('IN_TANGERINE365') or defined('PROCTORING_TEST') or exit('Direct access is forbidden.');

require_once __DIR__ . '/ProctoringRetention.php';
require_once __DIR__ . '/ProctoringEvents.php';

final class ProctoringNotify
{
    /** @var callable|null fn(): int[] the super administrators of the platform, for tests */
    public static $platformIds = null;

    private static function h($text): string
    {
        return htmlspecialchars((string) $text, ENT_QUOTES, 'UTF-8');
    }

    /** the address of the LMS, with a slash at the end ('' when it is not known) */
    public static function siteUrl(): string
    {
        try {
            return class_exists('\\Tangerine365\\lib\\Get') && method_exists('\\Tangerine365\\lib\\Get', 'site_url') ? rtrim((string) \Tangerine365\lib\Get::site_url(), '/') . '/' : '';
        } catch (\Throwable $e) {
            return '';
        }
    }

    /**
     * Sends one of the notifications of the plugin through the Event Manager (see ProctoringEvents).
     *
     * @param int[] $users the users who receive it
     *
     * @return string PluginEventNotifier::SENT, DISABLED (the administrator switched the event off), NOBODY or FAILED
     */
    public static function event(string $class, array $users, array $substitutions, array $attachments = []): string
    {
        $substitutions += ['url' => self::siteUrl() . 'appCore/index.php?r=alms/proctoring/attempts', 'button' => 'Open the Attempts list'];

        return PluginEventNotifier::fire(ProctoringEvents::def($class), $users, $substitutions, $attachments);
    }
    // ---- the learner

    /** the learner is told, once, that the attempt was ended and failed for its violations (called when the decision is written) */
    public static function attemptFailed(int $idTrack): bool
    {
        if ($idTrack <= 0 || !ProctoringRetention::once(0, 'learner', (string) $idTrack)) {
            return false;
        }
        $row = self::first('SELECT tt.idUser, t.title FROM learning_testtrack tt JOIN learning_test t ON t.idTest = tt.idTest WHERE tt.idTrack = ' . $idTrack);
        if ($row === null) {
            return false;
        }
        $result = self::event(ProctoringEvents::ATTEMPT_FAILED, [(int) $row['idUser']], [
            'test' => self::h($row['title']), 'url' => self::siteUrl() . 'appLms/index.php?r=lms/mycourses/show', 'button' => 'Open my courses']);
        ProctoringAudit::record('proctoring.learner_notified', 'The learner was told that a proctored attempt was ended and failed', 'Proctoring Learner Notified', $idTrack, ['Result' => $result]);

        return $result === PluginEventNotifier::SENT;
    }

    // ---- the platform

    /** @return int[] the users told when something breaks: on a multi-tenant installation the super administrators of the platform; none on a single client installation (the client is told already) */
    public static function platformIds(): array
    {
        if (self::$platformIds !== null) {
            return array_values((self::$platformIds)());
        }
        if (!(function_exists('isCloudInstance') && isCloudInstance())) {
            return [];
        }

        return PluginEventNotifier::godIds();
    }

    /** a problem for the platform: told once a day for each kind (and each client, when it is about one) */
    public static function platform(string $kind, string $subject, array $lines, string $ref = ''): bool
    {
        $to = self::platformIds();
        if (!$to || !ProctoringRetention::once(0, 'alert', substr($kind . '-' . date('Y-m-d') . ($ref !== '' ? '-' . $ref : ''), 0, 32))) {
            return false;
        }
        $result = self::event(ProctoringEvents::PLATFORM, $to, ['subject_line' => self::h($subject), 'detail' => self::h(implode(' ', $lines))]);
        ProctoringAudit::record('proctoring.platform_alert', 'The platform was told about a problem with the proctoring recordings', 'Proctoring Platform Alert', 0, ['Kind' => $kind, 'Result' => $result]);

        return $result === PluginEventNotifier::SENT;
    }
    // ---- the bell of the top bar

    /** @return int how many proctored attempts are flagged and wait for a review, in the tenant and the learners of the administrator */
    public static function flaggedCount(): int
    {
        if (!function_exists('sql_query')) {
            return 0;
        }
        $user = \Tangerine365\lib\Tangerine365User::getCurrentUser();
        $where = '';
        if ($user->getUserLevelId() != ADMIN_GROUP_GODADMIN) {
            require_once _base_ . '/lib/lib.preference.php';
            $where .= ' AND ' . (new \AdminPreference())->getAdminUsersQuery($user->getIdSt(), 'tt.idUser');
        }
        $sql = "SELECT COUNT(*) AS n FROM proctoring_review rv JOIN learning_testtrack tt ON tt.idTrack = rv.testtrack_id JOIN core_user u ON u.idst = tt.idUser"
            . (function_exists('getTenantQuery') ? getTenantQuery('core_user', 'u') : '') . " WHERE rv.status = 'flagged'" . $where;
        $row = self::first($sql);

        return (int) ($row['n'] ?? 0);
    }

    /** @return string the line for the bell (an item of the list), '' when there is nothing to review or the person is not an administrator */
    public static function bellItem(): string
    {
        try {
            $user = \Tangerine365\lib\Tangerine365User::getCurrentUser();
            if (!in_array($user->getUserLevelId(), [ADMIN_GROUP_GODADMIN, ADMIN_GROUP_ADMIN], true)) {
                return '';
            }
            $pm = new \PluginManager('Proctoring');
            if (!$pm::is_plugin_active('Proctoring')) {
                return '';
            }
            $n = self::flaggedCount();
        } catch (\Throwable $e) {
            return '';
        }
        if ($n <= 0) {
            return '';
        }

        return '<li><a href="/appCore/index.php?r=alms/proctoring/attempts&status=flagged" title="Proctored attempts with many violations that nobody has reviewed yet">'
            . '<i data-lucide="shield-alert" class="text-warning" aria-hidden="true"></i> '
            . self::h($n) . ' proctored attempt' . ($n === 1 ? '' : 's') . ' flagged: review ' . ($n === 1 ? 'it' : 'them') . '</a></li>';
    }

    private static function first(string $sql): ?array
    {
        $result = sql_query($sql);
        $row = $result ? sql_fetch_assoc($result) : false;

        return is_array($row) ? $row : null;
    }
}
