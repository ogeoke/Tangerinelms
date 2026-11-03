<?php

namespace Plugin\Gamification\Infrastructure;

/**
 * RequestContext backed by Tangerine365's own facilities:
 * - user: Tangerine365\lib\Tangerine365User::getCurrentUser()
 * - ACL:  checkPerm($token, true, 'gamification', 'framework'), i.e. the
 *         /framework/admin/gamification/{view,manage} roles the plugin
 *         registers in Plugin::install()
 * - CSRF: Tangerine365's per-session signature "mdsign" (Util::getSignature()),
 *         sent as the authentic_request field or the X-Signature header
 *         (the same two places Util::checkSignature() reads).
 *
 * Util::checkSignature() itself is not used as the check because it only
 * redirects non-AJAX requests and lets an invalid AJAX request continue;
 * RequestGuard compares the same token itself and always rejects.
 */
final class Tangerine365RequestContext implements RequestContext
{
    public function method(): string
    {
        return strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET'));
    }

    public function isAuthenticated(): bool
    {
        $user = \Tangerine365\lib\Tangerine365User::getCurrentUser();
        return $user !== null && $user->isLoggedIn() && !$user->isAnonymous();
    }

    public function userId(): ?int
    {
        $user = \Tangerine365\lib\Tangerine365User::getCurrentUser();
        return $user !== null ? ((int)$user->getIdSt() ?: null) : null;
    }

    public function hasPermission(string $token): bool
    {
        return (bool)\checkPerm($token, true, 'gamification', 'framework');
    }

    public function submittedCsrfToken(): ?string
    {
        $token = $_POST['authentic_request'] ?? ($_SERVER['HTTP_X_SIGNATURE'] ?? null);
        return is_string($token) && $token !== '' ? $token : null;
    }

    public function sessionCsrfToken(): ?string
    {
        $session = \Tangerine365\lib\Session\SessionManager::getInstance()->getSession();
        $token = ($session && $session->has('mdsign')) ? $session->get('mdsign') : null;
        return is_string($token) && $token !== '' ? $token : null;
    }

    /**
     * The POST body as the browser sent it.
     *
     * Contract (Tangerine365's FilterInput::clean_input_data(), boot step
     * BOOT_INPUT "filteringInput", logged as "Sanitize the input."): every
     * POST scalar goes through addslashes() exactly once, for Tangerine365's own
     * legacy SQL. The plugin binds every value as a typed parameter, so the
     * escaping is reversed here - stripslashes() is the exact inverse of
     * addslashes(), so a backslash the learner or admin typed (escaped to two
     * by Tangerine365) comes back as one. Only when Tangerine365 actually ran that step: if
     * a request did not pass through it, the values are taken as they are
     * and no genuine backslash is lost.
     */
    public function body(): array
    {
        return self::fromTangerine365($_POST, self::tangerine365EscapedInput());
    }

    /** Whether Tangerine365's input filter ran for this request (Boot logs the step). */
    public static function tangerine365EscapedInput(): bool
    {
        return class_exists('\\Boot', false) && in_array('Sanitize the input.', (array)\Boot::$log_array, true);
    }

    /** The request values as submitted: Tangerine365's addslashes() undone once, when it was applied. */
    public static function fromTangerine365(array $post, bool $escaped): array
    {
        return $escaped ? self::unslash($post) : $post;
    }

    /** Undoes addslashes() on the values (keys are never slashed). */
    public static function unslash(array $values): array
    {
        foreach ($values as $key => $value) {
            $values[$key] = is_array($value) ? self::unslash($value) : (is_string($value) ? stripslashes($value) : $value);
        }
        return $values;
    }
}
