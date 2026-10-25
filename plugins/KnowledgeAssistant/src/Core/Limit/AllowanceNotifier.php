<?php

namespace Plugin\KnowledgeAssistant\Core\Limit;

use Plugin\KnowledgeAssistant\Core\Audit\AiAudit;
use Plugin\KnowledgeAssistant\Core\Support\Settings;
use Plugin\KnowledgeAssistant\Core\Support\SqlRepository;
use Plugin\KnowledgeAssistant\Core\Topup\TenantAdmins;
use Plugin\KnowledgeAssistant\Core\Topup\TokenCredit;

/**
 * Tells the platform when a site's AI use passes 80% of its monthly allowance, and when it reaches 100% (the AI features then pause). Each level is
 * told once for a site in a month: a record in aicore_limit_notices is made first, and only the one that made it sends the notice. A notice is an
 * audit event (aicore.allowance_warning, aicore.allowance_reached) and, when the platform set e-mail addresses (knowledgeassistant_alert_email), an e-mail with
 * the site, the figures and the day the count restarts. Nothing of what was asked or answered is in either.
 */
class AllowanceNotifier extends SqlRepository
{
    /** the levels of the allowance that are told: the client's administrators get all of them, the platform's own addresses the ones in PLATFORM_LEVELS */
    public const LEVELS = [70, 80, 90, 100];
    public const PLATFORM_LEVELS = [80, 100];

    /** @var callable|null fn(array $recipients, string $subject, string $body): void, for tests; the default is the LMS mailer */
    public static $mailer = null;

    /**
     * @param int|null $tenant the site that used the tokens (null: the platform)
     * @param int      $limit  its monthly allowance (0 = none: nothing to tell)
     * @param int      $before tokens used this month before this call
     * @param int      $after  tokens used this month after it
     *
     * @return int[] the levels that were told now
     */
    public function after(?int $tenant, string $siteName, int $limit, int $before, int $after, ?int $now = null): array
    {
        $now = $now ?? time();
        $told = [];
        if ($limit <= 0) {
            return $told;
        }
        foreach (self::LEVELS as $level) {
            if ($before * 100 < $level * $limit && $after * 100 >= $level * $limit && $this->claim($tenant, date('Y-m', $now), $level)) {
                $this->tell($tenant, $siteName, $level, $limit, $after, $now);
                $told[] = $level;
            }
        }

        return $told;
    }

    private function claim(?int $tenant, string $month, int $level): bool
    {
        $id = (int)($tenant ?? 0);
        $exists = $this->row('SELECT level FROM aicore_limit_notices WHERE tenant_id = ' . $id . ' AND month_key = ' . $this->q($month) . ' AND level = ' . $level);
        if ($exists !== null) {
            return false;
        }

        return (bool)sql_query('INSERT INTO aicore_limit_notices (tenant_id, month_key, level, notified_at) VALUES (' . $id . ', ' . $this->q($month) . ', ' . $level . ', ' . $this->now() . ')');
    }

    private function tell(?int $tenant, string $siteName, int $level, int $limit, int $used, int $now): void
    {
        $reached = $level >= 100;
        $resets = date('Y-m-d', strtotime('first day of next month 00:00:00', $now));
        AiAudit::record($reached ? 'AI Allowance Reached' : 'AI Allowance Warning', $reached ? 'The monthly AI allowance of ' . $siteName . ' was used up; its AI features are paused' : 'The AI use of ' . $siteName . ' passed ' . $level . '% of its monthly allowance',
            $reached ? 'aicore.allowance_reached' : 'aicore.allowance_warning', 'ai', ['aicore', $tenant, $siteName, 'Knowledge AI Assistant'],
            ['Site' => $siteName, 'Level' => $level . '%', 'Used' => (string)$used, 'Allowance' => (string)$limit, 'Counts again from' => $resets]);
        $platform = in_array($level, self::PLATFORM_LEVELS, true) ? Settings::alertEmails() : [];
        if ($platform) {
            $this->mail($platform, ($reached ? 'AI paused: ' : 'AI allowance warning: ') . $siteName,
                $siteName . ($reached ? ' has used all of its monthly AI allowance. Its AI features are paused until ' . $resets . '.' : ' has used ' . $level . '% of its monthly AI allowance.')
                . "\n\nUsed this month: " . number_format($used) . ' tokens' . "\nMonthly allowance: " . number_format($limit) . ' tokens' . "\nThe count starts again on " . $resets . ".\n\n"
                . 'You can change the allowance on the AI usage and limits screen of the platform.');
        }
        if ($tenant !== null && $tenant > 0) {
            $this->tellClient($tenant, $level, $limit, $used, $resets);
        }
    }

    /** the administrators of the client are told how much of its allowance is used, and where to buy more */
    private function tellClient(int $tenant, int $level, int $limit, int $used, string $resets): void
    {
        $to = (new TenantAdmins())->emails($tenant);
        if (!$to) {
            return;
        }
        $credit = (new TokenCredit())->balance($tenant);
        $figures = "\n\nUsed this month: " . number_format($used) . ' of ' . number_format($limit) . ' tokens' . "\nThe monthly allowance starts again on " . $resets . '.' . ($credit > 0 ? "\nTokens you bought and have not used: " . number_format($credit) : '');
        $link = $this->accountLink();
        $buy = "\n\nNeed more? You can buy a top-up of tokens" . ($link !== '' ? ' here: ' . $link : ' on the AI usage page of your account.');
        if ($level >= 100) {
            $subject = $credit > 0 ? 'Your monthly AI allowance is used: bought tokens are now in use' : 'Your AI features are paused: the monthly allowance is used';
            $body = $credit > 0 ? 'You have used your monthly AI allowance. Your AI features keep working on the tokens you bought, which carry over until they are used.' : 'You have used all of your monthly AI allowance, so your AI features are paused until ' . $resets . ' unless you buy a top-up.';
        } else {
            $subject = 'Your AI allowance is ' . $level . '% used';
            $body = 'You have used ' . $level . '% of your monthly AI allowance.';
        }
        $this->mail($to, $subject, $body . $figures . $buy);
    }

    private function accountLink(): string
    {
        try {
            return class_exists('\\FormaLms\\lib\\Get') && method_exists('\\FormaLms\\lib\\Get', 'site_url') ? rtrim((string)\FormaLms\lib\Get::site_url(), '/') . '/appCore/index.php?r=adm/knowledgeaccount/show' : '';
        } catch (\Throwable $e) {
            return '';
        }
    }

    private function mail(array $to, string $subject, string $body): void
    {
        try {
            if (self::$mailer !== null) {
                (self::$mailer)($to, $subject, $body);
            } else {
                \FormaLms\lib\Mailer\FormaMailer::getInstance()->SendMail($to, $subject, nl2br(htmlspecialchars($body, ENT_QUOTES, 'UTF-8')));
            }
        } catch (\Throwable $e) {
            // a notice that cannot be e-mailed must never stop the AI call that caused it
        }
    }
}
