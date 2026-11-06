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

$body = '';

$body .= Form::openForm('user_status_form', 'ajax.adm_server.php?r=adm/usermanagement/profile_dialog');

$view_button = 
            '<button id="user_status_button" type="button" class="forma-button forma-button-v1">' .
                '<i data-lucide="search" aria-hidden="true"></i><span>' . Lang::t('_VIEW', 'standard') . '</span>' .
            '</button>';

$body .= Form::getTextfield(Lang::t('_USERNAME', 'standard'), 'status_userid', 'userid', 255, '', '', $view_button);
$body .= '<div id="status_userid_container"></div>';
$body .= Form::getBreakrow();
$body .= '<div id="user_status_viewport"></div>';

$body .= Form::closeForm();

if (isset($json)) {
    $output = [];
    $output['header'] = $title;
    $output['body'] = $body;
    echo $json->encode($output);
} else {
    echo getTitleArea($title);
    echo '<div class="std_block">';
    echo $body;
    echo '</div>';
}
