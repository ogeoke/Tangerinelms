<?php
/**
 * Removes the two test clients again, with the LMS's own tenant deletion (MultitenancyAdm::deleteTenant: users, courses,
 * catalogues, settings of the tenant), then the test groups, which are not tenant rows. Also finds leftovers by name.
 *
 * Run with the Laragon PHP:  C:/laragon/bin/php/php-8.3.36-Win32-vs16-x64/php.exe tests/tenant-isolation/cleanup.php
 */
require __DIR__ . '/lib.php';

// the LMS starts a PHP session: nothing may be printed before it, so the messages wait until the end
ob_start();

$old = ti_set_instance('cloud');
try {
    ti_boot_lms();
    require_once _adm_ . '/models/MultitenancyAdm.php';

    // first, while the test users still exist: the links of the test admins to their course and group (setup.php)
    ti_db()->query("DELETE FROM core_admin_course WHERE idst_user IN (SELECT idst FROM core_user WHERE userid LIKE '%" . TI_PREFIX . "%')");
    ti_db()->query("DELETE FROM core_admin_tree WHERE idstAdmin IN (SELECT idst FROM core_user WHERE userid LIKE '%" . TI_PREFIX . "%')");
    // the course roles given to the test admins as a workaround (setup.php), and the roles setup.php had to create
    ti_db()->query("DELETE FROM core_role_members WHERE idstMember IN (SELECT idst FROM core_user WHERE userid LIKE '%" . TI_PREFIX . "%')");
    ti_db()->query("DELETE FROM core_role WHERE description = '" . TI_PREFIX . " workaround'");

    // the records setup.php made for the tests that the tenant deletion may not remove (found by their names)
    $tenantList = "SELECT orgId FROM core_domain_configs WHERE domain LIKE '" . TI_PREFIX . "%'";
    ti_db()->query("DELETE FROM dashboard_permission WHERE id_dashboard IN (SELECT id FROM (SELECT id FROM dashboard_layouts WHERE name LIKE '" . TI_PREFIX . "%') x)");
    ti_db()->query("DELETE FROM dashboard_layouts WHERE name LIKE '" . TI_PREFIX . "%' OR name LIKE 'zzcopy_%'");
    ti_db()->query("DELETE FROM learning_certificate WHERE code LIKE 'ZZTT%'");
    ti_db()->query("DELETE FROM core_setting WHERE param_name = 'tenant_unmanaged' AND extra_info = '" . TI_PREFIX . "'");
    ti_db()->query("DELETE FROM core_tenant_subscriptions WHERE tenant_id IN (SELECT orgId FROM core_domain_configs WHERE domain LIKE '" . TI_PREFIX . "%')");
    ti_db()->query("DELETE FROM learning_report_filter WHERE filter_name LIKE 'zz Tenant %'");
    ti_db()->query("DELETE FROM core_message_user WHERE idMessage IN (SELECT idMessage FROM core_message WHERE title LIKE 'zz Tenant %')");
    ti_db()->query("DELETE FROM core_message WHERE title LIKE 'zz Tenant %'");
    ti_db()->query("DELETE FROM knowledge_chat_conversations WHERE title LIKE 'zz Tenant %'");
    ti_db()->query("DELETE FROM learning_catalogue_entry WHERE idEntry IN (SELECT idCourse FROM learning_course WHERE code LIKE '" . strtoupper(TI_PREFIX) . "%') AND type_of_entry = 'course'");
    foreach (glob(TI_ROOT . '/files/appLms/*/zz_tt_*_secret.txt') ?: [] as $file) {
        unlink($file);
    }

    $orgIds = [];
    $r = ti_db()->query("SELECT orgId FROM core_domain_configs WHERE domain LIKE '" . TI_PREFIX . "%'");
    while ($row = $r->fetch_row()) {
        $orgIds[] = (int) $row[0];
    }
    $model = new MultitenancyAdm();
    foreach ($orgIds as $orgId) {
        $model->deleteTenant($orgId);
        echo "Tenant $orgId deleted\n";
    }

    $acl = new \Tangerine365ACLManager();
    $r = ti_db()->query("SELECT idst FROM core_group WHERE groupid LIKE '/" . TI_PREFIX . "%'");
    while ($row = $r->fetch_row()) {
        $acl->deleteGroup((int) $row[0]);
    }
    // anything a test created that the tenant deletion did not take with it
    $r = ti_db()->query("SELECT idst FROM core_user WHERE userid LIKE '%" . TI_PREFIX . "%'");
    while ($row = $r->fetch_row()) {
        $acl->deleteUser((int) $row[0]);
    }
    ti_db()->query("DELETE FROM learning_course WHERE code LIKE '" . strtoupper(TI_PREFIX) . "%'");

    $left = (int) ti_one("SELECT (SELECT COUNT(*) FROM core_domain_configs WHERE domain LIKE '" . TI_PREFIX . "%')
        + (SELECT COUNT(*) FROM core_user WHERE userid LIKE '%" . TI_PREFIX . "%')
        + (SELECT COUNT(*) FROM core_group WHERE groupid LIKE '/" . TI_PREFIX . "%')
        + (SELECT COUNT(*) FROM learning_course WHERE code LIKE '" . strtoupper(TI_PREFIX) . "%')");
    if (is_file(TI_FIXTURE)) {
        unlink(TI_FIXTURE);
    }
    echo $left === 0 ? "Clean: nothing of the test clients is left.\n" : "Warning: $left test rows are still there.\n";
} finally {
    ti_restore_instance($old);
}
