<?php

/*
 * Proctoring
 *
 * The messages of the Proctoring plugin, all in the LMS e-mail format (the standard e-mail template of the LMS wraps what is written here):
 *
 *   - the learner is told once when an attempt was ended and failed for its violations (never for each violation);
 *   - the platform is told when something broke or a client has no space left (once a day for each kind of problem);
 *   - the administrators have a line in the bell of the top bar while attempts are flagged and wait for a review.
 *
 * The administrators of a client are not told one by one: ProctoringSummary sends them one e-mail, with a CSV file, for a whole test.
 * Nothing in a message is what a learner typed or said, and a message to a learner never lists other learners.
 */

defined('IN_FORMA') or defined('PROCTORING_TEST') or exit('Direct access is forbidden.');

require_once __DIR__ . '/ProctoringRetention.php';

final class ProctoringNotify
{
    /** @var callable|null fn(array $to, string $subject, string $html, array $attachments): bool, for tests; the default is the LMS mailer */
    public static $mailer = null;

    /** @var callable|null fn(): string[] the addresses of the platform, for tests */
    public static $platformEmails = null;

    private static function h($text): string
    {
        return htmlspecialchars((string) $text, ENT_QUOTES, 'UTF-8');
    }

    /** the address of the LMS, with a slash at the end ('' when it is not known) */
    public static function siteUrl(): string
    {
        try {
            return class_exists('\\FormaLms\\lib\\Get') && method_exists('\\FormaLms\\lib\\Get', 'site_url') ? rtrim((string) \FormaLms\lib\Get::site_url(), '/') . '/' : '';
        } catch (\Throwable $e) {
            return '';
        }
    }

    /**
     * The body of a message: a heading, a few lines, a small table and a button. The LMS e-mail template puts its own header and footer around it.
     *
     * @param array[] $rows   [label, value] pairs shown as a table
     * @param array   $button [text, address] or []
     */
    public static function html(string $heading, array $lines, array $rows = [], array $button = []): string
    {
        $out = '<h2 style="margin:0 0 14px;font-size:20px;color:#1f2933;">' . self::h($heading) . '</h2>';
        foreach ($lines as $line) {
            $out .= '<p style="margin:0 0 12px;font-size:14px;line-height:1.5;color:#36414c;">' . self::h($line) . '</p>';
        }
        if ($rows) {
            $out .= '<table role="presentation" style="width:100%;border-collapse:collapse;margin:6px 0 16px;font-size:14px;">';
            foreach ($rows as $row) {
                $out .= '<tr><td style="padding:8px 10px;border-bottom:1px solid #e3e6ea;color:#6b7680;width:55%;">' . self::h($row[0]) . '</td>'
                    . '<td style="padding:8px 10px;border-bottom:1px solid #e3e6ea;color:#1f2933;font-weight:600;">' . self::h($row[1]) . '</td></tr>';
            }
            $out .= '</table>';
        }
        if ($button && $button[1] !== '') {
            $out .= '<p style="margin:16px 0 4px;"><a href="' . self::h($button[1]) . '" style="display:inline-block;padding:11px 20px;border-radius:8px;background:var(--color-primary,#43662e);background-color:#43662e;color:#ffffff;font-weight:600;text-decoration:none;">' . self::h($button[0]) . '</a></p>';
        }

        return $out;
    }

    /** @return bool true when the message was handed to the mailer */
    public static function send(array $to, string $subject, string $html, array $attachments = []): bool
    {
        $to = array_values(array_unique(array_filter($to, static function ($a) { return is_string($a) && filter_var($a, FILTER_VALIDATE_EMAIL) !== false; })));
        if (!$to) {
            return false;
        }
        try {
            if (self::$mailer !== null) {
                return (bool) (self::$mailer)($to, $subject, $html, $attachments);
            }

            return (bool) \FormaLms\lib\Mailer\FormaMailer::getInstance()->SendMail($to, $subject, $html, null, $attachments);
        } catch (\Throwable $e) {
            // a message that cannot be sent must never stop the work that caused it
            return false;
        }
    }

    // ---- the learner

    /** the learner is told, once, that the attempt was ended and failed for its violations (called when the decision is written) */
    public static function attemptFailed(int $idTrack): bool
    {
        if ($idTrack <= 0 || !ProctoringRetention::once(0, 'learner', (string) $idTrack)) {
            return false;
        }
        $row = self::first('SELECT u.email, u.firstname, t.title FROM learning_testtrack tt JOIN core_user u ON u.idst = tt.idUser JOIN learning_test t ON t.idTest = tt.idTest WHERE tt.idTrack = ' . $idTrack);
        if ($row === null) {
            return false;
        }
        $html = self::html('Your test attempt was ended',
            ['Your attempt at "' . $row['title'] . '" was ended because too many violations of the proctoring rules were recorded (for example switching to another tab, or the camera not seeing your face). The attempt counts as failed.',
                'If the test allows another attempt, you can start it again from the course. Please keep to the rules you agreed to before the test, and ask your teacher or administrator if you think this was a mistake.'],
            [], ['Open my courses', self::siteUrl() . 'appLms/index.php?r=lms/mycourses/show']);
        $sent = self::send([(string) $row['email']], 'Your test attempt was ended: ' . $row['title'], $html);
        ProctoringAudit::record('proctoring.learner_notified', 'The learner was told that a proctored attempt was ended and failed', 'Proctoring Learner Notified', $idTrack, ['Sent' => $sent ? 'yes' : 'no']);

        return $sent;
    }

    // ---- the platform

    /** @return string[] the addresses told when something breaks: on a multi-tenant installation the platform's alert addresses (else its administrators); none on a single client installation (the client is told already) */
    public static function platformEmails(): array
    {
        if (self::$platformEmails !== null) {
            return array_values((self::$platformEmails)());
        }
        if (!(function_exists('isCloudInstance') && isCloudInstance())) {
            return [];
        }
        if (class_exists('\\Plugin\\KnowledgeAssistant\\Core\\Support\\Settings') && method_exists('\\Plugin\\KnowledgeAssistant\\Core\\Support\\Settings', 'alertEmails')) {
            $emails = \Plugin\KnowledgeAssistant\Core\Support\Settings::alertEmails();
            if ($emails) {
                return $emails;
            }
        }

        return ProctoringRetention::adminEmails(null);
    }

    /** a problem for the platform: told once a day for each kind (and each client, when it is about one) */
    public static function platform(string $kind, string $subject, array $lines, string $ref = ''): bool
    {
        $to = self::platformEmails();
        if (!$to || !ProctoringRetention::once(0, 'alert', substr($kind . '-' . date('Y-m-d') . ($ref !== '' ? '-' . $ref : ''), 0, 32))) {
            return false;
        }
        $sent = self::send($to, $subject, self::html($subject, $lines));
        ProctoringAudit::record('proctoring.platform_alert', 'The platform was told about a problem with the proctoring recordings', 'Proctoring Platform Alert', 0, ['Kind' => $kind, 'Sent' => $sent ? 'yes' : 'no']);

        return $sent;
    }

    // ---- the bell of the top bar

    /** @return int how many proctored attempts are flagged and wait for a review, in the tenant and the learners of the administrator */
    public static function flaggedCount(): int
    {
        if (!function_exists('sql_query')) {
            return 0;
        }
        $user = \FormaLms\lib\FormaUser::getCurrentUser();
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
            $user = \FormaLms\lib\FormaUser::getCurrentUser();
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
