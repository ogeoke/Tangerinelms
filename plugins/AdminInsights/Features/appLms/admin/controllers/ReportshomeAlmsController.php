<?php

defined('IN_TANGERINE365') or exit('Direct access is forbidden');

use Plugin\AdminInsights\Report\Catalogue;

/**
 * The home page of Reports: the way to build a report of your own (the report builder of the LMS, which is not changed), the saved reports, and the
 * ready-made reports of Admin Insights, in groups. It shows links only: nothing here reads learner data or changes anything.
 */
class ReportshomeAlmsController extends AlmsController
{
    public const mod_name = 'report';

    public function init()
    {
        \Plugin\AdminInsights\Plugin::bootstrap();
        if (!checkPerm('view', true, self::mod_name, 'lms')) {
            http_response_code(403);
            exit('Access denied.');
        }
    }

    public function viewPath()
    {
        return _plugins_ . '/AdminInsights/Features/appLms/admin/views';
    }

    public function show()
    {
        $insights = false;
        try {
            $insights = \Plugin\AdminInsights\Plugin::isAvailable() && checkPerm('view', true, 'admininsights', 'lms');
        } catch (\Throwable $e) {
            $insights = false;
        }
        $this->render('show', ['catalogue' => Catalogue::REPORTS, 'insights' => $insights, 'canCreate' => (bool)checkPerm('mod', true, self::mod_name, 'lms')]);
    }
}
