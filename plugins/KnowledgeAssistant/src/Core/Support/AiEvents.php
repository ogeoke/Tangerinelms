<?php

namespace Plugin\KnowledgeAssistant\Core\Support;

require_once dirname(__DIR__, 5) . '/lib/lib.plugineventnotifier.php';

/**
 * The notifications of the AI plugins, as events of the Event Manager (Admin > Settings > Event manager): each is listed there, can be switched off there,
 * and has a mail template (Admin > E-mail templates) that an administrator may reword. The text here is the one used until the template is changed. The words
 * in square brackets are replaced when the message is sent. The addresses an administrator typed on the AI usage screen (alert addresses) get the platform
 * message too, as long as the event is not switched off.
 */
final class AiEvents
{
    public const ALLOWANCE_CLIENT = 'AiAllowanceClient';
    public const TOPUP_CLIENT = 'AiTopupClient';
    public const PLATFORM = 'AiPlatformAlert';

    private const H2 = '<h2 style="margin:0 0 14px;font-size:20px;color:#1f2933;">';
    private const BODY = self::H2 . '[headline]</h2>[detail][facts][button_block]';

    /** @return array[] class => the description of the notification (see PluginEventNotifier::registrationSql) */
    public static function all(): array
    {
        $common = ['platform' => 'lms-a', 'module' => 'knowledgeassistant', 'section' => 'notify', 'subject' => '[headline]', 'body' => self::BODY];
        $admins = ['recipients' => '_EVENT_RECIPIENTS_ADMINS', 'recipients_label' => ['_EVENT_RECIPIENTS_ADMINS', 'Administrators and Super-Administrators'], 'show_level' => 'godadmin,admin'];

        return [
            self::ALLOWANCE_CLIENT => $common + $admins + ['class' => self::ALLOWANCE_CLIENT, 'name' => 'AI: monthly allowance used (to the client administrators, at 70, 80, 90 and 100%)', 'code' => '_AI_ALLOWANCE_CLIENT_TEXT', 'title' => 'AI: allowance used'],
            self::TOPUP_CLIENT => $common + $admins + ['class' => self::TOPUP_CLIENT, 'name' => 'AI: tokens added, or a top-up request not accepted (to the client administrators)', 'code' => '_AI_TOPUP_CLIENT_TEXT', 'title' => 'AI: top-up of tokens'],
            self::PLATFORM => $common + ['recipients' => '_EVENT_RECIPIENTS_GODS', 'show_level' => 'godadmin', 'class' => self::PLATFORM, 'name' => 'AI: platform alert (allowance at 80 and 100%, top-up requested or paid)', 'code' => '_AI_PLATFORM_TEXT', 'title' => 'AI: platform alert'],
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
     * @param string[] $extra      addresses that also get it (platform alert addresses)
     *
     * @return string PluginEventNotifier::SENT | DISABLED | NOBODY | FAILED
     */
    public static function send(string $class, array $users, string $headline, array $paragraphs, array $facts = [], array $extra = [], string $url = '', string $button = ''): string
    {
        $h = static function ($t) { return htmlspecialchars((string)$t, ENT_QUOTES, 'UTF-8'); };
        $detail = '';
        foreach ($paragraphs as $p) {
            $detail .= '<p style="margin:0 0 12px;font-size:14px;line-height:1.5;color:#36414c;">' . $h($p) . '</p>';
        }
        $table = '';
        foreach ($facts as $line) {
            [$label, $value] = array_pad(explode(': ', (string)$line, 2), 2, '');
            $table .= '<tr><td style="padding:8px 10px;border-bottom:1px solid #e3e6ea;color:#6b7680;width:45%;">' . $h($label) . '</td><td style="padding:8px 10px;border-bottom:1px solid #e3e6ea;color:#1f2933;font-weight:600;">' . $h($value) . '</td></tr>';
        }
        $buttonBlock = $url !== '' ? '<p style="margin:16px 0 4px;"><a href="' . $h($url) . '" style="display:inline-block;padding:11px 20px;border-radius:8px;background-color:#43662e;color:#ffffff;font-weight:600;text-decoration:none;">' . $h($button) . '</a></p>' : '';

        return \PluginEventNotifier::fire(self::def($class), $users, [
            'headline' => $h($headline), 'detail' => $detail,
            'facts' => $table !== '' ? '<table role="presentation" style="width:100%;border-collapse:collapse;margin:6px 0 16px;font-size:14px;">' . $table . '</table>' : '',
            'button_block' => $buttonBlock,
        ], [], $extra);
    }
}
