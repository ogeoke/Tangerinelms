<?php
// Run: php tests/support_request_check.php  (no framework/DB needed)
define('IN_TANGERINE365', true);
require __DIR__ . '/../lib/lib.utils.php';

function t(bool $ok, string $m) { echo ($ok ? 'ok   ' : 'FAIL ') . "$m\n"; if (!$ok) { $GLOBALS['f'] = 1; } }
$error = static fn ($msg, $email = 'a@b.com') => Validator::supportRequestError(['Username' => 'joe', 'Message' => $msg], $email);

t($error('I cannot log in') === null, 'complete request passes');
t($error('Ẹ káàárọ̀, ẹ jọ̀ọ́') === null, 'non-ASCII message passes');
foreach (['missing' => null, 'empty' => '', 'spaces' => " \r\n\t", 'line breaks' => "<br />\n<br />", 'nbsp' => '&nbsp;', 'zero width' => "\u{200B}", 'array' => ['x']] as $name => $value) {
    t($error($value) === 'Message is required', "$name message refused");
}
t(Validator::supportRequestError(['Username' => '', 'Message' => 'help'], 'a@b.com') !== null, 'blank username refused');
t($error('help', '') !== null, 'blank email refused');
t($error('help', 'nope') !== null, 'invalid email refused');
t($error('help', null) === null, 'email not asked for is not checked');

exit(!empty($f) ? 1 : 0);
