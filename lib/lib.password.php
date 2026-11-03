<?php

/*
 * Tangerine365 - The E-Learning Suite
 *
 * Copyright (c) 2013-2026 (Tangerine365)
 * https://www.tangerinelms.com
 * License https://www.gnu.org/licenses/old-licenses/gpl-2.0.txt
 *
 * based on FORMA - The E-Learning Suite, Copyright (c) 2013-2023 (Forma), https://www.formalms.org
 * from docebo 4.0.5 CE 2008-2012 (c) docebo
 * License https://www.gnu.org/licenses/old-licenses/gpl-2.0.txt
 */

defined('IN_TANGERINE365') or exit('Direct access is forbidden.');

define('PASSWORD_INCORRECT', 0);
define('PASSWORD_CORRECT', 1);
define('PASSWORD_UPDATE', 2);

define('PASSWORD_MD5', 0);

class Password
{
    private $policies;
    private $algorithm_default;
    private $algorithm_options;
    private $password;
    /**
     * @var string[]
     */
    public array $algorithm_functions;

    /**
     * Password constructor.
     *
     * @param $password String containing unencrypted password
     *
     * @return Password
     */
    public function __construct($password)
    {
        $this->policies = PasswordPolicies::check($password);
        $this->password = $password;
        $this->algorithm_default = Tangerine365\lib\Get::sett('pass_algorithm', PASSWORD_BCRYPT);
        $this->algorithm_options = [
            PASSWORD_BCRYPT => [
                'cost' => 10,
            ],
        ];
        $this->algorithm_functions = [
            PASSWORD_BCRYPT => 'password_verify_php',
            PASSWORD_MD5 => 'password_verify_md5',
        ];
    }

    /**
     * Returns the password's informations.
     *
     * @param $password
     *
     * @return array
     */
    public function info($password)
    {
        $result = [
            'algorithm' => null,
            'options' => null,
        ];
        $info = password_get_info($password);
        if ($info['algo'] == 0) {
            if (preg_match('/^[a-f0-9]{32}$/', $password)) {
                $result['algorithm'] = PASSWORD_MD5;
            } else {
                $result['algorithm'] = false;
            }
        } else {
            $result['algorithm'] = $info['algo'];
            $result['options'] = $info['options'];
        }

        return $result;
    }

    private function generate_hash($algorithm)
    {
        if($algorithm == 1){
            $algorithm = PASSWORD_BCRYPT;
        }
        $options = @$this->algorithm_options[$algorithm];
        if ($algorithm === PASSWORD_MD5) {
            return md5($this->password);
        } else {
            if (isset($options)) {
                return password_hash($this->password, $algorithm, $options);
            } else {
                return password_hash($this->password, $algorithm);
            }
        }
    }

    /**
     * Returns the hash of the password.
     *
     * @param bool $algorithm
     *
     * @return bool|false|string
     */
    public function hash($algorithm = false)
    {
        if (!$algorithm) {
            $algorithm = $this->algorithm_default;
        }

        return $this->generate_hash($algorithm);
    }

    private function password_verify_php($text)
    {
        return password_verify($this->password, $text);
    }

    private function password_verify_md5($text)
    {
        // ponytail: md5 kept only to verify legacy hashes; hash_equals avoids the loose "0e..." comparison
        return hash_equals((string) $text, $this->generate_hash(PASSWORD_MD5));
    }

    private function verify_password_by_algorithm($hash, $algorithm = false)
    {
        if ($algorithm) {
            $algorithm = $this->algorithm_functions[$algorithm];

            return $this->$algorithm($hash);
        } else {
            foreach ($this->algorithm_functions as $function) {
                if ($this->$function($hash)) {
                    return true;
                }
            }
        }
    }

    /**
     * Verify the password.
     *
     * @param $text
     *
     * @return int
     */
    public function verify($text)
    {
        $info = $this->info($text);
        $default_alg = $this->algorithm_default;
        // IF VERIFIED WITH DEFAULT ALGORITHM
        if ($info['algorithm'] == $default_alg && $this->verify_password_by_algorithm($text, $default_alg)) {
            return PASSWORD_CORRECT;
        }
        // IF VERIFIED WITH OTHER ALGORITHM
        elseif ($this->verify_password_by_algorithm($text)) {
            return PASSWORD_UPDATE;
        }
        // IF NOT VERIFIED
        else {
            return PASSWORD_INCORRECT;
        }
    }

    /**
     * Returns the password policies.
     *
     * @return PasswordPolicies
     */
    public function policies()
    {
        return $this->policies;
    }
}

class PasswordPolicies
{
    private $valid;
    private $messages = [];

    public function __construct($valid, $messages = [])
    {
        $this->valid = $valid;
        $this->messages = $messages;
    }

    public static function check($password)
    {
        $policies = [
            'pass_min_char' => Tangerine365\lib\Get::sett('pass_min_char'),
            'pass_max_char' => Tangerine365\lib\Get::sett('pass_max_char'),
            'pass_alfanumeric' => Tangerine365\lib\Get::sett('pass_alfanumeric'),
            'pass_specialchars' => Tangerine365\lib\Get::sett('pass_specialchars'),
            'pass_min_digits' => Tangerine365\lib\Get::sett('pass_min_digits'),
            'pass_min_lower' => Tangerine365\lib\Get::sett('pass_min_lower'),
            'pass_min_upper' => Tangerine365\lib\Get::sett('pass_min_upper'),
            'pass_min_nonalphanum' => Tangerine365\lib\Get::sett('pass_min_nonalphanum'),
        ];
        $result = true;
        $messages = [];
        foreach ($policies as $policy => $value) {
            if (method_exists(__CLASS__, $policy)) {
                $message = self::$policy($password, $value);
            } else {
                $message = false;
            }

            if (isset($value) && $message) {
                $result = false;
                $messages[] = $message;
            }
        }
        return new self($result, $messages);
    }

    public function messages()
    {
        return $this->messages;
    }

    public function valid()
    {
        return $this->valid;
    }

    public static function describe(): array
    {
        $rules = [];

        $min = (int) \Tangerine365\lib\Get::sett('pass_min_char', 0);
        $max = (int) \Tangerine365\lib\Get::sett('pass_max_char', 0);

        $alphaNum = \Tangerine365\lib\Get::sett('pass_alfanumeric') === 'on';
        $special  = \Tangerine365\lib\Get::sett('pass_specialchars') === 'on';

        $minDigits = (int) \Tangerine365\lib\Get::sett('pass_min_digits', 0);
        $minLower  = (int) \Tangerine365\lib\Get::sett('pass_min_lower', 0);
        $minUpper  = (int) \Tangerine365\lib\Get::sett('pass_min_upper', 0);
        $minNonAl  = (int) \Tangerine365\lib\Get::sett('pass_min_nonalphanum', 0);

        if ($min > 0) {
            $rules[] = sprintf(
                'Password must be at least %d characters long',
                $min
            );
        }

        if ($max > 0) {
            $rules[] = sprintf(
                'Password must be no more than %d characters long',
                $max
            );
        }

        if ($alphaNum) {
            $rules[] = 'Password must contain letters and numbers';
        }

        if ($special) {
            $rules[] = 'Password must contain at least one special character';
        }

        if ($minDigits > 0) {
            $rules[] = sprintf(
                'Password must contain at least %d digit(s)',
                $minDigits
            );
        }

        if ($minLower > 0) {
            $rules[] = sprintf(
                'Password must contain at least %d lowercase letter(s)',
                $minLower
            );
        }

        if ($minUpper > 0) {
            $rules[] = sprintf(
                'Password must contain at least %d uppercase letter(s)',
                $minUpper
            );
        }

        if ($minNonAl > 0) {
            $rules[] = sprintf(
                'Password must contain at least %d non-alphanumeric character(s)',
                $minNonAl
            );
        }

        if (!$rules) {
            $rules[] = 'Choose a strong password';
        }

        return $rules;
    }

    private static function pass_min_char($password, $policy)
    {
        if (strlen($password) < $policy) {
            return Lang::t('_PASSWORD_TOO_SHORT', 'configuration');
        } else {
            return false;
        }
    }

    private static function pass_alfanumeric($password, $policy)
    {
        if ($policy == 'on') {
            if (!preg_match('/[a-z]/i', $password) || !preg_match('/[0-9]/', $password)) {
                return Lang::t('_ERR_PASSWORD_MUSTBE_ALPHA', 'configuration');
            }
        }

        return false;
    }

    private static function pass_min_digits($password, $policy)
    {
        $policy = (int)$policy;
        if ($policy > 0 && preg_match_all('/[[:digit:]]/u', $password) < $policy) {
            return Lang::t('_ERR_PASSWORD_MIN_DIGITS', 'configuration');
        }
        return false;
    }

    private static function pass_min_lower($password, $policy)
    {
        $policy = (int)$policy;
        if ($policy > 0 && preg_match_all('/[[:lower:]]/u', $password) < $policy) {
            return Lang::t('_ERR_PASSWORD_MIN_LOWER', 'configuration');
        }
        return false;
    }

    private static function pass_min_upper($password, $policy)
    {
        $policy = (int)$policy;
        if ($policy > 0 && preg_match_all('/[[:upper:]]/u', $password) < $policy) {
            return Lang::t('_ERR_PASSWORD_MIN_UPPER', 'configuration');
        }
        return false;
    }

    private static function pass_min_nonalphanum($password, $policy)
    {
        $policy = (int)$policy;
        if ($policy > 0 && preg_match_all('/[^[:upper:][:lower:][:digit:]]/u', $password) < $policy) {
            return Lang::t('_ERR_PASSWORD_MIN_NONALPHANUM', 'configuration');
        }
        return false;
    }

    private static function pass_max_char($password, $policy)
    {
        // If policy is null/empty/0, treat as "no max"
        if (!isset($policy) || $policy === '' || (int) $policy <= 0) {
            return false;
        }

        if (strlen($password) > (int) $policy) {
            // Reuse existing translation if you have one; otherwise add a new lang key.
            return Lang::t('_PASSWORD_TOO_LONG', 'configuration');
        }

        return false;
    }

    private static function pass_specialchars($password, $policy)
    {
        // When enabled, require at least one non-alphanumeric character
        if ($policy === 'on') {
            if (!preg_match('/[^a-zA-Z0-9]/', $password)) {
                return Lang::t('_ERR_PASSWORD_MUSTBE_SPECIALCHAR', 'configuration');
            }
        }

        return false;
    }
}
