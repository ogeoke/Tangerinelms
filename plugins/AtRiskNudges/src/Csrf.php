<?php

namespace Plugin\AtRiskNudges;

/** The session token every change (a POST) must carry, plus the request signature the LMS itself asks for. */
final class Csrf
{
    private static function token(): string
    {
        if (empty($_SESSION['atrisknudges_token'])) {
            $_SESSION['atrisknudges_token'] = bin2hex(random_bytes(16));
        }

        return (string)$_SESSION['atrisknudges_token'];
    }

    public static function valid(): bool
    {
        $sent = (string)($_POST['token'] ?? '');

        return ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && $sent !== '' && hash_equals(self::token(), $sent);
    }

    public static function fields(): string
    {
        return '<input type="hidden" name="token" value="' . Text::h(self::token()) . '">'
            . \Plugin\KnowledgeAssistant\Core\Support\Signature::field();
    }
}
