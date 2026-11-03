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

namespace Tangerine365\lib\Session;

use Tangerine365\lib\Serializer\Tangerine365Serializer;
use Tangerine365\lib\Session\Handlers\FilesystemHandler;
use Tangerine365\lib\Session\Handlers\MemcachedHandler;
use Tangerine365\lib\Session\Handlers\PdoHandler;
use Tangerine365\lib\Session\Handlers\RedisHandler;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\NativeSessionStorage;

\defined('IN_TANGERINE365') or exit('Direct access is forbidden.');

class SessionManager
{
    public const FILESYSTEM = 'filesystem';
    public const MEMCACHED = 'memcached';
    public const PDO = 'pdo';
    //public const MONGO = 'mongo';
    public const REDIS = 'redis';

    private static ?SessionManager $instance = null;

    private SessionConfig $config;

    private ?Session $session = null;

    private $sessionHandler;

    /**
     * @return SessionManager
     */
    public static function getInstance() : SessionManager
    {
        if (self::$instance === null) {
            $c = __CLASS__;
            self::$instance = new $c();
        }

        return self::$instance;
    }

    public function initSession(array $sessionConfig)
    {
        if (!$this->session) {
            try {
                $config = Tangerine365Serializer::getInstance()->denormalize($sessionConfig, SessionConfig::class);
            } catch (\Exception $exception) {
                exit($exception->getMessage());
            }

            $this->setConfig($config);

            $ttlSession = \Tangerine365\lib\Get::sett('ttlSession', 0);

            if ($ttlSession > 0){
                $this->config->setLifetime($ttlSession);
            }

            ini_set('session.gc_maxlifetime', $this->config->getLifetime());

            switch ($this->config->getHandler()) {
                case self::MEMCACHED:
                    $this->sessionHandler = new MemcachedHandler($this->config);
                    break;
                case self::REDIS:
                    $this->sessionHandler = new RedisHandler($this->config);
                    break;
                case self::PDO:
                    $this->sessionHandler = new PdoHandler($this->config);
                    try {
                        $this->sessionHandler->createTable();
                    } catch (\PDOException $exception) {
                        // the table could not be created for some reason
                    }
                    break;
                /*case self::MONGO:
                    $this->sessionHandler = new MongoDbHandler($config);
                    break;*/
                case self::FILESYSTEM:
                default:
                    $this->sessionHandler = new FilesystemHandler($this->config);
                    break;
            }

            $sessionStorage = new NativeSessionStorage(['name' => 'TGSESSID'], $this->sessionHandler);
            $this->session = new Session($sessionStorage);
            if (!$this->session->isStarted()) {
                $this->session->start();
            }

            $this->discardUnreadableSession();
        }
    }

    /**
     * A session written before a class was renamed (FormaLms\... to Tangerine365\...) holds objects PHP can no longer
     * rebuild, and calling any method on one is fatal. Start such a session over instead of failing every request.
     */
    private function discardUnreadableSession(): void
    {
        foreach ($this->session->all() as $value) {
            if ($this->hasIncompleteObject($value)) {
                $this->session->invalidate();

                return;
            }
        }
    }

    private function hasIncompleteObject($value, int $depth = 0): bool
    {
        if ($value instanceof \__PHP_Incomplete_Class) {
            return true;
        }

        if (is_array($value) && $depth < 5) {
            foreach ($value as $item) {
                if ($this->hasIncompleteObject($item, $depth + 1)) {
                    return true;
                }
            }
        }

        return false;
    }

    public function getConfig(): SessionConfig
    {
        return $this->config;
    }

    public function setConfig(SessionConfig $config): void
    {
        $this->config = $config;
    }

    /**
     * @return null|Session
     */
    public function getSession() : ?Session
    {
        return $this->session;
    }

    public function isSessionExpired()
    {
        $session_time = \Tangerine365\lib\Get::sett('ttlSession', 3600);

        if (!$this->session->has('session_timeout')) {
            $this->session->set('session_timeout', time());
        }
        $session_time_passed = time() - $this->session->get('session_timeout');

        $this->session->set('session_timeout', time());
        $this->session->save();

        if ($session_time_passed > $session_time && $this->session->has('logged_in') && $this->session->get('logged_in')) {
            return true;
        }

        return false;
    }
}
