<?php
declare(strict_types=1);

namespace Plugin\Tangerinelive\Features\Lib;

defined('IN_TANGERINE365') or exit('Direct access is forbidden.');

final class SecretCodec
{
    public static function encrypt(array $secrets): string
    {
        $json = json_encode($secrets);
        if ($json === false) {
            $json = '{}';
        }

        $encrypted = \Tangerine365\lib\Encryption\SSLEncryption::encryptString($json);

        return is_string($encrypted) ? $encrypted : '';
    }

    public static function decrypt(?string $encoded): array
    {
        $encoded = trim((string)$encoded);
        if ($encoded === '') {
            return [];
        }

        $decrypted = \Tangerine365\lib\Encryption\SSLEncryption::decryptString($encoded);
        if (!is_string($decrypted) || $decrypted === '') {
            return [];
        }

        $decoded = json_decode($decrypted, true);

        return is_array($decoded) ? $decoded : [];
    }

    public static function maskForDisplay(string $secretValue): string
    {
        return $secretValue !== '' ? '********' : '';
    }
}
