<?php

namespace Plugin\Gamification\OpenBadges;

use Plugin\Gamification\Infrastructure\Db;
use Plugin\Gamification\Infrastructure\TenantScope;
use Plugin\Gamification\Sharing\BadgeSharePage;

/**
 * The public Open Badges 3.0 documents of a tenant (openbadges.php), what verifiers and wallets fetch:
 *
 *   ?ob=issuer                     the issuer Profile
 *   ?ob=achievement&id=<badge id>  an Achievement
 *   ?ob=credential&id=<uuid>       a credential (JSON; &format=jwt for the signed VC-JWT)
 *   ?ob=status                     the Bitstring Status List credential (revocation)
 *   ?ob=revocations                the older 1EdTech-style revocation list (VC-JWTs issued before the status list)
 *   ?ob=jwks / ?ob=key&kid=<kid>   the signing keys (JWK set / one key: a JWK, or for the Ed25519 key of the
 *                                  Data Integrity proofs the Multikey document)
 *
 * No sign-in; readable from any origin (CORS), as verifiers run in browsers. The tenant comes only from the address
 * (BadgeSharePage::tenantOfRequest), and everything is 404 when the tenant has Open Badges off.
 */
final class OpenBadgesEndpoint
{
    public static function serve(): void
    {
        $get = static fn(string $k): string => isset($_GET[$k]) && is_string($_GET[$k]) ? trim($_GET[$k]) : '';
        $orgId = ctype_digit($get('o')) ? (int)$get('o') : 0;

        header('Access-Control-Allow-Origin: *');
        header('X-Content-Type-Options: nosniff');
        header('X-Robots-Tag: noindex, nofollow, noarchive');
        // a revocation must show at once: verifiers always get the current state
        header('Cache-Control: no-cache, must-revalidate');

        try {
            if (!\PluginManager::is_plugin_active('Gamification')) {
                self::send(404, ['error' => 'Not found']);
            }
            $service = new OpenBadgesService(Db::system()->withScope(TenantScope::forTenant(BadgeSharePage::tenantOfRequest($orgId))));
            if (!$service->enabled()) {
                self::send(404, ['error' => 'Not found']);
            }
            switch ($get('ob')) {
                case 'issuer':
                    self::send(200, $service->issuerProfile(true));
                    // no break: send() ends the request
                case 'achievement':
                    $doc = ctype_digit($get('id')) ? $service->achievement((int)$get('id'), true) : null;
                    self::send($doc ? 200 : 404, $doc ?? ['error' => 'Not found']);
                    // no break
                case 'credential':
                    $c = $service->publicCredential(strtolower($get('id')));
                    if ($c === null) {
                        self::send(404, ['error' => 'Not found']);
                    }
                    header('X-Credential-Status: ' . ($c['revoked'] ? 'revoked' : 'valid'));
                    if ($get('format') === 'jwt') {
                        http_response_code(200);
                        header('Content-Type: application/vc+jwt');
                        echo $c['jwt'];
                        exit;
                    }
                    self::send(200, $c['credential'], 'application/vc+ld+json');
                    // no break
                case 'status':
                    self::send(200, $service->statusList(), 'application/vc+ld+json');
                    // no break
                case 'revocations':
                    self::send(200, $service->revocationList());
                    // no break
                case 'jwks':
                    self::send(200, $service->jwks(), 'application/jwk-set+json');
                    // no break
                case 'key':
                    $jwk = $service->publicKey($get('kid'));
                    if ($jwk !== null && ($jwk['kty'] ?? '') === 'OKP') {
                        self::send(200, $service->multikeyDocument($jwk), 'application/ld+json');
                    }
                    self::send($jwk ? 200 : 404, $jwk ?? ['error' => 'Not found'], 'application/jwk+json');
                    // no break
                default:
                    self::send(404, ['error' => 'Not found']);
            }
        } catch (\Throwable $e) {
            error_log('[Gamification] Open Badges endpoint: ' . $e->getMessage());
            self::send(500, ['error' => 'Unavailable']);
        }
    }

    private static function send(int $status, array $body, string $type = 'application/json'): void
    {
        http_response_code($status);
        header('Content-Type: ' . $type . '; charset=utf-8');
        echo json_encode($body, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
        exit;
    }
}
