<?php
// Run: php tests/mail_api_check.php  (no framework/DB needed; transport is mocked)
require __DIR__ . '/../lib/Mailer/Handlers/ApiHandler.php';
use FormaLms\lib\Mailer\Handlers\ApiHandler as A;

function t(bool $ok, string $m) { echo ($ok ? "ok   " : "FAIL ") . "$m\n"; if (!$ok) { $GLOBALS['f'] = 1; } }
$mk = function ($code, $err = '', &$calls = null) {
    return function ($u, $f) use ($code, $err, &$calls) { $calls[] = [$u, $f]; return [$code, $err]; };
};

// routing: instance decides, config only matters for non-1Gov
t(A::resolveDriver(true, 'smtp') === 'api', '1Gov instance + smtp config -> api');
t(A::resolveDriver(false, 'smtp') === 'smtp', 'non-1Gov keeps smtp');
t(A::resolveDriver(false, 'api') === 'api', 'non-1Gov explicit api kept');
t(A::resolveDriver(false, null) === 'smtp', 'default smtp');

// responses
$calls = [];
t((new A('http://x', 's', $mk(200, '', $calls)))->send('a@b.com', 'S', 'B') === null, '200 = success');
t($calls === [['http://x', ['sender' => 's', 'recipient' => 'a@b.com', 'subject' => 'S', 'body' => 'B']]] , 'one call, expected payload');
t((new A('http://x', 's', $mk(202)))->send('a@b.com', 'S', 'B') === null, '202 = success');
t(strpos((string) (new A('http://x', 's', $mk(401)))->send('a@b.com', 'S', 'B'), 'authentication') !== false, '401 reported as auth error');
t((new A('http://x', 's', $mk(500)))->send('a@b.com', 'S', 'B') === 'Mail API returned HTTP 500', '500 = failure');
t(strpos((string) (new A('http://x', 's', $mk(0, 'Operation timed out')))->send('a@b.com', 'S', 'B'), 'timed out') !== false, 'timeout = failure');
t((new A('', 's', $mk(200)))->send('a@b.com', 'S', 'B') !== null, 'missing url = failure, no silent fallback');
$calls = [];
t((new A('http://x', 's', $mk(200, '', $calls)))->send('not-an-email', 'S', 'B') !== null && !$calls, 'invalid recipient never hits API');
t(strpos((string) (new A('http://x', 's', $mk(500)))->send('a@b.com', 'S', 'SECRET-OTP-123'), 'SECRET') === false, 'errors never echo body');

exit(!empty($f) ? 1 : 0);
