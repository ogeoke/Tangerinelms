<?php

defined('IN_TANGERINE365') or exit('Direct access is forbidden.');

use Plugin\TalentMarketplace\Ai\AiAssist;
use Plugin\TalentMarketplace\Repository\ApplicationRepository;
use Plugin\TalentMarketplace\Repository\CompetenceRepository;
use Plugin\TalentMarketplace\Repository\ExplanationRepository;
use Plugin\TalentMarketplace\Repository\OpportunityRepository;
use Plugin\TalentMarketplace\Repository\PlanRepository;
use Plugin\TalentMarketplace\Repository\ProfileRepository;
use Plugin\TalentMarketplace\Service\ApplicationService;
use Plugin\TalentMarketplace\Service\MatchService;
use Plugin\TalentMarketplace\Service\PlanService;
use Plugin\TalentMarketplace\Support\Audit;
use Plugin\TalentMarketplace\Support\Csrf;
use Plugin\TalentMarketplace\Support\Text;

/**
 * The employee's pages: vacancies of their own company, how they match, applying, their applications and their development plan.
 * An employee only ever sees and changes their own data; the tenant comes from their own user record.
 */
class TalentmarketplaceLmsController extends LmsController
{
    public $name = 'talentmarketplace';

    public function init()
    {
        \Plugin\TalentMarketplace\Plugin::bootstrap();
        $user = \Tangerine365\lib\Tangerine365User::getCurrentUser();
        if (!$user->isLoggedIn() || $user->isAnonymous()) {
            http_response_code(403);
            exit('Access denied.');
        }
        if (!\Plugin\TalentMarketplace\Plugin::isAvailable()) {
            http_response_code(404);
            exit('The Talent Marketplace is not available.');
        }
        \Util::get_css(\Tangerine365\lib\Get::rel_path('base') . '/plugins/TalentMarketplace/assets/talentmarketplace.css?v=' . (int)filemtime(_plugins_ . '/TalentMarketplace/assets/talentmarketplace.css'), true, true);
        \Util::get_js(\Tangerine365\lib\Get::rel_path('base') . '/plugins/TalentMarketplace/assets/talentmarketplace.js?v=' . (int)filemtime(_plugins_ . '/TalentMarketplace/assets/talentmarketplace.js'), true, true, 'text/javascript', 'defer');
    }

    public function viewPath()
    {
        return _plugins_ . '/TalentMarketplace/Features/appLms/views';
    }

    // ---- vacancies -------------------------------------------------------------------------------

    /** All open vacancies of the employee's company. With consent they are ordered by how well they match; without it they are simply listed. */
    public function show()
    {
        $userId = $this->userId();
        $profiles = new ProfileRepository();
        $personal = $profiles->hasConsent($userId);
        $matching = new MatchService();
        $applied = [];
        foreach ((new ApplicationRepository())->ofUser($userId) as $a) {
            $applied[$a['id_opportunity']] = $a['status'];
        }
        if ($personal) {
            $items = $matching->suggestions($userId);
        } else {
            $items = array_map(static function (array $o): array {
                return ['opportunity' => $o, 'match' => null, 'summary' => '', 'facts' => null];
            }, (new OpportunityRepository())->listOpen());
        }
        $this->render('show', [
            'items' => $items,
            'personal' => $personal,
            'applied' => $applied,
            'token' => Csrf::token(),
            'message' => $this->message(),
        ]);
    }

    public function detail()
    {
        $userId = $this->userId();
        $id = (int)($_GET['id'] ?? 0);
        $opportunities = new OpportunityRepository();
        $o = $opportunities->find($id);
        $application = (new ApplicationRepository())->findFor($id, $userId);
        // a vacancy that is not published is only shown to someone who applied for it
        if ($o === null || ($o['status'] !== 'published' && $application === null)) {
            \Util::jump_to('index.php?r=lms/talentmarketplace/show&msg=notfound');
        }
        $profiles = new ProfileRepository();
        $personal = $profiles->hasConsent($userId);
        $matching = new MatchService();
        $result = null;
        $explanation = ['text' => '', 'ai' => false];
        $courses = [];
        if ($personal) {
            $profile = $matching->profile($userId);
            $result = $matching->evaluate($profile, $o);
            $explanation = (new AiAssist())->explain($result, $userId, $profile['hash']);
            $courses = $matching->coursesForGaps($result, $userId);
        } else {
            $names = (new CompetenceRepository())->names(array_column($opportunities->requirements($id), 'id_competence'));
            $result = ['resolved' => array_map(static function (array $r) use ($names): array {
                return ['name' => $names[$r['id_competence']] ?? '', 'importance' => $r['importance'], 'status' => 'none', 'need' => $r['min_score']];
            }, array_filter($opportunities->requirements($id), static function (array $r) use ($names): bool {
                return isset($names[$r['id_competence']]);
            })), 'match' => null, 'opportunity' => $o];
        }
        $this->render('detail', [
            'o' => $o,
            'result' => $result,
            'personal' => $personal,
            'explanation' => $explanation,
            'courses' => $courses,
            'inPlan' => (new PlanRepository())->courseIds($userId),
            'application' => $application,
            'events' => $application ? (new ApplicationRepository())->events($application['id']) : [],
            'token' => Csrf::token(),
            'message' => $this->message(),
        ]);
    }

    // ---- consent: the employee decides whether the marketplace uses their data -------------------------

    public function consent()
    {
        $this->change();
        $profiles = new ProfileRepository();
        if (($_POST['do'] ?? '') === 'withdraw') {
            $profiles->withdrawConsent($this->userId());
            (new ExplanationRepository())->forget($this->userId());
            Audit::record('talent.consent_withdrawn', 'Marketplace consent withdrawn', 'talent.consent', 'consent', $this->userId());
            $this->go('show', 'consentoff');
        }
        $profiles->giveConsent($this->userId());
        Audit::record('talent.consent_given', 'Marketplace consent given', 'talent.consent', 'consent', $this->userId());
        $this->go('show', 'consenton');
    }

    // ---- applications ----------------------------------------------------------------------------

    public function apply()
    {
        $this->change();
        $id = (int)($_POST['id'] ?? 0);
        $result = (new ApplicationService())->apply($this->userId(), $id, (string)($_POST['motivation'] ?? ''), !empty($_POST['share_interests']));
        \Util::jump_to('index.php?r=lms/talentmarketplace/detail&id=' . $id . '&msg=' . ($result['ok'] ? 'applied' : 'notapplied') . ($result['ok'] ? '' : '&why=' . rawurlencode($result['error'])));
    }

    public function withdraw()
    {
        $this->change();
        $result = (new ApplicationService())->withdraw($this->userId(), (int)($_POST['application_id'] ?? 0));
        $this->go('applications', $result['ok'] ? 'withdrawn' : 'notwithdrawn', $result['error']);
    }

    public function applications()
    {
        $userId = $this->userId();
        $repo = new ApplicationRepository();
        $rows = $repo->ofUser($userId);
        foreach ($rows as &$a) {
            $a['events'] = $repo->events($a['id']);
        }
        unset($a);
        $this->render('applications', ['applications' => $rows, 'token' => Csrf::token(), 'message' => $this->message()]);
    }

    // ---- development plan ------------------------------------------------------------------------

    public function plan()
    {
        $this->render('plan', ['items' => (new PlanRepository())->ofUser($this->userId()), 'token' => Csrf::token(), 'message' => $this->message()]);
    }

    public function addplan()
    {
        $this->change();
        $opportunityId = (int)($_POST['opportunity_id'] ?? 0);
        $result = (new PlanService())->add($this->userId(), (int)($_POST['course_id'] ?? 0), (int)($_POST['competence_id'] ?? 0), $opportunityId);
        \Util::jump_to('index.php?r=lms/talentmarketplace/' . ($opportunityId > 0 ? 'detail&id=' . $opportunityId : 'plan') . '&msg=' . ($result['ok'] ? 'planadded' : 'notplanadded'));
    }

    public function removeplan()
    {
        $this->change();
        (new PlanService())->remove($this->userId(), (int)($_POST['item_id'] ?? 0));
        $this->go('plan', 'planremoved');
    }

    // ---- path to a role --------------------------------------------------------------------------

    /** the courses that lead from where the employee is to a company role of their own company */
    public function path()
    {
        $userId = $this->userId();
        $roleId = (int)($_GET['role'] ?? 0);
        $this->render('path', [
            'roles' => (new \Plugin\TalentMarketplace\Repository\CompanyRoleRepository())->all(),
            'lpath' => $roleId > 0 ? (new \Plugin\TalentMarketplace\Service\LearningPathService())->forRole($userId, $roleId) : null,
            'token' => Csrf::token(),
            'message' => $this->message(),
        ]);
    }

    public function addpath()
    {
        $this->change();
        $roleId = (int)($_POST['role'] ?? 0);
        $added = (new \Plugin\TalentMarketplace\Service\LearningPathService())->addToPlan($this->userId(), $roleId);
        if ($added > 0) {
            \Plugin\TalentMarketplace\Support\Audit::record('talent.path_added', 'An employee added the courses of a path to a role to their development plan', 'talent.path_added', 'key_role', $roleId, ['Role id' => (string)$roleId, 'Courses' => (string)$added]);
        }
        \Util::jump_to('index.php?r=lms/talentmarketplace/path&role=' . $roleId . '&msg=' . ($added > 0 ? 'pathadded' : 'pathnothing'));
    }

    // ---- helpers ---------------------------------------------------------------------------------

    private function userId(): int
    {
        return (int)\Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt();
    }

    /** a change must be a POST with the session token */
    private function change(): void
    {
        if (!Csrf::valid()) {
            http_response_code(400);
            exit('Invalid request. Go back and try again.');
        }
    }

    private function go(string $page, string $msg, string $why = ''): void
    {
        \Util::jump_to('index.php?r=lms/talentmarketplace/' . $page . '&msg=' . $msg . ($why !== '' ? '&why=' . rawurlencode($why) : ''));
    }

    private function message(): array
    {
        $texts = [
            'notfound' => Text::t('That vacancy was not found.'),
            'consenton' => Text::t('Done. The marketplace now uses your skills and career interests to suggest vacancies.'),
            'consentoff' => Text::t('Done. The marketplace no longer uses your skills and career interests. Your applications stay as they are.'),
            'applied' => Text::t('Your application was sent.'),
            'notapplied' => Text::t('Your application could not be sent.'),
            'withdrawn' => Text::t('Your application was withdrawn.'),
            'notwithdrawn' => Text::t('The application could not be withdrawn.'),
            'planadded' => Text::t('The course was added to your development plan.'),
            'notplanadded' => Text::t('The course could not be added.'),
            'pathadded' => Text::t('The courses of the path were added to your development plan.'),
            'pathnothing' => Text::t('Nothing new to add: the courses are already in your plan or completed.'),
            'planremoved' => Text::t('The course was removed from your plan.'),
        ];
        $key = (string)($_GET['msg'] ?? '');
        if (!isset($texts[$key])) {
            return ['text' => '', 'failed' => false];
        }
        $why = (string)($_GET['why'] ?? '');

        return [
            'text' => $texts[$key] . ($why !== '' ? ' ' . mb_substr($why, 0, 300) : ''),
            'failed' => in_array($key, ['notfound', 'notapplied', 'notwithdrawn', 'notplanadded'], true),
        ];
    }
}
