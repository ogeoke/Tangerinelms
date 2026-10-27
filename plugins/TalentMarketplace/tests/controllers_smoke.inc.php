<?php

/**
 * The controllers and views, run with stand-ins for the LMS classes. Included by integration_mysql.php after its scenarios, so it uses their
 * data and helpers ($svc, $opps, $apps, $appRepo, $profiles, $vid, $tenant, check()).
 */

use Plugin\TalentMarketplace\Ai\AiAssist;
use Plugin\TalentMarketplace\Support\Csrf;
use Plugin\TalentMarketplace\Support\Settings;

sql_query('DROP TABLE IF EXISTS core_setting');
sql_query('CREATE TABLE core_setting (param_name VARCHAR(255) PRIMARY KEY, param_value TEXT, tenant_id INT NULL)');
sql_query("INSERT INTO core_setting (param_name, param_value) VALUES ('talentmarketplace_enabled','on'),('talentmarketplace_ai_wording','on'),('talentmarketplace_self_threshold','60'),('talentmarketplace_weight_self','50'),('talentmarketplace_weight_unknown','50'),('talentmarketplace_explain_per_hour','20'),('talentmarketplace_explain_days','60')");
$_SESSION = [];
require_once __DIR__ . '/lms_stubs.php';
require_once $root . '/Features/appCore/controllers/TalentmarketplaceAdmController.php';
require_once $root . '/Features/appLms/controllers/TalentmarketplaceLmsController.php';

$tenant(0);
Settings::$override = ['talentmarketplace_enabled' => 'on', 'talentmarketplace_ai_wording' => 'on'];
$GLOBALS['tm_settings'] = [];

/** runs one action of a controller; returns [output, redirect url or null] */
$run = static function (string $class, string $action, array $get = [], ?array $post = null, int $user = 1, array $perms = ['view' => true, 'manage' => true, 'review' => true]): array {
    $GLOBALS['tm_user'] = new Plugin\TalentMarketplace\TmUser($user);
    $GLOBALS['tm_perms'] = $perms;
    $_GET = $get;
    $_POST = $post === null ? [] : $post + ['token' => Csrf::token()];
    $_SERVER['REQUEST_METHOD'] = $post === null ? 'GET' : 'POST';
    $c = new $class();
    $c->init();
    try {
        $c->$action();
    } catch (TmRedirect $r) {
        return [$c->output, $r->url];
    }

    return [$c->output, null];
};
$adm = 'TalentmarketplaceAdmController';
$lms = 'TalentmarketplaceLmsController';

// a vacancy with a hostile title, to check that every screen escapes it
$xss = '<script>alert(1)</script> Analyst';
$smoke = $svc->create(['title' => $xss, 'description' => '<img src=x onerror=alert(2)>', 'id_fncrole' => 100, 'department_code' => '', 'start_date' => '', 'end_date' => '', 'apply_by' => '', 'places_total' => 5], $svc->requirementsFromRole(100), 1);
$svc->publish($smoke['id']);
$sid = $smoke['id'];

[$out] = $run($adm, 'show');
check('HR list: shows the vacancies, escaped', strpos($out, 'Data Analyst, finance') !== false && strpos($out, '<script>alert(1)') === false && strpos($out, '&lt;script&gt;') !== false);
check('HR list: has the New vacancy button for someone who can manage', strpos($out, 'New vacancy') !== false);
[$out] = $run($adm, 'show', [], null, 1, ['view' => true]);
check('HR list: a view-only administrator gets no buttons to change anything', strpos($out, 'New vacancy') === false && strpos($out, '/publish') === false && strpos($out, '/cancel') === false);

[$out] = $run($adm, 'edit');
check('vacancy form: lists the company roles of the tenant only', strpos($out, 'Data Analyst') !== false && strpos($out, 'Accountant') !== false && strpos($out, 'Seven Engineer') === false);
check('vacancy form: tells HR to create a missing role in Company Roles (no way to type one)', strpos($out, 'Create it in Company Roles') !== false && strpos($out, 'index.php?r=adm/functionalroles/show') !== false && strpos($out, 'name="role_name"') === false);
check('vacancy form: competences of other tenants are not offered', strpos($out, 'Kafka') === false && strpos($out, 'Power BI') !== false);
[$out] = $run($adm, 'edit', ['id' => $vid]);
check('vacancy form: opens an existing vacancy', strpos($out, 'Data Analyst, finance') !== false);
[$o, $u] = (function () use ($run, $adm, $vid, $tenant) { $tenant(7); $r = $run($adm, 'edit', ['id' => $vid], null, 10); $tenant(0); return $r; })();
check('vacancy form: tenant 7 cannot open a vacancy of the main site', $u !== null && strpos($u, 'notfound') !== false);

[$out, $url] = $run($adm, 'save', [], ['id' => 0, 'do' => 'prefill', 'id_fncrole' => 100, 'title' => 'Draft title']);
check('prefill loads the role requirements into the form and does not save', $url === null && strpos($out, 'The requirements of the company role were loaded') !== false && (int)sql_fetch_row(sql_query("SELECT COUNT(*) FROM tm_opportunity WHERE title = 'Draft title'"))[0] === 0);
AiAssist::$generate = static function () { return '{"description":"Analyse finance data and build dashboards.","competence_ids":[1,2,999]}'; };
[$out, $url] = $run($adm, 'save', [], ['id' => 0, 'do' => 'draft', 'id_fncrole' => 100, 'title' => 'Draft', 'brief' => 'a finance analyst']);
check('AI draft fills the description and competences for HR to check, saves nothing', $url === null && strpos($out, 'Analyse finance data') !== false && strpos($out, 'A draft was written by AI') !== false);
AiAssist::$generate = static function () { throw new RuntimeException('off'); };
[$out] = $run($adm, 'save', [], ['id' => 0, 'do' => 'draft', 'id_fncrole' => 100, 'title' => 'Draft', 'brief' => 'x']);
check('AI draft when AI is not available: a plain message, nothing lost', strpos($out, 'AI is not available right now') !== false);
AiAssist::$generate = null;

[$out, $url] = $run($adm, 'save', [], ['id' => 0, 'do' => 'save', 'title' => 'X', 'id_fncrole' => 200, 'places_total' => 0]);
check('saving an invalid form shows the errors and keeps the form', $url === null && strpos($out, 'Choose one of the company roles') !== false && strpos($out, 'tm-flash--error') !== false);
[$out, $url] = $run($adm, 'save', [], ['id' => 0, 'do' => 'save', 'title' => 'Controller vacancy', 'id_fncrole' => 101, 'places_total' => 2, 'req_competence' => ['1', '', '9'], 'req_min' => ['50', '', ''], 'req_importance' => ['required', 'required', 'required']]);
check('a requirement with a competence of another tenant blocks the save', $url === null && strpos($out, 'not available in your company') !== false);
[$out, $url] = $run($adm, 'save', [], ['id' => 0, 'do' => 'save', 'title' => 'Controller vacancy', 'id_fncrole' => 101, 'places_total' => 2, 'req_competence' => ['1', ''], 'req_min' => ['50', ''], 'req_importance' => ['preferred', 'required']]);
check('a valid form is saved and redirects', $url !== null && strpos($url, 'msg=saved') !== false);
$cid = (int)sql_fetch_row(sql_query("SELECT id FROM tm_opportunity WHERE title = 'Controller vacancy'"))[0];
check('the saved requirements are as posted', $opps->requirements($cid)[0]['importance'] === 'preferred' && $opps->requirements($cid)[0]['min_score'] === 50.0);
[$out, $url] = $run($adm, 'publish', [], ['id' => $cid]);
check('publish through the controller', strpos((string)$url, 'msg=published') !== false && $opps->find($cid)['status'] === 'published');
[$out, $url] = $run($adm, 'cancel', [], ['id' => $cid]);
check('cancel through the controller', strpos((string)$url, 'msg=cancelled') !== false && $opps->find($cid)['status'] === 'cancelled');
$_POST = [];
check('a change without the session token is not accepted', Csrf::valid() === false);

[$out] = $run($adm, 'applicants', ['id' => $vid]);
check('applicants: lists who applied with the match at the time', strpos($out, 'Ada Obi') !== false && strpos($out, 'At application') !== false && strpos($out, 'confirmed') !== false, substr(strip_tags($out), 0, 200));
check('applicants: the e-mail of the applicant is not shown', strpos($out, 'ada@example.com') === false);
check('applicants: says selection does not change company roles', strpos($out, 'does not change company roles or any permission') !== false);

$ana = $apps->apply(2, $sid, 'Smoke', true);
check('(setup) Ada applies to the second vacancy', $ana['ok']);
[$out, $url] = $run($adm, 'review', [], ['application_id' => $ana['id'], 'to' => 'in_review', 'note' => 'ok']);
check('review through the controller moves the application and returns to the list', strpos((string)$url, 'applicants&id=' . $sid) !== false && strpos((string)$url, 'msg=decided') !== false);
[$out, $url] = $run($adm, 'review', [], ['application_id' => $ana['id'], 'to' => 'selected']);
check('review: an impossible move is explained, not applied', strpos((string)$url, 'msg=notdecided') !== false && $appRepo->find($ana['id'])['status'] === 'in_review');
[$out] = $run($adm, 'applicants', ['id' => $sid]);
check('applicants: career interests are shown because Ada chose to share them', strpos($out, 'Shared career interests') !== false && strpos($out, 'Data Analyst') !== false);

[$out] = $run($adm, 'skills');
check('skills page renders', strpos($out, 'Suggestions waiting for you') !== false);
[$out, $url] = $run($adm, 'settings');
check('settings page renders the values', strpos($out, 'talentmarketplace_self_threshold') !== false && strpos($out, 'value="60"') !== false);
check('settings: the AI allowance and main switch are not offered here', strpos($out, 'monthly_token') === false && strpos($out, 'name="talentmarketplace_enabled"') !== false && strpos($out, 'managed by the platform administrator') !== false);
[$out, $url] = $run($adm, 'savesettings', [], ['talentmarketplace_enabled' => 'off', 'talentmarketplace_ai_wording' => 'on', 'talentmarketplace_self_threshold' => '70', 'talentmarketplace_weight_self' => '40', 'talentmarketplace_weight_unknown' => '30', 'talentmarketplace_explain_per_hour' => '10', 'talentmarketplace_explain_days' => '30']);
$saved = [];
$res = sql_query("SELECT param_name, param_value FROM core_setting WHERE param_name LIKE 'talentmarketplace_%'");
while ($row = sql_fetch_assoc($res)) {
    $saved[$row['param_name']] = $row['param_value'];
}
check('settings are saved', strpos((string)$url, 'msg=settingsaved') !== false && $saved['talentmarketplace_self_threshold'] === '70' && $saved['talentmarketplace_enabled'] === 'off');
[$out, $url] = $run($adm, 'savesettings', [], ['talentmarketplace_enabled' => 'on', 'talentmarketplace_ai_wording' => 'on', 'talentmarketplace_self_threshold' => '700', 'talentmarketplace_weight_self' => '40', 'talentmarketplace_weight_unknown' => '30', 'talentmarketplace_explain_per_hour' => '10', 'talentmarketplace_explain_days' => '30']);
$res = sql_query("SELECT param_value FROM core_setting WHERE param_name = 'talentmarketplace_enabled'");
check('one bad value: nothing is saved', strpos((string)$url, 'badsetting') !== false && sql_fetch_row($res)[0] === 'off');

// ---- the employee's pages
Settings::$override = ['talentmarketplace_enabled' => 'on', 'talentmarketplace_ai_wording' => 'on'];
$profiles->giveConsent(4);
[$out] = $run($lms, 'show', [], null, 4);
check('employee list: the open vacancies, escaped, with a match range', strpos($out, '&lt;script&gt;') !== false && strpos($out, '<script>alert(1)') === false && strpos($out, 'Confirmed match 0%') !== false, substr(strip_tags($out), 0, 300));
check('employee list: nothing from tenant 7', strpos($out, 'Seven') === false);
$profiles->withdrawConsent(3);
[$out] = $run($lms, 'show', [], null, 3);
check('without consent: vacancies are listed but not matched, and consent is asked', strpos($out, 'Allow and show my matches') !== false && strpos($out, 'Confirmed match') === false && strpos($out, '&lt;script&gt;') !== false);
[$out, $url] = $run($lms, 'consent', [], [], 3);
check('giving consent', strpos((string)$url, 'consenton') !== false && $profiles->hasConsent(3));
[$out, $url] = $run($lms, 'consent', [], ['do' => 'withdraw'], 3);
check('withdrawing consent', strpos((string)$url, 'consentoff') !== false && !$profiles->hasConsent(3));
[$out, $url] = $run($lms, 'detail', ['id' => $sid], null, 3);
check('detail without consent: requirements shown, no pills, no apply form', strpos($out, 'Power BI') !== false && strpos($out, 'tm-pill') === false && strpos($out, 'name="motivation"') === false && strpos($out, 'Allow the marketplace to use your skills') !== false);

AiAssist::$generate = static function () { return 'You have none of the requirements confirmed yet, but nothing here counts against you.'; };
[$out] = $run($lms, 'detail', ['id' => $sid], null, 4);
check('detail for Cy: explanation, unknown items, courses that can help, an apply form', strpos($out, 'nothing here counts against you') !== false && strpos($out, 'Not known yet') !== false && strpos($out, 'SQL Basics') !== false && strpos($out, 'Power BI Intro') !== false && strpos($out, 'name="motivation"') !== false);
check('detail: the AI note is shown when AI wrote the text', strpos($out, 'AI-written summary') !== false);
check('detail: a course of tenant 7 and the closed course are not offered', strpos($out, 'Seven SQL') === false && strpos($out, 'Old SQL') === false);
AiAssist::$generate = null;
Settings::$override['talentmarketplace_ai_wording'] = 'off';
[$out] = $run($lms, 'detail', ['id' => $sid], null, 4);
check('detail with AI wording off: the plain explanation, no AI note', strpos($out, 'Confirmed match for') !== false && strpos($out, 'written by AI') === false);
Settings::$override['talentmarketplace_ai_wording'] = 'on';
[$out, $url] = $run($lms, 'detail', ['id' => $vid], null, 11);
check('an employee of tenant 7 cannot open a vacancy of the main site', $url !== null && strpos($url, 'notfound') !== false);
[$out, $url] = $run($lms, 'detail', ['id' => 999999], null, 4);
check('an unknown vacancy is "not found"', strpos((string)$url, 'notfound') !== false);

[$out, $url] = $run($lms, 'apply', [], ['id' => $sid, 'motivation' => '<b>please</b>', 'share_interests' => '1'], 4);
check('Cy applies', strpos((string)$url, 'msg=applied') !== false);
[$out] = $run($lms, 'detail', ['id' => $sid], null, 4);
check('detail after applying: the status and the withdraw button, not the form', strpos($out, 'Withdraw application') !== false && strpos($out, 'name="motivation"') === false);
[$out] = $run($lms, 'applications', [], null, 4);
check('my applications: the status, the history, escaped', strpos($out, 'Received') !== false && strpos($out, '&lt;script&gt;') !== false && strpos($out, '<script>alert(1)') === false);
[$out, $url] = $run($lms, 'apply', [], ['id' => $sid], 4);
check('applying twice is refused with the reason', strpos((string)$url, 'notapplied') !== false && strpos((string)$url, 'already%20applied') !== false);
$cyApp = $appRepo->findFor($sid, 4);
[$out, $url] = $run($lms, 'withdraw', [], ['application_id' => $cyApp['id']], 2);
check('someone else cannot withdraw Cy\'s application', strpos((string)$url, 'notwithdrawn') !== false && $appRepo->find($cyApp['id'])['status'] === 'submitted');
[$out, $url] = $run($lms, 'withdraw', [], ['application_id' => $cyApp['id']], 4);
check('Cy withdraws', strpos((string)$url, 'msg=withdrawn') !== false && $appRepo->find($cyApp['id'])['status'] === 'withdrawn');

[$out, $url] = $run($lms, 'addplan', [], ['course_id' => 50, 'competence_id' => 1, 'opportunity_id' => $sid], 4);
check('add to my development plan', strpos((string)$url, 'planadded') !== false);
[$out] = $run($lms, 'plan', [], null, 4);
check('plan page shows the course and says it does not enrol', strpos($out, 'SQL Basics') !== false && strpos($out, 'does not enrol you') !== false);
[$out] = $run($lms, 'detail', ['id' => $sid], null, 4);
check('detail shows "In your plan" for that course', strpos($out, 'In your plan') !== false);
$planRepo = new Plugin\TalentMarketplace\Repository\PlanRepository();
$itemId = (int)sql_fetch_row(sql_query('SELECT id FROM tm_plan_item WHERE id_user = 4 AND id_course = 50'))[0];
[$out, $url] = $run($lms, 'removeplan', [], ['item_id' => $itemId], 2);
check('someone else cannot remove Cy\'s plan item', $planRepo->courseIds(4) === [50]);
[$out, $url] = $run($lms, 'removeplan', [], ['item_id' => $itemId], 4);
check('Cy removes it', $planRepo->courseIds(4) === []);

require_once dirname(__DIR__, 3) . '/lib/lib.plugineventnotifier.php';
// ---- Development plans (HR), the daily summary and the audit events of this part
$planSvc = new Plugin\TalentMarketplace\Service\PlanService();
$beforeAudit = count($audit);
check('plans: Cy adds a course', $planSvc->add(4, 50, 1, $sid)['ok']);
check('plans: adding a course is audited, without words', in_array('talent.plan_course_added', array_slice($audit, $beforeAudit), true));
[$out] = $run($adm, 'plans');
check('plans: HR sees who chose which course, and that Cy is not enrolled', strpos($out, 'Cy Dan') !== false && strpos($out, 'SQL Basics') !== false && strpos($out, 'Not enrolled yet') !== false);
[$out] = $run($adm, 'plans', ['show' => 'enrolled']);
check('plans: the filter "already enrolled" leaves Cy out', strpos($out, 'Cy Dan') === false);
sql_query('INSERT INTO learning_courseuser (idUser, idCourse, status) VALUES (4, 50, 1)');
[$out] = $run($adm, 'plans', ['show' => 'enrolled']);
check('plans: once enrolled in the LMS Cy is under "already enrolled", with the progress', strpos($out, 'Cy Dan') !== false && strpos($out, 'In progress') !== false);
sql_query('DELETE FROM learning_courseuser WHERE idUser = 4 AND idCourse = 50');

// the summary: one e-mail for the new choices, none the second time
sql_query('UPDATE tm_plan_item SET notified_at = NULL');
$sent = [];
PluginEventNotifier::$dispatcher = static function (array $def, array $recipients, string $subject, string $body, array $att) use (&$sent): string { $sent[] = [$def['class'], $recipients, $subject, $body]; return 'sent'; };
PluginEventNotifier::$adminIdsHook = static function (?int $tenant): array { return [1]; };
$first = Plugin\TalentMarketplace\Service\PlanSummary::run();
$second = Plugin\TalentMarketplace\Service\PlanSummary::run();
check('summary: one e-mail to the administrators for the new choices, none the second time', $first['emails'] === 1 && $first['items'] >= 1 && $second['emails'] === 0 && count($sent) === 1 && $sent[0][0] === 'TalentPlanSummary' && $sent[0][1] === [1]);
check('summary: it names the employee and the course, escaped', strpos($sent[0][3], 'Cy Dan') !== false && strpos($sent[0][3], 'SQL Basics') !== false && strpos($sent[0][3], '<script>') === false);
check('summary: it is audited', in_array('talent.plan_summary_sent', $audit, true));
PluginEventNotifier::$dispatcher = static function (array $def, array $recipients, string $subject, string $body, array $att): string { return 'disabled'; };
$planSvc->add(2, 51, 1, $sid);
$off = Plugin\TalentMarketplace\Service\PlanSummary::run();
check('summary: with the event switched off nothing is sent, and the choice counts as told (no backlog later)', $off['emails'] === 0 && (int)sql_fetch_row(sql_query('SELECT COUNT(*) FROM tm_plan_item WHERE notified_at IS NULL'))[0] === 0);
PluginEventNotifier::$dispatcher = static function (array $def, array $recipients, string $subject, string $body, array $att): string { return 'failed'; };
$planSvc->add(3, 51, 1, $sid);
Plugin\TalentMarketplace\Service\PlanSummary::run();
check('summary: when the mail could not be sent the choice waits for the next run', (int)sql_fetch_row(sql_query('SELECT COUNT(*) FROM tm_plan_item WHERE notified_at IS NULL'))[0] === 1);
PluginEventNotifier::$dispatcher = null;
PluginEventNotifier::$adminIdsHook = null;

// the skills page: bulk decisions are audited with counts
$skillRepo = new Plugin\TalentMarketplace\Repository\SkillMapRepository();
$skillRepo->add('zz bulk one', 1, 0.9, 'ai', 'suggested');
$skillRepo->add('zz bulk two', 1, 0.8, 'ai', 'suggested');
$ids = [];
$rs = sql_query("SELECT id FROM tm_skill_map WHERE skill_key LIKE 'zz bulk%'");
while ($rs && ($row = sql_fetch_row($rs))) { $ids[] = (int)$row[0]; }
$beforeAudit = count($audit);
$run($adm, 'decideskills', [], ['ids' => $ids, 'decision' => 'approve']);
$statuses = [];
$rs = sql_query("SELECT status FROM tm_skill_map WHERE skill_key LIKE 'zz bulk%'");
while ($rs && ($row = sql_fetch_row($rs))) { $statuses[] = $row[0]; }
check('skills: two ticked suggestions are approved together, and it is audited once', $statuses === ['approved', 'approved'] && array_slice($audit, $beforeAudit) === ['talent.skill_links_decided']);
$run($adm, 'savesettings', [], ['talentmarketplace_enabled' => 'on', 'talentmarketplace_ai_wording' => 'on', 'talentmarketplace_self_threshold' => '60', 'talentmarketplace_weight_self' => '50', 'talentmarketplace_weight_unknown' => '50', 'talentmarketplace_explain_per_hour' => '20', 'talentmarketplace_explain_days' => '60']);
check('settings: saving is audited', in_array('talent.settings_updated', $audit, true));

// ---- skills that no competence stands for: listed for HR, who can link one by hand
sql_query("INSERT INTO core_user_skill (user_idst, skill_name, skill_level, source) VALUES (2, 'Zig lang', 'novice', 'manual'), (3, 'Zig lang', 'intermediate', 'manual')");
[$out] = $run($adm, 'skills');
check('skills: a skill no competence stands for is listed with its number of employees', strpos($out, 'Skills without a competence') !== false && strpos($out, 'Zig lang') !== false && preg_match('/Zig lang.*?<td>2<\/td>/s', $out) === 1);
[, $url] = $run($adm, 'linkskill', [], ['skill_key' => 'zig lang', 'competence_id' => 999]);
check('skills: a competence that is not the tenant\'s cannot be chosen', strpos((string)$url, 'notlinked') !== false);
$beforeAudit = count($audit);
[, $url] = $run($adm, 'linkskill', [], ['skill_key' => 'zig lang', 'competence_id' => 1]);
check('skills: HR links it to a competence, and it is audited', strpos((string)$url, 'skilllinked') !== false && in_array('talent.skill_linked', array_slice($audit, $beforeAudit), true));
[$out] = $run($adm, 'skills');
check('skills: once linked it is no longer listed as without a competence', strpos($out, 'value="zig lang"') === false);
[, $url] = $run($adm, 'linkskill', [], ['skill_key' => 'not a skill of anybody', 'competence_id' => 1]);
check('skills: a skill nobody has cannot be linked', strpos((string)$url, 'notlinked') !== false);
