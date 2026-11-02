<?php

namespace Plugin\Marketplace\Support;

/**
 * The settings of the free course library.
 *
 * On the client site (every site): where the library is and who we are, from config.php, the same way as the partner catalogue:
 *   $cfg['marketplace_free_endpoint'] = 'https://tangerine365.com/api/marketplace';
 *   $cfg['marketplace_free_siteID'] = '12';
 *   $cfg['marketplace_free_siteKey'] = '...';      // given by Zercom, shown once
 *   $cfg['marketplace_free_verify_ssl'] = true;    // only a test site with a self-signed certificate sets false
 * and one setting in the LMS (marketplace_auto_publish: a course that was added is opened to learners at once, on by default).
 *
 * On the Zercom site: marketplace_publisher (on) switches the "Free course library" screens and the library API on.
 */
final class Settings
{
    /** @var array|null name => value, for tests */
    public static $override = null;

    public static function get(string $name, string $default = ''): string
    {
        if (self::$override !== null) {
            return (string)(self::$override[$name] ?? $default);
        }
        try {
            return (string)\FormaLms\lib\Get::sett($name, $default);
        } catch (\Throwable $e) {
            return $default;
        }
    }

    private static function cfg(string $name, string $default = ''): string
    {
        if (self::$override !== null) {
            return (string)(self::$override['cfg:' . $name] ?? $default);
        }
        try {
            return (string)\FormaLms\lib\Get::cfg($name, $default);
        } catch (\Throwable $e) {
            return $default;
        }
    }

    public static function publisher(): bool
    {
        return in_array(strtolower(self::get('marketplace_publisher', 'off')), ['on', '1', 'true'], true);
    }

    /**
     * Whether the person looking may see and use the publishing screens (the free course library and the client sites): this site publishes and the person
     * is not the administrator of a tenant. A tenant administrator only ever sees the catalogue and the requests.
     */
    public static function canPublish(): bool
    {
        if (!self::publisher()) {
            return false;
        }
        if (self::$override !== null) {
            return empty(self::$override['tenant_user']);
        }
        try {
            $user = \FormaLms\lib\FormaUser::getCurrentUser();

            return !($user && $user->isTenantUser());
        } catch (\Throwable $e) {
            return false;
        }
    }

    public static function autoPublish(): bool
    {
        return in_array(strtolower(self::get('marketplace_auto_publish', 'on')), ['on', '1', 'true'], true);
    }

    /** The free library this site reads: ['endpoint' => ..., 'siteID' => ..., 'siteKey' => ..., 'verify' => bool]; endpoint is empty when it is not set up */
    public static function library(): array
    {
        return [
            'endpoint' => rtrim(self::cfg('marketplace_free_endpoint'), '/'),
            'siteID' => self::cfg('marketplace_free_siteID'),
            'siteKey' => self::cfg('marketplace_free_siteKey'),
            'verify' => !in_array(strtolower(self::cfg('marketplace_free_verify_ssl', '1')), ['0', 'false', 'off', ''], true),
        ];
    }

    public static function libraryConfigured(): bool
    {
        $l = self::library();

        return $l['endpoint'] !== '' && $l['siteID'] !== '' && $l['siteKey'] !== '';
    }
}
