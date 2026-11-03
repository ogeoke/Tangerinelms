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

class NewsLmsController extends LmsController
{
    public $name = 'news';

    private $model;


    public function init()
    {
        $this->model = new NewsLms();
    }

    public function show()
    {
        $ma = new Man_MiddleArea();
        if (!$ma->currentCanAccessObj('news')) {
            Notification::error('Sorry you are not allowed to access this page');
            Util::jump_to('index.php?r=lms/dashboard/show');
        }
        $newsId = Tangerine365\lib\Get::req('newsid', DOTY_INT, null);
        if(empty($newsId)) {
            Util::jump_to('index.php?r=lms/dashboard/show');
        }
        $result = $this->model->getNews($newsId);
        if(empty($result)) {
            Util::jump_to('index.php?r=lms/dashboard/show');
        }

        if(!$result['success']){
            Notification::error($result['message'] ?? 'Sorry an error occurred while loading the news');
            Util::jump_to('index.php?r=lms/dashboard/show');
        }

        $params = [
            'news' =>$result['news'],
            'allnews' => $this->model->getAllNews(5),
        ];
       $this->render('show',$params);
    }

    public function all()
    {
        $ma = new Man_MiddleArea();
        if (!$ma->currentCanAccessObj('news')) {
            Notification::error('Sorry, you are not allowed to access this page');
            return Util::jump_to('index.php?r=lms/dashboard/show');
        }

        $allNews = $this->model->getAllNews() ?? [];

        $this->render('all', [
            'allNews' => $allNews,
        ]);
    }


}
