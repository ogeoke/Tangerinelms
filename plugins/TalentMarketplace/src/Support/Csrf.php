<?php

namespace Plugin\TalentMarketplace\Support;

/** The session token every change (a POST) must carry, so another site cannot make a signed-in person change something. */
final class Csrf
{
    public static function token(): string
    {
        if (empty($_SESSION['talentmarketplace_token'])) {
            $_SESSION['talentmarketplace_token'] = bin2hex(random_bytes(16));
        }

        return (string)$_SESSION['talentmarketplace_token'];
    }

    /** true for a POST that carries the right token */
    public static function valid(): bool
    {
        $sent = (string)($_POST['token'] ?? '');

        return ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && $sent !== '' && hash_equals(self::token(), $sent);
    }

    /**
     * The LMS itself refuses any POST that does not carry its own request signature (Util::checkSignature) and signs the person out, so every form carries it too.
     * Empty outside the LMS (the tests).
     */
    public static function signatureField(): string
    {
        if (!class_exists('\Util') || !method_exists('\Util', 'getSignature')) {
            return '';
        }

        return '<input type="hidden" name="authentic_request" value="' . Text::h((string) \Util::getSignature()) . '">';
    }

    /** a hidden field for forms */
    public static function field(): string
    {
        return '<input type="hidden" name="token" value="' . Text::h(self::token()) . '">';
    }
}
