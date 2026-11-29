<?php

namespace Plugin\Gamification\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Plugin\Gamification\OpenBadges\OpenBadgesService;
use Plugin\Gamification\OpenBadges\PngBaker;

/** Open Badges 3.0 pieces with no database: PNG baking and the JWK -> PEM conversion used to verify credentials. */
final class OpenBadgesTest extends TestCase
{
    /** a 1x1 PNG */
    private const PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==';

    public static function setUpBeforeClass(): void
    {
        $vendor = dirname(__DIR__, 4) . '/vendor/autoload.php';
        if (!class_exists(\Firebase\JWT\JWT::class) && is_file($vendor)) {
            require_once $vendor;
        }
    }

    public function testACredentialIsBakedRightAfterTheHeaderAndReadBack(): void
    {
        $png = base64_decode(self::PNG);
        $baked = PngBaker::bake($png, 'header.payload.signature');
        $this->assertSame('header.payload.signature', PngBaker::extract($baked));
        $this->assertSame(substr($png, 0, 33), substr($baked, 0, 33), 'signature and IHDR untouched');
        $this->assertSame('iTXt', substr($baked, 37, 4), 'the credential chunk follows IHDR');
        $this->assertNull(PngBaker::extract($png));
        $this->assertNotFalse(@imagecreatefromstring($baked), 'still a valid image');
    }

    public function testBakingAgainReplacesTheCredentialAndChunksKeepValidCrcs(): void
    {
        $twice = PngBaker::bake(PngBaker::bake(base64_decode(self::PNG), 'first'), 'second');
        $this->assertSame('second', PngBaker::extract($twice));
        $this->assertSame(1, substr_count($twice, PngBaker::KEYWORD . "\0"), 'one credential, never two');
        for ($pos = 8; $pos < strlen($twice);) {
            $size = unpack('N', substr($twice, $pos, 4))[1];
            $type = substr($twice, $pos + 4, 4);
            $this->assertSame(crc32($type . substr($twice, $pos + 8, $size)), unpack('N', substr($twice, $pos + 8 + $size, 4))[1], "CRC of $type");
            $pos += 12 + $size;
        }
    }

    public function testNonPngInputIsRefused(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        PngBaker::bake('GIF89a', 'x');
    }

    public function testAPublishedJwkConvertsToTheSamePublicKey(): void
    {
        $key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
        $details = openssl_pkey_get_details($key);
        $b64 = static fn(string $b): string => rtrim(strtr(base64_encode($b), '+/', '-_'), '=');
        $pem = OpenBadgesService::pemOf(['kty' => 'RSA', 'n' => $b64($details['rsa']['n']), 'e' => $b64($details['rsa']['e'])]);
        $this->assertSame(trim($details['key']), trim($pem));

        openssl_pkey_export($key, $private);
        $jwt = \Firebase\JWT\JWT::encode(['a' => 1], $private, 'RS256');
        $this->assertSame(1, \Firebase\JWT\JWT::decode($jwt, new \Firebase\JWT\Key($pem, 'RS256'))->a, 'verifies with the converted key');
    }
}
