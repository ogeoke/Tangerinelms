<?php

namespace Plugin\Gamification\Infrastructure;

/** The tenant could not be established safely, or a record belongs to another tenant. */
final class TenantScopeException extends \RuntimeException
{
}
