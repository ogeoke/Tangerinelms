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

$title_area = [
    'index.php?r=alms/communication/show' => Lang::t('_COMMUNICATIONS', 'communication'),
    Lang::t('_ASSIGN_USERS', 'communication'),
];

$user_selector->loadSelector('index.php?r=alms/communication/mod_user&id_comm=' . $id_comm,
                                $title_area,
                                '',
                                true);
