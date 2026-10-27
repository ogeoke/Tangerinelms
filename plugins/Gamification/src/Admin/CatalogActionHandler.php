<?php

namespace Plugin\Gamification\Admin;

use Plugin\Gamification\Catalog\CatalogException;
use Plugin\Gamification\Infrastructure\GuardException;
use Plugin\Gamification\Infrastructure\GuardedInput;
use Plugin\Gamification\Infrastructure\RequestGuard;

/**
 * A catalog page's write actions (Levels, Badges, Achievements), independent
 * of HTTP output:
 *
 *   RequestGuard::adminWrite()   POST + signed in + manage + CSRF, first
 *     -> "op" from the page's allow-list
 *     -> the tenant-scoped catalog service (ids resolved only there, so
 *        another tenant's id is "not found"; tenant_id is never read)
 *
 * Returns [HTTP status, JSON payload]. Controllers never touch catalog or
 * grant tables themselves.
 */
abstract class CatalogActionHandler
{
    /** Fields that come from trusted server context only: submitting one is refused. */
    private const SERVER_OWNED = ['tenant_id', 'tenant', 'created_by', 'updated_by', 'actor_id', 'user_tenant', 'awarded_by', 'unlocked_by'];

    protected RequestGuard $guard;

    public function __construct(RequestGuard $guard)
    {
        $this->guard = $guard;
    }

    /** @return string[] the operations this page accepts */
    abstract protected function operations(): array;

    /** Performs one validated operation; returns the success payload (without "ok"). */
    abstract protected function perform(string $op, GuardedInput $input, int $actorId): array;

    /** @return array{0: int, 1: array} */
    public function handle(): array
    {
        try {
            $input = $this->guard->adminWrite();
            $forged = array_values(array_intersect(array_map('strtolower', array_map('strval', array_keys($input->raw()))), self::SERVER_OWNED));
            if ($forged) {
                throw new GuardException('Please check the highlighted fields.', GuardException::INVALID, array_fill_keys($forged, 'This field cannot be submitted.'));
            }
            $op = $input->enum('op', $this->operations());
            return [200, ['ok' => true] + $this->perform($op, $input, $this->guard->actorId())];
        } catch (GuardException $e) {
            return [$e->status(), $e->toArray()];
        } catch (CatalogException $e) {
            return [$e->status(), $e->toArray()];
        }
    }

    /** The form fields of a save, as raw strings, for the service's own validation. */
    protected static function fields(GuardedInput $input, array $names): array
    {
        $raw = $input->raw();
        $out = [];
        foreach ($names as $name) {
            $value = $raw[$name] ?? null;
            $out[$name] = is_string($value) || is_int($value) ? $value : null;
        }
        return $out;
    }
}
