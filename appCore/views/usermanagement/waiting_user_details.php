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
$body .= $fields->playFieldsForUser($id_user, false, true);

if (isset($json)) {
    $output = [
        'success' => true,
        'header' => $title,
        'body' => $body,
    ];
    echo $this->json->encode($output);
} else {
    echo getContentHeader($title, [['label' => 'Users'], ['label' => 'User Management', 'url' => 'index.php?r=adm/usermanagement/show'], ['label' => $title]]);
    echo '<div class="std_block">';
    echo $body;
    echo '</div>';
}
