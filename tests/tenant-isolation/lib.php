<?php
/**
 * Shared helpers of the tenant isolation tests (see README.md in this folder).
 *
 * The tests run against the local site (https://tangerinelms.test). The LMS reads APP_INSTANCE from the .env file only,
 * so the runner switches the site to the multi-client mode ("cloud") for the run and always puts the old value back.
 */

const TI_DIR = __DIR__;
const TI_ROOT = __DIR__ . '/../..';
const TI_FIXTURE = __DIR__ . '/out/fixture.json';
const TI_PREFIX = 'zztenanttest';

function ti_base_url(): string
{
    return rtrim(getenv('TI_BASE_URL') ?: 'https://tangerinelms.test', '/');
}

const TI_INSTANCE_BACKUP = __DIR__ . '/out/.app_instance_before_test';

/**
 * Puts APP_INSTANCE=$instance into the site's .env and returns the old value (false when the key was not there).
 * The value from before the tests is kept in out/.app_instance_before_test until it is put back, and it is put back
 * when the script ends in any way (also after a fatal error), so the site never stays in the test mode.
 */
function ti_set_instance(string $instance)
{
    $env = TI_ROOT . '/.env';
    $text = file_get_contents($env);
    $old = false;
    if (preg_match('/^APP_INSTANCE=([^\r\n]*)/m', $text, $m)) {
        $old = $m[1];
        $text = preg_replace('/^APP_INSTANCE=[^\r\n]*/m', 'APP_INSTANCE=' . $instance, $text, 1);
    } else {
        $text = rtrim($text, "\r\n") . "\nAPP_INSTANCE=" . $instance . "\n";
    }
    if (!is_dir(dirname(TI_INSTANCE_BACKUP))) {
        mkdir(dirname(TI_INSTANCE_BACKUP), 0775, true);
    }
    if (is_file(TI_INSTANCE_BACKUP)) {
        // an earlier run did not finish: the value it saved is the real one from before the tests
        $saved = file_get_contents(TI_INSTANCE_BACKUP);
        $old = $saved === "\0" ? false : $saved;
    } else {
        file_put_contents(TI_INSTANCE_BACKUP, $old === false ? "\0" : $old);
    }
    file_put_contents($env, $text);
    register_shutdown_function(static function () use ($old) {
        if (is_file(TI_INSTANCE_BACKUP)) {
            ti_restore_instance($old);
        }
    });

    return $old;
}

function ti_restore_instance($old): void
{
    $env = TI_ROOT . '/.env';
    $text = file_get_contents($env);
    if ($old === false) {
        $text = preg_replace('/^APP_INSTANCE=[^\r\n]*\R?/m', '', $text, 1);
    } else {
        $text = preg_replace('/^APP_INSTANCE=[^\r\n]*/m', 'APP_INSTANCE=' . $old, $text, 1);
    }
    file_put_contents($env, $text);
    if (is_file(TI_INSTANCE_BACKUP)) {
        unlink(TI_INSTANCE_BACKUP);
    }
}

/** Loads the LMS in this CLI process (needs the Laragon PHP, which has mysqli). */
function ti_boot_lms(): void
{
    if (!defined('CORE')) {
        define('CORE', true);
    }
    if (!defined('IN_TANGERINE365')) {
        define('IN_TANGERINE365', true);
    }
    if (!defined('_deeppath_')) {
        define('_deeppath_', '');
    }
    chdir(TI_ROOT);
    require_once TI_ROOT . '/base.php';
    require_once _base_ . '/lib/lib.bootstrap.php';
    Boot::init(BOOT_DATETIME);
}

function ti_fixture(): array
{
    if (!is_file(TI_FIXTURE)) {
        fwrite(STDERR, "No test clients yet: run setup.php first.\n");
        exit(2);
    }

    return json_decode(file_get_contents(TI_FIXTURE), true);
}

/** A small browser: keeps cookies, follows nothing by itself, returns status, final headers and body. */
final class TiBrowser
{
    private array $cookies = [];
    public string $name;
    /** host:port:ip entries for CURLOPT_RESOLVE, to reach a tenant's own address (subdomain) without a DNS entry */
    public array $resolve = [];

    public function cookie(string $name): ?string
    {
        return $this->cookies[$name] ?? null;
    }

    public function __construct(string $name)
    {
        $this->name = $name;
    }

    public function setCookie(string $name, string $value): void
    {
        $this->cookies[$name] = $value;
    }

    public function request(string $method, string $path, array $post = [], int $redirects = 5): array
    {
        $url = preg_match('#^https?://#', $path) ? $path : ti_base_url() . '/' . ltrim($path, '/');
        for ($i = 0; $i <= $redirects; $i++) {
            $ch = curl_init($url);
            $headers = [];
            curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_HEADER => false,
                CURLOPT_SSL_VERIFYPEER => false,
                CURLOPT_SSL_VERIFYHOST => 0,
                CURLOPT_TIMEOUT => 60,
                CURLOPT_FOLLOWLOCATION => false,
                CURLOPT_HEADERFUNCTION => function ($ch, $line) use (&$headers) {
                    $headers[] = rtrim($line);

                    return strlen($line);
                },
            ]);
            if ($this->resolve) {
                curl_setopt($ch, CURLOPT_RESOLVE, $this->resolve);
            }
            if ($this->cookies) {
                $pairs = [];
                foreach ($this->cookies as $k => $v) {
                    $pairs[] = $k . '=' . $v;
                }
                curl_setopt($ch, CURLOPT_COOKIE, implode('; ', $pairs));
            }
            if ($method === 'POST') {
                curl_setopt($ch, CURLOPT_POST, true);
                curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($post));
            }
            $body = (string) curl_exec($ch);
            $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);
            $location = null;
            foreach ($headers as $h) {
                if (preg_match('/^Set-Cookie:\s*([^=]+)=([^;]*)/i', $h, $m)) {
                    if ($m[2] === 'deleted' || $m[2] === '') {
                        unset($this->cookies[$m[1]]);
                    } else {
                        $this->cookies[$m[1]] = $m[2];
                    }
                }
                if (preg_match('/^Location:\s*(.+)$/i', $h, $m)) {
                    $location = trim($m[1]);
                }
            }
            if ($location !== null && $status >= 300 && $status < 400) {
                if (preg_match('#^https?://#', $location)) {
                    $url = $location;
                } elseif (strpos($location, '/') === 0) {
                    $url = ti_base_url() . $location;
                } else {
                    // relative to the folder of the last request
                    $url = preg_replace('#/[^/]*$#', '/', strtok($url, '?')) . $location;
                }
                $method = 'GET';
                $post = [];
                continue;
            }

            return ['status' => $status, 'body' => $body, 'url' => $url];
        }

        return ['status' => 310, 'body' => '', 'url' => $url];
    }

    public function get(string $path): array
    {
        return $this->request('GET', $path);
    }

    public function post(string $path, array $fields): array
    {
        return $this->request('POST', $path, $fields);
    }

    /** The anti-forgery token the LMS puts into every form of a page. */
    public static function token(string $html): ?string
    {
        if (preg_match('/name="authentic_request"\s+value="([0-9a-f]+)"/', $html, $m)) {
            return $m[1];
        }
        if (preg_match('/authentic_request["\']?\s*[:=]\s*["\']([0-9a-f]{16,})/', $html, $m)) {
            return $m[1];
        }

        return null;
    }

    /**
     * Signs in the way the login page does: the password is encrypted with AES-GCM, key = sha256(token).
     * $org is what a person types in "Organization Domain / Organization ID": the tenant's domain or its number (orgId).
     * The LMS locks sign-ins from one address after a few failures (core_rate_limit); a wrong test setup can trigger it.
     */
    public function login(string $username, string $password, string $org = '', string $base = ''): bool
    {
        $base = $base !== '' ? rtrim($base, '/') . '/' : '';
        $page = $this->get($base . 'index.php');
        $token = self::token($page['body']);
        if (!$token) {
            return false;
        }
        $iv = random_bytes(12);
        $tag = '';
        $cipher = openssl_encrypt($password, 'aes-256-gcm', hash('sha256', $token, true), OPENSSL_RAW_DATA, $iv, $tag);
        $fields = [
            'authentic_request' => $token,
            'login_userid' => $username,
            'login_pwd' => base64_encode($iv . $cipher . $tag),
            'login' => 'Sign in',
            'encrypted' => '1',
        ];
        if ($org !== '') {
            $fields['org_code'] = $org;
        }
        $this->post($base . 'index.php?r=adm/homepage/login&plugin=Tangerine365Auth', $fields);
        $this->acceptPrivacyPolicy($base);

        return $this->isSignedIn($base);
    }

    /**
     * A new user must accept the privacy policy once; until then every LMS page shows the policy form instead of
     * its content (lms/precompile). The test accepts it, as the person would.
     */
    public function acceptPrivacyPolicy(string $base = ''): void
    {
        $page = $this->get($base . 'appLms/index.php?r=lms/mycourses/show');
        if (strpos($page['body'], 'precompile_form') === false) {
            return;
        }
        $fields = ['authentic_request' => self::token($page['body']) ?? '', 'accept_policy' => '1', 'save' => '1'];
        if (preg_match('/name="policy_id"[^>]*value="([^"]*)"/', $page['body'], $m) || preg_match('/value="([^"]*)"[^>]*name="policy_id"/', $page['body'], $m)) {
            $fields['policy_id'] = $m[1];
        }
        $this->post($base . 'appLms/index.php?r=precompile/set', $fields);
    }

    public function isSignedIn(string $base = ''): bool
    {
        $r = $this->get($base . 'appLms/index.php?r=lms/mycourses/show');

        return $r['status'] === 200 && strpos($r['url'], 'login_redirect') === false && strpos($r['body'], 'id="login_userid"') === false;
    }
}

function ti_db(): mysqli
{
    static $db = null;
    if ($db === null) {
        $cfg = [];
        if (!defined('IN_TANGERINE365')) {
            define('IN_TANGERINE365', true);
        }
        include TI_ROOT . '/config.php';
        $db = new mysqli($cfg['db_host'], $cfg['db_user'], $cfg['db_pass'], $cfg['db_name']);
        $db->set_charset('utf8mb4');
    }

    return $db;
}

function ti_one(string $sql)
{
    $r = ti_db()->query($sql);
    if (!$r) {
        return null;
    }
    $row = $r->fetch_row();

    return $row ? $row[0] : null;
}
