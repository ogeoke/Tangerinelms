<?php

/*
 * Proctoring
 *
 * The notifications of the plugin, as events of the Event Manager (Admin > Settings > Event manager): each is listed there, can be switched off there, and has
 * a mail template (Admin > E-mail templates) that an administrator may reword. The text here is the one used until the template is changed. The words in
 * square brackets are replaced when the message is sent.
 */

defined('IN_TANGERINE365') or defined('PROCTORING_TEST') or exit('Direct access is forbidden.');

require_once dirname(__DIR__, 4) . '/lib/lib.plugineventnotifier.php';

final class ProctoringEvents
{
    public const SUMMARY = 'ProctoringSummary';
    public const ATTEMPT_FAILED = 'ProctoringAttemptFailed';
    public const RETENTION = 'ProctoringRetentionWarning';
    public const STORAGE = 'ProctoringStorageWarning';
    public const PLATFORM = 'ProctoringPlatformAlert';

    private const H2 = '<h2 style="margin:0 0 14px;font-size:20px;color:#1f2933;">';
    private const P = '<p style="margin:0 0 12px;font-size:14px;line-height:1.5;color:#36414c;">';
    private const BUTTON = '<p style="margin:16px 0 4px;"><a href="[url]" style="display:inline-block;padding:11px 20px;border-radius:8px;background-color:#43662e;color:#ffffff;font-weight:600;text-decoration:none;">[button]</a></p>';

    /** @return array[] class => the description of the notification (see PluginEventNotifier::registrationSql) */
    public static function all(): array
    {
        $common = ['platform' => 'lms-a', 'module' => 'proctoring', 'section' => 'notify'];
        $admins = ['recipients' => '_EVENT_RECIPIENTS_ADMINS', 'recipients_label' => ['_EVENT_RECIPIENTS_ADMINS', 'Administrators and Super-Administrators'], 'show_level' => 'godadmin,admin'];

        return [
            self::SUMMARY => $common + $admins + [
                'class' => self::SUMMARY, 'name' => 'Proctoring: summary of a test that is over (CSV file)', 'code' => '_PROCTORING_SUMMARY_TEXT', 'title' => 'Proctoring summary',
                'subject' => 'Proctoring summary: [summary_line]',
                'body' => self::H2 . 'Proctoring summary</h2>' . self::P . 'The proctored test or tests below are over. The attached CSV file (it opens in Excel) lists every attempt with the violations recorded, the risk, and what was decided.</p>'
                    . self::P . 'You get this once for the test, not one message for each violation. Open the Attempts list to watch a recording, clear a flag, or download the recording before it is deleted.</p>[tests]' . self::BUTTON,
            ],
            self::ATTEMPT_FAILED => $common + ['recipients' => '_EVENT_RECIPIENTS_USER', 'show_level' => 'godadmin,admin,user'] + [
                'class' => self::ATTEMPT_FAILED, 'name' => 'Proctoring: a test attempt was ended and failed (to the learner)', 'code' => '_PROCTORING_ATTEMPT_FAILED_TEXT', 'title' => 'Proctoring: attempt ended',
                'subject' => 'Your test attempt was ended: [test]',
                'body' => self::H2 . 'Your test attempt was ended</h2>' . self::P . 'Your attempt at "[test]" was ended because too many violations of the proctoring rules were recorded (for example switching to another tab, or the camera not seeing your face). The attempt counts as failed.</p>'
                    . self::P . 'If the test allows another attempt, you can start it again from the course. Please keep to the rules you agreed to before the test, and ask your teacher or administrator if you think this was a mistake.</p>' . self::BUTTON,
            ],
            self::RETENTION => $common + $admins + [
                'class' => self::RETENTION, 'name' => 'Proctoring: recordings will be deleted soon', 'code' => '_PROCTORING_RETENTION_TEXT', 'title' => 'Proctoring: recordings will be deleted',
                'subject' => 'Proctoring recordings will be deleted on [date]',
                'body' => self::H2 . 'Recordings will be deleted</h2>' . self::P . '[count_text] will be deleted from your account, the first on [date], because they pass the number of days they are kept.</p>'
                    . self::P . 'If you need them, open Proctoring &gt; Attempts and download them before that day. Recordings are kept for [days] days; to keep them longer you need more space on your account, which you can ask for.</p>'
                    . self::P . 'The violations of each attempt stay; only the video is deleted.</p>' . self::BUTTON,
            ],
            self::STORAGE => $common + $admins + [
                'class' => self::STORAGE, 'name' => 'Proctoring: recording space is filling up or full', 'code' => '_PROCTORING_STORAGE_TEXT', 'title' => 'Proctoring: recording space',
                'subject' => '[headline]',
                'body' => self::H2 . '[headline]</h2>' . self::P . 'Your account has used [used_mb] MB of [limit_mb] MB for proctoring recordings ([level]%).</p>' . self::P . '[advice]</p>' . self::BUTTON,
            ],
            self::PLATFORM => $common + ['recipients' => '_EVENT_RECIPIENTS_GODS', 'show_level' => 'godadmin'] + [
                'class' => self::PLATFORM, 'name' => 'Proctoring: a problem for the platform (jobs failed, a client has no space)', 'code' => '_PROCTORING_PLATFORM_TEXT', 'title' => 'Proctoring: platform alert',
                'subject' => '[subject_line]',
                'body' => self::H2 . '[subject_line]</h2>' . self::P . '[detail]</p>',
            ],
        ];
    }

    public static function def(string $class): array
    {
        return self::all()[$class];
    }

    /** puts every notification into the Event Manager (install and activation of the plugin; nothing changes when they are there) */
    public static function registerAll(): void
    {
        foreach (self::all() as $def) {
            PluginEventNotifier::register($def);
        }
    }
}
