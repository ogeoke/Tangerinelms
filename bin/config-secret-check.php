<?php

// Run: php bin/config-secret-check.php   (exits non-zero on failure)
PHP_SAPI === 'cli' || exit(1);

require __DIR__ . '/../lib/lib.configsecret.php';

$fail = static function (string $message): void {
    fwrite(STDERR, "FAIL: $message\n");
    exit(1);
};
$throws = static function (callable $fn): bool {
    try {
        $fn();
    } catch (RuntimeException $e) {
        return true;
    }

    return false;
};

$key = ConfigSecret::generateKey();
$other = ConfigSecret::generateKey();
$secret = 'p@ss"w\'ord $1 é';

$enc = ConfigSecret::encrypt($secret, $key);
ConfigSecret::isEncrypted($enc) || $fail('prefix');
strpos($enc, $secret) === false || $fail('plain text leaked');
ConfigSecret::decrypt($enc, $key) === $secret || $fail('round trip');
ConfigSecret::encrypt($secret, $key) !== $enc || $fail('iv must differ per call');
$throws(static fn () => ConfigSecret::decrypt($enc, $other)) || $fail('wrong key must fail');
$tampered = substr($enc, 0, -3) . (substr($enc, -3) === 'AAA' ? 'BBB' : 'AAA');
$throws(static fn () => ConfigSecret::decrypt($tampered, $key)) || $fail('tampering must fail');

putenv('CONFIG_ENCRYPTION_KEY=' . $key);
config_secret($enc) === $secret || $fail('config_secret with env key');
config_secret('plain') === 'plain' || $fail('plain values pass through');
putenv('CONFIG_ENCRYPTION_KEY');
putenv('CONFIG_KEY_FILE');
unset($_SERVER['CONFIG_ENCRYPTION_KEY'], $_ENV['CONFIG_ENCRYPTION_KEY'], $_SERVER['CONFIG_KEY_FILE'], $_ENV['CONFIG_KEY_FILE']);
$throws(static fn () => config_secret($enc)) || $fail('missing key must fail');

$file = tempnam(sys_get_temp_dir(), 'key');
file_put_contents($file, $key . "\n");
putenv('CONFIG_KEY_FILE=' . $file);
config_secret($enc) === $secret || $fail('key file');
putenv('CONFIG_KEY_FILE');
unset($_SERVER['CONFIG_KEY_FILE'], $_ENV['CONFIG_KEY_FILE']);
define('CONFIG_KEY_FILE', $file);
config_secret($enc) === $secret || $fail('key file named by constant');
unlink($file);

echo "ok\n";
