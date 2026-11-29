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

class LoLmsController extends LmsController
{
    public $name = 'lo';

    /** @var Services_JSON */
    protected $json;

    /**
     * @var LoLms
     */
    protected $model;

    protected $user_status;

    protected $idCourse;

    public function init()
    {
        checkPerm('view', false, 'organization');

        $this->model = new LoLms();
        $this->idCourse = $this->session->get('idCourse');

        $this->model->setTdb($this->idCourse);

        $this->json = new Services_JSON();
    }

    private function getFolders($idCourse, $idFolder = false)
    {
        $loData = array_values($this->model->getFolders($idCourse, $idFolder));
        $results = $this->formatLoData($loData);

        if (!empty($loData)) {
            $eventData = Events::trigger(sprintf('lms.course_lo_%s.folder_listing', $loData[0]['typeId']), ['teacher' => false, 'idCourse' => $idCourse, 'idFolder' => $idFolder, 'learningObjects' => $results]);
            $results = $eventData['learningObjects'];
        }

        return $results;
    }

    private function getCurrentState($idFolder = false)
    {
        return $this->model->getCurrentState($idFolder);
    }

    public function show()
    {

        if (\Tangerine365\lib\Tangerine365::errorsExists()) {
            UIFeedback::error(\Tangerine365\lib\Tangerine365::getFormattedErrors(true));
        }

        $this->render('show', [
            'data' => [
                'edit' => false,
                'title' => Lang::t('_ORGROOTNAME', 'storage'),
                'data' => $this->getFolders($this->idCourse, false),
                'type' => 'organization',
            ],
            'og_lo' => use1GovBranding() ? $this->oneGovLoMap() : null,
        ]);
    }

    /**
     * 1Gov course documents: per item its title, the items it requires (prerequisites "id" or "id=status")
     * and whether it is attendance-only, so js/1gov-theme.js can say why a locked item is locked and
     * which items unlock others. One read of the course's organization rows; no per-user data.
     */
    private function oneGovLoMap(): array
    {
        $map = [];
        $re = sql_query('SELECT idOrg, title, prerequisites, publish_for FROM %lms_organization WHERE idCourse = ' . (int) $this->idCourse);
        while ($re && ($row = sql_fetch_assoc($re))) {
            $required = [];
            foreach (explode(',', ltrim((string) $row['prerequisites'], ',')) as $token) {
                $id = (int) explode('=', $token)[0];
                if ($id > 0 && $id !== (int) $row['idOrg']) {
                    $required[] = $id;
                }
            }
            $map[(int) $row['idOrg']] = [
                't' => html_entity_decode(strip_tags((string) $row['title']), ENT_QUOTES),
                'req' => $required,
                'att' => (string) $row['publish_for'] === '-1', // PF_ATTENDANCE (orglib.php)
            ];
        }

        return $map;
    }

    private function formatLoData($loData)
    {
        $results = [];
        $pg = new \PluginManager('Contentapproval');

        foreach ($loData as $lo) {
            $id = $lo['id'];
            if(!$lo['isApproved'] && $pg::is_plugin_active("Contentapproval")){
                continue;
            }
            $lo['image_type'] = LomanagerLmsController::getLearningObjectIcon($lo);
            $lo['actions'] = [];
            $lo['visible_actions'] = [];
            if (!$lo['is_folder']) {
                $lo['actions'][] = [
                    'name' => 'play',
                    'active' => true,
                    'type' => 'link',
                    'content' => "index.php?modname=organization&op=custom_playitem&id_item=$id",
                    'showIcon' => false,
                    'icon' => 'icon-play',
                    'label' => 'Play',
                ];
                $lo['visible_actions'][] = [
                    'name' => 'play',
                    'active' => true,
                    'type' => 'link',
                    'content' => "index.php?modname=organization&op=custom_playitem&id_item=$id",
                    'showIcon' => false,
                    'icon' => 'icon-play',
                    'label' => 'Play',
                ];
                if (array_key_exists('track_detail', $lo) && $lo['track_detail']) {
                    $lo['visible_actions'][] = [
                        'name' => 'tracking',
                        'active' => true,
                        'type' => 'link',
                        'content' => 'index.php?modname=organization&amp;op=track_details&amp;type=' . $lo['track_detail']['type'] . '&amp;id_user=' . $lo['track_detail']['is_user'] . '&amp;id_org=' . $lo['track_detail']['id_org'] . '"',
                        'showIcon' => false,
                        'icon' => 'icon-chart',
                        'label' => 'Tracking',
                    ];
                }
            }
            $results[] = $lo;
        }

        return $results;
    }

    public function get()
    {
        $id = Tangerine365\lib\Get::req('id', DOTY_INT, 0);
        $responseData = [];
        $responseData['data'] = $this->getFolders($this->idCourse, $id);
        $responseData['currentState'] = serialize([$this->getCurrentState(0)]);
        echo $this->json->encode($responseData);
        exit;
    }

    public function getFolderTree()
    {
        $responseData = [];
        $responseData['data'] = $this->model->getFolderTree();
        echo $this->json->encode($responseData);
        exit;
    }
}
