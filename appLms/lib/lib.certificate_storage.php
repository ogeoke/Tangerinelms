<?php

defined('IN_TANGERINE365') or exit('Direct access is forbidden.');

/**
 * Stores issued certificates as files: on this server, in a Google Drive folder, or through an external upload API (e.g. Gov Drive).
 *
 * Certificates made with the builder are drawn in the browser (fabric.js), so the browser that draws one for a download also sends the file here
 * once (see certificate-store.js and the storecert op of ajax.certificate.php). Settings: Configuration > LMS > Certificate storage.
 * One row of learning_certificate_file per certificate and format; a file is stored once and never replaced from the browser.
 */
class CertificateStorage
{
    public const FORMATS = ['pdf' => 'application/pdf', 'png' => 'image/png'];
    public const MAX_BYTES = 30 * 1024 * 1024;
    private const DIR = '/appLms/certificate/stored/';

    public static function enabled(): bool
    {
        return \Tangerine365\lib\Get::sett('cert_storage_enabled', 'off') === 'on';
    }

    /** adds certificate-store.js and the request signature it posts with to a page that draws certificates (only when storage is on) */
    public static function addScript(): void
    {
        if (!self::enabled()) {
            return;
        }
        \Util::get_js(\Tangerine365\lib\Get::rel_path('lms') . '/admin/modules/certificate/certificate-store.js', true, true);
        cout('<script>window.CERT_STORE_SIGNATURE = ' . json_encode(\Util::getSignature()) . ';</script>', 'page_head');
    }

    /** @return string[] the formats to keep, from the settings */
    public static function formats(): array
    {
        $format = (string)\Tangerine365\lib\Get::sett('cert_storage_format', 'pdf');

        return $format === 'both' ? ['pdf', 'png'] : [isset(self::FORMATS[$format]) ? $format : 'pdf'];
    }

    public static function target(): string
    {
        $target = (string)\Tangerine365\lib\Get::sett('cert_storage_target', 'local');

        return in_array($target, ['local', 'google_drive', 'api'], true) ? $target : 'local';
    }

    /** @return string[] the formats of this certificate that should be stored and are not yet */
    public static function missing(int $idCertificate, int $idCourse, int $idUser, int $idAssociation = 0): array
    {
        if (!self::enabled()) {
            return [];
        }
        $stored = [];
        $res = sql_query('SELECT format FROM %lms_certificate_file WHERE ' . self::where($idCertificate, $idCourse, $idUser, $idAssociation));
        while ($res && ($row = sql_fetch_row($res))) {
            $stored[] = $row[0];
        }

        return array_values(array_diff(self::formats(), $stored));
    }

    /**
     * Stores one file of an issued certificate.
     *
     * @return string|null an error (for the log and the caller), null when it was stored or there was nothing to do
     */
    public static function store(int $idCertificate, int $idCourse, int $idUser, int $idAssociation, string $format, string $tmpFile, string $name): ?string
    {
        if (!isset(self::FORMATS[$format])) {
            return 'Unknown format.';
        }
        if (!in_array($format, self::missing($idCertificate, $idCourse, $idUser, $idAssociation), true)) {
            return null;
        }
        $problem = self::checkFile($tmpFile, $format);
        if ($problem !== null) {
            return $problem;
        }
        $fileName = self::fileName($name, $idCourse, $idCertificate, $idUser, $idAssociation, $format);
        $target = self::target();
        try {
            if ($target === 'google_drive') {
                $location = self::toGoogleDrive($tmpFile, $fileName, self::FORMATS[$format]);
            } elseif ($target === 'api') {
                $location = self::toApi($tmpFile, $fileName, self::FORMATS[$format]);
            } else {
                $location = self::toLocal($tmpFile, $fileName);
            }
        } catch (\Throwable $e) {
            self::log('Certificate storage (' . $target . ') failed: ' . $e->getMessage());

            return 'The file could not be stored.';
        }

        $size = (int)filesize($tmpFile);
        $insert = 'INSERT INTO %lms_certificate_file (id_certificate, id_course, id_user, id_association, format, storage, location, size, created_at) VALUES ('
            . $idCertificate . ', ' . $idCourse . ', ' . $idUser . ', ' . $idAssociation . ", '" . $format . "', '" . $target . "', '"
            . sql_escape_string($location) . "', " . $size . ", '" . date('Y-m-d H:i:s') . "')";
        // a second browser that stored the same file at the same moment hits the unique key: the first row stays
        sql_query($insert);

        return null;
    }

    /** a real PDF or PNG of a sensible size, nothing else */
    public static function checkFile(string $file, string $format): ?string
    {
        if (!isset(self::FORMATS[$format]) || !is_file($file)) {
            return 'Unknown file.';
        }
        $size = (int)filesize($file);
        if ($size < 100 || $size > self::MAX_BYTES) {
            return 'The file size is not allowed.';
        }
        $head = (string)file_get_contents($file, false, null, 0, 8);
        if ($format === 'pdf' && (strpos($head, '%PDF-') !== 0 || strpos((string)file_get_contents($file, false, null, max(0, $size - 1024)), '%%EOF') === false)) {
            return 'The file is not a PDF.';
        }
        if ($format === 'png') {
            $info = @getimagesize($file);
            if ($head !== "\x89PNG\r\n\x1a\n" || !$info || $info[2] !== IMAGETYPE_PNG) {
                return 'The file is not a PNG image.';
            }
        }

        return null;
    }

    public static function fileName(string $name, int $idCourse, int $idCertificate, int $idUser, int $idAssociation, string $format): string
    {
        $base = trim(preg_replace('/[^A-Za-z0-9._-]+/', '_', $name), '._-');
        $base = substr($base !== '' ? $base : 'certificate', 0, 80);

        return $base . '_' . ($idAssociation > 0 ? 'meta' . $idAssociation : $idCourse) . '_' . $idCertificate . '_' . $idUser . '.' . $format;
    }

    private static function where(int $idCertificate, int $idCourse, int $idUser, int $idAssociation): string
    {
        return 'id_certificate = ' . $idCertificate . ' AND id_course = ' . $idCourse . ' AND id_user = ' . $idUser . ' AND id_association = ' . $idAssociation;
    }

    private static function toLocal(string $tmpFile, string $fileName): string
    {
        require_once _base_ . '/lib/lib.upload.php';
        $tenant = function_exists('getCurrentTenantId') ? (int)getCurrentTenantId() : 0;
        $dir = self::DIR . ($tenant > 0 ? 'tenant_' . $tenant . '/' : '');
        sl_open_fileoperations();
        // sl_mkdir makes one level at a time
        foreach ([self::DIR, $dir] as $level) {
            if (!is_dir(_files_ . $level)) {
                sl_mkdir(rtrim($level, '/'), 0775);
            }
        }
        $fp = sl_fopen($dir . $fileName, 'w');
        $ok = $fp && fwrite($fp, (string)file_get_contents($tmpFile)) !== false;
        if ($fp) {
            fclose($fp);
        }
        sl_close_fileoperations();
        if (!$ok) {
            throw new \RuntimeException('cannot write ' . $dir . $fileName);
        }

        return $dir . $fileName;
    }

    /** uploads to the configured folder with a service account (the folder must be in a shared drive: service accounts have no storage of their own) */
    private static function toGoogleDrive(string $tmpFile, string $fileName, string $mime): string
    {
        $folder = trim((string)\Tangerine365\lib\Get::sett('cert_storage_gdrive_folder', ''));
        $key = json_decode(self::secret('cert_storage_gdrive_key'), true);
        if ($folder === '' || !is_array($key) || empty($key['client_email']) || empty($key['private_key'])) {
            throw new \RuntimeException('Google Drive folder or service account key is missing');
        }
        $token = self::googleToken($key);

        $boundary = 'cert' . bin2hex(random_bytes(8));
        $body = '--' . $boundary . "\r\nContent-Type: application/json; charset=UTF-8\r\n\r\n"
            . json_encode(['name' => $fileName, 'parents' => [$folder]]) . "\r\n"
            . '--' . $boundary . "\r\nContent-Type: " . $mime . "\r\n\r\n"
            . file_get_contents($tmpFile) . "\r\n--" . $boundary . '--';
        $response = self::http('https://www.googleapis.com/upload/drive/v3/files?uploadType=multipart&supportsAllDrives=true&fields=id', [
            'Authorization: Bearer ' . $token,
            'Content-Type: multipart/related; boundary=' . $boundary,
        ], $body);
        if (empty($response['id'])) {
            throw new \RuntimeException('Google Drive did not return a file id');
        }

        return 'gdrive:' . $response['id'];
    }

    /** an access token for the service account (OAuth 2.0 JWT bearer grant), kept until shortly before it expires */
    public static function googleToken(array $key): string
    {
        static $cache = [];
        $id = $key['client_email'];
        if (isset($cache[$id]) && $cache[$id]['expires'] > time() + 60) {
            return $cache[$id]['token'];
        }
        $now = time();
        $assertion = \Firebase\JWT\JWT::encode([
            'iss' => $key['client_email'],
            'scope' => 'https://www.googleapis.com/auth/drive.file',
            'aud' => $key['token_uri'] ?? 'https://oauth2.googleapis.com/token',
            'iat' => $now,
            'exp' => $now + 3600,
        ], $key['private_key'], 'RS256');
        $response = self::http($key['token_uri'] ?? 'https://oauth2.googleapis.com/token', ['Content-Type: application/x-www-form-urlencoded'],
            http_build_query(['grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer', 'assertion' => $assertion]));
        if (empty($response['access_token'])) {
            throw new \RuntimeException('Google did not return an access token');
        }
        $cache[$id] = ['token' => $response['access_token'], 'expires' => $now + (int)($response['expires_in'] ?? 3600)];

        return $response['access_token'];
    }

    /** POST multipart: file, folder, name, type, with the configured authentication header; the answer's id, path or url is kept */
    private static function toApi(string $tmpFile, string $fileName, string $mime): string
    {
        $url = trim((string)\Tangerine365\lib\Get::sett('cert_storage_api_url', ''));
        if (!preg_match('#^https?://#i', $url)) {
            throw new \RuntimeException('External API URL is missing');
        }
        $headers = ['Accept: application/json'];
        $header = trim((string)\Tangerine365\lib\Get::sett('cert_storage_api_header', 'Authorization'));
        $token = self::secret('cert_storage_api_token');
        if ($header !== '' && $token !== '' && preg_match('/^[A-Za-z0-9-]+$/', $header)) {
            $headers[] = $header . ': ' . str_replace(["\r", "\n"], '', $token);
        }
        $response = self::http($url, $headers, [
            'file' => new \CURLFile($tmpFile, $mime, $fileName),
            'folder' => (string)\Tangerine365\lib\Get::sett('cert_storage_api_folder', 'certificates'),
            'name' => $fileName,
            'type' => $mime,
        ]);
        foreach (['id', 'file_id', 'path', 'url'] as $field) {
            if (!empty($response[$field]) && is_scalar($response[$field])) {
                return 'api:' . $response[$field];
            }
            if (!empty($response['data'][$field]) && is_scalar($response['data'][$field])) {
                return 'api:' . $response['data'][$field];
            }
        }

        return 'api:' . $fileName;
    }

    /** @return array the decoded JSON answer; throws on a network error or a status other than 2xx */
    private static function http(string $url, array $headers, $body): array
    {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $body,
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 120,
            CURLOPT_CONNECTTIMEOUT => 15,
        ]);
        $raw = curl_exec($ch);
        $status = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error = curl_error($ch);
        curl_close($ch);
        if ($raw === false || $status < 200 || $status >= 300) {
            throw new \RuntimeException('HTTP ' . $status . ' from ' . parse_url($url, PHP_URL_HOST) . ($error !== '' ? ': ' . $error : ': ' . substr((string)$raw, 0, 300)));
        }
        $data = json_decode((string)$raw, true);

        return is_array($data) ? $data : [];
    }

    // ---- secrets (setting type "secret") ----

    /** encrypts a secret setting value: with the config key when one is set up (lib.configsecret.php), else with the legacy SSLEncryption */
    public static function encryptSecret(string $plain): string
    {
        require_once _base_ . '/lib/lib.configsecret.php';
        try {
            return \ConfigSecret::encrypt($plain);
        } catch (\Throwable $e) {
            // ponytail: no config key on this server; SSLEncryption only hides the value. Set CONFIG_ENCRYPTION_KEY (php bin/config-secret) for real encryption.
            return 'ssl:' . base64_encode((string)\Tangerine365\lib\Encryption\SSLEncryption::encryptString($plain));
        }
    }

    public static function decryptSecret(string $value): string
    {
        require_once _base_ . '/lib/lib.configsecret.php';
        try {
            if (\ConfigSecret::isEncrypted($value)) {
                return \ConfigSecret::decrypt($value);
            }
            if (strpos($value, 'ssl:') === 0) {
                return (string)\Tangerine365\lib\Encryption\SSLEncryption::decryptString(base64_decode(substr($value, 4)));
            }
        } catch (\Throwable $e) {
            self::log('Certificate storage: a secret setting could not be decrypted');

            return '';
        }

        return $value;
    }

    private static function secret(string $name): string
    {
        return self::decryptSecret((string)\Tangerine365\lib\Get::sett($name, ''));
    }

    private static function log(string $message): void
    {
        try {
            require_once _base_ . '/lib/logging/ApplicationLogger.php';
            \ApplicationLogger::logError($message, ['stage' => 'certificate_storage']);
        } catch (\Throwable $e) {
            error_log($message);
        }
    }
}
