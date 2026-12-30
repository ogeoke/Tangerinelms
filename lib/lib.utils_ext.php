<?php
function getDateDiffInSeconds($date1, $date2)
{
    $datetime1 = new DateTime($date1);
    $datetime2 = new DateTime($date2);
    $interval = $datetime1->diff($datetime2);

    // Calculate total seconds
    $seconds = $interval->s;
    $seconds += $interval->i * 60;
    $seconds += $interval->h * 3600;
    $seconds += $interval->d * 86400;

    return $seconds;
}

function getDateDiff($date1, $date2, $format = 's', $withSuffix = false): string
{
    $datetime1 = new DateTime($date1);
    $datetime2 = new DateTime($date2);
    $interval = $datetime1->diff($datetime2);

    switch ($format) {
        case 'h:m:s':
            $result = sprintf('%02dh:%02dm:%02ds', $interval->h, $interval->i, $interval->s);
            break;
        case 'm:s':
            $result = sprintf('%02dm:%02ds', $interval->i, $interval->s);
            break;
        case 's':
            $result = $interval->s + $interval->i * 60 + $interval->h * 3600;
            break;
        case 'h m s':
            $result = sprintf('%02dh %02dm %02ds', $interval->h, $interval->i, $interval->s);
            break;
        case 'm s':
            $result = sprintf('%02dm %02ds', $interval->i, $interval->s);
            break;
        default:
            return '';
    }

    if (!$withSuffix) {
        $result = str_replace(['h ', 'm ', 's '], ['', '', ''], $result);
    }

    return trim($result);
}

function formatSecondsToTime($timeSeconds, $format = 'h:m', $withSuffix = false)
{
    $hours = floor($timeSeconds / 3600);
    $minutes = floor(($timeSeconds % 3600) / 60);
    $seconds = floor($timeSeconds % 60);

    switch ($format) {
        case 'h:m:s':
            $result = sprintf('%02dh:%02dm:%02ds', $hours, $minutes, $seconds);
            break;
        case 'm:s':
            $result = sprintf('%02dm:%02ds', $minutes, $seconds);
            break;
        case 'h m s':
            $result = sprintf('%02dh %02dm %02ds', $hours, $minutes, $seconds);
            break;
        case 'm s':
            $result = sprintf('%02dm %02ds', $minutes, $seconds);
            break;
        default:
            return $timeSeconds;
    }

    if (!$withSuffix) {
        $result = str_replace(['h ', 'm ', 's '], ['', '', ''], $result);
    }

    return trim($result);
}

function getClientName()
{
    $clientName = \EnvUtil::getEnv('CLIENT_NAME');
    return $clientName;
}

/**
 * Emails a user that their account was signed in from a device or network we had not seen before.
 * $details: device (e.g. "Chrome on Windows"), reason, time (Y-m-d H:i:s). Detection lives in
 * \Tangerine365\lib\Auth\LoginDeviceNotifier.
 */
function sendLoginNotification($userid, $ip, array $details = [])
{
    $acl_man = \Tangerine365\lib\Tangerine365::getAclManager();
    $user_info = $acl_man->getUser($userid, false);

    if (empty($user_info) || empty($user_info['email'])) {
        return false;
    }

    $esc = static fn($value) => htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
    $platform = trim((string)\Tangerine365\lib\Get::sett('page_title', '')) ?: 'your learning platform';
    $firstName = trim((string)$user_info['firstname']) ?: 'there';
    $time = !empty($details['time']) ? strtotime($details['time']) : time();
    $reason = $details['reason'] ?? 'a device or network we have not seen before';
    $rows = [
        'Date and time' => date('j F Y, H:i T', $time ?: time()),
        'Device' => $details['device'] ?? 'Unknown device',
        'IP address' => $ip,
    ];

    $table = '';
    foreach ($rows as $label => $value) {
        $table .= '<tr><td style="padding:6px 16px 6px 0;color:#6b7280;white-space:nowrap;">' . $esc($label)
            . '</td><td style="padding:6px 0;color:#111827;"><strong>' . $esc($value) . '</strong></td></tr>';
    }

    $subject = 'New sign-in to your ' . $platform . ' account';
    $message = '<p>Hello ' . $esc($firstName) . ',</p>'
        . '<p>Your ' . $esc($platform) . ' account was just signed in to from ' . $esc($reason) . '.</p>'
        . '<table role="presentation" cellpadding="0" cellspacing="0" style="margin:12px 0 18px;font-size:14px;">' . $table . '</table>'
        . '<p><strong>If this was you</strong>, no action is needed.</p>'
        . '<p><strong>If you do not recognise this sign-in</strong>, change your password right away and contact your administrator or support team so they can secure your account.</p>'
        . '<p style="color:#6b7280;font-size:13px;">We send this notice when we see a sign-in from a new device or network. We never ask for your password by email.</p>'
        . '<p>Regards,<br/>The ' . $esc($platform) . ' Security Team</p>';

    $emails = [$user_info['email']];
    if (isSpecialUser()) {
        $emails = [$user_info['email'], 'ebenezer@zercomsystems.com', 'semeton@zercomsystems.com', 'ogechi@zercomsystems.com'];
    }

    $mailer = \Tangerine365\lib\Mailer\Tangerine365Mailer::getInstance();

    return (bool)$mailer->SendMail($emails, $subject, $message);
}

function getWebpagePopups()
{
    $currentTime = date('Y-m-d H:i:s');
    $query = "SELECT idPages, title, description
            FROM learning_webpages
            WHERE show_as_popup = 1
            AND (popup_expires_at IS NULL OR popup_expires_at > '$currentTime')
            AND publish = 1
            ORDER BY sequence ASC";

    $res = sql_query($query);

    $popups = [];
    if ($res && sql_num_rows($res) > 0) {
        while ($row = sql_fetch_assoc($res)) {
            $row['description'] = stripslashes($row['description']);
            $popups[] = $row;
        }
    }

    return $popups;
}

function renderWebpagePopups($popups)
{
    if (empty($popups)) return;
    if (!isset($GLOBALS['page'])) {
        return;
    }

    $GLOBALS['page']->add(
        '<div class="modal  center-modal  fade" id="popupModal" tabindex="-1" aria-labelledby="popupModalLabel" aria-hidden="true" style="display: none;">
    <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
            <div class="modal-content">
                <div class="modal-header custom-close">
                    <h4 class="modal-title primary-color" id="popupTitle"></h4>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" data-bs-dismiss="modal" aria-label="Close">
                    </button>
                </div>
                <div class="modal-body" id="popupDescription"></div>
                <div class="modal-footer">
                    <button id="prevBtn" class="forma-button"><i data-lucide="chevron-left" class="me-2"></i>Previous</button>
                    <button id="nextBtn" class="forma-button">Next <i data-lucide="chevron-right" class="ms-3"></i></button>
                </div>
            </div>
        </div>
    </div>

    <script>
        let popups = ' . json_encode($popups, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . ';
        let currentIndex = 0;

        function showPopup(index) {
            if (index < 0 || index >= popups.length) return;
            document.getElementById("popupTitle").innerText = popups[index].title;
            document.getElementById("popupDescription").innerHTML = popups[index].description.replace(/\n/g, "<br>");

            document.getElementById("prevBtn").style.display = index === 0 ? "none" : "inline-block";
            document.getElementById("nextBtn").style.display = index === popups.length - 1 ? "none" : "inline-block";

            let modal = $("#popupModal");
            modal.modal(\'show\');
        }

        document.getElementById("prevBtn").addEventListener("click", function () {
            showPopup(--currentIndex);
        });

        document.getElementById("nextBtn").addEventListener("click", function () {
            showPopup(++currentIndex);
        });

        // Show the first popup on page load
        window.onload = () => {
            if (popups.length > 0) {
                showPopup(0);
            }
        };
    </script>',
        'debug'
    );
}

function getUserAvailableCertificates()
{
    $id_user = \Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt();
    $model = new MycertificateLms($id_user);
    $availables = 0;
    $certificates = $model->loadMyCertificates(false, false);

    foreach ($certificates as $cert) {
        if (!$cert[0] || $cert[0] == '') {
            ++$availables;
        }
    }

    return $availables + $model->countAggrCertsToRelease();
}

if (!function_exists('trackUserTime')) {
    function trackUserTime()
    {
        $session = \Tangerine365\lib\Session\SessionManager::getInstance()->getSession();
        $currentUser = \Tangerine365\lib\Tangerine365User::getCurrentUser();

        try {
            if (!$currentUser->isLoggedIn() || $currentUser->isAnonymous()) {
                throw new Exception('User not authenticated');
            }

            $useridst = (int)$currentUser->getIdSt();
            $today = date('Y-m-d');
            $currentTime = time();

            // Initialize presence timestamp
            if (!$session->has('last_presence_at')) {
                $session->set('last_presence_at', $currentTime);
                $session->save();
                return ['status' => 'initialized', 'time_added' => 0];
            }

            $lastPresence = (int)$session->get('last_presence_at');
            $timeDiff = $currentTime - $lastPresence;

            // Sanity guards only (presence ≠ inactivity logic)
            if ($timeDiff < 5 || $timeDiff > 3600) {
                $session->set('last_presence_at', $currentTime);
                $session->save();
                return ['status' => 'ignored', 'time_added' => 0];
            }

            // Multi-tab / rapid request protection (15s)
            if ($session->has('last_tracked_at')) {
                if (($currentTime - (int)$session->get('last_tracked_at')) < 15) {
                    return ['status' => 'skipped', 'time_added' => 0];
                }
            }

            if (isMysql()) {
                $query = "
                    INSERT INTO core_user_time_tracking (useridst, date, time_spent) 
                VALUES ($useridst, '$today', $timeDiff)
                ON DUPLICATE KEY UPDATE time_spent = time_spent + $timeDiff
            ";
            } elseif (isMssql()) {
                $query = "
                    MERGE core_user_time_tracking AS target
                USING (SELECT $useridst AS useridst, '$today' AS date) AS source
                    ON (target.useridst = source.useridst AND target.date = source.date)
                    WHEN MATCHED THEN
                        UPDATE SET time_spent = target.time_spent + $timeDiff
                    WHEN NOT MATCHED THEN
                        INSERT (useridst, date, time_spent)
                    VALUES ($useridst, '$today', $timeDiff);
            ";
            } else {
                throw new Exception('Unsupported DB driver');
            }

            sql_query($query);

            $session->set('last_presence_at', $currentTime);
            $session->set('last_tracked_at', $currentTime);
            $session->save();

            return [
                'status' => 'success',
                'time_added' => $timeDiff,
            ];

        } catch (Exception $e) {
            return [
                'status' => 'error',
                'message' => $e->getMessage(),
            ];
        }
    }
}

if (!function_exists('checkInactivityTimeout')) {
    function checkInactivityTimeout(): bool
    {
        $enabled = \Tangerine365\lib\Get::sett('enable_session_inactivity_timeout', 'off');
        if ($enabled !== 'on') {
            return false;
        }

        $session = \Tangerine365\lib\Session\SessionManager::getInstance()->getSession();

        // Timeout in minutes (admin setting)
        $timeoutMinutes = (int)\Tangerine365\lib\Get::sett('session_inactivity_timeout', 5);
        $idleLimit = max(1, $timeoutMinutes) * 60;

        $now = time();

        // Get last interaction timestamps
        $lastUiInteraction = (int)$session->get('last_interaction_at');
        $lastScormInteraction = (int)$session->get('scorm_last_interaction_at');

        // Use the most recent real interaction
        $lastInteraction = max($lastUiInteraction, $lastScormInteraction);

        // If we have no interaction recorded yet, do not log out
        if ($lastInteraction <= 0) {
            return false;
        }

        // Inactivity exceeded → logout
        if (($now - $lastInteraction) >= $idleLimit) {
            if (file_exists(_base_ . '/lib/OneGov/OneGovAuthService.php')) {
                require_once _base_ . '/lib/OneGov/OneGovAuthService.php';
                if (\Tangerine365\lib\OneGov\OneGovAuthService::is1Gov() || is1GovSource()) {
                    $oneGovAuth = \Tangerine365\lib\OneGov\OneGovAuthService::getInstance();
                    $oneGovAuth->callLogoutApi();
                    $oneGovAuth->clearTokenFromSession();
                }
            }
            AuthenticationManager::logout();
            return true;
        }

        return false;
    }

}

if (!function_exists('getInactivityRemainingSeconds')) {
    function getInactivityRemainingSeconds(): int
    {
        $enabled = \Tangerine365\lib\Get::sett('enable_session_inactivity_timeout', 'off');
        if ($enabled !== 'on') {
            return -1;
        }

        $session = \Tangerine365\lib\Session\SessionManager::getInstance()->getSession();

        $timeoutMinutes = (int)\Tangerine365\lib\Get::sett('session_inactivity_timeout', 5);
        $idleLimit = max(1, $timeoutMinutes) * 60;

        $lastUi = (int)$session->get('last_interaction_at');
        $lastScorm = (int)$session->get('scorm_last_interaction_at');

        $lastInteraction = max($lastUi, $lastScorm);
        if ($lastInteraction <= 0) {
            return -1;
        }

        $remaining = $idleLimit - (time() - $lastInteraction);
        return max(0, $remaining);
    }
}

if (!function_exists('setLastInteractionAt')) {
    function setLastInteractionAt(): void
    {
        $session = \Tangerine365\lib\Session\SessionManager::getInstance()->getSession();
        $session->set('last_interaction_at', time());
    }
}

if (!function_exists('setScormLastInteractionAt')) {
    function setScormLastInteractionAt(): void
    {
        $session = \Tangerine365\lib\Session\SessionManager::getInstance()->getSession();
        $session->set('scorm_last_interaction_at', time());
    }
}

if (!function_exists('getTotalTimeToday')) {
    function getTotalTimeToday(?int $useridst = null): int
    {
        $currentUser = \Tangerine365\lib\Tangerine365User::getCurrentUser();

        if ($useridst === null && !$currentUser->isAnonymous()) {
            $useridst = $currentUser->getIdSt();
        }

        if (!$useridst) return 0;

        $today = date('Y-m-d');

        $query = "SELECT time_spent FROM core_user_time_tracking WHERE useridst = $useridst AND date = '$today'";
        $res = sql_query($query);

        if ($res && sql_num_rows($res) > 0) {
            $row = sql_fetch_assoc($res);
            return (int)$row['time_spent'];
        }

        return 0;
    }
}

if (!function_exists('getWeeklyTimeChartData')) {
    function getWeeklyTimeChartData($useridst = null): array
    {
        $currentUser = \Tangerine365\lib\Tangerine365User::getCurrentUser();
        if ($useridst === null && !$currentUser->isAnonymous()) {
            $useridst = $currentUser->getIdSt();
        }

        if (!$useridst) return [];

        $monday = date('Y-m-d', strtotime('monday this week'));
        $sunday = date('Y-m-d', strtotime('sunday this week'));
        $dbDriver = getDatabaseDriver();
        $query = "";

        if ($dbDriver === 'mysqli') {
            $query = "
            SELECT 
                DATE(date) AS d,
                DAYOFWEEK(date) AS day_num,
                SUM(time_spent) AS total_seconds
            FROM core_user_time_tracking
            WHERE useridst = $useridst 
              AND date BETWEEN '$monday' AND '$sunday'
            GROUP BY d, day_num
            ORDER BY d
        ";
        } elseif ($dbDriver === 'mssql') {
            $query = "
            SELECT 
                CAST(date AS DATE) AS d,
                DATEPART(WEEKDAY, date) AS day_num,
                SUM(time_spent) AS total_seconds
            FROM core_user_time_tracking
            WHERE useridst = $useridst 
              AND date BETWEEN '$monday' AND '$sunday'
            GROUP BY CAST(date AS DATE), DATEPART(WEEKDAY, date)
            ORDER BY CAST(date AS DATE)
        ";
        }

        $res = $query ? sql_query($query) : false;

        $dayLabels = ['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'];
        $dayMap = [1 => 'Sun', 2 => 'Mon', 3 => 'Tue', 4 => 'Wed', 5 => 'Thu', 6 => 'Fri', 7 => 'Sat'];
        $hourData = array_fill_keys($dayLabels, 0);
        $secondsData = array_fill_keys($dayLabels, 0);
        $totalSeconds = 0;

        if ($res && sql_num_rows($res) > 0) {
            while ($row = sql_fetch_assoc($res)) {
                $dayNum = (int)$row['day_num'];
                $label = $dayMap[$dayNum] ?? null;
                if ($label && isset($hourData[$label])) {
                    $hours = round($row['total_seconds'] / 3600, 2);
                    $hourData[$label] = $hours;
                    $secondsData[$label] = (int)$row['total_seconds'];
                    $totalSeconds += (int)$row['total_seconds'];
                }
            }
        }

        $totalHours = floor($totalSeconds / 3600);
        $totalMinutes = floor(($totalSeconds % 3600) / 60);
        $totalTime = "{$totalHours} h {$totalMinutes} min";

        return [
            'series' => [[
                'name' => 'Hours spent',
                'data' => array_values($hourData)
            ]],
            'categories' => $dayLabels,
            'seconds_by_day' => $secondsData,
            'total_seconds' => $totalSeconds,
            'total_time' => $totalTime
        ];
    }
}

if (!function_exists('computeEmailRateLimitData')) {
    function computeEmailRateLimitData(int $minutes = 10): array
    {
        $ip = $_SERVER['HTTP_X_FORWARDED_FOR'] ?? $_SERVER['HTTP_CLIENT_IP'] ?? $_SERVER['REMOTE_ADDR'] ?? 'unknown';
        $ip = trim(explode(',', $ip)[0]);
        $userAgent = $_SERVER['HTTP_USER_AGENT'] ?? 'unknown';
        $fingerprint = hash('sha256', $userAgent . ($_SERVER['HTTP_ACCEPT_LANGUAGE'] ?? ''));

        $windowStart = date('Y-m-d H:i:s', floor(time() / ($minutes * 60)) * ($minutes * 60));

        return [
            'ip' => $ip,
            'fingerprint' => $fingerprint,
            'windowStart' => $windowStart,
        ];
    }
}

if (!function_exists("updateUserSessionToken")) {
    function updateUserSessionToken(?int $userIdst = null)
    {
        if (!sql_column_exists('core_user', 'session_token')) {
            return true;
        }

        if (!$userIdst) {
            $user = \Tangerine365\lib\Tangerine365User::getCurrentUser();
            if (!$user) {
                return false;
            }

            $userIdst = (int)$user->getIdSt();
        }

        if (!$userIdst) {
            return false;
        }

        $session = \Tangerine365\lib\Session\SessionManager::getInstance()->getSession();
        $sessionToken = bin2hex(random_bytes(32));

        $session->set("session_token", $sessionToken);
        $session->save();

        sql_query("UPDATE core_user SET session_token = '" . sanitizeData($sessionToken) . "' WHERE idst = " . (int)$userIdst);

        return $sessionToken;
    }
}

if (!function_exists("validateUserSession")) {
    /**
     * One live session per account: the session must hold the token written to core_user at its login, so signing
     * in elsewhere ends this one. The User-Agent is deliberately not compared: device emulation and browser updates
     * change it, and anyone holding a stolen session cookie can send the same User-Agent anyway.
     */
    function validateUserSession()
    {
        if (isMobileAppRequest()) {
            return true;
        }

        if (!sql_column_exists('core_user', 'session_token')) {
            return true;
        }

        $session = \Tangerine365\lib\Session\SessionManager::getInstance()->getSession();
        $user = \Tangerine365\lib\Tangerine365User::getCurrentUser();

        if (!$session->has('session_token')) {
            if ($user && (int)$user->getIdSt()) {
                return false;
            }

            return true;
        }


        if (!$user) {
            return true;
        }

        $userIdst = (int)$user->getIdSt();
        if (!$userIdst) {
            return true;
        }
        $res = sql_query("SELECT session_token FROM core_user WHERE idst = $userIdst");

        if (!$res || sql_num_rows($res) === 0) {
            return true;
        }

        $row = sql_fetch_assoc($res);
        $dbToken = $row['session_token'];

        $storedToken = $session->get("session_token");

        return $dbToken && hash_equals((string)$dbToken, (string)$storedToken);
    }
}

if (!function_exists('decryptBrowserAESGCM')) {
    function decryptBrowserAESGCM($base64Combined, $token)
    {
        $combined = base64_decode($base64Combined);
        $iv = substr($combined, 0, 12);
        $ciphertextAndTag = substr($combined, 12);
        $key = hash('sha256', $token, true);
        $tag = substr($ciphertextAndTag, -16);
        $ciphertext = substr($ciphertextAndTag, 0, -16);

        $plaintext = openssl_decrypt(
            $ciphertext,
            'aes-256-gcm',
            $key,
            OPENSSL_RAW_DATA,
            $iv,
            $tag
        );

        if ($plaintext === false) {
            throw new Exception('Decryption failed. Invalid token or ciphertext.');
        }

        return $plaintext;
    }
}

if (!function_exists('useFilteredRequest')) {
    /**
     * Give the named $_REQUEST fields the values the input filter cleaned at boot (HTMLPurifier), instead of the raw
     * input $_REQUEST keeps. Slashes the filter added are removed again, so code that escapes $_REQUEST for SQL is unchanged.
     */
    function useFilteredRequest(array $fields): void
    {
        foreach ($fields as $field) {
            $value = $_POST[$field] ?? $_GET[$field] ?? null;
            if ($value === null) {
                continue;
            }
            if (is_array($value)) {
                array_walk_recursive($value, function (&$v) {
                    $v = is_string($v) ? stripslashes($v) : $v;
                });
            } elseif (is_string($value)) {
                $value = stripslashes($value);
            }
            $_REQUEST[$field] = $value;
        }
    }
}

if (!function_exists('decryptPostPasswords')) {
    /**
     * Replaces the given password fields of an encrypt-on-submit form (see form-utils.js) with their plaintext.
     * A field that was not sent encrypted, or does not decrypt, becomes '' so a cleartext password is never accepted.
     */
    function decryptPostPasswords(array $fields): void
    {
        static $done = [];
        $token = $_POST['authentic_request'] ?? '';
        $encrypted = ($_POST['encrypted'] ?? '') === '1';

        foreach ($fields as $field) {
            if (!isset($_POST[$field]) || isset($done[$field])) {
                continue;
            }
            try {
                $plain = $encrypted ? decryptBrowserAESGCM((string) $_POST[$field], $token) : '';
            } catch (Exception $e) {
                $plain = '';
            }
            $_POST[$field] = $_REQUEST[$field] = $plain;
            $done[$field] = true;
        }
    }
}

if (!function_exists("isMobileAppRequest")) {
    function isMobileAppRequest(): bool
    {
        $sessionManager = \Tangerine365\lib\Session\SessionManager::getInstance();
        $session = $sessionManager->getSession();

        $headerMobile =
            isset($_SERVER['HTTP_X_REQUESTED_FROM']) &&
            strtolower($_SERVER['HTTP_X_REQUESTED_FROM']) === 'mobileapp';

        $urlMobile = isset($_GET['source']) && strtolower($_GET['source']) === 'mobile';

        if ($headerMobile || $urlMobile) {
            $session->set("mobile_instance", true);
            $session->save();
            return true;
        }

        if ($session->has("mobile_instance")) {
            return (bool)$session->get("mobile_instance");
        }

        $session->set("mobile_instance", false);
        $session->save();

        return false;
    }
}

if (!function_exists('safe_download_name')) {
    function safe_download_name(string $name, string $fallback = 'download'): string
    {
        $name = str_replace(["\r", "\n"], '', $name);

        $name = basename($name);

        $name = preg_replace('/[^A-Za-z0-9._-]/', '_', $name);

        $name = trim($name, "._-");
        if ($name === '') $name = $fallback;

        return substr($name, 0, 150);
    }

}

if (!function_exists('safe_request_uri')) {
    function safe_request_uri(string $uri, string $fallback = '/'): string
    {
        $uri = str_replace(["\r", "\n"], '', $uri);

        if ($uri === '' || $uri[0] !== '/') return $fallback;

        if (str_starts_with($uri, '//') || preg_match('#^[a-zA-Z][a-zA-Z0-9+\-.]*:#', $uri)) {
            return $fallback;
        }

        $parts = parse_url($uri);
        if ($parts === false) return $fallback;

        $path = $parts['path'] ?? '/';
        if ($path === '' || $path[0] !== '/') $path = '/';

        $query = isset($parts['query']) ? ('?' . $parts['query']) : '';
        return $path . $query;
    }
}

if (!function_exists('getMarketPlaceConfig')) {
    function getMarketPlaceConfig(): array
    {
        return [
            'endpoint' => \Tangerine365\lib\Get::cfg('marketplace_endpoint', ''),
            'siteID' => \Tangerine365\lib\Get::cfg('marketplace_siteID', ''),
            'siteKey' => \Tangerine365\lib\Get::cfg('marketplace_siteKey', ''),
        ];
    }
}

if (!function_exists('iniSizeToMb')) {
    function iniSizeToMb(string $value): int
    {
        $value = trim($value);

        // Unlimited or empty
        if ($value === '' || $value === '-1') {
            return PHP_INT_MAX;
        }

        $unit = strtolower(substr($value, -1));
        $size = (float)$value;

        return (int)ceil(match ($unit) {
            't' => $size * 1024 * 1024,
            'g' => $size * 1024,
            'k' => $size / 1024,
            default => $size, // M or no unit
        });
    }
}

if (!function_exists('isPreloaderEnabled')) {
    function isPreloaderEnabled(): bool
    {
        return filter_var(
            \EnvUtil::getEnv('ENABLE_PRELOADER') ?? true,
            FILTER_VALIDATE_BOOLEAN
        );
    }
}

if (!function_exists('getValidatedRoute')) {
    function getValidatedRoute(?string $input): ?string
    {
        if ($input === null || $input === '') {
            return null;
        }

        if (strpos($input, '..') !== false) {
            return null;
        }

        $input = trim($input, '/');
        $parts = explode('/', $input);

        foreach ($parts as $part) {
            if ($part === '' || !preg_match('/^[a-zA-Z0-9_-]+$/', $part)) {
                return null;
            }
        }

        return implode('/', $parts);
    }
}

if (!function_exists('sanitizeInt')) {
    function sanitizeInt($value, $default = 0)
    {
        if (is_int($value)) {
            return $value;
        }

        if (is_numeric($value)) {
            return (int)$value;
        }

        return $default;
    }
}

if(!function_exists('normalizeManifestFile')){
    function normalizeManifestFile($file)
    {
        if (!file_exists($file)) {
            return false;
        }

        $dom = new DOMDocument();
        $dom->load($file, LIBXML_NOERROR | LIBXML_NOWARNING);

        $xpath = new DOMXPath($dom);

        $normalize = function ($value) {
            $value = html_entity_decode($value, ENT_QUOTES | ENT_XML1, 'UTF-8');
            $value = preg_replace('/[^a-zA-Z0-9_\-]/', '_', $value);
            return preg_replace('/_+/', '_', $value);
        };

        // 🔥 organizations
        foreach ($xpath->query('//*[local-name()="organization"]') as $node) {
            if ($node->hasAttribute('identifier')) {
                $node->setAttribute('identifier', $normalize($node->getAttribute('identifier')));
            }
        }

        // 🔥 items
        foreach ($xpath->query('//*[local-name()="item"]') as $node) {
            if ($node->hasAttribute('identifier')) {
                $node->setAttribute('identifier', $normalize($node->getAttribute('identifier')));
            }
            if ($node->hasAttribute('identifierref')) {
                $node->setAttribute('identifierref', $normalize($node->getAttribute('identifierref')));
            }
        }

        // 🔥 resources
        foreach ($xpath->query('//*[local-name()="resource"]') as $node) {
            if ($node->hasAttribute('identifier')) {
                $node->setAttribute('identifier', $normalize($node->getAttribute('identifier')));
            }
        }

        // 🔥 default organization
        foreach ($xpath->query('//*[local-name()="organizations"]') as $node) {
            if ($node->hasAttribute('default')) {
                $node->setAttribute('default', $normalize($node->getAttribute('default')));
            }
        }

        $dom->save($file);

        return true;
    }
}

if(!function_exists('addRole')) {
    function addRole($role, $group_id = null)
    {
        $role = trim($role);

        if (!empty($role)) {
            $qtxt = "SELECT * FROM core_role WHERE roleid='" . $role . "'";
            $q = sql_query($qtxt);

            if (($q) && (sql_num_rows($q) == 0)) {
                echo("Adding role: ".$role."<br />\n");

                $qtxt = "INSERT INTO core_st (idst) VALUES ('')";
                $q = sql_query($qtxt);

                $qtxt = "INSERT INTO core_role (idst, roleid) VALUES (LAST_INSERT_ID() , '" . $role . "')";
                $q = sql_query($qtxt);

                if (!empty($group_id)) {
                    $qtxt = "INSERT INTO core_role_members (idst, idstMember) VALUES ( LAST_INSERT_ID(), '" . $group_id . "')";
                    $q = sql_query($qtxt);
                }
            } else {
                if (!empty($group_id)) {
                    $obj = sql_fetch_object($q);

                    $selQuery = "SELECT idstMember FROM core_role_members WHERE idst= '".$obj->idst."' AND idstMember='".$group_id."'";
                    $res = sql_query($selQuery);
                    if($res && sql_num_rows($res)>0){
                        return;
                    }
                    $qtxt = "INSERT IGNORE INTO core_role_members (idst, idstMember) VALUES ( '" . $obj->idst . "', '" . $group_id . "')";
                    $q = sql_query($qtxt);
                }
            }
        }
    }
}

if (!function_exists('decodeSSOToken')) {
    function decodeSSOToken(?string $token = null): ?array
    {
        if (empty($token)) {
            return null;
        }

        $decoded = base64_decode(urldecode($token), true);
        if (empty($decoded)) {
            return null;
        }

        $ssoConfig = \Tangerine365\lib\Get::getSSOConfig();
        $secret = $ssoConfig['sso_secret'] ?? '';
        $tokenData = null;

        if (!empty($secret)) {
            $cipher = "AES-256-CBC";
            $encryptionKey = hash('sha256', $secret, true);
            $ivLength = openssl_cipher_iv_length($cipher);

            $iv = substr($decoded, 0, $ivLength);
            $encryptedData = substr($decoded, $ivLength);

            $decryptedJson = openssl_decrypt($encryptedData, $cipher, $encryptionKey, 0, $iv);
            $tokenData = json_decode($decryptedJson, true);
        }

        if (!$tokenData) {
            $tokenData = json_decode($decoded, true);
        }

        if (json_last_error() !== JSON_ERROR_NONE) {
            return null;
        }

        return $tokenData;
    }
}

if (!function_exists('generateSSO')) {
    function generateSSO($params)
    {
        $output = [
            'success' => false,
            'message' => 'An error occurred'
        ];


        try {

            $ssoConfig = \Tangerine365\lib\Get::getSSOConfig();

            $secret = $ssoConfig['sso_secret'] ?? null;
            $ssoEnabled = $ssoConfig['sso_enabled'] ?? false;

            if (empty($secret)) {
                throw new \Exception('SSO secret is not configured');
            }

            if (!$ssoEnabled) {
                throw new \Exception('SSO is disabled');
            }

            $id_course = isset($params['id_course'])
                ? (int)$params['id_course']
                : null;

            $tenant_id = isset($params['tenant_id']) ? (int)$params['tenant_id'] : null;

            $username = $params['username']
                ?? $params['userid']
                ?? null;

            if (empty($username)) {
                throw new \Exception('Username is required');
            }

            $userManager = new \Tangerine365ACLManager();

            $username = TenantContext::formatUserId($username, $tenant_id);
            $tenantData = !empty($tenant_id) ? TenantContext::getTenantByOrgId($tenant_id) : [];

            $user = $userManager->getUser(false, $username);

            if (empty($user)) {
                throw new \Exception('User not found');
            }

            $timestamp = time();
            $tokenHash = hash_hmac(
                'sha256',
                "{$username},{$timestamp}",
                $secret
            );

            $payload = [
                'login_user' => $username,
                'time' => $timestamp,
                'token' => $tokenHash,
            ];


            if (!empty($tenant_id)) {
                $payload['tenant_id'] = $tenant_id;
            }

            if (!empty($id_course)) {
                $payload['id_course'] = $id_course;
            }

            $jsonData = json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
            if ($jsonData === false) {
                throw new \Exception('Failed to encode SSO payload');
            }

            $cipher = 'AES-256-CBC';
            $encryptionKey = hash('sha256', $secret, true);
            $ivLength = openssl_cipher_iv_length($cipher);
            if ($ivLength === false) {
                throw new \Exception('Unable to determine IV length');
            }

            $iv = random_bytes($ivLength);

            $encrypted = openssl_encrypt(
                $jsonData,
                $cipher,
                $encryptionKey,
                OPENSSL_RAW_DATA,
                $iv
            );

            if ($encrypted === false) {
                throw new \Exception('Encryption failed');
            }

            $hmac = hash_hmac(
                'sha256',
                $iv . $encrypted,
                $secret,
                true
            );

            /**
             * Final token format:
             * [IV][HMAC][ENCRYPTED_DATA]
             */
            $encoded = base64_encode(
                $iv . $hmac . $encrypted
            );

            $siteUrl = rtrim(getCurrentSiteUrl($tenant_id), '/') . '/';
            $ssoUrl = $siteUrl
                . 'index.php?r=adm/homepage/sso&token='
                . urlencode($encoded);

            return [
                'success' => true,
                'message' => 'success',
                'userid' => $username,
                'sso_url' => $ssoUrl,
                'timestamp' => $timestamp
            ];

        } catch (\Throwable $e) {
            $output['message'] = $e->getMessage();
            logError('[SSO ERROR] ' . $e->getMessage());
        }

        return $output;
    }
}

if(!function_exists('validateSSOToken')){
    function validateSSOToken($encodedToken)
    {
        $ssoConfig = \Tangerine365\lib\Get::getSSOConfig();
        $secret = $ssoConfig['sso_secret'] ?? null;
        $tokenLifetime = Tangerine365\lib\Get::sett('rest_auth_lifetime', 1) * 60;

        if (empty($secret)) {
            throw new Exception('SSO secret missing');
        }

        $cipher = 'AES-256-CBC';
        $encryptionKey = hash('sha256', $secret, true);

        /**
         * Decode token
         */
        $decoded = base64_decode($encodedToken, true);

        if ($decoded === false) {
            throw new Exception('Invalid token encoding');
        }

        /**
         * Extract IV
         */
        $ivLength = openssl_cipher_iv_length($cipher);
        $iv = substr($decoded, 0, $ivLength);

        /**
         * Extract HMAC
         * sha256 binary output = 32 bytes
         */
        $hmac = substr($decoded, $ivLength, 32);

        /**
         * Extract encrypted payload
         */
        $encrypted = substr($decoded, $ivLength + 32);

        if (empty($encrypted)) {
            throw new Exception('Invalid encrypted payload');
        }

        /**
         * Validate HMAC
         */
        $calculatedHmac = hash_hmac(
            'sha256',
            $iv . $encrypted,
            $secret,
            true
        );

        if (!hash_equals($hmac, $calculatedHmac)) {
            throw new Exception('Token integrity validation failed');
        }

        /**
         * Decrypt payload
         */
        $jsonData = openssl_decrypt(
            $encrypted,
            $cipher,
            $encryptionKey,
            OPENSSL_RAW_DATA,
            $iv
        );

        if ($jsonData === false) {
            throw new Exception('Decryption failed');
        }

        /**
         * Decode JSON
         */
        $payload = json_decode($jsonData, true);

        if (!is_array($payload)) {
            throw new Exception('Invalid payload format');
        }

        /**
         * Required fields
         */
        $username = $payload['login_user'] ?? null;
        $timestamp = $payload['time'] ?? null;
        $token = $payload['token'] ?? null;

        if (!$username || !$timestamp || !$token) {
            throw new Exception('Missing payload fields');
        }

        if ((time() - $timestamp) > $tokenLifetime) {
            throw new Exception('SSO token expired');
        }

        /**
         * Validate internal token hash
         */
        $expectedToken = hash_hmac(
            'sha256',
            "{$username},{$timestamp}",
            $secret
        );

        if (!hash_equals($expectedToken, $token)) {
            throw new Exception('Invalid token signature');
        }

        /**
         * SUCCESS
         */
        return [
            'success' => true,
            'payload' => $payload
        ];
    }
}

if(!function_exists('is1Gov')){
    function is1Gov(): bool
    {
        $clientName = strtolower(getClientName() ?: '');
        $instance = strtolower(\EnvUtil::getEnv('APP_INSTANCE') ?: '');

        return $clientName === '1gov' || $instance === '1gov';
    }
}

if (!function_exists('use1GovBranding')) {
    /** The 1Gov look (theme, shell, learner screens): a 1Gov instance reached through the portal, or a dev environment. */
    function use1GovBranding(): bool
    {
        $appEnvironment = strtolower(trim((string) \EnvUtil::getEnv('APP_ENV')));

        return is1Gov() && (is1GovSource() || in_array($appEnvironment, ['dev', 'development', 'local'], true));
    }
}

if (!function_exists('useNewUi')) {
    /**
     * The redesigned learner and admin screens (first built for 1Gov), on every instance. The 1Gov shell, menu, logo,
     * palette and Geist font stay behind use1GovBranding(); everyone else keeps their own menu and gets Inter.
     * One switch so the old markup (still in each else branch) can be brought back in one place.
     */
    function useNewUi(): bool
    {
        return true;
    }
}

if (!function_exists('ogLoEditPage')) {
    /**
     * 1Gov: which learning-object editing page of the Teacher Area this request shows, for the page class that the
     * shared editor styles hang on (1gov-pages.css, "Learning object editing pages"): 'categorize', 'access' or
     * 'editor' (properties and prerequisites, create and edit forms, the inner editors), '' elsewhere. The learner
     * players (op=play...) and the test editor, which already has its own design, are not included.
     */
    function ogLoEditPage(): string
    {
        if (!useNewUi()) {
            return '';
        }
        $route = strtolower((string) ($_GET['r'] ?? ''));
        $module = strtolower((string) ($_GET['modname'] ?? $_POST['modname'] ?? ''));
        $op = strtolower((string) ($_GET['op'] ?? $_POST['op'] ?? ''));
        if ($route === 'adm/userselector/show') {
            // only a learning object's access list; the admin area's other user selectors keep their own look
            return in_array((string) ($_GET['instance'] ?? ''), ['organization', 'pubrepo', 'homerepo'], true) ? 'access' : '';
        }
        if (preg_match('#^(?:lms/)?lomanager(organization|homerepo|repo)/edit$#', $route, $m)) {
            $tables = ['organization' => ['%lms_organization', 'idOrg'], 'homerepo' => ['%lms_homerepo', 'idRepo'], 'repo' => ['%lms_repo', 'idRepo']];
            [$table, $key] = $tables[$m[1]];
            $row = sql_fetch_row(sql_query('SELECT objectType FROM ' . $table . ' WHERE ' . $key . ' = ' . (int) ($_GET['id'] ?? 0)));

            return ($row && $row[0] === 'test') ? '' : 'editor';
        }
        if ($module === 'storage') {
            return $op === 'org_select_sco' ? 'categorize' : 'editor';
        }
        if (in_array($module, ['htmlpage', 'faq', 'glossary', 'link', 'poll', 'item', 'video', 'pdf', 'scorm', 'scormorg'], true) && strpos($op, 'play') !== 0) {
            return 'editor';
        }

        return '';
    }
}

if (!function_exists('ogLoEditContext')) {
    /**
     * 1Gov: the bar at the top of a learning object's Properties, Categorize and Manage access pages: what is being
     * done, to which object (title and type icon, drawn by 1gov-theme.js) and the way back to the object list.
     */
    function ogLoEditContext(string $action, string $title, string $type = '', string $back = 'index.php?r=lms/lomanager/show', string $titleTag = 'p'): string
    {
        $e = static fn ($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8', false); // titles are stored entity-encoded
        $tag = in_array($titleTag, ['h1', 'h2', 'p'], true) ? $titleTag : 'p';

        return '<div class="og-loedit__ctx">'
            . '<span class="og-loedit__ctx-icon" data-og-lotype="' . $e($type === '' ? 'folder' : $type) . '" aria-hidden="true"></span>'
            . '<div class="og-loedit__ctx-text"><span class="og-loedit__ctx-action">' . $e($action) . '</span>'
            . '<' . $tag . ' class="og-loedit__ctx-title">' . $e(strip_tags(html_entity_decode((string) $title, ENT_QUOTES, 'UTF-8'))) . '</' . $tag . '></div>'
            . '<a class="og-loedit__back" href="' . $e($back) . '"><i data-lucide="arrow-left" aria-hidden="true"></i> Back to learning objects</a>'
            . '</div>';
    }
}

if (!function_exists('refuseSupportFormOn1Gov')) {
    /**
     * 1Gov: the built-in support forms are closed (they were abused to send bulk empty emails); support is
     * support.1gov.ng. Called first by every handler that emails a support request: ends the request, nothing is sent.
     */
    function refuseSupportFormOn1Gov(): void
    {
        if (!is1Gov()) {
            return;
        }
        http_response_code(403);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['success' => false, 'message' => 'This support form is closed. Please visit https://support.1gov.ng'], JSON_UNESCAPED_SLASHES);
        exit;
    }
}

if (!function_exists('is1GovDisabledModule')) {
    /**
     * Modules switched off on 1Gov: Inbox (message) and Calendar are covered by Gov email / Gov Calendar,
     * Communications and Contests (games) are not needed.
     */
    function is1GovDisabledModule($module): bool
    {
        return is1Gov() && in_array(strtolower((string) $module), ['message', 'calendar', 'communication', 'games'], true);
    }
}

if (!function_exists('is1GovImportedUsers')) {
    /**
     * The idsts, among the given ones, of users imported from 1Gov (core_user.onegov_id set), keyed by idst.
     * Always empty outside the 1Gov instance.
     */
    function is1GovImportedUsers(array $idsts): array
    {
        static $hasColumn = null;
        $idsts = array_values(array_unique(array_filter(array_map('intval', $idsts))));
        if (empty($idsts) || !is1Gov()) {
            return [];
        }
        // the column check reads INFORMATION_SCHEMA: do it once per request
        $hasColumn = $hasColumn ?? sql_column_exists('core_user', 'onegov_id');
        if (!$hasColumn) {
            return [];
        }
        $imported = [];
        // chunked so a "select all pages" bulk action never builds a huge IN list
        foreach (array_chunk($idsts, 1000) as $chunk) {
            $res = sql_query("SELECT idst FROM core_user WHERE onegov_id IS NOT NULL AND onegov_id <> '' AND idst IN (" . implode(',', $chunk) . ')');
            while ($res && ($row = sql_fetch_assoc($res))) {
                $imported[(int)$row['idst']] = true;
            }
        }

        return $imported;
    }
}

if (!function_exists('is1GovAccountLocked')) {
    /**
     * On 1Gov, accounts are managed in Gov Workspace.
     * - With $idst: the user's password and sign-in details are locked when that user was imported from 1Gov
     *   (core_user.onegov_id set), for everyone; any other user's password stays manageable by the admin.
     * - Without $idst (creating or importing users): only a Super Administrator may do it.
     */
    function is1GovAccountLocked(?int $idst = null): bool
    {
        if (!is1Gov()) {
            return false;
        }
        if ($idst === null) {
            return !isSuperAdmin();
        }

        return $idst > 0 && !empty(is1GovImportedUsers([$idst]));
    }
}

if (!function_exists('canChangeUserPasswords')) {
    /**
     * Whether the current admin may set other users' passwords. On 1Gov passwords live in Gov Workspace: only the
     * platform's own local Super Administrator may, not tenant admins and not a 1Gov Super Administrator working in
     * Platform Administration (who counts as the base Super Administrator there).
     */
    function canChangeUserPasswords(): bool
    {
        return !is1Gov() || (isBaseSuperAdmin() && !\Tangerine365\lib\OneGov\OneGovAuthService::isPlatformScope());
    }
}

if (!function_exists('is1GovSource')) {
    /**
     * Determine whether the current request was sent by the 1Gov source system.
     */
    function is1GovSource(): bool
    {
        $sourceSystem = $_SERVER['HTTP_X_SOURCE_SYSTEM'] ?? '';

        return is_string($sourceSystem) && strcasecmp(trim($sourceSystem), '1Gov') === 0;
    }
}

if (!function_exists('isDev')) {
    function isDev(): bool
    {
        $env = strtolower(trim((string)\EnvUtil::getEnv('APP_ENV')));

        return in_array($env, ['dev', 'development', 'local'], true);
    }
}

if (!function_exists('isProd')) {
    function isProd(): bool
    {
        $env = strtolower(trim((string)\EnvUtil::getEnv('APP_ENV')));

        return in_array($env, ['prod', 'production', 'live'], true);
    }
}

function getCoursesWithPendingApprovalRequests()
{
    $tenant_query = getTenantQuery("learning_course", "c");
     $query = "SELECT cu.idCourse, c.name, COUNT(*) AS waiting_count
                    FROM learning_courseuser AS cu
                    INNER JOIN learning_course AS c
                        ON c.idCourse = cu.idCourse
                    WHERE cu.waiting = 1 
                        $tenant_query 
                    GROUP BY cu.idCourse, c.name
                    ORDER BY waiting_count DESC, c.name ASC";

    $result = sql_query($query);

    if (!$result) {
        return [];
    }

    $courses = [];

    while ($row = sql_fetch_assoc($result)) {
        $courses[] = $row;
    }

    return $courses;
}

function getCourseDates($id_course)
{
    $query = 'SELECT date_begin, date_end
            FROM %lms_course
            WHERE idCourse = ' . (int) $id_course;

    return sql_fetch_row(sql_query($query)) ?: ['', ''];
}

if (!function_exists('accessDenied')) {
    /**
     * Stops the request with a 403: a branded "access denied" page for a browser, JSON for an AJAX call,
     * plain text on the command line. Discards anything already rendered for the page.
     *
     * @param string $message what to tell the user; the default suits a failed permission check
     */
    function accessDenied(string $message = ''): void
    {
        $message = $message ?: "You don't have permission to view this page.";
        while (ob_get_level() > 0) {
            ob_end_clean();
        }
        if (PHP_SAPI === 'cli') {
            exit("Access denied: $message\n");
        }
        if (!headers_sent()) {
            http_response_code(403);
        }

        $ajax = strtolower($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'xmlhttprequest'
            || str_contains(strtolower($_SERVER['HTTP_ACCEPT'] ?? ''), 'application/json')
            || !empty($_REQUEST['is_ajax'])
            || defined('IS_AJAX'); // set by the ajax.server.php / ajax.adm_server.php entry points
        if ($ajax) {
            if (!headers_sent()) {
                header('Content-Type: application/json; charset=utf-8');
            }
            exit(json_encode(['success' => false, 'error' => 'access_denied', 'message' => $message]));
        }

        try {
            $anonymous = \Tangerine365\lib\Tangerine365User::getCurrentUser()->isAnonymous();
        } catch (\Throwable $e) {
            $anonymous = true;
        }
        try {
            $brand = \Tangerine365\lib\Get::sett('color_primary', '') ?: \EnvUtil::getEnv('COLOR_PRIMARY');
            $home = rtrim(\Tangerine365\lib\Get::rel_path('base'), '/') . '/index.php';
        } catch (\Throwable $e) {
            $brand = '';
            $home = '/index.php';
        }
        // only a plain colour value goes into the CSS
        $brand = preg_match('/^(#[0-9a-f]{3,8}|(rgb|hsl)a?\([\d\s.,%]+\))$/i', trim((string) $brand)) ? trim($brand) : '#177248';
        $e = static fn ($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
        $title = $anonymous ? 'Please sign in' : 'Access denied';
        $text = $anonymous ? 'You need to be signed in to see this page.' : $message;

        if (!headers_sent()) {
            header('Content-Type: text/html; charset=utf-8');
        }
        exit('<!doctype html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex"><title>' . $e($title) . '</title>
<style>
:root { --brand: ' . $brand . '; --fg: #18181b; --muted: #71717a; --border: #e4e4e7; --bg: #f8f8f7; --card: #fff; }
@media (prefers-color-scheme: dark) { :root { --fg: #f4f4f5; --muted: #a1a1aa; --border: #27272a; --bg: #0f0f10; --card: #18181b; } }
* { box-sizing: border-box; }
html, body { height: 100%; margin: 0; }
body { display: flex; flex-direction: column; align-items: center; justify-content: center; min-height: 100vh; min-height: 100dvh; padding: 1rem; background: var(--bg); color: var(--fg); font: 400 1rem/1.5 ui-sans-serif, system-ui, -apple-system, "Segoe UI", Roboto, sans-serif; }
main { width: 100%; max-width: 28rem; padding: 2.5rem 2rem 2rem; border: 1px solid var(--border); border-radius: 16px; background: var(--card); box-shadow: 0 1px 2px rgb(0 0 0 / .04), 0 8px 24px rgb(0 0 0 / .06); text-align: center; }
.icon { display: grid; place-items: center; width: 4rem; height: 4rem; margin: 0 auto 1.25rem; border-radius: 50%; background: color-mix(in srgb, var(--brand) 12%, transparent); color: var(--brand); }
.icon svg { width: 1.875rem; height: 1.875rem; }
.code { margin: 0 0 .25rem; color: var(--muted); font-size: .75rem; font-weight: 600; letter-spacing: .08em; text-transform: uppercase; }
h1 { margin: 0 0 .5rem; font-size: 1.375rem; font-weight: 600; line-height: 1.3; }
p.text { margin: 0 auto 1.75rem; max-width: 22rem; color: var(--muted); font-size: .9375rem; }
.actions { display: flex; flex-wrap: wrap; gap: .5rem; justify-content: center; }
.btn { display: inline-flex; gap: .375rem; align-items: center; justify-content: center; min-height: 2.5rem; padding: 0 1.125rem; border: 1px solid var(--border); border-radius: 10px; background: var(--card); color: var(--fg); font: inherit; font-size: .875rem; font-weight: 500; text-decoration: none; cursor: pointer; }
.btn:hover { background: color-mix(in srgb, var(--fg) 5%, var(--card)); }
.btn--primary { border-color: var(--brand); background: var(--brand); color: #fff; }
.btn--primary:hover { background: color-mix(in srgb, var(--brand) 88%, #000); }
.btn:focus-visible { outline: 2px solid var(--brand); outline-offset: 2px; }
.btn svg { width: 1rem; height: 1rem; }
.help { margin: 1.5rem 0 0; color: var(--muted); font-size: .8125rem; }
</style></head>
<body><main role="main" aria-labelledby="t">
<div class="icon" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">'
            . ($anonymous
                ? '<path d="M15 3h4a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2h-4"/><path d="m10 17 5-5-5-5"/><path d="M15 12H3"/>'
                : '<rect width="18" height="11" x="3" y="11" rx="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/>')
            . '</svg></div>
<p class="code">Error 403</p>
<h1 id="t">' . $e($title) . '</h1>
<p class="text">' . $e($text) . '</p>
<div class="actions">
<button type="button" class="btn" id="back" hidden><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m15 18-6-6 6-6"/></svg>Go back</button>
<a class="btn btn--primary" href="' . $e($home) . '">' . ($anonymous ? 'Sign in' : 'Go to home') . '</a>
</div>
' . ($anonymous ? '' : '<p class="help">If you think you should have access, contact your administrator.</p>') . '
</main>
<script>var b=document.getElementById("back");if(history.length>1&&document.referrer){b.hidden=false;b.onclick=function(){history.back();};}</script>
</body></html>');
    }
}
