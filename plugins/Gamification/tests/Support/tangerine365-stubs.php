<?php

/*
 * Minimal stand-ins for the Tangerine365 globals that db/DbConn.php and its drivers
 * call. Loaded only by the test suite (Tangerine365Runtime::load()), and only when
 * the real classes/functions are not already present.
 */

namespace Tangerine365\lib {
    if (!class_exists(Get::class, false)) {
        final class Get
        {
            public static function cfg($key, $default = null)
            {
                return $default;
            }
        }
    }
}

namespace {
    if (!function_exists('logError')) {
        function logError($parsedQuery, $exception = null)
        {
            \Plugin\Gamification\Tests\Support\Tangerine365Runtime::$loggedErrors[] = $exception instanceof \Throwable ? $exception->getMessage() : (string)$parsedQuery;
        }
    }

    if (!class_exists('Events', false)) {
        final class Events
        {
            public static function trigger($name, $payload = [])
            {
                return $payload;
            }
        }
    }
}
