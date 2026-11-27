<?php
declare(strict_types=1);
/*
 * Failmailslogger
 *
 * Copyright (c) 2024 (Zercom Systems)
 * https://zercomsystems.com/
 * License https://www.gnu.org/licenses/old-licenses/gpl-2.0.txt
 */

namespace Plugin\Contentapproval;

use Tangerine365\lib\Get;

class Contentapproval{
    protected \ContentapprovalAlms $model;

    public function __construct() {
        $this->model = new \ContentapprovalAlms();
        $this->loadAssets();
    }

    public function name()
    {
        return Plugin::getName();
    }

    private function loadAssets(): void {
        addJs('plugins/Contentapproval/Features/appLms/admin/views/contentapproval/', 'contentapproval.js?v=' . time());
        addCss2('plugins/Contentapproval/Features/appLms/admin/views/contentapproval/', 'contentapproval.css?v=' . time());
    }

    private function showTask(&$url){
        checkPerm('view');

        $session = \Tangerine365\lib\Session\SessionManager::getInstance()->getSession();
        $idCourse = $session->get('idCourse');

        $msg = \Tangerine365\lib\Get::req('res', DOTY_ALPHANUM, '');
        $this->handleMessages($msg);

        $lang = \Tangerine365Language::createInstance('contentapproval', 'lms');

        $currentUser = \Tangerine365\lib\Tangerine365User::getCurrentUser();
        $curUserIdst = $currentUser->getIdSt();

        $newLos = $this->model->getNewLO($idCourse, $curUserIdst);
        $adminsUsers = $this->model->getAdmins('B',true);
        $approvalHistory = $this->model->getTeacherApprovalHistory($idCourse, $curUserIdst);

        $GLOBALS['page']->setWorkingZone('content');
        $GLOBALS['page']->add(getContentHeader($lang->def('_CONTENT_APPROVAL'), [['label' => 'E-learning'], ['label' => $lang->def('_CONTENT_APPROVAL')]]) . '<div class="std_block">');

        $fullTabContent = $this->renderTabs() . $this->renderNewLOTab($newLos) . $this->renderHistoryTab($approvalHistory) . '</div>';
        $GLOBALS['page']->add($fullTabContent);
        $GLOBALS['page']->add($this->renderApprovalModal($adminsUsers));
        $GLOBALS['page']->add('<div class="nofloat"></div></div>');
    }

    private function handleMessages(string $msg): void {
        switch ($msg) {
            case 'ok':
                \UIFeedback::info(\Lang::t('_OPERATION_SUCCESS', 'standard'));
                break;
            case 'err':
                \UIFeedback::error(\Lang::t('_OPERATION_FAILURE', 'standard'));
                break;
        }
    }

    private function renderTabs(){
        return '<ul class="nav nav-tabs">
                    <li class="active">
                        <a data-bs-toggle="tab" href="#tab_active" class="nav-link">
                            New Learning Objects
                        </a>
                    </li>
                    <li class="">
                        <a data-bs-toggle="tab" href="#tab_history" class="nav-link">
                            Approval History
                        </a>
                    </li>
                </ul>

                <div class="tab-content forma-tab-content">';
    }

    private function renderNewLOTab(array $newLOs): string {
        $newLOTab = '<div class="tab-pane active" id="tab_active">
        <table class="table table-hover table-striped newboj-table" id="newboj-table" width="100%">
        <thead>
            <tr>
                <th scope="col">#</th>
                <th scope="col">Title</th>
                <th scope="col">Object Type</th>
                <th scope="col">Description</th>
                <th scope="col">Created By</th>
                <th scope="col">Created At</th>
                <th scope="col">Action</th>
            </tr>
        </thead>
        <tbody>';

        if(!empty($newLOs)){
            $i = 1;
            foreach($newLOs as $idOrg => $loObject){
                $newLOTab .= '<tr>
                    <td>'.$i.'</td>
                    <td>'.$loObject['title'].'</td>
                    <td>'.$loObject['objectType'].'</td>
                    <td>'.$loObject['description'].'</td>
                    <td>'.$loObject['author_name'].'</td>
                    <td>'.$loObject['created_at'].'</td>
                    <td>
                        <button type="button" class="forma-button" data-bs-toggle="modal" data-bs-target="#approvalModal" data-idcourse="'.$loObject['idCourse'].'" data-idorg="'.$loObject['idOrg'].'" data-resend="0" title="Send for Approval"><i data-lucide="send"></i></button>
                    </td>
                </tr>';
                $i++;
            }
        }

        return $newLOTab .= '</tbody></table></div>';
    }

    private function renderHistoryTab(array $approvalHistory): string {
        $historyTab = '<div class="tab-pane" id="tab_history">
        <table class="table table-hover table-striped history-table" id="history-table" width="100%">
        <thead>
            <tr>
                <th scope="col">#</th>
                <th scope="col">Title</th>
                <th scope="col">Object Type</th>
                <th scope="col">Selected Admins</th>
                <th scope="col">Reviewed By</th>
                <th scope="col">Comment</th>
                <th scope="col">Status</th>
                <th scope="col">Action</th>
            </tr>
        </thead>
        <tbody>';
        if(!empty($approvalHistory)){
            foreach($approvalHistory as $indx => $historyData){
                $loObject = $historyData['objectDet'];
                $selectedAdmins = $historyData['selected_admins'] ?? null;
                // Ensure $selectedAdmins is an array before using array_map
                $adminFullnames = is_array($selectedAdmins)
                    ? array_map(function($admin) {
                        return $admin['fullname'];
                    }, $selectedAdmins)
                    : [];

                $adminDisplayNames = implode('<br>', $adminFullnames);

                $historyTab .= '<tr>
                    <td>'. $indx + 1 . '</td>
                    <td>'. $loObject['title'] . '</td>
                    <td>'. $loObject['objectType'] . '</td>
                    <td>'. $adminDisplayNames . '</td>
                    <td>'. $historyData['reviewed_by_name'] . '</td>
                    <td>'. (!empty($historyData['comment']) ? $historyData['comment'] : '') .'</td>
                    <td>'. $this->model->getStatusBadge($historyData['approval_status']) . '</span></td>
                    <td>' .
                        ($historyData['approval_status']== 'rejected' ? '<button type="button" class="forma-button" data-bs-toggle="modal" data-bs-target="#approvalModal" data-idcourse="'.$historyData['idCourse'].'" data-idorg="'.$historyData['idOrg'].'" data-resend="1" title="Resend for Approval"><i data-lucide="send"></i></button>' : '')
                    . '</td>
                </tr>';
            }
        }

        return $historyTab . '</tbody></table></div>';
    }

    private function renderApprovalModal(array $adminsUsers): string {
        $adminOptions = array_reduce($adminsUsers, function ($carry, $admin) {
            return $carry . '<option value="' . htmlspecialchars($admin['idst']) . '">' . htmlspecialchars($admin['fullname']) . '</option>';
            }, '');

        $approvalModal = '<div class="modal fade" id="approvalModal" tabindex="-1" role="dialog" aria-labelledby="approvalModalTitle" aria-hidden="false" style="background: hsla(0, 0%, 90%, 0.584);">
    <div class="modal-dialog modal-dialog-centered modal-md p-5" role="document">
        <div class="modal-content">
            <div class="modal-header primary-bg secondary-text">
            <h3 class="modal-title text-center secondary-text" id="approvalModalTitle">Send For Approval</h3>
            </div>' . \Form::openForm('approvalForm', 'index.php?modname=contentapproval&op=sendapproval')
                . \Form::openElementSpace() .
                '<div class="modal-body">
                    <input type="hidden" name="idCourse" id="contentapproval_idCourse" value=""/>
                    <input type="hidden" name="idOrg" id="contentapproval_idOrg" value=""/>
                    <input type="hidden" name="resend" id="contentapproval_resend" value="0"/>
                    <h3 class="mt-0">Select Admin for Approval</h3>
                    <div class="form-group">
                        <label for="adminSelect">Admin(s):</label>
                       <select id="adminSelect" name="adminSelect[]" class="form-control" data-placeholder="Select Admins" style="width:100%;" multiple="multiple">
                        <option value =""></option>' . $adminOptions . '</select>
                    </div>
                    <div id="ierror" class="alert alert-warning hidden" role="alert">Please enter a valid interval (Days, Hours, or Minutes)</div>

                </div>
                <div class="modal-footer">
                    <button type="submit" id="sendApproval" class="forma-button">Send</button>
                    <button type="button" class="forma-button forma-button-v1" data-dismiss="modal">Close</button>
                    <div id="loading_div" class="dialog_loading_msg hidden"><span style="float:left;">Processing please wait ...</span></div>
                </div>' . \Form::closeElementSpace() . \Form::CloseForm() .
        '</div>
    </div>
</div>';

        return $approvalModal;
    }

    public function sendApproval(){
        checkPerm('mod');

        $idCourse = $_POST['idCourse'];
        $idOrg = $_POST['idOrg'];
        $resend = $_POST['resend'];
        $selectedAdmins = $_POST['adminSelect'];
        $superAdmins = $this->model->getAdmins('S');

        //Ensure super admins are included in the selected admins
        foreach ($superAdmins as $superAdmin) {
            if (!in_array($superAdmin['idst'], $selectedAdmins)) {
                $selectedAdmins[] = $superAdmin['idst'];
            }
        }

        $redirection = "index.php?modname=contentapproval&op=show";

        $res = $this->model->sendApproval($idCourse,$idOrg,$selectedAdmins, $resend);

        $redirection .= $res ? '&res=ok' : '&res=err';

         \Util::jump_to($redirection);
    }

    public function dispatchOperation($op)
    {
        require_once _base_ . '/lib/lib.urlmanager.php';
        $urlmanager = \UrlManager::getInstance();
        $url = &$urlmanager;
        $url->setStdQuery('modname=jitsimeet&op=show');
        $session = \Tangerine365\lib\Session\SessionManager::getInstance()->getSession();
        $idCourse = $session->get('idCourse');

        if (isset($_POST['undo'])) {
            $op = 'show';
        }
        if(empty($idCourse)){
            \Util::jump_to("index.php?r=lms/mycourses/show");
        }
        switch ($op) {
            case 'show':
            case 'edit':
                $this->showTask($url);
                break;
            case 'sendapproval':
                $this->sendApproval();
                break;
            default:
                $this->showTask($url);
        }
    }

}
