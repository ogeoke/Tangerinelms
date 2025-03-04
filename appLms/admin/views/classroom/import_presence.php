<br />

<?php
echo getTitleArea([
        '' => 'Import Attendance',
        'index.php?r=' . $base_link_classroom . '/presence&id_course=' . $model->getIdCourse() . '&id_date=' . $model->getIdDate() => 'Presence',
        Lang::t('_ATTENDANCE', 'course') . ' : ' . $course_name,
    ]);

echo '<div class="std_block">'
        . Form::openForm('import_attendance', 'index.php?r=' . $base_link_classroom . '/import_attendance&id_course=' . $model->getIdCourse() . '&id_date=' . $model->getIdDate(),false,false,'multipart/form-data')
        . Form::openElementSpace()
        . Form::getFilefield2(Lang::t('_IMPORT_FILE', 'subscribe'), 'file_import', 'file_import','','','required')
        .'<p style="color:red;">The allowed file extensions is: (<strong>.csv</strong>)</p>'
        . Form::getCheckbox(Lang::t('_IMPORT_HEADER', 'subscribe'), 'import_first_row_header', 'import_first_row_header', 'true', false)
        . ($model->getTestType() == 1 ? '<div style="width:300px;">' . Form::getLineTextfield('','',Lang::t('_MIN_SCORE', 'course'), '','score_min', 'score_min', '', '','255',' required','','') .'</div>' : '')
        . Form::getHidden('import_separator', 'import_separator', ',')
        . Form::getHidden('import_charset', 'import_charset', 'UTF-8')
        . Form::closeElementSpace()
        . '<a href="index.php?r=' . $base_link_classroom . '/export_attendance&id_course=' . $model->getIdCourse() . '&id_date=' . $model->getIdDate() .'">Download Template</a>'
        . Form::openButtonSpace()
        . Form::getButton('import', 'import', 'Import')
        . '<a href="index.php?r=' . $base_link_classroom . '/presence&id_course=' . $model->getIdCourse() . '&id_date=' . $model->getIdDate().'" class="forma-button forma-button-v1">'.Lang::t('_BACK', 'standard').'</a>'
        . Form::closeButtonSpace()
        . Form::closeForm()
        . '</div>';
?>