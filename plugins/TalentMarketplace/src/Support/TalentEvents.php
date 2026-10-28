<?php

namespace Plugin\TalentMarketplace\Support;

require_once dirname(__DIR__, 4) . '/lib/lib.plugineventnotifier.php';

/**
 * The notifications of the Talent Marketplace, as events of the Event Manager (Admin > Settings > Event manager): each is listed there, can be switched off
 * there, and has a mail template (Admin > E-mail templates) that an administrator may reword. The text here is the one used until the template is changed. The
 * words in square brackets are replaced when the message is sent.
 */
final class TalentEvents
{
    public const PLAN_SUMMARY = 'TalentPlanSummary';
    public const INVITED = 'TalentInvited';
    public const SUCCESSION_CHANGED = 'TalentSuccessionChanged';
    public const NO_SUCCESSOR = 'TalentNoSuccessor';

    private const H2 = '<h2 style="margin:0 0 14px;font-size:20px;color:#1f2933;">';
    private const BODY = self::H2 . '[headline]</h2>[detail][facts][button_block]';

    /** @return array[] class => the description of the notification (see PluginEventNotifier::registrationSql) */
    public static function all(): array
    {
        return [
            self::PLAN_SUMMARY => [
                'class' => self::PLAN_SUMMARY,
                'name' => 'Talent Marketplace: employees chose courses for their development plan (one summary a day, to the administrators)',
                'platform' => 'lms-a', 'module' => 'talentmarketplace', 'section' => 'notify',
                'recipients' => '_EVENT_RECIPIENTS_ADMINS',
                'recipients_label' => ['_EVENT_RECIPIENTS_ADMINS', 'Administrators and Super-Administrators'],
                'show_level' => 'godadmin,admin',
                'code' => '_TALENT_PLAN_SUMMARY_TEXT',
                'title' => 'Talent Marketplace: development plan summary',
                'subject' => '[headline]',
                'body' => self::BODY,
            ],
            self::INVITED => [
                'class' => self::INVITED,
                'name' => 'Talent Marketplace: an employee is invited to apply for a vacancy (to that employee)',
                'platform' => 'lms-a', 'module' => 'talentmarketplace', 'section' => 'notify',
                'recipients' => '_EVENT_RECIPIENTS_USER',
                'show_level' => 'godadmin,admin,user',
                'code' => '_TALENT_INVITED_TEXT',
                'title' => 'Talent Marketplace: invitation to apply',
                'subject' => '[headline]',
                'body' => self::BODY,
            ],
            self::SUCCESSION_CHANGED => [
                'class' => self::SUCCESSION_CHANGED,
                'name' => 'Talent Marketplace: employees became ready (or less ready) for a key role (to the administrators)',
                'platform' => 'lms-a', 'module' => 'talentmarketplace', 'section' => 'notify',
                'recipients' => '_EVENT_RECIPIENTS_ADMINS',
                'recipients_label' => ['_EVENT_RECIPIENTS_ADMINS', 'Administrators and Super-Administrators'],
                'show_level' => 'godadmin,admin',
                'code' => '_TALENT_SUCCESSION_CHANGED_TEXT',
                'title' => 'Talent Marketplace: succession readiness changed',
                'subject' => '[headline]',
                'body' => self::BODY,
            ],
            self::NO_SUCCESSOR => [
                'class' => self::NO_SUCCESSOR,
                'name' => 'Talent Marketplace: a key role has nobody ready now (to the administrators)',
                'platform' => 'lms-a', 'module' => 'talentmarketplace', 'section' => 'notify',
                'recipients' => '_EVENT_RECIPIENTS_ADMINS',
                'recipients_label' => ['_EVENT_RECIPIENTS_ADMINS', 'Administrators and Super-Administrators'],
                'show_level' => 'godadmin,admin',
                'code' => '_TALENT_NO_SUCCESSOR_TEXT',
                'title' => 'Talent Marketplace: key role without a successor',
                'subject' => '[headline]',
                'body' => self::BODY,
            ],
        ];
    }

    public static function def(string $class): array
    {
        return self::all()[$class];
    }

    public static function registerAll(): void
    {
        foreach (self::all() as $def) {
            \PluginEventNotifier::register($def);
        }
    }

    /**
     * Sends one of the notifications.
     *
     * @param int[]    $users      who receives it (users of the Event Manager)
     * @param string[] $paragraphs the lines of the message
     * @param string[] $facts      "label: value" lines, shown as a small table
     *
     * @return string PluginEventNotifier::SENT | DISABLED | NOBODY | FAILED
     */
    public static function send(string $class, array $users, string $headline, array $paragraphs, array $facts = [], string $url = '', string $button = ''): string
    {
        $h = static function ($t) { return htmlspecialchars((string)$t, ENT_QUOTES, 'UTF-8'); };
        $detail = '';
        foreach ($paragraphs as $p) {
            $detail .= '<p style="margin:0 0 12px;font-size:14px;line-height:1.5;color:#36414c;">' . $h($p) . '</p>';
        }
        $table = '';
        foreach ($facts as $line) {
            [$label, $value] = array_pad(explode(': ', (string)$line, 2), 2, '');
            $table .= '<tr><td style="padding:8px 10px;border-bottom:1px solid #e3e6ea;color:#1f2933;font-weight:600;width:35%;">' . $h($label) . '</td><td style="padding:8px 10px;border-bottom:1px solid #e3e6ea;color:#36414c;">' . $h($value) . '</td></tr>';
        }
        $buttonBlock = $url !== ''
            ? '<p style="margin:16px 0 4px;"><a href="' . $h($url) . '" style="display:inline-block;padding:11px 20px;border-radius:8px;background-color:#43662e;color:#ffffff;font-weight:600;text-decoration:none;">' . $h($button) . '</a></p>'
            : '';

        return \PluginEventNotifier::fire(self::def($class), $users, [
            'headline' => $h($headline), 'detail' => $detail,
            'facts' => $table !== '' ? '<table role="presentation" style="width:100%;border-collapse:collapse;margin:6px 0 16px;font-size:14px;">' . $table . '</table>' : '',
            'button_block' => $buttonBlock,
        ]);
    }
}
