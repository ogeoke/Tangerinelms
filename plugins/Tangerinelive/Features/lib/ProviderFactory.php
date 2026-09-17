<?php
declare(strict_types=1);

namespace Plugin\Tangerinelive\Features\Lib;

require_once __DIR__ . '/ProviderInterface.php';
require_once __DIR__ . '/ProviderException.php';
require_once __DIR__ . '/JitsiProvider.php';
require_once __DIR__ . '/ZoomProvider.php';
require_once __DIR__ . '/TeamsProvider.php';

final class ProviderFactory
{
    public static function make(string $providerName): ProviderInterface
    {
        $providerName = strtolower(trim($providerName));

        switch ($providerName) {
            case 'zoom':
                return new ZoomProvider();
            case 'msteams':
            case 'teams':
            case 'microsoftteams':
                return new TeamsProvider();
            case 'jitsimeet':
            default:
                return new JitsiProvider();
        }
    }
}

