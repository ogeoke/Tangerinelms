<?php

/*
 * Tangerine365 - The E-Learning Suite
 *
 * Copyright (c) 2013-2026 (Tangerine365)
 * https://www.tangerinelms.com
 * License https://www.gnu.org/licenses/old-licenses/gpl-2.0.txt
 *
 * based on FORMA - The E-Learning Suite, Copyright (c) 2013-2023 (Forma), https://www.formalms.org
 * from docebo 4.0.5 CE 2008-2012 (c) docebo
 * License https://www.gnu.org/licenses/old-licenses/gpl-2.0.txt
 */

namespace Tangerine365\lib\Session\Handlers;

use Tangerine365\lib\Session\SessionConfig;
use Symfony\Component\Cache\Adapter\MemcachedAdapter;
use Symfony\Component\HttpFoundation\Session\Storage\Handler\MemcachedSessionHandler;

class MemcachedHandler extends MemcachedSessionHandler
{
    public function __construct(SessionConfig $config)
    {
        try {
            if (empty($config->getUrl())) {
                if ($config->isAuthentication()) {
                    $url = sprintf('memcached://%s:%s@%s:%u', $config->getUser(), $config->getPassword(), $config->getHost(), $config->getPort());
                } else {
                    $url = sprintf('memcached://%s:%u', $config->getHost(), $config->getPort());
                }
                $config->setUrl($url);
            }

            $options = [
                'prefix_key' => $config->getPrefix(),
                'connect_timeout' => $config->getTimeout(),
            ];

            $options = array_merge($options, $config->getOptions());

            $connection = MemcachedAdapter::createConnection($config->getUrl(), $options);
        } catch (\Exception $exception) {
            exit($exception->getMessage());
        }

        parent::__construct($connection);
    }
}
