<?php

/*
 * Emaillogger
 *
 * Copyright (c) 2024 (Zercom Systems)
 * https://zercomsystems.com/
 * License https://www.gnu.org/licenses/old-licenses/gpl-2.0.txt
 */

namespace Plugin\Emaillogger;

use Tangerine365\lib\Audit\AuditLog;

/**
 * Masks credentials in logged email data (passwords, OTPs, tokens, secret URL
 * parameters, auth headers, private keys) before anything is sent to the browser.
 * Stored logs are left untouched; every value the logger UI shows passes through here.
 */
final class EmailLogRedactor
{
    public const MASK = '[REDACTED]';

    /** URL parameters that carry secrets in LMS links but are too generic for AuditLog::isSensitiveKey(). */
    private const URL_PARAM = '/^((random|reg|auth|otp|reset|verify|verification|activation|confirm|confirmation|security|login|access|invite|invitation)_?code|code|key|sig|signature|hash|nonce|ticket|jwt|auth|samlresponse|samlrequest|relaystate|x_amz_(signature|credential|security_token))$/';

    /** Labels whose following value is a credential, e.g. "Temporary Password: x", "Your OTP is 123456". */
    private const LABEL = '(?:(?:temporary|new|initial|one[\s-]?time)\s+(?:password|passcode|code|pin)|password|passcode|passwd|pwd|otp|(?:verification|security|authentication|auth|access|login|reset|activation|confirmation|2fa|mfa|sms|operator|sign[\s-]?in)\s+code|pin(?:\s+code)?|api[\s_-]?key|secret(?:\s+key)?|client\s+secret|(?:access|refresh|auth|bearer|api|reset|session)\s+token|token)';

    /** Up to 40 characters may separate a label from its colon: "password has been changed to: x". */
    private const LABEL_GAP = '[^.:?!<\n]{0,40}?';

    public static function isSensitiveKey(string $key): bool
    {
        $normalised = trim(preg_replace('/[^a-z0-9]+/', '_', strtolower($key)), '_');

        return self::isSecretName($key) || preg_match(self::URL_PARAM, $normalised) === 1;
    }

    /** AuditLog's list of secret key names, also matched case-insensitively ("ReFrEsH_ToKeN"). */
    private static function isSecretName(string $key): bool
    {
        return AuditLog::isSensitiveKey($key) || AuditLog::isSensitiveKey(strtolower($key));
    }

    /**
     * Redacts a free-form value. JSON documents are redacted key by key.
     *
     * @param bool $html true when $text is markup: tags are kept and only text nodes get label matching
     */
    public static function redact(?string $text, bool $html = false): string
    {
        $text = (string)$text;
        if ($text === '') {
            return '';
        }
        $trimmed = ltrim($text);
        if ($trimmed !== '' && ($trimmed[0] === '{' || $trimmed[0] === '[')) {
            $decoded = json_decode($text, true);
            if (is_array($decoded)) {
                return json_encode(self::redactValue($decoded), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
            }
        }

        $text = preg_replace('/-----BEGIN [A-Z ]*PRIVATE KEY-----.*?-----END [A-Z ]*PRIVATE KEY-----/s', self::MASK, $text);
        $text = self::redactUrls($text);
        // Tokens carried in the path of an auth link: /reset-password/<token>, /magic-login/<token>
        $text = preg_replace('#(/[\w-]*(?:reset|verify|verification|activate|activation|magic|login|invite|invitation|confirm|token|auth|sso|password)[\w-]*/)[A-Za-z0-9_\-.%=]{16,}#i', '$1' . self::MASK, $text);
        $text = preg_replace('/\beyJ[A-Za-z0-9_-]{5,}\.[A-Za-z0-9_-]{5,}\.[A-Za-z0-9_-]*/', self::MASK, $text); // JWT
        $text = preg_replace('/\beyJ[A-Za-z0-9+\/_%-]{20,}={0,2}/', self::MASK, $text);                     // base64 JSON token
        $text = preg_replace('/\b(Bearer)\s+(?!\[REDACTED\])[A-Za-z0-9\-._~+\/]+=*/i', '$1 ' . self::MASK, $text);
        $text = preg_replace('/\b(Basic)\s+(?=[A-Za-z0-9+\/]*[0-9+\/=])[A-Za-z0-9+\/]{12,}={0,2}/', '$1 ' . self::MASK, $text);

        // A quoted value ends at its closing quote ("api_key":"x","status":"ok"); otherwise at whitespace.
        $value = '(?:"[^"\n]*"|\'[^\'\n]*\'|' . ($html ? '[^\s<]+' : '\S+') . ')';
        $parts = $html ? preg_split('/(<[^>]*>)/', $text, -1, PREG_SPLIT_DELIM_CAPTURE) : [$text];
        $pending = false; // a label ended one text node ("<b>Password:</b> x"), its value starts the next
        foreach ($parts as $i => $part) {
            if ($i % 2 === 1) {
                continue;
            }
            if ($pending && trim($part) !== '') {
                $part = preg_replace('/\S+/', self::MASK, $part, 1);
                $pending = false;
            }
            $part = preg_replace_callback('/^([ \t]*)([A-Za-z][\w-]*)([ \t]*:[ \t]*)(\S[^\r\n]*)$/m', static function ($m) {
                return self::isSecretName($m[2]) ? $m[1] . $m[2] . $m[3] . self::MASK : $m[0];
            }, $part);
            $part = preg_replace('/\b(' . self::LABEL . ')\b(' . self::LABEL_GAP . ')(\s*[:=]\s*|\s+(?:is|was)\s+)(?!\[REDACTED\])' . $value . '/i', '$1$2$3' . self::MASK, $part);
            if (preg_match('/\b' . self::LABEL . '\b' . self::LABEL_GAP . '(?:[:=]|\s(?:is|was))\s*$/i', $part)) {
                $pending = true;
            }
            $parts[$i] = $part;
        }

        return implode('', $parts);
    }

    /**
     * Recursively redacts sensitive keys and the string values of every other key.
     */
    public static function redactValue($data, int $depth = 0)
    {
        if (is_string($data)) {
            return self::redact($data);
        }
        if (!is_array($data)) {
            return is_object($data) ? self::MASK : $data;
        }
        if ($depth > 8) {
            return self::MASK;
        }
        $clean = [];
        foreach ($data as $key => $value) {
            $clean[$key] = is_string($key) && self::isSensitiveKey($key) ? self::MASK : self::redactValue($value, $depth + 1);
        }

        return $clean;
    }

    /**
     * Masks secret query/fragment parameters (plain, HTML-escaped "&amp;" or URL-encoded "%3F/%26/%3D").
     * URLs nested in a parameter value (redirect=https%3A%2F%2F...%3Ftoken%3D...) are redacted too.
     */
    private static function redactUrls(string $text): string
    {
        return preg_replace_callback('/((?:&amp;|[?&#]|%3F|%26)([A-Za-z0-9_.\-\[\]%]+)(=|%3D))((?:(?!&|%26|#)[^\s"\'<>])+)/i', static function ($m) {
            return self::isSensitiveKey(rawurldecode($m[2])) ? $m[1] . self::MASK : $m[1] . self::redactUrls($m[4]);
        }, $text);
    }
}
