<?php

namespace Plugin\Gamification\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Plugin\Gamification\Infrastructure\TenantScope;
use Plugin\Gamification\Infrastructure\TenantScopeException;
use Plugin\Gamification\Tests\Support\FakeTenantEnvironment;

final class TenantScopeTest extends TestCase
{
    public function testEnterpriseInstanceIsAlwaysNullScope(): void
    {
        // Even a stray tenant cookie/session value on an Enterprise install changes nothing.
        $scope = TenantScope::fromEnvironment(new FakeTenantEnvironment(false, true, null, 55));
        $this->assertTrue($scope->isEnterprise());
        $this->assertNull($scope->tenantId());
        $this->assertNull($scope->insertValue());
        $this->assertSame('tenant_id IS NULL', $scope->predicate());
        $this->assertSame('g.tenant_id IS NULL', $scope->predicate('g'));
    }

    public function testCloudTenantUserGetsTheirOwnTenant(): void
    {
        $scope = TenantScope::fromEnvironment(new FakeTenantEnvironment(true, true, 101, 101));
        $this->assertSame(101, $scope->tenantId());
        $this->assertSame(101, $scope->insertValue());
        $this->assertSame('tenant_id = 101', $scope->predicate());
        $this->assertSame(101, TenantScope::fromEnvironment(new FakeTenantEnvironment(true, true, 101, null))->tenantId(), 'no request context: the user\'s tenant');
    }

    public function testRequestCannotSwitchACloudUserToAnotherTenant(): void
    {
        // e.g. a forged tenant_data cookie naming tenant 202 for a tenant-101 user
        $this->expectException(TenantScopeException::class);
        TenantScope::fromEnvironment(new FakeTenantEnvironment(true, true, 101, 202));
    }

    public function testNonTenantUserOnCloudMainInstanceIsNullScope(): void
    {
        $scope = TenantScope::fromEnvironment(new FakeTenantEnvironment(true, true, null, null));
        $this->assertTrue($scope->isEnterprise());
        $this->assertSame('tenant_id IS NULL', $scope->predicate());
    }

    public function testNonTenantUserCannotEnterATenantContext(): void
    {
        $this->expectException(TenantScopeException::class);
        TenantScope::fromEnvironment(new FakeTenantEnvironment(true, true, null, 202));
    }

    public function testCloudRequiresASignedInUser(): void
    {
        $this->expectException(TenantScopeException::class);
        TenantScope::fromEnvironment(new FakeTenantEnvironment(true, false, null, 101));
    }

    public function testTrustedScopesNeverUseZero(): void
    {
        $this->assertNull(TenantScope::forTenant(null)->tenantId());
        $this->assertSame(5, TenantScope::forTenant(5)->tenantId());
        foreach ([0, -1] as $bad) {
            try {
                TenantScope::forTenant($bad);
                $this->fail('accepted tenant ' . $bad);
            } catch (\InvalidArgumentException $e) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function testOwnershipChecks(): void
    {
        $a = TenantScope::forTenant(101);
        $enterprise = TenantScope::forTenant(null);
        $this->assertTrue($a->owns(['tenant_id' => 101]));
        $this->assertTrue($a->owns(['tenant_id' => '101']), 'drivers return strings');
        $this->assertFalse($a->owns(['tenant_id' => 202]));
        $this->assertFalse($a->owns(['tenant_id' => null]), 'a tenant never owns Enterprise rows');
        $this->assertFalse($a->owns(['tenant_id' => '101abc']));
        $this->assertFalse($a->owns(['id' => 1]), 'rows without tenant_id are not owned');
        $this->assertTrue($enterprise->owns(['tenant_id' => null]));
        $this->assertFalse($enterprise->owns(['tenant_id' => 101]), 'Enterprise never owns tenant rows');
        $this->assertFalse($enterprise->owns(['tenant_id' => 0]), '0 is not Enterprise');
        $a->assertOwns(['tenant_id' => 101]);
        $this->expectException(TenantScopeException::class);
        $a->assertOwns(['tenant_id' => 202], 'badge');
    }

    public function testPredicateAliasIsValidated(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        TenantScope::forTenant(1)->predicate('x; DROP');
    }
}
