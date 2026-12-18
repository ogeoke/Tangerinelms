<?php

/*
 * Web Push: the devices that asked for notifications, and sending to them.
 *
 * Messages are encrypted for the device (RFC 8291, aes128gcm) and signed with this site's key (VAPID, RFC 8292), so the
 * browser vendor's push service that carries them cannot read them.
 */

namespace Plugin\Webapp;

defined('IN_TANGERINE365') or exit('Direct access is forbidden.');

class WebPush
{
    private const MAX_DEVICES = 20;
    private const PARALLEL = 50;

    /** The push services of Chrome/Edge/Android, Firefox, Safari and Windows. The server posts to no other address. */
    private const SERVICES = '#^https://(fcm\.googleapis\.com|[a-z0-9.-]+\.push\.services\.mozilla\.com|[a-z0-9.-]+\.push\.apple\.com|[a-z0-9.-]+\.notify\.windows\.com)/[\w.~:/?&=%+-]+$#D';

    /** whom a push service can contact if this software misbehaves */
    private const CONTACT = 'https://tangerine365.com';

    /** DER header of a P-256 public key, followed by its 65-byte point */
    private const P256_HEADER = '3059301306072a8648ce3d020106082a8648ce3d030107034200';

    private static array $queue = [];

    // ------------------------------------------------------------ devices

    public static function validSubscription(string $endpoint, string $p256dh, string $auth): bool
    {
        $point = self::unb64($p256dh);

        return strlen($endpoint) <= 2048 && preg_match(self::SERVICES, $endpoint) === 1
            && strlen($point) === 65 && $point[0] === "\x04" && openssl_pkey_get_public(self::publicPem($point)) !== false
            && strlen(self::unb64($auth)) === 16;
    }

    /** @return string new, known (already this user's device), full or failed */
    public static function subscribe(int $idUser, string $endpoint, string $p256dh, string $auth): string
    {
        $hash = hash('sha256', $endpoint);
        $mine = self::rows("SELECT endpoint_hash FROM webapp_subscription WHERE id_user = $idUser");
        $known = in_array($hash, array_column($mine, 'endpoint_hash'), true);
        if (!$known && count($mine) >= self::MAX_DEVICES) {
            return 'full';
        }
        // a browser belongs to whoever turned notifications on there last
        self::unsubscribe($hash);
        $ok = sql_query('INSERT INTO webapp_subscription (id_user, endpoint_hash, endpoint, p256dh, auth, created_at) VALUES ('
            . $idUser . ", '$hash', '" . sql_escape_string($endpoint) . "', '" . sql_escape_string($p256dh) . "', '" . sql_escape_string($auth) . "', '" . date('Y-m-d H:i:s') . "')");

        return $ok ? ($known ? 'known' : 'new') : 'failed';
    }

    public static function unsubscribe(string $hash, ?int $idUser = null): void
    {
        if (preg_match('/^[0-9a-f]{64}$/D', $hash)) {
            sql_query("DELETE FROM webapp_subscription WHERE endpoint_hash = '$hash'" . ($idUser === null ? '' : " AND id_user = $idUser"));
        }
    }

    public static function forgetUser(int $idUser): void
    {
        sql_query("DELETE FROM webapp_subscription WHERE id_user = $idUser");
    }

    // ------------------------------------------------------------ sending

    /**
     * Queues a notification for every device of these users. The queue is sent when the request or cron run ends.
     * ponytail: lost if the process dies first (the email still goes out); use a queue table if push must be guaranteed.
     *
     * @param string $path page to open, relative to the site root
     */
    public static function notify(array $users, string $title, string $body, string $path): void
    {
        $message = json_encode([
            'title' => self::text($title, 80),
            'body' => self::text($body, 300),
            'url' => $path,
        ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);

        foreach (array_chunk(array_unique(array_filter(array_map('intval', $users))), 500) as $ids) {
            foreach (self::rows('SELECT endpoint_hash, endpoint, p256dh, auth FROM webapp_subscription WHERE id_user IN (' . implode(',', $ids) . ')') as $device) {
                if (!self::$queue) {
                    register_shutdown_function([self::class, 'flush']);
                }
                self::$queue[] = [$device, $message];
            }
        }
    }

    /** @return array<string, int> HTTP status by endpoint hash (0: the push service was not reached) */
    public static function flush(): array
    {
        $queue = self::$queue;
        self::$queue = [];
        $results = [];
        try {
            $key = self::key();
            foreach (array_chunk($queue, self::PARALLEL) as $batch) {
                $sent = self::post($batch, $key);
                $results = $sent + $results;
                if (!array_filter($sent)) {
                    error_log('Webapp: no push service could be reached, ' . count($queue) . ' notification(s) in this run');
                    break; // no internet access from this server: do not wait for every batch to time out
                }
            }
        } catch (\Throwable $e) {
            error_log('Webapp: push failed: ' . $e->getMessage());
        }

        return $results;
    }

    private static function post(array $batch, array $key): array
    {
        $multi = curl_multi_init();
        $handles = [];
        $tokens = [];
        foreach ($batch as [$device, $message]) {
            $origin = 'https://' . parse_url($device['endpoint'], PHP_URL_HOST);
            $tokens[$origin] ??= \Firebase\JWT\JWT::encode(['aud' => $origin, 'exp' => time() + 43200, 'sub' => self::CONTACT], $key['private'], 'ES256');
            $curl = curl_init($device['endpoint']);
            curl_setopt_array($curl, [
                CURLOPT_POST => true,
                CURLOPT_POSTFIELDS => self::encrypt($message, $device['p256dh'], $device['auth']),
                CURLOPT_HTTPHEADER => [
                    'Content-Type: application/octet-stream', 'Content-Encoding: aes128gcm', 'TTL: 86400',
                    'Authorization: vapid t=' . $tokens[$origin] . ', k=' . $key['public'],
                ],
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_FOLLOWLOCATION => false,
                CURLOPT_CONNECTTIMEOUT => 3,
                CURLOPT_TIMEOUT => 10,
            ]);
            curl_multi_add_handle($multi, $curl);
            $handles[] = [$device['endpoint_hash'], $curl];
        }
        do {
            $state = curl_multi_exec($multi, $running);
            if ($running) {
                curl_multi_select($multi, 1);
            }
        } while ($running && $state === CURLM_OK);

        $results = [];
        foreach ($handles as [$hash, $curl]) {
            $status = (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
            $results[$hash] = $status;
            if ($status === 404 || $status === 410) { // the device turned notifications off or is gone
                self::unsubscribe($hash);
            } elseif ($status >= 400) {
                error_log('Webapp: push service answered ' . $status . ': ' . substr((string) curl_multi_getcontent($curl), 0, 200));
            }
            curl_multi_remove_handle($multi, $curl);
        }
        curl_multi_close($multi);

        return $results;
    }

    /** RFC 8291. $sender and $salt are only given by the test, which checks the example of the RFC. */
    public static function encrypt(string $message, string $p256dh, string $auth, $sender = null, ?string $salt = null): string
    {
        $device = self::unb64($p256dh);
        $sender = $sender ?? self::newKey();
        $salt = $salt ?? random_bytes(16);
        $point = self::point($sender);
        $shared = openssl_pkey_derive(self::publicPem($device), $sender, 32);
        if ($shared === false) {
            throw new \RuntimeException('no shared secret (OpenSSL)');
        }
        $secret = hash_hkdf('sha256', $shared, 32, "WebPush: info\0" . $device . $point, self::unb64($auth));
        $contentKey = hash_hkdf('sha256', $secret, 16, "Content-Encoding: aes128gcm\0", $salt);
        $nonce = hash_hkdf('sha256', $secret, 12, "Content-Encoding: nonce\0", $salt);
        $cipher = openssl_encrypt($message . "\x02", 'aes-128-gcm', $contentKey, OPENSSL_RAW_DATA, $nonce, $tag);

        return $salt . pack('N', 4096) . chr(65) . $point . $cipher . $tag;
    }

    // ------------------------------------------------------------ this site's key

    /** Created once: devices are tied to it. The private key is encrypted when a config encryption key is set. */
    public static function createKey(): void
    {
        if (self::rows('SELECT id FROM webapp_key WHERE id = 1')) {
            return;
        }
        $key = self::newKey();
        openssl_pkey_export($key, $private);
        require_once _base_ . '/lib/lib.configsecret.php';
        try {
            $private = \ConfigSecret::encrypt($private);
        } catch (\RuntimeException $e) {
            // no config encryption key on this server
        }
        sql_query("INSERT INTO webapp_key (id, public_key, private_key) VALUES (1, '" . self::b64(self::point($key)) . "', '" . sql_escape_string($private) . "')");
    }

    public static function publicKey(): string
    {
        return (string) (self::rows('SELECT public_key FROM webapp_key WHERE id = 1')[0]['public_key'] ?? '');
    }

    private static function key(): array
    {
        $row = self::rows('SELECT public_key, private_key FROM webapp_key WHERE id = 1')[0] ?? null;
        if ($row === null) {
            throw new \RuntimeException('the signing key is missing: deactivate and activate the plugin');
        }
        require_once _base_ . '/lib/lib.configsecret.php';

        return ['public' => $row['public_key'], 'private' => \ConfigSecret::resolve($row['private_key'])];
    }

    private static function newKey()
    {
        $key = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1']);
        if ($key === false) {
            throw new \RuntimeException('could not create a key (OpenSSL)');
        }

        return $key;
    }

    private static function point($key): string
    {
        $ec = openssl_pkey_get_details($key)['ec'];

        return "\x04" . str_pad($ec['x'], 32, "\0", STR_PAD_LEFT) . str_pad($ec['y'], 32, "\0", STR_PAD_LEFT);
    }

    private static function publicPem(string $point): string
    {
        return "-----BEGIN PUBLIC KEY-----\n" . chunk_split(base64_encode(hex2bin(self::P256_HEADER) . $point), 64, "\n") . "-----END PUBLIC KEY-----\n";
    }

    // ------------------------------------------------------------ helpers

    private static function text(string $value, int $length): string
    {
        return mb_strimwidth(trim(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags($value), ENT_QUOTES, 'UTF-8')) ?? ''), 0, $length, '…', 'UTF-8');
    }

    private static function b64(string $bytes): string
    {
        return rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=');
    }

    private static function unb64(string $text): string
    {
        return (string) base64_decode(strtr($text, '-_', '+/'), true);
    }

    private static function rows(string $sql): array
    {
        $rows = [];
        $res = sql_query($sql);
        while ($res && ($row = sql_fetch_assoc($res))) {
            $rows[] = $row;
        }

        return $rows;
    }
}
