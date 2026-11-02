<div class="content-header">
</div>
<div style="margin:1em;">
    <?php
    $lmstab = $this->widget('lms_tab', [
        'active' => 'videoconference',
        'close' => false,
    ]);

    echo $formGUI;
    ?>
    <div class="box">
        <div class="box-body">
            <ul class="nav nav-tabs forma-nav-tabs">
                <li class="active">
                    <a data-toggle="tab" href="#tab_active" class="nav-link">
                        Active
                    </a>
                </li>
                <li class="">
                    <a data-toggle="tab" href="#tab_history" class="nav-link">
                        History
                    </a>
                </li>
            </ul>

            <div class="tab-content forma-tab-content">
                <div class="tab-pane active" id="tab_active">
                    <table class="table table-hover table-striped jitsimeet-table" id="jitsimeet-table" width="100%">
                        <thead>
                        <tr>
                            <th scope="col">Title</th>
                            <th scope="col">Meeting ID</th>
                            <th scope="col">Description</th>
                            <th scope="col">Meeting Date</th>
                            <th scope="col">Meeting Time</th>
                            <th scope="col">Created By</th>
                            <th scope="col">Status</th>
                            <th scope="col">Action</th>
                        </tr>
                        </thead>
                        <tbody>
                        <?php
                        if (!empty($activeMeetingData)) {
                            foreach ($activeMeetingData as $meetingInfo) {
                                if ($meetingInfo['status'] == 'expired') {
                                    continue;
                                }
                                $disableDelete = 'disabled';
                                $deleteUrl = '#';
                                $disableEdit = 'disabled'; //'disabled';
                                $editUrl = 'index.php?r=lms/jitsimeet/show&idMeeting=' . $meetingInfo['meeting_id'];
                                $assignUserUrl = 'index.php?r=adm/userselector/show&id=' . $meetingInfo['meeting_id'] . '&instance=jitsimeet&load=1';
                                $currentUser = \Tangerine365\lib\Tangerine365User::getCurrentUser();
                                $meetingAdm = false;
                                if (($currentUser->getUserLevelId() == ADMIN_GROUP_GODADMIN || $currentUser->getIdst() == $meetingInfo['created_by'])) {
                                    $meetingAdm = true;
                                }
                                if (($currentUser->getUserLevelId() == ADMIN_GROUP_GODADMIN || $currentUser->getIdst() == $meetingInfo['created_by']) && $meetingInfo['status'] != 'ongoing') {
                                    $disableDelete = '';
                                    $disableEdit = '';
                                    $deleteUrl = 'index.php?r=lms/jitsimeet/delete&idMeeting=' . $meetingInfo['meeting_id'];
                                }
                                echo '<tr>
                                    <td><a href="ajax.adm_server.php?r=lms/jitsimeet/getinfo&meetingid=' . $meetingInfo['meeting_id'] . '" class="btn-view" title="view meeting">' . $meetingInfo['title'] . '</a></td>
                                    <td>' . $meetingInfo['meeting_id'] . '</td>
                                    <td>' . $meetingInfo['description'] . '</td>
                                    <td>' . (!empty($meetingInfo['meeting_date']) ? \Format::date($meetingInfo['meeting_date'], 'date') : '') . '</td>
                                    <td>' . date('g:i A', strtotime($meetingInfo["start_time"])) . (!empty($meetingInfo['end_time']) ? ' - ' . date('g:i A', strtotime($meetingInfo["end_time"])) : '') . '<br>(' . $meetingInfo["timezone"] . ')</td>
                                    <td>' . ucfirst($meetingInfo['created_by_user']) . '</td>
                                    <td>' . $meetingInfo['status_label'] . '</td>
                                    <td>
                                        <div class="btn-group">
                                            <button type="button" class="forma-button dropdown-toggle" data-toggle="dropdown">
                                            Actions&nbsp;
                                            </button>
                                            <ul class="dropdown-menu">';
                                if ($meetingAdm) {
                                    echo '<li><a href="' . $editUrl . '"  ' . $disableEdit . ' title="Edit">Edit Meeting</a></li>
                                                    <li><a href="' . $assignUserUrl . '"  ' . $disableEdit . ' title="Assign Users">Assign Users</a></li>';
                                }
                                echo '<li><a href="ajax.adm_server.php?r=lms/jitsimeet/getinfo&meetingid=' . $meetingInfo['meeting_id'] . '" class="btn-view" title="view meeting">View Meeting</a></li>';
                                if ($meetingAdm) {
                                    echo '<li><a class="btn-delete-confirm" title="Delete Meeting" href="' . $deleteUrl . '" ' . (empty($disableDelete) ? ' onclick="return confirm(\'Are you sure you want to delete this meeting?\')"' : '') . $disableDelete . '>Delete Meeting</a></li>';
                                }
                                echo '</ul>
                                        </div>
                                    </td>
                                </tr>';
                            }
                        }
                        ?>
                        </tbody>
                    </table>
                </div>
                <div class="tab-pane" id="tab_history">
                    <table class="table table-hover table-striped jitsimeet-history-table" id="jitsimeet-history-table"
                           width="100%">
                        <thead>
                        <tr>
                            <th scope="col">Title</th>
                            <th scope="col">Meeting ID</th>
                            <th scope="col">Description</th>
                            <th scope="col">Meeting Date</th>
                            <th scope="col">Meeting Time</th>
                            <th scope="col">Created By</th>
                            <th scope="col">Status</th>
                            <th scope="col">Action</th>
                        </tr>
                        </thead>
                        <tbody>
                        <?php
                        if (!empty($meetingData)) {
                            foreach ($meetingData as $meetingInfo) {
                                $disableDelete = 'disabled';
                                $deleteUrl = '#';
                                $disableEdit = ''; //'disabled';
                                $editUrl = '#';
                                $currentUser = \Tangerine365\lib\Tangerine365User::getCurrentUser();
                                $meetingAdm = false;
                                if (($currentUser->getUserLevelId() == ADMIN_GROUP_GODADMIN || $currentUser->getIdst() == $meetingInfo['created_by'])) {
                                    $meetingAdm = true;
                                }
                                if (($currentUser->getUserLevelId() == ADMIN_GROUP_GODADMIN || $currentUser->getIdst() == $meetingInfo['created_by']) && $meetingInfo['status'] != 'ongoing') {
                                    $disableDelete = '';
                                    $disableEdit = '';
                                    $editUrl = 'index.php?r=lms/jitsimeet/show&idMeeting=' . $meetingInfo['meeting_id'];
                                    $deleteUrl = 'index.php?r=lms/jitsimeet/delete&idMeeting=' . $meetingInfo['meeting_id'];
                                }
                                echo '<tr>
                                            <td>' . $meetingInfo['title'] . '</td>
                                            <td>' . $meetingInfo['meeting_id'] . '</td>
                                            <td>' . $meetingInfo['description'] . '</td>
                                            <td>' . (!empty($meetingInfo['meeting_date']) ? \Format::date($meetingInfo['meeting_date'], 'date') : '') . '</td>
                                            <td>' . date('g:i A', strtotime($meetingInfo["start_time"])) . (!empty($meetingInfo['end_time']) ? ' - ' . date('g:i A', strtotime($meetingInfo["end_time"])) : '') . '<br>(' . $meetingInfo["timezone"] . ')</td>
                                            <td>' . ucfirst($meetingInfo['created_by_user']) . '</td>
                                            <td>' . $meetingInfo['status_label'] . '</td>
                                            <td>
                                                <div class="btn-group">
                                                    <button type="button" class="forma-button dropdown-toggle" data-toggle="dropdown">
                                                    Actions&nbsp;
                                                    </button>
                                                    <ul class="dropdown-menu">';
                                if ($meetingAdm) {
                                    echo '<li><a href="' . $editUrl . '"  ' . $disableEdit . ' title="Edit">Edit Meeting</a></li>';
                                }
                                echo '<li><a href="ajax.adm_server.php?r=lms/jitsimeet/getinfo&meetingid=' . $meetingInfo['meeting_id'] . '" class="btn-view" title="view meeting">View Meeting</a></li>';
                                if ($meetingAdm) {
                                    echo '
                                                        <li><a href="ajax.adm_server.php?r=lms/jitsimeet/getparticipants&meetingid=' . $meetingInfo['meeting_id'] . '" class="btn-participant" title="view participants">View Participants</a></li>
                                                        <li><a class="btn-delete-confirm" title="Delete" href="' . $deleteUrl . '" ' . (empty($disableDelete) ? ' onclick="return confirm(\'Are you sure you want to delete this meeting?\')" ' : '') . $disableDelete . '>Delete Meeting</a></li>';
                                }
                                echo '
                                                    </ul>
                                                </div>
                                            </td>
                                            </tr>';
                            }
                        }
                        ?>
                        </tbody>
                    </table>
                </div>
            </div>
            <?php echo $modals; ?>
        </div>
    </div>
<?php
$lmstab->endWidget();
?>