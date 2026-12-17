<?php
/*
 * Web Push check against the configured database (CLI only; nothing is sent, its own rows are removed).
 *   docker exec -i tangerine-web php plugins/Webapp/tests/webpush_check.php
 */
PHP_SAPI === 'cli' or exit;
ob_start(); // the session may start late, and refuses to once anything was printed
const CORE = true;
const IN_TANGERINE365 = true;
const _deeppath_ = '';
chdir(dirname(__DIR__, 3));
$_SERVER['HTTP_HOST'] = $_SERVER['HTTP_HOST'] ?? 'localhost';
require dirname(__DIR__, 3) . '/base.php';
require _base_ . '/lib/lib.bootstrap.php';
Boot::init(BOOT_HOOKS);
require_once _plugins_ . '/Webapp/Features/lib/lib.webpush.php';
use Plugin\Webapp\WebPush;

$fail = 0;
function ok($c, $m) { global $fail; echo ($c ? 'PASS ' : 'FAIL ') . $m . "\n"; $fail |= !$c; }
$raw = static fn ($s) => base64_decode(strtr($s, '-_', '+/'));

// the example of RFC 8291, section 5
$p256dh = 'BCVxsr7N_eNgVRqvHtD0zTZsEc6-VV-JvLexhqUzORcxaOzi6-AYWXvTBHm4bjyPjs7Vd8pZGH6SRpkNtoIAiw4';
$auth = 'BTBZMqHH6r4Tts7J_aSIgg';
$senderPublic = $raw('BP4z9KsN6nGRTbVYI_c7VJSPQTBtkgcy27mlmlMoZIIgDll6e3vCYLocInmYWAmS6TlzAC8wEqKK6PBru3jl7A8');
$der = hex2bin('30770201010420') . $raw('yfWPiYE-n46HLnH0KqZOF1fJJU3MYrct3AELtAQ-oRw') . hex2bin('a00a06082a8648ce3d030107a144034200') . $senderPublic;
$sender = openssl_pkey_get_private("-----BEGIN EC PRIVATE KEY-----\n" . chunk_split(base64_encode($der), 64, "\n") . "-----END EC PRIVATE KEY-----\n");
$expected = 'DGv6ra1nlYgDCS1FRnbzlwAAEABBBP4z9KsN6nGRTbVYI_c7VJSPQTBtkgcy27mlmlMoZIIgDll6e3vCYLocInmYWAmS6TlzAC8wEqKK6PBru3jl7A_yl95bQpu6cVPTpK4Mqgkf1CXztLVBSt2Ks3oZwbuwXPXLWyouBWLVWGNWQexSgSxsj_Qulcy4a-fN';
ok(WebPush::encrypt('When I grow up, I want to be a watermelon', $p256dh, $auth, $sender, $raw('DGv6ra1nlYgDCS1FRnbzlw')) === $raw($expected), 'encryption matches the RFC 8291 example');

// only real push services, only real keys
$good = 'https://fcm.googleapis.com/fcm/send/abc:DEF-1_2';
ok(WebPush::validSubscription($good, $p256dh, $auth), 'Chrome endpoint accepted');
foreach (['http://fcm.googleapis.com/x', 'https://localhost/x', 'https://169.254.169.254/x', 'https://fcm.googleapis.com.evil.test/x', 'https://fcm.googleapis.com@evil.test/x', 'https://evil.test/.push.apple.com/x', "$good\n"] as $bad) {
    ok(!WebPush::validSubscription($bad, $p256dh, $auth), 'refused: ' . trim($bad));
}
ok(!WebPush::validSubscription($good, 'BAAA', $auth) && !WebPush::validSubscription($good, $p256dh, 'abc'), 'bad keys refused');

// devices
[$u, $u2] = [990000002, 990000003];
$count = static fn ($id) => (int) sql_fetch_row(sql_query("SELECT COUNT(*) FROM webapp_subscription WHERE id_user = $id"))[0];
$cleanup = static function () use ($u, $u2) { WebPush::forgetUser($u); WebPush::forgetUser($u2); };
$cleanup();
register_shutdown_function($cleanup);
ok(WebPush::subscribe($u, $good, $p256dh, $auth) === 'new' && WebPush::subscribe($u, $good, $p256dh, $auth) === 'known' && $count($u) === 1, 'same browser twice is one device');
WebPush::unsubscribe(hash('sha256', $good), $u2);
ok($count($u) === 1, 'another user cannot remove it');
ok(WebPush::subscribe($u2, $good, $p256dh, $auth) === 'new' && $count($u) === 0 && $count($u2) === 1, 'the browser moves to who turned it on last');
for ($i = 0; $i < 19; ++$i) { WebPush::subscribe($u2, $good . $i, $p256dh, $auth); }
ok(WebPush::subscribe($u2, $good . 'x', $p256dh, $auth) === 'full' && WebPush::subscribe($u2, $good, $p256dh, $auth) === 'known', 'limit of devices');

exit($fail);
