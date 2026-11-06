<?php

namespace Plugin\Gamification\Infrastructure;

use Plugin\Gamification\Events\Actor;

/**
 * The actor of the current PHP request (Streak Tracking S2), from server
 * state only - never from request input:
 *
 *   command line (cli / phpdbg)       system: imports, scheduled tasks, the
 *                                     event worker
 *   web request, authenticated user   that user: Tangerine365User::getCurrentUser(),
 *                                     logged in and not anonymous (the same
 *                                     facts Tangerine365RequestContext gives
 *                                     RequestGuard)
 *   anything else                     unknown (anonymous session, REST call
 *                                     without a user session, Tangerine365 not
 *                                     loaded, an error reading it)
 */
final class Tangerine365Actor
{
    public static function current(): Actor
    {
        if (in_array(PHP_SAPI, ['cli', 'phpdbg'], true)) {
            return Actor::system();
        }
        try {
            if (!class_exists('\\Tangerine365\\lib\\Tangerine365User')) {
                return Actor::unknown();
            }
            $user = \Tangerine365\lib\Tangerine365User::getCurrentUser();
            if ($user === null || !$user->isLoggedIn() || $user->isAnonymous()) {
                return Actor::unknown();
            }
            $id = (int)$user->getIdSt();
            return $id > 0 ? Actor::user($id) : Actor::unknown();
        } catch (\Throwable $e) {
            return Actor::unknown();
        }
    }
}
