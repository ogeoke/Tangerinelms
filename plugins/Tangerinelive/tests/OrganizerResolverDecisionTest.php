<?php

use PHPUnit\Framework\TestCase;

if (!defined('IN_TANGERINE365')) {
    define('IN_TANGERINE365', true);
}

require_once dirname(__DIR__) . '/Features/lib/OrganizerResolver.php';

use Plugin\Tangerinelive\Features\Lib\OrganizerResolver;

/**
 * OrganizerResolver::decide() is the pure decision matrix behind "Tangerine365
 * instructor -> Microsoft 365 user -> Teams organizer" (Phase 2 §2): prefer
 * the instructor's own Microsoft 365 account when it resolves, otherwise
 * fall back to the configured default organizer, otherwise give up (resolve()
 * turns a null here into a ProviderException with a clear configuration
 * error, per the brief — "never fabricate or guess an organizer").
 */
final class OrganizerResolverDecisionTest extends TestCase
{
    public function testPrefersInstructorEmailWhenItResolvesOnGraph(): void
    {
        $result = OrganizerResolver::decide('instructor@contoso.com', true, 'default@contoso.com');
        $this->assertSame('instructor@contoso.com', $result);
    }

    public function testFallsBackToDefaultWhenInstructorEmailDoesNotResolve(): void
    {
        $result = OrganizerResolver::decide('instructor@contoso.com', false, 'default@contoso.com');
        $this->assertSame('default@contoso.com', $result);
    }

    public function testFallsBackToDefaultWhenInstructorHasNoEmail(): void
    {
        $result = OrganizerResolver::decide('', false, 'default@contoso.com');
        $this->assertSame('default@contoso.com', $result);
    }

    public function testReturnsNullWhenNeitherResolves(): void
    {
        $result = OrganizerResolver::decide('instructor@contoso.com', false, '');
        $this->assertNull($result);
    }

    public function testReturnsNullWhenNoInstructorEmailAndNoDefault(): void
    {
        $result = OrganizerResolver::decide('', false, '');
        $this->assertNull($result);
    }

    public function testIgnoresInstructorEmailFlagWhenEmailIsEmptyEvenIfFlagIsTrue(): void
    {
        // Defensive: an empty email string can never "resolve", regardless of
        // what the caller passed for $instructorResolvesOnGraph.
        $result = OrganizerResolver::decide('', true, 'default@contoso.com');
        $this->assertSame('default@contoso.com', $result);
    }

    public function testTrimsWhitespaceOnlyDefaultOrganizerToNull(): void
    {
        $result = OrganizerResolver::decide('', false, '   ');
        $this->assertNull($result);
    }
}
