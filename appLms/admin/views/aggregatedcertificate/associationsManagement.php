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

    $title = str_replace('&nbsp;', ' ', $cert_name . ': ' . Lang::t('_CERTIFICATE_AGGREGATE_ASSOCIATION', 'certificate'));
    cout(getContentHeader($title, [
        ['label' => Lang::t('_TITLE_META_CERTIFICATE', 'certificate'), 'url' => 'index.php?r=alms/' . $controller_name . '/show'],
        ['label' => $title]
    ]) . '<div class="std_block">');

    cout($tb->getTable()
                . $tb->getNavBar($ini, $countAssociations)
                . getBackUi('index.php?r=alms/' . $controller_name . '/' . array_key_exists('home', $arrOps) ?  '':$arrOps['home'] , Lang::t('_BACK'))
                . '</div>');
