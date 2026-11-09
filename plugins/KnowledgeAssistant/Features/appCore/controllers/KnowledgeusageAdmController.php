<?php

defined('IN_TANGERINE365') or exit('Direct access is forbidden.');

use Plugin\KnowledgeAssistant\Core\Audit\AiAudit;
use Plugin\KnowledgeAssistant\Core\Limit\AllowancePolicy;
use Plugin\KnowledgeAssistant\Core\Usage\UsageAccess;
use Plugin\KnowledgeAssistant\Core\Usage\UsageReport;
use Plugin\KnowledgeAssistant\Core\Topup\PaystackGateway;
use Plugin\KnowledgeAssistant\Core\Topup\TokenCredit;
use Plugin\KnowledgeAssistant\Core\Topup\TokenTiers;
use Plugin\KnowledgeAssistant\Core\Topup\Topups;

/**
 * The AI usage and limits screen, for the platform's super administrator only: how many tokens the AI features used this month, which feature
 * used them, each day, each tenant, and the monthly allowance of the platform. Tokens only; nothing that was asked or answered is kept or shown.
 */
class KnowledgeusageAdmController extends AdmController
{
    public $name = 'knowledgeusage';

    public function init()
    {
        \Plugin\KnowledgeAssistant\Plugin::bootstrap();
        if (!UsageAccess::currentUserAllowed()) {
            // an administrator who is not the super administrator, or a tenant's, asked for the screen or tried to change its settings
            \Plugin\KnowledgeAssistant\Core\Audit\AiAudit::denied('AI Usage Screen Denied', 'aicore.access_denied', 'usage_screen', 'not_super_admin', ['aicore', null, 'AI usage and limits', 'AI Core'], ['Page' => (string)($_GET['r'] ?? '')]);
            http_response_code(403);
            exit('Access denied.');
        }
        \Util::get_css(\Tangerine365\lib\Get::rel_path('base') . '/plugins/KnowledgeAssistant/assets/knowledgeassistant.css', true, true);
    }

    /** true while the screen is drawn inside the Settings page of the LMS (a tab) and not as a page of its own */
    private static $embedded = false;

    /**
     * The screen as the text of a tab of System configuration > Settings: the same figures and forms, with its links and the way back after saving pointing to that tab.
     * Only for who may open the screen; anyone else gets an empty text.
     */
    public static function embeddedHtml(): string
    {
        if (!UsageAccess::currentUserAllowed()) {
            return '';
        }
        $controller = new self();
        self::$embedded = true;
        // the view is drawn here, into a buffer of its own: the LMS's render() would hand it to the page, or take the text of the whole page with it
        try {
            $data = $controller->viewData();
        } finally {
            self::$embedded = false;
        }
        $data['embedded'] = true;
        $show = static function (string $file, array $vars): string {
            extract($vars, EXTR_SKIP);
            ob_start();
            include $file;

            return (string) ob_get_clean();
        };

        return $show($controller->viewPath() . '/knowledgeusage/usage.php', $data);
    }

    /** where to go after a save: the tab of the Settings page when the form was in it, the screen of its own otherwise */
    private function back(string $message, string $tab = ''): string
    {
        $embedded = (string) ($_POST['from'] ?? '') === 'settings';
        $base = $embedded ? 'index.php?r=adm/setting/show&active_tab=ka_usage' : 'index.php?r=adm/knowledgeusage/usage';

        return $base . ($tab !== '' ? '&tab=' . $tab : '') . '&msg=' . $message;
    }

    public function viewPath()
    {
        return _plugins_ . '/KnowledgeAssistant/Features/appCore/views';
    }

    /** The screen: the platform's figures, or those of one tenant with ?tenant=N. ?tab=settings is the settings tab, ?month=YYYY-MM another month. */
    public function usage()
    {
        $this->render('usage', $this->viewData());
    }

    /** everything the screen shows, for the page of its own, for the tab of the Settings page, and (with $client) for the page of a client */
    protected function viewData(?int $client = null): array
    {
        $real = time();
        $month = (string)($_GET['month'] ?? '');
        $now = $real;
        $months = [];
        for ($i = 0; $i < 12; ++$i) {
            $first = strtotime('first day of -' . $i . ' months 00:00:00', $real);
            $months[date('Y-m', $first)] = date('F Y', $first);
        }
        if ($month !== '' && isset($months[$month]) && $month !== date('Y-m', $real)) {
            $now = strtotime('last day of ' . $month . '-01 23:59:59');   // the selected month (a past one)
        } else {
            $month = date('Y-m', $real);
        }
        $report = new UsageReport();
        $tenant = $client !== null ? $client : (isset($_GET['tenant']) && (int)$_GET['tenant'] > 0 ? (int)$_GET['tenant'] : null);
        $tenantName = $tenant === null ? null : ($report->tenantName($tenant) ?? 'Tenant ' . $tenant);
        $messages = ['saved' => \Plugin\KnowledgeAssistant\Core\Support\Text::t('The monthly allowance was saved.'), 'invalid' => \Plugin\KnowledgeAssistant\Core\Support\Text::t('Enter a whole number of tokens, 0 or more (0 means no limit).'),
            'keepsaved' => \Plugin\KnowledgeAssistant\Core\Support\Text::t('The setting for unanswered questions was saved.'), 'keepinvalid' => \Plugin\KnowledgeAssistant\Core\Support\Text::t('Enter a whole number of days from 0 to 365 (0 means they are not kept).'),
            'tenantsaved' => \Plugin\KnowledgeAssistant\Core\Support\Text::t('The allowance of the tenant was saved.'), 'tenantinvalid' => \Plugin\KnowledgeAssistant\Core\Support\Text::t('Enter a whole number of tokens, 0 or more (0 means no limit), or leave it empty to follow the default.'),
            'defaultsaved' => \Plugin\KnowledgeAssistant\Core\Support\Text::t('The default allowance of the tenants was saved.'), 'costsaved' => \Plugin\KnowledgeAssistant\Core\Support\Text::t('The prices and the alert addresses were saved.'),
            'costinvalid' => \Plugin\KnowledgeAssistant\Core\Support\Text::t('A price must be a number from 0 to 100000 (or empty), the symbol at most 4 characters, and the alert addresses valid e-mail addresses (up to 5).'),
            'allsaved' => \Plugin\KnowledgeAssistant\Core\Support\Text::t('The settings were saved.'),
            'tiersaved' => \Plugin\KnowledgeAssistant\Core\Support\Text::t('The bundle was saved.'), 'tierdeleted' => \Plugin\KnowledgeAssistant\Core\Support\Text::t('The bundle was deleted.'),
            'tierhidden' => \Plugin\KnowledgeAssistant\Core\Support\Text::t('The bundle was asked for before, so it was switched off instead of deleted.'),
            'tierinvalid' => \Plugin\KnowledgeAssistant\Core\Support\Text::t('Check the bundle: a name of up to 80 characters, tokens from 1,000, a price above zero with at most two decimals, and a currency code such as NGN.'),
            'transfersaved' => \Plugin\KnowledgeAssistant\Core\Support\Text::t('The bank transfer details were saved.'), 'transferinvalid' => \Plugin\KnowledgeAssistant\Core\Support\Text::t('The details can have up to 1,000 characters.'),
            'topuppaid' => \Plugin\KnowledgeAssistant\Core\Support\Text::t('Marked as paid: the tokens were added to the client.'), 'topupnotpending' => \Plugin\KnowledgeAssistant\Core\Support\Text::t('That request is no longer pending, so nothing changed.'),
            'topuprejected' => \Plugin\KnowledgeAssistant\Core\Support\Text::t('The request was turned down.'), 'paystackpaid' => \Plugin\KnowledgeAssistant\Core\Support\Text::t('Paystack confirms the payment: the tokens were added to the client.'),
            'paystackopen' => \Plugin\KnowledgeAssistant\Core\Support\Text::t('Paystack does not show this payment as completed yet.'),
            'requested' => \Plugin\KnowledgeAssistant\Core\Support\Text::t('Your request was sent. We will add the tokens as soon as the payment is confirmed.'), 'paid' => \Plugin\KnowledgeAssistant\Core\Support\Text::t('Thank you. The payment was confirmed and the tokens were added to your account.'),
            'notpaid' => \Plugin\KnowledgeAssistant\Core\Support\Text::t('The payment was not confirmed yet. If you have paid, use Check payment again in a moment.'),
            'cancelled' => \Plugin\KnowledgeAssistant\Core\Support\Text::t('Your request was cancelled.'), 'nobundle' => \Plugin\KnowledgeAssistant\Core\Support\Text::t('Choose a bundle and how you will pay.'),
            'nopaystack' => \Plugin\KnowledgeAssistant\Core\Support\Text::t('Online payment is not available at the moment. You can pay by bank transfer.')];
        $summary = $report->summary($tenant, $now);
        if ($now !== $real) {
            // a past month: what used to be true then is shown, but when the count starts again, and whether the AI is paused now, are today's
            $today = $report->summary($tenant, $real);
            $summary['resetsOn'] = $today['resetsOn'];
            $summary['daysLeft'] = $today['daysLeft'];
            $summary['blocked'] = $today['blocked'];
        }
        return [
            'summary' => $summary,
            'features' => $report->byFeature($tenant, $now),
            'days' => $report->byDay($tenant, $now),
            'tenants' => $tenant === null ? $report->tenants($now) : [],
            'tenant' => $tenant,
            'tenantName' => $tenantName,
            'month' => date('F Y', $now),
            'monthKey' => $month,
            'months' => $months,
            'tab' => $client === null && $tenant === null && in_array((string)($_GET['tab'] ?? ''), ['settings', 'prices', 'payments'], true) ? (string)$_GET['tab'] : 'usage',
            'token' => $this->token(),
            'message' => $messages[(string)($_GET['msg'] ?? '')] ?? '',
            'failed' => in_array((string)($_GET['msg'] ?? ''), ['invalid', 'keepinvalid', 'tenantinvalid', 'costinvalid', 'tierinvalid', 'transferinvalid', 'topupnotpending', 'paystackopen', 'notpaid', 'nobundle', 'nopaystack'], true),
            'tenantDefault' => ($rows = (new AllowancePolicy())->all()) && array_key_exists(AllowancePolicy::DEFAULT_ROW, $rows) ? $rows[AllowancePolicy::DEFAULT_ROW] : null,
            'prices' => ['chat' => $this->rawSetting('knowledgeassistant_price_chat'), 'image' => $this->rawSetting('knowledgeassistant_price_image'), 'embedding' => $this->rawSetting('knowledgeassistant_price_embedding')],
            'currency' => \Plugin\KnowledgeAssistant\Core\Support\Settings::currency(),
            'alertEmails' => $this->rawSetting('knowledgeassistant_alert_email'),
            'keepDays' => $this->platformSetting('knowledgeassistant_unanswered_days'),
            'streaming' => \Plugin\KnowledgeAssistant\Core\Support\Settings::streamingEnabled(),
            'platformLimit' => $this->platformLimit(),
            'embedded' => self::$embedded,
        ] + $this->topupData($client, $tenant);
    }

    /** what the screens of the top-ups need: for a client its credit, the bundles on sale and its own requests; for the platform the bundles and the payments of every client */
    private function topupData(?int $client, ?int $tenant): array
    {
        $credit = new TokenCredit();
        $gateway = new PaystackGateway();
        $out = ['client' => $client !== null, 'credit' => $credit->balance($tenant ?? 0), 'bought' => $credit->purchased($tenant ?? 0), 'paystack' => $gateway->enabled(), 'paystackCurrency' => $gateway->settings()['currency'],
            'transferDetails' => $this->rawSetting('knowledgeassistant_transfer_details'), 'tiers' => [], 'topups' => [], 'topupTotal' => 0, 'topupPage' => 0, 'topupStatus' => '', 'topupSearch' => '', 'pending' => 0, 'tenantNames' => [], 'editTier' => null, 'pay' => null];
        if ($client !== null) {
            $out['tiers'] = (new TokenTiers())->all(true);
            $out['topups'] = (new Topups())->forTenant($client, 20);

            return $out;
        }
        $tab = (string)($_GET['tab'] ?? '');
        $topups = new Topups();
        $out['pending'] = $topups->pendingCount();
        if ($tenant === null && $tab === 'prices') {
            $out['tiers'] = (new TokenTiers())->all();
            $edit = (int)($_GET['edit'] ?? 0);
            $out['editTier'] = $edit > 0 ? (new TokenTiers())->find($edit) : null;
        } elseif ($tenant === null && $tab === 'payments') {
            $out['topupStatus'] = (string)($_GET['status'] ?? '');
            $out['topupSearch'] = mb_substr(trim((string)($_GET['q'] ?? '')), 0, 60);
            $out['topupPage'] = max(0, (int)($_GET['page'] ?? 0));
            [$out['topups'], $out['topupTotal']] = $topups->page($out['topupStatus'], $out['topupSearch'], $out['topupPage'], 10);
            $report = new UsageReport();
            foreach ($out['topups'] as $row) {
                $out['tenantNames'][$row['tenant']] = $row['tenant'] > 0 ? ($report->tenantName($row['tenant']) ?? 'Tenant ' . $row['tenant']) : 'The platform';
            }
        }

        return $out;
    }

    /** a bundle, new or changed */
    public function savetier()
    {
        $this->post();
        $id = (int)($_POST['id'] ?? 0);
        try {
            $saved = (new TokenTiers())->save($id > 0 ? $id : null, (string)($_POST['name'] ?? ''), (string)($_POST['tokens'] ?? ''), (string)($_POST['price'] ?? ''), (string)($_POST['currency'] ?? ''), !empty($_POST['active']), (int)($_POST['sort'] ?? 0));
        } catch (\InvalidArgumentException $e) {
            Util::jump_to($this->back('tierinvalid', 'prices'));
        }
        AiAudit::record('AI Token Bundle Saved', 'A bundle of AI tokens for sale was ' . ($id > 0 ? 'changed' : 'made'), 'aicore.tier_saved', 'settings', ['settings', 'aicore_tiers', 'AI token bundles', 'Knowledge AI Assistant'], ['Bundle' => (string)$saved]);
        Util::jump_to($this->back('tiersaved', 'prices'));
    }

    public function deletetier()
    {
        $this->post();
        $removed = (new TokenTiers())->remove((int)($_POST['id'] ?? 0));
        AiAudit::record('AI Token Bundle Removed', 'A bundle of AI tokens for sale was ' . ($removed ? 'deleted' : 'switched off'), 'aicore.tier_saved', 'settings', ['settings', 'aicore_tiers', 'AI token bundles', 'Knowledge AI Assistant'], ['Bundle' => (string)(int)($_POST['id'] ?? 0)]);
        Util::jump_to($this->back($removed ? 'tierdeleted' : 'tierhidden', 'prices'));
    }

    /** the text a client sees when it chooses to pay by bank transfer or purchase order */
    public function savetransfer()
    {
        $this->post();
        $text = trim(str_replace("\r\n", "\n", strip_tags((string)($_POST['transfer_details'] ?? ''))));
        if (mb_strlen($text) > 1000) {
            Util::jump_to($this->back('transferinvalid', 'prices'));
        }
        $name = 'knowledgeassistant_transfer_details';
        $had = $this->rawSetting($name);
        sql_query("UPDATE core_setting SET param_value = '" . sql_escape_string($text) . "' WHERE param_name = '" . $name . "'" . $this->platformRows());
        if ($had !== $text) {
            AiAudit::record('AI Transfer Details Update', 'The bank transfer details shown to clients were changed', 'aicore.transfer_details_changed', 'settings', ['settings', 'aicore_transfer', 'Bank transfer details', 'Knowledge AI Assistant'], ['Characters' => (string)mb_strlen($text)]);
        }
        Util::jump_to($this->back('transfersaved', 'prices'));
    }

    /** the platform has checked the money of a transfer or purchase order: the tokens are added to the client (once) */
    public function markpaid()
    {
        $this->post();
        $done = (new Topups())->markPaid((int)($_POST['id'] ?? 0), trim(strip_tags((string)($_POST['provider_ref'] ?? ''))) ?: 'manual', $this->userId());
        Util::jump_to($this->back($done ? 'topuppaid' : 'topupnotpending', 'payments'));
    }

    public function rejecttopup()
    {
        $this->post();
        $done = (new Topups())->reject((int)($_POST['id'] ?? 0), $this->userId(), (string)($_POST['note'] ?? ''));
        Util::jump_to($this->back($done ? 'topuprejected' : 'topupnotpending', 'payments'));
    }

    /** asks Paystack about an online payment that is still pending (the client closed the window before the page came back) */
    public function checkpaystack()
    {
        $this->post();
        $topups = new Topups();
        $topup = $topups->find((int)($_POST['id'] ?? 0));
        $gateway = new PaystackGateway();
        if ($topup !== null && $topup['status'] === Topups::PENDING && $topup['method'] === Topups::PAYSTACK) {
            $checked = $gateway->verify($topup['reference']);
            if (PaystackGateway::matches($topup, $checked) && $topups->markPaid($topup['id'], $topup['reference'], $this->userId())) {
                Util::jump_to($this->back('paystackpaid', 'payments'));
            }
        }
        Util::jump_to($this->back('paystackopen', 'payments'));
    }

    protected function userId(): int
    {
        return (int)\Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt();
    }

    /** Every setting of the Settings tab in one go: all of it is checked first, and nothing is saved unless all of it is right. */
    public function savesettings()
    {
        $this->post();
        $back = $this->back('', 'settings');
        $limit = trim((string)($_POST['limit'] ?? ''));
        if (!preg_match('/^\d{1,10}$/', $limit) || (int)$limit > 2000000000) {
            Util::jump_to($back . 'invalid');
        }
        $default = trim((string)($_POST['default_limit'] ?? ''));
        if ($default !== '' && (!preg_match('/^\d{1,13}$/', $default) || (int)$default > AllowancePolicy::MAX)) {
            Util::jump_to($back . 'tenantinvalid');
        }
        $report = new UsageReport();
        $tenantLimits = [];
        foreach ((is_array($_POST['tenant_limit'] ?? null) ? $_POST['tenant_limit'] : []) as $id => $raw) {
            $raw = trim((string)$raw);
            if ((int)$id <= 0 || $report->tenantName((int)$id) === null || ($raw !== '' && (!preg_match('/^\d{1,13}$/', $raw) || (int)$raw > AllowancePolicy::MAX))) {
                Util::jump_to($back . 'tenantinvalid');
            }
            $tenantLimits[(int)$id] = $raw === '' ? null : (int)$raw;
        }
        $days = trim((string)($_POST['days'] ?? ''));
        if (!preg_match('/^\d{1,3}$/', $days) || (int)$days > 365) {
            Util::jump_to($back . 'keepinvalid');
        }
        $cost = $this->checkedCost();
        if ($cost === null) {
            Util::jump_to($back . 'costinvalid');
        }
        $this->applyLimit((int)$limit);
        $this->applyDefaultTenantLimit($default === '' ? null : (int)$default);
        foreach ($tenantLimits as $id => $value) {
            $this->applyTenantLimit($id, $value);
        }
        $this->applyKeep((int)$days);
        $this->applyCost($cost[0], $cost[1], $cost[2]);
        Util::jump_to($back . 'allsaved');
    }

    /** Sets the platform's monthly allowance. */
    public function savelimit()
    {
        $this->post();
        $raw = trim((string)($_POST['limit'] ?? ''));
        if (!preg_match('/^\d{1,10}$/', $raw) || (int)$raw > 2000000000) {
            Util::jump_to($this->back('invalid'));
        }
        $this->applyLimit((int)$raw);
        Util::jump_to($this->back('saved'));
    }

    private function applyLimit(int $new): void
    {
        $old = $this->platformLimit();
        sql_query("UPDATE core_setting SET param_value = '" . $new . "' WHERE param_name = 'knowledgeassistant_monthly_token_limit'" . $this->platformRows());
        if ($new !== $old) {
            \Plugin\KnowledgeAssistant\Core\Audit\AiAudit::record('AI Monthly Allowance Update', 'The monthly AI allowance of the platform was changed', 'aicore.limit_changed', 'settings', ['settings', 'knowledgeassistant_monthly_token_limit', 'AI monthly allowance', 'Settings'], [], 'success', self::diff(['monthly_token_limit' => (string)$old], ['monthly_token_limit' => (string)$new]));
        }
    }

    /** Sets how many days the platform keeps the questions the course help could not answer (0 = not kept, and what is kept is deleted). */
    public function savekeep()
    {
        $this->post();
        $raw = trim((string)($_POST['days'] ?? ''));
        if (!preg_match('/^\d{1,3}$/', $raw) || (int)$raw > 365) {
            Util::jump_to($this->back('keepinvalid'));
        }
        $this->applyKeep((int)$raw);
        Util::jump_to($this->back('keepsaved'));
    }

    private function applyKeep(int $new): void
    {
        $old = $this->platformSetting('knowledgeassistant_unanswered_days');
        sql_query("UPDATE core_setting SET param_value = '" . $new . "' WHERE param_name = 'knowledgeassistant_unanswered_days'" . $this->platformRows());
        if ($new !== $old) {
            \Plugin\KnowledgeAssistant\Core\Audit\AiAudit::record('AI Unanswered Questions Setting Update', 'The days the platform keeps unanswered learner questions were changed', 'aicore.unanswered_days_changed', 'settings', ['settings', 'knowledgeassistant_unanswered_days', 'Unanswered questions kept for (days)', 'Settings'], [], 'success', self::diff(['unanswered_days' => (string)$old], ['unanswered_days' => (string)$new]));
        }
        if ($new === 0) {
            // not kept any more: what was kept is deleted now, not left until someone looks; a deletion of learners' questions is recorded with how many
            sql_query('DELETE FROM aicore_unanswered WHERE tenant_id IS NULL');
            $deleted = (int)sql_affected_rows();
            if ($deleted > 0) {
                \Plugin\KnowledgeAssistant\Core\Audit\AiAudit::record('AI Unanswered Questions Deleted', 'Kept learner questions were deleted because the platform stopped keeping them', 'aicore.unanswered_deleted', 'privacy', ['settings', 'knowledgeassistant_unanswered_days', 'Unanswered questions', 'Settings'], ['Questions deleted' => (string)$deleted]);
            }
        }
    }

    /**
     * Sets the allowance of one tenant (empty = it follows the default again). Only the platform's super administrator can: a tenant's own settings no
     * longer count once the platform has set an allowance for it or a default.
     */
    public function savetenantlimit()
    {
        $this->post();
        $tenant = (int)($_POST['tenant'] ?? 0);
        $raw = trim((string)($_POST['limit'] ?? ''));
        $report = new UsageReport();
        if ($tenant <= 0 || $report->tenantName($tenant) === null || ($raw !== '' && !preg_match('/^\d{1,13}$/', $raw)) || ($raw !== '' && (int)$raw > AllowancePolicy::MAX)) {
            Util::jump_to($this->back('tenantinvalid'));
        }
        $this->applyTenantLimit($tenant, $raw === '' ? null : (int)$raw);
        Util::jump_to($this->back('tenantsaved'));
    }

    private function applyTenantLimit(int $tenant, ?int $new): void
    {
        $report = new UsageReport();
        $policy = new AllowancePolicy();
        $old = $policy->all()[$tenant] ?? null;
        if ($policy->set($tenant, $new)) {
            AiAudit::record('AI Tenant Allowance Update', 'The monthly AI allowance of a tenant was changed', 'aicore.tenant_limit_changed', 'settings', ['tenant', $tenant, (string)$report->tenantName($tenant), 'Tenant'], [],
                'success', self::diff(['monthly_token_limit' => $old === null ? 'default' : (string)$old], ['monthly_token_limit' => $new === null ? 'default' : (string)$new]));
        }
    }

    /** Sets the allowance every tenant has unless one was set for it (empty = none, so each tenant's own setting applies as before). */
    public function savedefaulttenantlimit()
    {
        $this->post();
        $raw = trim((string)($_POST['limit'] ?? ''));
        if ($raw !== '' && (!preg_match('/^\d{1,13}$/', $raw) || (int)$raw > AllowancePolicy::MAX)) {
            Util::jump_to($this->back('tenantinvalid'));
        }
        $this->applyDefaultTenantLimit($raw === '' ? null : (int)$raw);
        Util::jump_to($this->back('defaultsaved'));
    }

    private function applyDefaultTenantLimit(?int $new): void
    {
        $policy = new AllowancePolicy();
        $old = $policy->all()[AllowancePolicy::DEFAULT_ROW] ?? null;
        if ($policy->set(AllowancePolicy::DEFAULT_ROW, $new)) {
            AiAudit::record('AI Default Tenant Allowance Update', 'The default monthly AI allowance of the tenants was changed', 'aicore.default_tenant_limit_changed', 'settings', ['settings', 'aicore_tenant_default', 'Default allowance of the tenants', 'Settings'], [],
                'success', self::diff(['default_limit' => $old === null ? 'none' : (string)$old], ['default_limit' => $new === null ? 'none' : (string)$new]));
        }
    }

    /** Sets the prices (per million tokens) behind the estimate in money, the symbol, and the e-mail addresses told at 80% and 100% of an allowance. */
    public function savecost()
    {
        $this->post();
        $cost = $this->checkedCost();
        if ($cost === null) {
            Util::jump_to($this->back('costinvalid'));
        }
        $this->applyCost($cost[0], $cost[1], $cost[2]);
        Util::jump_to($this->back('costsaved'));
    }

    /** the prices, the symbol and the addresses of the request, checked: [prices by setting name, symbol, addresses], or null when something is wrong */
    private function checkedCost(): ?array
    {
        $values = [];
        foreach (['chat', 'image', 'embedding'] as $kind) {
            $raw = str_replace(',', '.', trim((string)($_POST['price_' . $kind] ?? '')));
            if ($raw !== '' && (!preg_match('/^\d{1,6}(\.\d{1,4})?$/', $raw) || (float)$raw > 100000)) {
                return null;
            }
            $values['knowledgeassistant_price_' . $kind] = $raw;
        }
        $currency = trim(strip_tags((string)($_POST['currency'] ?? '$')));
        $addresses = preg_split('/[\s,;]+/', (string)($_POST['alert_email'] ?? ''), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        foreach ($addresses as $address) {
            if (!filter_var($address, FILTER_VALIDATE_EMAIL)) {
                return null;
            }
        }
        if ($currency === '' || mb_strlen($currency) > 4 || count($addresses) > 5 || preg_match('/[\'"\\\\]/', $currency)) {
            return null;
        }

        return [$values, $currency, $addresses];
    }

    private function applyCost(array $values, string $currency, array $addresses): void
    {
        $values['knowledgeassistant_currency'] = $currency;
        $old = [];
        $new = [];
        foreach ($values as $name => $value) {
            $old[$name] = (string)$this->rawSetting($name);
            $new[$name] = $value;
            sql_query("UPDATE core_setting SET param_value = '" . sql_escape_string($value) . "' WHERE param_name = '" . $name . "'" . $this->platformRows());
        }
        $oldAddresses = array_filter(preg_split('/[\s,;]+/', (string)$this->rawSetting('knowledgeassistant_alert_email'), -1, PREG_SPLIT_NO_EMPTY) ?: []);
        $addressText = implode(', ', array_unique($addresses));
        sql_query("UPDATE core_setting SET param_value = '" . sql_escape_string($addressText) . "' WHERE param_name = 'knowledgeassistant_alert_email'" . $this->platformRows());
        $changes = self::diff($old, $new);
        if ($changes || count($oldAddresses) !== count(array_unique($addresses))) {
            // the addresses are personal data: the log says how many there are, not what they are
            AiAudit::record('AI Cost Settings Update', 'The prices behind the AI estimate in money, or the alert addresses, were changed', 'aicore.cost_settings_changed', 'settings', ['settings', 'aicore_prices', 'AI prices and alerts', 'Settings'],
                ['Alert addresses' => (string)count(array_unique($addresses))], 'success', $changes);
        }
    }

    /** a platform setting as text ('' when there is none) */
    private function rawSetting(string $name): string
    {
        $result = sql_query("SELECT param_value FROM core_setting WHERE param_name = '" . $name . "'" . $this->platformRows());
        $row = $result ? sql_fetch_assoc($result) : null;

        return $row ? (string)$row['param_value'] : '';
    }

    /** the changes of a setting, in the audit log's shape (empty when the audit log is not there) */
    private static function diff(array $old, array $new): array
    {
        return class_exists('Tangerine365\\lib\\Audit\\AuditLog') ? \Tangerine365\lib\Audit\AuditLog::diff($old, $new) : [];
    }

    /** the platform's own setting, as the plugin manager keeps it: a tenant's own rows are not read or touched */
    private function platformRows(): string
    {
        return function_exists('sql_column_exists') && sql_column_exists('core_setting', 'tenant_id') ? ' AND (tenant_id IS NULL OR tenant_id = 0)' : '';
    }

    private function platformLimit(): int
    {
        return $this->platformSetting('knowledgeassistant_monthly_token_limit');
    }

    private function platformSetting(string $name): int
    {
        $result = sql_query("SELECT param_value FROM core_setting WHERE param_name = '" . $name . "'" . $this->platformRows());
        $row = $result ? sql_fetch_assoc($result) : null;

        return $row ? max(0, (int)$row['param_value']) : 0;
    }

    /** A request that changes something must be a POST from the screen that holds the session token. */
    protected function post(): void
    {
        $token = (string)($_POST['token'] ?? '');
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST' || $token === '' || !hash_equals($this->token(), $token)) {
            http_response_code(400);
            exit('Invalid request. Go back and try again.');
        }
    }

    protected function token(): string
    {
        if (empty($_SESSION['aicore_usage_token'])) {
            $_SESSION['aicore_usage_token'] = bin2hex(random_bytes(16));
        }

        return (string)$_SESSION['aicore_usage_token'];
    }
}
