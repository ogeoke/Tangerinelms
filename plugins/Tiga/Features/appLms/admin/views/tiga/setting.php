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
    }

    /* Set text and color when slider is ON */
    input:checked+.slider:before {
        transform: translateX(26px);
    }

    input:checked+.slider {
        background-color: var(--color-navbtn-bg-inter);
        --text-color: var(--color-navbtn-bg-inter);
        /* Set text color to match background color */
    }

    /* Set text and color when slider is OFF */
    input:not(:checked)+.slider:before {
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


<h1> Gamification Configuration </h1>
<hr>
<!-- <button id="openBtn">
  <i class="fa fa-bell"></i>
</button>
<div id="notificationBox">
  <div class="notificationHeader primary">
    <h2>Notification Title</h2>
    <span class="closeBtn">&times;</span>
  </div>
  <div class="notificationBody">
    <p>This is a notification message.</p>
  </div>
</div> -->

<div class="std_block">
    <div id="global_conf" class="tabs-wrapper">
        <ul class="nav nav-tabs">
            <li class="<?php echo $active_tab == 'points' ? 'active' : '' ?>">
                <a data-toggle="tab" href="#tab_g_points" class="nav-link">
                    <em>Points</em>
                </a>
            </li>
            <li class="<?php echo $active_tab == 'badges' ? 'active' : '' ?>">
                <a data-toggle="tab" href="#tab_g_badges" class="nav-link">
                    <em>Badges</em>
                </a>
            </li>
            <li class="<?php echo $active_tab == 'levels' ? 'active' : '' ?>">
                <a data-toggle="tab" href="#tab_g_levels" class="nav-link">
                    <em>Levels</em>
                </a>
            </li>
            <li class="<?php echo $active_tab == 'leaderboard' ? 'active' : '' ?>">
                <a data-toggle="tab" href="#tab_g_leaderboard" class="nav-link">
                    <em>Leaders Board</em>
                </a>
            </li>
            <li class="<?php echo $active_tab == 'notification' ? 'active' : '' ?>">
                <a data-toggle="tab" href="#tab_g_notification" class="nav-link">
                    <em>Notifications</em>
                </a>
            </li>
            <li class="<?php echo $active_tab == 'customize' ? 'active' : '' ?>">
                <a data-toggle="tab" href="#tab_g_customize" class="nav-link">
                    <em>Customize</em>
                </a>
            </li>
        </ul>
        <div class="tab-content app-card_shadow">
            <div class="tab-pane <?php echo $active_tab == 'points' ? 'active' : '' ?>" id="tab_g_points">
                <?php echo Form::openForm('gamification_points', 'index.php?r=alms/tiga/saveconfig&type=points') ?>
                <div class="form-group" style="display:flex; align-items:center;">
                    <h2 style="margin-right:10px;">POINTS </h2>
                    <label class="switch">
                        <input type="checkbox" value="true" name="enable_points"
                            <?php echo ($globalSettings['enable_points'] === true ? 'checked' : ''); ?>>
                        <span class="slider round" data-text="ON" data-text-off="OFF"></span>
                    </label>
                </div>

                <div class="form-group">
                    <div class="checkbox-container">
                        <label>
                            <input type="checkbox" value="true" class="custom-checkbox" name="enable_login_points"
                                <?php echo ($pointSettings['enable_login_points'] === true ? 'checked' : ''); ?>> Give
                        </label>
                    </div>
                    <input type="text" class="form-control inline-input number" name="login_points"
                        value="<?php echo $pointSettings['login_points']; ?>">
                    <span class="inline-span">points for each login</span>
                </div>
                <div class="form-group">
                    <div class="checkbox-container">
                        <label>
                            <input type="checkbox" value="true" class="custom-checkbox" name="enable_course_points"
                                <?php echo ($pointSettings['enable_course_points'] === true ? 'checked' : ''); ?>> Give
                        </label>
                    </div>
                    <input type="text" class="form-control inline-input number" name="course_points"
                        value="<?php echo $pointSettings['course_points']; ?>">
                    <span class="inline-span">points for each course completion</span>
                </div>
                <div class="form-group">
                    <div class="checkbox-container">
                        <label>
                            <input type="checkbox" value="true" class="custom-checkbox" name="enable_certificate_points"
                                <?php echo ($pointSettings['enable_certificate_points'] === true ? 'checked' : ''); ?>>
                            Give
                        </label>
                    </div>
                    <input type="text" class="form-control inline-input number" name="certificate_points"
                        value="<?php echo $pointSettings['certificate_points']; ?>">
                    <span class="inline-span">points for each certification</span>
                </div>
                <div class="form-group">
                    <div class="checkbox-container">
                        <label>
                            <input type="checkbox" value="true" class="custom-checkbox" name="enable_test_points"
                                <?php echo ($pointSettings['enable_test_points'] === true ? 'checked' : ''); ?>> Give
                        </label>
                    </div>
                    <input type="text" class="form-control inline-input number" name="test_points"
                        value="<?php echo $pointSettings['test_points']; ?>">
                    <span class="inline-span">points for each successful test completion</span>
                </div>
                <div class="form-group">
                    <div class="checkbox-container">
                        <label>
                            <input type="checkbox" value="true" class="custom-checkbox" name="enable_discussion_points"
                                <?php echo ($pointSettings['enable_discussion_points'] === true ? 'checked' : ''); ?>>
                            Give
                        </label>
                    </div>
                    <input type="text" class="form-control inline-input number" name="discussion_points"
                        value="<?php echo $pointSettings['discussion_points']; ?>">
                    <span class="inline-span">points for discussion topic or comment</span>
                </div>
                <div class="form-group">
                    <div class="checkbox-container">
                        <label>
                            <input type="checkbox" value="true" class="custom-checkbox" name="enable_competence_points"
                                <?php echo ($pointSettings['enable_competence_points'] === true ? 'checked' : ''); ?>>
                            Give
                        </label>
                    </div>
                    <input type="text" class="form-control inline-input number" name="competence_points"
                        value="<?php echo $pointSettings['competence_points']; ?>">
                    <span class="inline-span">points for every competence attained</span>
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
                <div class="form-group" style="display:flex; align-items:center;">
                    <h2 style="margin-right:10px;">BADGES </h2>
                    <label class="switch">
                        <input type="checkbox" value="true" name="enable_badges"
                            <?php echo ($globalSettings['enable_badges'] === true ? 'checked' : ''); ?>>
                        <span class="slider round" data-text="ON" data-text-off="OFF"></span>
                    </label>
                </div>

                <div class="form-group">
                    <div class="checkbox-container">
                        <label>
                            <input type="checkbox" value="true" class="custom-checkbox" name="login_badge"
                                <?php echo ($badgeSettings['login_badge'] === true ? 'checked' : ''); ?>>Activity badges
                            (4, 8, 16, 32, 64, 128, 256, 512 logins)
                        </label>
                    </div>
                </div>
                <div class="form-group">
                    <div class="checkbox-container">
                        <label>
                            <input type="checkbox" value="true" class="custom-checkbox" name="course_badge"
                                <?php echo ($badgeSettings['course_badge'] === true ? 'checked' : ''); ?>>Learning
                            badges (1, 2, 4, 8, 16, 32, 64, 128 completed courses)
                        </label>
                    </div>
                </div>
                <div class="form-group">
                    <div class="checkbox-container">
                        <label>
                            <input type="checkbox" value="true" class="custom-checkbox" name="certificate_badge"
                                <?php echo ($badgeSettings['certificate_badge'] === true ? 'checked' : ''); ?>>Certification
                            badges (1, 2, 4, 8, 16, 32, 64, 128 certificates)
                        </label>
                    </div>
                </div>
                <div class="form-group">
                    <div class="checkbox-container">
                        <label>
                            <input type="checkbox" value="true" class="custom-checkbox" name="test_badge"
                                <?php echo ($badgeSettings['test_badge'] === true ? 'checked' : ''); ?>>Test badges (2,
                            4, 8, 16, 32, 64, 128, 256 passed tests)
                        </label>
                    </div>
                </div>
                <div class="form-group">
                    <div class="checkbox-container">
                        <label>
                            <input type="checkbox" value="true" class="custom-checkbox" name="discussion_badge"
                                <?php echo ($badgeSettings['discussion_badge'] === true ? 'checked' : ''); ?>>Communication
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
                <div class="form-group" style="display:flex; align-items:center;">
                    <h2 style="margin-right:10px;">LEVELS </h2>
                    <label class="switch">
                        <input type="checkbox" value="true" name="enable_levels"
                            <?php echo ($globalSettings['enable_levels'] === true ? 'checked' : ''); ?>>
                        <span class="slider round" data-text="ON" data-text-off="OFF"></span>
                    </label>
                </div>

                <div class="form-group">
                    <div class="checkbox-container">
                        <label>
                            <input type="checkbox" value="true" class="custom-checkbox" name="enable_point_level"
                                <?php echo ($levelSettings['enable_point_level'] === true ? 'checked' : ''); ?>> Every
                        </label>
                    </div>
                    <input type="text" class="form-control inline-input number" name="point_level"
                        value="<?php echo $levelSettings['point_level']; ?>">
                    <span class="inline-span">points upgrade level</span>
                </div>
                <div class="form-group">
                    <div class="checkbox-container">
                        <label>
                            <input type="checkbox" value="true" class="custom-checkbox" name="enable_course_level"
                                <?php echo ($levelSettings['enable_course_level'] === true ? 'checked' : ''); ?>> Every
                        </label>
                    </div>
                    <input type="text" class="form-control inline-input number" name="course_level"
                        value="<?php echo $levelSettings['course_level']; ?>">
                    <span class="inline-span">completed course upgrade level</span>
                </div>
                <div class="form-group">
                    <div class="checkbox-container">
                        <label>
                            <input type="checkbox" value="true" class="custom-checkbox" name="enable_badge_level"
                                <?php echo ($levelSettings['enable_badge_level'] === true ? 'checked' : ''); ?>> Every
                        </label>
                    </div>
                    <input type="text" class="form-control inline-input number" name="badge_level"
                        value="<?php echo $levelSettings['badge_level']; ?>">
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
                <div class="form-group" style="display:flex; align-items:center;">
                    <h2 style="margin-right:10px;">LEADER'S BOARD </h2>
                    <label class="switch">
                        <input type="checkbox" value="true" name="enable_leaderboard"
                            <?php echo ($globalSettings['enable_leaderboard'] === true ? 'checked' : ''); ?>>
                        <span class="slider round" data-text="ON" data-text-off="OFF"></span>
                    </label>
                </div>

                <div class="form-group">
                    <div class="checkbox-container">
                        <label>
                            <input type="checkbox" value="true" class="custom-checkbox" name="show_levels"
                                <?php echo ($globalSettings['show_levels'] === true ? 'checked' : ''); ?>>Show Levels
                        </label>
                    </div>
                </div>
                <div class="form-group">
                    <div class="checkbox-container">
                        <label>
                            <input type="checkbox" value="true" class="custom-checkbox" name="show_points"
                                <?php echo ($globalSettings['show_points'] === true ? 'checked' : ''); ?>>Show Points
                        </label>
                    </div>
                </div>
                <div class="form-group">
                    <div class="checkbox-container">
                        <label>
                            <input type="checkbox" value="true" class="custom-checkbox" name="show_badges"
                                <?php echo ($globalSettings['show_badges'] === true ? 'checked' : ''); ?>>Show Badges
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
                <div class="form-group" style="display:flex; align-items:center;">
                    <a href="index.php?r=alms/tiga/create_notification" class="forma-button">Add Notification</a>
                </div>

                <table class="table table-hover table table-striped display g-leaderboard-table" id="g-point-leaderboard-table">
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
                            foreach($notifydata as $notification){
                                echo '<tr>
                                        <td>'.$notification['title'].'</td>
                                        <td>'.$notification['event'].'</td>
                                        <td>'.$notification['recipient_type'].'</td>
                                        <td>'.(!empty($notification['start_date']) ? \Format::date($notification['start_date'], 'date') : '').'</td>
                                        <td>'.(!empty($notification['end_date']) ? \Format::date($notification['end_date'], 'date') : '').'</td>
                                        <td>'.($notification['status']==1 ? '<label class="label label-success">Enabled</label>' : '<label class="label label-danger">Disabled</label>').'</td>
                                        <td>
                                            <a style="color:white;" class="btn btn-primary btn-edit-confirm btn-sm" title="Edit" href="index.php?r=alms/tiga/edit_notification&id='.$notification['id'].'"><i class="fa fa-edit"></i></a>
                                            <a style="color:white;" class="btn btn-success btn-view btn-sm" title="View" href="index.php?r=alms/tiga/view_notification&id='.$notification['id'].'"><i class="fa fa-eye"></i></a>
                                            <a style="color:white;" class="btn btn-danger btn-delete-confirm btn-sm" title="Delete" href="index.php?r=alms/tiga/delete_notification&id='.$notification['id'].'" onclick="return deleteItem(this);"><i class="fa fa-trash"></i></a>

                                        </td>
                                    </tr>';
                            }
                        ?>
                    </tbody>
                </table>
            </div>
            <div class="tab-pane <?php echo $active_tab == 'customize' ? 'active' : '' ?>" id="tab_g_customize">
                <div class="form-group" style="display:flex; align-items:center;">
                    <h2 style="margin-right:10px;">CUSTOMIZE BADGES </h2>
                </div>
                <div class="customize-badge-type-wrapper">
                    <?php
                        if(!empty($badges)){
                            foreach($badges as $badgetype=>$badgerec){
                                echo '
                                <div class="badge-type-header">
                                    '.strtoupper($badgetype).' BADGES
                                </div>
                                <div class="category-badges">
                                ';
                                foreach($badgerec as $badge){
                                    echo '
                                        <div class="customize-badge-div text-center" id="el-div">
                                            <img id="badge-img"
                                                class="badge-img"
                                                src="'.$badge['badgepath'].'">

                                            <div id="badge-title" class="badge-title">'.ucwords($badge['title']).'</div>
                                            <div class="badge-desc">('.$badge['description'].')</div>
                                            <div>
                                                <button type="button" class="btn btn-xs forma-button btn-edit" data-toggle="modal" data-target="#updateBadgeModal" data-badgeid="'.$badge['id'].'" data-badgetitle="'.$badge['title'].'" data-badgetype="'.$badge['type'].'" ><i class="fa fa-edit"></i> Edit</button>
                                            </div>
                                        </div>
                                    ';
                                }
                                echo '</div>';
                            }
                        }
                    ?>
                </div>
            </div>
        </div>
        <div class="nofloat">&nbsp;</div>
    </div>
</div>

<div class="modal fade" id="updateBadgeModal" tabindex="-1" role="dialog" aria-labelledby="updateBadgeModalTitle" aria-hidden="false" style="background: hsla(0, 0%, 90%, 0.584);">
    <div class="modal-dialog modal-dialog-centered modal-md p-5" role="document">
        <div class="modal-content">
            <div class="modal-header" style="background: var(--color-primary); color: var(--color-secondary-text);">
            <h3 class="modal-title text-center" id="updateBadgeModalTitle" style="float:left;">Update Badge</h3>
            <button type="button" class="close" data-dismiss="modal"  style="color: var(--primary-color);">
                <span aria-hidden="true" style="font-size: 4rem;">&times;</span>
            </button>
            </div>
            <?php echo Form::openForm('updateBadgeForm', 'index.php?r=alms/tiga/updatebadge',false,false,'multipart/form-data')
                    . Form::openElementSpace(); ?>
            <div class="modal-body">
                    <p class="pcontainer-feedback hidden" id="alertDiv">
                        <span class="ico-sprite fd_info">
                            <span>Details</span>
                        </span>
                        <span id="msgDiv"></span>
                    </p>
                    <input type="hidden" name="badgeid" id="badgeid" value=""/>
                    <input type="hidden" name="badgetype" id="badgetype" value=""/>
                    <div class="form-group">
                        <label for="badgetitle">Badge Title</label>
                        <input type="text" class="form-control" id="badgetitle" name="badgetitle" placeholder="Badge Title">
                        <small style="color:red;" class="hidden">Please enter the badge title</small>
                    </div>
                    <div class="form-group">
                        <label for="badgefile">Badge Image</label>
                        <input type="file" class="form-control" id="badgefile" name="badgefile"alt="Badge Image" accept="image/png,image/jpeg,image/jpg,image/gif">
                        <small><u>Accepted files</u>: gif, jpg, jpeg, png  <u>Max file size</u>: 3 MB</small>
                        <br/>
                        <small id="icon-msg" style="color:red;" class="hidden">Please select badge icon</small>
                    </div>
            </div>
            <div class="modal-footer">
                <button type="submit" id="saveButton" class="forma-button">Save changes</button>
                <button type="button" class="forma-button forma-button-v1" data-dismiss="modal">Close</button>
                <div id="loading_div" class="dialog_loading_msg hidden"><span style="float:left;">Processing please wait ...</span></div>
            </div>
            <?php  echo Form::closeElementSpace() . Form::CloseForm(); ?>
        </div>
    </div>
</div>


<script>
    $(function() {
        'use strict'

        // Function to allow only integers (whole numbers)
        $('.number').keypress(function(event) {
            if (
                (event.which < 48 || event.which > 57) &&
                event.which != 0 &&
                event.which != 8
            ) {
                event.preventDefault()
            }
        })

        // Function to handle paste event for integers (whole numbers)
        $('.number').bind('paste', function(e) {
            var text = e.originalEvent.clipboardData.getData('Text')
            if ($.isNumeric(text)) {
                $(this).val(text.replace(/[^0-9]/g, '')) // Remove non-numeric characters
            } else {
                e.preventDefault() // Prevent pasting non-numeric text
            }
        })

        const badgeImages = document.querySelectorAll('.badge-img');
        const badgeContainer = document.querySelectorAll('#el-div');
        const editButtons = document.querySelectorAll('.btn-edit');

        badgeContainer.forEach((img, index) => {
            img.addEventListener('mouseover', () => {
                editButtons.forEach(button => {
                    button.style.display = 'none';
                });
                editButtons[index].style.display = 'inline-block';
            });
        });

        $('#updateBadgeModal').on('show.bs.modal', function (event) {
            var button = $(event.relatedTarget)
            var title = button.data('badgetitle')
            var id = button.data('badgeid')
            var badgetype = button.data('badgetype')
            var modal = $(this)
            modal.find('.modal-body #badgeid').val(id)
            modal.find('.modal-body #badgetitle').val(title)
            modal.find('.modal-body #badgetype').val(badgetype)
            modal.find('.modal-body #badgefile').val('')
        });

        $('#updateBadgeForm').on('submit', function(event){
            event.preventDefault();

            var badgetitleInput = $('#badgetitle').val();
            var badgefileInput = $('#badgefile')[0].files[0];

            $('#badgetitle').next().addClass('hidden');
            $('#icon-msg').addClass('hidden');

            var allowedFileTypes = ["image/gif", "image/jpg", "image/jpeg", "image/png"];
            var maxFileSize = 3 * 1024 * 1024;

            if(badgetitleInput === ""){
                $('#badgetitle').next().removeClass('hidden').text('Please enter the badge title');
            }
            else if(!badgefileInput){
                $('#icon-msg').removeClass('hidden').text('Please select the badge icon');
            }
            else if (!allowedFileTypes.includes(badgefileInput.type)){
                $('#icon-msg').removeClass('hidden').text('Only gif, jpg, jpeg, and png are allowed');
            }
            else if (badgefileInput.size > maxFileSize){
                $('#icon-msg').removeClass('hidden').text('Max file size is 3MB');
            }
            else {
                this.submit();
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
</script>
