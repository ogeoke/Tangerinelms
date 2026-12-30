<?php

defined('IN_TANGERINE365') or exit('Direct access is forbidden.');

require_once _plugins_ . '/AtRiskNudges/Plugin.php';
require_once _plugins_ . '/AtRiskNudges/Features/shared/ListActions.php';

use Plugin\AtRiskNudges\Access;
use Plugin\AtRiskNudges\Audit;
use Plugin\AtRiskNudges\Nudges;
use Plugin\AtRiskNudges\Support\Settings;

/** Admin > At-risk learners. "Check now" is for the super administrator; the settings are on the Knowledge AI Assistant. */
class AtrisknudgesAlmsController extends AlmsController
{
    use \Plugin\AtRiskNudges\ListActions;

    public const mod_name = 'atrisknudges';

    public function init()
    {
        // whoever may open Admin Insights may open its At-risk tab
        if (!checkPerm('view', true, 'admininsights', 'lms')) {
            http_response_code(403);
            exit('Access denied.');
        }
    }

    public function viewPath()
    {
        return _plugins_ . '/AtRiskNudges/Features/appLms/admin/views';
    }

    private function scope(): string
    {
        return Access::admin();
    }

    private function route(): string
    {
        return 'alms/atrisknudges';
    }

    public function show()
    {
        $this->screen(['isAdmin' => true, 'isManager' => true]);
    }

    public function check()
    {
        $this->requirePost();
        if (!Access::isGodAdmin() || !Settings::enabled()) {
            $this->back('off');
        }
        $result = Nudges::scan();
        Audit::record('At-risk List Checked', 'The at-risk list was brought up to date by hand', 'at_risk.checked', ['New' => $result['new'], 'Waiting' => $result['open']]);
        $this->back('checked', $result['new']);
    }
}
