<?php

namespace FormaLms\lib\Payments;

/**
 * The online payment gateways of the course cart that are used in Nigeria and the rest of Africa: Paystack and Flutterwave (PayPal stays as it was).
 *
 * The flow is the same for both:
 *   1. the learner pays the cart: the order (the transaction) is made first, then start() asks the gateway for a payment page and the learner goes there;
 *   2. the gateway sends the learner back (and, a little later, calls our webhook): in both cases confirm() asks the gateway itself whether the payment
 *      was made, and for how much. What the browser or the webhook says is never trusted, only the answer of the gateway's own server.
 * The amount is always read from the order in our database, never from the page.
 *
 * Settings (Configuration > E-commerce): <gateway>_enabled (on/off), <gateway>_secret_key, <gateway>_currency (default NGN) and, for Flutterwave,
 * flutterwave_secret_hash (the "secret hash" typed in the Flutterwave dashboard for the webhook).
 */
final class Gateway
{
    public const PAYSTACK = 'paystack';
    public const FLUTTERWAVE = 'flutterwave';

    /** @var array|null name => value, for tests */
    public static $settings = null;

    /** @var callable|null function (string $method, string $url, array $headers, ?string $body): array [int $status, string $body], for tests */
    public static $transport = null;

    public static function all(): array
    {
        return [self::PAYSTACK => 'Paystack', self::FLUTTERWAVE => 'Flutterwave'];
    }

    private static function setting(string $name, string $default = ''): string
    {
        if (self::$settings !== null) {
            return (string) (self::$settings[$name] ?? $default);
        }

        return (string) \FormaLms\lib\Get::sett($name, $default);
    }

    /** The gateways the administrator has switched on and given a key: gateway => label */
    public static function enabled(): array
    {
        $on = [];
        foreach (self::all() as $gateway => $label) {
            if (self::isEnabled($gateway)) {
                $on[$gateway] = $label;
            }
        }

        return $on;
    }

    public static function isEnabled(string $gateway): bool
    {
        return isset(self::all()[$gateway])
            && strtolower(self::setting($gateway . '_enabled', 'off')) === 'on'
            && trim(self::setting($gateway . '_secret_key')) !== '';
    }

    public static function currency(string $gateway): string
    {
        $currency = strtoupper(trim(self::setting($gateway . '_currency', 'NGN')));

        return preg_match('/^[A-Z]{3}$/', $currency) ? $currency : 'NGN';
    }

    /** The reference of one payment attempt; it carries the order number so that the payment can be matched to its order. */
    public static function reference(int $transactionId): string
    {
        return 'LMS' . $transactionId . 'x' . bin2hex(random_bytes(5));
    }

    public static function transactionFromReference(string $reference): ?int
    {
        return preg_match('/^LMS(\d{1,10})x[0-9a-f]{10}$/', $reference, $m) ? (int) $m[1] : null;
    }

    /** Smallest unit of the currency (kobo, cent) as the gateways want it. */
    public static function minor(float $amount): int
    {
        return (int) round($amount * 100);
    }

    /**
     * Ask the gateway for a payment page.
     *
     * @return array ['ok' => bool, 'url' => string, 'reference' => string, 'error' => string]
     */
    public static function start(string $gateway, int $transactionId, float $amount, string $email, string $name, string $returnUrl): array
    {
        if (!self::isEnabled($gateway)) {
            return self::fail('This payment method is not available.');
        }
        if ($amount <= 0 || $email === '') {
            return self::fail('The order cannot be paid online.');
        }
        $reference = self::reference($transactionId);
        $currency = self::currency($gateway);
        $key = trim(self::setting($gateway . '_secret_key'));
        $headers = ['Authorization: Bearer ' . $key, 'Content-Type: application/json', 'Accept: application/json'];

        if ($gateway === self::PAYSTACK) {
            $body = ['email' => $email, 'amount' => self::minor($amount), 'currency' => $currency, 'reference' => $reference, 'callback_url' => $returnUrl,
                'metadata' => ['order' => $transactionId]];
            $answer = self::call('POST', 'https://api.paystack.co/transaction/initialize', $headers, json_encode($body));
            $url = $answer['json']['data']['authorization_url'] ?? '';
            $good = !empty($answer['json']['status']);
        } else {
            $body = ['tx_ref' => $reference, 'amount' => round($amount, 2), 'currency' => $currency, 'redirect_url' => $returnUrl,
                'customer' => ['email' => $email, 'name' => $name !== '' ? $name : $email], 'meta' => ['order' => $transactionId]];
            $answer = self::call('POST', 'https://api.flutterwave.com/v3/payments', $headers, json_encode($body));
            $url = $answer['json']['data']['link'] ?? '';
            $good = ($answer['json']['status'] ?? '') === 'success';
        }
        if (!$answer['ok'] || !$good || !is_string($url) || strpos($url, 'https://') !== 0) {
            return self::fail($answer['error'] !== '' ? $answer['error'] : 'The payment service did not give a payment page.');
        }

        return ['ok' => true, 'url' => $url, 'reference' => $reference, 'error' => ''];
    }

    /**
     * Ask the gateway whether the payment of this reference was made, and check amount and currency against the order.
     *
     * @return array ['ok' => bool (the gateway answered), 'paid' => bool (paid in full, in the right currency), 'error' => string]
     */
    public static function verify(string $gateway, string $reference, float $expectedAmount): array
    {
        if (!self::isEnabled($gateway) || self::transactionFromReference($reference) === null) {
            return ['ok' => false, 'paid' => false, 'error' => 'Unknown payment.'];
        }
        $headers = ['Authorization: Bearer ' . trim(self::setting($gateway . '_secret_key')), 'Accept: application/json'];
        if ($gateway === self::PAYSTACK) {
            $answer = self::call('GET', 'https://api.paystack.co/transaction/verify/' . rawurlencode($reference), $headers, null);
            $data = $answer['json']['data'] ?? [];
            $success = !empty($answer['json']['status']) && ($data['status'] ?? '') === 'success';
            $amount = (int) ($data['amount'] ?? 0);
            $paidMinor = $amount;
            $currency = strtoupper((string) ($data['currency'] ?? ''));
            $sameReference = ($data['reference'] ?? '') === $reference;
        } else {
            $answer = self::call('GET', 'https://api.flutterwave.com/v3/transactions/verify_by_reference?tx_ref=' . rawurlencode($reference), $headers, null);
            $data = $answer['json']['data'] ?? [];
            $success = ($answer['json']['status'] ?? '') === 'success' && strtolower((string) ($data['status'] ?? '')) === 'successful';
            $paidMinor = self::minor((float) ($data['amount'] ?? 0));
            $currency = strtoupper((string) ($data['currency'] ?? ''));
            $sameReference = ($data['tx_ref'] ?? '') === $reference;
        }
        if (!$answer['ok']) {
            return ['ok' => false, 'paid' => false, 'error' => $answer['error']];
        }
        $paid = $success && $sameReference && $currency === self::currency($gateway) && $paidMinor >= self::minor($expectedAmount) && $expectedAmount > 0;

        return ['ok' => true, 'paid' => $paid, 'error' => ''];
    }

    /**
     * Is this webhook call really from the gateway?
     *
     * Paystack signs the body (HMAC SHA-512 with the secret key, header x-paystack-signature); Flutterwave sends the secret hash typed in its dashboard
     * (header verif-hash).
     *
     * @param array $headers header name (any case) => value
     */
    public static function webhookValid(string $gateway, string $body, array $headers): bool
    {
        $headers = array_change_key_case($headers, CASE_LOWER);
        if ($gateway === self::PAYSTACK) {
            $key = trim(self::setting('paystack_secret_key'));
            $given = (string) ($headers['x-paystack-signature'] ?? '');

            return $key !== '' && $given !== '' && hash_equals(hash_hmac('sha512', $body, $key), strtolower($given));
        }
        if ($gateway === self::FLUTTERWAVE) {
            $hash = trim(self::setting('flutterwave_secret_hash'));
            $given = (string) ($headers['verif-hash'] ?? '');

            return $hash !== '' && $given !== '' && hash_equals($hash, $given);
        }

        return false;
    }

    /** The reference carried by a webhook body of this gateway ('' when there is none or the event is not a successful charge). */
    public static function webhookReference(string $gateway, string $body): string
    {
        $json = json_decode($body, true);
        if (!is_array($json)) {
            return '';
        }
        if ($gateway === self::PAYSTACK) {
            return ($json['event'] ?? '') === 'charge.success' ? (string) ($json['data']['reference'] ?? '') : '';
        }

        return ($json['event'] ?? '') === 'charge.completed' ? (string) ($json['data']['tx_ref'] ?? '') : '';
    }

    private static function fail(string $error): array
    {
        return ['ok' => false, 'url' => '', 'reference' => '', 'error' => $error];
    }

    /** @return array ['ok' => bool, 'json' => array, 'error' => string] */
    private static function call(string $method, string $url, array $headers, ?string $body): array
    {
        if (self::$transport !== null) {
            [$status, $text] = (self::$transport)($method, $url, $headers, $body);
        } else {
            $curl = curl_init($url);
            curl_setopt_array($curl, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 25, CURLOPT_CONNECTTIMEOUT => 10, CURLOPT_HTTPHEADER => $headers, CURLOPT_PROTOCOLS => CURLPROTO_HTTPS]);
            if ($method === 'POST') {
                curl_setopt($curl, CURLOPT_POST, true);
                curl_setopt($curl, CURLOPT_POSTFIELDS, (string) $body);
            }
            $text = curl_exec($curl);
            $status = (int) curl_getinfo($curl, CURLINFO_HTTP_CODE);
            $problem = curl_error($curl);
            curl_close($curl);
            if ($text === false) {
                return ['ok' => false, 'json' => [], 'error' => 'The payment service did not answer' . ($problem !== '' ? ' (' . $problem . ')' : '') . '.'];
            }
        }
        $json = json_decode((string) $text, true);
        if (!is_array($json)) {
            return ['ok' => false, 'json' => [], 'error' => 'The payment service gave an answer that cannot be read.'];
        }
        if ($status >= 400) {
            return ['ok' => false, 'json' => $json, 'error' => (string) ($json['message'] ?? 'The payment service refused the request.')];
        }

        return ['ok' => true, 'json' => $json, 'error' => ''];
    }
}
