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

   require_once _base_ . '/lib/lib.form.php';
   require_once _base_ . '/lib/lib.table.php';

    $form = new Form();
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
        . getBackUi('index.php?r=alms/' . $controller_name . '/' . $this->op['home'], Lang::t('_BACK'))
    );

 cout('<div class="std_block">');

    // cout( getInfoUi(Lang::t('_CERTIFICATE_WARNING')) );
    $other_after['other_param'] = 'accept=".jpeg, .jpg, .png"';
    $other_after['other_after'] = '<br><p style="color:red;">The allowed file extensions are: <strong>.jpeg, .jpg, .png</strong></p>';
    cout(
    $form->openForm('structure_certificate_form', 'index.php?r=alms/' . $controller_name . '/saveLayout', false, false, 'multipart/form-data')
    . $form->openElementSpace()
    . $form->getTextarea(Lang::t('_STRUCTURE_CERTIFICATE', 'certificate'), 'structure', 'structure', isset($template['cert_structure']) ? $template['cert_structure'] : '')
    . '<p><b>' . Lang::t('_ORIENTATION', 'certificate') . '</b></p>'
    . $form->getRadio(Lang::t('_PORTRAIT', 'certificate'), 'portrait', 'orientation', 'P', isset($template['orientation']) ? $template['orientation'] == 'P' : 1)
    . $form->getRadio(Lang::t('_LANDSCAPE', 'certificate'), 'landscape', 'orientation', 'L', ($template['orientation'] == 'L'))
    . $form->getExtendedFilefield(Lang::t('_BACK_IMAGE', 'certificate'),
                                                'bgimage',
                                                'bgimage',
                                                $template['bgimage'],
                                                false,true, true, true, false,false, '', $other_after)
    . $form->closeElementSpace()
    . $form->openButtonSpace()
    . $form->getHidden('id_certificate', 'id_certificate', $id_certificate)
    . $form->getButton('previewcert', 'previewcert', "Preview Certificate",false,'',true,false)
    . $form->getButton('structure_certificate', 'structure_certificate', (Lang::t('_SAVE')))
    . $form->getButton('undo', 'undo', Lang::t('_UNDO'))
    . $form->closeButtonSpace()
    . $form->closeForm());

        // Table for tags creation.
    $tb = new Table(0, Lang::t('_TAG_LIST_CAPTION', 'certificate'), Lang::t('_TAG_LIST_SUMMARY', 'certificate'));

    $tb->setColsStyle(['', '']);
    $tb->addHead([Lang::t('_TAG_CODE', 'certificate'), Lang::t('_TAG_DESCRIPTION', 'certificate')]);

    foreach ($certificate_tags as $key => $value) {
        if (file_exists($GLOBALS['where_lms'] . '/lib/certificate/' . $value['file_name'])) {
            require_once _lms_ . '/lib/certificate/' . $value['file_name'];
            $instance = new $value['class_name'](0, 0, 1);
            $this_subs = $instance->getSubstitutionTags();
            foreach ($this_subs as $tag => $description) {
                $tb->addBody([$tag, $description]);
            }
        }
    }

    cout($tb->getTable());

    cout('<div class="modal fade" id="cert_preview_modal" tabindex="-1" role="dialog" aria-labelledby="cert_preview_modal" aria-hidden="false" style="border-radius: 0">
        <div class="modal-dialog modal-dialog-centered modal-lg" role="document">
            <div class="modal-content">
                <div class="modal-header" style="background-color: var(--color-primary); color:white;">
                    <span class="modal-title">Certificate Preview</span>
                    <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                        <span aria-hidden="true">&times;</span>
                    </button>
                </div>
                <div class="modal-body">

                </div>
            </div>
        </div>
    </div>');

    cout('</div>');
