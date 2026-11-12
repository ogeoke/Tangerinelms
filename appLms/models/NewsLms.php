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

defined("IN_TANGERINE365") or exit("Direct access is forbidden.");

class NewsLms extends Model
{
    protected $db;

    public function __construct()
    {
        $this->db = \Tangerine365\db\DbConn::getInstance();
        parent::__construct();
    }

    public function getNews($newsId)
    {
        $ma = new Man_MiddleArea();

        $result = [
            'success' => false,
            'message' => 'Sorry an error has occurred',
        ];

        if (!$ma->currentCanAccessObj('news')) {
            $result['message'] = 'Sorry you are not allowed to access this page';
            return $result;
        }

        // tenant-scoped like the Overview news block (DashboardBlockNewsLms): another tenant's news must not open by id
        $query_news = "SELECT title, short_desc, long_desc, important, viewer, publish_date FROM " . $GLOBALS['prefix_lms'] . "_news_internal WHERE idNews = '" . (int) $newsId . "'"
            . getTenantQuery('%lms_news_internal');

        $res = sql_query($query_news);

        if (!$res) {
            $result = [
                'success' => false,
                'message' => 'Sorry an error has occurred while loading the news',
            ];
        }

        $newsDetails = sql_fetch_assoc($res);
        $currentUserIdsts = \Tangerine365\lib\Tangerine365User::getCurrentUser()->getArrSt();
        $viewer = $newsDetails['viewer'];
        $newsViewer = (is_string($viewer) && $viewer != false ? unserialize($viewer) : []);
        $intersect = array_intersect($currentUserIdsts, $newsViewer);

        if (!empty($intersect) || empty($newsViewer)) {
            $news = [
                'title' => !empty($newsDetails['title']) ? Layout::cleanSlashes($newsDetails['title']) : '',
                'short_desc' => !empty($newsDetails['short_desc']) ? Layout::cleanSlashes($newsDetails['short_desc']) : '',
                'long_desc' => !empty($newsDetails['long_desc']) ? Layout::cleanSlashes($newsDetails['long_desc']) : '',
                'important' => $newsDetails['important'],
                'date' => !empty($newsDetails['publish_date']) ? Format::date($newsDetails['publish_date'], 'date') : '', // for the 1Gov article page
            ];

            $result = [
                'success' => true,
                'news' => $news
            ];
        } else {
            $result = [
                'success' => false,
                'message' => 'You do not have permission to access the news'
            ];
        }
        return $result;
    }

    public function getAllNews($limit=null)
    {
        $news = [];
        $ma = new Man_MiddleArea();

        // the limit counts the news this user may see: it is applied after the audience check below (a LIMIT in the
        // query let restricted items take the slots, so "latest news" could show fewer items than it should)
        $limit = (int)$limit;

        if ($ma->currentCanAccessObj('news')) {
            $user_assigned = \Tangerine365\lib\Tangerine365User::getCurrentUser()->getArrSt();
            $query_news = "
            SELECT idNews, publish_date, title, short_desc,long_desc, important, viewer
            FROM %lms_news_internal
            WHERE (language = '" . \Tangerine365\lib\Tangerine365User::getCurrentUser()->getUserPreference()->getLanguage() . "'
            OR language = 'all') " . getTenantQuery('%lms_news_internal') . "
            ORDER BY important DESC, publish_date DESC"; // tenant-scoped like the Overview news block
            $re_news = sql_query($query_news);

            while (list($idNews, $publishDate, $title, $shortDesc, $longDesc, $important, $viewer) = sql_fetch_row($re_news)) {
                $viewer = (is_string($viewer) && $viewer != false ? unserialize($viewer) : []);
                $intersect = array_intersect($user_assigned, $viewer);

                if (!empty($intersect) || empty($viewer)) {
                    $news[] = [
                        'idNews' => $idNews,
                        'title' => !empty($title) ? Layout::cleanSlashes($title) : '',
                        'shortDescriptions' =>!empty($shortDesc) ? Layout::cleanSlashes($shortDesc) : '',
                        'longDescription' => !empty($longDesc) ? Layout::cleanSlashes($longDesc) : '',
                        'important' => $important,
                        'date' => Format::date($publishDate, 'date'),
                        'url' => 'index.php?r=lms/news/show&newsid=' . $idNews,
                    ];
                    if ($limit > 0 && count($news) >= $limit) {
                        break;
                    }
                }
            }
        }

        return $news;
    }
}
