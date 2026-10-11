<?php
// Bootstrap only: php bin/service-operator.php <service-account-username> "Full Name" email
// Normal use is the super-admin "Service Account" page; this is for the first operator when no page access exists.
const CORE = true;
const IN_FORMA = true;
const _deeppath_ = '../';
require_once dirname(__DIR__) . '/base.php';
require_once _base_ . '/lib/lib.bootstrap.php';
Boot::init(BOOT_HOOKS);

use FormaLms\lib\ServiceAccount\ServiceOperator;

[, $username, $name, $email] = $argv + [null, '', '', ''];
$user = ServiceOperator::findUser((string)$username);
if (!$user || trim((string)$name) === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
    fwrite(STDERR, "Usage: php bin/service-operator.php <existing-username> \"Full Name\" email\n");
    exit(1);
}
echo "Operator '$name' code (shown once): " . ServiceOperator::create((int)$user['idst'], trim($name), $email) . "\n";
echo "Flag the account from the Service Account admin page (or core_user.is_service_account = 1).\n";
