<?php

namespace Plugin\Gamification\Infrastructure;

/**
 * The request facts RequestGuard checks. Production code uses
 * Tangerine365RequestContext (Tangerine365's user, ACL and CSRF signature); tests supply
 * a fake. Keeping the framework calls here lets the guard rules be tested
 * without weakening them.
 */
interface RequestContext
{
    /** Upper-case HTTP method. */
    public function method(): string;

    /** A logged-in, non-anonymous user is present. */
    public function isAuthenticated(): bool;

    public function userId(): ?int;

    /** Tangerine365 ACL check for /framework/admin/gamification/<token>. */
    public function hasPermission(string $token): bool;

    /** The CSRF token the request carries (authentic_request field or X-Signature header). */
    public function submittedCsrfToken(): ?string;

    /** The CSRF token stored in the user's session (Tangerine365's "mdsign"). */
    public function sessionCsrfToken(): ?string;

    /** Request body fields (POST only; never query string or cookies). */
    public function body(): array;
}
