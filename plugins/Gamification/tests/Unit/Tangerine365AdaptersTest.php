<?php

namespace Plugin\Gamification\Tests\Unit;

use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\TestCase;
use Plugin\Gamification\Infrastructure\Tangerine365RequestContext;
use Plugin\Gamification\Infrastructure\Tangerine365TenantEnvironment;
use Plugin\Gamification\Infrastructure\GuardException;
use Plugin\Gamification\Infrastructure\RequestGuard;
use Plugin\Gamification\Infrastructure\TenantScope;
use Plugin\Gamification\Infrastructure\TenantScopeException;

/**
 * The production adapters must use Tangerine365's own ACL, CSRF signature and
 * tenant facilities - checked here against recording stubs of those
 * globals (separate process, so the stubs never leak into other tests).
 */
#[RunTestsInSeparateProcesses]
final class Tangerine365AdaptersTest extends TestCase
{
    protected function setUp(): void
    {
        require_once dirname(__DIR__) . '/Support/tangerine365-adapter-stubs.php';
        $_SERVER['REQUEST_METHOD'] = 'POST';
        $_POST = [];
        unset($_SERVER['HTTP_X_SIGNATURE']);
    }

    public function testPermissionUsesTheGamificationFrameworkAclPath(): void
    {
        $GLOBALS['gmf_checkPerm_allow'] = ['manage'];
        $context = new Tangerine365RequestContext();
        $this->assertTrue($context->hasPermission('manage'));
        $this->assertFalse($context->hasPermission('view'));
        $this->assertSame([['manage', true, 'gamification', 'framework'], ['view', true, 'gamification', 'framework']], $GLOBALS['gmf_checkPerm_calls']);
    }

    public function testCsrfUsesTangerine365SessionSignatureFromFieldOrHeader(): void
    {
        \Tangerine365\lib\Session\SessionManager::getInstance()->getSession()->data['mdsign'] = 'sig-abc';
        $GLOBALS['gmf_checkPerm_allow'] = ['manage'];
        $context = new Tangerine365RequestContext();
        $this->assertSame('sig-abc', $context->sessionCsrfToken());

        $_POST = ['authentic_request' => 'sig-abc', 'name' => 'x'];
        (new RequestGuard($context))->adminWrite();

        $_POST = ['name' => 'x'];
        $_SERVER['HTTP_X_SIGNATURE'] = 'sig-abc';
        (new RequestGuard($context))->adminWrite();

        $_SERVER['HTTP_X_SIGNATURE'] = 'forged';
        try {
            (new RequestGuard($context))->adminWrite();
            $this->fail('forged signature accepted');
        } catch (GuardException $e) {
            $this->assertSame(419, $e->status());
        }

        $_GET = ['authentic_request' => 'sig-abc'];
        unset($_SERVER['HTTP_X_SIGNATURE']);
        try {
            (new RequestGuard($context))->adminWrite();
            $this->fail('a token in the query string must not count for a write');
        } catch (GuardException $e) {
            $this->assertSame(419, $e->status());
        }
    }

    public function testBodyIsPostOnly(): void
    {
        $_GET = ['name' => 'from-query'];
        $_POST = ['name' => 'from-body'];
        $this->assertSame(['name' => 'from-body'], (new Tangerine365RequestContext())->body());
    }

    public function testAnonymousUserIsNotAuthenticated(): void
    {
        $user = \Tangerine365\lib\Tangerine365User::getCurrentUser();
        $user->anonymous = true;
        $this->assertFalse((new Tangerine365RequestContext())->isAuthenticated());
        $this->assertFalse((new Tangerine365TenantEnvironment())->isAuthenticated());
    }

    public function testTenantComesFromTenantContextAndTheUsersOwnTenant(): void
    {
        \TenantContext::$cloud = true;
        \TenantContext::$id = 101;
        \Tangerine365\lib\Tangerine365User::getCurrentUser()->tenantId = 101;
        $this->assertSame(101, TenantScope::fromEnvironment(new Tangerine365TenantEnvironment())->tenantId());

        \TenantContext::$id = 202; // e.g. a forged tenant_data cookie
        $this->expectException(TenantScopeException::class);
        TenantScope::fromEnvironment(new Tangerine365TenantEnvironment());
    }

    public function testEnterpriseIgnoresTenantContext(): void
    {
        \TenantContext::$cloud = false;
        \TenantContext::$id = 202;
        $this->assertNull(TenantScope::fromEnvironment(new Tangerine365TenantEnvironment())->tenantId());
    }
}
