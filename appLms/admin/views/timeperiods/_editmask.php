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

$output = '';

//set the edit mask in the buffer
$output .= Form::openForm('time_period_form', $url);

$output .= Form::getTextfield(Lang::t('_NAME', 'standard'), 'title', 'title', 255, isset($title) ? $title : '');
$output .= Form::getLineDateLocalField(Lang::t('_DATE_BEGIN', 'standard'), 'start_date', 'start_date', isset($start_date) ? Format::dbToPicker($start_date, 'date') : '');
$output .= Form::getLineDateLocalField(Lang::t('_DATE_END', 'standard'), 'end_date', 'end_date', isset($end_date) ? Format::dbToPicker($end_date, 'date') : '');
if (isset($id)) {
    $output .= Form::getHidden('id', 'id', $id);
}

$output .= Form::closeForm();

//if json is requested, format the output
if ($json) {
    $output = $json->encode($output);
}

//draw it
echo $output;
