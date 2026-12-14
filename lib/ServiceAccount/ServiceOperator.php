<?php

namespace Tangerine365\lib\ServiceAccount;

/**
 * Vendor service account: the shared login (core_user.is_service_account = 1) must be followed by a
 * personal operator code belonging to that account (core_service_operator.idst). The verified operator
 * is kept in session and stamped on every audit row.
 */
final class ServiceOperator
{
    public const SESSION_PENDING = 'validateoperator';
    public const SESSION_OPERATOR = 'service_operator';
    public const SESSION_PENDING_OPERATOR = 'service_operator_pending';
    public const SESSION_SETUP_SECRET = 'service_operator_setup_secret';
    public const MAX_ATTEMPTS = 3;
    private const ISSUER = 'Tangerine365';

    public static function isServiceAccount($idst): bool
    {
        $res = sql_query('SELECT is_service_account FROM core_user WHERE idst = ' . (int)$idst);
        $row = $res ? sql_fetch_assoc($res) : null;

        return !empty($row['is_service_account']);
    }

    /** Flagged AND has an active operator. A flagged account without operators falls back to the account's own 2FA (no lock-out). */
    public static function requiresOperator($idst): bool
    {
        return self::isServiceAccount($idst) && self::activeCount((int)$idst) > 0;
    }

    /** Honours the same DISABLE_2FA kill switch as the regular 2FA. */
    public static function secondFactorRequired(): bool
    {
        return !filter_var(\EnvUtil::getEnv('DISABLE_2FA') ?? false, FILTER_VALIDATE_BOOLEAN);
    }

    /** 'email' | 'authenticator' | 'both': the 2FA method configured for the service account, applied to its operators. */
    public static function method(int $idst): string
    {
        return \Tangerine2FA::get2FAConfig($idst)['twofa_method'] ?: 'email';
    }

    public static function secretOf(int $idOperator): string
    {
        $res = sql_query('SELECT twofa_secret FROM core_service_operator WHERE id_operator = ' . $idOperator);
        $row = $res ? sql_fetch_assoc($res) : null;

        return (string)($row['twofa_secret'] ?? '');
    }

    /** Needs to enrol an authenticator app before they can verify. */
    public static function needsAuthenticatorSetup(int $idst, array $operator): bool
    {
        return in_array(self::method($idst), ['authenticator', 'both'], true) && self::secretOf($operator['id']) === '';
    }

    public static function usesEmail(int $idst): bool
    {
        return in_array(self::method($idst), ['email', 'both'], true);
    }

    /** @return array{secret:string,qrCode:string} a fresh secret (kept in session) and its QR image */
    public static function startSetup(array $operator): array
    {
        $session = \Tangerine365\lib\Session\SessionManager::getInstance()->getSession();
        $secret = $session->get(self::SESSION_SETUP_SECRET);
        $tfa = new \RobThree\Auth\TwoFactorAuth(self::ISSUER);
        if (!$secret) {
            $secret = $tfa->createSecret();
            $session->set(self::SESSION_SETUP_SECRET, $secret);
            $session->save();
        }
        $label = (\Tangerine365\lib\Get::site_title() ?? self::ISSUER) . ':' . $operator['email'];
        try {
            require_once \Tangerine365\lib\Tangerine365::inc(_lib_ . '/phpqrcode/qrlib.php');
            ob_start();
            \QRcode::png($tfa->getQRText($label, $secret), null, QR_ECLEVEL_M, 6);
            $image = ob_get_clean();
            $qr = $image ? 'data:image/png;base64,' . base64_encode($image) : $tfa->getQRCodeImageAsDataUri($label, $secret);
        } catch (\Throwable $e) {
            $qr = $tfa->getQRCodeImageAsDataUri($label, $secret);
        }

        return ['secret' => $secret, 'qrCode' => $qr];
    }

    /** Confirms the first authenticator code against the session secret and saves it for the operator. */
    public static function finishSetup(array $operator, string $code): bool
    {
        $session = \Tangerine365\lib\Session\SessionManager::getInstance()->getSession();
        $secret = (string)$session->get(self::SESSION_SETUP_SECRET);
        if ($secret === '' || !preg_match('/^\d{6}$/', trim($code)) || !(new \RobThree\Auth\TwoFactorAuth(self::ISSUER))->verifyCode($secret, trim($code))) {
            return false;
        }
        sql_query("UPDATE core_service_operator SET twofa_secret = '" . sql_escape_string($secret) . "' WHERE id_operator = " . (int)$operator['id']);
        $session->remove(self::SESSION_SETUP_SECRET);
        $session->save();

        return true;
    }

    /** Accepts the emailed code and/or the operator's own authenticator code, depending on the configured method. */
    public static function verifySecondFactor(int $idst, array $operator, string $code): bool
    {
        $code = trim($code);
        if (!preg_match('/^\d{6}$/', $code)) { // also keeps Tangerine2FA's unescaped query safe
            return false;
        }
        $method = self::method($idst);
        if (in_array($method, ['email', 'both'], true) && self::verifyOtp($idst, $operator, $code)) {
            return true;
        }
        $secret = self::secretOf($operator['id']);

        return in_array($method, ['authenticator', 'both'], true) && $secret !== ''
            && (new \RobThree\Auth\TwoFactorAuth(self::ISSUER))->verifyCode($secret, $code);
    }

    /** Only super admins may be service accounts. */
    public static function isSuperAdmin(int $idst): bool
    {
        return \Tangerine365\lib\Tangerine365::getAclManager()->getUserLevelId($idst) === ADMIN_GROUP_GODADMIN;
    }

    /** @return array<int,array{userid:string,name:string,operators:int}> super admins whose username contains $query, with their active operator count */
    public static function suggestSuperAdmins(string $query, int $limit = 20): array
    {
        $acl = \Tangerine365\lib\Tangerine365::getAclManager();
        $godadmin = (int)$acl->getGroupST(ADMIN_GROUP_GODADMIN);
        $res = sql_query('SELECT u.idst, u.userid, u.firstname, u.lastname FROM core_user u JOIN ' . $acl->_getTableGroupMembers()
            . ' g ON g.idstMember = u.idst AND g.idst = ' . $godadmin
            . " WHERE u.userid LIKE '%" . sql_escape_string(addcslashes($query, '%_')) . "%'" . getTenantQuery('core_user', 'u') . ' ORDER BY u.userid');
        $out = [];
        while ($res && count($out) < $limit && ($row = sql_fetch_assoc($res))) {
            $out[] = ['userid' => $acl->relativeId($row['userid']), 'name' => trim($row['lastname'] . ' ' . $row['firstname']), 'operators' => self::activeCount((int)$row['idst'])];
        }

        return $out;
    }

    /** @return array{id:int,name:string,email:string}|null operator of this service account owning the code */
    public static function verify(string $code, int $idst): ?array
    {
        $code = trim($code);
        if ($code === '') {
            return null;
        }
        $res = sql_query('SELECT id_operator, name, email, code_hash FROM core_service_operator WHERE active = 1 AND idst = ' . $idst);
        // ponytail: linear scan, fine for a handful of vendor staff
        while ($res && ($row = sql_fetch_assoc($res))) {
            if (password_verify($code, $row['code_hash'])) {
                return ['id' => (int)$row['id_operator'], 'name' => $row['name'], 'email' => $row['email']];
            }
        }

        return null;
    }

    /**
     * Emails a one-time code to the operator's own address (never the shared account mailbox, never copied
     * to other recipients), so the sign-in is tied to the person and not just to the code.
     *
     * @return array{success:bool,message:string}
     */
    public static function sendOtp(int $idst, array $operator): array
    {
        \Tangerine2FA::init();
        if (\Tangerine2FA::hasOtpRateLimitExceeded($idst, $operator['email'])) {
            return ['success' => false, 'message' => 'Too many codes requested. Try again in a few minutes.'];
        }
        $otp = \Tangerine2FA::generateOtp($idst, $operator['email']);
        if (empty($otp['success'])) {
            return ['success' => false, 'message' => $otp['message']];
        }
        $name = htmlspecialchars($operator['name'], ENT_QUOTES, 'UTF-8');
        $body = "<p>Dear $name,</p><p>Use this sign-in code for the service account:</p>"
            . "<p style='font-size: 24px; letter-spacing: 2px;text-align:center;'><strong>{$otp['otp']}</strong></p>"
            . '<p>If you did not just enter your operator code, contact the account administrator immediately. Do not share this code.</p>';
        $sent = self::sendPrivately($operator['email'], 'Your service account sign-in code', $body);

        return ['success' => $sent, 'message' => $sent ? 'Code sent' : 'The code could not be emailed. Please try again.'];
    }

    /**
     * Emails an operator their access code, so it is not lost when the admin forgets to copy it. The wording
     * "operator code is:" is what EmailLogRedactor masks in the email log.
     */
    public static function sendCode(string $username, array $operator, bool $regenerated = false): bool
    {
        $h = static fn ($v) => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
        $url = $h(\Tangerine365\lib\Get::site_url());
        $body = "<p>Dear {$h($operator['name'])},</p>"
            . '<p>An administrator ' . ($regenerated ? 'gave you a new operator code for' : 'added you as an operator of') . " the service account <strong>{$h($username)}</strong>."
            . ($regenerated ? ' Your previous code no longer works.' : '') . '</p>'
            . '<p>Your operator code is:</p>'
            . "<p style='font-size: 24px; letter-spacing: 2px;text-align:center;'><strong>{$h($operator['code'])}</strong></p>"
            . "<p>Sign in to the service account at <a href=\"$url\">$url</a>, then enter this code when asked.</p>"
            . '<p>The code is personal: what you do after entering it is recorded under your name. Do not share it. If you did not expect this email, contact the account administrator.</p>';

        return self::sendPrivately($operator['email'], $regenerated ? 'Your new service account operator code' : 'You are now a service account operator', $body);
    }

    /** Sends at once (never queued, so the code is not stored) to this address only, without the system email copies. */
    private static function sendPrivately(string $email, string $subject, string $body): bool
    {
        try {
            $sent = \Tangerine365\lib\Mailer\Tangerine365Mailer::getInstance()->SendMail([$email], $subject, $body, null, [], [MAIL_NO_SYSTEM_COPIES => true], false);
        } catch (\Throwable $e) {
            error_log('ServiceOperator: email not sent (' . get_class($e) . ')');

            return false;
        }

        return ($sent[$email] ?? false) === true;
    }

    public static function verifyOtp(int $idst, array $operator, string $otp): bool
    {
        $otp = trim($otp);
        if (!preg_match('/^\d{6}$/', $otp)) { // also keeps Tangerine2FA's unescaped query safe
            return false;
        }
        \Tangerine2FA::init();
        $res = \Tangerine2FA::validateOtp($otp, $operator['email'], $idst);
        if (!empty($res['success'])) {
            \Tangerine2FA::deleteOtp($idst, $operator['email']);

            return true;
        }

        return false;
    }

    /** Creates an operator for a service account; returns the one-time code (only the hash is stored). */
    public static function create(int $idst, string $name, string $email): string
    {
        do {
            $code = strtoupper(bin2hex(random_bytes(4)));
        } while (self::verify($code, $idst) !== null);
        sql_query('INSERT INTO core_service_operator (idst, name, email, code_hash, active) VALUES (' . $idst . ", '"
            . sql_escape_string($name) . "', '" . sql_escape_string($email) . "', '" . sql_escape_string(password_hash($code, PASSWORD_DEFAULT)) . "', 1)");

        return $code;
    }

    /**
     * Replaces an operator's code. The previous code stops working at once; the new one is returned only here
     * (just its hash is stored). Returns null when the operator does not exist.
     */
    public static function regenerate(int $idOperator): ?string
    {
        $idst = self::operatorAccount($idOperator);
        if ($idst === null) {
            return null;
        }
        do {
            $code = strtoupper(bin2hex(random_bytes(4)));
        } while (self::verify($code, $idst) !== null);
        sql_query("UPDATE core_service_operator SET code_hash = '" . sql_escape_string(password_hash($code, PASSWORD_DEFAULT)) . "' WHERE id_operator = " . $idOperator);

        return $code;
    }

    public static function activeCount(int $idst): int
    {
        $res = sql_query('SELECT COUNT(*) AS c FROM core_service_operator WHERE active = 1 AND idst = ' . $idst);
        $row = $res ? sql_fetch_assoc($res) : null;

        return (int)($row['c'] ?? 0);
    }

    public static function emailTaken(int $idst, string $email): bool
    {
        $res = sql_query('SELECT 1 AS x FROM core_service_operator WHERE active = 1 AND idst = ' . $idst . " AND LOWER(email) = '" . sql_escape_string(strtolower($email)) . "'");

        return $res && (bool)sql_fetch_assoc($res);
    }

    public static function setFlag(int $idst, bool $flag): void
    {
        sql_query('UPDATE core_user SET is_service_account = ' . ($flag ? '1' : 'NULL') . ' WHERE idst = ' . $idst);
    }

    public static function activate(int $idOperator): void
    {
        sql_query('UPDATE core_service_operator SET active = 1 WHERE id_operator = ' . $idOperator);
    }

    public static function deactivate(int $idOperator): void
    {
        sql_query('UPDATE core_service_operator SET active = 0 WHERE id_operator = ' . $idOperator);
    }

    public static function isActive(int $idOperator): bool
    {
        $res = sql_query('SELECT active FROM core_service_operator WHERE id_operator = ' . $idOperator);
        $row = $res ? sql_fetch_assoc($res) : null;

        return !empty($row['active']);
    }

    /** Permanently removes an operator and any pending email code for them (their hashed code and authenticator secret go with the row). */
    public static function delete(int $idOperator): void
    {
        $res = sql_query('SELECT idst, email FROM core_service_operator WHERE id_operator = ' . $idOperator);
        $row = $res ? sql_fetch_assoc($res) : null;
        sql_query('DELETE FROM core_service_operator WHERE id_operator = ' . $idOperator);
        if ($row) {
            sql_query('DELETE FROM core_auth_tokens WHERE useridst = ' . (int)$row['idst'] . " AND email = '" . sql_escape_string($row['email']) . "'");
        }
    }

    /** @return array<int,array> service accounts (flagged, or un-flagged with operators left), each with its operators */
    public static function accounts(): array
    {
        $accounts = [];
        // flagged accounts, plus un-flagged ones that still have operators (active or inactive) so the flag is easy to restore
        $res = sql_query('SELECT idst, userid, firstname, lastname, email, valid, is_service_account FROM core_user'
            . ' WHERE (is_service_account = 1 OR idst IN (SELECT idst FROM core_service_operator))'
            . getTenantQuery('core_user') . ' ORDER BY userid');
        while ($res && ($row = sql_fetch_assoc($res))) {
            $row['operators'] = [];
            $row['flagged'] = !empty($row['is_service_account']);
            $accounts[(int)$row['idst']] = $row;
        }
        if ($accounts) {
            $res = sql_query('SELECT id_operator, idst, name, email, active FROM core_service_operator WHERE idst IN (' . implode(',', array_keys($accounts)) . ') ORDER BY name');
            while ($res && ($row = sql_fetch_assoc($res))) {
                $accounts[(int)$row['idst']]['operators'][] = $row;
            }
        }

        return $accounts;
    }

    /** @return array{idst:int,userid:string,is_service_account:mixed}|null */
    public static function findUser(string $username): ?array
    {
        $userid = \Tangerine365\lib\Tangerine365::getAclManager()->absoluteId(trim($username));
        $res = sql_query("SELECT idst, userid, is_service_account FROM core_user WHERE userid = '" . sql_escape_string($userid) . "'" . getTenantQuery('core_user'));
        $row = $res ? sql_fetch_assoc($res) : null;

        return $row ?: null;
    }

    public static function operatorAccount(int $idOperator): ?int
    {
        $res = sql_query('SELECT idst FROM core_service_operator WHERE id_operator = ' . $idOperator);
        $row = $res ? sql_fetch_assoc($res) : null;

        return $row ? (int)$row['idst'] : null;
    }

    /**
     * True when this session was opened by a named operator of a service account. The base account (signed in without an
     * operator, id 0) and ordinary admins are not operator sessions.
     */
    public static function isOperatorSession(): bool
    {
        $op = self::current();

        return $op !== null && !empty($op['id']);
    }

    /** @return array{id:int,name:string}|null operator verified in the current session */
    public static function current(): ?array
    {
        try {
            $op = \Tangerine365\lib\Session\SessionManager::getInstance()->getSession()->get(self::SESSION_OPERATOR);
        } catch (\Throwable $e) {
            return null;
        }

        return is_array($op) ? $op : null;
    }
}
