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

defined('IN_TANGERINE365') or exit('Direct access is forbidden.');

require_once _base_ . '/lib/lib.json.php';

/**
 * Class DashboardLmsController.
 */
class DashboardLmsController extends LmsController
{
    public $name = '';

    /** @var DashboardLms */
    public $model;
    public Services_JSON $json;
    /**
     * @var array|true[]
     */
    public array $permissions;

    /**
     * DashboardLmsController constructor.
     *
     * @param $mvc_name
     */
    public function init()
    {
        $this->_mvc_name = 'dashboard';
        $this->permissions = [
            'view' => true,
            'mod' => true,
        ];
        /* @var Services_JSON json */
        $this->json = new Services_JSON();
        $this->model = new DashboardLms();
    }

    public function show()
    {
        checkPerm('view', true, $this->_mvc_name);
//        Util::get_css(Tangerine365\lib\Get::rel_path('base') . '/addons/tui.calendar-calendar/dist/toastui-calendar.min.css', true, true);
//        Util::get_js('https://cdnjs.cloudflare.com/ajax/libs/moment.js/2.29.3/moment.min.js', true, true);
//        Util::get_js('https://cdnjs.cloudflare.com/ajax/libs/chance/1.1.8/chance.min.js', true, true);
//        Util::get_js(Tangerine365\lib\Get::rel_path('base') . '/addons/tui.calendar-calendar/dist/toastui-calendar.ie11.min.js', true, true);
//        Util::get_js('https://cdn.daypilot.org/daypilot-all.min.js', true, true);
//        Util::get_js(Tangerine365\lib\Get::rel_path('base') . '/addons/tui.calendar-calendar/scripts/mock-data.js', true, true);
//        Util::get_js(Tangerine365\lib\Get::rel_path('base') . '/addons/tui.calendar-calendar/scripts/utils.js', true, true);
//        Util::get_css(Tangerine365\lib\Get::rel_path('base') . '/addons/tui.calendar-calendar/styles/reset.css', true, true);
//        Util::get_css(Tangerine365\lib\Get::rel_path('base') . '/addons/tui.calendar-calendar/styles/app.css', true, true);
//        Util::get_css(Tangerine365\lib\Get::rel_path('base') . '/addons/tui.calendar-calendar/styles/icons.css', true, true);
        Util::get_js(Tangerine365\lib\Get::rel_path('base') . '/templates/modern/assets/vendor_components/apexcharts-bundle/dist/apexcharts.js', true, true);


        $blocks = [];
        $blockPaths = [];
        $defaultLayout = null;

        if (Tangerine365\lib\Get::req('mycourses_tab', DOTY_STRING, null)) {
            $this->widget('lms_tab', [
                'active' => 'dashboard',
                'close' => false,
            ]);
        }

        $layouts = $this->model->getLayouts();
        /** @var DashboardLayoutLms $layout */
        foreach ($layouts as $layout) {
            if (!$layout->isDefault() && $layout->userCanAccess(\Tangerine365\lib\Tangerine365User::getCurrentUser())) {
                $defaultLayout = $layout;
                break;
            }
        }

        if(!$defaultLayout) {
            $defaultLayout = $this->model->getDefaultLayout();
        }


        if ($defaultLayout) {
            $blocks = $this->model->getBlocksViewData($defaultLayout->getId());

            /** @var DashboardBlockLms $block */
            $enabledBlocks = $this->model->getEnabledBlocks($defaultLayout->getId());
            foreach ($enabledBlocks as $block) {
                $blockPaths[] = $block->getViewPath();
            }
        }
        //Handle Tiga
        $pg = new PluginManager('Tiga');
        $tigaEnabled = false;
        $gamificationData = [];
        if ($pg::is_plugin_active("Tiga")) {
            $tigacontroller = $pg::get_feature('alms', 'tiga');
            $gamificationData = $tigacontroller->getGamificationDashboardGui();
            if(!empty($gamificationData) && isset($gamificationData['tigaViewPath'])){
                $blockPaths[] = $gamificationData['tigaViewPath'];
            }
            $tigaEnabled = true;
        }

        $user = \Tangerine365\lib\Tangerine365User::getCurrentUser();

        $this->render(
            'dashboard',
            [
                'blocks' => $blocks,
                'templatePath' => getPathTemplate(),
                'dashboardLayoutId' => $defaultLayout ? $defaultLayout->getId() : null,
                // 'userData' => $userData,
                'tigaEnabled' => $tigaEnabled,
                'gamificationData' => $gamificationData,
                'user'=>$user
            ],
            false,
            $blockPaths
        );
    }

    public function ajaxAction()
    {
        $result = ['status' => 200];
        $result['response'] = [];
        $blockParameter = Tangerine365\lib\Get::req('block', DOTY_MIXED);
        $actionParameter = Tangerine365\lib\Get::req('blockAction', DOTY_MIXED);
        $dashboardLayoutIdParameter = Tangerine365\lib\Get::req('dashboardLayoutId', DOTY_MIXED);

        $block = $this->model->getRegisteredBlock($dashboardLayoutIdParameter, $blockParameter);
        if (null !== $block) {
            if (method_exists($block, $actionParameter)) {
                $result['response'] = $block->$actionParameter();
            } else {
                $result['status'] = 400;
            }
        } else {
            $result['status'] = 400;
        }

        echo json_encode($result);
        exit();
    }
}
