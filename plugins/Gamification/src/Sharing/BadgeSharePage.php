<?php

namespace Plugin\Gamification\Sharing;

use Plugin\Gamification\Infrastructure\Db;
use Plugin\Gamification\Infrastructure\TenantScope;

/**
 * The public page of a shared badge (share-badge.php?t=<token>): no sign-in, no LMS menus. It shows the badge, who
 * earned it, who issued it and when, and whether it is still valid, with the Open Graph / Twitter tags that make
 * LinkedIn, X, Facebook and WhatsApp show a preview card. The preview names the badge and the issuer, never the
 * learner (the post itself comes from them).
 *
 * The tenant comes only from the address the page is served on (its subdomain), or from o= on a single-domain
 * install - never from a session or cookie - so a link only works on its own tenant's address.
 */
final class BadgeSharePage
{
    /** Serves the page for the current request and ends it. */
    public static function serve(): void
    {
        $token = isset($_GET['t']) && is_string($_GET['t']) ? strtolower(trim($_GET['t'])) : '';
        $orgId = isset($_GET['o']) && is_string($_GET['o']) && ctype_digit($_GET['o']) ? (int)$_GET['o'] : 0;

        header('Content-Type: text/html; charset=utf-8');
        // a public page about a person: never cached (a stopped or revoked link must show so at once), never indexed
        header('Cache-Control: no-store, no-cache, must-revalidate, private');
        header('X-Robots-Tag: noindex, nofollow, noarchive');
        header('X-Content-Type-Options: nosniff');
        header("Content-Security-Policy: default-src 'none'; img-src 'self' https: http: data:; style-src 'unsafe-inline'; base-uri 'none'; form-action 'none'; frame-ancestors 'none'");

        $view = null;
        $service = null;
        try {
            if (preg_match(BadgeShareService::TOKEN_PATTERN, $token) && \PluginManager::is_plugin_active('Gamification')) {
                $service = new BadgeShareService(Db::system()->withScope(TenantScope::forTenant(self::tenantOfRequest($orgId))));
                $view = $service->publicView($token);
            }
        } catch (\Throwable $e) {
            error_log('[Gamification] shared badge page: ' . $e->getMessage());
            $view = null;
        }
        if ($view === null || $service === null) {
            http_response_code(404);
            echo self::notFound();
            exit;
        }

        $issuer = $service->issuer();
        $tenantId = self::tenantOfRequest($orgId);
        $images = BadgeShareImage::forTenant($tenantId);
        $base = rtrim(function_exists('getCurrentSiteUrl') ? getCurrentSiteUrl($tenantId) : \Tangerine365\lib\Get::site_url(), '/');
        $image = $images->ensure($view, $issuer) ? $base . '/' . trim(_folder_files_, '/') . $images->relativePath($view['token']) : null;
        echo self::page($view, $issuer, $service->url($view['token']), $image);
        exit;
    }

    /**
     * The tenant of the address: its subdomain; on a single-domain install, o= when it names a provisioned tenant.
     * Also used by the Open Badges endpoints (openbadges.php).
     */
    public static function tenantOfRequest(int $orgId): ?int
    {
        if (!function_exists('isCloudInstance') || !isCloudInstance()) {
            return null;
        }
        $subdomain = \TenantContext::getSubdomain();
        if ($subdomain) {
            $tenant = \TenantContext::getTenantBySubdomain($subdomain);
            return !empty($tenant['tenant_id']) ? (int)$tenant['tenant_id'] : null;
        }
        if ($orgId > 0 && function_exists('useSingleDomain') && useSingleDomain() && \TenantContext::getTenantByOrgId($orgId)) {
            return $orgId;
        }
        return null;
    }

    private static function page(array $v, string $issuer, string $url, ?string $image): string
    {
        $e = static fn(string $s): string => htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
        $earned = date('j F Y', strtotime($v['earned_at']) ?: time());
        $title = $v['badge'] . ' badge - ' . $issuer;
        $description = $v['revoked']
            ? 'This badge was issued by ' . $issuer . ' and has since been revoked.'
            : ($v['description'] !== '' ? $v['description'] : 'A badge issued by ' . $issuer . '.');
        $status = $v['revoked']
            ? '<p class="status status--revoked" role="status"><strong>Revoked</strong> This badge was issued but has since been revoked by ' . $e($issuer) . '. It is no longer valid.</p>'
            : '<p class="status status--valid" role="status"><strong>&#10003; Verified</strong> This badge was issued by ' . $e($issuer) . '.</p>';
        $og = '<meta property="og:type" content="website">'
            . '<meta property="og:site_name" content="' . $e($issuer) . '">'
            . '<meta property="og:title" content="' . $e($title . ($v['revoked'] ? ' (revoked)' : '')) . '">'
            . '<meta property="og:description" content="' . $e($description) . '">'
            . '<meta property="og:url" content="' . $e($url) . '">'
            . ($image ? '<meta property="og:image" content="' . $e($image) . '"><meta property="og:image:width" content="1200"><meta property="og:image:height" content="630">'
                . '<meta property="og:image:alt" content="' . $e($v['badge'] . ' badge from ' . $issuer) . '">' : '')
            . '<meta name="twitter:card" content="' . ($image ? 'summary_large_image' : 'summary') . '">'
            . '<meta name="twitter:title" content="' . $e($title) . '"><meta name="twitter:description" content="' . $e($description) . '">'
            . ($image ? '<meta name="twitter:image" content="' . $e($image) . '">' : '');

        return '<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">'
            . '<meta name="robots" content="noindex, nofollow"><title>' . $e($title) . '</title><link rel="canonical" href="' . $e($url) . '">' . $og
            . '<style>' . self::css() . '</style></head><body><main class="wrap">'
            . '<p class="issuer">' . $e($issuer) . '</p>'
            . '<article class="card">'
            . ($image ? '<img class="hero" src="' . $e($image) . '" width="1200" height="630" alt="' . $e($v['badge'] . ' badge') . '">' : '')
            . '<div class="body">' . ($image ? '' : '<p class="kicker">Badge earned</p>') . '<h1>' . $e($v['badge']) . '</h1>'
            . ($v['description'] !== '' ? '<p class="desc">' . $e($v['description']) . '</p>' : '')
            . $status
            . '<dl><div><dt>Awarded to</dt><dd>' . $e($v['learner']) . '</dd></div><div><dt>Issued by</dt><dd>' . $e($issuer) . '</dd></div>'
            . '<div><dt>Earned on</dt><dd>' . $e($earned) . '</dd></div>' . ($v['rarity'] !== '' ? '<div><dt>Rarity</dt><dd>' . $e($v['rarity']) . '</dd></div>' : '') . '</dl>'
            . '</div></article><p class="foot">This page confirms a badge issued through ' . $e($issuer) . '\'s learning platform.</p></main></body></html>';
    }

    private static function notFound(): string
    {
        return '<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">'
            . '<meta name="robots" content="noindex, nofollow"><title>Badge not available</title><style>' . self::css() . '</style></head><body><main class="wrap">'
            . '<article class="card"><div class="body"><h1>This badge link is not available</h1>'
            . '<p class="desc">The link may be mistyped, or the person who shared it has stopped sharing it.</p></div></article></main></body></html>';
    }

    private static function css(): string
    {
        return ':root{color-scheme:light dark;--bg:#f4f6f5;--card:#fff;--ink:#111827;--soft:#4b5563;--line:#e5e7eb;--ok:#15803d;--okbg:#ecfdf3;--no:#b91c1c;--nobg:#fef2f2}'
            . '@media (prefers-color-scheme:dark){:root{--bg:#0f1412;--card:#18201c;--ink:#f3f4f6;--soft:#c3c9c6;--line:#2c3631;--ok:#4ade80;--okbg:#12291b;--no:#f87171;--nobg:#2a1414}}'
            . '*{box-sizing:border-box}body{margin:0;background:var(--bg);color:var(--ink);font:16px/1.5 system-ui,-apple-system,"Segoe UI",Roboto,sans-serif}'
            . '.wrap{max-width:760px;margin:0 auto;padding:32px 16px 48px}.issuer{margin:0 0 16px;font-weight:700;color:var(--soft)}'
            . '.card{background:var(--card);border:1px solid var(--line);border-radius:16px;overflow:hidden}.hero{display:block;width:100%;height:auto}'
            . '.body{padding:24px 28px 28px}.kicker{margin:0;font-size:13px;font-weight:700;letter-spacing:.08em;text-transform:uppercase;color:var(--ok)}'
            . 'h1{margin:4px 0 8px;font-size:28px;line-height:1.25}.desc{margin:0 0 16px;color:var(--soft)}'
            . '.status{margin:0 0 20px;padding:12px 14px;border-radius:10px}.status strong{margin-right:6px}'
            . '.status--valid{background:var(--okbg);color:var(--ok)}.status--revoked{background:var(--nobg);color:var(--no)}'
            . 'dl{display:grid;grid-template-columns:repeat(auto-fit,minmax(160px,1fr));gap:12px 20px;margin:0}dt{font-size:13px;color:var(--soft)}dd{margin:2px 0 0;font-weight:600}'
            . '.foot{margin:16px 0 0;font-size:13px;color:var(--soft);text-align:center}';
    }
}
