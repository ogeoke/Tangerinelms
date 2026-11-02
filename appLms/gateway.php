<?php

/*
 * The webhook of the online payment gateways (Paystack, Flutterwave), the counterpart of paypal.php.
 *
 * Address to give to the gateway (its dashboard, "Webhook URL"):
 *   https://<your LMS>/appLms/gateway.php?g=paystack
 *   https://<your LMS>/appLms/gateway.php?g=flutterwave
 *
 * The call is accepted only when it is signed by the gateway, and even then the payment is confirmed by asking the gateway itself
 * (CartLmsController::confirmGatewayPayment); the body of the call is only used to know which payment to ask about.
 */

define('IS_PAYPAL', true); // same bootstrap rules as the PayPal notification (no login, no redirects)
define('IN_FORMA', true);
define('_deeppath_', '../');
require dirname(__FILE__) . '/../base.php';

ob_start();

require _base_ . '/lib/lib.bootstrap.php';
Boot::init(CHECK_SYSTEM_STATUS);

$gateway = isset($_GET['g']) ? (string) $_GET['g'] : '';
$body = (string) file_get_contents('php://input');
$headers = [];
foreach ($_SERVER as $name => $value) {
    if (strpos($name, 'HTTP_') === 0) {
        $headers[str_replace('_', '-', strtolower(substr($name, 5)))] = (string) $value;
    }
}

$status = 400;
if (\FormaLms\lib\Payments\Gateway::webhookValid($gateway, $body, $headers)) {
    $status = 200;
    $reference = \FormaLms\lib\Payments\Gateway::webhookReference($gateway, $body);
    if ($reference !== '') {
        $cart = new CartLmsController();
        $cart->confirmGatewayPayment($gateway, $reference);
    }
}

ob_end_clean();
http_response_code($status);
Boot::finalize();
exit();
