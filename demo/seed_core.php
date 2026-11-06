<?php
// Demo site: the few records a fresh Tangerine365 needs before anybody can sign in (user levels, the root of the organisation chart, a platform
// administrator), made with the LMS's own user manager. INVENTED data only. Run once after the tables exist: php demo/seed_core.php
define('CORE', true);
define('IN_TANGERINE365', true);
define('_deeppath_', '../');
chdir(dirname(__DIR__));
require_once dirname(__DIR__) . '/base.php';
require_once _base_ . '/lib/lib.bootstrap.php';
Boot::init(BOOT_HOOKS);

$acl = new Tangerine365ACLManager();
$db = \Tangerine365\db\DbConn::getInstance();
$password = getenv('DEMO_ADMIN_PASSWORD') ?: 'DemoAdmin2026x';
foreach (['/framework/level/godadmin' => 'Platform administrator', '/framework/level/admin' => 'Administrator', '/framework/level/user' => 'User', '/oc_0' => 'Root', '/ocd_0' => 'Root and descendants'] as $id => $label) {
    if (!$acl->getGroupST($id)) {
        $acl->registerGroup($id, $label, true, 'free');
    }
}
$god = $acl->registerUser('demoadmin', 'Demo', 'Administrator', $password, 'demoadmin@demo.invalid', '', '');
echo $god ? "demoadmin created ($god)\n" : "admin exists or failed\n";
if ($god) {
    $acl->addToGroup($acl->getGroupST('/framework/level/godadmin'), $god);
    $acl->addToGroup($acl->getGroupST('/oc_0'), $god);
    $acl->addToGroup($acl->getGroupST('/ocd_0'), $god);
}
// the demo does not ask each person to accept a privacy policy or fill in extra fields before they can look around
foreach (['privacy_policy' => 'off', 'request_mandatory_fields_compilation' => 'off'] as $name => $value) {
    sql_query("UPDATE core_setting SET param_value = '$value' WHERE param_name = '$name'");
}
