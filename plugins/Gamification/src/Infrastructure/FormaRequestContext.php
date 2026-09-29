<?php

namespace Plugin\Gamification\Infrastructure;

/**
 * RequestContext backed by Forma's own facilities:
 * - user: FormaLms\lib\FormaUser::getCurrentUser()
 * - ACL:  checkPerm($token, true, 'gamification', 'framework'), i.e. the
 *         /framework/admin/gamification/{view,manage} roles the plugin
 *         registers in Plugin::install()
 * - CSRF: Forma's per-session signature "mdsign" (Util::getSignature()),
 *         sent as the authentic_request field or the X-Signature header
 *         (the same two places Util::checkSignature() reads).
 *
 * Util::checkSignature() itself is not used as the check because it only
 * redirects non-AJAX requests and lets an invalid AJAX request continue;
 * RequestGuard compares the same token itself and always rejects.
 */
final class FormaRequestContext implements RequestContext
{
    public function method(): string
    {
        return strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET'));
    }

    public function isAuthenticated(): bool
    {
        $user = \FormaLms\lib\FormaUser::getCurrentUser();
        return $user !== null && $user->isLoggedIn() && !$user->isAnonymous();
    }

    public function userId(): ?int
    {
        $user = \FormaLms\lib\FormaUser::getCurrentUser();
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
        $session = \FormaLms\lib\Session\SessionManager::getInstance()->getSession();
        $token = ($session && $session->has('mdsign')) ? $session->get('mdsign') : null;
        return is_string($token) && $token !== '' ? $token : null;
    }

    public function body(): array
    {
        return $_POST;
    }
}
