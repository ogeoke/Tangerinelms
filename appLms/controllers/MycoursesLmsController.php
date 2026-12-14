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
require_once \Tangerine365\lib\Tangerine365::inc(_lib_ . '/Helpers/Filters/Course/FilterCourseManager.php');

class MycoursesLmsController extends LmsController
{
    public $name = 'mycourses';

    private $model;

    private $filterManager;

    public function init()
    {
        $this->model = new MycoursesLms();
        $this->filterManager = new FilterCourseManager();
    }

    public function show()
    {
        // e.g. why a course could not be entered
        if (\Tangerine365\lib\Tangerine365::errorsExists()) {
            UIFeedback::error(\Tangerine365\lib\Tangerine365::getFormattedErrors());
        }

        if (!$tab = Tangerine365\lib\Get::req('mycourses_tab', DOTY_STRING, null)) {
            $tab = $this->model->getDefaultTab();
        }

        if (count($filters = Tangerine365\lib\Get::getRegexUrlMatches('filterCourse'))) {
            foreach ($filters as $filter) {
                $this->filterManager->setFilterByCookie($this->filterManager->getCookieIndex($filter, \Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt()), Tangerine365\lib\Get::req($filter));
            }
        }

        if ($req = $this->model->getTabReq($tab)) {
            $requesthandler = new RequestHandler($req, 'lms');
            $requesthandler->run();
        }
    }

    public function home()
    {
        if ($this->model->shouldRedirectToCatalogue()) {
            $url = $this->model->getCatalogueURL();
        } else {
            $url = $this->model->getMyCoursesURL();
        }

        Util::jump_to($url);
    }
}
