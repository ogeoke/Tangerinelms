<?php
/*
 * Checks of the Paystack / Flutterwave gateways (lib/Payments/Gateway.php) with a made-up gateway server: no money and no network.
 * Run: php tests/payment_gateways_test.php
 */
require __DIR__ . '/../lib/Payments/Gateway.php';

use FormaLms\lib\Payments\Gateway;

$failed = 0;
function check(string $name, bool $ok): void
{
    global $failed;
    echo ($ok ? 'ok   ' : 'FAIL ') . $name . "\n";
    $failed += $ok ? 0 : 1;
}

Gateway::$settings = ['paystack_enabled' => 'on', 'paystack_secret_key' => 'sk_test_abc', 'flutterwave_enabled' => 'on', 'flutterwave_secret_key' => 'FLWSECK_TEST-x',
    'flutterwave_secret_hash' => 'myhash123', 'flutterwave_currency' => 'ngn'];

check('both gateways are on', array_keys(Gateway::enabled()) === ['paystack', 'flutterwave']);
Gateway::$settings['paystack_secret_key'] = '';
check('a gateway without a key is not offered', array_keys(Gateway::enabled()) === ['flutterwave']);
Gateway::$settings['paystack_secret_key'] = 'sk_test_abc';
Gateway::$settings['paystack_enabled'] = 'off';
check('a gateway that is off is not offered', array_keys(Gateway::enabled()) === ['flutterwave']);
Gateway::$settings['paystack_enabled'] = 'on';
Gateway::$settings['paystack_currency'] = 'x';
check('currency: lower case is accepted, junk becomes NGN', Gateway::currency('flutterwave') === 'NGN' && Gateway::currency('paystack') === 'NGN');

$ref = Gateway::reference(42);
check('reference carries the order number', Gateway::transactionFromReference($ref) === 42);
check('a foreign reference is refused', Gateway::transactionFromReference('abc') === null && Gateway::transactionFromReference('LMS42') === null);
check('amount in kobo', Gateway::minor(15000.5) === 1500050 && Gateway::minor(0.1 + 0.2) === 30);

// ---- a made-up Paystack / Flutterwave server
$sent = [];
$server = ['pay_status' => 'success', 'pay_amount' => 1500000, 'pay_currency' => 'NGN', 'flw_status' => 'successful', 'flw_amount' => 15000, 'flw_currency' => 'NGN', 'flw_ref' => null, 'down' => false];
Gateway::$transport = function (string $method, string $url, array $headers, ?string $body) use (&$sent, &$server): array {
    $sent[] = [$method, $url, $headers, $body];
    if ($server['down']) {
        return [503, '{"message":"Service unavailable"}'];
    }
    if (strpos($url, 'api.paystack.co/transaction/initialize') !== false) {
        return [200, json_encode(['status' => true, 'data' => ['authorization_url' => 'https://checkout.paystack.com/abc', 'reference' => json_decode($body, true)['reference']]])];
    }
    if (strpos($url, 'api.paystack.co/transaction/verify/') !== false) {
        $r = urldecode(substr($url, strrpos($url, '/') + 1));
        return [200, json_encode(['status' => true, 'data' => ['status' => $server['pay_status'], 'amount' => $server['pay_amount'], 'currency' => $server['pay_currency'], 'reference' => $r]])];
    }
    if (strpos($url, 'api.flutterwave.com/v3/payments') !== false) {
        return [200, json_encode(['status' => 'success', 'data' => ['link' => 'https://checkout.flutterwave.com/v3/hosted/pay/xyz']])];
    }
    if (strpos($url, 'verify_by_reference') !== false) {
        parse_str((string) parse_url($url, PHP_URL_QUERY), $q);
        return [200, json_encode(['status' => 'success', 'data' => ['status' => $server['flw_status'], 'amount' => $server['flw_amount'], 'currency' => $server['flw_currency'], 'tx_ref' => $server['flw_ref'] ?? $q['tx_ref']]])];
    }
    return [404, '{}'];
};

$a = Gateway::start('paystack', 42, 15000.0, 'ada@example.com', 'Ada', 'https://lms.test/return');
$body = json_decode($sent[0][3], true);
check('paystack start: page address and kobo amount', $a['ok'] && $a['url'] === 'https://checkout.paystack.com/abc' && $body['amount'] === 1500000 && $body['currency'] === 'NGN' && $body['email'] === 'ada@example.com');
check('paystack start: the secret key travels in the header only', in_array('Authorization: Bearer sk_test_abc', $sent[0][2], true) && strpos($sent[0][3], 'sk_test') === false);
check('paystack start: reference matches the order', Gateway::transactionFromReference($a['reference']) === 42 && $body['reference'] === $a['reference']);
$b = Gateway::start('flutterwave', 42, 15000.0, 'ada@example.com', '', 'https://lms.test/return');
$body = json_decode($sent[1][3], true);
check('flutterwave start: page address, amount in naira, name falls back to e-mail', $b['ok'] && $body['amount'] == 15000 && $body['currency'] === 'NGN' && $body['customer']['name'] === 'ada@example.com');
check('nothing is started for an empty order or no e-mail', !Gateway::start('paystack', 42, 0, 'a@b.c', '', 'x')['ok'] && !Gateway::start('paystack', 42, 10, '', '', 'x')['ok']);
check('an unknown gateway is refused', !Gateway::start('stripe', 42, 10, 'a@b.c', '', 'x')['ok']);

$server['down'] = true;
$c = Gateway::start('paystack', 42, 15000.0, 'a@b.c', '', 'x');
check('gateway down: start fails with a readable message', !$c['ok'] && $c['error'] === 'Service unavailable');
$server['down'] = false;

// ---- verification
$ref = Gateway::reference(42);
check('paystack: paid in full', Gateway::verify('paystack', $ref, 15000.0) === ['ok' => true, 'paid' => true, 'error' => '']);
$server['pay_amount'] = 1000000;
check('paystack: paid too little is not paid', Gateway::verify('paystack', $ref, 15000.0)['paid'] === false);
$server['pay_amount'] = 1500000;
$server['pay_currency'] = 'USD';
check('paystack: wrong currency is not paid', Gateway::verify('paystack', $ref, 15000.0)['paid'] === false);
$server['pay_currency'] = 'NGN';
$server['pay_status'] = 'abandoned';
check('paystack: not successful is not paid', Gateway::verify('paystack', $ref, 15000.0)['paid'] === false);
$server['pay_status'] = 'success';
check('paystack: an order of zero is never "paid"', Gateway::verify('paystack', $ref, 0.0)['paid'] === false);
check('flutterwave: paid in full', Gateway::verify('flutterwave', $ref, 15000.0)['paid'] === true);
$server['flw_amount'] = 14999.99;
check('flutterwave: paid too little is not paid', Gateway::verify('flutterwave', $ref, 15000.0)['paid'] === false);
$server['flw_amount'] = 15000;
$server['flw_ref'] = 'someone-else';
check('flutterwave: the answer for another reference is not accepted', Gateway::verify('flutterwave', $ref, 15000.0)['paid'] === false);
$server['flw_ref'] = null;
$server['down'] = true;
$v = Gateway::verify('paystack', $ref, 15000.0);
check('gateway down: not paid, and the error is returned', $v['ok'] === false && $v['paid'] === false && $v['error'] !== '');
$server['down'] = false;
$before = count($sent);
$bad = Gateway::verify('paystack', 'LMS1x', 10.0);
check('a bad reference is never sent to the gateway', !$bad['paid'] && count($sent) === $before);

// ---- webhooks
$payload = json_encode(['event' => 'charge.success', 'data' => ['reference' => $ref]]);
$sig = hash_hmac('sha512', $payload, 'sk_test_abc');
check('paystack webhook: right signature', Gateway::webhookValid('paystack', $payload, ['X-Paystack-Signature' => $sig]));
check('paystack webhook: wrong or missing signature', !Gateway::webhookValid('paystack', $payload, ['x-paystack-signature' => 'abc']) && !Gateway::webhookValid('paystack', $payload, []));
check('paystack webhook: a changed body is refused', !Gateway::webhookValid('paystack', $payload . ' ', ['x-paystack-signature' => $sig]));
check('flutterwave webhook: right hash', Gateway::webhookValid('flutterwave', '{}', ['verif-hash' => 'myhash123']));
check('flutterwave webhook: wrong hash is refused', !Gateway::webhookValid('flutterwave', '{}', ['verif-hash' => 'nope']));
Gateway::$settings['flutterwave_secret_hash'] = '';
check('flutterwave webhook: refused when no secret hash is set', !Gateway::webhookValid('flutterwave', '{}', ['verif-hash' => '']));
check('webhook reference: only successful charges', Gateway::webhookReference('paystack', $payload) === $ref
    && Gateway::webhookReference('paystack', json_encode(['event' => 'charge.failed', 'data' => ['reference' => $ref]])) === ''
    && Gateway::webhookReference('flutterwave', json_encode(['event' => 'charge.completed', 'data' => ['tx_ref' => $ref]])) === $ref
    && Gateway::webhookReference('flutterwave', 'not json') === '');

echo $failed === 0 ? "\nall checks passed\n" : "\n$failed check(s) FAILED\n";
exit($failed === 0 ? 0 : 1);
