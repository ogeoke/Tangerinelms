<style>
    .switch {
        position: relative;
        display: inline-block;
        width: 60px;
        height: 30px;
    }

    .switch input {
        opacity: 0;
        width: 0;
        height: 0;
    }

    .slider {
        position: absolute;
        cursor: pointer;
        top: 0;
        left: 0;
        right: 0;
        bottom: 0;
        background-color: #ccc;
        transition: .4s;
        border-radius: 30px;
        font-size: 12px;
        /* Ensure the slider has rounded corners */
    }

    .slider:before {
        position: absolute;
        content: attr(data-text);
        height: 24px;
        width: 24px;
        left: 4px;
        bottom: 4px;
        background-color: white;
        transition: .4s;
        border-radius: 50%;
        display: flex;
        align-items: center;
        justify-content: center;
        color: var(--text-color, #ccc);
        /* Set text color using CSS variable */
        font-size: 12px;
    }

    /* Set text and color when slider is ON */
    input:checked + .slider:before {
        transform: translateX(26px);
    }

    input:checked + .slider {
        background-color: var(--color-navbtn-bg-inter);
        --text-color: var(--color-navbtn-bg-inter);
        /* Set text color to match background color */
    }

    /* Set text and color when slider is OFF */
    input:not(:checked) + .slider:before {
        content: attr(data-text-off);
        /* Display text for OFF state */
        transform: translateX(0);
    }

    .toggle-label {
        position: absolute;
        top: 50%;
        left: 50%;
        transform: translate(-50%, -50%);
        color: inherit;
        /* Ensure the color matches the state */
        font-size: 12px;
    }

    .checkbox-container {
        display: inline-block;
        vertical-align: middle;
    }

    .inline-input {
        display: inline-block;
        width: 80px;
        margin-left: 10px;
        margin-right: 5px;
        vertical-align: middle;
        text-align: center;
    }

    .inline-span {
        display: inline-block;
        vertical-align: middle;
    }

    .custom-checkbox {
        /* width: 24px;
        height: 24px; */
        vertical-align: middle;
        margin: 0 !important;
        margin-right: 5px !important;
    }

</style>

<?php
    echo getContentHeader('Gamification Configuration',
    [
      ['label' => 'Gamification Configuration'],
    ]);
?>
<div class="row">

    <div class="col-12">
        <div class="box">
            <!-- /.box-header -->
            <div class="box-body">
                <!-- Nav tabs -->
                <ul class="nav nav-pills">
                    <li class="<?php echo $active_tab == 'points' ? 'active' : '' ?>">
                        <a data-toggle="tab" href="#tab_g_points" class="nav-link">
                            Points
                        </a>
                    </li>
                    <li class="<?php echo $active_tab == 'badges' ? 'active' : '' ?>">
                        <a data-toggle="tab" href="#tab_g_badges" class="nav-link">
                            Badges
                        </a>
                    </li>
                    <li class="<?php echo $active_tab == 'levels' ? 'active' : '' ?>">
                        <a data-toggle="tab" href="#tab_g_levels" class="nav-link">
                            Levels
                        </a>
                    </li>
                    <li class="<?php echo $active_tab == 'leaderboard' ? 'active' : '' ?>">
                        <a data-toggle="tab" href="#tab_g_leaderboard" class="nav-link">
                            Leaders Board
                        </a>
                    </li>
                    <!-- <li class="<?php echo $active_tab == 'notification' ? 'active' : '' ?>">
                <a data-toggle="tab" href="#tab_g_notification" class="nav-link">
                    Notifications
                </a>
            </li> -->
                    <li class="<?php echo $active_tab == 'polls' ? 'active' : '' ?>">
                        <a data-toggle="tab" href="#tab_g_polls" class="nav-link">
                            Polls
                        </a>
                    </li>
                    <li class="<?php echo $active_tab == 'quiz' ? 'active' : '' ?>">
                        <a data-toggle="tab" href="#tab_g_quiz" class="nav-link">
                            Quizes
                        </a>
                    </li>
                    <li class="<?php echo $active_tab == 'customize' ? 'active' : '' ?>">
                        <a data-toggle="tab" href="#tab_g_customize" class="nav-link">
                            Customize Badges
                        </a>
                    </li>
                </ul>
                <!-- Tab panes -->
                <div class="tab-content">
                    <div class="tab-pane <?php echo $active_tab == 'points' ? 'active' : '' ?>" id="tab_g_points" role="tabpanel">
                        <?php echo Form::openForm('gamification_points', 'index.php?r=alms/tiga/saveconfig&type=points') ?>
                        <div class="form-group d-flex align-items-center mb-0">
                            <h2 style="margin-right:10px;">POINTS </h2>
                            <label class="switch">
                                <input type="checkbox" value="true" name="enable_points"
                                    <?php echo($globalSettings['enable_points'] === true ? 'checked' : ''); ?>>
                                <span class="slider round" data-text-on="ON" data-text-off="OFF"></span>
                            </label>
                        </div>
                        <h4 class="mb-3">Award users with points for different learning activities and encourage healthy competition.</h4>

                        <div class="form-group">
                            <div class="checkbox-container">
                                <label>
                                    <input type="checkbox" value="true" class="custom-checkbox" name="enable_login_points"
                                        <?php echo($pointSettings['enable_login_points'] === true ? 'checked' : ''); ?>> Give
                                </label>
                            </div>
                            <input type="number" min="0" step="1" required class="form-control inline-input number" name="login_points"
                                value="<?php echo isset($pointSettings['login_points']) && $pointSettings['login_points'] !== '' ? $pointSettings['login_points'] : 0; ?>">
                            <span class="inline-span">points for each login</span>
                        </div>
                        <div class="form-group">
                            <div class="checkbox-container">
                                <label>
                                    <input type="checkbox" value="true" class="custom-checkbox" name="enable_course_points"
                                        <?php echo($pointSettings['enable_course_points'] === true ? 'checked' : ''); ?>> Give
                                </label>
                            </div>
                            <input type="number" min="0" step="1" required class="form-control inline-input number" name="course_points"
                                value="<?php echo isset($pointSettings['course_points']) && $pointSettings['course_points'] !== '' ? $pointSettings['course_points'] : 0; ?>">
                            <span class="inline-span">points for each course completion</span>
                        </div>
                        <div class="form-group">
                            <div class="checkbox-container">
                                <label>
                                    <input type="checkbox" value="true" class="custom-checkbox" name="enable_certificate_points"
                                        <?php echo($pointSettings['enable_certificate_points'] === true ? 'checked' : ''); ?>>
                                    Give
                                </label>
                            </div>
                            <input type="number" min="0" step="1" required class="form-control inline-input number" name="certificate_points"
                                value="<?php echo isset($pointSettings['certificate_points']) && $pointSettings['certificate_points'] !== '' ? $pointSettings['certificate_points'] : 0; ?>">
                            <span class="inline-span">points for each certification</span>
                        </div>
                        <div class="form-group">
                            <div class="checkbox-container">
                                <label>
                                    <input type="checkbox" value="true" class="custom-checkbox" name="enable_test_points"
                                        <?php echo($pointSettings['enable_test_points'] === true ? 'checked' : ''); ?>> Give
                                </label>
                            </div>
                            <input type="number" min="0" step="1" required class="form-control inline-input number" name="test_points"
                                value="<?php echo isset($pointSettings['test_points']) && $pointSettings['test_points'] !== '' ? $pointSettings['test_points'] : 0; ?>">
                            <span class="inline-span">points for each successful test completion</span>
                        </div>
                        <div class="form-group">
                            <div class="checkbox-container">
                                <label>
                                    <input type="checkbox" value="true" class="custom-checkbox" name="enable_discussion_points"
                                        <?php echo($pointSettings['enable_discussion_points'] === true ? 'checked' : ''); ?>>
                                    Give
                                </label>
                            </div>
                            <input type="number" min="0" step="1" required class="form-control inline-input number" name="discussion_points"
                                value="<?php echo isset($pointSettings['discussion_points']) && $pointSettings['discussion_points'] !== '' ? $pointSettings['discussion_points'] : 0; ?>">
                            <span class="inline-span">points for discussion topic or comment</span>
                        </div>
                        <div class="form-group">
                            <div class="checkbox-container">
                                <label>
                                    <input type="checkbox" value="true" class="custom-checkbox" name="enable_competence_points"
                                        <?php echo($pointSettings['enable_competence_points'] === true ? 'checked' : ''); ?>>
                                    Give
                                </label>
                            </div>
                            <input type="number" min="0" step="1" required class="form-control inline-input number" name="competence_points"
                                value="<?php echo isset($pointSettings['competence_points']) && $pointSettings['competence_points'] !== '' ? $pointSettings['competence_points'] : 0; ?>">
                            <span class="inline-span"><?php echo is1Gov() ? 'points for every skill gained' : 'points for every competence attained'; ?></span>
                        </div>
                        <div class="form-group" style="margin-top:50px;">
                            <?php
                            echo Form::getButton('save', 'save', Lang::t('_SAVE', 'transaction'), false, 'style="margin-right:10px;"') . Form::getButton('undo', 'undo', Lang::t('_UNDO', 'transaction'), 'forma-button forma-button-v1');
                            ?>
                        </div>
                        <?php echo Form::closeForm(); ?>
                    </div>
                    <div class="tab-pane <?php echo $active_tab == 'badges' ? 'active' : '' ?>" id="tab_g_badges">
                        <?php echo Form::openForm('gamification_badges', 'index.php?r=alms/tiga/saveconfig&type=badges') ?>
                        <div class="form-group d-flex align-items-center mb-0">
                            <h2 style="margin-right:10px;">BADGES </h2>
                            <label class="switch">
                                <input type="checkbox" value="true" name="enable_badges"
                                    <?php echo($globalSettings['enable_badges'] === true ? 'checked' : ''); ?>>
                                <span class="slider round" data-text-on="ON" data-text-off="OFF"></span>
                            </label>
                        </div>
                        <h4 class="mb-3">Award users with badges to highlight the milestones in their learning journey.</h4>

                        <div class="form-group">
                            <div class="checkbox-container">
                                <label>
                                    <input type="checkbox" value="true" class="custom-checkbox" name="login_badge"
                                        <?php echo($badgeSettings['login_badge'] === true ? 'checked' : ''); ?>>Activity badges
                                    (4, 8, 16, 32, 64, 128, 256, 512 logins)
                                </label>
                            </div>
                        </div>
                        <div class="form-group">
                            <div class="checkbox-container">
                                <label>
                                    <input type="checkbox" value="true" class="custom-checkbox" name="course_badge"
                                        <?php echo($badgeSettings['course_badge'] === true ? 'checked' : ''); ?>>Learning
                                    badges (1, 2, 4, 8, 16, 32, 64, 128 completed courses)
                                </label>
                            </div>
                        </div>
                        <div class="form-group">
                            <div class="checkbox-container">
                                <label>
                                    <input type="checkbox" value="true" class="custom-checkbox" name="certificate_badge"
                                        <?php echo($badgeSettings['certificate_badge'] === true ? 'checked' : ''); ?>>Certification
                                    badges (1, 2, 4, 8, 16, 32, 64, 128 certificates)
                                </label>
                            </div>
                        </div>
                        <div class="form-group">
                            <div class="checkbox-container">
                                <label>
                                    <input type="checkbox" value="true" class="custom-checkbox" name="test_badge"
                                        <?php echo($badgeSettings['test_badge'] === true ? 'checked' : ''); ?>>Test badges (2,
                                    4, 8, 16, 32, 64, 128, 256 passed tests)
                                </label>
                            </div>
                        </div>
                        <div class="form-group">
                            <div class="checkbox-container">
                                <label>
                                    <input type="checkbox" value="true" class="custom-checkbox" name="discussion_badge"
                                        <?php echo($badgeSettings['discussion_badge'] === true ? 'checked' : ''); ?>>Communication
                                    badges (2, 4, 8, 16, 32, 64, 128, 256 topics or comments)
                                </label>
                            </div>
                        </div>
                        <div class="form-group" style="margin-top:50px;">
                            <?php
                            echo Form::getButton('save', 'save', Lang::t('_SAVE', 'transaction'), false, 'style="margin-right:10px;"') . Form::getButton('undo', 'undo', Lang::t('_UNDO', 'transaction'), 'forma-button forma-button-v1');
                            ?>
                        </div>
                        <?php echo Form::closeForm(); ?>
                    </div>
                    <div class="tab-pane <?php echo $active_tab == 'levels' ? 'active' : '' ?>" id="tab_g_levels">
                        <?php echo Form::openForm('gamification_levels', 'index.php?r=alms/tiga/saveconfig&type=levels') ?>
                        <div class="form-group d-flex align-items-center mb-0">
                            <h2 style="margin-right:10px;">LEVELS </h2>
                            <label class="switch">
                                <input type="checkbox" value="true" name="enable_levels"
                                    <?php echo($globalSettings['enable_levels'] === true ? 'checked' : ''); ?>>
                                <span class="slider round" data-text-on="ON" data-text-off="OFF"></span>
                            </label>
                        </div>
                        <h4 class="mb-3">Levels represent the stages in a user's learning journey.</h4>

                        <div class="form-group">
                            <div class="checkbox-container">
                                <label>
                                    <input type="checkbox" value="true" class="custom-checkbox" name="enable_point_level"
                                        <?php echo($levelSettings['enable_point_level'] === true ? 'checked' : ''); ?>> Every
                                </label>
                            </div>
                            <input type="number" min="0" step="1" required class="form-control inline-input number" name="point_level"
                                value="<?php echo isset($levelSettings['point_level']) && $levelSettings['point_level'] !== '' ? $levelSettings['point_level'] : 0; ?>">
                            <span class="inline-span">points upgrade level</span>
                        </div>
                        <div class="form-group">
                            <div class="checkbox-container">
                                <label>
                                    <input type="checkbox" value="true" class="custom-checkbox" name="enable_course_level"
                                        <?php echo($levelSettings['enable_course_level'] === true ? 'checked' : ''); ?>> Every
                                </label>
                            </div>
                            <input type="number" min="0" step="1" required class="form-control inline-input number" name="course_level"
                                value="<?php echo isset($levelSettings['course_level']) && $levelSettings['course_level'] !== '' ? $levelSettings['course_level'] : 0; ?>">
                            <span class="inline-span">completed course upgrade level</span>
                        </div>
                        <div class="form-group">
                            <div class="checkbox-container">
                                <label>
                                    <input type="checkbox" value="true" class="custom-checkbox" name="enable_badge_level"
                                        <?php echo($levelSettings['enable_badge_level'] === true ? 'checked' : ''); ?>> Every
                                </label>
                            </div>
                            <input type="number" min="0" step="1" required class="form-control inline-input number" name="badge_level"
                                value="<?php echo isset($levelSettings['badge_level']) && $levelSettings['badge_level'] !== '' ? $levelSettings['badge_level'] : 0; ?>">
                            <span class="inline-span">badges upgrade level</span>
                        </div>
                        <div class="form-group" style="margin-top:50px;">
                            <?php
                            echo Form::getButton('save', 'save', Lang::t('_SAVE', 'transaction'), false, 'style="margin-right:10px;"') . Form::getButton('undo', 'undo', Lang::t('_UNDO', 'transaction'), 'forma-button forma-button-v1');
                            ?>
                        </div>
                        <?php echo Form::closeForm(); ?>
                    </div>
                    <div class="tab-pane <?php echo $active_tab == 'leaderboard' ? 'active' : '' ?>" id="tab_g_leaderboard">
                        <?php echo Form::openForm('gamification_leaderboard', 'index.php?r=alms/tiga/saveconfig&type=leaderboard') ?>
                        <div class="form-group d-flex align-items-center mb-0">
                            <h2 style="margin-right:10px;">LEADER'S BOARD </h2>
                            <label class="switch">
                                <input type="checkbox" value="true" name="enable_leaderboard"
                                    <?php echo($globalSettings['enable_leaderboard'] === true ? 'checked' : ''); ?>>
                                <span class="slider round" data-text-on="ON" data-text-off="OFF"></span>
                            </label>
                        </div>
                        <h4 class="mb-3">Leaderboards offer users an overview of their learning progress in points compared to everyone else's.</h4>

                        <div class="form-group">
                            <div class="checkbox-container">
                                <label>
                                    <input type="checkbox" value="true" class="custom-checkbox" name="show_levels"
                                        <?php echo($globalSettings['show_levels'] === true ? 'checked' : ''); ?>>Show Levels
                                </label>
                            </div>
                        </div>
                        <div class="form-group">
                            <div class="checkbox-container">
                                <label>
                                    <input type="checkbox" value="true" class="custom-checkbox" name="show_points"
                                        <?php echo($globalSettings['show_points'] === true ? 'checked' : ''); ?>>Show Points
                                </label>
                            </div>
                        </div>
                        <div class="form-group">
                            <div class="checkbox-container">
                                <label>
                                    <input type="checkbox" value="true" class="custom-checkbox" name="show_badges"
                                        <?php echo($globalSettings['show_badges'] === true ? 'checked' : ''); ?>>Show Badges
                                </label>
                            </div>
                        </div>
                        <div class="form-group" style="margin-top:50px;">
                            <?php
                            echo Form::getButton('save', 'save', Lang::t('_SAVE', 'transaction'), false, 'style="margin-right:10px;"') . Form::getButton('undo', 'undo', Lang::t('_UNDO', 'transaction'), 'forma-button forma-button-v1');
                            ?>
                        </div>
                        <?php echo Form::closeForm(); ?>
                    </div>
                    <div class="tab-pane <?php echo $active_tab == 'notification' ? 'active' : '' ?>" id="tab_g_notification">
                        <div class="form-group d-flex align-items-center mb-0">
                            <a href="index.php?r=alms/tiga/create_notification" class="forma-button">Add Notification</a>
                        </div>

                        <table class="table table-hover table table-striped display g-leaderboard-table"
                               id="g-point-leaderboard-table">
                            <thead>
                            <tr>
                                <th scope="col">Title</th>
                                <th scope="col">Event</th>
                                <th scope="col">Recipents</th>
                                <th scope="col">Start Date</th>
                                <th scope="col">End Date</th>
                                <th scope="col">Status</th>
                                <th scope="col">Action</th>
                            </tr>
                            </thead>
                            <tbody>
                            <?php
                            foreach ($notifydata as $notification) {
                                echo '<tr>
                                        <td>' . $notification['title'] . '</td>
                                        <td>' . $notification['event'] . '</td>
                                        <td>' . $notification['recipient_type'] . '</td>
                                        <td>' . (!empty($notification['start_date']) ? \Format::date($notification['start_date'], 'date') : '') . '</td>
                                        <td>' . (!empty($notification['end_date']) ? \Format::date($notification['end_date'], 'date') : '') . '</td>
                                        <td>' . ($notification['status'] == 1 ? '<label class="label label-success">Enabled</label>' : '<label class="label label-danger">Disabled</label>') . '</td>
                                        <td>
                                            <a style="color:white;" class="btn btn-primary btn-edit-confirm btn-sm" title="Edit" href="index.php?r=alms/tiga/edit_notification&id=' . $notification['id'] . '"><i data-lucide="pencil"></i></a>
                                            <a style="color:white;" class="btn btn-success btn-view btn-sm" title="View" href="index.php?r=alms/tiga/view_notification&id=' . $notification['id'] . '"><i data-lucide="eye"></i></a>
                                            <a style="color:white;" class="btn btn-danger btn-delete-confirm btn-sm" title="Delete" href="index.php?r=alms/tiga/delete_notification&id=' . $notification['id'] . '" onclick="return deleteItem(this);"><i data-lucide="trash-2"></i></a>

                                        </td>
                                    </tr>';
                            }
                            ?>
                            </tbody>
                        </table>
                    </div>
                    <div class="tab-pane <?php echo $active_tab == 'polls' ? 'active' : '' ?>" id="tab_g_polls">
                        <div class="form-group" class="d-flex; align-items-center;">
                            <a href="index.php?r=alms/tiga/create_poll" class="forma-button">Create Poll</a>
                        </div>

                        <table class="table table-hover table table-striped display gpoll-table" id="gpoll-table">
                            <thead>
                            <tr>
                                <th scope="col">Question</th>
                                <th scope="col">Start Date</th>
                                <th scope="col">End Date</th>
                                <th scope="col">Created By</th>
                                <th scope="col">Status</th>
                                <th scope="col">Action</th>
                            </tr>
                            </thead>
                            <tbody>
                            <?php
                            $pollrecs = isset($gmodel) ? $gmodel->getPoll() : [];
                            foreach ($pollrecs as $polldata) {
                                $assignUserUrl = 'index.php?r=adm/userselector/show&id=' . $polldata['id'] . '&instance=tigapoll&load=1';
                                $assignUserButton = $polldata['status'] !== 2 ? '<li><a href="' . $assignUserUrl . '" title="Assign Users">Assign Users</a></li>' : '';
                                echo '<tr>
                                        <td>' . $polldata['question'] . '</td>
                                        <td>' . (!empty($polldata['startdate_formatted']) ? $polldata['startdate_formatted'] : '') . '</td>
                                        <td>' . (!empty($polldata['enddate_formatted']) ? $polldata['enddate_formatted'] : '') . '</td>
                                        <td>' . ucfirst($polldata['created_by_user']) . '</td>
                                        <td>' . $gmodel->translatePollStatus($polldata['status'], true) . '</td>
                                        <td>
                                            <div class="btn-group">
                                                <button type="button" class="forma-button dropdown-toggle" data-toggle="dropdown">
                                                <i data-lucide="settings"></i>
                                                </button>
                                                <ul class="dropdown-menu">
                                                    ' . $assignUserButton . '
                                                    <li><a href="index.php?r=alms/tiga/edit_poll&pollid=' . $polldata['id'] . '" title="Edit">Edit Poll</a></li>
                                                    <li><a href="index.php?r=alms/tiga/poll_report&pollid=' . $polldata['id'] . '" title="Poll Report">Poll Report</a></li>
                                                    <li><a href="index.php?r=alms/tiga/reset_pollvotes&pollid=' . $polldata['id'] . '" title="Poll Report">Reset Poll Votes</a></li>
                                                    <li><a href="index.php?r=alms/tiga/clone_poll&pollid=' . $polldata['id'] . '" title="Clone">Clone Poll</a></li>
                                                    <li><a class="btn-delete-confirm" title="Delete Poll" href="index.php?r=alms/tiga/delete_poll&pollid=' . $polldata['id'] . '"  onclick="return confirm(\'Are you sure you want to delete this poll?\')">Delete Poll</a></li>
                                                </ul>
                                            </div>

                                        </td>
                                    </tr>';
                            }
                            ?>
                            </tbody>
                        </table>
                    </div>
                    <div class="tab-pane <?php echo $active_tab == 'quiz' ? 'active' : '' ?>" id="tab_g_quiz">
                        <div class="form-group" class="d-flex; align-items-center;">
                            <a href="index.php?r=alms/tiga/create_quiz" class="forma-button">Create Quiz</a>
                        </div>
                        <table class="table table-hover table table-striped display gquiz-table" id="gquiz-table">
                            <thead>
                            <tr>
                                <th scope="col">Title</th>
                                <th scope="col">Start Date</th>
                                <th scope="col">End Date</th>
                                <th scope="col">Created By</th>
                                <th scope="col">Status</th>
                                <th scope="col">Action</th>
                            </tr>
                            </thead>
                            <tbody>
                            <?php
                            $quizrecs = isset($gmodel) ? $gmodel->getQuiz() : [];
                            foreach ($quizrecs as $quizdata) {
                                $assignUserUrl2 = 'index.php?r=adm/userselector/show&id=' . $quizdata['id'] . '&instance=tigaquiz&load=1';
                                $assignUserButton2 = $polldata['status'] !== 2 ? '<li><a href="' . $assignUserUrl2 . '" title="Assign Users">Assign Users</a></li>' : '';
                                echo '<tr>
                                        <td>' . $quizdata['title'] . '</td>
                                        <td>' . (!empty($quizdata['startdate_formatted']) ? $quizdata['startdate_formatted'] : '') . '</td>
                                        <td>' . (!empty($quizdata['enddate_formatted']) ? $quizdata['enddate_formatted'] : '') . '</td>
                                        <td>' . ucfirst($quizdata['created_by_user']) . '</td>
                                        <td>' . $gmodel->translatePollStatus($quizdata['status'], true) . '</td>
                                        <td>
                                            <div class="btn-group">
                                                <button type="button" class="forma-button dropdown-toggle" data-toggle="dropdown">
                                                <i data-lucide="settings"></i>
                                                </button>
                                                <ul class="dropdown-menu">
                                                    ' . $assignUserButton2 . '
                                                    <li>
                                                        <a href="index.php?r=alms/tiga/edit_quiz&quizid=' . $quizdata['id'] . '" title="Edit Quiz">Edit Quiz</a>
                                                    </li>
                                                    <li>
                                                        <a href="index.php?r=alms/tiga/manage_questions&quizid=' . $quizdata['id'] . '" title="Manage Questions">Manage Questions</a>
                                                    </li>
                                                    <li>
                                                        <a href="index.php?r=alms/tiga/quiz_report&quizid=' . $quizdata['id'] . '" title="Quiz Report">Quiz Report</a>
                                                    </li>
                                                    <li>
                                                        <a href="index.php?r=alms/tiga/reset_quizscore&quizid=' . $quizdata['id'] . '" title="Reset Quiz Score">Reset Quiz Score</a>
                                                    </li>
                                                    <li>
                                                        <a class="btn-delete-confirm" title="Delete Quiz" href="index.php?r=alms/tiga/delete_quiz&quizid=' . $quizdata['id'] . '"  onclick="return confirm(\'Are you sure you want to delete this quiz?\')">Delete Quiz</a>
                                                    </li>
                                                    <li>
                                                        <a href="index.php?r=alms/tiga/cloneQuiz&quizid=' . $quizdata['id'] . '"title="Clone Quiz">Clone Quiz</a>
                                                    </li>
                                                </ul>
                                            </div>

                                        </td>
                                    </tr>';
                            }
                            ?>
                            </tbody>
                        </table>
                    </div>
                    <div class="tab-pane <?= $active_tab == 'customize' ? 'active' : '' ?>" id="tab_g_customize">
                        <div class="d-flex align-items-center mb-3">
                            <h2 class="mb-0 me-2">CUSTOMIZE BADGES</h2>
                        </div>

                        <div class="customize-badge-type-wrapper">
                            <?php if (!empty($badges)): ?>
                                <?php foreach ($badges as $badgetype => $badgerec): ?>
                                    <div class="badge-type-header mt-4 mb-3 fw-bold">
                                        <?= strtoupper($badgetype) ?> BADGES
                                    </div>

                                    <div class="row fx-element-overlay gx-3 gy-4">
                                        <?php foreach ($badgerec as $badge): ?>
                                            <div class="col-6 col-md-4 col-lg-3">
                                                <div class="box h-p100">
                                                    <div class="fx-card-item">
                                                        <div class="fx-card-avatar fx-overlay-1 d-flex flex-column justify-content-center align-items-center">
                                                            <img src="<?= $badge['badgepath'] ?>" class="w-100" alt="<?= htmlspecialchars($badge['title']) ?>">
                                                            <div class="fx-overlay">
                                                                <ul class="fx-info">
                                                                    <li>
                                                                        <a
                                                                                class="btn default btn-outline btn-edit rounded"
                                                                                href="javascript:void(0);"
                                                                                title="Edit badge"
                                                                                data-bs-toggle="modal"
                                                                                data-bs-target="#updateBadgeModal"
                                                                                data-badgeid="<?= $badge['id'] ?>"
                                                                                data-badgetitle="<?= htmlspecialchars($badge['title']) ?>"
                                                                                data-badgetype="<?= htmlspecialchars($badge['type']) ?>"
                                                                        >
                                                                            <i data-lucide="pencil"></i>
                                                                        </a>
                                                                    </li>
                                                                </ul>
                                                            </div>
                                                        </div>
                                                        <div class="fx-card-content">
                                                            <h4 class="mb-1"><?= ucwords($badge['title']) ?></h4>
                                                            <small>(<?= $badge['description'] ?>)</small>
                                                        </div>
                                                    </div>
                                                </div>
                                                <!-- /.box -->
                                            </div>
                                        <?php endforeach; ?>
                                    </div>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <p class="text-muted">No badges found.</p>
                            <?php endif; ?>
                        </div>
                    </div>

                </div>
            </div>
            <!-- /.box-body -->
        </div>
        <!-- /.box -->
    </div>

</div>
<script>
document.addEventListener('DOMContentLoaded', function() {
    var numInputs = Array.prototype.slice.call(document.querySelectorAll('input.number'));

    function normalizeInput(inp){
        var v = inp.value === undefined ? '' : String(inp.value);
        v = v.replace(/[^0-9]/g, '');
        if (v === '') {
            inp.value = 0;
            return;
        }
        var n = parseInt(v, 10);
        if (isNaN(n) || n < 0) n = 0;
        inp.value = n;
    }

    numInputs.forEach(function(inp){
        try { inp.setAttribute('min', '0'); } catch(e){}
        inp.addEventListener('blur', function(){ normalizeInput(inp); });
        inp.addEventListener('paste', function(){ setTimeout(function(){ normalizeInput(inp); }, 0); });
        inp.addEventListener('input', function(){
            var v = inp.value.replace(/[^0-9]/g, '');
            inp.value = v;
        });
    });

    var forms = document.querySelectorAll('form');
    forms.forEach(function(f){
        f.addEventListener('submit', function(){
            numInputs.forEach(function(inp){ if (inp.value === '' || inp.value === null) inp.value = 0; });
        });
    });
});
</script>
<!--<div class="modal modal-right fade" id="updateBadgeModal" tabindex="-1">-->
<!--    <div class="modal-dialog w-450 p-5" role="document">-->
<!--        <div class="modal-content">-->
<!--            <div class="modal-header">-->
<!--                <h5 class="modal-title">Edit Badge</h5>-->
<!--                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>-->
<!--            </div>-->
<!--            <div class="modal-body">-->
<!--                --><?php //echo Form::openForm('updateBadgeForm', 'index.php?r=alms/tiga/updatebadge', false, false, 'multipart/form-data') ?>
<!--                <p class="pcontainer-feedback hidden" id="alertDiv">-->
<!--                        <span class="ico-sprite fd_info">-->
<!--                            <span>Details</span>-->
<!--                        </span>-->
<!--                    <span id="msgDiv"></span>-->
<!--                </p>-->
<!--                <input type="hidden" name="badgeid" id="badgeid" value=""/>-->
<!--                <input type="hidden" name="badgetype" id="badgetype" value=""/>-->
<!--                <div class="form-group">-->
<!--                    <label for="badgetitle">Badge Title</label>-->
<!--                    <input type="text" class="form-control" id="badgetitle" name="badgetitle" placeholder="Badge Title">-->
<!--                    <small style="color:red;" class="hidden">Please enter the badge title</small>-->
<!--                </div>-->
<!--                <div class="form-group">-->
<!--                    <label for="badgefile">Badge Image</label>-->
<!--                    <input type="file" class="form-control" id="badgefile" name="badgefile" alt="Badge Image"-->
<!--                           accept="image/png,image/jpeg,image/jpg,image/gif">-->
<!--                    <small><u>Accepted files</u>: gif, jpg, jpeg, png <u>Max file size</u>: 3 MB</small>-->
<!--                    <br/>-->
<!--                    <small id="icon-msg" style="color:red;" class="hidden">Please select badge icon</small>-->
<!--                </div>-->
<!--                <button type="button" id="resetBadgeBtn" class="forma-button__action forma-delete btn-sm float-end">-->
<!--                    <i data-lucide="refresh-cw" class="me-1"></i>Reset to default</button>-->
<!--                --><?php //echo Form::CloseForm(); ?>
<!--            </div>-->
<!--            <div class="modal-footer modal-footer-uniform">-->
<!--                <button type="button" class="forma-button__action forma-delete float-start" data-bs-dismiss="modal">Cancel</button>-->
<!--                <button type="button" id="saveButton" class="forma-button float-end">Save changes</button>-->
<!--            </div>-->
<!--        </div>-->
<!--    </div>-->
<!--</div>-->
<div class="modal modal-right fade" id="updateBadgeModal" tabindex="-1">
    <div class="modal-dialog w-450 p-5" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Edit Badge</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>

            <div class="modal-body">
                <?php echo Form::openForm('updateBadgeForm', 'index.php?r=alms/tiga/updatebadge', false, false, 'multipart/form-data') ?>
                <input type="hidden" name="badgeid" id="badgeid" value="">
                <input type="hidden" name="badgetype" id="badgetype" value="">

                <div class="form-group mb-3">
                    <label for="badgetitle">Badge Title</label>
                    <input type="text" class="form-control" id="badgetitle" name="badgetitle" placeholder="Badge Title">
                    <small style="color:red;" class="hidden">Please enter the badge title</small>
                </div>

                <div class="form-group">
                    <label class="fw-bold d-block mb-2">Badge Image <small>(must be 200x200px, square)</small></label>

                    <!-- 🔹 Dropzone-style clickable image -->
                    <div id="badgeDropzone"
                         class="position-relative d-flex justify-content-center align-items-center rounded overflow-hidden text-center"
                         style="width:100%; height:180px; border:2px dashed #ccc; cursor:pointer; background:#fafafa; transition:0.3s;">
                        <img id="badgePreview"
                             src=""
                             alt="Badge Preview"
                             class="w-150"
                             style="display:none;">

                        <div id="badgeOverlay"
                             class="position-absolute top-0 start-0 w-p100 h-p100 d-flex flex-column align-items-center justify-content-center text-muted"
                             style="background:rgba(255,255,255,0.8); opacity:0; transition:opacity 0.3s;">
                            <i data-lucide="upload" class="mb-1"></i>
                            <small>Click or drag to upload<br>(200×200px square) badge image</small>
                        </div>
                        <input type="file" id="badgefile" name="badgefile" accept="image/png,image/jpeg,image/jpg,image/gif" class="d-none">
                    </div>
                    <small><u>Accepted files</u>: gif, jpg, jpeg, png <u>Max file size</u>: 3 MB</small>
                    <p><small id="icon-msg" style="color:red;" class="hidden">Please select badge image</small></p>
                </div>

                <button type="button" id="resetBadgeBtn" class="forma-button__action forma-delete btn-sm float-end">
                    <i data-lucide="refresh-cw" class="me-1"></i>Reset to default
                </button>

                <?php echo Form::CloseForm(); ?>
            </div>

            <div class="modal-footer modal-footer-uniform">
                <button type="button" class="forma-button__action forma-delete float-start" data-bs-dismiss="modal">Cancel</button>
                <button type="button" id="saveButton" class="forma-button float-end">Save changes</button>
            </div>
        </div>
    </div>
</div>

<script>
    $(function () {
        'use strict'
        const badgeInput = document.getElementById('badgefile');
        const badgePreview = document.getElementById('badgePreview');
        const badgePlaceholder = document.getElementById('badgePlaceholder');
        const dropzone = document.getElementById('badgeDropzone');
        const badgeOverlay = document.getElementById('badgeOverlay');

        dropzone.addEventListener('click', () => badgeInput.click());
        dropzone.addEventListener('mouseenter', () => badgeOverlay.style.opacity = '1');
        dropzone.addEventListener('mouseleave', () => badgeOverlay.style.opacity = '0');


        dropzone.addEventListener('dragover', e => {
            e.preventDefault();
            dropzone.style.borderColor = '#007bff';
            badgeOverlay.style.opacity = '1';
        });
        dropzone.addEventListener('dragleave', e => {
            e.preventDefault();
            dropzone.style.borderColor = '#ccc';
            badgeOverlay.style.opacity = '0';
        });
        dropzone.addEventListener('drop', e => {
            e.preventDefault();
            dropzone.style.borderColor = '#ccc';
            const file = e.dataTransfer.files[0];
            if (file) {
                badgeInput.files = e.dataTransfer.files;
                const reader = new FileReader();
                reader.onload = ev => {
                    badgePreview.src = ev.target.result;
                    badgePreview.style.display = 'inline-block';
                };
                reader.readAsDataURL(file);
            }
        });

        badgeInput.addEventListener('change', function (e) {
            const file = e.target.files[0];
            if (!file) return;

            const reader = new FileReader();
            reader.onload = function (event) {
                const img = new Image();
                img.onload = function () {
                    // if (img.width !== 200 || img.height !== 200) {
                    //     $('#icon-msg').removeClass('hidden').text('Badge image must be exactly 200x200 pixels');
                    //     badgeInput.value = '';
                    //     badgePreview.style.display = 'none';
                    //     badgePlaceholder.style.display = 'flex';
                    //     return;
                    // }
                    badgePreview.src = event.target.result;
                    badgePreview.style.display = 'inline-block';
                };
                img.src = event.target.result;
            };
            reader.readAsDataURL(file);
        });


        const updateBadgeModal = document.getElementById('updateBadgeModal');
        updateBadgeModal.addEventListener('show.bs.modal', function (event) {
            const button = event.relatedTarget;
            const badgeId = button.getAttribute('data-badgeid');
            const badgeTitle = button.getAttribute('data-badgetitle');
            const badgeType = button.getAttribute('data-badgetype');
            const badgeImg = button.closest('.fx-card-item').querySelector('img').src;

            document.getElementById('badgeid').value = badgeId;
            document.getElementById('badgetitle').value = badgeTitle;
            document.getElementById('badgetype').value = badgeType;

            badgePreview.src = badgeImg;
            badgePreview.style.display = 'inline-block';
            badgePlaceholder.style.display = 'none';
            badgeInput.value = '';
        });

        document.getElementById('saveButton').addEventListener('click', function () {
            const form = $('#updateBadgeForm');
            const badgetitleInput = $('#badgetitle').val();
            const badgefileInput = $('#badgefile')[0].files[0];

            $('#badgetitle').next().addClass('hidden');
            $('#icon-msg').addClass('hidden');

            const allowedFileTypes = ["image/gif", "image/jpg", "image/jpeg", "image/png"];
            const maxFileSize = 3 * 1024 * 1024;

            if (badgetitleInput === "") {
                $('#badgetitle').next().removeClass('hidden').text('Please enter the badge title');
            } else if (!badgefileInput) {
                $('#icon-msg').removeClass('hidden').text('Please select the badge icon');
            } else if (!allowedFileTypes.includes(badgefileInput.type)) {
                $('#icon-msg').removeClass('hidden').text('Only gif, jpg, jpeg, and png are allowed');
            } else if (badgefileInput.size > maxFileSize) {
                $('#icon-msg').removeClass('hidden').text('Max file size is 3MB');
            } else {
                showLoadingModal('Updating badge... please wait');

                const modal = bootstrap.Modal.getInstance(document.getElementById('updateBadgeModal'));
                if (modal) modal.hide();

                setTimeout(() => form.submit(), 300);
            }
        });

    })

    function deleteItem(buttonElement) {
        // Prevent the default link behavior
        event.preventDefault();

        Swal.fire({
            title: 'Are you sure you want to delete this notification?',
            text: 'You won\'t be able to revert this!',
            icon: 'warning',
            showCancelButton: true,
            confirmButtonColor: '#3085d6',
            cancelButtonColor: '#d33',
            confirmButtonText: 'Yes, delete it!'
        }).then((result) => {
            if (result.isConfirmed) {
                window.location.href = buttonElement.getAttribute('href');
            }
        });

        return false;
    }

    document.getElementById('resetBadgeBtn').addEventListener('click', function () {
        const badgeid = document.getElementById('badgeid').value;
        const badgetype = document.getElementById('badgetype').value;

        if (!badgeid) {
            Swal.fire({
                icon: 'warning',
                title: 'No badge selected',
                text: 'Please select a badge to reset.',
                confirmButtonText: 'OK'
            });
            return;
        }

        Swal.fire({
            title: 'Reset Badge?',
            text: "This will permanently delete the current badge and restore the default.",
            icon: 'warning',
            showCancelButton: true,
            confirmButtonColor: '#d33',
            cancelButtonColor: '#6c757d',
            confirmButtonText: 'Yes, reset it!',
            cancelButtonText: 'Cancel'
        }).then((result) => {
            if (result.isConfirmed) {
                showLoadingModal('Resetting badge image... please wait');

                const modal = bootstrap.Modal.getInstance(document.getElementById('updateBadgeModal'));
                if (modal) modal.hide();

                setTimeout(() => form.submit(), 300);
                window.location.href = 'index.php?r=alms/tiga/resetbadge&id=' + badgeid + '&type=' + badgetype;
            }
        });
    });
</script>