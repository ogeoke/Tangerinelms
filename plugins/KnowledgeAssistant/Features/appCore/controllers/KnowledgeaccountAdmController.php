<?php

defined('IN_TANGERINE365') or exit('Direct access is forbidden.');

require_once __DIR__ . '/KnowledgeusageAdmController.php';

use Plugin\KnowledgeAssistant\Core\Audit\AiAudit;
use Plugin\KnowledgeAssistant\Core\Support\Tenant;
use Plugin\KnowledgeAssistant\Core\Topup\PaystackGateway;
use Plugin\KnowledgeAssistant\Core\Topup\TenantAdmins;
use Plugin\KnowledgeAssistant\Core\Topup\TokenTiers;
use Plugin\KnowledgeAssistant\Core\Topup\Topups;
use Plugin\KnowledgeAssistant\Core\Usage\UsageAccess;

/**
 * The page of a client (a tenant): how much of its AI allowance it has used (read only, its own figures and nobody else's) and the purchase of more tokens, online
 * with Paystack or by a request for a bank transfer / purchase order. The platform's super administrator can open the page of a client with ?tenant=N to look at it
 * (read only: nothing can be bought or changed from there).
 */
class KnowledgeaccountAdmController extends KnowledgeusageAdmController
{
    public $name = 'knowledgeaccount';

    public function init()
    {
        \Plugin\KnowledgeAssistant\Plugin::bootstrap();
        if (UsageAccess::clientTenant() === null) {
            if (UsageAccess::currentUserAllowed()) {
                // the super administrator has no tenant of its own: the platform's screen is the one to see
                \Util::jump_to('index.php?r=adm/setting/show&active_tab=ka_usage');
            }
            AiAudit::denied('AI Usage Screen Denied', 'aicore.access_denied', 'usage_screen', 'not_client_admin', ['aicore', null, 'AI usage', 'AI Core'], ['Page' => (string)($_GET['r'] ?? '')]);
            http_response_code(403);
            exit('Access denied.');
        }
        \Util::get_css(\Tangerine365\lib\Get::rel_path('base') . '/plugins/KnowledgeAssistant/assets/knowledgeassistant.css', true, true);
    }

    public function show()
    {
        $tenant = (int)UsageAccess::clientTenant();
        $data = $this->viewData($tenant);
        $data['preview'] = Tenant::currentId() === null;
        $data['pay'] = $data['preview'] ? null : $this->paymentToOpen($tenant);
        $this->render('show', $data);
    }

    /** the client chooses a bundle and how to pay: the request is made here, with the price of the bundle (never one sent by the browser) */
    public function buy()
    {
        $this->post();
        $tenant = $this->ownTenant();
        $tier = (new TokenTiers())->find((int)($_POST['tier'] ?? 0));
        $method = (string)($_POST['method'] ?? '');
        if ($tier === null || empty($tier['active']) || !in_array($method, [Topups::PAYSTACK, Topups::TRANSFER], true)) {
            \Util::jump_to($this->home('nobundle'));
        }
        if ($method === Topups::PAYSTACK && !(new PaystackGateway())->enabled()) {
            \Util::jump_to($this->home('nopaystack'));
        }
        try {
            $topup = (new Topups())->create($tenant, $tier, $method, $this->userId(), (string)($_POST['po'] ?? ''), (string)($_POST['note'] ?? ''));
        } catch (\Throwable $e) {
            \Util::jump_to($this->home('nobundle'));
        }
        \Util::jump_to($method === Topups::PAYSTACK ? $this->home('', '&pay=' . rawurlencode($topup['reference'])) : $this->home('requested'));
    }

    /** where the Paystack window sends the client back after a payment: the payment is asked of Paystack itself before anything is added */
    public function confirm()
    {
        $tenant = $this->ownTenant();
        $topup = (new Topups())->findByReference((string)($_GET['ref'] ?? ''));
        \Util::jump_to($this->home($topup !== null && $topup['tenant'] === $tenant && $this->settle($topup) ? 'paid' : 'notpaid'));
    }

    /** the client asks again whether a payment it made went through (the window was closed before the page came back) */
    public function check()
    {
        $this->post();
        $tenant = $this->ownTenant();
        $topup = (new Topups())->find((int)($_POST['id'] ?? 0));
        \Util::jump_to($this->home($topup !== null && $topup['tenant'] === $tenant && $this->settle($topup) ? 'paid' : 'notpaid'));
    }

    public function cancel()
    {
        $this->post();
        $done = (new Topups())->cancel((int)($_POST['id'] ?? 0), $this->ownTenant());
        \Util::jump_to($this->home($done ? 'cancelled' : 'topupnotpending'));
    }

    /** true when the request is paid now (by this call, or already before) */
    private function settle(array $topup): bool
    {
        if ($topup['status'] === Topups::PAID) {
            return true;
        }
        if ($topup['status'] !== Topups::PENDING || $topup['method'] !== Topups::PAYSTACK) {
            return false;
        }
        $checked = (new PaystackGateway())->verify($topup['reference']);
        if (!PaystackGateway::matches($topup, $checked)) {
            return false;
        }
        $topups = new Topups();
        $topups->markPaid($topup['id'], $topup['reference'], $this->userId());   // false here only when another call settled it a moment ago: it is paid either way

        return ($topups->find($topup['id'])['status'] ?? '') === Topups::PAID;
    }

    /** what the Paystack window needs, for a pending online request of this client (?pay=reference) */
    private function paymentToOpen(int $tenant): ?array
    {
        $reference = (string)($_GET['pay'] ?? '');
        $topup = $reference === '' ? null : (new Topups())->findByReference($reference);
        $gateway = new PaystackGateway();
        if ($topup === null || $topup['tenant'] !== $tenant || $topup['status'] !== Topups::PENDING || $topup['method'] !== Topups::PAYSTACK || !$gateway->enabled()) {
            return null;
        }
        $email = (new TenantAdmins())->emailOf($this->userId());
        if ($email === '') {
            return null;
        }

        return ['key' => $gateway->settings()['public'], 'email' => $email, 'amount' => (int)round($topup['price'] * 100), 'currency' => $topup['currency'], 'reference' => $topup['reference'],
            'done' => 'index.php?r=adm/knowledgeaccount/confirm&ref=' . rawurlencode($topup['reference'])];
    }

    /** the tenant of the signed-in administrator; the super administrator's look at a client changes nothing */
    private function ownTenant(): int
    {
        $tenant = Tenant::currentId();
        if ($tenant === null || UsageAccess::clientTenant() !== $tenant) {
            http_response_code(403);
            exit('Access denied.');
        }

        return $tenant;
    }

    private function home(string $message, string $extra = ''): string
    {
        return 'index.php?r=adm/knowledgeaccount/show' . ($message !== '' ? '&msg=' . $message : '') . $extra;
    }
}
