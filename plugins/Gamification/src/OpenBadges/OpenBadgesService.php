<?php

namespace Plugin\Gamification\OpenBadges;

use Firebase\JWT\JWT;
use Firebase\JWT\Key;
use Plugin\Gamification\Catalog\BadgeOptions;
use Plugin\Gamification\Catalog\CatalogException;
use Plugin\Gamification\Infrastructure\Db;
use Plugin\Gamification\Infrastructure\SqlValue;
use Plugin\Gamification\Services\SettingsService;
use Plugin\Gamification\Sharing\BadgeShareImage;

/**
 * Open Badges 3.0 (1EdTech): an earned badge as a portable, verifiable credential.
 *
 *   Issuer      the tenant, as a Profile at openbadges.php?ob=issuer
 *   Achievement the badge, at openbadges.php?ob=achievement&id=<badge id>, with a generated square image
 *   Credential  an OpenBadgeCredential for the learner's latest grant of the badge, with two proofs (a verifier may
 *               use either): a VC-JWT (RS256; the header names the key - kid, dereferenceable at
 *               openbadges.php?ob=key - and carries it as a JWK), baked into the badge PNG; and the JSON form with an
 *               embedded Data Integrity proof (eddsa-rdfc-2022, DataIntegrity) by the tenant's Ed25519 key, whose
 *               Multikey is at openbadges.php?ob=key and listed under assertionMethod of the issuer Profile.
 *               Its id is openbadges.php?ob=credential&id=<uuid>. The learner is identified only by a salted
 *               SHA-256 hash of their e-mail (IdentityObject), never by name or address.
 *   Status      W3C Bitstring Status List (the status method Open Badges 3.0 verification checks): each credential
 *               has a BitstringStatusListEntry whose index is its ob_credentials id, in the tenant's
 *               BitstringStatusListCredential at openbadges.php?ob=status - signed with a Data Integrity proof, its bit
 *               set when the badge grant is revoked. (VC-JWTs issued before carry the older 1EdTechRevocationList
 *               entry, still served at openbadges.php?ob=revocations.)
 *
 * Every read and write is scoped to the Db's tenant; the public endpoints use the tenant of the address (see
 * BadgeSharePage::tenantOfRequest). Off unless the tenant turns it on (setting open_badges).
 */
final class OpenBadgesService
{
    public const CONTEXT = ['https://www.w3.org/ns/credentials/v2', 'https://purl.imsglobal.org/spec/ob/v3p0/context-3.0.3.json'];
    /** the smallest status list the Bitstring Status List spec allows (16 KB), for herd privacy */
    private const STATUS_LIST_BITS = 131072;
    public const UUID_PATTERN = '/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/';

    private Db $db;
    private SettingsService $settings;
    private KeyStore $keys;

    public function __construct(Db $db, ?SettingsService $settings = null)
    {
        $this->db = $db;
        $this->settings = $settings ?? new SettingsService($db);
        $this->keys = new KeyStore($db);
    }

    public function enabled(): bool
    {
        return (bool)$this->settings->get('enabled') && (bool)$this->settings->get('open_badges');
    }

    // ------------------------------------------------------------------ addresses

    /** A public Open Badges address of this tenant (on a single-domain install it also names the tenant: o=). */
    public function url(array $query): string
    {
        $tenantId = $this->db->scope()->tenantId();
        $base = rtrim(function_exists('getCurrentSiteUrl') ? getCurrentSiteUrl($tenantId) : \Tangerine365\lib\Get::site_url(), '/');
        if ($tenantId !== null && function_exists('useSingleDomain') && useSingleDomain()) {
            $query['o'] = $tenantId;
        }
        return $base . '/openbadges.php?' . http_build_query($query, '', '&', PHP_QUERY_RFC3986);
    }

    public function issuerName(): string
    {
        $tenantId = $this->db->scope()->tenantId();
        if ($tenantId !== null && class_exists('TenantContext')) {
            $title = trim((string)(\TenantContext::getTenantByOrgId($tenantId)['title'] ?? ''));
            if ($title !== '') {
                return $title;
            }
        }
        $name = trim((string)\Tangerine365\lib\Get::sett('page_title', ''));
        return $name !== '' ? $name : 'Tangerine365';
    }

    // ------------------------------------------------------------------ documents

    /**
     * The issuer Profile: embedded in credentials, and served at its id - then also the controller document of the
     * Data Integrity keys (assertionMethod), which verifiers check the proof's key against.
     */
    public function issuerProfile(bool $served = false): array
    {
        $tenantId = $this->db->scope()->tenantId();
        $site = rtrim(function_exists('getCurrentSiteUrl') ? getCurrentSiteUrl($tenantId) : \Tangerine365\lib\Get::site_url(), '/');
        $profile = ['id' => $this->url(['ob' => 'issuer']), 'type' => ['Profile'], 'name' => $this->issuerName(), 'url' => $site];
        if (!$served) {
            return $profile;
        }
        $context = self::CONTEXT;
        $context[] = ['assertionMethod' => ['@id' => 'https://w3id.org/security#assertionMethod', '@type' => '@id', '@container' => '@set']];
        $methods = array_map(fn(array $jwk): string => $this->keyUrl((string)$jwk['kid']), $this->keys->publicKeysOf(KeyStore::EDDSA));
        return ['@context' => $context] + $profile + ($methods ? ['assertionMethod' => $methods] : []);
    }

    /** The Achievement of a badge of this tenant, or null. */
    public function achievement(int $badgeId, bool $withContext = false): ?array
    {
        $b = $this->db->selectOne('SELECT id, name, description, rarity, icon, image_path, criteria_type FROM {badges} WHERE {tenant} AND id = :id', ['id' => $badgeId]);
        if ($b === null) {
            return null;
        }
        $description = trim((string)($b['description'] ?? ''));
        $issuer = $this->issuerName();
        $narrative = $description !== '' ? $description : 'Awarded by ' . $issuer . '.';
        if ($b['criteria_type'] === 'manual') {
            $narrative .= ' Awarded by an administrator of ' . $issuer . '.';
        }
        $out = ($withContext ? ['@context' => self::CONTEXT] : []) + [
            'id' => $this->url(['ob' => 'achievement', 'id' => (int)$b['id']]),
            'type' => ['Achievement'],
            'achievementType' => 'Badge',
            'name' => (string)$b['name'],
            'description' => $description !== '' ? $description : (string)$b['name'],
            'criteria' => ['narrative' => $narrative],
            'creator' => $this->issuerProfile(),
        ];
        $image = $this->emblemUrl((int)$b['id'], (string)$b['name'], (string)($b['rarity'] ?? ''), (string)($b['icon'] ?? ''), $b['image_path'] ?? null);
        if ($image !== null) {
            $out['image'] = ['id' => $image, 'type' => 'Image', 'caption' => (string)$b['name']];
        }
        return $out;
    }

    /** The JWK set of the tenant's signing keys (active and retired). */
    public function jwks(): array
    {
        return ['keys' => $this->keys->publicKeys()];
    }

    public function publicKey(string $kid): ?array
    {
        return preg_match('/^[0-9a-f]{16}$/', $kid) ? $this->keys->publicKey($kid) : null;
    }

    /** An Ed25519 key as the Multikey document a Data Integrity verifier dereferences (its verificationMethod). */
    public function multikeyDocument(array $jwk): array
    {
        return [
            '@context' => 'https://w3id.org/security/multikey/v1',
            'id' => $this->keyUrl((string)$jwk['kid']),
            'type' => 'Multikey',
            'controller' => $this->url(['ob' => 'issuer']),
            'publicKeyMultibase' => DataIntegrity::multikey(JWT::urlsafeB64Decode((string)$jwk['x'])),
        ];
    }

    /**
     * The tenant's Bitstring Status List credential (statusPurpose revocation): bit i is set when the credential with
     * ob_credentials id i was revoked. Signed with a Data Integrity proof by the tenant's Ed25519 key, dated now.
     */
    public function statusList(): array
    {
        $revoked = array_map(static fn($r) => (int)$r['id'], $this->db->select('SELECT c.id FROM {ob_credentials} c'
            . ' JOIN {user_badges} g ON g.id = c.user_badge_id AND {tenant:g} WHERE {tenant:c} AND g.revoked_at IS NOT NULL'));
        $max = (int)($this->db->selectOne('SELECT MAX(id) AS m FROM {ob_credentials} WHERE {tenant}')['m'] ?? 0);
        // ponytail: indexes are the global row ids, so a list shows issue order; random indexes need a column
        $bits = str_repeat("\0", max(self::STATUS_LIST_BITS, $max + 1 + 7) >> 3);
        foreach ($revoked as $i) {
            $bits[$i >> 3] = chr(ord($bits[$i >> 3]) | (0x80 >> ($i & 7))); // index 0 is the left-most bit
        }
        $now = gmdate('Y-m-d\TH:i:s\Z');
        $list = [
            '@context' => self::CONTEXT,
            'id' => $this->url(['ob' => 'status']),
            'type' => ['VerifiableCredential', 'BitstringStatusListCredential'],
            'issuer' => $this->issuerProfile(),
            'validFrom' => $now,
            'credentialSubject' => [
                'id' => $this->url(['ob' => 'status']) . '#list',
                'type' => 'BitstringStatusList',
                'statusPurpose' => 'revocation',
                'encodedList' => 'u' . KeyStore::b64url(gzencode($bits, 9)),
            ],
        ];
        $key = $this->keys->active(KeyStore::EDDSA);
        return DataIntegrity::sign($list, $this->keys->privateKey($key['id']), $this->keyUrl($key['kid']), $now);
    }

    /**
     * The older 1EdTech-style revocation list, which VC-JWTs issued before the Bitstring Status List point to: every
     * credential of the tenant whose badge grant was revoked. Its terms are defined inline, as no published context
     * defines them.
     */
    public function revocationList(): array
    {
        $rows = $this->db->select('SELECT c.credential_uuid, g.revoke_reason FROM {ob_credentials} c JOIN {user_badges} g ON g.id = c.user_badge_id AND {tenant:g}'
            . ' WHERE {tenant:c} AND g.revoked_at IS NOT NULL ORDER BY c.id');
        return [
            '@context' => [[
                '@vocab' => 'https://purl.imsglobal.org/spec/vcrl/v1p0/vocab#',
                'id' => '@id',
                'issuer' => ['@type' => '@id'],
            ]],
            'id' => $this->url(['ob' => 'revocations']),
            'issuer' => $this->url(['ob' => 'issuer']),
            'revokedCredentials' => array_map(fn($r) => ['id' => $this->url(['ob' => 'credential', 'id' => (string)$r['credential_uuid']]),
                'revocationReason' => trim((string)($r['revoke_reason'] ?? '')) !== '' ? (string)$r['revoke_reason'] : 'The badge was revoked.'], $rows),
        ];
    }

    /**
     * A credential's public view: its JSON (with its Data Integrity proof), the compact JWT and whether it is revoked;
     * null when unknown here.
     *
     * @return array{credential: array, jwt: string, revoked: bool}|null
     */
    public function publicCredential(string $uuid): ?array
    {
        if (!preg_match(self::UUID_PATTERN, $uuid)) {
            return null;
        }
        $r = $this->db->selectOne('SELECT c.id, c.jwt, g.revoked_at FROM {ob_credentials} c JOIN {user_badges} g ON g.id = c.user_badge_id AND {tenant:g}'
            . ' WHERE {tenant:c} AND c.credential_uuid = :u', ['u' => $uuid]);
        if ($r === null) {
            return null;
        }
        $jwt = (string)$r['jwt'];
        return ['credential' => $this->signedCredential($jwt, (int)$r['id']), 'jwt' => $jwt, 'revoked' => $r['revoked_at'] !== null];
    }

    /**
     * The credential of a VC-JWT as JSON with a Data Integrity proof by the tenant's active Ed25519 key, dated when the
     * credential was issued. Ed25519 signatures are deterministic, so it is the same document every time (until the
     * key is retired) and nothing needs storing. As this form is signed on its own, credentials issued before the
     * Bitstring Status List get its status entry here too (their VC-JWT keeps the older one).
     */
    public function signedCredential(string $jwt, int $credentialId): array
    {
        $payload = self::payload($jwt);
        $credential = ['@context' => self::CONTEXT] + ($payload['vc'] ?? []);
        $credential['credentialStatus'] = $this->statusEntry($credentialId);
        $key = $this->keys->active(KeyStore::EDDSA);
        $created = gmdate('Y-m-d\TH:i:s\Z', (int)($payload['iat'] ?? time()));
        return DataIntegrity::sign($credential, $this->keys->privateKey($key['id']), $this->keyUrl($key['kid']), $created);
    }

    // ------------------------------------------------------------------ issuing

    /**
     * The learner's credential for a badge they hold - their latest non-revoked grant - signed on first request and
     * kept; a newer grant of the badge gets a new credential.
     *
     * @return array{id: int, uuid: string, jwt: string, badge: string}
     * @throws CatalogException conflict when Open Badges are off, not found when the learner does not hold the badge
     */
    public function credentialFor(int $userId, int $badgeId): array
    {
        if (!$this->enabled()) {
            throw CatalogException::conflict('Open Badges are not available.');
        }
        $grant = $this->db->selectOne('SELECT g.id, g.awarded_at, b.name FROM {user_badges} g JOIN {badges} b ON b.id = g.badge_id AND {tenant:b}'
            . ' WHERE {tenant:g} AND g.user_id = :u AND g.badge_id = :b AND g.revoked_at IS NULL ORDER BY g.awarded_at DESC, g.id DESC', ['u' => $userId, 'b' => $badgeId]);
        if ($grant === null) {
            throw CatalogException::notFound('badge');
        }
        $existing = $this->db->selectOne('SELECT id, credential_uuid, jwt FROM {ob_credentials} WHERE {tenant} AND user_badge_id = :g', ['g' => (int)$grant['id']]);
        if ($existing !== null) {
            return ['id' => (int)$existing['id'], 'uuid' => (string)$existing['credential_uuid'], 'jwt' => (string)$existing['jwt'], 'badge' => (string)$grant['name']];
        }
        $user = $this->db->selectOne('SELECT email FROM {core_user} WHERE {tenant} AND idst = :u', ['u' => $userId]);
        $email = strtolower(trim((string)($user['email'] ?? '')));
        if ($email === '') {
            throw CatalogException::conflict('Your profile has no e-mail address, which an Open Badge needs to identify you.');
        }
        $achievement = $this->achievement($badgeId);
        $key = $this->keys->active();
        $uuid = self::uuid4();
        $issued = new \DateTimeImmutable((string)$grant['awarded_at'], new \DateTimeZone('UTC'));
        $now = new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
        $salt = bin2hex(random_bytes(8));
        $credential = [
            '@context' => self::CONTEXT,
            'id' => $this->url(['ob' => 'credential', 'id' => $uuid]),
            'type' => ['VerifiableCredential', 'OpenBadgeCredential'],
            'issuer' => $this->issuerProfile(),
            'validFrom' => $issued->format('Y-m-d\TH:i:s\Z'),
            'name' => (string)$grant['name'],
            'credentialSubject' => [
                'type' => ['AchievementSubject'],
                'identifier' => [[
                    'type' => 'IdentityObject', 'identityHash' => 'sha256$' . hash('sha256', $email . $salt),
                    'identityType' => 'emailAddress', 'hashed' => true, 'salt' => $salt,
                ]],
                'achievement' => $achievement,
            ],
        ];
        // the row first: its id is the credential's index in the status list, which the signature covers
        return $this->db->transaction(function () use ($credential, $uuid, $userId, $badgeId, $grant, $key, $issued, $now): array {
            $id = $this->db->insert('ob_credentials', [
                'credential_uuid' => SqlValue::string($uuid, 64),
                'user_id' => SqlValue::int($userId),
                'badge_id' => SqlValue::int($badgeId),
                'user_badge_id' => SqlValue::int((int)$grant['id']),
                'key_id' => SqlValue::int($key['id']),
                'issued_at' => SqlValue::dateTime($now),
                'jwt' => SqlValue::string(''),
            ]);
            $credential['credentialStatus'] = $this->statusEntry($id);
            $jwt = JWT::encode(
                ['iss' => $credential['issuer']['id'], 'jti' => $credential['id'], 'nbf' => $issued->getTimestamp(), 'iat' => $now->getTimestamp(), 'vc' => $credential],
                $this->keys->privateKey($key['id']), 'RS256', $this->keyUrl($key['kid']), ['typ' => 'JWT', 'jwk' => $key['jwk']]
            );
            $this->db->update('ob_credentials', ['jwt' => SqlValue::string($jwt)], 'id = :id', ['id' => $id]);
            return ['id' => $id, 'uuid' => $uuid, 'jwt' => $jwt, 'badge' => (string)$grant['name']];
        });
    }

    /** The badge's square image with the credential baked in (PNG), or null when the image cannot be made. */
    public function bakedPng(int $badgeId, string $jwt): ?string
    {
        $b = $this->db->selectOne('SELECT name, rarity, icon, image_path FROM {badges} WHERE {tenant} AND id = :id', ['id' => $badgeId]);
        if ($b === null) {
            return null;
        }
        $path = BadgeShareImage::forTenant($this->db->scope()->tenantId())->ensureEmblem($badgeId, (string)$b['name'], BadgeOptions::tone($b['rarity'] ?? null), (string)($b['icon'] ?? ''), $b['image_path'] ?? null);
        $png = $path === null ? false : @file_get_contents(_files_ . $path);
        return $png === false ? null : PngBaker::bake($png, $jwt);
    }

    /** Checks a credential JWT against the tenant's published key it names; true when the signature is valid. */
    public function verify(string $jwt): bool
    {
        $kid = (string)(self::header($jwt)['kid'] ?? '');
        parse_str((string)parse_url($kid, PHP_URL_QUERY), $q);
        $jwk = $this->publicKey((string)($q['kid'] ?? ''));
        if ($jwk === null) {
            return false;
        }
        try {
            JWT::decode($jwt, new Key(self::pemOf($jwk), 'RS256'));
            return true;
        } catch (\Throwable $e) {
            return false;
        }
    }

    // ------------------------------------------------------------------ helpers

    private function keyUrl(string $kid): string
    {
        return $this->url(['ob' => 'key', 'kid' => $kid]);
    }

    /** A credential's entry in the tenant's revocation status list (BitstringStatusListEntry). */
    private function statusEntry(int $credentialId): array
    {
        $list = $this->url(['ob' => 'status']);
        return ['id' => $list . '#' . $credentialId, 'type' => 'BitstringStatusListEntry', 'statusPurpose' => 'revocation',
            'statusListIndex' => (string)$credentialId, 'statusListCredential' => $list];
    }

    private function emblemUrl(int $badgeId, string $name, string $rarity, string $icon, ?string $imagePath): ?string
    {
        $tenantId = $this->db->scope()->tenantId();
        $path = BadgeShareImage::forTenant($tenantId)->ensureEmblem($badgeId, $name, BadgeOptions::tone($rarity !== '' ? $rarity : null), $icon, $imagePath);
        if ($path === null) {
            return null;
        }
        $base = rtrim(function_exists('getCurrentSiteUrl') ? getCurrentSiteUrl($tenantId) : \Tangerine365\lib\Get::site_url(), '/');
        return $base . '/' . trim(_folder_files_, '/') . $path;
    }

    public static function header(string $jwt): array
    {
        return json_decode(JWT::urlsafeB64Decode(explode('.', $jwt)[0] ?? ''), true) ?: [];
    }

    public static function payload(string $jwt): array
    {
        return json_decode(JWT::urlsafeB64Decode(explode('.', $jwt)[1] ?? ''), true) ?: [];
    }

    /** An RSA JWK as a PEM public key. */
    public static function pemOf(array $jwk): string
    {
        $len = static fn(int $n): string => $n < 128 ? chr($n) : (($b = ltrim(pack('N', $n), "\0")) === '' ? "\0" : chr(0x80 | strlen($b)) . $b);
        $int = static function (string $bytes) use ($len): string {
            $bytes = ltrim($bytes, "\0");
            if ($bytes === '' || ord($bytes[0]) > 0x7f) {
                $bytes = "\0" . $bytes;
            }
            return "\x02" . $len(strlen($bytes)) . $bytes;
        };
        $rsa = $int(JWT::urlsafeB64Decode($jwk['n'])) . $int(JWT::urlsafeB64Decode($jwk['e']));
        $rsa = "\x30" . $len(strlen($rsa)) . $rsa;
        $bits = "\x03" . $len(strlen($rsa) + 1) . "\0" . $rsa;
        $spki = "\x30\x0d\x06\x09\x2a\x86\x48\x86\xf7\x0d\x01\x01\x01\x05\x00" . $bits;
        $spki = "\x30" . $len(strlen($spki)) . $spki;
        return "-----BEGIN PUBLIC KEY-----\n" . chunk_split(base64_encode($spki), 64, "\n") . "-----END PUBLIC KEY-----\n";
    }

    private static function uuid4(): string
    {
        $b = random_bytes(16);
        $b[6] = chr(ord($b[6]) & 0x0f | 0x40);
        $b[8] = chr(ord($b[8]) & 0x3f | 0x80);
        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($b), 4));
    }
}
