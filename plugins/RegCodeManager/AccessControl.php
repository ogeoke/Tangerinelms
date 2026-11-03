<?php
/*
 * TangerineSupport
 *
 * Copyright (c) 2024 (Zercom Systems)
 * https://zercomsystems.com/
 * License https://www.gnu.org/licenses/old-licenses/gpl-2.0.txt
 */

namespace Plugin\RegCodeManager;

defined('IN_TANGERINE365') or exit('Direct access is forbidden.');

require_once _base_ . '/lib/lib.form.php';

use Doctrine\Migrations\Tools\Console\Command\StatusCommand;
use Form;

class AccessControl
{
    //.sql_get_limit(1,0,true);

    public static function validateCode(string $email, string $code): bool
    {
        $currentDate = date('Y-m-d H:i:s');
        $query = "SELECT COUNT(*) AS cnt FROM core_registration_codes WHERE email = '$email' AND code = '$code' AND used = 0 AND (expires_at IS NULL OR expires_at > '$currentDate')";

        $result = sql_query($query);

        $total = ($result && sql_num_rows($result) > 0)
            ? (int) sql_fetch_assoc($result)['cnt']
            : 0;

        return $total > 0;
    }

    public static function markCodeUsed(string $email): bool
    {
        $res = sql_query("UPDATE core_registration_codes SET used = 1 WHERE email = '$email' AND used = 0");

        return $res ? true : false;
    }

    public static function getInputField($errors)
    {
        $output = '';
        $regCode = isset($_POST['register']['regcodeman_regcode'])
            ? stripslashes($_POST['register']['regcodeman_regcode'])
            : \Tangerine365\lib\Get::req('regcode', DOTY_STRING, '');

        $error = (isset($errors) && isset($errors['regcodeman_regcode']));
        $errorMessage = $errors['regcodeman_regcode']['msg'] ?? '';
        $readonlyAttr = !empty($regCode) ? 'readonly' : '';

        $output .= '
        <div class="auth-page__input-container">
        <label for="regcodeman_regcode">Registration Code</label>
        <input
            class="' . ($error ? 'has-error' : '') . '"
            id="regcodeman_regcode"
            name="register[regcodeman_regcode]"
            value="' . htmlspecialchars($regCode) . '"
            required
            type="text"
            placeholder="Registration Code"
            ' . $readonlyAttr . '
        />
        </div>
        ';
        if ($error) {
            $output .= '<small class="auth-page__error">* ' . $errorMessage . '</small>';
        }

        return $output;
    }
}
