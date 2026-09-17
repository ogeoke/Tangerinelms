<?php
declare(strict_types=1);

namespace Plugin\Tangerinelive\Features\Lib;

require_once __DIR__ . '/ProviderInterface.php';
require_once __DIR__ . '/ProviderException.php';
require_once __DIR__ . '/SecretCodec.php';
require_once __DIR__ . '/ProviderConfigStore.php';
require_once __DIR__ . '/ProviderConfigResolver.php';
require_once __DIR__ . '/GraphTokenCache.php';
require_once __DIR__ . '/GraphHttpTransport.php';
require_once __DIR__ . '/CurlGraphHttpTransport.php';
require_once __DIR__ . '/MicrosoftGraphClient.php';
require_once __DIR__ . '/OrganizerResolver.php';
require_once __DIR__ . '/JitsiProvider.php';
require_once __DIR__ . '/ZoomProvider.php';
require_once __DIR__ . '/TeamsProvider.php';

final class ProviderFactory
{
    /**
     * $userId is the meeting's organizer/creator (or null when not yet known,
     * e.g. before a meeting has a creator context) — it is the sole input
     * ProviderConfigResolver uses to decide whether a tenant-specific or the
     * default/enterprise provider configuration applies. Passing it through
     * here, instead of having ZoomProvider/TeamsProvider resolve tenancy
     * themselves, is what keeps isCloudInstance()/TenantContext calls out of
     * the providers entirely (see ProviderConfigResolver's class doc).
     */
    public static function make(string $providerName, ?int $userId = null): ProviderInterface
    {
        $providerName = strtolower(trim($providerName));

        switch ($providerName) {
            case 'zoom':
                return new ZoomProvider(ProviderConfigResolver::resolve('zoom', $userId));
            case 'msteams':
            case 'teams':
            case 'microsoftteams':
                return new TeamsProvider(ProviderConfigResolver::resolve('msteams', $userId));
            case 'jitsimeet':
            default:
                return new JitsiProvider();
        }
    }
}

