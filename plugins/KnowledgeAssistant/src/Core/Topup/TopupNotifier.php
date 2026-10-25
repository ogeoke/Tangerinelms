<?php

namespace Plugin\KnowledgeAssistant\Core\Topup;

use Plugin\KnowledgeAssistant\Core\Limit\AllowanceNotifier;
use Plugin\KnowledgeAssistant\Core\Support\Settings;

/**
 * The e-mails about a top-up: the platform is told when a client asks (so a transfer or a purchase order can be checked) and when a payment arrives; the client's
 * administrators are told when their tokens were added or their request was turned down. Only the bundle, the reference and the figures are in them.
 */
class TopupNotifier
{
    public function notify(array $topup, string $event): void
    {
        $price = number_format($topup['price'], 2) . ' ' . $topup['currency'];
        $facts = "\n\nBundle: " . $topup['name'] . "\nTokens: " . number_format($topup['tokens']) . "\nPrice: " . $price . "\nPaid by: " . ($topup['method'] === Topups::PAYSTACK ? 'Paystack (online)' : 'bank transfer / purchase order')
            . "\nReference: " . $topup['reference'] . ($topup['po'] !== '' ? "\nPurchase order: " . $topup['po'] : '');
        $site = 'Tenant ' . $topup['tenant'];
        $platform = Settings::alertEmails();
        if ($event === 'requested' && $topup['method'] === Topups::TRANSFER) {
            $this->send($platform, 'AI top-up requested: ' . $site, $site . ' asked to buy AI tokens by bank transfer or purchase order. Check the payment, then mark it as paid on the Payments tab of AI Usage and Limits.' . $facts);
        } elseif ($event === 'paid') {
            $this->send($platform, 'AI top-up paid: ' . $site, $site . ' bought AI tokens; they were added to its credit.' . $facts);
            $this->send((new TenantAdmins())->emails($topup['tenant']), 'Your AI tokens were added', 'Thank you. Your payment was received and ' . number_format($topup['tokens']) . ' tokens were added to your account. They carry over until they are used.' . $facts);
        } elseif ($event === 'rejected') {
            $this->send((new TenantAdmins())->emails($topup['tenant']), 'Your request for AI tokens was not accepted', 'The request below was not accepted, so no tokens were added. If you have paid, please contact us with the reference.' . $facts);
        }
    }

    private function send(array $to, string $subject, string $body): void
    {
        if (!$to) {
            return;
        }
        try {
            if (AllowanceNotifier::$mailer !== null) {
                (AllowanceNotifier::$mailer)($to, $subject, $body);
            } else {
                \FormaLms\lib\Mailer\FormaMailer::getInstance()->SendMail($to, $subject, nl2br(htmlspecialchars($body, ENT_QUOTES, 'UTF-8')));
            }
        } catch (\Throwable $e) {
            // an e-mail that cannot be sent never undoes a payment
        }
    }
}
