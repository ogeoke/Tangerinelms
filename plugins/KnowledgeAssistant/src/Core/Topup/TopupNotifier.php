<?php

namespace Plugin\KnowledgeAssistant\Core\Topup;

use Plugin\KnowledgeAssistant\Core\Support\AiEvents;
use Plugin\KnowledgeAssistant\Core\Support\Settings;

/**
 * The messages about a top-up, as events of the Event Manager: the platform is told when a client asks (so a transfer or a purchase order can be checked) and
 * when a payment arrives; the client's administrators are told when their tokens were added or their request was turned down. Only the bundle, the reference
 * and the figures are in them.
 */
class TopupNotifier
{
    public function notify(array $topup, string $event): void
    {
        $price = number_format($topup['price'], 2) . ' ' . $topup['currency'];
        $facts = ['Bundle: ' . $topup['name'], 'Tokens: ' . number_format($topup['tokens']), 'Price: ' . $price, 'Paid by: ' . ($topup['method'] === Topups::PAYSTACK ? 'Paystack (online)' : 'bank transfer / purchase order'),
            'Reference: ' . $topup['reference']];
        if ($topup['po'] !== '') {
            $facts[] = 'Purchase order: ' . $topup['po'];
        }
        $site = 'Tenant ' . $topup['tenant'];
        try {
            $platform = \PluginEventNotifier::godIds();
            $extra = Settings::alertEmails();
            $clients = \PluginEventNotifier::adminIds((int)$topup['tenant']);
            if ($event === 'requested' && $topup['method'] === Topups::TRANSFER) {
                AiEvents::send(AiEvents::PLATFORM, $platform, 'AI top-up requested: ' . $site, [$site . ' asked to buy AI tokens by bank transfer or purchase order. Check the payment, then mark it as paid on the Payments tab of AI Usage and Limits.'], $facts, $extra);
            } elseif ($event === 'paid') {
                AiEvents::send(AiEvents::PLATFORM, $platform, 'AI top-up paid: ' . $site, [$site . ' bought AI tokens; they were added to its credit.'], $facts, $extra);
                AiEvents::send(AiEvents::TOPUP_CLIENT, $clients, 'Your AI tokens were added', ['Thank you. Your payment was received and ' . number_format($topup['tokens']) . ' tokens were added to your account. They carry over until they are used.'], $facts);
            } elseif ($event === 'rejected') {
                AiEvents::send(AiEvents::TOPUP_CLIENT, $clients, 'Your request for AI tokens was not accepted', ['The request below was not accepted, so no tokens were added. If you have paid, please contact us with the reference.'], $facts);
            }
        } catch (\Throwable $e) {
            // a message that cannot be sent never undoes a payment
        }
    }
}
