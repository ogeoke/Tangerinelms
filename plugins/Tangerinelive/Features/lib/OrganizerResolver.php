<?php
declare(strict_types=1);

namespace Plugin\Tangerinelive\Features\Lib;

defined('IN_FORMA') or exit('Direct access is forbidden.');

/**
 * Resolves who a Teams online meeting is created "as" (the organizer), given
 * a TangerineLive meeting's creator (a Forma LMS user) and this tenant's
 * resolved Teams config:
 *
 *   Forma instructor -> Microsoft 365 user -> Teams online meeting organizer
 *
 * Strategy (matches the Phase 2 brief — do not hardcode an organizer, do not
 * assume every LMS user has a Microsoft account):
 *   1. If the Forma creator's email address resolves to a real user in the
 *      configured Microsoft Entra tenant (GET /users/{email}), use that user
 *      as the organizer.
 *   2. Otherwise, fall back to the tenant's configured `default_organizer`
 *      (an M365 UPN/email set once by the admin), if one is configured.
 *   3. If neither resolves, throw a ProviderException describing exactly
 *      what's missing — never fabricate or guess an organizer.
 *
 * The application access policy Microsoft requires for app-only Graph calls
 * (see the Phase 2 final report) is scoped per organizer object ID by the
 * tenant admin outside of this application, so an organizer this resolver
 * picks may still be rejected by Graph with 403 if that policy hasn't been
 * granted to them — that surfaces as a normal ProviderException from the
 * Graph call itself, not from this resolver.
 */
final class OrganizerResolver
{
    /** @var array<string, ?string> in-process cache: creator user id -> resolved organizer */
    private static array $cache = [];

    /**
     * Clears the in-process resolution cache. Never called by production
     * code (a single PHP request only ever resolves one organizer per
     * creator+tenant, so the cache never needs clearing within a request) —
     * exists so tests can isolate resolve() calls from each other instead of
     * one test's cached result silently leaking into the next.
     */
    public static function resetCacheForTesting(): void
    {
        self::$cache = [];
    }

    /**
     * Returns the Microsoft Graph user identifier (UPN/email or object id)
     * to use as the organizer, or throws ProviderException('msteams',
     * 'organizer_resolve', ...) if none can be resolved.
     */
    public static function resolve(MicrosoftGraphClient $client, array $config, int $creatorUserId): string
    {
        $cacheKey = $creatorUserId . ':' . ($config['ms_tenant_id'] ?? '');
        if (array_key_exists($cacheKey, self::$cache) && self::$cache[$cacheKey] !== null) {
            return self::$cache[$cacheKey];
        }

        $instructorEmail = self::getInstructorEmail($creatorUserId);
        $defaultOrganizer = trim((string)($config['default_organizer'] ?? ''));

        // IMPORTANT: only a genuine 404 ("this identifier is not a Microsoft
        // 365 user") is treated as "does not resolve" and allowed to fall
        // back to the default organizer. Any infrastructure/permission
        // problem (401/403/429/5xx/network) is NOT swallowed here — it
        // propagates as a ProviderException, so a broken Graph integration
        // can never silently reroute every meeting to the default organizer
        // without anyone noticing (Phase 2.1 §4).
        $instructorResolves = $instructorEmail !== '' && self::checkInstructorOnGraph($client, $instructorEmail);

        $organizer = self::decide($instructorEmail, $instructorResolves, $defaultOrganizer);

        if ($organizer === null) {
            \ApplicationLogger::logError('Tangerinelive: Teams organizer resolution failed.', [
                'component' => 'tangerinelive',
                'event' => 'teams.organizer.resolve.failed',
                'creator_id' => $creatorUserId,
                'instructor_email_present' => $instructorEmail !== '',
                'default_organizer_configured' => $defaultOrganizer !== '',
            ]);

            throw new ProviderException(
                'msteams',
                'organizer_resolve',
                null,
                $instructorEmail === ''
                    ? 'Unable to resolve a Microsoft Teams organizer: the meeting creator has no email address on file, and no default organizer is configured for Microsoft Teams.'
                    : 'Unable to resolve a Microsoft Teams organizer: "' . $instructorEmail . '" does not appear to have a Microsoft 365 account, and no default organizer is configured for Microsoft Teams. Ask your administrator to set a default organizer, or verify the instructor\'s Microsoft 365 email address.'
            );
        }

        self::$cache[$cacheKey] = $organizer;

        return $organizer;
    }

    /**
     * The pure decision at the heart of resolve(), extracted so it can be
     * unit-tested without a live Graph client, a database, or a Forma user
     * session. Returns the organizer to use, or null if none can be
     * resolved (resolve() turns null into a ProviderException).
     *
     * Deliberately does NOT re-verify the default organizer against Graph
     * here (that would mean a Graph call on every single resolution) — Test
     * Connection is where the default organizer is validated proactively.
     */
    public static function decide(string $instructorEmail, bool $instructorResolvesOnGraph, string $defaultOrganizer): ?string
    {
        if ($instructorEmail !== '' && $instructorResolvesOnGraph) {
            return $instructorEmail;
        }

        $defaultOrganizer = trim($defaultOrganizer);
        if ($defaultOrganizer !== '') {
            return $defaultOrganizer;
        }

        return null;
    }

    private static function getInstructorEmail(int $userId): string
    {
        if ($userId <= 0) {
            return '';
        }

        try {
            $aclManager = \FormaLms\lib\Forma::getAclManager();
            $user = $aclManager->getUser($userId, null);
            if (empty($user) || empty($user['userid'])) {
                return '';
            }

            $formaUser = new \FormaLms\lib\FormaUser($user['userid']);

            return trim((string)($formaUser->getEmail() ?? ''));
        } catch (\Throwable $e) {
            return '';
        }
    }

    /**
     * GET /users/{upnOrEmail} — 200 means the identifier resolves to a real
     * user in the configured Microsoft Entra tenant; a genuine 404 means it
     * doesn't (safe to fall back to the default organizer). Every other
     * outcome — 401, 403, 429, 5xx, or a network-level failure (which
     * MicrosoftGraphClient::request() itself turns into a ProviderException
     * after retries are exhausted) — is a Graph/infrastructure problem, NOT
     * evidence the instructor lacks an account, and is deliberately left to
     * propagate rather than being caught and treated as "not found". Do not
     * add a broad catch(\Throwable) here — that is exactly the bug this
     * method exists to prevent (Phase 2.1 §4).
     */
    private static function checkInstructorOnGraph(MicrosoftGraphClient $client, string $upnOrEmail): bool
    {
        $result = $client->get('/users/' . rawurlencode($upnOrEmail) . '?$select=id,userPrincipalName');

        return self::classifyInstructorLookup($result['code'], $result['body']);
    }

    /**
     * The actual "is this instructor a real Microsoft 365 user, or an
     * infrastructure problem?" decision (Phase 2.1 §4's core fix), extracted
     * as a pure function of (code, body) so it's directly unit-testable
     * without a live Graph client, HTTP mocking, or a Forma user/ACL
     * dependency. checkInstructorOnGraph() above is the only caller in
     * production; tests call this directly.
     *
     * Returns true (200, real user), false (404, genuinely not a user) —
     * throws ProviderException for every other outcome, since none of them
     * mean "this instructor lacks an account".
     */
    public static function classifyInstructorLookup(int $code, ?array $body): bool
    {
        if ($code === 200 && !empty($body['id'])) {
            return true;
        }

        if ($code === 404) {
            return false;
        }

        \ApplicationLogger::logError('Tangerinelive: Teams organizer lookup failed (infrastructure error, not falling back).', [
            'component' => 'tangerinelive',
            'event' => 'teams.organizer.resolve.failed',
            'http_status' => $code,
        ]);

        throw new ProviderException('msteams', 'organizer_resolve', $code, self::graphLookupFailureMessage($code));
    }

    private static function graphLookupFailureMessage(int $code): string
    {
        switch (true) {
            case $code === 401:
                return 'Unable to verify the meeting creator\'s Microsoft 365 account: authentication with Microsoft Graph failed or expired.';
            case $code === 403:
                return 'Unable to verify the meeting creator\'s Microsoft 365 account: Microsoft Graph denied the request (insufficient permissions).';
            case $code === 429:
                return 'Unable to verify the meeting creator\'s Microsoft 365 account: Microsoft Graph rate limit exceeded. Please try again shortly.';
            case $code >= 500:
                return 'Unable to verify the meeting creator\'s Microsoft 365 account: Microsoft Graph is currently unavailable. Please try again shortly.';
            default:
                return 'Unable to verify the meeting creator\'s Microsoft 365 account: Microsoft Graph returned an unexpected response (HTTP ' . $code . ').';
        }
    }
}
