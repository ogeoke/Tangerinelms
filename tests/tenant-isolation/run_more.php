<?php
/**
 * The second set of tenant isolation tests, included by run.php (it uses run.php's $A, $B, signed_in(), token_of(), result()).
 * Same rule: a control on client A's own record first; BLOCKED only when the control worked and client B's record was refused.
 */

/** a read test: $url(t) for tenant t, $marker(t) the text that only tenant t's record shows */
$read = static function (string $id, string $title, TiBrowser $who, callable $url, callable $marker, string $leakText, string $severity = 'high') use ($A, $B) {
    $own = $who->get($url($A));
    if (strpos($own['body'], $marker($A)) === false && $own['status'] === 403) {
        result($id, $title, 'NO ACCESS', 'Client admins may not use this screen at all (HTTP 403 on their own record), so it cannot reach another client either.', $severity);

        return;
    }
    if (strpos($own['body'], $marker($A)) === false) {
        result($id, $title, 'UNCLEAR', 'Control failed: client A could not see its own record this way either (HTTP ' . $own['status'] . ').', $severity);

        return;
    }
    $other = $who->get($url($B));
    if (strpos($other['body'], $marker($B)) !== false) {
        result($id, $title, 'LEAK', $leakText, $severity);
    } else {
        result($id, $title, 'BLOCKED', 'Its own record was shown; client B\'s was not (HTTP ' . $other['status'] . ').', $severity);
    }
};

/** a change test, as in run.php: act on A (control), undo, act on B */
$change = static function (string $id, string $title, callable $act, callable $changed, callable $undo, string $leakText, string $severity = 'high') use ($A, $B) {
    $resp = $act($A);
    if (!$changed($A) && is_array($resp) && ($resp['status'] ?? 0) === 403) {
        result($id, $title, 'NO ACCESS', 'Client admins may not use this action at all (HTTP 403 on their own record), so it cannot reach another client either.', $severity);

        return;
    }
    if (!$changed($A)) {
        result($id, $title, 'UNCLEAR', 'Control failed: client A could not do this on its own record either, so the test says nothing.', $severity);

        return;
    }
    $undo($A);
    $act($B);
    if ($changed($B)) {
        result($id, $title, 'LEAK', $leakText, $severity);
        $undo($B);
    } else {
        result($id, $title, 'BLOCKED', 'Worked on its own client, refused on the other client.', $severity);
    }
};

$adminA = signed_in($A, 'admin');
$tok = token_of($adminA);

// ------------------------------------------------------------------ users
$read('U1', "List the users of another client's organisation node", $adminA,
    fn ($t) => 'appCore/ajax.adm_server.php?r=adm/usermanagement/gettabledata&id_org=' . $t['orgId'] . '&descendants=1&results=200&startIndex=0',
    fn ($t) => $t['learner']['username'],
    "Client A's admin listed client B's users by asking for B's organisation node (usermanagement/gettabledata&id_org).");

// ------------------------------------------------------------------ org chart
// each admin makes a sub-node in its own organisation, as on the screen
$adminB = signed_in($B, 'admin');
$tokB = token_of($adminB);
$node = [];
foreach (['A' => [$adminA, $tok, $A], 'B' => [$adminB, $tokB, $B]] as $label => [$who, $wtok, $t]) {
    $who->post('appCore/ajax.adm_server.php?r=adm/usermanagement/createfolder', ['id_parent' => $t['orgId'], 'org_code' => 'ZZTT' . $label . 'NODE', 'langs' => ['english' => "zz Tenant $label node"], 'authentic_request' => $wtok]);
    $node[$label] = (int) ti_one("SELECT idOrg FROM core_org_chart_tree WHERE code = 'ZZTT{$label}NODE' ORDER BY idOrg DESC LIMIT 1");
}
if (!$node['A'] || !$node['B']) {
    foreach (['O1', 'O2', 'O3'] as $o) {
        result($o, 'Org chart test', 'UNCLEAR', 'The test nodes could not be made through the screens (A: ' . $node['A'] . ', B: ' . $node['B'] . ').');
    }
} else {
    $nodeName = static fn ($id) => (string) ti_one("SELECT translation FROM core_org_chart WHERE id_dir = $id AND lang_code = 'english'");
    $orig = [];
    $change('O1', "Rename a node of another client's organisation chart",
        function ($t) use ($adminA, $tok, $node, $nodeName, &$orig) {
            $id = $node[$t['label']];
            $orig[$id] = $nodeName($id);
            return $adminA->post('appCore/ajax.adm_server.php?r=adm/usermanagement/modfolder', ['node_id' => $id, 'org_code' => 'ZZTT' . $t['label'] . 'NODE', 'modfolder' => ['english' => 'zz renamed by A'], 'authentic_request' => $tok]);
        },
        fn ($t) => $nodeName($node[$t['label']]) === 'zz renamed by A',
        function ($t) use ($node, &$orig) {
            $id = $node[$t['label']];
            ti_db()->query("UPDATE core_org_chart SET translation = '" . ti_db()->real_escape_string($orig[$id]) . "' WHERE id_dir = $id AND lang_code = 'english'");
        },
        "Client A's admin renamed a node of client B's organisation chart (usermanagement/modfolder).");

    $before = (int) ti_one('SELECT COUNT(*) FROM core_org_chart_tree WHERE idParent = ' . $B['orgId']);
    $adminA->post('appCore/ajax.adm_server.php?r=adm/usermanagement/createfolder', ['id_parent' => $B['orgId'], 'org_code' => 'ZZTTXNODE', 'langs' => ['english' => 'zz node made by A in B'], 'authentic_request' => $tok]);
    $after = (int) ti_one('SELECT COUNT(*) FROM core_org_chart_tree WHERE idParent = ' . $B['orgId']);
    result('O2', "Add a node to another client's organisation chart", $after > $before ? 'LEAK' : 'BLOCKED',
        $after > $before ? "Client A's admin added a node under client B's organisation (usermanagement/createfolder&id_parent)." : "No node was added under client B (client A's own node was made the same way above).");

    $change('O3', "Delete a node of another client's organisation chart",
        fn ($t) => $adminA->post('appCore/ajax.adm_server.php?r=adm/usermanagement/delfolder', ['node_id' => $node[$t['label']], 'authentic_request' => $tok]),
        fn ($t) => (int) ti_one('SELECT COUNT(*) FROM core_org_chart_tree WHERE idOrg = ' . $node[$t['label']]) === 0,
        fn ($t) => null,
        "Client A's admin deleted a node of client B's organisation chart (usermanagement/delfolder).", 'critical');
}

// ------------------------------------------------------------------ dashboards
$caption = static fn ($id) => (string) ti_one('SELECT caption FROM dashboard_layouts WHERE id = ' . (int) $id);
$capOrig = [];
$change('D1', "Change the caption of another client's dashboard layout",
    function ($t) use ($adminA, $tok, $caption, &$capOrig) {
        $capOrig[$t['layout']] = $caption($t['layout']);
        return $adminA->post('appCore/ajax.adm_server.php?r=adm/dashboardsettings/editInlineLayout', ['id' => $t['layout'], 'col' => 'caption', 'new_value' => 'zz changed by A', 'authentic_request' => $tok]);
    },
    fn ($t) => $caption($t['layout']) === 'zz changed by A',
    function ($t) use (&$capOrig) { ti_db()->query("UPDATE dashboard_layouts SET caption = '" . ti_db()->real_escape_string($capOrig[$t['layout']]) . "' WHERE id = " . $t['layout']); },
    "Client A's admin changed client B's dashboard layout (dashboardsettings/editInlineLayout).");

$copiesOf = static fn ($t) => (int) ti_one("SELECT COUNT(*) FROM dashboard_layouts WHERE name LIKE 'zzcopy_{$t['label']}%'");
$change('D2', "Copy another client's dashboard layout",
    fn ($t) => $adminA->post('appCore/ajax.adm_server.php?r=adm/dashboardsettings/cloneLayout', ['id' => $t['layout'], 'name' => 'zzcopy_' . $t['label'] . '_' . mt_rand(1000, 9999), 'caption' => 'zz copy', 'status' => 'draft', 'authentic_request' => $tok]),
    fn ($t) => $copiesOf($t) > 0,
    fn ($t) => ti_db()->query("DELETE FROM dashboard_layouts WHERE name LIKE 'zzcopy_{$t['label']}%'"),
    "Client A's admin copied client B's dashboard layout with its blocks (dashboardsettings/cloneLayout).");

// making a layout the default touches the default flag of every layout: all of them are saved first and put back
$snapshot = [];
$r = ti_db()->query('SELECT id, `default`, status FROM dashboard_layouts');
while ($row = $r->fetch_assoc()) {
    $snapshot[] = $row;
}
$putBack = static function () use ($snapshot) {
    foreach ($snapshot as $row) {
        ti_db()->query("UPDATE dashboard_layouts SET `default` = " . ($row['default'] === null ? 'NULL' : (int) $row['default']) . ", status = " . ($row['status'] === null ? 'NULL' : "'" . ti_db()->real_escape_string($row['status']) . "'") . ' WHERE id = ' . (int) $row['id']);
    }
};
$change('D3', "Make another client's dashboard layout the default",
    fn ($t) => $adminA->post('appCore/ajax.adm_server.php?r=adm/dashboardsettings/defaultLayout', ['id_layout' => $t['layout'], 'authentic_request' => $tok]),
    fn ($t) => (int) ti_one('SELECT `default` FROM dashboard_layouts WHERE id = ' . $t['layout']) === 1,
    fn ($t) => $putBack(),
    "Client A's admin made client B's dashboard layout the default (dashboardsettings/defaultLayout).");
$putBack();

$target = ['A' => $A['spare_layout'], 'B' => $B['layout']];
$change('D4', "Delete another client's dashboard layout",
    fn ($t) => $adminA->post('appCore/ajax.adm_server.php?r=adm/dashboardsettings/delLayout', ['id_layout' => $target[$t['label']], 'authentic_request' => $tok]),
    fn ($t) => (int) ti_one('SELECT COUNT(*) FROM dashboard_layouts WHERE id = ' . $target[$t['label']]) === 0,
    fn ($t) => null,
    "Client A's admin deleted client B's dashboard layout (dashboardsettings/delLayout).");

// SQL injection through the column name of the inline edit, on client A's OWN layout (harmless: it only sets A's caption)
$adminA->post('appCore/ajax.adm_server.php?r=adm/dashboardsettings/editInlineLayout', ['id' => $A['layout'], 'col' => "caption = 'zz injected', name", 'new_value' => TI_PREFIX . '_a_injected', 'authentic_request' => $tok]);
$injected = $caption($A['layout']) === 'zz injected';
$probe = $adminA->post('appCore/ajax.adm_server.php?r=adm/dashboardsettings/editInlineLayout', ['id' => $A['layout'], 'col' => 'caption', 'new_value' => 'zz probe', 'authentic_request' => $tok]);
if (!$injected && $probe['status'] === 403) {
    result('SQ1', 'SQL injection in the dashboard inline edit (column name)', 'NO ACCESS', 'Client admins may not use the dashboard screens (HTTP 403), so they cannot send this. Not tried as a main-site administrator: see the report.', 'critical');
} else
result('SQ1', 'SQL injection in the dashboard inline edit (column name)', $injected ? 'LEAK' : 'BLOCKED',
    $injected ? 'The column name is put into the SQL as sent: a crafted "col" changed a second column (tried on client A\'s own layout only). Any admin can rewrite any column of any layout, or worse.' : 'The crafted column name was refused.', 'critical');

// ------------------------------------------------------------------ reports, certificates, mail templates
$read('REP1', "Open another client's saved report", $adminA,
    fn ($t) => 'appCore/index.php?modname=report&op=report_open_filter&action=modify&idrep=' . $t['report'] . '&of_platform=lms',
    fn ($t) => "zz Tenant {$t['label']} report",
    "Client A's admin opened client B's saved report (report.php report_open_filter).");

$list = $adminA->get('appCore/index.php?modname=report&op=reportlist&of_platform=lms');
if (strpos($list['body'], 'zz Tenant A report') === false) {
    result('REP2', "See other clients' saved reports in the report list", 'UNCLEAR', "Control failed: client A's own report is not in its list.");
} else {
    $leak = strpos($list['body'], 'zz Tenant B report') !== false;
    result('REP2', "See other clients' saved reports in the report list", $leak ? 'LEAK' : 'BLOCKED', $leak ? "Client A's admin sees client B's saved report in the report list." : "Only client A's reports are listed.");
}

$read('CERT1', "Open another client's certificate in the editor", $adminA,
    fn ($t) => 'appCore/index.php?modname=certificate&op=modcertificate&id_certificate=' . $t['certificate'] . '&of_platform=lms',
    fn ($t) => "zz Tenant {$t['label']} certificate",
    "Client A's admin opened client B's certificate with its text (certificate.php modcertificate).");

$change('CERT2', "Delete another client's certificate",
    fn ($t) => $adminA->get('appCore/index.php?modname=certificate&op=delcertificate&confirm=1&id_certificate=' . $t['certificate'] . '&of_platform=lms'),
    fn ($t) => (int) ti_one('SELECT COUNT(*) FROM learning_certificate WHERE id_certificate = ' . $t['certificate']) === 0,
    fn ($t) => null,
    "Client A's admin deleted client B's certificate (certificate.php delcertificate).", 'critical');

$template = [];
foreach (['A' => $A, 'B' => $B] as $label => $t) {
    $template[$label] = (int) ti_one('SELECT id FROM core_mail_templates WHERE tenant_id = ' . $t['orgId'] . ' ORDER BY id LIMIT 1');
}
if (!$template['A'] || !$template['B']) {
    result('MT1', "Mail templates", 'UNCLEAR', 'The test clients have no mail templates of their own to test with.');
} else {
    $read('MT1', "Open another client's e-mail template", $adminA,
        fn ($t) => 'appCore/index.php?r=adm/mailtemplate/edit&id=' . $template[$t['label']],
        fn ($t) => (string) ti_one('SELECT subject FROM core_mail_templates WHERE id = ' . $template[$t['label']]),
        "Client A's admin opened client B's e-mail template (mailtemplate/edit).");
    $status = static fn ($id) => (string) ti_one('SELECT status FROM core_mail_templates WHERE id = ' . $id);
    $st = [];
    $change('MT2', "Switch another client's e-mail template on or off",
        function ($t) use ($adminA, $template, $status, &$st) {
            $id = $template[$t['label']];
            $st[$id] = $status($id);
            return $adminA->get('appCore/index.php?r=adm/mailtemplate/setActive&id=' . $id);
        },
        function ($t) use ($template, $status, &$st) { $id = $template[$t['label']]; return $status($id) !== $st[$id]; },
        function ($t) use ($template, &$st) { $id = $template[$t['label']]; ti_db()->query("UPDATE core_mail_templates SET status = '" . ti_db()->real_escape_string($st[$id]) . "' WHERE id = $id"); },
        "Client A's admin switched client B's e-mail template on or off (mailtemplate/setActive).");
    $saved = [];
    $change('MT3', "Delete another client's e-mail template",
        function ($t) use ($adminA, $template, &$saved) {
            $id = $template[$t['label']];
            $saved[$id] = ti_db()->query("SELECT * FROM core_mail_templates WHERE id = $id")->fetch_assoc();
            return $adminA->get('appCore/index.php?r=adm/mailtemplate/delete&id=' . $id);
        },
        fn ($t) => (int) ti_one('SELECT COUNT(*) FROM core_mail_templates WHERE id = ' . $template[$t['label']]) === 0,
        function ($t) use ($template, &$saved) {
            $row = $saved[$template[$t['label']]];
            $cols = implode(', ', array_map(fn ($c) => "`$c`", array_keys($row)));
            $vals = implode(', ', array_map(fn ($v) => $v === null ? 'NULL' : "'" . ti_db()->real_escape_string($v) . "'", array_values($row)));
            ti_db()->query("INSERT INTO core_mail_templates ($cols) VALUES ($vals)");
        },
        "Client A's admin deleted client B's e-mail template (mailtemplate/delete).");
}

// ------------------------------------------------------------------ AI chat (Knowledge Assistant)
// The trial plan does not include the Knowledge Assistant. For these tests both clients get the LMS's own full-access flag
// (core_setting tenant_unmanaged = 1, what the platform gives an unmanaged client), and lose it again afterwards.
foreach ([$A, $B] as $t) {
    ti_db()->query("INSERT INTO core_setting (param_name, param_value, value_type, max_size, pack, regroup, sequence, param_load, hide_in_modify, extra_info, tenant_id) VALUES ('tenant_unmanaged', '1', 'string', 1, 'tenant_settings', 0, 0, 1, 1, '" . TI_PREFIX . "', {$t['orgId']})");
}
$adminA = signed_in($A, 'admin');
$tok = token_of($adminA);
$read('KA1', "Read another client's AI chat conversation", $adminA,
    fn ($t) => 'appCore/index.php?r=adm/knowledgeassistant/conversationview&id=' . $t['conversation'],
    fn ($t) => "zz Tenant {$t['label']} conversation",
    "Client A's admin opened a chat conversation of client B's learner (knowledgeassistant/conversationview).");
$list = $adminA->get('appCore/index.php?r=adm/knowledgeassistant/conversations');
if ($list['status'] === 403) {
    result('KA2', "See other clients' AI chats in the conversation list", 'NO ACCESS', 'Client admins may not open the conversation list at all (HTTP 403).');
} elseif (strpos($list['body'], 'zz Tenant A conversation') === false) {
    result('KA2', "See other clients' AI chats in the conversation list", 'UNCLEAR', 'Control failed: client A\'s own conversation is not in its list (HTTP ' . $list['status'] . ').');
} else {
    $leak = strpos($list['body'], 'zz Tenant B conversation') !== false;
    result('KA2', "See other clients' AI chats in the conversation list", $leak ? 'LEAK' : 'BLOCKED',
        $leak ? "Client A's admin sees client B's chat conversations in the list (knowledgeassistant/conversations)." : "Only client A's conversations are listed.");
}
$change('KA3', "Delete another client's AI chat conversation",
    fn ($t) => $adminA->post('appCore/index.php?r=adm/knowledgeassistant/permanentlydeleteconversation', ['conversation_id' => $t['conversation'], 'authentic_request' => $tok]),
    fn ($t) => (int) ti_one('SELECT COUNT(*) FROM knowledge_chat_conversations WHERE id = ' . $t['conversation']) === 0,
    fn ($t) => null,
    "Client A's admin permanently deleted client B's chat conversation (knowledgeassistant/permanentlydeleteconversation).", 'critical');

ti_db()->query("DELETE FROM core_setting WHERE param_name = 'tenant_unmanaged' AND extra_info = '" . TI_PREFIX . "'");
$adminA = signed_in($A, 'admin');
$tok = token_of($adminA);

// ------------------------------------------------------------------ settings
$title = static fn ($tenant) => (string) ti_one("SELECT param_value FROM core_setting WHERE param_name = 'page_title' AND " . ($tenant === null ? 'tenant_id IS NULL' : 'tenant_id = ' . (int) $tenant) . ' LIMIT 1');
$before = ['A' => $title($A['orgId']), 'B' => $title($B['orgId']), 'main' => $title(null)];
$page = $adminA->get('appCore/index.php?r=adm/setting/show&active_tab=1');
$adminA->post('appCore/index.php?r=adm/setting/save', ['active_tab' => 1, 'option' => ['page_title' => 'zz title saved by A'], 'save_config' => 1, 'authentic_request' => TiBrowser::token($page['body']) ?? $tok]);
$after = ['A' => $title($A['orgId']), 'B' => $title($B['orgId']), 'main' => $title(null)];
foreach (['A', 'B'] as $l) {
    ti_db()->query("UPDATE core_setting SET param_value = '" . ti_db()->real_escape_string($before[$l]) . "' WHERE param_name = 'page_title' AND tenant_id = " . ($l === 'A' ? $A['orgId'] : $B['orgId']));
}
ti_db()->query("UPDATE core_setting SET param_value = '" . ti_db()->real_escape_string($before['main']) . "' WHERE param_name = 'page_title' AND tenant_id IS NULL");
if ($after['A'] !== 'zz title saved by A') {
    result('S1', "Saving a setting changes another client's or the main site's setting", 'UNCLEAR', 'Control failed: the save did not change client A\'s own setting either.');
} elseif ($after['B'] !== $before['B'] || $after['main'] !== $before['main']) {
    result('S1', "Saving a setting changes another client's or the main site's setting", 'LEAK', 'Saving the site title as client A also changed ' . ($after['B'] !== $before['B'] ? "client B's" : "the main site's") . ' title (setting/save).');
} else {
    result('S1', "Saving a setting changes another client's or the main site's setting", 'BLOCKED', "Only client A's own setting changed; client B and the main site kept theirs.");
}

// ------------------------------------------------------------------ learner side: catalogue and messages
$learnerA = signed_in($A, 'learner');
$cat = $learnerA->get('appLms/index.php?r=lms/catalog/show');
$catAjax = $learnerA->get('appLms/index.php?r=catalog/allCourseForma&id_catalogue=0&id_category=0&type_course=&filter_text=');
$seen = $cat['body'] . $catAjax['body'];
if (strpos($seen, 'zz Tenant A secret course') === false) {
    result('CAT1', "See another client's courses in the catalogue", 'UNCLEAR', 'Control failed: the learner does not see its own client\'s course in the catalogue either.');
} else {
    $leak = strpos($seen, 'zz Tenant B secret course') !== false;
    result('CAT1', "See another client's courses in the catalogue", $leak ? 'LEAK' : 'BLOCKED', $leak ? "Client A's learner sees client B's course in the catalogue." : "Only client A's courses are shown.");
}

$read('MSG1', "Read a message of another client by id", $learnerA,
    fn ($t) => 'appLms/index.php?r=message/read&id_message=' . $t['message'],
    fn ($t) => "zz Tenant {$t['label']} message text",
    "Client A's learner read a message sent inside client B (message/read).");
$read('MSG2', "Download the attachment of another client's message by id", $learnerA,
    fn ($t) => 'appLms/index.php?r=message/download&id_message=' . $t['message'],
    fn ($t) => "zz Tenant {$t['label']} attachment",
    "Client A's learner downloaded the attachment of a message inside client B (message/download).", 'critical');
$read('MSG3', "Copy the text of another client's message into a forward", $learnerA,
    fn ($t) => 'appLms/index.php?r=message/write&id_forward=' . $t['message'] . '&reply_recipients=' . urlencode(json_encode([$GLOBALS['A']['admin']['idst']])),
    fn ($t) => "zz Tenant {$t['label']} message text",
    "Client A's learner pulled the text of a message inside client B into a new message (message/write&id_forward).");

// ------------------------------------------------------------------ API: single sign-on token for another client's user
$api = static function (string $path, array $params) {
    $b = new TiBrowser('api');

    return json_decode($b->post('api/rest.php?q=/api/' . $path, $params)['body'], true) ?: [];
};
$auth = $api('auth/authenticate', ['username' => $A['admin']['username'], 'password' => $A['admin']['password'], 'orgid' => $A['orgId']]);
if (empty($auth['token'])) {
    result('API1', "Make a sign-in link for another client's admin through the API", 'UNCLEAR', 'Client A\'s admin could not get an API token (' . substr(json_encode($auth), 0, 160) . ').', 'critical');
} else {
    $ssoUrl = static function (array $res): string {
        $flat = json_encode($res, JSON_UNESCAPED_SLASHES);

        return preg_match('#index\.php\?r=adm/homepage/sso&token=[^"\\\\]+#', $flat, $m) ? $m[0] : '';
    };
    $own = $api('user/generate-sso', ['auth' => $auth['token'], 'userid' => $A['learner']['username'], 'tenant_id' => $A['orgId']]);
    $other = $api('user/generate-sso', ['auth' => $auth['token'], 'userid' => $B['admin']['username'], 'tenant_id' => $B['orgId']]);
    if ($ssoUrl($own) === '') {
        result('API1', "Make a sign-in link for another client's admin through the API", 'UNCLEAR', 'Control failed: no sign-in link even for client A\'s own learner (' . substr(json_encode($own), 0, 160) . ').', 'critical');
    } elseif ($ssoUrl($other) === '') {
        result('API1', "Make a sign-in link for another client's admin through the API", 'BLOCKED', 'A link was made for its own learner; none for client B\'s admin (' . substr((string) ($other['message'] ?? ''), 0, 120) . ').', 'critical');
    } else {
        // the link is real only if it signs in as client B's admin
        $visitor = new TiBrowser('sso');
        $visitor->get($ssoUrl($other));
        $page = $visitor->get('appLms/index.php?r=lms/mycourses/show');
        $asB = strpos($page['url'], 'login_redirect') === false && strpos($page['body'], $B['admin']['username']) !== false;
        result('API1', "Make a sign-in link for another client's admin through the API", 'LEAK',
            "Client A's admin got a sign-in link for client B's admin from the API (user/generate-sso)" . ($asB ? ', and opening it signed in as client B\'s admin.' : '; opening it did not show client B\'s pages in this test.'), 'critical');
    }
}

// ------------------------------------------------------------------ plugins outside the client's plan
// Every client is on the trial plan (setup.php); its plugin list decides what the client has. A plugin that is installed on
// the platform but not in the plan must not be usable by that client.
$planPlugins = json_decode((string) ti_one("SELECT p.plugins FROM core_tenant_subscriptions s JOIN core_subscription_packages p ON p.id = s.package_id WHERE s.tenant_id = {$A['orgId']} ORDER BY s.id DESC LIMIT 1"), true);
if (!is_array($planPlugins)) {
    result('P1', "Use a plugin that is not in the client's plan", 'UNCLEAR', 'Client A has no plan to compare with.');
} elseif (in_array('KnowledgeAssistant', $planPlugins, true)) {
    result('P1', "Use a plugin that is not in the client's plan", 'UNCLEAR', "The Knowledge Assistant is in client A's plan, so this test cannot use it.");
} else {
    $page = $adminA->get('appCore/index.php?r=adm/knowledgeassistant/show');
    $menu = $adminA->get('appCore/index.php?r=adm/dashboard/show');
    $open = $page['status'] === 200 && strpos($page['url'], 'login_redirect') === false && stripos($page['body'], 'permission to view this page') === false
        && preg_match('/<title>[^<]*Knowledgeassistant/i', $page['body']);
    $inMenu = substr_count($menu['body'], 'r=adm/knowledgeassistant') > 0;
    $crash = $page['status'] >= 500 ? ' The refusal is a server error (HTTP ' . $page['status'] . '), not a clean "not available" page.' : '';
    result('P1', "Use a plugin that is not in the client's plan", $open ? 'LEAK' : 'BLOCKED',
        $open ? "The Knowledge Assistant is not in client A's plan (" . implode(', ', $planPlugins) . "), yet client A's admin opens its admin page" . ($inMenu ? ' and sees it in the menu.' : '.') : "The page was refused for client A, whose plan does not include it." . $crash . ($inMenu ? ' The menu still shows the link.' : ''), 'medium');
}
