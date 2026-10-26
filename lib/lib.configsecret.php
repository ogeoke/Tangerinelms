<?php

/*
 * Encrypted values for config.php (and .env).
 *
 * A secret such as the database password is stored as "enc:v1:<base64>" and decrypted when config.php is loaded,
 * so every script that requires config.php still receives the plain value in memory. Plain values keep working.
 *
 * The encryption key is NOT stored in the config file. It is read, in this order, from:
 *   1. the CONFIG_ENCRYPTION_KEY environment variable (base64 of 32 random bytes)
 *   2. the file named by the CONFIG_KEY_FILE environment variable (same content), kept outside the web root
 *   3. the file named by a CONFIG_KEY_FILE constant, for servers that do not pass environment variables to PHP
 *      (define('CONFIG_KEY_FILE', 'E:/secrets/lms.key'); in config.php before the first config_secret() call)
 *
 * Create a key and encrypt values with: php bin/config-secret
 */
class ConfigSecret
{
    public const PREFIX = 'enc:v1:';

    private const CIPHER = 'aes-256-gcm';
    private const AAD = 'lms-config-v1';
    private const IV_LENGTH = 12;
    private const TAG_LENGTH = 16;

    public static function isEncrypted($value): bool
    {
        return is_string($value) && strpos($value, self::PREFIX) === 0;
    }

    /** Returns the value unchanged unless it is encrypted, in which case it is decrypted. */
    public static function resolve($value)
    {
        return self::isEncrypted($value) ? self::decrypt($value) : $value;
    }

    public static function generateKey(): string
    {
        return base64_encode(random_bytes(32));
    }

    public static function encrypt(string $plain, ?string $key = null): string
    {
        $key = self::rawKey($key);
        $iv = random_bytes(self::IV_LENGTH);
        $cipher = openssl_encrypt($plain, self::CIPHER, $key, OPENSSL_RAW_DATA, $iv, $tag, self::AAD, self::TAG_LENGTH);
        if ($cipher === false) {
            throw new RuntimeException('Config secret could not be encrypted.');
        }

        return self::PREFIX . base64_encode($iv . $tag . $cipher);
    }

    public static function decrypt(string $value, ?string $key = null): string
    {
        $key = self::rawKey($key);
        $blob = base64_decode(substr($value, strlen(self::PREFIX)), true);
        if ($blob === false || strlen($blob) <= self::IV_LENGTH + self::TAG_LENGTH) {
            throw new RuntimeException('Encrypted config value is malformed.');
        }
        $iv = substr($blob, 0, self::IV_LENGTH);
        $tag = substr($blob, self::IV_LENGTH, self::TAG_LENGTH);
        $plain = openssl_decrypt(substr($blob, self::IV_LENGTH + self::TAG_LENGTH), self::CIPHER, $key, OPENSSL_RAW_DATA, $iv, $tag, self::AAD);
        if ($plain === false) {
            throw new RuntimeException('Encrypted config value cannot be decrypted: wrong key or the value was changed.');
        }

        return $plain;
    }

    private static function rawKey(?string $encoded): string
    {
        $encoded = $encoded ?? self::loadKey();
        $key = base64_decode(trim($encoded), true);
        if ($key === false || strlen($key) !== 32) {
            throw new RuntimeException('The config encryption key must be base64 of exactly 32 bytes (php bin/config-secret genkey).');
        }

        return $key;
    }

    private static function loadKey(): string
    {
        $key = self::env('CONFIG_ENCRYPTION_KEY');
        if ($key !== '') {
            return $key;
        }

        $file = self::env('CONFIG_KEY_FILE');
        if ($file === '' && defined('CONFIG_KEY_FILE')) {
            $file = trim((string) constant('CONFIG_KEY_FILE'));
        }
        if ($file !== '') {
            $content = is_readable($file) ? file_get_contents($file) : false;
            if ($content === false || trim($content) === '') {
                throw new RuntimeException('The config key file named by CONFIG_KEY_FILE cannot be read.');
            }

            return $content;
        }

        throw new RuntimeException('Config values are encrypted but no key is set: define CONFIG_ENCRYPTION_KEY or CONFIG_KEY_FILE in the server environment, or define(\'CONFIG_KEY_FILE\', path) in config.php.');
    }

    private static function env(string $name): string
    {
        $value = getenv($name);
        if ($value === false || $value === '') {
            $value = $_SERVER[$name] ?? $_ENV[$name] ?? '';
        }

        return is_string($value) ? trim($value) : '';
    }
}

/** For config.php: $cfg['db_pass'] = config_secret('enc:v1:...'); */
function config_secret($value)
{
    return ConfigSecret::resolve($value);
}
