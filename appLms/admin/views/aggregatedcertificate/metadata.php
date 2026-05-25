<?php

/*
 * FORMA - The E-Learning Suite
 *
 * Copyright (c) 2013-2023 (Forma)
 * https://www.formalms.org
 * License https://www.gnu.org/licenses/old-licenses/gpl-2.0.txt
 *
 * from docebo 4.0.5 CE 2008-2012 (c) docebo
 * License https://www.gnu.org/licenses/old-licenses/gpl-2.0.txt
 */

    $title_label = is_array($page_title) ? end($page_title) : $page_title;
    $title_label = str_replace('&nbsp;', ' ', $title_label);
    $breadcrumbs = [];
    if (is_array($page_title)) {
        foreach ($page_title as $url => $label) {
            $label = str_replace('&nbsp;', ' ', $label);
            $breadcrumbs[] = is_int($url) ? ['label' => $label] : ['label' => $label, 'url' => $url];
        }
    } else {
        $breadcrumbs[] = ['label' => $title_label];
    }
    cout(
        getContentHeader($title_label, $breadcrumbs)
        . '<div class="std_block">'
        . getBackUi('index.php?r=alms/' . $controller_name . '/show', Lang::t('_BACK'))
        . $form->openForm('metadataForm', 'index.php?r=alms/' . $controller_name . '/saveMetaDataNew')
        . $form->openElementSpace());
     if (isset($id_certificate)) {
         cout($form->getHidden('id_certificate', 'id_certificate', $id_certificate));
     }

    cout(
        $form->getTextfield(Lang::t('_CODE'), 'code', 'code', 255, (isset($metacert['code']) ? $metacert['code'] : ''))
        . $form->getTextfield(Lang::t('_NAME'), 'name', 'name', 255, (isset($metacert['name']) ? $metacert['name'] : ''))
        . Form::getDropdown(
        Lang::t('_BASE_LANGUAGE', 'certificate'),
        'base_language',
        'base_language',
         $languages,
          (isset($metacert['base_language']) ? $metacert['base_language'] : Lang::get())
           )
        . $form->getCheckbox(Lang::t('_USER_RELEASE'), 'user_release', 'user_release', '1', (isset($metacert['user_release']) ? $metacert['user_release'] : 1))
        . $form->getTextarea(Lang::t('_DESCRIPTION'), 'descr', 'descr', (isset($metacert['description']) ? $metacert['description'] : ''))
        . $form->closeElementSpace()
        . $form->openButtonSpace()
        . $form->getButton('certificate', 'certificate', (isset($metacert) ? Lang::t('_SAVE') : Lang::t('_INSERT')))
        . $form->getButton('undo', 'undo', Lang::t('_UNDO'))
        . $form->closeButtonSpace()
        . $form->closeForm()
        . '</div>'
        );
