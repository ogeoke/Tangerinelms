<?php

namespace Plugin\Gamification\Infrastructure;

/**
 * Server-side gate for Gamification actions. Controllers call it first:
 *
 *   $input = RequestGuard::current()->adminWrite();   // POST + signed-in + manage + CSRF
 *   $db    = Db::current();                            // TenantScope from the LMS runtime
 *   ... repository / service work with $input->int('id'), $input->string('name', 150) ...
 *
 * Every refusal is a GuardException carrying the HTTP status to answer
 * with. Hiding a button in the UI is never relied on.
 */
final class RequestGuard
{
    public const VIEW = 'view';
    public const MANAGE = 'manage';

    private RequestContext $context;

    public function __construct(RequestContext $context)
    {
        $this->context = $context;
    }

    public static function current(): self
    {
        return new self(new Tangerine365RequestContext());
    }

    /**
     * An admin change: POST, a signed-in user, the Gamification "manage"
     * permission and a valid CSRF token. Returns the validated body reader.
     *
     * @throws GuardException
     */
    public function adminWrite(): GuardedInput
    {
        $this->requireMethod('POST');
        $this->requireAuthenticated();
        $this->requirePermission(self::MANAGE);
        $this->requireCsrf();
        return new GuardedInput($this->context->body());
    }

    /**
     * A learner's own action (e.g. joining a challenge): POST, a signed-in
     * user and a valid CSRF token. No admin permission: what the learner may
     * do is decided by the service, for the signed-in user only.
     *
     * @throws GuardException
     */
    public function learnerWrite(): GuardedInput
    {
        $this->requireMethod('POST');
        $this->requireAuthenticated();
        $this->requireCsrf();
        return new GuardedInput($this->context->body());
    }

    /**
     * An admin read (e.g. a JSON profile fetch): a signed-in user with
     * "view"; GET or POST. No CSRF needed because nothing changes.
     *
     * @throws GuardException
     */
    public function adminRead(): void
    {
        $this->requireMethod('GET', 'POST');
        $this->requireAuthenticated();
        $this->requirePermission(self::VIEW);
    }

    /** @throws GuardException */
    public function requireMethod(string ...$allowed): void
    {
        $allowed = array_map('strtoupper', $allowed);
        if (!in_array($this->context->method(), $allowed, true)) {
            throw new GuardException('This action requires ' . implode(' or ', $allowed) . '.', GuardException::METHOD_NOT_ALLOWED);
        }
    }

    /** @throws GuardException */
    public function requireAuthenticated(): void
    {
        if (!$this->context->isAuthenticated() || !$this->context->userId()) {
            throw new GuardException('Please sign in.', GuardException::UNAUTHENTICATED);
        }
    }

    /** @throws GuardException */
    public function requirePermission(string $token): void
    {
        if (!in_array($token, [self::VIEW, self::MANAGE], true)) {
            throw new \InvalidArgumentException('Unknown Gamification permission.');
        }
        if (!$this->context->hasPermission($token)) {
            throw new GuardException('You do not have permission to do this.', GuardException::FORBIDDEN);
        }
    }

    /** @throws GuardException */
    public function requireCsrf(): void
    {
        $expected = $this->context->sessionCsrfToken();
        $submitted = $this->context->submittedCsrfToken();
        if ($expected === null || $submitted === null || !hash_equals($expected, $submitted)) {
            throw new GuardException('Your session has expired or the request could not be verified. Reload the page and try again.', GuardException::CSRF);
        }
    }

    /** Id of the signed-in user performing the action (for audit columns). */
    public function actorId(): int
    {
        $this->requireAuthenticated();
        return (int)$this->context->userId();
    }
}
