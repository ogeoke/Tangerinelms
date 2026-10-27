<?php

namespace Plugin\Gamification\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Plugin\Gamification\Infrastructure\GuardException;
use Plugin\Gamification\Infrastructure\RequestGuard;
use Plugin\Gamification\Tests\Support\FakeRequestContext;

final class RequestGuardTest extends TestCase
{
    private FakeRequestContext $ctx;

    protected function setUp(): void
    {
        $this->ctx = new FakeRequestContext();
        $this->ctx->body = ['name' => 'Gold'];
    }

    private function assertRefused(int $status, callable $call): void
    {
        try {
            $call();
            $this->fail('expected refusal ' . $status);
        } catch (GuardException $e) {
            $this->assertSame($status, $e->status());
            $this->assertSame(false, $e->toArray()['ok']);
        }
    }

    public function testAdminWriteWithManagePermissionAndValidTokenIsAccepted(): void
    {
        $input = (new RequestGuard($this->ctx))->adminWrite();
        $this->assertSame('Gold', $input->string('name', 50));
    }

    public function testMissingManagePermissionIsRejected(): void
    {
        $this->ctx->permissions = ['view'];
        $this->assertRefused(403, fn() => (new RequestGuard($this->ctx))->adminWrite());
    }

    public function testMissingOrInvalidCsrfTokenIsRejected(): void
    {
        foreach ([null, '', 'tok-12', 'TOK-123', 'tok-123 '] as $submitted) {
            $this->ctx->submittedToken = $submitted;
            $this->assertRefused(419, fn() => (new RequestGuard($this->ctx))->adminWrite());
        }
        $this->ctx->submittedToken = 'tok-123';
        $this->ctx->sessionToken = null;
        $this->assertRefused(419, fn() => (new RequestGuard($this->ctx))->adminWrite());
    }

    public function testWrongHttpMethodIsRejectedBeforeAnythingElse(): void
    {
        foreach (['GET', 'PUT', 'DELETE', 'HEAD'] as $method) {
            $this->ctx->method = $method;
            $this->assertRefused(405, fn() => (new RequestGuard($this->ctx))->adminWrite());
        }
    }

    public function testUnauthenticatedIsRejected(): void
    {
        $this->ctx->authenticated = false;
        $this->assertRefused(401, fn() => (new RequestGuard($this->ctx))->adminWrite());
        $this->ctx->authenticated = true;
        $this->ctx->userId = null;
        $this->assertRefused(401, fn() => (new RequestGuard($this->ctx))->adminWrite());
    }

    public function testChecksRunInOrderMethodAuthPermissionCsrf(): void
    {
        $this->ctx->method = 'GET';
        $this->ctx->authenticated = false;
        $this->ctx->permissions = [];
        $this->ctx->submittedToken = null;
        $this->assertRefused(405, fn() => (new RequestGuard($this->ctx))->adminWrite());
        $this->ctx->method = 'POST';
        $this->assertRefused(401, fn() => (new RequestGuard($this->ctx))->adminWrite());
        $this->ctx->authenticated = true;
        $this->assertRefused(403, fn() => (new RequestGuard($this->ctx))->adminWrite());
        $this->ctx->permissions = ['manage'];
        $this->assertRefused(419, fn() => (new RequestGuard($this->ctx))->adminWrite());
    }

    public function testAdminReadNeedsViewButNoCsrf(): void
    {
        $this->ctx->method = 'GET';
        $this->ctx->permissions = ['view'];
        $this->ctx->submittedToken = null;
        (new RequestGuard($this->ctx))->adminRead();
        $this->ctx->permissions = [];
        $this->assertRefused(403, fn() => (new RequestGuard($this->ctx))->adminRead());
    }

    public function testUnknownPermissionTokenIsADeveloperError(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        (new RequestGuard($this->ctx))->requirePermission('admin');
    }

    public function testActorComesFromTheSession(): void
    {
        $this->ctx->body = ['actor_id' => 1, 'created_by' => 1];
        $this->assertSame(42, (new RequestGuard($this->ctx))->actorId());
    }
}
