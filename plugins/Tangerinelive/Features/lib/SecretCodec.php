<?php
declare(strict_types=1);

namespace Plugin\Tangerinelive\Features\Lib;

defined('IN_FORMA') or exit('Direct access is forbidden.');

/**
 * Encrypts/decrypts provider secrets (client secrets, cached Graph access
 * tokens) before they are persisted, using the LMS's existing SSLEncryption
 * helper (lib/Encryption/SSLEncryption.php), already used elsewhere in this
 * codebase for tenant/API-facing values (api/lib/api.tenant.php and others).
 *
 * KNOWN LIMITATION (documented per Phase 2 instructions rather than inventing
 * new cryptography): SSLEncryption uses a static cipher key/IV hardcoded in
 * its own source file, not a per-install secret derived from an environment
 * variable or a KMS/vault. This protects stored secrets against a
 * database-only exposure (a SQL dump, a leaked DB backup) but NOT against
 * anyone with read access to the application source code, since the
 * decryption key ships in the repository. See the Phase 2 final report for
 * the recommended Phase 3 improvement.
 */
final class SecretCodec
{
    /**
     * Encrypts an associative array of secret values into a single string
     * safe to store in a TEXT/NVARCHAR(MAX) column.
     */
    public static function encrypt(array $secrets): string
    {
        $json = json_encode($secrets);
        if ($json === false) {
            $json = '{}';
        }

        $encrypted = \FormaLms\lib\Encryption\SSLEncryption::encryptString($json);

        return is_string($encrypted) ? $encrypted : '';
    }

    /**
     * Reverses encrypt(). Returns [] for empty/invalid/corrupted input rather
     * than throwing, so a decryption failure degrades to "not configured"
     * instead of a fatal error.
     */
    public static function decrypt(?string $encoded): array
    {
        $encoded = trim((string)$encoded);
        if ($encoded === '') {
            return [];
        }

        $decrypted = \FormaLms\lib\Encryption\SSLEncryption::decryptString($encoded);
        if (!is_string($decrypted) || $decrypted === '') {
            return [];
        }

        $decoded = json_decode($decrypted, true);

        return is_array($decoded) ? $decoded : [];
    }

    /**
     * Masks a secret for display in the admin UI: never echo the real value
     * back, only whether one is currently set.
     */
    public static function maskForDisplay(string $secretValue): string
    {
        return $secretValue !== '' ? '********' : '';
    }
}
