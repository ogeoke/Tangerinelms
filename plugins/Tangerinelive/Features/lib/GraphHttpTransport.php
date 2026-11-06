<?php
declare(strict_types=1);

namespace Plugin\Tangerinelive\Features\Lib;

defined('IN_TANGERINE365') or exit('Direct access is forbidden.');

interface GraphHttpTransport
{
    public function send(string $method, string $url, array $headers, ?string $body, int $timeoutSeconds): ?array;
}
