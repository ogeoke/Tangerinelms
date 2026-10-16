<?php

defined('IN_FORMA') or exit('Direct access is forbidden.');

use Plugin\AiCore\Usage\UsageAccess;
use Plugin\AiCore\Usage\UsageReport;

/**
 * The AI usage and limits screen, for the platform's super administrator only: how many tokens the AI features used this month, which feature
 * used them, each day, each tenant, and the monthly allowance of the platform. Tokens only; nothing that was asked or answered is kept or shown.
 */
class AicoreAdmController extends AdmController
{
    public $name = 'aicore';

    public function init()
    {
        \Plugin\AiCore\Plugin::bootstrap();
        if (!UsageAccess::currentUserAllowed()) {
            // an administrator who is not the super administrator, or a tenant's, asked for the screen or tried to change its settings
            \Plugin\AiCore\Audit\AiAudit::denied('AI Usage Screen Denied', 'aicore.access_denied', 'usage_screen', 'not_super_admin', ['aicore', null, 'AI usage and limits', 'AI Core'], ['Page' => (string)($_GET['r'] ?? '')]);
            http_response_code(403);
            exit('Access denied.');
        }
    }

    public function viewPath()
    {
        return _plugins_ . '/AiCore/Features/appCore/views';
    }

    /** The screen: the platform's figures, or those of one tenant with ?tenant=N. */
    public function usage()
    {
        $now = time();
        $report = new UsageReport();
        $tenant = isset($_GET['tenant']) && (int)$_GET['tenant'] > 0 ? (int)$_GET['tenant'] : null;
        $tenantName = $tenant === null ? null : ($report->tenantName($tenant) ?? 'Tenant ' . $tenant);
        $messages = ['saved' => 'The monthly allowance was saved.', 'invalid' => 'Enter a whole number of tokens, 0 or more (0 means no limit).',
            'keepsaved' => 'The setting for unanswered questions was saved.', 'keepinvalid' => 'Enter a whole number of days from 0 to 365 (0 means they are not kept).'];
        $this->render('usage', [
            'summary' => $report->summary($tenant, $now),
            'features' => $report->byFeature($tenant, $now),
            'days' => $report->byDay($tenant, $now),
            'tenants' => $tenant === null ? $report->tenants($now) : [],
            'tenant' => $tenant,
            'tenantName' => $tenantName,
            'month' => date('F Y', $now),
            'token' => $this->token(),
            'message' => $messages[(string)($_GET['msg'] ?? '')] ?? '',
            'failed' => in_array((string)($_GET['msg'] ?? ''), ['invalid', 'keepinvalid'], true),
            'keepDays' => $this->platformSetting('aicore_unanswered_days'),
            'streaming' => \Plugin\AiCore\Support\Settings::streamingEnabled(),
            'platformLimit' => $this->platformLimit(),
        ]);
    }

    /** Sets the platform's monthly allowance. */
    public function savelimit()
    {
        $this->post();
        $raw = trim((string)($_POST['limit'] ?? ''));
        if (!preg_match('/^\d{1,10}$/', $raw) || (int)$raw > 2000000000) {
            Util::jump_to('index.php?r=adm/aicore/usage&msg=invalid');
        }
        $new = (int)$raw;
        $old = $this->platformLimit();
        sql_query("UPDATE core_setting SET param_value = '" . $new . "' WHERE param_name = 'aicore_monthly_token_limit'" . $this->platformRows());
        if ($new !== $old) {
            \Plugin\AiCore\Audit\AiAudit::record('AI Monthly Allowance Update', 'The monthly AI allowance of the platform was changed', 'aicore.limit_changed', 'settings', ['settings', 'aicore_monthly_token_limit', 'AI monthly allowance', 'Settings'], [], 'success', self::diff(['monthly_token_limit' => (string)$old], ['monthly_token_limit' => (string)$new]));
        }
        Util::jump_to('index.php?r=adm/aicore/usage&msg=saved');
    }

    /** Sets how many days the platform keeps the questions the Course Assistant could not answer (0 = not kept, and what is kept is deleted). */
    public function savekeep()
    {
        $this->post();
        $raw = trim((string)($_POST['days'] ?? ''));
        if (!preg_match('/^\d{1,3}$/', $raw) || (int)$raw > 365) {
            Util::jump_to('index.php?r=adm/aicore/usage&msg=keepinvalid');
        }
        $new = (int)$raw;
        $old = $this->platformSetting('aicore_unanswered_days');
        sql_query("UPDATE core_setting SET param_value = '" . $new . "' WHERE param_name = 'aicore_unanswered_days'" . $this->platformRows());
        if ($new !== $old) {
            \Plugin\AiCore\Audit\AiAudit::record('AI Unanswered Questions Setting Update', 'The days the platform keeps unanswered learner questions were changed', 'aicore.unanswered_days_changed', 'settings', ['settings', 'aicore_unanswered_days', 'Unanswered questions kept for (days)', 'Settings'], [], 'success', self::diff(['unanswered_days' => (string)$old], ['unanswered_days' => (string)$new]));
        }
        if ($new === 0) {
            // not kept any more: what was kept is deleted now, not left until someone looks; a deletion of learners' questions is recorded with how many
            sql_query('DELETE FROM aicore_unanswered WHERE tenant_id IS NULL');
            $deleted = (int)sql_affected_rows();
            if ($deleted > 0) {
                \Plugin\AiCore\Audit\AiAudit::record('AI Unanswered Questions Deleted', 'Kept learner questions were deleted because the platform stopped keeping them', 'aicore.unanswered_deleted', 'privacy', ['settings', 'aicore_unanswered_days', 'Unanswered questions', 'Settings'], ['Questions deleted' => (string)$deleted]);
            }
        }
        Util::jump_to('index.php?r=adm/aicore/usage&msg=keepsaved');
    }

    /** the changes of a setting, in the audit log's shape (empty when the audit log is not there) */
    private static function diff(array $old, array $new): array
    {
        return class_exists('FormaLms\\lib\\Audit\\AuditLog') ? \FormaLms\lib\Audit\AuditLog::diff($old, $new) : [];
    }

    /** the platform's own setting, as the plugin manager keeps it: a tenant's own rows are not read or touched */
    private function platformRows(): string
    {
        return function_exists('sql_column_exists') && sql_column_exists('core_setting', 'tenant_id') ? ' AND (tenant_id IS NULL OR tenant_id = 0)' : '';
    }

    private function platformLimit(): int
    {
        return $this->platformSetting('aicore_monthly_token_limit');
    }

    private function platformSetting(string $name): int
    {
        $result = sql_query("SELECT param_value FROM core_setting WHERE param_name = '" . $name . "'" . $this->platformRows());
        $row = $result ? sql_fetch_assoc($result) : null;

        return $row ? max(0, (int)$row['param_value']) : 0;
    }

    /** A request that changes something must be a POST from the screen that holds the session token. */
    private function post(): void
    {
        $token = (string)($_POST['token'] ?? '');
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST' || $token === '' || !hash_equals($this->token(), $token)) {
            http_response_code(400);
            exit('Invalid request. Go back and try again.');
        }
    }

    private function token(): string
    {
        if (empty($_SESSION['aicore_usage_token'])) {
            $_SESSION['aicore_usage_token'] = bin2hex(random_bytes(16));
        }

        return (string)$_SESSION['aicore_usage_token'];
    }
}
