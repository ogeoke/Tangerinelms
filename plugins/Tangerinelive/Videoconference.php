<?php
declare(strict_types=1);
/*
 * Proctoring
 *
 * Copyright (c) 2024 (Zercom Systems)
 * https://zercomsystems.com/
 * License https://www.gnu.org/licenses/old-licenses/gpl-2.0.txt
 */

namespace Plugin\Tangerinelive;
use stdClass;
use Tangerine365\lib\Get;
use Tangerine365\lib\Session\SessionManager;

if (!class_exists('Plugin\Tangerinelive\Videoconference')) {
    class Videoconference
    {
        protected $acl_man;

        protected $model;

        public function __construct()
        {
            $this->model = new \TangerineliveLms();
            $this->acl_man = \Tangerine365\lib\Tangerine365::getAclManager();

            addJs('plugins/Tangerinelive/', 'videoconference.js?v=' . time());
            addCss2('plugins/Tangerinelive/', 'videoconference.css?v=' . time());
        }

        public function name()
        {
            return Plugin::getName();
        }

        private function show_meetings(&$url)
        {

        }

        private function save_meeting(&$url)
        {

        }

        private function delete_meeting(&$url)
        {

        }

        public function dispatchOperation($op)
        {
            require_once _base_ . '/lib/lib.urlmanager.php';
            $instance = \UrlManager::getInstance();
            $url = &$instance;
            $url->setStdQuery('modname=videoconference&op=show');
            $session = \Tangerine365\lib\Session\SessionManager::getInstance()->getSession();
            $idCourse = $session->get('idCourse');

            if (isset($_POST['undo'])) {
                $op = 'show';
            }
            if (empty($idCourse)) {
                \Util::jump_to("index.php?r=lms/mycourses/show");
            }
            switch ($op) {
                case 'show':
                case 'edit':
                    $this->show_meetings($url);
                    break;
                case 'savemeeting':
                    $this->save_meeting($url);
                    break;
                case 'delete':
                    $this->delete_meeting($url);
                    break;
                default:
                    $this->show_meetings($url);
            }
        }

    }
}
