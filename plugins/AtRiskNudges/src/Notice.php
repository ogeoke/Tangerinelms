<?php

namespace Plugin\AtRiskNudges;

require_once dirname(__DIR__, 3) . '/lib/lib.plugineventnotifier.php';

/** The reminder, as an event of the Event Manager: it can be switched off there and its e-mail reworded under E-mail templates. */
final class Notice
{
    public static function def(): array
    {
        return [
            'class' => 'AtRiskNudge',
            'name' => 'At-risk Nudges: approved deadline reminder (to the learner)',
            'platform' => 'lms-a', 'module' => 'atrisknudges', 'section' => 'notify',
            'recipients' => '_EVENT_RECIPIENTS_USER',
            'show_level' => 'godadmin,admin,user',
            'code' => '_AT_RISK_NUDGE_TEXT',
            'title' => 'At-risk Nudges: deadline reminder',
            'subject' => '[headline]',
            'body' => '<h2 style="margin:0 0 14px;font-size:20px;color:#1f2933;">[headline]</h2><p style="font-size:14px;line-height:1.5;color:#36414c;">[detail]</p>',
        ];
    }

    public static function registerAll(): void
    {
        \PluginEventNotifier::register(self::def());
    }

    public static function send(int $userId, string $subject, string $message): string
    {
        $h = static function ($t) { return htmlspecialchars((string)$t, ENT_QUOTES, 'UTF-8'); };

        return \PluginEventNotifier::fire(self::def(), [$userId], ['headline' => $h($subject), 'detail' => nl2br($h($message))]);
    }
}
