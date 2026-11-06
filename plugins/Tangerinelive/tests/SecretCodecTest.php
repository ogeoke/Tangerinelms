<?php

use PHPUnit\Framework\TestCase;

if (!defined('IN_TANGERINE365')) {
    define('IN_TANGERINE365', true);
}

require_once dirname(__DIR__, 3) . '/lib/Encryption/SSLEncryption.php';
require_once dirname(__DIR__) . '/Features/lib/SecretCodec.php';

use Plugin\Tangerinelive\Features\Lib\SecretCodec;

/**
 * SecretCodec wraps the LMS's existing SSLEncryption helper for provider
 * secrets (Phase 2 §4). These tests cover the round-trip and the "degrade
 * gracefully, don't fatal" behavior for empty/garbage input — not the
 * strength of the underlying cipher, which is SSLEncryption's own concern
 * (and is called out as a documented limitation, not re-implemented here).
 */
final class SecretCodecTest extends TestCase
{
    public function testEncryptDecryptRoundTrip(): void
    {
        $secrets = ['client_secret' => 'super-secret-value', 'sdk_secret' => 'another-one'];

        $encrypted = SecretCodec::encrypt($secrets);
        $this->assertNotSame('', $encrypted);
        $this->assertFalse(strpos($encrypted, 'super-secret-value'), 'encrypted output must not contain the plaintext secret');

        $decrypted = SecretCodec::decrypt($encrypted);
        $this->assertSame($secrets, $decrypted);
    }

    public function testEmptyArrayRoundTrips(): void
    {
        $encrypted = SecretCodec::encrypt([]);
        $this->assertSame([], SecretCodec::decrypt($encrypted));
    }

    public function testDecryptNullReturnsEmptyArray(): void
    {
        $this->assertSame([], SecretCodec::decrypt(null));
    }

    public function testDecryptEmptyStringReturnsEmptyArray(): void
    {
        $this->assertSame([], SecretCodec::decrypt(''));
    }

    public function testDecryptGarbageReturnsEmptyArrayNotFatal(): void
    {
        $this->assertSame([], SecretCodec::decrypt('this-is-not-encrypted-data'));
    }

    public function testMaskForDisplay(): void
    {
        $this->assertSame('********', SecretCodec::maskForDisplay('a-real-secret'));
        $this->assertSame('', SecretCodec::maskForDisplay(''));
    }
}
