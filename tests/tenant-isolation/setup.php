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
        // a client that signs up gets the trial plan (the API path skips it): the plan decides which plugins the client has
        require_once _adm_ . '/models/MultitenancyAdm.php';
        (new MultitenancyAdm())->applyTrial($orgId);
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
        ti_db()->query("INSERT INTO learning_course (idCategory, code, name, description, status, course_type, create_date, can_subscribe, subscribe_method, selling, tenant_id)
            VALUES (0, '$code', 'zz Tenant $label secret course', 'Only tenant $label may see this', 2, 'elearning', NOW(), 1, 2, 0, $orgId)");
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

        // TEST WORKAROUND, not a fix: on the LMS admin pages the course screens ask for /lms/course/public/course/<right>
        // (appLms/lib/lib.permission.php) instead of /lms/admin/course/<right>, which only the top Super Administrator
        // passes. Without these roles a tenant admin cannot open, copy or delete even its own course, so the course
        // tests would prove nothing. The roles are given to the two test admins only; cleanup.php removes them.
        foreach (['view', 'add', 'mod', 'del', 'subscribe', 'moderate'] as $right) {
            $roleid = '/lms/course/public/course/' . $right;
            $roleIdst = (int) ti_one("SELECT idst FROM core_role WHERE roleid = '$roleid'");
            if (!$roleIdst) {
                ti_db()->query('INSERT INTO core_st () VALUES ()');
                $roleIdst = (int) ti_db()->insert_id;
                ti_db()->query("INSERT INTO core_role (idst, roleid, description) VALUES ($roleIdst, '$roleid', '" . TI_PREFIX . " workaround')");
            }
            ti_db()->query("INSERT INTO core_role_members (idst, idstMember) VALUES ($roleIdst, $adminIdst)");
        }

        // more records of this tenant, each with a name that says whose it is (the tests look for these names)
        $db = ti_db();
        $db->query("INSERT INTO dashboard_layouts (name, caption, status, `default`, tenant_id) VALUES ('" . TI_PREFIX . "_{$key}_layout', 'zz Tenant $label dashboard', 'draft', 0, $orgId)");
        $layoutId = (int) $db->insert_id;
        $db->query("INSERT INTO dashboard_layouts (name, caption, status, `default`, tenant_id) VALUES ('" . TI_PREFIX . "_{$key}_spare', 'zz Tenant $label spare dashboard', 'draft', 0, $orgId)");
        $spareLayoutId = (int) $db->insert_id;
        $db->query("INSERT INTO learning_certificate (code, name, description, base_language, cert_structure, orientation, bgimage, meta, user_release, tenant_id)
            VALUES ('ZZTT$label', 'zz Tenant $label certificate', 'Only tenant $label may see this', 'english', '<p>zz Tenant $label certificate text</p>', 'P', '', 0, 1, $orgId)");
        $certId = (int) $db->insert_id;
        $reportType = (int) ti_one("SELECT id_report FROM learning_report WHERE class_name = 'Report_User' AND enabled = 1 LIMIT 1");
        $filterData = (string) ti_one("SELECT filter_data FROM learning_report_filter WHERE id_report = $reportType AND filter_data <> '' ORDER BY id_filter DESC LIMIT 1");
        $db->query("INSERT INTO learning_report_filter (id_report, author, creation_date, filter_name, filter_data, is_public, views, tenant_id)
            VALUES ($reportType, $adminIdst, NOW(), 'zz Tenant $label report', '" . $db->real_escape_string($filterData) . "', 0, 0, $orgId)");
        $reportId = (int) $db->insert_id;
        // a message from the admin to the learner, with an attachment in the message folder
        $attach = 'zz_tt_' . $key . '_secret.txt';
        $dir = _files_ . '/appLms/' . \Tangerine365\lib\Get::sett('pathmessage');
        file_put_contents(rtrim($dir, '/') . '/' . $attach, "zz Tenant $label attachment: only tenant $label may read this\n");
        $db->query("INSERT INTO core_message (idCourse, sender, posted, title, textof, attach, priority, tenant_id)
            VALUES (0, $adminIdst, NOW(), 'zz Tenant $label message', 'zz Tenant $label message text', '$attach', 3, $orgId)");
        $messageId = (int) $db->insert_id;
        $db->query("INSERT INTO core_message_user (idMessage, idUser, idCourse, `read`, deleted) VALUES ($messageId, {$users['learner']['idst']}, 0, 0, 0)");
        $db->query("INSERT INTO knowledge_chat_conversations (user_id, course_id, tenant_id, title, title_is_custom, created_at, updated_at)
            VALUES ({$users['learner']['idst']}, NULL, $orgId, 'zz Tenant $label conversation', 1, NOW(), NOW())");
        $conversationId = (int) $db->insert_id;
        // the course in the tenant's own catalogue, so its learners see it there
        $catalogueId = (int) ti_one('SELECT catalogueId FROM core_domain_configs WHERE orgId = ' . $orgId);
        if ($catalogueId) {
            $db->query("INSERT INTO learning_catalogue_entry (idCatalogue, idEntry, type_of_entry) VALUES ($catalogueId, $courseId, 'course')");
        }

        $fixture['tenants'][$key] = [
            'label' => $label,
            'orgId' => $orgId,
            'orgCode' => $orgCode,
            'admin' => ['idst' => $adminIdst, 'username' => $adminUser, 'password' => $adminPass],
            'learner' => $users['learner'],
            'victim' => $users['victim'],
            'course' => $courseId,
            'group' => $groupIdst,
            'layout' => $layoutId,
            'spare_layout' => $spareLayoutId,
            'certificate' => $certId,
            'report' => $reportId,
            'message' => $messageId,
            'attachment' => $attach,
            'conversation' => $conversationId,
            'catalogue' => $catalogueId,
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
