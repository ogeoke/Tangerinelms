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

        /**
         * Course "Video Conference" page: the meetings linked to this course (learning_tangerinelive_meeting.course_id),
         * filtered by the model's own access check (canAccessMeeting), with the same Join / Manage rules as the
         * global meetings page (r=lms/tangerinelive/show). Meetings are scheduled there, not here.
         * 1Gov only; other instances keep the previous (empty) page.
         */
        private function show_meetings(&$url)
        {
            if (!function_exists('use1GovBranding') || !use1GovBranding()) {
                return;
            }
            $idCourse = (int) SessionManager::getInstance()->getSession()->get('idCourse');
            $e = static fn ($v): string => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8', false);
            $list = $this->model->getMeetingsList(['course_id' => $idCourse, 'per_page' => 100]);
            $items = $list['items'] ?? [];
            $me = (int) \Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdST();
            $superAdmin = isSuperAdmin();
            $staff = checkPerm('mod', true);
            $labels = ['scheduled' => 'Upcoming', 'live' => 'Live', 'ended' => 'Ended', 'cancelled' => 'Cancelled'];
            $tones = ['scheduled' => 'info', 'live' => 'success', 'ended' => 'muted', 'cancelled' => 'danger'];
            $counts = array_fill_keys(array_keys($labels), 0);

            $rows = '';
            foreach ($items as $m) {
                $key = strtolower(trim((string) $m['status']));
                $counts[$key] = ($counts[$key] ?? 0) + 1;
                $acts = '';
                if ($key === 'live' && !empty($m['join_url'])) {
                    $acts .= '<a class="btn btn-primary btn-sm" href="' . $e($m['join_url']) . '" target="_blank" rel="noopener noreferrer"><i data-lucide="video" aria-hidden="true"></i> Join</a>';
                }
                if ($superAdmin || ($me > 0 && $me === (int) $m['creator_id'])) {
                    $acts .= '<a class="btn btn-default btn-sm" href="index.php?r=lms/tangerinelive/manage&amp;id=' . (int) $m['id'] . '"><i data-lucide="settings" aria-hidden="true"></i> Manage</a>';
                }
                $descr = trim(strip_tags((string) $m['description']));
                $rows .= '<li class="og-repo__file og-live__row">'
                    . '<span class="og-repo__file-icon"><i data-lucide="video" aria-hidden="true"></i></span>'
                    . '<div class="og-repo__file-main"><p class="og-repo__file-name">' . $e($m['title']) . ' <span class="og-badge og-badge--' . ($tones[$key] ?? 'info') . '">' . $e($labels[$key] ?? ucfirst($key)) . '</span></p>'
                    . ($descr !== '' ? '<p class="og-repo__file-descr">' . $e(mb_strimwidth($descr, 0, 200, '…')) . '</p>' : '')
                    . '<p class="og-repo__file-meta">' . $e($m['start']) . ($m['duration'] !== '' ? ' · ' . $e($m['duration']) : '')
                    . ' · ' . $e($m['provider']) . ' · ' . $e($m['access']) . ' · ' . (int) $m['attendees'] . ' ' . ((int) $m['attendees'] === 1 ? 'attendee' : 'attendees') . '</p></div>'
                    . ($acts !== '' ? '<div class="og-repo__file-acts og-forum__actions">' . $acts . '</div>' : '')
                    . '</li>';
            }
            $sub = [];
            foreach ($counts as $k => $c) {
                if ($c > 0) {
                    $sub[] = $c . ' ' . strtolower($labels[$k]);
                }
            }
            $actions = [['label' => 'All video conferences', 'class' => 'btn btn-default', 'url' => 'index.php?r=lms/tangerinelive/show', 'icon' => '<i data-lucide="calendar" aria-hidden="true"></i>']];
            if ($staff) {
                $actions[] = ['label' => 'Schedule a meeting', 'url' => 'index.php?r=lms/tangerinelive/create', 'icon' => '<i data-lucide="plus" aria-hidden="true"></i>'];
            }
            cout(getContentHeader('Video conference', [], 'Live sessions for this course. Join a session when it is live.', $actions)
                . '<div class="std_block og-repo og-live">'
                . ($items
                    ? '<section class="og-panel og-forum__list"><header class="og-panel__head"><div><h2 class="og-panel__title">Course meetings</h2>'
                        . '<p class="og-panel__sub">' . $e(count($items) . ' ' . (count($items) === 1 ? 'meeting' : 'meetings') . ($sub ? ' · ' . implode(' · ', $sub) : '')) . '</p></div></header>'
                        . '<ul class="og-repo__files">' . $rows . '</ul></section>'
                    : '<div class="og-empty"><span class="og-empty__icon"><i data-lucide="video-off" aria-hidden="true"></i></span>'
                        . '<p class="og-empty__title">No meetings for this course yet</p>'
                        . '<p class="og-empty__text">' . ($staff
                            ? 'Schedule a meeting and choose this course: it will be listed here for the people taking the course.'
                            : 'When the course staff schedule a live session for this course, it will appear here.') . '</p>'
                        . ($staff ? '<a class="btn btn-primary" href="index.php?r=lms/tangerinelive/create"><i data-lucide="plus" aria-hidden="true"></i> Schedule a meeting</a>' : '')
                        . '</div>')
                . '</div>', 'content');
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
