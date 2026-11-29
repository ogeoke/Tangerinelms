<?php

/*
 * Tangerine365 - The E-Learning Suite
 *
 * Copyright (c) 2013-2026 (Tangerine365)
 * https://www.tangerinelms.com
 * License https://www.gnu.org/licenses/old-licenses/gpl-2.0.txt
 *
 * based on FORMA - The E-Learning Suite, Copyright (c) 2013-2023 (Forma), https://www.formalms.org
 * from docebo 4.0.5 CE 2008-2012 (c) docebo
 * License https://www.gnu.org/licenses/old-licenses/gpl-2.0.txt
 */

defined('IN_TANGERINE365') or exit('Direct access is forbidden');

define('DASH_MAX_RSS_NEWS', 5);
define('_DOCEBO_CORP_BLOG_FEED_ID', 3);

class DashboardAdmController extends AdmController
{
    protected $model;
    protected $json;
    protected $permissions;

    /*
     * initialize the class
     */
    public function init()
    {
        parent::init();
        require_once _base_ . '/lib/lib.json.php';
        $this->json = new Services_JSON();
        $this->model = new DashboardAdm();

        YuiLib::load('autocomplete,tabview');

        $this->permissions = [
            'view' => checkPerm('view', true, 'dashboard', 'framework'),
            'view_user' => checkPerm('view', true, 'usermanagement', 'framework'),
            'add_user' => checkPerm('add', true, 'usermanagement', 'framework') && !is1Gov(), // 1Gov: accounts come from 1Gov SSO, never created or imported here
            'mod_user' => checkPerm('mod', true, 'usermanagement', 'framework'),
            'del_user' => checkPerm('del', true, 'usermanagement', 'framework'),
            'view_course' => checkPerm('view', true, 'course', 'lms'),
            'add_course' => checkPerm('add', true, 'course', 'lms'),
            'mod_course' => checkPerm('mod', true, 'course', 'lms'),
            'del_course' => checkPerm('del', true, 'course', 'lms'),
            'view_communications' => checkPerm('view', true, 'communication', 'lms') && !is1GovDisabledModule('communication'),
            'add_communications' => checkPerm('add', true, 'communication', 'lms') && !is1GovDisabledModule('communication'),
            'view_games' => checkPerm('view', true, 'games', 'lms'),
            'add_games' => checkPerm('add', true, 'games', 'lms'),
            'subscribe' => checkPerm('subscribe', true, 'course', 'lms'),
        ];
    }

    //----------------------------------------------------------------------------

    public function show()
    {

        Util::get_js(Tangerine365\lib\Get::rel_path('adm') . '/views/dashboard/dashboard.js', true, true);
        Util::get_js(Tangerine365\lib\Get::rel_path('adm') . '/views/dashboard/js/show.js', true, true);
        Util::get_css(Tangerine365\lib\Get::rel_path('adm') . '/views/dashboard/css/show.css', true, true);
        Util::get_js(Tangerine365\lib\Get::rel_path('base') . '/addons/jquery/chartist/chartist.min.js', true, true);
        Util::get_js(Tangerine365\lib\Get::rel_path('base') . '/addons/jquery/chartist-plugin-pointlabels/chartist-plugin-pointlabels.min.js', true, true);
        Util::get_css(Tangerine365\lib\Get::rel_path('base') . '/addons/jquery/chartist/chartist.min.css', true, true);
        Util::get_css(Tangerine365\lib\Get::rel_path('base') . '/addons/jquery/chartist/chartist.min.css', true, true);
        if (\PluginManager::is_plugin_active('Tiga')) {
            Util::get_css(Tangerine365\lib\Get::rel_path('base') . '/plugins/Tiga/Features/appLms/admin/views/tiga/tigacss.css?v=' . time(), true, true);
        }
        Util::get_js(Tangerine365\lib\Get::rel_path('base') . '/templates/modern/assets/js/pages/statistic.js', true, true);
        Util::get_js(Tangerine365\lib\Get::rel_path('base') . '/templates/modern/assets/vendor_components/chart.js-master/Chart.min.js', true, true);
        // Load one year once; the dashboard period controls filter these points client-side.
        $charts_num_days = 365;

        //check if there are any problems with technical configuration of the server
        $php_conf = ini_get_all();
        $problem = false;

        if (array_key_exists('register_globals', $php_conf) ? $php_conf['register_globals']['local_value'] : false) {
            $problem = true;
        }

        if (version_compare(PHP_VERSION, '5.2.0', '>')) {
            if ($php_conf['allow_url_include']['local_value']) {
                $problem = true;
            }
        }

        $arr_report = $this->model->getDashBoardReportList();

        //load date script for user creation and editing mask
        Form::loadDatefieldScript();

        $currentUser = \Tangerine365\lib\Tangerine365User::getCurrentUser();
        $isTenantView = isCloudInstance() && (isTenantInstance() || $currentUser->isTenantUser());
        $tenantId = (int) (getCurrentTenantId() ?: $currentUser->getTenantId());

        //render view
        $this->render('show', [
            'diagnostic_problem' => $problem,
            'lang_dir' => Lang::direction(),

            'can_approve' => checkPerm('approve_waiting_user', true, 'directory', 'framework'),
            'version' => $this->model->getVersionExternalInfo(),
            'file_version' => \Tangerine365\lib\Version\VersionChecker::getFileVersion(),
            'current_version' => \Tangerine365\lib\Version\VersionChecker::getCurrentVersion(),
            'installed_version' => \Tangerine365\lib\Version\VersionChecker::getInstalledVersion(),
            'upgrade_trigger' => (bool)\Tangerine365\lib\Version\VersionChecker::compareVersions(false)['upgradeTrigger'],
            'user_stats' => $this->model->getUsersStats(),
            'user_status_stats' => $this->model->getUserStatusStats(),
            // 1Gov: accounts come from 1Gov, so users are followed by when they last accessed the LMS, not when they registered
            'by_access' => is1Gov(),
            'recent_users' => $this->model->getRecentUsers(5, is1Gov()),

            'course_stats' => $this->model->getCoursesStats(),
            'course_months_stats' => $this->model->getCoursesMonthsStats(),
            'course_completions' => $this->model->getCourseCompletionCount(),
            'top_courses' => $this->model->getTopCourses(5),
            // on a tenant the admin sees their own organization, never the platform's system information
            'is_tenant_view' => $isTenantView,
            'tenant_info' => $isTenantView && $tenantId ? $this->model->getTenantInformation($tenantId) : null,
            'system_info' => $isTenantView ? null : $this->model->getSystemInformation(),

            'userdata_registrations_js' => $this->model->getUsersChartRegisterDataJS($charts_num_days, is1Gov() ? 'lastenter' : 'register_date'),

            'coursedata_subscriptions_js' => $this->model->getCoursesChartSubscriptionDataJS($charts_num_days),

            'coursedata_startattendings_js' => $this->model->getCoursesChartStartAttendingDataJS($charts_num_days),

            'coursedata_completed_js' => $this->model->getCoursesChartCompletedDataJS($charts_num_days),

            'permissions' => $this->permissions,

            'reports' => $arr_report,
        ]);
    }

    public function deactivate()
    {
        $output = ['success' => $this->model->deactivateFeeds()];
        \Tangerine365\lib\Audit\AuditLog::record('Dashboard Feeds Deactivation', [
            'summary' => 'Dashboard news feeds deactivated',
            'event_type' => 'settings.updated',
            'category' => 'settings',
            'resource' => \Tangerine365\lib\Audit\AuditLog::resource('settings', 'dashboard_feeds', 'Dashboard feeds', ['label' => 'Settings']),
            'result' => $output['success'] ? \Tangerine365\lib\Audit\AuditLog::RESULT_SUCCESS : \Tangerine365\lib\Audit\AuditLog::RESULT_FAILED,
        ]);
        echo $this->json->encode($output);
    }

    public function activate()
    {
        $output = ['success' => $this->model->activateFeeds()];
        \Tangerine365\lib\Audit\AuditLog::record('Dashboard Feeds Activation', [
            'summary' => 'Dashboard news feeds activated',
            'event_type' => 'settings.updated',
            'category' => 'settings',
            'resource' => \Tangerine365\lib\Audit\AuditLog::resource('settings', 'dashboard_feeds', 'Dashboard feeds', ['label' => 'Settings']),
            'result' => $output['success'] ? \Tangerine365\lib\Audit\AuditLog::RESULT_SUCCESS : \Tangerine365\lib\Audit\AuditLog::RESULT_FAILED,
        ]);
        echo $this->json->encode($output);
    }

    public function diagnostic_dialogTask()
    {
        $this->render('diagnostic_dialog', [
            'title' => Lang::t('_SERVERINFO', 'configuration'),
            'php_conf' => ini_get_all(),
            'sql_server_info' => sql_get_server_info(),
            'sql_additional_info' => $this->model->getSqlInfo(),
            'json' => $this->json,
        ]);
    }

    public function user_status_dialogTask()
    {
        $this->render('user_status_dialog', [
            'title' => Lang::t('_PROFILE', 'profile'),
            'json' => $this->json,
        ]);
    }

    public function certificateTask()
    {
        $json = new Services_JSON();
        $body = '';

        $body .= Form::openForm('subscr_course_form', 'ajax.adm_server.php?r=adm/dashboard/findcertificate');

        $body .= Form::getHidden('subscr_id_user', 'id_user', 0); //init with invalid id: we have to choose it with autocomplete textfield
        $body .= Form::getHidden('subscr_id_course', 'id_course', 0); //init with invalid id: we have to choose it with autocomplete textfield

        $body .= Form::getTextfield(Lang::t('_COURSE', 'standard'), 'certificate_course', 'certificate_course', 255, '');
        $body .= '<div id="certificate_course_container"></div>';

        $body .= Form::getTextfield(Lang::t('_USER', 'standard'), 'certificate_userid', 'certificate_userid', 255, '');
        $body .= '<div id="certificate_userid_container"></div>';

        $body .= Form::closeForm();

        $output['header'] = Lang::t('_CERTIFICATE', 'menu');
        $output['body'] = $body;
        echo $json->encode($output);
    }

    public function findcertificateTask()
    {
        $json = new Services_JSON();

        $c_course = Tangerine365\lib\Get::req('certificate_course', DOTY_MIXED, '');
        $id_course = Tangerine365\lib\Get::req('id_course', DOTY_INT, 0);
        $c_userid = Tangerine365\lib\Get::req('certificate_userid', DOTY_MIXED, '');
        $id_user = Tangerine365\lib\Get::req('id_user', DOTY_INT, 0);

        require_once _lms_ . '/lib/lib.course.php';
        $man_course = new Man_Course();
        $acl_man = \Tangerine365\lib\Tangerine365::getAclManager();

        if ($id_user <= 0) {
            $id_user = $acl_man->getUserST($c_userid);
        }
        if ($id_course <= 0) {
            if ($c_course != '') {
                $c_course = trim(preg_replace('|^\[([^\]]*)\][\s]*|i', '', $c_course));
            }
            $id_course = $man_course->getCourseIdByName($c_course);
        }

        //check if input is correct
        if ($id_user <= 0 || $id_course <= 0) {
            $output['success'] = false;
            $output['message'] = Lang::t('_INVALID_INPUT'); // International message
            echo $this->json->encode($output);

            return;
        }

        require_once \Tangerine365\lib\Tangerine365::inc(_lms_ . '/lib/lib.certificate.php');
        $cert = new Certificate();
        $released = $cert->certificateStatus($id_user, $id_course);
        $print = [];
        foreach ($released as $id_cert => $name) {
            $print[] = '<a class="ico-action subs_pdf" href="index.php?modname=certificate&certificate_id=' . $id_cert . '&course_id=' . $id_course . '&user_id=' . $id_user . '&op=send_certificate&of_platform=lms"><i data-lucide="file-down" aria-hidden="true"></i>'
                . '<span>' . $name . '</span>'
                . '</a>';
        }

        $res = $this->model->getDashBoardCertList($id_course, $id_user);
        $relesable = [];
        while (list($id_certificate, $name, $available_for_status, $user_status) = sql_fetch_row($res)) {
            if ($cert->canRelease($available_for_status, $user_status) && !isset($released[$id_certificate])) {
                $relesable[] = '<a class="ico-action subs_pdf" href="index.php?modname=certificate&certificate_id=' . $id_certificate . '&course_id=' . $id_course . '&user_id=' . $id_user . '&op=print_certificate&of_platform=lms"><i data-lucide="file-down" aria-hidden="true"></i>'
                    . '<span>' . $name . '</span>'
                    . '</a>';
            }
        }

        $output['success'] = true;
        $output['message'] = '';
        $output['message'] .= '<b>' . Lang::t('_CERTIFICATE_VIEW_CAPTION', 'certificate') . ':</b> ' . (count($print) > 0
                ? implode(', ', $print)
                : Lang::t('_NONE', 'standard')
            ) . '<br /><br />';
        $output['message'] .= '<b>' . Lang::t('_NEW_CERTIFICATE', 'certificate') . ':</b> ' . (count($relesable) > 0
                ? implode(', ', $relesable)
                : Lang::t('_NONE', 'standard')
            ) . '<br /><br />';

        echo $this->json->encode($output);
    }

    public function exportformatTask()
    {
        $this->render('export_dialog', [
            'id_report' => Tangerine365\lib\Get::req('id_report', DOTY_INT, true),
            'json' => $this->json,
        ]);
    }
}
