<?php

defined('IN_TANGERINE365') or exit('Direct access is forbidden.');

use Plugin\ManagerTools\Employee\EmployeePage;
use Plugin\ManagerTools\Recommend\Recommendations;
use Plugin\ManagerTools\Skills\RoleMatch;
use Plugin\ManagerTools\Skills\SkillsService;
use Plugin\ManagerTools\Skills\TeamMatrix;
use Plugin\ManagerTools\Support\Audit;
use Plugin\ManagerTools\Team\ManagerRepository;
use Plugin\ManagerTools\Team\TeamResolver;
use Plugin\TalentMarketplace\Support\Csrf;

/**
 * The manager's pages in the learner area ("My team"): the skills of the team against what the roles need, one person's page, the role match, and the
 * recommendation of a course for a gap. A person sees these pages only when an administrator has made them a manager, and only the people of their own
 * team (TeamResolver::manages); the tenant is the signed-in user's own. Opening a person's page is written to the audit log.
 */
class ManagertoolsLmsController extends LmsController
{
    public $name = 'managertools';

    public function init()
    {
        \Plugin\ManagerTools\Plugin::bootstrap();
        $user = \Tangerine365\lib\Tangerine365User::getCurrentUser();
        if (!$user->isLoggedIn() || $user->isAnonymous()) {
            http_response_code(403);
            exit('Access denied.');
        }
        if (!\Plugin\ManagerTools\Plugin::isAvailable()) {
            http_response_code(404);
            exit('Manager Tools is not available.');
        }
        \Util::get_css(\Tangerine365\lib\Get::rel_path('base') . '/plugins/TalentMarketplace/assets/talentmarketplace.css?v=' . (int)filemtime(_plugins_ . '/TalentMarketplace/assets/talentmarketplace.css'), true, true);
        \Util::get_js(\Tangerine365\lib\Get::rel_path('base') . '/plugins/TalentMarketplace/assets/talentmarketplace.js?v=' . (int)filemtime(_plugins_ . '/TalentMarketplace/assets/talentmarketplace.js'), true, true, 'text/javascript', 'defer');
        \Util::get_css(\Tangerine365\lib\Get::rel_path('base') . '/plugins/ManagerTools/assets/managertools.css?v=' . (int)filemtime(_plugins_ . '/ManagerTools/assets/managertools.css'), true, true);
    }

    public function viewPath()
    {
        return _plugins_ . '/ManagerTools/Features/appLms/views';
    }

    private function userId(): int
    {
        return (int)\Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt();
    }

    /** the people of the signed-in manager's team, or null when they are not a manager */
    private function team(): ?array
    {
        $me = $this->userId();
        $resolver = new TeamResolver();

        return $resolver->isManager($me) ? $resolver->usersOf($me) : null;
    }

    private function token(): array
    {
        return ['csrf' => Csrf::field() . Csrf::signatureField()];
    }

    /** the team skills matrix, with a short summary and what is missing in the set-up */
    public function show()
    {
        $team = $this->team();
        if ($team === null) {
            $this->render('nomanager', []);

            return;
        }
        $matrix = $team ? (new TeamMatrix())->build($team) : ['columns' => [], 'rows' => [], 'hidden_columns' => 0, 'summary' => ['people' => 0, 'with_attention' => 0, 'totals' => []], 'setup' => ['people_without_role' => 0, 'roles_without_requirements' => []]];
        Audit::record('Team Skills Viewed', 'A manager opened the team skills', 'manager_tools.team_viewed', [$this->userId()], ['People' => count($team)]);
        $this->render('show', ['matrix' => $matrix, 'close' => \Plugin\ManagerTools\Support\Settings::closePercent()]);
    }

    /** one person of the team */
    public function employee()
    {
        $team = $this->team();
        $id = (int)\Tangerine365\lib\Get::req('id', DOTY_INT, 0);
        if ($team === null || !in_array($id, $team, true)) {
            $this->refused();
        }
        $page = (new EmployeePage())->build($id);
        $gapIds = [];
        foreach ($page['skills'] as $s) {
            if (in_array($s['state'], [SkillsService::GAP, SkillsService::CLOSE], true)) {
                $gapIds[] = $s['id_competence'];
            }
        }
        $recommend = new Recommendations();
        Audit::record('Employee Page Viewed', 'A manager opened the page of a person of their team', 'manager_tools.employee_viewed', [$this->userId(), $id]);
        $this->render('employee', $this->token() + [
            'page' => $page,
            'suggestions' => $gapIds ? $recommend->suggestionsFor($id, $gapIds) : [],
            'canRecommend' => Recommendations::available(),
            'msg' => (string)\Tangerine365\lib\Get::req('msg', DOTY_ALPHANUM, ''),
            'focus' => (int)\Tangerine365\lib\Get::req('skill', DOTY_INT, 0),
        ]);
    }

    /** the people of the team ranked for a company role */
    public function rolematch()
    {
        $team = $this->team();
        if ($team === null) {
            $this->refused();
        }
        $skills = new SkillsService();
        $roleId = (int)\Tangerine365\lib\Get::req('role', DOTY_INT, 0);
        $result = $roleId > 0 && $team ? (new RoleMatch($skills))->rank($roleId, $team) : null;
        if ($result !== null) {
            Audit::record('Role Match Viewed', 'A manager looked for people for a role', 'manager_tools.role_match_viewed', [$this->userId()], ['People' => count($team), 'Role' => $roleId]);
        }
        $this->render('rolematch', ['roles' => $skills->allRoles(), 'roleId' => $roleId, 'result' => $result, 'peopleInTeam' => count($team)]);
    }

    /** POST: recommend one or more courses to a person of the team */
    public function recommend()
    {
        $team = $this->team();
        $id = (int)\Tangerine365\lib\Get::req('id', DOTY_INT, 0);
        if ($team === null || $_SERVER['REQUEST_METHOD'] !== 'POST' || !Csrf::valid() || !in_array($id, $team, true)) {
            $this->refused();
        }
        $courses = isset($_POST['courses']) && is_array($_POST['courses']) ? array_map('intval', $_POST['courses']) : [];
        $result = (new Recommendations())->recommend($this->userId(), $id, $courses);
        \Util::jump_to('index.php?r=lms/managertools/employee&id=' . $id . '&msg=' . ($result['ok'] ? 'sent' : 'notsent'));
    }

    private function refused(): void
    {
        http_response_code(403);
        exit('Access denied.');
    }
}
