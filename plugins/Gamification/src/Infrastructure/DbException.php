<?php

namespace Plugin\Gamification\Infrastructure;

/**
 * A query or transaction failed. The message never contains the SQL or its
 * values; the driver's own error text is appended when available.
 */
final class DbException extends \RuntimeException
{
}
