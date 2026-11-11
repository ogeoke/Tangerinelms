<h1> <?php echo (isset($action) && $action == 'edit' ? 'Edit' : 'Add'); ?> Notification </h1>
<div class="container-back">
    <a href="index.php?r=alms/tiga/gamification&active_tab=notification">&lt;&lt; Back</a>
</div>
<hr>
<div class="std_block">
  <?php echo Form::openForm('gamification_notification', 'index.php?r=alms/tiga/savenotification',false,false,"multipart/form-data") ?>
    <div class="">
      <div class="form_elem">
        <?php echo (isset($action) && $action == 'edit' ? '<input type="hidden" name="notificationId" id="notificationId" value="'.$notifydata['id'].'"/>' : ''); ?>
        <div class="form-group row">
            <label for="title" class="col-sm-2 col-form-label">Title</label>
            <div class="col-sm-8 col-md-6 col-lg-5">
            <input type="text" name="title" class="form-control" id="title" placeholder="Notification title" value="<?php echo (isset($notifydata['title']) ? $notifydata['title'] : ''); ?>" required>
            </div>
        </div>
        <div class="form-group row">
            <label for="event" class="col-sm-2 col-form-label">Event</label>
            <div class="col-sm-8 col-md-6 col-lg-5">
            <select id="event" name="event" class="form-control select2" data-placeholder="Select Event" style="width: 100%;" required>
                <option value=""></option>
                <option <?php echo (isset($notifydata['event']) && $notifydata['event']== 'on user creation' ? 'selected' : ''); ?>>on user creation</option>
                <option <?php echo (isset($notifydata['event']) && $notifydata['event']== 'on course assignment' ? 'selected' : ''); ?>>on course assignment</option>
                <option <?php echo (isset($notifydata['event']) && $notifydata['event']== 'on course completion' ? 'selected' : ''); ?>>on course completion</option>
                <option <?php echo (isset($notifydata['event']) && $notifydata['event']== 'on certificate acquisition' ? 'selected' : ''); ?>>on certificate acquisition</option>
                <option <?php echo (isset($notifydata['event']) && $notifydata['event']== 'on test completion' ? 'selected' : ''); ?>>on test completion</option>
                <option <?php echo (isset($notifydata['event']) && $notifydata['event']== 'General' ? 'selected' : ''); ?>>General</option>
            </select>
            </div>
            <div class="col-sm-2" id="g-notification-filter">
            <a href="javascript:void(0)" id="courseFilter"><i data-lucide="filter"></i>&nbsp;Filter</a></div>
        </div>
        <div class="form-group row" id="g-filterby-course" style="display:none">
            <label for="course_filter" class="col-sm-2 col-form-label">Course Filter</label>
            <div class="col-sm-8 col-md-6 col-lg-5">
            <select id="course_filter" name="course_filter[]" class="form-control select2" multiple="multiple" data-placeholder="Select Courses" style="width: 100%;">
                <option value=""></option>
                <?php
                    foreach($courselist as $course){
                        echo '<option value="'.$course['idCourse'].'" '.$selected.'>'.ucwords($course['course_title']).'</option>';
                    }
                    $selectedValArray = isset($notifydata['course_filter']) && !empty($notifydata['course_filter']) ? explode("¦", $notifydata['course_filter']) : [];
                    foreach($courselist as $course){
                        $selected = in_array($course['idCourse'], $selectedValArray) ? 'selected="selected"' : '';
                        echo '<option value="'.$course['idCourse'].'" '.$selected.'>'.ucwords($course['course_title']).'</option>';
                    }
                ?>
            </select>
            </div>
        </div>
        <div class="form-group row">
            <label for="recipents" class="col-sm-2 col-form-label">Recipents</label>
            <div class="col-sm-8 col-md-6 col-lg-5">
            <select id="recipents" name="recipents" class="form-control select2" data-placeholder="Select recipents" style="width: 100%;" required>
                <option value=""></option>
                <option value="all" <?php echo (isset($notifydata['recipient_type']) && $notifydata['recipient_type']== 'all' ? 'selected' : ''); ?>>All Users</option>
                <option value="admin" <?php echo (isset($notifydata['recipient_type']) && $notifydata['recipient_type']== 'admin' ? 'selected' : ''); ?>>Admins</option>
                <option value="user" <?php echo (isset($notifydata['recipient_type']) && $notifydata['recipient_type']== 'user' ? 'selected' : ''); ?>>User</option>
                <option value="selected" <?php echo (isset($notifydata['recipient_type']) && $notifydata['recipient_type']== 'selected' ? 'selected' : ''); ?>>Specific Users</option>
            </select>
            </div>
        </div>
        <div class="form-group row" id="g-recipent_filter" style="display:none">
            <label for="recipent_filter" class="col-sm-2 col-form-label">Recipent Filter</label>
            <div class="col-sm-8 col-md-6 col-lg-5">
            <select id="recipent_filter" name="recipent_filter[]" class="form-control select2" multiple="multiple" data-placeholder="Select Recipents" style="width: 100%;">
                <option value=""></option>
                <?php
                    $selectedValArray = isset($notifydata['recipients']) && !empty($notifydata['recipients']) ? explode("¦", $notifydata['recipients']) : [];
                    foreach($userslist as $user){
                        $selected = in_array($user['idst'], $selectedValArray) ? 'selected="selected"' : '';
                        echo '<option value="'.$user['idst'].'" '.$selected.'>'.ucwords($user['fullname']).'</option>';
                    }
                ?>
            </select>
            </div>
        </div>
        <div class="form-group row">
            <label for="start_date" class="col-sm-2 col-form-label">Start Date</label>
            <div class="col-sm-8 col-md-6 col-lg-5">
                <?php
                $start_date = isset($notifydata['start_date']) ? \Format::date($notifydata['start_date'], 'date') : '';
                echo Form::getInputDatefield('', 'start_date', 'start_date', $start_date); ?>
            </div>
        </div>
        <div class="form-group row">
            <label for="end_date" class="col-sm-2 col-form-label">End Date</label>
            <div class="col-sm-8 col-md-6 col-lg-5">
                <?php
                $end_date = isset($notifydata['end_date']) ? \Format::date($notifydata['end_date'], 'date') : '';
                echo Form::getInputDatefield('', 'end_date', 'end_date', $end_date); ?>
            </div>
        </div>
        <div class="form-group row">
            <label for="body" class="col-sm-2 col-form-label">Body</label>
            <div class="col-sm-12 col-md-9 col-lg-12">
            <?php Validator::allowMarkup('body'); ?><textarea id="body" name="body" cols="52" rows="7" class="tinymce_complex"><?php echo (isset($notifydata['body']) ? $notifydata['body'] : ''); ?></textarea>
            </div>
        </div>
        <div class="form-group row">
            <label class="col-sm-2 col-form-label">Placeholders</label>
            <div class="col-sm-8 col-md-6 col-lg-5">
                <div class="controls" id="g-placeholders" style="margin-top: 5px;">
                    <a class="insert-label label label-primary" href="javascript:void(0)" tabindex="-1" data-ref="[siteurl]">Site Url</a>
                    <a class="insert-label label label-primary" href="javascript:void(0)" tabindex="-1" data-ref="[firstname]">First Name</a>
                    <a class="insert-label label label-primary" href="javascript:void(0)" tabindex="-1" data-ref="[lastname]">Last Name</a>
                    <a class="insert-label label label-primary" href="javascript:void(0)" tabindex="-1" data-ref="[userid]">Userid</a>
                    <a class="insert-label label label-primary" href="javascript:void(0)" tabindex="-1" data-ref="[course]">Course</a>
                    <a class="insert-label label label-primary" href="javascript:void(0)" tabindex="-1" data-ref="[course_id]">Course Id</a>
                </div>
            </div>
        </div>

      </div>
    <div class="form-group row" style="margin-top: 10px;">
        <label class="col-sm-10"><input type="checkbox" name="status" class="custom-checkbox" value="1" <?php echo isset($notifydata['status']) && $notifydata['status'] == 1 ? 'checked' : ''; ?>/> Active </label>
    </div>
    <div class="form-group row" style="margin-top: 10px;">
        <label class="col-sm-10"><input type="checkbox" name="allow_comment" class="custom-checkbox" value="1" <?php echo isset($notifydata['allow_comment']) && $notifydata['allow_comment'] == 1 ? 'checked' : ''; ?>/> Allow Comment </label>
    </div>
    <div class="form-group row">
        <div class="col-sm-12 col-md-9 col-lg-12">
            <input type="submit" class="forma-button" name="submit" value="<?php echo (isset($action) && $action == 'edit' ? 'Update' : 'Create'); ?> Notification"> Or <a href="index.php?r=alms/tiga/gamification&active_tab=notification">Cancel</a>
        </div>
    </div>
    </div>
    <?php echo Form::closeForm();?>
</div>

<script>
    $(function () {
        //Initialize Select2 Elements
        $(".select2").select2()

        //Initialize Select2 Elements
        $(".select2bs4").select2({
        theme: "bootstrap4"
        });

        $('#courseFilter').on('click',function(){
            if($('#g-filterby-course').is(':visible')){
                $('#g-filterby-course').fadeOut('fast');
            }
            else{
                $('#g-filterby-course').fadeIn('fast');
            }
        });

        $('#recipents').on('change', function(){
            var selected = $('#recipents option:selected').val();

            if(selected == 'selected'){
                $('#g-recipent_filter').removeClass('hide');
                $('#g-recipent_filter').show();
            }
            else{
                $('#g-recipent_filter').addClass('hide');
                $('#g-recipent_filter').hide();
            }
        });

        // Add event listener to all elements with class 'insert-label'
        document.querySelectorAll('.insert-label').forEach(function(element) {
            element.addEventListener('click', function() {
                var content = this.getAttribute('data-ref');
                var editor = tinymce.get('msg');
                if (editor) {
                    editor.insertContent(content);
                }
            });
        });


    })

</script>