<?php

namespace Plugin\Gamification\OpenBadges;

use Plugin\Gamification\Infrastructure\Db;
use Plugin\Gamification\Infrastructure\SqlValue;

/**
 * A tenant's Open Badges signing keys (table ob_keys): RSA 2048, used with RS256, the algorithm every Open Badges 3.0
 * verifier supports for VC-JWT. The first credential creates the tenant's key; it signs until it is retired, and
 * retired keys stay published (OpenBadgesService::jwks) so credentials they signed keep verifying.
 *
 * The private key is stored encrypted with sodium secretbox under a key that is not in the database: the config
 * encryption key (CONFIG_ENCRYPTION_KEY) when set, else one derived from the database settings in config.php - so a
 * copy of the database alone cannot sign. It is decrypted only to sign, and never leaves this class.
 */
final class KeyStore
{
    private const PREFIX = 'sbx1:';

    private Db $db;

    public function __construct(Db $db)
    {
        $this->db = $db;
    }

    /**
     * The key new credentials are signed with, created on first use.
     *
     * @return array{id: int, kid: string, jwk: array<string, string>}
     */
    public function active(): array
    {
        $row = $this->db->selectOne('SELECT id, kid, public_jwk FROM {ob_keys} WHERE {tenant} AND retired_at IS NULL ORDER BY id DESC');
        if ($row === null) {
            $this->create();
            $row = $this->db->selectOne('SELECT id, kid, public_jwk FROM {ob_keys} WHERE {tenant} AND retired_at IS NULL ORDER BY id DESC');
        }
        return ['id' => (int)$row['id'], 'kid' => (string)$row['kid'], 'jwk' => json_decode((string)$row['public_jwk'], true)];
    }

    /** @return list<array<string, string>> every published key of the tenant (active and retired), as JWKs */
    public function publicKeys(): array
    {
        return array_map(static fn($r) => json_decode((string)$r['public_jwk'], true),
            $this->db->select('SELECT public_jwk FROM {ob_keys} WHERE {tenant} ORDER BY id'));
    }

    /** @return array<string, string>|null one published key of the tenant */
    public function publicKey(string $kid): ?array
    {
        $row = $this->db->selectOne('SELECT public_jwk FROM {ob_keys} WHERE {tenant} AND kid = :k', ['k' => $kid]);
        return $row === null ? null : json_decode((string)$row['public_jwk'], true);
    }

    /** The private key (PEM) of one of the tenant's keys, to sign with. */
    public function privatePem(int $keyId): string
    {
        $row = $this->db->selectOne('SELECT private_key FROM {ob_keys} WHERE {tenant} AND id = :id', ['id' => $keyId]);
        if ($row === null) {
            throw new \RuntimeException('Signing key not found.');
        }
        return self::decrypt((string)$row['private_key']);
    }

    private function create(): void
    {
        $key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
        if ($key === false || !openssl_pkey_export($key, $pem)) {
            throw new \RuntimeException('Could not create a signing key (OpenSSL).');
        }
        $rsa = openssl_pkey_get_details($key)['rsa'];
        $kid = bin2hex(random_bytes(8));
        $jwk = ['kty' => 'RSA', 'use' => 'sig', 'alg' => 'RS256', 'kid' => $kid, 'n' => self::b64url($rsa['n']), 'e' => self::b64url($rsa['e'])];
        $this->db->insert('ob_keys', [
            'kid' => SqlValue::string($kid, 64),
            'algorithm' => SqlValue::string('RS256', 16),
            'public_jwk' => SqlValue::string(json_encode($jwk, JSON_UNESCAPED_SLASHES)),
            'private_key' => SqlValue::string(self::encrypt($pem)),
            'created_at' => SqlValue::dateTime(new \DateTimeImmutable('now', new \DateTimeZone('UTC'))),
        ]);
    }

    public static function b64url(string $bytes): string
    {
        return rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=');
    }

    private static function secret(): string
    {
        $material = (string)(\EnvUtil::getEnv('CONFIG_ENCRYPTION_KEY')
            ?: \Tangerine365\lib\Get::cfg('db_pass') . '|' . \Tangerine365\lib\Get::cfg('db_user') . '|' . \Tangerine365\lib\Get::cfg('db_name'));
        return sodium_crypto_generichash('gamification-ob-keys|' . $material, '', SODIUM_CRYPTO_SECRETBOX_KEYBYTES);
    }

    private static function encrypt(string $plain): string
    {
        $nonce = random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
        return self::PREFIX . base64_encode($nonce . sodium_crypto_secretbox($plain, $nonce, self::secret()));
    }

    private static function decrypt(string $stored): string
    {
        $raw = strpos($stored, self::PREFIX) === 0 ? base64_decode(substr($stored, strlen(self::PREFIX)), true) : false;
        $plain = $raw === false || strlen($raw) <= SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ? false
            : sodium_crypto_secretbox_open(substr($raw, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES), substr($raw, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES), self::secret());
        if ($plain === false) {
            throw new \RuntimeException('The signing key cannot be decrypted (was the config encryption key changed?).');
        }
        return $plain;
    }
}
