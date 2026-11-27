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

cout(getContentHeader(Lang::t('_DETAILS', 'certificate') . ':&nbsp' . $cert_name, [['label' => 'E-learning'], ['label' => 'Certificates Management'], ['label' => Lang::t('_TITLE_META_CERTIFICATE', 'certificate'), 'url' => 'index.php?r=alms/aggregatedcertificate/show'], ['label' => Lang::t('_DETAILS', 'certificate') . ':&nbsp' . $cert_name]])
                . '<div class="std_block">'
                . getBackUi('index.php?r=alms/' . $controller_name . '/associationsManagement&id_certificate=' . $id_certificate, Lang::t('_BACK'))
                . $tb->getTable()
                . getBackUi('index.php?r=alms/' . $controller_name . '/associationsManagement&id_certificate=' . $id_certificate, Lang::t('_BACK'))
                . '</div>');
