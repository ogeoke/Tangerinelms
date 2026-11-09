<?php

namespace Plugin\KnowledgeAssistant\Core\Topup;

use Plugin\KnowledgeAssistant\Core\Support\SqlRepository;

/**
 * Paystack, as the LMS already has it set up for the subscriptions of the tenants (the Multitenancy payment settings hold the keys and the currency). A payment is
 * never believed because the browser says so: the server asks Paystack for the transaction by the reference it made itself, and the amount, the currency and the
 * reference must be the ones of the request it has on file.
 */
class PaystackGateway extends SqlRepository
{
    /** @var callable|null fn(string $url, array $headers): ?string (the answer text), for tests */
    public static $http = null;

    /** @return array enabled (bool), public (key), currency (code) */
    public function settings(): array
    {
        $row = $this->row('SELECT paystack_enabled, paystack_public_key, paystack_secret_key, currency_code FROM core_subscription_payment_settings LIMIT 1');
        if ($row === null) {
            return ['enabled' => false, 'public' => '', 'currency' => 'NGN'];
        }

        return [
            'enabled' => (int)($row['paystack_enabled'] ?? 0) === 1 && trim((string)($row['paystack_public_key'] ?? '')) !== '' && trim((string)($row['paystack_secret_key'] ?? '')) !== '',
            'public' => trim((string)($row['paystack_public_key'] ?? '')),
            'currency' => strtoupper(trim((string)($row['currency_code'] ?? 'NGN'))) ?: 'NGN',
        ];
    }

    public function enabled(): bool
    {
        return $this->settings()['enabled'];
    }

    /**
     * @return array ok (bool: Paystack says the payment succeeded), amount (the price paid, in the currency), currency, reference, paid_at, message
     */
    public function verify(string $reference): array
    {
        $none = ['ok' => false, 'amount' => 0.0, 'currency' => '', 'reference' => '', 'paid_at' => '', 'message' => 'The payment could not be checked.'];
        $row = $this->row('SELECT paystack_secret_key FROM core_subscription_payment_settings LIMIT 1');
        $secret = trim((string)($row['paystack_secret_key'] ?? ''));
        if ($secret === '' || !preg_match('/^[A-Za-z0-9_\-]{6,60}$/', $reference)) {
            return $none;
        }
        $headers = ['Authorization: Bearer ' . $secret, 'Cache-Control: no-cache'];
        $text = self::$http !== null ? (self::$http)('https://api.paystack.co/transaction/verify/' . rawurlencode($reference), $headers) : $this->get('https://api.paystack.co/transaction/verify/' . rawurlencode($reference), $headers);
        $data = is_string($text) ? json_decode($text, true) : null;
        if (!is_array($data)) {
            return $none;
        }
        $paid = !empty($data['status']) && is_array($data['data'] ?? null) && (string)($data['data']['status'] ?? '') === 'success';

        return [
            'ok' => $paid,
            'amount' => $paid ? round(((int)($data['data']['amount'] ?? 0)) / 100, 2) : 0.0,
            'currency' => $paid ? strtoupper((string)($data['data']['currency'] ?? '')) : '',
            'reference' => (string)($data['data']['reference'] ?? ''),
            'paid_at' => (string)($data['data']['paid_at'] ?? ''),
            'message' => $paid ? '' : (string)($data['message'] ?? $none['message']),
        ];
    }

    /** a payment may credit a request only when it is the request's own, in full */
    public static function matches(array $topup, array $checked): bool
    {
        return !empty($checked['ok'])
            && hash_equals($topup['reference'], (string)$checked['reference'])
            && abs((float)$checked['amount'] - (float)$topup['price']) < 0.005
            && strtoupper((string)$checked['currency']) === strtoupper($topup['currency']);
    }

    private function get(string $url, array $headers): ?string
    {
        if (!function_exists('curl_init')) {
            return null;
        }
        $ch = curl_init($url);
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_HTTPHEADER => $headers, CURLOPT_CONNECTTIMEOUT => 8, CURLOPT_TIMEOUT => 20, CURLOPT_FOLLOWLOCATION => false]);
        $answer = curl_exec($ch);
        curl_close($ch);

        return is_string($answer) ? $answer : null;
    }
}
