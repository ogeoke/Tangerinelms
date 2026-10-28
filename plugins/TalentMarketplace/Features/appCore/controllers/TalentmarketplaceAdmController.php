<?php

defined('IN_FORMA') or exit('Direct access is forbidden.');

use Plugin\TalentMarketplace\Ai\AiAssist;
use Plugin\TalentMarketplace\Repository\ApplicationRepository;
use Plugin\TalentMarketplace\Repository\CompanyRoleRepository;
use Plugin\TalentMarketplace\Repository\CompetenceRepository;
use Plugin\TalentMarketplace\Repository\OpportunityRepository;
use Plugin\TalentMarketplace\Repository\ProfileRepository;
use Plugin\TalentMarketplace\Repository\SkillMapRepository;
use Plugin\TalentMarketplace\Service\ApplicationService;
use Plugin\TalentMarketplace\Service\MatchService;
use Plugin\TalentMarketplace\Service\Notifier;
use Plugin\TalentMarketplace\Service\OpportunityService;
use Plugin\TalentMarketplace\Service\RecommendationService;
use Plugin\TalentMarketplace\Service\SkillMapService;
use Plugin\TalentMarketplace\Support\Audit;
use Plugin\TalentMarketplace\Support\Csrf;
use Plugin\TalentMarketplace\Support\Text;

/**
 * The HR screens (Admin > Users > Talent Marketplace) for the vacancies of the administrator's own company.
 * Permissions of the administrator profiles: view (open the screens), manage (vacancies, skill links, settings), review (decide on applications).
 * Everything is limited to the tenant of the signed-in administrator by the repositories.
 */
class TalentmarketplaceAdmController extends AdmController
{
    public $name = 'talentmarketplace';

    private const SETTINGS = [
        'talentmarketplace_enabled' => 'enum',
        'talentmarketplace_ai_wording' => 'enum',
        'talentmarketplace_self_threshold' => 'pct',
        'talentmarketplace_weight_self' => 'pct',
        'talentmarketplace_weight_unknown' => 'pct',
        'talentmarketplace_explain_per_hour' => 'hours',
        'talentmarketplace_explain_days' => 'days',
    ];

    public function init()
    {
        \Plugin\TalentMarketplace\Plugin::bootstrap();
        if (!\PluginManager::is_plugin_active('TalentMarketplace') || !\Plugin\TalentMarketplace\Plugin::profileDataAvailable()) {
            http_response_code(404);
            exit('The Talent Marketplace is not available on this instance (it needs the CV import tables).');
        }
        if (!checkPerm('view', true, 'talentmarketplace', 'framework')) {
            http_response_code(403);
            exit('Access denied.');
        }
        \Util::get_css(\FormaLms\lib\Get::rel_path('base') . '/plugins/TalentMarketplace/assets/talentmarketplace.css?v=' . (int)filemtime(_plugins_ . '/TalentMarketplace/assets/talentmarketplace.css'), true, true);
        \Util::get_js(\FormaLms\lib\Get::rel_path('base') . '/plugins/TalentMarketplace/assets/talentmarketplace.js?v=' . (int)filemtime(_plugins_ . '/TalentMarketplace/assets/talentmarketplace.js'), true, true, 'text/javascript', 'defer');
    }

    public function viewPath()
    {
        return _plugins_ . '/TalentMarketplace/Features/appCore/views';
    }

    // ---- the vacancies ---------------------------------------------------------------------------

    public function show()
    {
        $filter = (string)($_GET['status'] ?? '');
        $service = new OpportunityService();
        $vacancies = (new OpportunityRepository())->listForHr($filter);
        foreach ($vacancies as &$v) {
            $v['role_changed'] = $v['status'] !== 'cancelled' && $service->roleChanged($v);
        }
        unset($v);
        $this->render('show', [
            'vacancies' => $vacancies,
            'filter' => $filter,
            'canManage' => checkPerm('manage', true, 'talentmarketplace', 'framework'),
            'canReview' => checkPerm('review', true, 'talentmarketplace', 'framework'),
            'enabled' => \Plugin\TalentMarketplace\Support\Settings::enabled(),
            'token' => Csrf::token(),
            'message' => $this->message(),
        ]);
    }

    /** The vacancy form: a new one, or ?id=N. */
    public function edit()
    {
        $this->need('manage');
        $id = (int)($_GET['id'] ?? 0);
        $vacancy = null;
        $requirements = [];
        if ($id > 0) {
            $repo = new OpportunityRepository();
            $vacancy = $repo->find($id);
            if ($vacancy === null) {
                $this->back('notfound');
            }
            $requirements = $repo->requirements($id);
        }
        $this->renderForm($vacancy, $requirements, []);
    }

    /** Saves the form, or (do=prefill / do=draft) fills it in from the company role or from AI and shows it again for the administrator to check. */
    public function save()
    {
        $this->need('manage', true);
        $id = (int)($_POST['id'] ?? 0);
        $input = [
            'title' => $_POST['title'] ?? '',
            'description' => $_POST['description'] ?? '',
            'id_fncrole' => (int)($_POST['id_fncrole'] ?? 0),
            'department_code' => $_POST['department_code'] ?? '',
            'start_date' => $_POST['start_date'] ?? '',
            'end_date' => $_POST['end_date'] ?? '',
            'apply_by' => $_POST['apply_by'] ?? '',
            'places_total' => $_POST['places_total'] ?? 1,
        ];
        $requirements = $this->postedRequirements();
        $service = new OpportunityService();
        $do = (string)($_POST['do'] ?? 'save');
        $notes = [];

        if ($do === 'prefill') {
            // the requirements of the chosen company role replace the list; the role itself is not touched
            $fromRole = $service->requirementsFromRole($input['id_fncrole']);
            if ($fromRole) {
                $requirements = $fromRole;
                $notes[] = Text::t('The requirements of the company role were loaded. Change them for this vacancy if you need to.');
            } else {
                $notes[] = Text::t('This company role has no competences set, or no role was chosen.');
            }
            $this->renderForm($this->formVacancy($id, $input), $requirements, $notes);

            return;
        }
        if ($do === 'draft') {
            $role = (new CompanyRoleRepository())->find($input['id_fncrole']);
            $competences = $this->competenceNames();
            $draft = $role === null ? null : (new AiAssist())->draftVacancy($role['name'], (string)($_POST['brief'] ?? ''), $competences, $this->userId());
            if ($draft === null) {
                $notes[] = $role === null ? Text::t('Choose the company role first.') : AiAssist::unavailableMessage();
            } else {
                $input['description'] = $draft['description'];
                foreach ($draft['competence_ids'] as $cid) {
                    if (!in_array($cid, array_column($requirements, 'id_competence'), true)) {
                        $requirements[] = ['id_competence' => $cid, 'min_score' => null, 'importance' => 'required', 'source' => 'ai'];
                    }
                }
                $notes[] = Text::t('A draft was written by AI. Read it, edit it and check the requirements before you save.');
            }
            $this->renderForm($this->formVacancy($id, $input), $requirements, $notes);

            return;
        }

        $result = $id > 0 ? $service->update($id, $input, $requirements) : $service->create($input, $requirements, $this->userId());
        if (!$result['ok']) {
            $this->renderForm($this->formVacancy($id, $input), $requirements, $result['errors'], true);

            return;
        }
        \Util::jump_to('index.php?r=adm/talentmarketplace/show&msg=saved');
    }

    public function publish()
    {
        $this->need('manage', true);
        $result = (new OpportunityService())->publish((int)($_POST['id'] ?? 0));
        $this->back($result['ok'] ? 'published' : 'cannotpublish', $result['errors'] ?? []);
    }

    public function close()
    {
        $this->need('manage', true);
        $this->back((new OpportunityService())->close((int)($_POST['id'] ?? 0)) ? 'closed' : 'notchanged');
    }

    public function cancel()
    {
        $this->need('manage', true);
        $this->back((new OpportunityService())->cancel((int)($_POST['id'] ?? 0)) ? 'cancelled' : 'notchanged');
    }

    // ---- applications ----------------------------------------------------------------------------

    public function applicants()
    {
        $this->need('review');
        $id = (int)($_GET['id'] ?? 0);
        $vacancy = (new OpportunityRepository())->find($id);
        if ($vacancy === null) {
            $this->back('notfound');
        }
        $applications = new ApplicationRepository();
        $profiles = new ProfileRepository();
        $rows = [];
        foreach ($applications->ofOpportunity($id) as $a) {
            $person = $profiles->person($a['id_user']);
            $a['person'] = $person ?: ['name' => Text::t('(an employee who is no longer in your company)'), 'userid' => '', 'email' => ''];
            // career interests are shown only when the employee chose to share them with this application
            $a['interests'] = $a['share_interests'] ? $profiles->careerPreferences($a['id_user']) : null;
            $a['events'] = $applications->events($a['id']);
            $a['moves'] = ApplicationService::REVIEW_FLOW[$a['status']] ?? [];
            $rows[] = $a;
        }
        // people the LMS data says fit this vacancy, for HR to choose from (only while the vacancy is open for applications)
        $recommended = $vacancy['status'] === 'published' ? (new RecommendationService())->forVacancy($vacancy) : [];
        $this->render('applicants', [
            'recommended' => $recommended,
            'vacancy' => $vacancy,
            'applications' => $rows,
            'counts' => $applications->counts($id),
            'token' => Csrf::token(),
            'message' => $this->message(),
        ]);
    }

    public function review()
    {
        $this->need('review', true);
        $applicationId = (int)($_POST['application_id'] ?? 0);
        $application = (new ApplicationRepository())->find($applicationId);
        $result = (new ApplicationService())->review($this->userId(), $applicationId, (string)($_POST['to'] ?? ''), (string)($_POST['note'] ?? ''));
        $target = $application ? 'index.php?r=adm/talentmarketplace/applicants&id=' . (int)$application['id_opportunity'] : 'index.php?r=adm/talentmarketplace/show';
        \Util::jump_to($target . '&msg=' . ($result['ok'] ? 'decided' : 'notdecided') . ($result['ok'] ? '' : '&why=' . rawurlencode($result['error'])));
    }

    /** HR invites a recommended employee to apply: an e-mail only, no application is made on their behalf */
    public function invite()
    {
        $this->need('review', true);
        $id = (int)($_POST['id'] ?? 0);
        $vacancy = (new OpportunityRepository())->find($id);
        $person = (new ProfileRepository())->person((int)($_POST['user_id'] ?? 0));
        $ok = $vacancy !== null && $vacancy['status'] === 'published' && $person !== null && (new Notifier())->invited($person, $vacancy['title']);
        if ($ok) {
            Audit::record('talent.candidate_invited', 'An employee was invited to apply for a vacancy', 'talent.candidate_invited', 'opportunity', $id, ['Vacancy id' => (string)$id]);
        }
        \Util::jump_to('index.php?r=adm/talentmarketplace/applicants&id=' . $id . '&msg=' . ($ok ? 'invited' : 'notinvited'));
    }

    // ---- skills: typed skill names and the competences they stand for ------------------------------

    public function skills()
    {
        $this->need('manage');
        $service = new SkillMapService();
        $names = $this->competenceNames();
        $suggestions = [];
        foreach ((new SkillMapRepository())->suggestions() as $s) {
            $suggestions[] = ['id' => (int)$s['id'], 'skill' => (string)$s['skill_key'], 'competence' => $names[(int)$s['id_competence']] ?? '?', 'confidence' => (int)round(100 * (float)$s['confidence'])];
        }
        $this->render('skills', [
            'suggestions' => $suggestions,
            'pending' => count($service->pendingSkills()),
            'unlinked' => $service->unlinked(),
            'competences' => (new CompetenceRepository())->all(),
            'aiAvailable' => (new AiAssist())->available(),
            'token' => Csrf::token(),
            'message' => $this->message(),
        ]);
    }

    /** Asks AI to suggest competences for the skills that have none yet. The suggestions wait for approval. */
    public function suggestskills()
    {
        $this->need('manage', true);
        $service = new SkillMapService();
        $stored = $service->suggest($service->pendingSkills(AiAssist::BATCH * 3), $this->userId());
        \Util::jump_to('index.php?r=adm/talentmarketplace/skills&msg=' . ($stored === null ? 'noai' : ($stored > 0 ? 'suggested' : 'nosuggestion')));
    }

    /** an administrator links a skill that no competence stands for to one competence of the LMS */
    public function linkskill()
    {
        $this->need('manage', true);
        $key = (string)($_POST['skill_key'] ?? '');
        $competenceId = (int)($_POST['competence_id'] ?? 0);
        $service = new SkillMapService();
        if ($competenceId <= 0 || !(new CompetenceRepository())->exists($competenceId) || !isset($service->unlinked()[$key])) {
            \Util::jump_to('index.php?r=adm/talentmarketplace/skills&msg=notlinked');
        }
        (new SkillMapRepository())->link($key, $competenceId, $this->userId());
        Audit::record('talent.skill_linked', 'A skill was linked to a competence', 'talent.skill_link', 'skill_map', $competenceId, ['Competence id' => (string)$competenceId]);
        \Util::jump_to('index.php?r=adm/talentmarketplace/skills&msg=skilllinked');
    }

    public function decideskill()
    {
        $this->need('manage', true);
        (new SkillMapRepository())->decide((int)($_POST['id'] ?? 0), ($_POST['decision'] ?? '') === 'approve', $this->userId());
        \Util::jump_to('index.php?r=adm/talentmarketplace/skills&msg=skilldone');
    }

    /** one or several suggestions at once: the buttons of a row ("one" = id:decision) or the ticked rows (ids[] + decision) */
    public function decideskills()
    {
        $this->need('manage', true);
        $repo = new SkillMapRepository();
        $pairs = [];
        if (!empty($_POST['one']) && preg_match('/^(\d+):(approve|reject)$/', (string)$_POST['one'], $m)) {
            $pairs[] = [(int)$m[1], $m[2] === 'approve'];
        } else {
            $approve = ($_POST['decision'] ?? '') === 'approve';
            foreach (array_slice((array)($_POST['ids'] ?? []), 0, 200) as $id) {
                if (is_scalar($id) && (int)$id > 0) {
                    $pairs[] = [(int)$id, $approve];
                }
            }
        }
        $done = ['approved' => 0, 'rejected' => 0];
        foreach ($pairs as [$id, $approve]) {
            if ($repo->decide($id, $approve, $this->userId())) {
                $done[$approve ? 'approved' : 'rejected']++;
            }
        }
        if ($done['approved'] + $done['rejected'] > 0) {
            Audit::record('talent.skill_links_decided', 'Suggested competences for skills were approved or rejected', 'talent.skill_links_decided', 'skill_map', null, ['Approved' => (string)$done['approved'], 'Rejected' => (string)$done['rejected']]);
        }
        \Util::jump_to('index.php?r=adm/talentmarketplace/skills&msg=skilldone');
    }

    // ---- development plans: the courses employees chose ------------------------------------------

    public function plans()
    {
        $this->need('review');
        $filter = (string)($_GET['show'] ?? '');
        if (!in_array($filter, ['', 'notenrolled', 'enrolled'], true)) {
            $filter = '';
        }
        $this->render('plans', [
            'items' => (new \Plugin\TalentMarketplace\Repository\PlanRepository())->forHr($filter),
            'filter' => $filter,
            'message' => $this->message(),
        ]);
    }

    // ---- settings --------------------------------------------------------------------------------

    public function settings()
    {
        $this->need('manage');
        $this->render('settings', [
            'values' => $this->settingValues(),
            'aiAvailable' => (new AiAssist())->available(),
            'profileData' => \Plugin\TalentMarketplace\Plugin::profileDataAvailable(),
            'token' => Csrf::token(),
            'message' => $this->message(),
        ]);
    }

    public function savesettings()
    {
        $this->need('manage', true);
        $clean = [];
        foreach (self::SETTINGS as $name => $kind) {
            $raw = trim((string)($_POST[$name] ?? ''));
            switch ($kind) {
                case 'enum':
                    $clean[$name] = $raw === 'on' ? 'on' : 'off';
                    break;
                case 'pct':
                    if (!preg_match('/^\d{1,3}$/', $raw) || (int)$raw > 100) {
                        \Util::jump_to('index.php?r=adm/talentmarketplace/settings&msg=badsetting');
                    }
                    $clean[$name] = (string)(int)$raw;
                    break;
                case 'hours':
                    if (!preg_match('/^\d{1,3}$/', $raw) || (int)$raw < 1) {
                        \Util::jump_to('index.php?r=adm/talentmarketplace/settings&msg=badsetting');
                    }
                    $clean[$name] = (string)(int)$raw;
                    break;
                default:
                    if (!preg_match('/^\d{1,3}$/', $raw) || (int)$raw > 365) {
                        \Util::jump_to('index.php?r=adm/talentmarketplace/settings&msg=badsetting');
                    }
                    $clean[$name] = (string)(int)$raw;
            }
        }
        // nothing is saved unless every value is right
        $before = $this->settingValues();
        foreach ($clean as $name => $value) {
            sql_query("UPDATE core_setting SET param_value = '" . sql_escape_string($value) . "' WHERE param_name = '" . sql_escape_string($name) . "'" . \Plugin\TalentMarketplace\Support\TenantScope::lmsAnd('core_setting'));
        }
        $changes = Audit::diff($before, $clean);
        Audit::record('talent.settings_updated', 'Talent Marketplace settings changed', 'talent.settings_updated', 'settings', null, ['Settings changed' => (string)count($changes)], 'success', $changes);
        \Util::jump_to('index.php?r=adm/talentmarketplace/settings&msg=settingsaved');
    }

    // ---- helpers ---------------------------------------------------------------------------------

    private function renderForm(?array $vacancy, array $requirements, array $notes, bool $failed = false): void
    {
        $roles = (new CompanyRoleRepository())->all();
        $this->render('edit', [
            'vacancy' => $vacancy,
            'requirements' => $requirements,
            'roles' => $roles,
            'competences' => (new CompetenceRepository())->all(),
            'notes' => $notes,
            'failed' => $failed,
            'aiAvailable' => (new AiAssist())->available(),
            'rolesUrl' => 'index.php?r=adm/functionalroles/show',
            'token' => Csrf::token(),
        ]);
    }

    /** the vacancy as the form had it, to show it again */
    private function formVacancy(int $id, array $input): array
    {
        return $input + ['id' => $id, 'status' => $id > 0 ? ((new OpportunityRepository())->find($id)['status'] ?? 'draft') : 'draft'];
    }

    private function postedRequirements(): array
    {
        $out = [];
        $ids = (array)($_POST['req_competence'] ?? []);
        $mins = (array)($_POST['req_min'] ?? []);
        $imp = (array)($_POST['req_importance'] ?? []);
        $src = (array)($_POST['req_source'] ?? []);
        foreach ($ids as $i => $cid) {
            if ((int)$cid > 0) {
                $out[] = ['id_competence' => (int)$cid, 'min_score' => $mins[$i] ?? null, 'importance' => $imp[$i] ?? 'required', 'source' => $src[$i] ?? 'manual'];
            }
        }

        return $out;
    }

    /** @return array [id => name] */
    private function competenceNames(): array
    {
        $out = [];
        foreach ((new CompetenceRepository())->all() as $c) {
            $out[$c['id']] = $c['name'];
        }

        return $out;
    }

    private function settingValues(): array
    {
        $out = [];
        foreach (array_keys(self::SETTINGS) as $name) {
            $out[$name] = (string)\FormaLms\lib\Get::sett($name, '');
        }

        return $out;
    }

    private function userId(): int
    {
        return (int)\FormaLms\lib\FormaUser::getCurrentUser()->getIdSt();
    }

    /** stops the request unless the administrator's profile has the permission (and, for a change, the token) */
    private function need(string $permission, bool $change = false): void
    {
        if (!checkPerm($permission, true, 'talentmarketplace', 'framework')) {
            http_response_code(403);
            exit('Access denied.');
        }
        if ($change && !Csrf::valid()) {
            http_response_code(400);
            exit('Invalid request. Go back and try again.');
        }
    }

    private function back(string $msg, array $why = []): void
    {
        \Util::jump_to('index.php?r=adm/talentmarketplace/show&msg=' . $msg . ($why ? '&why=' . rawurlencode(implode(' ', $why)) : ''));
    }

    private function message(): array
    {
        $texts = [
            'saved' => Text::t('The vacancy was saved.'),
            'published' => Text::t('The vacancy is published. Employees can now see it.'),
            'closed' => Text::t('The vacancy is closed.'),
            'cancelled' => Text::t('The vacancy was cancelled.'),
            'notchanged' => Text::t('Nothing was changed: the vacancy is not in a state where this is possible.'),
            'notfound' => Text::t('That vacancy was not found.'),
            'cannotpublish' => Text::t('The vacancy could not be published.'),
            'invited' => Text::t('The invitation was sent by e-mail.'),
            'notinvited' => Text::t('The invitation could not be sent (the employee has no valid e-mail address, or the vacancy is not open).'),
            'decided' => Text::t('The decision was saved and the employee was notified.'),
            'notdecided' => Text::t('The decision could not be saved.'),
            'suggested' => Text::t('The suggestions are below. Approve the ones that are right.'),
            'nosuggestion' => Text::t('AI found no competence in your company for these skills. They are listed below under "Skills without a competence": link one to a competence, or create the competence first in Competences.'),
            'skilllinked' => Text::t('The skill is linked to the competence. It now counts when employees are matched.'),
            'notlinked' => Text::t('The skill could not be linked. Choose a competence and try again.'),
            'noai' => AiAssist::unavailableMessage(),
            'skilldone' => Text::t('Saved.'),
            'settingsaved' => Text::t('The settings were saved.'),
            'badsetting' => Text::t('A setting has a value that is not allowed. Nothing was saved.'),
        ];
        $key = (string)($_GET['msg'] ?? '');
        if (!isset($texts[$key])) {
            return ['text' => '', 'failed' => false];
        }
        $why = (string)($_GET['why'] ?? '');

        return [
            'text' => $texts[$key] . ($why !== '' ? ' ' . mb_substr($why, 0, 300) : ''),
            'failed' => in_array($key, ['notchanged', 'notfound', 'cannotpublish', 'notdecided', 'notinvited', 'noai', 'badsetting'], true),
        ];
    }
}
