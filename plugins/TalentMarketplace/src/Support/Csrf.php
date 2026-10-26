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

    /** a hidden field for forms */
    public static function field(): string
    {
        return '<input type="hidden" name="token" value="' . Text::h(self::token()) . '">';
    }
}
