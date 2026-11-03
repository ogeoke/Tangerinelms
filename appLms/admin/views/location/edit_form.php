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

echo Form::openForm('upd_location', 'ajax.adm_server.php?r=alms/location/updatelocation')

    . Form::gethidden('location_id', 'location_id', $location->location_id)

    . Form::getTextfield(
        Lang::t('_NEW', 'standard'),
        'location_new',
        'location_new',
        255,
        $location->location
    )
    . Form::closeForm();
