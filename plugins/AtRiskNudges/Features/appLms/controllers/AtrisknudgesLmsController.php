<?php

defined('IN_TANGERINE365') or exit('Direct access is forbidden.');

require_once _plugins_ . '/AtRiskNudges/Plugin.php';
require_once _plugins_ . '/AtRiskNudges/Features/shared/ListActions.php';

/** "Team reminders": a manager (Manager Tools) approves the reminders of the people of their own team. */
class AtrisknudgesLmsController extends LmsController
{
    use \Plugin\AtRiskNudges\ListActions;

    public $name = 'atrisknudges';

    private $team;

    public function init()
    {
        $user = \Tangerine365\lib\Tangerine365User::getCurrentUser();
        if (!$user->isLoggedIn() || $user->isAnonymous() || !\Plugin\AtRiskNudges\Support\Settings::enabled()) {
            http_response_code(403);
            exit('Access denied.');
        }
        $this->team = \Plugin\AtRiskNudges\Access::team();
    }

    public function viewPath()
    {
        return _plugins_ . '/AtRiskNudges/Features/appLms/views';
    }

    private function scope(): string
    {
        return \Plugin\AtRiskNudges\Access::manager($this->team ?? []);
    }

    private function route(): string
    {
        return 'lms/atrisknudges';
    }

    public function show()
    {
        $this->screen(['isAdmin' => false, 'isManager' => $this->team !== null]);
    }
}
