<?php
/**
 * Creates two invented test clients (tenants) with the LMS's own tenant creation code, and in each:
 * the tenant admin (made by the creation), a learner, a second user (the target of the "change another user" tests),
 * a course and a group. Writes the ids and the generated test passwords to out/fixture.json (not committed).
 *
 * Run with the Laragon PHP:  C:/laragon/bin/php/php-8.3.36-Win32-vs16-x64/php.exe tests/tenant-isolation/setup.php
 * Run cleanup.php to remove everything again.
 */
require __DIR__ . '/lib.php';

// the LMS starts a PHP session: nothing may be printed before it, so the messages wait until the end
ob_start();

if (is_file(TI_FIXTURE)) {
    fwrite(STDERR, "Test clients already exist (out/fixture.json). Run cleanup.php first.\n");
    exit(1);
}

$old = ti_set_instance('cloud');
try {
    ti_boot_lms();
    require_once _base_ . '/multitenancy/TenantHelper.php';
    require_once _adm_ . '/models/UsermanagementAdm.php';
    require_once _base_ . '/lib/lib.usermanager.php';

    $fixture = ['created_at' => date('c'), 'tenants' => []];
    foreach (['a' => 'A', 'b' => 'B'] as $key => $label) {
        $adminUser = TI_PREFIX . $key . 'admin';
        $adminPass = 'Ti!' . bin2hex(random_bytes(6)) . 'x9';
        $res = TenantHelper::createTenantViaApi([
            'firstname' => 'Tenant' . $label,
            'lastname' => 'Admin',
            'username' => $adminUser,
            'email' => $adminUser . '@example.test',
            'password' => $adminPass,
            'company_name' => 'zz Tenant Test ' . $label,
            'domain' => TI_PREFIX . $key,
        ], true);
        if (empty($res['success'])) {
            throw new Exception('Creating tenant ' . $label . ' failed: ' . ($res['error'] ?? json_encode($res)));
        }
        $orgId = (int) $res['data']['orgId'];
        $orgCode = (string) ti_one('SELECT orgCode FROM core_domain_configs WHERE orgId = ' . $orgId);
        $adminIdst = (int) ti_one('SELECT admin_idst FROM core_domain_configs WHERE orgId = ' . $orgId);

        $acl = new \Tangerine365ACLManager();
        $um = new UserManager();
        $uma = new UsermanagementAdm();
        $users = [];
        foreach (['learner', 'victim'] as $role) {
            $username = TI_PREFIX . $key . $role;
            $pass = 'Ti!' . bin2hex(random_bytes(6)) . 'x9';
            $reg = $acl->registerUser($orgCode . '/' . $username, 'Tenant' . $label, ucfirst($role), $pass, $username . '@example.test',
                '', '', false, false, '', 0, false, false, false, false, $orgId, 1, true);
            if (empty($reg['success'])) {
                throw new Exception("Creating $role of tenant $label failed: " . ($reg['message'] ?? ''));
            }
            $idst = (int) $reg['idst'];
            $um->_render->processRegistrationCode($acl, $uma, $idst, $orgCode, 'tree_man');
            ti_db()->query('UPDATE core_user SET tenant_id = ' . $orgId . ', email_verified = 1, valid = 1 WHERE idst = ' . $idst);
            $users[$role] = ['idst' => $idst, 'username' => $username, 'password' => $pass];
        }

        // a course of this tenant, with the learner enrolled
        $code = strtoupper(TI_PREFIX . $key);
        ti_db()->query("INSERT INTO learning_course (idCategory, code, name, description, status, course_type, create_date, can_subscribe, subscribe_method, tenant_id)
            VALUES (0, '$code', 'zz Tenant $label secret course', 'Only tenant $label may see this', 2, 'elearning', NOW(), 1, 2, $orgId)");
        $courseId = (int) ti_db()->insert_id;
        ti_db()->query("INSERT INTO learning_courseuser (idUser, idCourse, edition_id, level, status, waiting, date_inscr, tenant_id)
            VALUES ({$users['learner']['idst']}, $courseId, 0, 3, 0, 0, NOW(), $orgId)");

        // a group of this tenant (core_group has no tenant column: the group is told apart by its name only)
        $groupIdst = (int) $acl->registerGroup('/' . TI_PREFIX . $key . 'group', 'Tenant ' . $label . ' group', false, 'free');
        $acl->addToGroup($groupIdst, $users['victim']['idst']);

        // what the admin screens do when a tenant admin creates them: the course and the group are given to that admin
        // (a tenant's groups are the ones its admins manage: core_admin_tree; its courses: core_admin_course)
        ti_db()->query("INSERT INTO core_admin_course (idst_user, type_of_entry, id_entry) VALUES ($adminIdst, 'course', $courseId)");
        ti_db()->query("INSERT INTO core_admin_tree (idst, idstAdmin) VALUES ('$groupIdst', '$adminIdst')");

        $fixture['tenants'][$key] = [
            'label' => $label,
            'orgId' => $orgId,
            'orgCode' => $orgCode,
            'admin' => ['idst' => $adminIdst, 'username' => $adminUser, 'password' => $adminPass],
            'learner' => $users['learner'],
            'victim' => $users['victim'],
            'course' => $courseId,
            'group' => $groupIdst,
        ];
        echo "Tenant $label created: orgId $orgId, code $orgCode, admin idst $adminIdst, course $courseId, group $groupIdst\n";
    }
    if (!is_dir(dirname(TI_FIXTURE))) {
        mkdir(dirname(TI_FIXTURE), 0775, true);
    }
    file_put_contents(TI_FIXTURE, json_encode($fixture, JSON_PRETTY_PRINT));
    echo "Saved out/fixture.json\n";
} finally {
    ti_restore_instance($old);
}
