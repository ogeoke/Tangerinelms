<?php

namespace Plugin\Gamification\Sharing;

use Plugin\Gamification\Catalog\BadgeOptions;
use Plugin\Gamification\Catalog\CatalogException;
use Plugin\Gamification\Infrastructure\Db;
use Plugin\Gamification\Infrastructure\SqlValue;
use Plugin\Gamification\Services\SettingsService;

/**
 * Badge sharing: a learner shares an earned badge as a public page (share-badge.php?t=<token>) that they can post on
 * LinkedIn, X, Facebook or WhatsApp.
 *
 *   - Off unless the tenant turns it on (setting badge_sharing): the page shows the learner's name.
 *   - One live link per learner and badge, made on the first share. It shows the learner's latest grant of the badge;
 *     a grant revoked later shows as revoked, it never disappears silently.
 *   - The token is 32 random bytes (64 hex characters), never an id: the page cannot be found by guessing.
 *   - Stopping sets stopped_at: the link stops working at once and its preview image is deleted. Sharing again makes a
 *     new token, so a link once stopped never comes back.
 *   - Turning the setting off makes every link of the tenant stop working (rows are kept, nothing is lost).
 *
 * Every read is scoped to the Db's tenant: the public page uses the tenant of the address it is served on, so one
 * tenant's address never shows another tenant's badge.
 */
final class BadgeShareService
{
    public const TOKEN_PATTERN = '/^[0-9a-f]{64}$/';

    private Db $db;
    private SettingsService $settings;

    public function __construct(Db $db, ?SettingsService $settings = null)
    {
        $this->db = $db;
        $this->settings = $settings ?? new SettingsService($db);
    }

    public function enabled(): bool
    {
        return (bool)$this->settings->get('enabled') && (bool)$this->settings->get('badge_sharing');
    }

    /** @return array<int, string> badge id => token of the learner's live links */
    public function liveTokens(int $userId): array
    {
        $out = [];
        foreach ($this->db->select('SELECT badge_id, token FROM {badge_shares} WHERE {tenant} AND user_id = :u AND stopped_at IS NULL', ['u' => $userId]) as $r) {
            $out[(int)$r['badge_id']] = (string)$r['token'];
        }
        return $out;
    }

    /**
     * The learner's live link for the badge, made on the first share.
     *
     * @throws CatalogException conflict when sharing is off, not found when the learner does not hold the badge
     */
    public function share(int $userId, int $badgeId): string
    {
        if (!$this->enabled()) {
            throw CatalogException::conflict('Badge sharing is not available.');
        }
        $grant = $this->db->selectOne('SELECT g.id FROM {user_badges} g JOIN {badges} b ON b.id = g.badge_id AND {tenant:b}'
            . ' WHERE {tenant:g} AND g.user_id = :u AND g.badge_id = :b AND g.revoked_at IS NULL ORDER BY g.awarded_at DESC, g.id DESC', ['u' => $userId, 'b' => $badgeId]);
        if ($grant === null) {
            throw CatalogException::notFound('badge');
        }
        return $this->db->transaction(function () use ($userId, $badgeId, $grant): string {
            $live = $this->db->selectForUpdate('SELECT id, token FROM {badge_shares} s {lock} WHERE {tenant:s} AND s.user_id = :u AND s.badge_id = :b AND s.stopped_at IS NULL', ['u' => $userId, 'b' => $badgeId]);
            if ($live !== []) {
                // a newer grant of the same badge: the page shows the latest one
                $this->db->update('badge_shares', ['user_badge_id' => SqlValue::int((int)$grant['id'])], 'id = :id', ['id' => (int)$live[0]['id']]);
                return (string)$live[0]['token'];
            }
            $token = bin2hex(random_bytes(32));
            $this->db->insert('badge_shares', [
                'user_id' => SqlValue::int($userId),
                'badge_id' => SqlValue::int($badgeId),
                'user_badge_id' => SqlValue::int((int)$grant['id']),
                'token' => SqlValue::string($token, 64),
                'created_at' => SqlValue::dateTime(new \DateTimeImmutable('now', new \DateTimeZone('UTC'))),
            ]);
            return $token;
        });
    }

    /** Stops the learner's live link for the badge (nothing to do when there is none). */
    public function stop(int $userId, int $badgeId): void
    {
        $tokens = array_column($this->db->select('SELECT token FROM {badge_shares} WHERE {tenant} AND user_id = :u AND badge_id = :b AND stopped_at IS NULL', ['u' => $userId, 'b' => $badgeId]), 'token');
        $this->db->update('badge_shares', ['stopped_at' => SqlValue::dateTime(new \DateTimeImmutable('now', new \DateTimeZone('UTC')))],
            'user_id = :u AND badge_id = :b AND stopped_at IS NULL', ['u' => $userId, 'b' => $badgeId]);
        $images = BadgeShareImage::forTenant($this->db->scope()->tenantId());
        foreach ($tokens as $token) {
            $images->remove((string)$token);
        }
    }

    /**
     * What the public page shows for a live link, or null (unknown or stopped link, or sharing turned off).
     *
     * @return array{token: string, learner: string, badge: string, description: string, rarity: string, tone: string,
     *               icon: string, image_path: ?string, earned_at: string, revoked: bool}|null
     */
    public function publicView(string $token): ?array
    {
        if (!preg_match(self::TOKEN_PATTERN, $token) || !$this->enabled()) {
            return null;
        }
        $r = $this->db->selectOne('SELECT s.token, s.user_id, g.awarded_at, g.revoked_at, b.name, b.description, b.icon, b.rarity, b.image_path'
            . ' FROM {badge_shares} s JOIN {user_badges} g ON g.id = s.user_badge_id AND {tenant:g} JOIN {badges} b ON b.id = s.badge_id AND {tenant:b}'
            . ' WHERE {tenant:s} AND s.token = :t AND s.stopped_at IS NULL', ['t' => $token]);
        if ($r === null) {
            return null;
        }
        $user = $this->db->selectOne('SELECT firstname, lastname FROM {core_user} WHERE {tenant} AND idst = :u', ['u' => (int)$r['user_id']]);
        $learner = trim(($user['firstname'] ?? '') . ' ' . ($user['lastname'] ?? ''));
        return [
            'token' => (string)$r['token'],
            'learner' => $learner !== '' ? $learner : 'A learner',
            'badge' => (string)$r['name'],
            'description' => (string)($r['description'] ?? ''),
            'rarity' => (string)($r['rarity'] ?? ''),
            'tone' => BadgeOptions::tone($r['rarity'] ?? null),
            'icon' => (string)($r['icon'] ?: 'award'),
            'image_path' => $r['image_path'] !== null && $r['image_path'] !== '' ? (string)$r['image_path'] : null,
            'earned_at' => substr((string)$r['awarded_at'], 0, 10),
            'revoked' => $r['revoked_at'] !== null,
        ];
    }

    /** The issuer shown with a badge: the tenant's name, else the platform's page title. */
    public function issuer(): string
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

    /**
     * The public address of a link, on the tenant's own address. On a single-domain install every tenant shares one
     * address, so the link also names the tenant (o=), and the page uses it.
     */
    public function url(string $token): string
    {
        $tenantId = $this->db->scope()->tenantId();
        $base = function_exists('getCurrentSiteUrl') ? getCurrentSiteUrl($tenantId) : \Tangerine365\lib\Get::site_url();
        $single = $tenantId !== null && function_exists('useSingleDomain') && useSingleDomain();
        return rtrim($base, '/') . '/share-badge.php?t=' . $token . ($single ? '&o=' . $tenantId : '');
    }

    /**
     * The share targets for a link: each network's own share address, prefilled.
     *
     * @return array<string, string>
     */
    public static function targets(string $url, string $badge, string $issuer, string $earnedAt): array
    {
        $text = 'I earned the "' . $badge . '" badge from ' . $issuer . '.';
        $time = strtotime($earnedAt) ?: time();
        return [
            'linkedin' => 'https://www.linkedin.com/sharing/share-offsite/?url=' . rawurlencode($url),
            'linkedin_profile' => 'https://www.linkedin.com/profile/add?' . http_build_query([
                'startTask' => 'CERTIFICATION_NAME', 'name' => $badge, 'organizationName' => $issuer,
                'issueYear' => (int)date('Y', $time), 'issueMonth' => (int)date('n', $time), 'certUrl' => $url,
            ], '', '&', PHP_QUERY_RFC3986),
            'x' => 'https://twitter.com/intent/tweet?' . http_build_query(['text' => $text, 'url' => $url], '', '&', PHP_QUERY_RFC3986),
            'facebook' => 'https://www.facebook.com/sharer/sharer.php?u=' . rawurlencode($url),
            'whatsapp' => 'https://wa.me/?text=' . rawurlencode($text . ' ' . $url),
        ];
    }
}
