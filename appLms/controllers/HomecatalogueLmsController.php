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

class HomecatalogueLmsController extends CatalogLmsController
{
    public string $path_course;

    public function init()
    {
        if (!HomepageAdm::staticIsCatalogToShow()) {
            Util::jump_to('');
        }

        YuiLib::load('base,tabview');
        Lang::init('course');
        $this->path_course = $GLOBALS['where_files_relative'] . '/appLms/' . Tangerine365\lib\Get::sett('pathcourse') . '/';
        $this->model = new HomecatalogueLms();
        $this->_mvc_name = 'catalog';
        $this->acl_man = \Tangerine365\lib\Tangerine365::getAclManager();
    }

    public function isTabActive($tab_name)
    {
        return true;
    }

    protected function getBaseData()
    {
        $data = parent::getBaseData();
        $data['catalogueType'] = 'homecatalogue';
        $data['endpoint'] = 'lms/homecatalogue';

        return $data;
    }

    public function show()
    {
        $id_catalogue = Tangerine365\lib\Get::req('id_catalogue', DOTY_INT, 0);

        $catalogue = $this->model->GetGlobalJsonTree($id_catalogue, [CatalogLms::SHOW_RULES_EVERYONE]);
        $total_category = count($catalogue);

        $data = $this->getBaseData();

        $data = array_merge($data, [
            'id_catalogue' => $id_catalogue,
            'user_catalogue' => [],
            'show_general_catalogue_tab' => true,
            'show_empty_catalogue_tab' => false,
            'show_user_catalogue_tab' => false,
            'tab_actived' => false,
            'total_category' => $total_category,
            'starting_catalogue' => $id_catalogue,
            'catalogue' => $catalogue,
        ]);

        $this->render('catalog', [
            'data' => $data,
        ]);
    }

    public function allCourseForma()
    {
        $id_category = Tangerine365\lib\Get::req('id_category', DOTY_INT, 0);
        $typeCourse = Tangerine365\lib\Get::req('type_course', DOTY_STRING, '');
        $id_catalogue = Tangerine365\lib\Get::req('id_catalogue', DOTY_INT, 0);

        $courses = $this->model->getCatalogCourseList($typeCourse, 1, $id_catalogue, $id_category);

        foreach ($courses as $index => $course) {
            if ((int) $course['show_rules'] !== 0) {
                unset($courses[$index]);
            }
        }

        $data = $this->getBaseData();

        $data = array_merge($data, compact('courses', 'id_catalogue'));

        $this->render('courselist', ['data' => $data]);
    }
}
