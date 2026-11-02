<?php

namespace Plugin\Gamification\Integration\Tangerine365;

use Plugin\Gamification\Events\NormalizedEvent;
use Plugin\Gamification\Repositories\LmsSourceRepository;

/**
 * core.user.logged_in -> user.login
 *
 * Sources (one canonical Tangerine365 event, payload ['user' => Tangerine365User,
 * 'authenticated' => bool, 'method' => string]):
 *   lib/lib.authenticationmanager.php login()       password / social plugins, after
 *       saveUser() put the user in the session and wrote core_user.lastenter;
 *       authenticated = false while a second factor is still required
 *   HomepageAdmController::validateotp()            the second factor verified (method "otp")
 *   HomepageAdmController::sso()                    a token sign-in that started a session (method "sso")
 * Older emitters without "authenticated" fall back to Tangerine365User::required2FA().
 *
 * Genuine, complete sign-ins only: no anonymous user, no pending second
 * factor. Page loads, token validation (REST), session restoration, OTP
 * requests and failed OTPs raise no event.
 *
 * Occurrence: "login:<lastenter as stored>" - the sign-in time Tangerine365
 * persisted, so the password step and its OTP completion, or a redelivery,
 * resolve to one sign-in.
 */
final class LoginEventAdapter implements Tangerine365EventAdapter
{
    public function capture(string $tangerine365Event, array $args): array
    {
        $user = $args['user'] ?? null;
        if (!is_object($user) || !method_exists($user, 'getIdSt')) {
            return [];
        }
        if (method_exists($user, 'isAnonymous') && $user->isAnonymous()) {
            return [];
        }
        if (array_key_exists('authenticated', $args)) {
            if ($args['authenticated'] !== true) {
                return [];
            }
        } elseif (method_exists($user, 'required2FA') && $user->required2FA()) {
            return [];
        }
        $userId = Payload::id($user->getIdSt());
        return $userId > 0 ? [['user_id' => $userId]] : [];
    }

    public function normalize(array $capture, LmsSourceRepository $source, \DateTimeImmutable $observedAt): array
    {
        $userId = (int)$capture['user_id'];
        $signedIn = $source->lastSignIn($userId);
        if ($signedIn === null) {
            return [];
        }
        return [NormalizedEvent::create('user.login', $userId, $observedAt, [], 'login:' . Payload::stamp($signedIn))->withCompletedAt(Payload::instant($signedIn))]; // core_user.lastenter
    }
}
