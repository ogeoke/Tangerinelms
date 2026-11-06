<?php
// The modal of the course list. The reminder bell of a course opens it, and its content is the course view (course.php).
$pluginPath = \Tangerine365\lib\Get::rel_path('base') . '/plugins/Coursereminder/Features/appLms/admin/views/coursereminder/';
Util::get_css($pluginPath . 'coursereminder.css?v=' . time(), true, true);
Util::get_js($pluginPath . 'coursereminder-course-modal.js?v=' . time(), true, true);
?>
<div class="modal fade" id="crCourseModal" tabindex="-1" aria-labelledby="crCourseModalTitle" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <h3 class="modal-title" id="crCourseModalTitle">Course reminders</h3>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body" id="crCourseModalBody"></div>
        </div>
    </div>
</div>
