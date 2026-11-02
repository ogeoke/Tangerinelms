<?php
declare(strict_types=1);

namespace Plugin\Tangerinelive\Features\Lib;

defined('IN_TANGERINE365') or exit('Direct access is forbidden.');

final class OrganizerResolver
{
    /** @var array<string, ?string> in-process cache: creator user id -> resolved organizer */
    private static array $cache = [];

    public static function resetCacheForTesting(): void
    {
        self::$cache = [];
    }

    public static function resolve(MicrosoftGraphClient $client, array $config, int $creatorUserId): string
    {
        $cacheKey = $creatorUserId . ':' . ($config['ms_tenant_id'] ?? '');
        if (array_key_exists($cacheKey, self::$cache) && self::$cache[$cacheKey] !== null) {
            return self::$cache[$cacheKey];
        }

        $instructorEmail = self::getInstructorEmail($creatorUserId);
        $defaultOrganizer = trim((string)($config['default_organizer'] ?? ''));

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
            $aclManager = \Tangerine365\lib\Tangerine365::getAclManager();
            $user = $aclManager->getUser($userId, null);
            if (empty($user) || empty($user['userid'])) {
                return '';
            }

            $formaUser = new \Tangerine365\lib\Tangerine365User($user['userid']);

            return trim((string)($formaUser->getEmail() ?? ''));
        } catch (\Throwable $e) {
            return '';
        }
    }

    private static function checkInstructorOnGraph(MicrosoftGraphClient $client, string $upnOrEmail): bool
    {
        $result = $client->get('/users/' . rawurlencode($upnOrEmail) . '?$select=id,userPrincipalName');

        return self::classifyInstructorLookup($result['code'], $result['body']);
    }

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
