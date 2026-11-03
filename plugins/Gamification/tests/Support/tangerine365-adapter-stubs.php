<?php

/*
 * Recording stand-ins for the Tangerine365 classes/functions the production adapters
 * (Tangerine365RequestContext, Tangerine365TenantEnvironment) call. Loaded only inside the
 * separate process of Tangerine365AdaptersTest.
 */

namespace Tangerine365\lib {
    final class Tangerine365User
    {
        public static ?Tangerine365User $current = null;
        public bool $loggedIn = true;
        public bool $anonymous = false;
        public int $idst = 42;
        public ?int $tenantId = null;

        public static function getCurrentUser(): Tangerine365User
        {
            return self::$current ??= new self();
        }

        public function isLoggedIn()
        {
            return $this->loggedIn;
        }

        public function isAnonymous()
        {
            return $this->anonymous;
        }

        public function getIdSt()
        {
            return $this->idst;
        }

        public function getTenantId(): ?int
        {
            return $this->tenantId;
        }
    }
}

namespace Tangerine365\lib\Session {
    final class FakeSession
    {
        public array $data = [];

        public function has($key)
        {
            return array_key_exists($key, $this->data);
        }

        public function get($key)
        {
            return $this->data[$key] ?? null;
        }
    }

    final class SessionManager
    {
        public static ?FakeSession $session = null;

        public static function getInstance(): self
        {
            return new self();
        }

        public function getSession(): FakeSession
        {
            return self::$session ??= new FakeSession();
        }
    }
}

namespace {
    final class TenantContext
    {
        public static bool $cloud = false;
        public static ?int $id = null;

        public static function isCloudInstance(): bool
        {
            return self::$cloud;
        }

        public static function id(): ?int
        {
            return self::$id;
        }
    }

    $GLOBALS['gmf_checkPerm_calls'] = [];
    $GLOBALS['gmf_checkPerm_allow'] = [];

    function checkPerm($token, $returnValue = false, $customName = false, $customPlatform = false)
    {
        $GLOBALS['gmf_checkPerm_calls'][] = [$token, $returnValue, $customName, $customPlatform];
        return in_array($token, $GLOBALS['gmf_checkPerm_allow'], true);
    }
}
