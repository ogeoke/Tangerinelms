<?php

// Run from the project root: php tests/ldap_local_password_check.php
// The password stored for LDAP users must look like a hash and never match a typed password, 'ldap' included.
// Reads only.

define('CORE', true);
define('IN_TANGERINE365', true);
define('_deeppath_', '../');
require_once dirname(__DIR__) . '/base.php';
require_once _base_ . '/lib/lib.bootstrap.php';
Boot::init(BOOT_HOOKS);

$failures = 0;
function check(string $label, bool $ok): void
{
    global $failures;
    echo($ok ? 'ok   ' : 'FAIL ') . $label . PHP_EOL;
    $failures += $ok ? 0 : 1;
}

$acl = \Tangerine365\lib\Tangerine365::getAclManager();
$hash = Tangerine365ACLManager::LDAP_NO_LOCAL_PASSWORD;
check('it is a bcrypt hash', password_get_info($hash)['algoName'] === 'bcrypt');
foreach (['ldap', 'LDAP', '', 'password', $hash] as $typed) {
    check("typing '$typed' is refused", !$acl->password_verify_update($typed, $hash));
}
check('a normal password still works', $acl->password_verify_update('Abc123!x', $acl->encrypt('Abc123!x')));

exit($failures ? 1 : 0);
