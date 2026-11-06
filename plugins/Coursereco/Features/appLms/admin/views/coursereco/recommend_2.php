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

$array_title = [
    'index.php?r=alms/coursereco/show' => 'Course Recommendation',
    'index.php?r=alms/coursereco/show' => 'Course Recommendation',
    'Recommend Course'
];

    echo getTitleArea($array_title)
            . '<div class="std_block">'
            . Form::openForm('course_selection_form', 'index.php?r=alms/coursereco/recommend')
            . Form::getHidden('id_cat', 'id_cat', $id_cat)
            . Form::getHidden('step', 'step', '2')
            . Form::getHidden('user_selection', 'user_selection', $user_selection)
            . $course_selector->loadCourseSelector(true)
            . Form::openButtonSpace()
            . Form::getButton('back', 'back', Lang::t('_PREV', 'course'), false, 'onclick="event.preventDefault();location.href=\'index.php?r=adm/userselector/show&instance=multiplecoursesubscription\'"')
            . Form::getButton('next', 'next', 'Recommend')
            . Form::getButton('undo', 'undo', Lang::t('_UNDO', 'standard'))
            . Form::closeButtonSpace()
            . Form::closeForm()
            . '</div>';
