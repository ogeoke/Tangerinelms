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

defined('IN_TANGERINE365') or exit('Direct access is forbidden.');

define('IS_META', 0);

if (\Tangerine365\lib\Tangerine365User::getCurrentUser()->isAnonymous()) {
    accessDenied();
}

function certificate()
{
    checkPerm('view');

    require_once _base_ . '/lib/lib.form.php';
    require_once _base_ . '/lib/lib.table.php';
    require_once \Tangerine365\lib\Tangerine365::inc(_lms_ . '/lib/lib.certificate.php');

    $mod_perm = checkPerm('mod', true);
    Util::get_js(Tangerine365\lib\Get::rel_path('lms') . '/admin/modules/certificate/fabric.min.js', true, true,'text/javascript','defer');
    Util::get_js(Tangerine365\lib\Get::rel_path('lms') . '/admin/modules/certificate/jspdf.umd.min.js', true, true,'text/javascript','defer');
    Util::get_js(Tangerine365\lib\Get::rel_path('lms') . '/admin/modules/certificate/certificate-list.js', true, true, 'text/javascript', 'defer');

    $currentPlatform = \Tangerine365\lib\Session\SessionManager::getInstance()->getSession()->get('current_action_platform', 'framework');
    // create a language istance for module admin_certificate
    $lang = Tangerine365Language::createInstance('certificate', 'lms');
    $out = &$GLOBALS['page'];
    $out->setWorkingZone('content');

    $tb = new Table(Tangerine365\lib\Get::sett('visuItem'), $lang->def('_CERTIFICATE_CAPTION'), $lang->def('_CERTIFICATE_SUMMARY'));
    $tb->initNavBar('ini', 'link');
    $tb->setLink('index.php?modname=certificate&amp;op=certificate&amp;of_platform=lms');
    $ini = $tb->getSelectedElement();

    $form = new Form();

    if (isset($_POST['filter_reset'])) {
        unset($_POST['filter_text']);
    }
    $tenant_query = getTenantQuery('%lms_certificate');

    //search query of certificates
    $query_certificate = '
    SELECT id_certificate, code, name, description
    FROM %lms_certificate'
        . ' WHERE meta = 0' . $tenant_query;
    if (isset($_POST['filter_text'])) {
        $query_certificate .= " AND (name LIKE '%" . sanitizeData($_POST['filter_text']) . "%'" .
            " OR code LIKE '%" . $_POST['filter_text'] . "%')";
    }
    $query_certificate .= " ORDER BY id_certificate
    LIMIT $ini," . Tangerine365\lib\Get::sett('visuItem');

    $query_certificate_tot = '
    SELECT COUNT(*)
    FROM %lms_certificate WHERE 1 ' . $tenant_query;

    $re_certificate = sql_query($query_certificate);
    list($tot_certificate) = sql_fetch_row(sql_query($query_certificate_tot));

    $type_h = ['', '', ''];
    $cont_h = [
        $lang->def('_CODE'),
        $lang->def('_NAME'),
        $lang->def('_DESCRIPTION'),
    ];
//    if ($mod_perm) {
//        $cont_h[] = $lang->def('_TEMPLATE');
//        $type_h[] = 'image';
//    }

    $cont_h[] = '<i data-lucide="eye" title="' . Lang::t('_PREVIEW', 'certificate') . '"></i>';
    $type_h[] = 'image';

    if ($mod_perm) {
        $cont_h[] = '<i data-lucide="printer" title="' . Lang::t('_CERTIFICATE_VIEW_CAPTION', 'certificate') . '"></i>';
        $type_h[] = 'image';

        $cont_h[] = '<i data-lucide="pencil" title="' . Lang::t('_MOD', 'certificate') . '"></i>';
        $type_h[] = 'image';

        $cont_h[] = '<i data-lucide="trash-2" title="' . Lang::t('_DEL', 'certificate') . '"></i>';
        $type_h[] = 'image';
    }

    $out->add('<input type="hidden" id="authenticRequestInput" value="'.Util::getSignature().'" >');

    $tb->setColsStyle($type_h);
    $tb->addHead($cont_h);
    $hasRows = false;
    while (list($id_certificate, $code, $name, $descr) = sql_fetch_row($re_certificate)) {
        $hasRows = true;
        $title = strip_tags($name);
        $cont = [
            $code,
            $name,
            Util::cut($descr),
        ];
//        if ($mod_perm) {
//            $cont[] = '<a href="index.php?modname=certificate&amp;op=elemcertificate&amp;id_certificate=' . $id_certificate . '&of_platform=' . $currentPlatform . '" title="' . Lang::t('_TEMPLATE', 'certificate') . '">'
//                . Lang::t('_TEMPLATE', 'certificate') . '</a>';
//        }

//        $cont[] = '<a href="index.php?modname=certificate&amp;op=preview&amp;id_certificate=' . $id_certificate . '&of_platform=' . $currentPlatform . '" title="' . Lang::t('_PREVIEW', 'certificate') . '">'
//        . '<i data-lucide="eye"></i>'
//        . '</a>';

        // a template not yet redone in the designer: preview it as it was, and get its background (the designer preview cannot draw it)
        $cont[] = Certificate::oldTemplateActions((int)$id_certificate) ?: '<a href="javascript:void(0);" 
              class="certificate-preview-btn"
              data-certificate-id="' . (int)$id_certificate . '"
              title="' . Lang::t('_PREVIEW', 'certificate') . '">
                <i data-lucide="eye"></i>
          </a>';


        if ($mod_perm) {
            $cont[] = '<a href="index.php?modname=certificate&amp;op=report_certificate&amp;of_platform=lms&amp;id_certificate=' . $id_certificate . '&of_platform=' . $currentPlatform . '" title="' . Lang::t('_CERTIFICATE_VIEW_CAPTION', 'certificate') . '">'
                    . '<i data-lucide="printer"></i>'
                    . '</a>';

            $cont[] = '<a href="index.php?modname=certificate&amp;op=modcertificate&amp;id_certificate=' . $id_certificate . '&of_platform=' . $currentPlatform . '" title="' . Lang::t('_MOD', 'certificate') . '">'
                    . '<i data-lucide="pencil"></i>'
                    . '</a>';

            $cont[] = '<a href="index.php?modname=certificate&amp;op=delcertificate&amp;id_certificate=' . $id_certificate . '&of_platform=' . $currentPlatform . '" title="' . Lang::t('_DEL', 'certificate') . '">'
                    . '<i data-lucide="trash-2"></i>'
                    . '</a>';
        }

        $tb->addBody($cont);
    }

    if (!$hasRows) {
        $tb->addBodyCustom('<tr><td colspan="' . count($cont_h) . '" class="text-center py-4"><p class="text-muted">' . $lang->def('_NO_CERT_AVAILABLE') . '</p></td></tr>');
    }
    require_once \Tangerine365\lib\Tangerine365::inc(_base_ . '/lib/lib.dialog.php');
    setupHrefDialogBox('a[href*=delcertificate]');

    if ($mod_perm) {
        $tb->addActionAdd(
            '<a href="index.php?modname=certificate&amp;op=addcertificate&amp;of_platform=' . $currentPlatform . '" title="' . $lang->def('_ADD') . '">'
            . '<i data-lucide="file-plus-2" class="me-5"></i> '
            . '<span>' . $lang->def('_ADD') . '</span></a>'
        );
    }

    $out->add(getContentHeader($lang->def('_TITLE_CERTIFICATE'), [['label' => 'E-learning'], ['label' => 'Certificates Management'], ['label' => $lang->def('_TITLE_CERTIFICATE')]])
        . '<div class="std_block">'
        . $form->openForm('certificate_filter', 'index.php?modname=certificate&amp;op=certificate&of_platform=' . $currentPlatform)
        . '<div class="quick_search_form" style="float: none;">
            <div>
                <div class="simple_search_box">'
                . Form::getSearchBox(['input_id' => 'filter_text', 'value' => Tangerine365\lib\Get::req('filter_text', DOTY_MIXED, ''), 'placeholder' => 'Search', 'button_id' => 'filter_set', 'button_name' => 'filter_set', 'button_type' => 'submit'])
                . Form::getButton('filter_reset', 'filter_reset', Lang::t('_RESET', 'standard'), 'reset_b mb-0')
        . '</div>
            </div>
        </div>'
        . $form->closeForm());
    if (isset($_GET['result'])) {
        switch ($_GET['result']) {
            case 'ok':
                $out->add(getResultUi($lang->def('_OPERATION_SUCCESSFUL')));
                break;
            case 'err':
                $out->add(getErrorUi($lang->def('_OPERATION_FAILURE')));
                break;
            case 'err_del':
                $out->add(getErrorUi($lang->def('_OPERATION_FAILURE')));
                break;
        }
    }

    $out->add($tb->getTable() . $tb->getNavBar($ini, $tot_certificate) . '</div>');
}

function list_element_certificate()
{
    checkPerm('view');

    require_once _base_ . '/lib/lib.form.php';
    require_once _base_ . '/lib/lib.table.php';

    $mod_perm = checkPerm('mod', true);
    $id_certificate = importVar('id_certificate', true);

    // create a language istance for module admin_certificate
    $lang = Tangerine365Language::createInstance('certificate', 'lms');
    $out = &$GLOBALS['page'];
    $out->setWorkingZone('content');
    $form = new Form();

    $page_title = [
        'index.php?modname=certificate&amp;op=certificate&amp;of_platform=lms' => $lang->def('_TITLE_CERTIFICATE'),
        $lang->def('_STRUCTURE_CERTIFICATE'),
    ];

    $out->add(getContentHeader($page_title, [['label' => 'E-learning'], ['label' => 'Certificates Management'], ['label' => $lang->def('_TITLE_CERTIFICATE'), 'url' => 'index.php?modname=certificate&op=certificate&of_platform=lms'], ['label' => $page_title]])
        . '<div class="std_block">'
        . getBackUi('index.php?modname=certificate&amp;op=certificate&amp;of_platform=lms', $lang->def('_BACK'))
    );

    if (isset($_GET['result'])) {
        switch ($_GET['result']) {
            case 'ok':
                $out->add(getResultUi($lang->def('_OPERATION_SUCCESSFUL')));
                break;
            case 'err':
                $out->add(getErrorUi($lang->def('_OPERATION_FAILURE')));
                break;
            case 'err_del':
                $out->add(getErrorUi($lang->def('_OPERATION_FAILURE')));
                break;
        }
    }

    $query_structure = '
    SELECT cert_structure, orientation, bgimage
    FROM ' . $GLOBALS['prefix_lms'] . "_certificate
    WHERE id_certificate = '" . (int) $id_certificate . "'";

    list($structure, $orientation, $bgimage) = sql_fetch_row(sql_query($query_structure));

    $out->add('<div class="std_block">');

    // $out->add( getInfoUi($lang->def('_CERTIFICATE_WARNING')) );
    $other_after['other_param'] = 'accept=".jpeg, .jpg, .png"';
    $other_after['other_after'] = '<br><p style="color:red;">The allowed file extensions are: <strong>.jpeg, .jpg, .png</strong></p>';
    $out->add($form->openForm('structure_certificate', 'index.php?modname=certificate&amp;op=savecertificate', false, false, 'multipart/form-data'));
    $out->add($form->getHidden('of_platform', 'of_platform', 'lms'));
    $out->add($form->openElementSpace()
        . $form->getTextarea($lang->def('_STRUCTURE_CERTIFICATE'), 'structure', 'structure', $structure)
        . '<p><b>' . $lang->def('_ORIENTATION') . '</b></p>'
        . $form->getRadio($lang->def('_PORTRAIT'), 'portrait', 'orientation', 'P', ($orientation == 'P'))
        . $form->getRadio($lang->def('_LANDSCAPE'), 'landscape', 'orientation', 'L', ($orientation == 'L'))

        . $form->getExtendedFilefield(
            $lang->def('_BACK_IMAGE'),
            'bgimage',
            'bgimage',
            $bgimage,
            false,true, true, true, false,false, '', $other_after)
        . $form->closeElementSpace()
        . $form->openButtonSpace()
        . $form->getHidden('id_certificate', 'id_certificate', $id_certificate)
        . $form->getButton('previewcert', 'previewcert', "Preview Certificate",false,'',true,false)
        . $form->getButton('save_structure', 'save_structure', ($lang->def('_SAVE')))
        . $form->getButton('undo', 'undo', $lang->def('_UNDO'), 'forma-button forma-button-v1')
        . $form->closeButtonSpace()
        . $form->closeForm());

        $out->add('<div class="modal fade" id="cert_preview_modal" tabindex="-1" role="dialog" aria-labelledby="cert_preview_modal" aria-hidden="true" style="border-radius: 0">
        <div class="modal-dialog modal-dialog-centered modal-lg" role="document">
            <div class="modal-content">
                <div class="modal-header" style="background-color: var(--color-primary); color:white;">
                    <span class="modal-title">Certificate Preview</span>
                    <button type="button" class="close" data-bs-dismiss="modal" aria-label="Close">
                        <span aria-hidden="true">&times;</span>
                    </button>
                </div>
                <div class="modal-body">

                </div>
            </div>
        </div>
    </div>');

    $tb = new Table(0, $lang->def('_TAG_LIST_CAPTION'), $lang->def('_TAG_LIST_SUMMARY'));

    $tb->setColsStyle(['', '']);
    $tb->addHead([$lang->def('_TAG_CODE'), $lang->def('_TAG_DESCRIPTION')]);

    //search query of certificates tag
    $query_format_tag = '
    SELECT file_name, class_name
    FROM %lms_certificate_tags ';
    $re_certificate_tags = sql_query($query_format_tag);
    while (list($file_name, $class_name) = sql_fetch_row($re_certificate_tags)) {
        if (file_exists($GLOBALS['where_lms'] . '/lib/certificate/' . $file_name)) {
            require_once _lms_ . '/lib/certificate/' . $file_name;
            $instance = new $class_name(0, 0);
            $this_subs = $instance->getSubstitutionTags();
            foreach ($this_subs as $tag => $description) {
                $tb->addBody([$tag, $description]);
            } // end foreach
        } // end if
    }
    $out->add($tb->getTable());

    $out->add('</div>');
}

function manageCertificateFile($new_file_id, $old_file, $path, $delete_old, $is_image = false)
{
    require_once _base_ . '/lib/lib.upload.php';
    $arr_new_file = (isset($_FILES[$new_file_id]) && $_FILES[$new_file_id]['tmp_name'] != '' ? $_FILES[$new_file_id] : false);
    $return = ['filename' => $old_file,
        'new_size' => 0,
        'old_size' => 0,
        'error' => false,
        'quota_exceeded' => false, ];
    sl_open_fileoperations();
    if (($delete_old || $arr_new_file !== false) && $old_file != '') {
        sl_unlink($path . $old_file);
    }// the flag for file delete is checked or a new file was uploaded ---------------------

    if (!empty($arr_new_file)) {
        // if present load the new file --------------------------------------------------------
        $filename = $new_file_id . '_' . mt_rand(0, 100) . '_' . time() . '_' . $arr_new_file['name'];

        if (!sl_upload($arr_new_file['tmp_name'], $path . $filename)) {
            return false;
        } else {
            return $filename;
        }
    }
    sl_close_fileoperations();

    return '';
}

function editcertificate($load = false)
{
    checkPerm('mod');

    require_once _base_ . '/lib/lib.form.php';

    $lang = Tangerine365Language::createInstance('certificate', 'lms');
    $form = new Form();
    $out = &$GLOBALS['page'];
    $out->setWorkingZone('content');

    $id_certificate = importVar('id_certificate', true, 0);
    $all_languages = \Tangerine365\lib\Tangerine365::langManager()->getAllLanguages();
    $languages = [];
    foreach ($all_languages as $k => $v) {
        $languages[$v[0]] = $v[1];
    }

    if ($load) {
        $query_certificate = '
        SELECT code, name, base_language, description, user_release
        FROM ' . $GLOBALS['prefix_lms'] . "_certificate
        WHERE id_certificate = '" . $id_certificate . "'";
        list($code, $name, $base_language, $descr, $user_release) = sql_fetch_row(sql_query($query_certificate));
    } else {
        $code = '';
        $name = '';
        $descr = '';
        $user_release = 1;
        $base_language = Lang::get();
    }

    $page_title = [
        'index.php?modname=certificate&amp;op=certificate&amp;of_platform=lms' => $lang->def('_TITLE_CERTIFICATE'),
        ($load ? $lang->def('_MOD') : $lang->def('_NEW_CERTIFICATE')),
    ];
    $out->add(getContentHeader($page_title, [['label' => 'E-learning'], ['label' => 'Certificates Management'], ['label' => $lang->def('_TITLE_CERTIFICATE'), 'url' => 'index.php?modname=certificate&op=certificate&of_platform=lms'], ['label' => $page_title]])
        . '<div class="std_block">'
        . getBackUi('index.php?modname=certificate&amp;op=certificate&amp;of_platform=lms', $lang->def('_BACK'))

        . $form->openForm('adviceform', 'index.php?modname=certificate&amp;op=savecertificate')
        . $form->getHidden('of_platform', 'of_platform', 'lms')
    );
    if ($load) {
        $out->add($form->getHidden('id_certificate', 'id_certificate', $id_certificate)
            . $form->getHidden('load', 'load', 1));
    }
    $out->add(
        $form->openElementSpace()
        . $form->getTextfield($lang->def('_CODE'), 'code', 'code', 255, $code)
        . $form->getTextfield($lang->def('_NAME'), 'name', 'name', 255, $name)

        . Form::getDropdown($lang->def('_BASE_LANGUAGE'),
            'base_language',
            'base_language',
            $languages,
            $base_language)

        . $form->getCheckbox($lang->def('_USER_RELEASE'), 'user_release', 'user_release', '1', $user_release)

        . $form->getTextarea($lang->def('_DESCRIPTION'), 'descr', 'descr', $descr)
        . $form->closeElementSpace()
        . $form->openButtonSpace()
        . $form->getButton('certificate', 'certificate', ($load ? $lang->def('_SAVE') : $lang->def('_INSERT')))
        . $form->getButton('undo', 'undo', $lang->def('_UNDO'), 'forma-button forma-button-v1')
        . $form->closeButtonSpace()
        . $form->closeForm()
        .'<script type="text/javascript">
            document.addEventListener("DOMContentLoaded", function() {
                const form = document.getElementById("adviceform");
                const isEditing = ' . ($load ? 'true' : 'false') .';
            
                form.addEventListener("submit", function(e) {
                    const clickedButton = e.submitter ? e.submitter.name : "";
            
                    // Skip validation if Undo button is clicked
                    if (clickedButton === "undo") return true;
            
                    const code = document.getElementById("code");
                    const name = document.getElementById("name");
            
                    // Reset borders
                    [code, name].forEach(el => el.style.border = "");
            
                    const codeEmpty = !code.value.trim();
                    const nameEmpty = !name.value.trim();
            
                    if (codeEmpty || nameEmpty) {
                        let errorMsg = "";
            
                        if (codeEmpty && nameEmpty) {
                            errorMsg = isEditing
                                ? "Please make sure all fields (Code, Name, and Description) are filled before saving your changes."
                                : "You need to fill out the Code, Name, and Description before creating a certificate.";
                            code.style.border = "1px solid red";
                            name.style.border = "1px solid red";
                        } else if (codeEmpty) {
                            errorMsg = "Please enter a certificate Code.";
                            code.style.border = "1px solid red";
                        } else if (nameEmpty) {
                            errorMsg = "Please enter a certificate Name.";
                            name.style.border = "1px solid red";
                        }
            
                        LMSNotification.error(errorMsg);
                        e.preventDefault();
                        return false;
                    }
                });
            });
            </script>'
        . '</div>'
    );
}

function showCertificateForm($load = false){
    checkPerm('mod', true);

    require_once _base_ . '/lib/lib.form.php';
    Util::get_css(Tangerine365\lib\Get::rel_path('lms') . '/admin/modules/certificate/certbuilder.css?v=' . filemtime(_lms_ . '/admin/modules/certificate/certbuilder.css'), true, true);
    Util::get_js(Tangerine365\lib\Get::rel_path('lms') . '/admin/modules/certificate/fabric.min.js', true, true,'text/javascript','defer');
    Util::get_js(Tangerine365\lib\Get::rel_path('lms') . '/admin/modules/certificate/jspdf.umd.min.js', true, true,'text/javascript','defer');
    Util::get_js(Tangerine365\lib\Get::rel_path('lms') . '/admin/modules/certificate/certbuilder.js', true, true);

    $lang = Tangerine365Language::createInstance('certificate', 'lms');
    $form = new Form();
    $out = &$GLOBALS['page'];
    $out->setWorkingZone('content');
    $id_certificate = importVar('id_certificate', true, 0);

    if ($load) {
        $query_certificate = '
        SELECT code, name, description, cert_structure, orientation, user_release
        FROM ' . $GLOBALS['prefix_lms'] . "_certificate
        WHERE id_certificate = '" . $id_certificate . "'";

        $result = sql_query($query_certificate);
        if($result && sql_num_rows($result) > 0) {
            $row_certificate = sql_fetch_assoc($result);
            $code = $row_certificate['code'];
            $name = $row_certificate['name'];
            $description = $row_certificate['description'];
            $cert_structure = $row_certificate['cert_structure'];
            $orientation = $row_certificate['orientation'];
            $user_release = $row_certificate['user_release'];
        }
    } else {
        $code = '';
        $name = '';
        $description = '';
        $cert_structure = null;
        $orientation = 'L';
        $user_release = 1;
    }
    $layout = ($orientation === 'P') ? 'portrait' : 'landscape';

    $horizontalaxisimage = \Tangerine365\lib\Get::path_image() . 'short-axis-horizontal.svg';
    $verticalaxisimage = \Tangerine365\lib\Get::path_image() . 'short-axis-vertical.svg';
    $noImagePreview = \Tangerine365\lib\Get::path_image() . 'noImagePreview.jpg';

    $formElement = $form->openForm('certificate-properties-form', 'index.php?modname=certificate&amp;op=save_certificate')
        . $form->getHidden('of_platform', 'of_platform', 'lms');
    $formCLosing = $form->closeForm();

    $out->add(
        '<div class="tangerine-certificate-header">
            <div class="tangerine-certificate-header__back">
                <a href="index.php?modname=certificate&op=certificate&of_platform=lms" class="tangerine-back-link" id="backBtn" title="Back"><i data-lucide="chevron-left"></i> </a>
            </div>
            <span class="tangerine-certificate-header__title">Certificate Builder</span>
		    <div class="masterstudy-certificate-header__actions">
                <button class="forma-button forma-button-v1 me-1" id="preview-certificate-btn">
                    <i data-lucide="eye" class="me-1"></i>Preview
                </button>
                <button class="forma-button" id="save-certificate-btn">
                    <i data-lucide="save" class="me-1"></i>Save Certificate
                </button>
            </div>
        </div>
        <div class="tangerine-certificate-builder">
            <div class="tangerine-certificate__axis-vertical-wrapper"></div>
            <div class="tangerine-certificate-wrapper">
                <div class="tangerine-certificate__axis-horizontal-wrapper"><img src="'.$horizontalaxisimage.'" class="tangerine-certificate__axis-horizontal landscape-axis"></div>   
                <div class="tangerine-certificate-canvas__wrapper landscape">
                    <div class="tangerine-certificate-canvas-wrap">
                        <img src="'.$verticalaxisimage.'" class="tangerine-certificate__axis-vertical landscape-axis">
                        <div class="canvas-wrap landscape">
                            <span class="tangerine-certificate__dash tangerine-certificate__dash_top"></span>
                            <span class="tangerine-certificate__dash tangerine-certificate__dash_bottom"></span>
                            <span class="tangerine-certificate__dash tangerine-certificate__dash_left"></span>
                            <span class="tangerine-certificate__dash tangerine-certificate__dash_right"></span>
                            <div class="tangerine-certificate-canvas-zone">
                                <canvas id="certificate-canvas"></canvas>
                            </div>
                        </div>
                    </div>
                </div>     
            </div>
            <div class="tangerine-certificate_controls__toggler" data-toggle="control-sidebar">
                <i data-lucide="menu" class="fs-5 me-2"></i>
                <span>
                    Elements &amp; Backgrounds
                </span>
            </div>
            <aside class="control-sidebar tangerine-certificate-controls-sidebar">
                <div class="rpanel-title">
                    <h5 class="primary-color fw-bold p-0 m-0">CONTROL PANEL</h5>
                    <button class="pull-right btn btn-circle btn-danger" data-toggle="control-sidebar">
                        <i class="ion ion-close text-white"></i>
                    </button>
                </div>
                <div class="tangerine-certificate-controls__header">                
                    <ul class="nav nav-pills certificate-sidebar-tabs">
                        <li class="nav-item">
                            <a href="#control-sidebar-element-tab" data-bs-toggle="tab" class="active">
                                Elements
                            </a>
                        </li>
                        <li class="nav-item">
                            <a href="#control-sidebar-properties-tab" data-bs-toggle="tab">
                                Properties
                            </a>
                        </li>
                    </ul>
                </div>
                <div class="tab-content tangerine-certificate-controls__content">
                    <div class="tab-pane tangerine-certificate-controls__content-elements active" id="control-sidebar-element-tab">
                        <div class="tangerine-certificate-section_title">certificate</div>
                        <div class="tangerine-certificate-controls__item" data-tag="[text]">
                            <span class="tangerine-certificate-controls__item-icon mdi mdi-textbox"></span> 
                            <span class="tangerine-certificate-controls__item-title">Text</span>
                            <button class="tangerine-certificate-controls__item-add ">Add</button>
                        </div>

                        <div class="tangerine-certificate-controls__item" data-tag="[image]">
                            <span class="tangerine-certificate-controls__item-icon mdi mdi-image"></span> 
                            <span class="tangerine-certificate-controls__item-title">Image</span>
                            <button class="tangerine-certificate-controls__item-add ">Add</button>
                        </div>

                        <div class="tangerine-certificate-controls__item" data-tag="[shape]">
                            <span class="tangerine-certificate-controls__item-icon mdi mdi-shape-plus"></span> 
                            <span class="tangerine-certificate-controls__item-title">Shape</span>
                            <button class="tangerine-certificate-controls__item-add ">Add</button>
                        </div>

                        <div class="tangerine-certificate-controls__item" data-tag="[cert_number]">
                            <span class="tangerine-certificate-controls__item-icon mdi mdi-numeric"></span> 
                            <span class="tangerine-certificate-controls__item-title">Certificate Number</span>
                            <button class="tangerine-certificate-controls__item-add ">Add</button>
                        </div>

                        <div class="tangerine-certificate-controls__item" data-tag="[qrcode]">
                            <span class="tangerine-certificate-controls__item-icon mdi mdi-qrcode"></span> 
                            <span class="tangerine-certificate-controls__item-title">QR Code</span>
                            <button class="tangerine-certificate-controls__item-add ">Add</button>
                        </div>

                        <div class="tangerine-certificate-controls__item" data-tag="[today]">
                            <span class="tangerine-certificate-controls__item-icon mdi mdi-calendar-today"></span> 
                            <span class="tangerine-certificate-controls__item-title">Current Date</span>
                            <button class="tangerine-certificate-controls__item-add ">Add</button>
                        </div>
                        <div class="tangerine-certificate-section_title">student</div>
                                                <div class="tangerine-certificate-controls__item" data-tag="[display_name]">
                            <span class="tangerine-certificate-controls__item-icon mdi mdi-account"></span> 
                            <span class="tangerine-certificate-controls__item-title">Student Name</span>
                            <button class="tangerine-certificate-controls__item-add ">Add</button>
                        </div>

                        <div class="tangerine-certificate-controls__item" data-tag="[username]">
                            <span class="tangerine-certificate-controls__item-icon mdi mdi-account-edit"></span> 
                            <span class="tangerine-certificate-controls__item-title">Username</span>
                            <button class="tangerine-certificate-controls__item-add ">Add</button>
                        </div>

                        <div class="tangerine-certificate-controls__item" data-tag="[user_level]">
                            <span class="tangerine-certificate-controls__item-icon mdi mdi-account-network"></span> 
                            <span class="tangerine-certificate-controls__item-title">Level</span>
                            <button class="tangerine-certificate-controls__item-add ">Add</button>
                        </div>
                        <div class="tangerine-certificate-section_title">course</div>
                                                <div class="tangerine-certificate-controls__item" data-tag="[course_name]">
                            <span class="tangerine-certificate-controls__item-icon mdi mdi-format-font"></span> 
                            <span class="tangerine-certificate-controls__item-title">Course Name</span>
                            <button class="tangerine-certificate-controls__item-add ">Add</button>
                        </div>

                        <div class="tangerine-certificate-controls__item" data-tag="[course_code]">
                            <span class="tangerine-certificate-controls__item-icon mdi mdi-numeric"></span>
                            <span class="tangerine-certificate-controls__item-title">Course Code</span>
                            <button class="tangerine-certificate-controls__item-add ">Add</button>
                        </div>

                        <div class="tangerine-certificate-controls__item" data-tag="[course_description]">
                            <span class="tangerine-certificate-controls__item-icon mdi mdi-format-list-bulleted"></span> 
                            <span class="tangerine-certificate-controls__item-title">Course Description</span>
                            <button class="tangerine-certificate-controls__item-add ">Add</button>
                        </div>

                        <div class="tangerine-certificate-controls__item" data-tag="[date_begin]">
                            <span class="tangerine-certificate-controls__item-icon mdi mdi-calendar-clock"></span> 
                            <span class="tangerine-certificate-controls__item-title">Start Date</span>
                            <button class="tangerine-certificate-controls__item-add ">Add</button>
                        </div>

                        <div class="tangerine-certificate-controls__item" data-tag="[date_end]">
                            <span class="tangerine-certificate-controls__item-icon mdi mdi-calendar-check"></span> 
                            <span class="tangerine-certificate-controls__item-title">End Date</span>
                            <button class="tangerine-certificate-controls__item-add ">Add</button>
                        </div>
                        <div class="tangerine-certificate-section_title">instructor</div>
                        <div class="tangerine-certificate-controls__item" data-tag="[teacher_list]">
                            <span class="tangerine-certificate-controls__item-icon mdi mdi-school"></span>
                            <span class="tangerine-certificate-controls__item-title">Teacher list</span>
                            <button class="tangerine-certificate-controls__item-add">Add</button>
                        </div>
                        
                        <div class="tangerine-certificate-controls__item" data-tag="[teacher_list_inverse]">
                            <span class="tangerine-certificate-controls__item-icon mdi mdi-format-list-bulleted"></span>
                            <span class="tangerine-certificate-controls__item-title">Teacher list inverse</span>
                            <button class="tangerine-certificate-controls__item-add">Add</button>
                        </div>
                        <div class="tangerine-certificate-section_title">Others</div>
                        <div class="tangerine-certificate-controls__item">
                            <select id="other-placeholder-select" class="form-select">
                                <option disabled selected>Select placeholder...</option>
                                <option value="[medium_time]">Medium time</option>
                                <option value="[ed_date_begin]">Ed date begin</option>
                                <option value="[ed_classroom]">Ed classroom</option>
                                <option value="[cl_date_begin]">Cl date begin</option>
                                <option value="[cl_date_end]">Cl date end</option>
                                <option value="[cl_classroom]">Cl classroom</option>
                                <option value="[ed_dates_subscribed]">Ed dates subscribed</option>
                                <option value="[course_credits]">Course credits</option>
                                <option value="[date_enroll]">Enrollment date</option>
                                <option value="[date_first_access]">First access date</option>
                                <option value="[date_complete]">Completion date</option>
                                <option value="[date_complete_year]">Completion year</option>
                                <option value="[total_time]">Total time</option>
                                <option value="[total_time_hour]">Total time (hours)</option>
                                <option value="[total_time_minute]">Total time (minutes)</option>
                                <option value="[total_time_second]">Total time (seconds)</option>
                                <option value="[test_score_start]">Initial score</option>
                                <option value="[test_score_start_max]">Initial score max</option>
                                <option value="[test_score_final]">Final score</option>
                                <option value="[test_score_final_max]">Final final max</option>
                                <option value="[course_score_final]">Course score final</option>
                                <option value="[course_score_final_max]">Course score max</option>
                                <option value="[course_scorm_items]">SCORM items</option>
                                <option value="[meta_assoc]">Meta assoc</option>
                            </select>
                            <button id="other-add-btn" class="tangerine-certificate-controls__item-add">
                                Add
                            </button>
                        </div>
                    </div>
                    <div class="tab-pane tangerine-certificate-controls__content-backgrounds" id="control-sidebar-properties-tab">
                        <div class="tangerine-certificate-section_title">Certificate Properties</div>
                        '.$formElement.'
                            <input type="hidden" id="certificate-layout" name="layout" value="'.$layout.'" />
                            <input type="hidden" id="certificate-load" name="load" value="'.($load ? 1 : 0).'" />
                            <input type="hidden" id="certificate-id" name="id_certificate" value="'.(int)$id_certificate.'" />

                            <div class="mb-3">
                                <label for="certificate-code" class="form-label">Code</label>
                                <input type="text" class="form-control" id="certificate-code" name="code" required value="'.$code.'">
                            </div>
                            <div class="mb-3">
                                <label for="certificate-name" class="form-label">Name</label>
                                <input type="text" class="form-control" id="certificate-name" name="name" required value="'.$name.'">
                            </div>
                            <div class="mb-3">
                                <label for="certificate-user_release" class="form-label">User Release</label>
                                <input type="checkbox" class="form-check-input" id="certificate-user_release" name="user_release" value="1" '.($user_release ? 'checked' : '').'>
                            </div>
                            <div class="mb-3">
                                <label for="certificate-description" class="form-label">Description</label>
                                <textarea class="form-control" id="certificate-description" name="description">'.$description.'</textarea>
                                <textarea id="certificate-structure" style="display:none;">'.$cert_structure.'</textarea>
                            </div>
                        '.$formCLosing.'
                        <div class="tangerine-certificate-section_title">Background Image</div>
                        <div class="tangerine-certificate-controls__background-image">
                            <input type="file" accept=".jpg,.jpeg,.png,image/jpeg,image/png" id="backgroundImageInput" style="display:none;">
                            <div class="tangerine-certificate-controls__background-image-thumbnail">
                                <img src="'.$noImagePreview.'" 
                                     class="tangerine-certificate-controls__background-image-preview" 
                                     alt="Background preview">
                                <button type="button" class="tangerine-certificate-controls__background-image-delete">
                                    <i data-lucide="trash-2"></i>
                                </button>
                            </div>
                            <small class="text-muted d-block mt-2">
                                <i data-lucide="info" class="me-1"></i>
                                Use A4 ratio image (<b>Landscape</b> or <b>Portrait</b>), 
                                <b>300dpi</b> for best quality. Max size: <b>2MB</b>, JPG only.<br>
                                We recommend using images with the following sizes for optimal quality:<br>
                                <b>Landscape:</b> 1600 x 1050 px or higher<br>
                                <b>Portrait:</b> 1050 x 1600 px or higher
                            </small>
                        </div>
                    </div>
                </div>
            </aside>
            <div class="control-sidebar-bg tangerine-certificate-controls-sidebar-bg"></div>
        </div>'
    );

    if (!$load) {
        $out->add('
            <div class="modal fade modal-fill" id="layoutModal" tabindex="-1" aria-labelledby="layoutModalLabel" data-bs-backdrop="static" data-bs-keyboard="false">
                <div class="modal-dialog">
                    <div class="modal-content">
                        <div class="modal-header primary-bg">
                            <h5 class="modal-title text-white" id="layoutModalLabel">Tangerine365 Certificate Builder</h5>
                        </div>
                        <div class="modal-body">
                            <p>Choose the layout for the certificate:</p>
    
                            <div class="d-flex justify-content-around mb-1">
                                <label class="card p-3 w-150 d-flex flex-column align-items-center layout-selector">
                                    <input type="radio" name="layout" class="d-none" id="layout-horizontal" value="landscape">
                                    <i class="stmlms-cert-horizontal certificate-icon mb-2"></i>
                                    <span>Landscape</span>
                                </label>
                                <label class="card p-3 w-150 d-flex flex-column align-items-center layout-selector">
                                    <input type="radio" name="layout" class="d-none" id="layout-vertical" value="portrait">
                                    <i class="stmlms-cert-vertical certificate-icon mb-2"></i>
                                    <span>Portrait</span>
                                </label>
                            </div>
    
                            <div id="layout-properties-form">
                                <div class="mb-3">
                                    <label for="layout-code" class="form-label">Code</label>
                                    <input type="text" class="form-control" id="layout-code" value="" required>
                                </div>
                                <div class="mb-3">
                                    <label for="layout-name" class="form-label">Name</label>
                                    <input type="text" class="form-control" id="layout-name" value="" required>
                                </div>
                                <div class="mb-3">
                                    <label for="layout-user_release" class="form-label">User Release</label>
                                    <input type="checkbox" class="form-check-input" id="layout-user_release" value="1" checked>
                                </div>
                                <div class="mb-3">
                                    <label for="layout-description" class="form-label">Description</label>
                                    <textarea class="form-control" id="layout-description"></textarea>
                                </div>
                            </div>
                        </div>
                        <div class="modal-footer">
                            <button type="button" class="forma-button forma-button-v1" id="cancel-button">Cancel</button>
                            <button type="button" class="forma-button" id="confirm-button">Confirm</button>
                        </div>
                    </div>
                </div>
            </div>'
        );
    }
}

// In your certificate module class
function savecertificateNew()
{
    checkPerm('mod');

    try {
        require_once \Tangerine365\lib\Tangerine365::inc(_lms_ . '/lib/lib.certificate.php');

        $certificate = new Certificate();

        $id_certificate = importVar('id_certificate', true, 0);
        $load = importVar('load', true, 0);

        $code = Tangerine365\lib\Get::pReq('code', DOTY_STRING);
        $name = Tangerine365\lib\Get::pReq('name', DOTY_MIXED);
        $layout = Tangerine365\lib\Get::pReq('layout', DOTY_STRING);
        $user_release = Tangerine365\lib\Get::pReq('user_release', DOTY_INT) ? 1 : 0;
        $description = Tangerine365\lib\Get::pReq('description', DOTY_MIXED);
        $templateRaw = Tangerine365\lib\Get::pReq('template', DOTY_MIXED);
        $of_platform = Tangerine365\lib\Get::pReq('of_platform', DOTY_STRING);

        // Validate required fields
        if (empty($code) || empty($name) || empty($layout)) {
            throw new Exception('Code, Name, and Layout are required fields.');
        }

        // Check if certificate code already exists (only on create)
        if ($id_certificate == 0 && $certificate->certificateCodeExists($code)) {
            throw new Exception('Certificate code already exists. Please use a unique code.');
        }

        // Decode and validate the template data
        $templateJson = urldecode($templateRaw);
        $template_data = json_decode($templateJson, true);

        if (json_last_error() !== JSON_ERROR_NONE) {
            throw new Exception('Invalid certificate template data: ' . json_last_error_msg());
        }

        $cert_structure = $templateJson;
        $currentDate = date('Y-m-d H:i:s');
        $orientation = strtolower($layout) === 'portrait' ? 'P' : 'L';
        $base_language = 'english';
        $meta = 0;
        $tenant_id = getCurrentTenantId();
        $tenantId = !empty($tenant_id) ? "'" . sanitizeData($tenant_id) . "'" : 'NULL';

        // Decide between insert and update
        $certInfo = $certificate->getCertificate($id_certificate);

        if ($load == 1 && !empty($certInfo)) {
            // UPDATE existing certificate
            $sql = "UPDATE %lms_certificate 
            SET code = '" . sanitizeData($code) . "',
                name = '" . sanitizeData($name) . "',
                description = '" . sanitizeData($description) . "',
                cert_structure = '" . sanitizeData($cert_structure) . "',
                user_release = '" . (int)$user_release . "',
                updated_at = '" . $currentDate . "'
            WHERE id_certificate = " . (int)$id_certificate;
        } else {
            // INSERT new certificate
            $sql = "INSERT INTO %lms_certificate (code, name, description, base_language, cert_structure, orientation, meta, user_release, created_at, updated_at, tenant_id) 
            VALUES ('" . sanitizeData($code) . "', 
                    '" . sanitizeData($name) . "', 
                    '" . sanitizeData($description) . "', 
                    '" . $base_language . "', 
                    '" . sanitizeData($cert_structure) . "', 
                    '" . $orientation . "', 
                    '" . (int)$meta . "',
                    '" . (int)$user_release . "', 
                    '" . $currentDate . "', 
                    '" . $currentDate . "',
                    $tenantId)";
        }


        // Save to database
        $result = sql_query($sql);

        if (!$result) {
            throw new Exception('Failed to save certificate to database.');
        }

        $certificateId = $id_certificate ?: sql_insert_id();

        // read $certificateId before auditing: the audit insert changes the last insert id
        $isUpdate = ($load == 1 && !empty($certInfo));
        \Tangerine365\lib\Audit\AuditLog::record($isUpdate ? 'Certificate Template Edit' : 'Certificate Creation', [
            'summary' => $isUpdate ? 'Certificate updated in the designer' : 'Certificate created in the designer',
            'event_type' => $isUpdate ? 'certificate.template_updated' : 'certificate.created',
            'category' => 'certificate',
            'resource' => \Tangerine365\lib\Audit\AuditLog::resource('certificate', $certificateId, stripslashes((string)$name), ['code' => stripslashes((string)$code)]),
            'changes' => $isUpdate ? \Tangerine365\lib\Audit\AuditLog::diff($certInfo, [
                'code' => $code,
                'name' => $name,
                'description' => $description,
                'user_release' => $user_release,
            ], ['html' => ['description']]) : [],
            'context' => ['Orientation' => $orientation === 'P' ? 'Portrait' : 'Landscape'],
        ]);

        echo json_encode([
            'success' => true,
            'message' => 'Certificate saved successfully!',
            'certificate_id' => $certificateId,
            'redirect_url' => 'index.php?modname=certificate&op=certificate&of_platform=' . $of_platform
        ]);

    } catch (Exception $e) {
        echo json_encode([
            'success' => false,
            'message' => $e->getMessage()
        ]);
    }

    exit();
}

function savecertificate()
{
    checkPerm('mod');

    require_once \Tangerine365\lib\Tangerine365::inc(_lms_ . '/lib/lib.certificate.php');
    $db = \Tangerine365\db\DbConn::getInstance();

    $certificate = new Certificate();

    $id_certificate = importVar('id_certificate', true, 0);
    $load = importVar('load', true, 0);

    $all_languages = \Tangerine365\lib\Tangerine365::langManager()->getAllLangCode();
    $lang = Tangerine365Language::createInstance('certificate', 'lms');
    if (!isset($_POST['save_structure'])) {
        $back_url = ($load && $id_certificate)
            ? 'index.php?modname=certificate&op=modcertificate&id_certificate=' . $id_certificate . '&of_platform=lms'
            : 'index.php?modname=certificate&op=addcertificate&of_platform=lms';

        $codeEmpty = empty(trim($_POST['code'] ?? ''));
        $nameEmpty = empty(trim($_POST['name'] ?? ''));
        $descEmpty = empty(trim($_POST['descr'] ?? ''));

        if ($codeEmpty || $nameEmpty || $descEmpty) {

            // Build a proper specific message
            $missing = [];
            if ($codeEmpty) $missing[] = 'Code';
            if ($nameEmpty) $missing[] = 'Name';
            if ($descEmpty) $missing[] = 'Description';

            $msg = implode(', ', $missing) . ' field(s) cannot be empty.';

            Notification::error($msg, 'Validation Error');

            Util::jump_to($back_url);
            return;
        }
    }

    if ($_POST['name'] == '') {
        $_POST['name'] = $lang->def('_NOTITLE');
    }

    if (isset($_POST['save_structure'])) {
        $structure_back_url = 'index.php?modname=certificate&op=elemcertificate&id_certificate='
            . $id_certificate . '&of_platform=lms';

        $structureEmpty = empty(trim($_POST['structure'] ?? ''));

        if ($structureEmpty) {
            Notification::error("Certificate structure cannot be empty.", "Validation Error");
            Util::jump_to($structure_back_url);
            return;
        }

        $path = '/appLms/certificate/';
        $path = $path . (substr($path, -1) != '/' && substr($path, -1) != '\\' ? '/' : '');

        if(!empty($_FILES['bgimage']['name']) && !Validator::validateImage($_FILES['bgimage']['tmp_name'])){
            Util::jump_to('index.php?modname=certificate&op=certificate&result=err');
            return;
        }

        $bgimage = manageCertificateFile('bgimage',
            $_POST['old_bgimage'],
            $path,
            isset($_POST['file_to_del']['bgimage']));
        if (!$bgimage) {
            $bgimage = '';
        }

        $structure   = sanitizeData(stripslashes($_POST['structure'] ?? ''));
        $orientation = sanitizeData($_POST['orientation'] ?? '');
        $id_certificate = sanitizeInt($id_certificate);

        $bg_sql = '';
        if ($bgimage != '' && !isset($_POST['file_to_del']['bgimage'])) {
            $bg_sql = " , bgimage = '" . sanitizeData($bgimage) . "'";
        } elseif ($bgimage == '' && isset($_POST['file_to_del']['bgimage'])) {
            $bg_sql = " , bgimage = ''";
        }

        $query_insert = '
        UPDATE ' . $GLOBALS['prefix_lms'] . "_certificate
        SET    cert_structure = '" . $structure . "',
            orientation = '" . $orientation . "'
            " . $bg_sql . "
        WHERE id_certificate = '" . $id_certificate . "'";

        $oldcertificate_info = $certificate->getCertificateInfo($id_certificate);
        if (!sql_query($query_insert)) {
            Util::jump_to('index.php?modname=certificate&op=certificate&result=err');
        }
        $newcertificate_info = $certificate->getCertificateInfo($id_certificate);

        // Certificate Template Edit
        $oldcertificate_info = filterAssociativeRecords($oldcertificate_info[$id_certificate]);
        $newcertificate_info = filterAssociativeRecords($newcertificate_info[$id_certificate]);
        \Tangerine365\lib\Audit\AuditLog::record('Certificate Template Edit', [
            'summary' => 'Certificate template layout updated',
            'event_type' => 'certificate.template_updated',
            'category' => 'certificate',
            'resource' => \Tangerine365\lib\Audit\AuditLog::resource('certificate', $id_certificate, $newcertificate_info['name'] ?? null, ['code' => $newcertificate_info['code'] ?? '']),
            'changes' => \Tangerine365\lib\Audit\AuditLog::diff($oldcertificate_info ?: [], $newcertificate_info ?: [], ['ignore' => ['id_certificate'], 'html' => ['cert_structure', 'description'], 'labels' => ['cert_structure' => 'Template Layout', 'base_language' => 'Language']]),
        ]);
        Util::jump_to('index.php?modname=certificate&op=certificate&result=ok');
    }
    if ($load == 1) {
        $code = sanitizeData($_POST['code'] ?? '');
        $name = sanitizeData($_POST['name'] ?? '');
        $base_language = sanitizeData($_POST['base_language'] ?? '');
        $descr = sanitizeData($_POST['descr'] ?? '');
        $user_release = isset($_POST['user_release']) ? 1 : 0;
        $id_certificate = sanitizeInt($id_certificate);
        
        $query_insert = '
        UPDATE ' . $GLOBALS['prefix_lms'] . "_certificate
        SET    code = '" . $code . "',
            name = '" . $name . "',
            base_language = '" . $base_language . "',
            description = '" . $descr . "',
            user_release = '" . $user_release . "'
        WHERE id_certificate = '" . $id_certificate . "'";


        $oldcertificate_info = $certificate->getCertificateInfo($id_certificate);

        if (!sql_query($query_insert)) {
            Util::jump_to('index.php?modname=certificate&op=certificate&result=err');
        }

        $newcertificate_info = $certificate->getCertificateInfo($id_certificate);

        // Certificate Edit
        $oldcertificate_info = filterAssociativeRecords($oldcertificate_info[$id_certificate]);
        $newcertificate_info = filterAssociativeRecords($newcertificate_info[$id_certificate]);
        \Tangerine365\lib\Audit\AuditLog::record('Certificate Edit', [
            'summary' => 'Certificate details updated',
            'event_type' => 'certificate.updated',
            'category' => 'certificate',
            'resource' => \Tangerine365\lib\Audit\AuditLog::resource('certificate', $id_certificate, $newcertificate_info['name'] ?? null, ['code' => $newcertificate_info['code'] ?? '']),
            'changes' => \Tangerine365\lib\Audit\AuditLog::diff($oldcertificate_info ?: [], $newcertificate_info ?: [], ['ignore' => ['id_certificate'], 'html' => ['cert_structure', 'description'], 'labels' => ['cert_structure' => 'Template Layout', 'base_language' => 'Language']]),
        ]);

        Util::jump_to('index.php?modname=certificate&op=certificate&result=ok');
    }
    else {
        $code = sanitizeData($_POST['code'] ?? '');
        $name = sanitizeData($_POST['name'] ?? '');
        $base_language = sanitizeData($_POST['base_language'] ?? '');
        $descr = sanitizeData($_POST['descr'] ?? '');
        $user_release = isset($_POST['user_release']) ? 1 : 0;
        
        $query_insert = '
        INSERT INTO ' . $GLOBALS['prefix_lms'] . "_certificate
        ( code, name, base_language, description,meta, user_release ) VALUES
        (     '" . $code . "' ,
            '" . $name . "' ,
             '" . $base_language . "' ,
            '" . $descr . "',
            '0',
            '" . $user_release . "'
        )";
        if (!sql_query($query_insert)) {
            Util::jump_to('index.php?modname=certificate&op=certificate&result=err');
        }

        list($id_certificate) = sql_fetch_row(sql_query('SELECT LAST_INSERT_ID()'));

        $certificate_info = $certificate->getCertificateInfo($id_certificate);
        Events::trigger('lms.certificate.created', ['id_certificate' => $id_certificate, 'certificate_info' => $certificate_info]);

        // Certificate Creation
        $createdInfo = $certificate_info[$id_certificate] ?? [];
        \Tangerine365\lib\Audit\AuditLog::record('Certificate Creation', [
            'summary' => 'Certificate created',
            'event_type' => 'certificate.created',
            'category' => 'certificate',
            'resource' => \Tangerine365\lib\Audit\AuditLog::resource('certificate', $id_certificate, $createdInfo['name'] ?? stripslashes((string)$name), ['code' => $createdInfo['code'] ?? stripslashes((string)$code)]),
        ]);

        Util::jump_to('index.php?modname=certificate&op=elemcertificate&id_certificate=' . $id_certificate);
    }
}

function delcertificate()
{
    checkPerm('mod');

    require_once _base_ . '/lib/lib.form.php';

    $id_certificate = Tangerine365\lib\Get::req('id_certificate', DOTY_INT, 0);
    $lang = Tangerine365Language::createInstance('certificate', 'lms');

    if (Tangerine365\lib\Get::req('confirm', DOTY_INT, 0) == 1) {
        require_once \Tangerine365\lib\Tangerine365::inc(_lms_ . '/lib/lib.certificate.php');
        $certificate = new Certificate();
        $certificate_info = $certificate->getCertificateInfo($id_certificate);

        $query_certificate = '
        DELETE FROM ' . $GLOBALS['prefix_lms'] . "_certificate
        WHERE id_certificate = '" . $id_certificate . "'";
        if (!sql_query($query_certificate)) {
            Util::jump_to('index.php?modname=certificate&op=certificate&result=err_del');
        } else {
            Events::trigger('lms.certificate.created', ['id_certificate' => $id_certificate, 'certificate_info' => $certificate_info]);

            // Certificate Deletion
            \Tangerine365\lib\Audit\AuditLog::record('Certificate Deletion', [
                'summary' => 'Certificate deleted',
                'event_type' => 'certificate.deleted',
                'category' => 'certificate',
                'resource' => \Tangerine365\lib\Audit\AuditLog::resource('certificate', $id_certificate, $certificate_info[$id_certificate]['name'] ?? null, ['code' => $certificate_info[$id_certificate]['code'] ?? '']),
            ]);

            Util::jump_to('index.php?modname=certificate&op=certificate&result=ok');
        }
    } else {
        list($name, $descr) = sql_fetch_row(sql_query('
        SELECT name, description
        FROM ' . $GLOBALS['prefix_lms'] . "_certificate
        WHERE id_certificate = '" . $id_certificate . "'"));

        $form = new Form();
        $page_title = [
            'index.php?modname=certificate&amp;op=certificate&amp;of_platform=lms' => $lang->def('_TITLE_CERTIFICATE'),
            $lang->def('_DEL'),
        ];
        $GLOBALS['page']->add(
            getContentHeader($page_title, [['label' => 'E-learning'], ['label' => 'Certificates Management'], ['label' => $lang->def('_TITLE_CERTIFICATE'), 'url' => 'index.php?modname=certificate&op=certificate&of_platform=lms'], ['label' => $page_title]])
            . '<div class="std_block">'
            . $form->openForm('del_certificate', 'index.php?modname=certificate&amp;op=delcertificate')
            . $form->getHidden('of_platform', 'of_platform', 'lms')
            . $form->getHidden('id_certificate', 'id_certificate', $id_certificate)
            . getDeleteUi($lang->def('_AREYOUSURE'),
                '<span>' . $lang->def('_NAME') . ' : </span>' . $name . '<br />'
                . '<span>' . $lang->def('_DESCRIPTION') . ' : </span>' . $descr,
                false,
                'confirm',
                'undo')
            . $form->closeForm()
            . '</div>', 'content');
    }
}

function report_certificate()
{
    require_once _base_ . '/lib/lib.form.php';
    require_once \Tangerine365\lib\Tangerine365::inc(_lms_ . '/lib/lib.certificate.php');
    require_once _lms_ . '/lib/lib.course.php';
    require_once _base_ . '/lib/lib.table.php';

    checkPerm('view');

    $out = &$GLOBALS['page'];
    $out->setWorkingZone('content');

    $form = new Form();
    $certificate = new Certificate();

    $lang = Tangerine365Language::createInstance('certificate', 'lms');

    if (isset($_GET['id_certificate'])) {
        $id_certificate = importVar('id_certificate', true, 0);
        $man_course = new Man_Course();

        $id_course = [];
        $id_course = $certificate->getCourseForCertificate($id_certificate);

        $course_info = [];

        $out->add(
            getContentHeader($lang->def('_TITLE_CERTIFICATE'), [
                ['label' => $lang->def('_TITLE_CERTIFICATE'), 'url' => 'index.php?modname=certificate&amp;op=certificate&amp;of_platform=lms'],
                ['label' => $lang->def('_COURSES')]
            ])
            . '<div class="std_block">'
            . getBackUi('index.php?modname=certificate&amp;op=certificate&amp;of_platform=lms', $lang->def('_BACK'))
        );

        $tb = new Table(Tangerine365\lib\Get::sett('visuItem'), $lang->def('_CHOOSE_COURSE'), $lang->def('_COURSE_LIST'));

        $type_h = ['', '', 'min-cell'];
        $cont_h = [
            $lang->def('_CODE'),
            $lang->def('_NAME'),
            $lang->def('_CERTIFICATE_REPORT'),
        ];

        $tb->setColsStyle($type_h);
        $tb->addHead($cont_h);
        foreach ($id_course as $course_id) {
            $course_man = new Man_Course();
            $course_info = $course_man::getCourseInfo($course_id);
            $cont = [
                $course_info['code'],
                '<a href="index.php?r=alms/course/list_certificate&amp;id_certificate=' . $id_certificate . '&amp;id_course=' . $course_id . '&amp;from=manage">'
                . $course_info['name'] . '</a>',
                $certificate->getNumberOfCertificateForCourse($id_certificate, $course_info['idCourse']),
            ];
            $tb->addBody($cont);
        }

        $out->add($tb->getTable()
            . '<br/>'
            . getBackUi('index.php?modname=certificate&amp;op=certificate&amp;of_platform=lms', $lang->def('_BACK'))
            . '</div>');
    } else {
        $out->add(
            getContentHeader($lang->def('_CERTIFICATE_REPORT'), [['label' => 'E-learning'], ['label' => 'Certificates Management'], ['label' => $lang->def('_TITLE_CERTIFICATE'), 'url' => 'index.php?modname=certificate&op=certificate&of_platform=lms'], ['label' => $lang->def('_CERTIFICATE_REPORT')]])
            . '<div class="std_block">'
        );

        if (isset($_POST['toggle_filter'])) {
            unset($_POST['name_filter']);
            unset($_POST['code_filter']);
        }

        $out->add(
            $form->openForm('certificate_filter', 'index.php?modname=certificate&amp;op=report_certificate')
            . $form->getHidden('of_platform', 'of_platform', 'lms')
            . $form->openElementSpace()
            . $form->getTextfield($lang->def('_NAME'), 'name_filter', 'name_filter', '255', (isset($_POST['name_filter']) && $_POST['name_filter'] !== '' ? $_POST['name_filter'] : ''))
            . $form->getTextfield($lang->def('_CODE'), 'code_filter', 'code_filter', '255', (isset($_POST['code_filter']) && $_POST['code_filter'] !== '' ? $_POST['code_filter'] : ''))
            . $form->closeElementSpace()
            . $form->openButtonSpace()
            . $form->getButton('filter', 'filter', $lang->def('_FILTER'))
            . $form->getButton('toggle_filter', 'toggle_filter', $lang->def('_TOGGLE_FILTER'))
            . $form->closeButtonSpace()
            . $form->closeForm());

        if (isset($_POST['filter'])) {
            if ($_POST['name_filter'] !== '' && $_POST['code_filter'] !== '') {
                $certificate_info = $certificate->getCertificateList($_POST['name_filter'], $_POST['code_filter']);
            } elseif ($_POST['name_filter'] !== '') {
                $certificate_info = $certificate->getCertificateList($_POST['name_filter']);
            } elseif ($_POST['code_filter'] !== '') {
                $certificate_info = $certificate->getCertificateList(false, $_POST['code_filter']);
            } else {
                $certificate_info = $certificate->getCertificateList();
            }
        } else {
            $certificate_info = $certificate->getCertificateList();
        }

        $tb = new Table(Tangerine365\lib\Get::sett('visuItem'), $lang->def('_CHOOSE_CERTIFICATE'), $lang->def('_CERTIFICATE_LIST'));

        $type_h = ['', ''];
        $cont_h = [
            $lang->def('_CODE'),
            $lang->def('_NAME'),
            $lang->def('_DESCRIPTION'),
        ];
        $tb->setColsStyle($type_h);
        $tb->addHead($cont_h);
        foreach ($certificate_info as $info_certificate) {
            $cont = [
                $info_certificate[CERT_CODE],
                '<a href="index.php?modname=certificate&amp;op=report_certificate&amp;id_certificate=' . $info_certificate[CERT_ID] . '">'
                . $info_certificate[CERT_NAME] . '</a>',
                $info_certificate[CERT_DESCR],
            ];
            $tb->addBody($cont);
        }
        $out->add($tb->getTable() . '</div>');
    }
}

function del_report_certificate()
{
    checkPerm('view');

    require_once _base_ . '/lib/lib.form.php';
    require_once \Tangerine365\lib\Tangerine365::inc(_lms_ . '/lib/lib.certificate.php');

    $certificate = new Certificate();
    $form = new Form();

    $lang = Tangerine365Language::createInstance('certificate', 'lms');

    $id_certificate = importVar('certificate_id', true, 0);
    $id_course = importVar('course_id', true, 0);
    $id_user = importVar('user_id', true, 0);
    $from = Tangerine365\lib\Get::req('from', DOTY_MIXED, '');

    $certificate_info = [];
    $certificate_info = $certificate->getCertificateInfo($id_certificate);

    $c_infos = $certificate->getInfoForCourseCertificate($id_course, $id_certificate, $id_user);
    $certificate_info = current($c_infos);

    if (Tangerine365\lib\Get::req('confirm_del_report_certificate', DOTY_INT, 0) == 1 || (isset($_GET['confirm']) && $_GET['confirm'] == 1)) {
        require_once _base_ . '/lib/lib.upload.php';
        Tangerine365\lib\Get::sett('pathcourse');
        $path = '/appLms/certificate/';
        $deletion_result = true;
        if (!empty($certificate_info[CERT_NAME]) && !empty($certificate_info[ASSIGN_CERT_FILE])) {
            $deletion_result = sl_unlink($path . $certificate_info[ASSIGN_CERT_FILE]);
        }

        if ($deletion_result) {
            $deletion_result = $certificate->delCertificateForUserInCourse($id_certificate, $id_user, $id_course);
            $certificate_id_deleted = $id_certificate;
            if ($from == 'courselist') {
                $id_certificate = 0;
            }
            if ($deletion_result) {
                \Tangerine365\lib\Audit\AuditLog::record('Issued Certificate Deletion', [
                    'summary' => 'Certificate issued to user deleted',
                    'event_type' => 'certificate.release_deleted',
                    'category' => 'certificate',
                    'resource' => \Tangerine365\lib\Audit\AuditLog::resource('certificate', $certificate_id_deleted, $certificate_info[CERT_NAME] ?? null),
                    'related' => [\Tangerine365\lib\Audit\AuditLog::user((int)$id_user), \Tangerine365\lib\Audit\AuditLog::course((int)$id_course)],
                    'related_label' => 'User and course',
                ]);
                Util::jump_to('index.php?r=alms/course/list_certificate&id_certificate=' . $id_certificate . '&id_course=' . $id_course . '&from=' . $from . '&deletion=1');
            } else { // to improve
                exit('ERROR ON CERTIFICATE DELETION');
            }
        } else { // to improve
            exit('ERROR ON CERTIFICATE DELETION');
        }
    }
}

function send_zip_certificates()
{
    require_once \Tangerine365\lib\Tangerine365::inc(_lms_ . '/lib/lib.certificate.php');
    require_once \Tangerine365\lib\Tangerine365::inc(_base_ . '/lib/lib.download.php');

    $files = [];
    $zipName = date('YmdHis') . '_certs.zip';
    $list = explode(',', Tangerine365\lib\Get::req('list', DOTY_STRING));
    $list_cert = explode(',', Tangerine365\lib\Get::req('list_cert', DOTY_STRING));
    $id_course = Tangerine365\lib\Get::req('id_course', DOTY_INT, -1);

    $zip = new PclZip('/tmp/' . $zipName);

    foreach ($list_cert as $key => $id_certificate) {
        $id_user = $list[$key];

        $certificate = new Certificate();

        $report_info = $certificate->getInfoForCourseCertificate($id_course, $id_certificate, $id_user);
        $info_report = current($report_info);

        $file = $info_report[ASSIGN_CERT_FILE];
        if ($file == null) {
            continue;
        }

        $sendname = $info_report[ASSIGN_CERT_SENDNAME];
        copy(_files_ . '/appLms/certificate/' . $file, _files_ . '/tmp/' . $sendname);
        $files[] = '/tmp/' . $sendname;
    }

    $zip->create($files, '', '/tmp/');

    foreach ($files as $fileToRemove) {
        unlink(_files_ . $fileToRemove);
    }

    \Tangerine365\lib\Audit\AuditLog::record('Certificates Download', [
        'summary' => 'Issued certificates downloaded as ZIP',
        'event_type' => 'certificate.downloaded',
        'category' => 'certificate',
        'resource' => \Tangerine365\lib\Audit\AuditLog::course($id_course > 0 ? $id_course : null),
        'context' => ['Certificates' => count($files), 'Format' => 'ZIP'],
    ]);

    sendFile('/tmp/', $zipName);
}

function send_certificate()
{
    require_once \Tangerine365\lib\Tangerine365::inc(_lms_ . '/lib/lib.certificate.php');
    require_once \Tangerine365\lib\Tangerine365::inc(_base_ . '/lib/lib.download.php');

    $id_certificate = importVar('certificate_id', true, 0);
    $id_course = importVar('course_id', true, 0);
    $id_user = importVar('user_id', true, 0);

    $certificate = new Certificate();

    // only certificates issued before the designer are a file on the server; the rest are drawn in the browser from the course's certificate list
    if (Certificate::legacyCertificateFile((int)$id_certificate, (int)$id_course, (int)$id_user) === null) {
        Util::jump_to('index.php?r=alms/course/list_certificate&id_certificate=' . (int)$id_certificate . '&id_course=' . (int)$id_course . '&of_platform=lms', '', 'lms');
    }

    $report_info = [];
    $report_info = $certificate->getInfoForCourseCertificate($id_course, $id_certificate, $id_user);
    $info_report = current($report_info);

    $file = $info_report[ASSIGN_CERT_FILE];
    $sendname = $info_report[ASSIGN_CERT_SENDNAME];

    \Tangerine365\lib\Audit\AuditLog::record('Certificate Download', [
        'summary' => 'Issued certificate downloaded',
        'event_type' => 'certificate.downloaded',
        'category' => 'certificate',
        'resource' => \Tangerine365\lib\Audit\AuditLog::resource('certificate', $id_certificate, $info_report[CERT_NAME] ?? null),
        'related' => [\Tangerine365\lib\Audit\AuditLog::user((int)$id_user), \Tangerine365\lib\Audit\AuditLog::course((int)$id_course)],
        'related_label' => 'User and course',
    ]);

    //recognize mime type
    $expFileName = explode('.', $file);
    $totPart = count($expFileName) - 1;

    //send file
    sendFile('/appLms/certificate/', $file, $expFileName[$totPart], $sendname);
}

function print_certificate()
{
    require_once \Tangerine365\lib\Tangerine365::inc(_lms_ . '/lib/lib.certificate.php');
    require_once \Tangerine365\lib\Tangerine365::inc(_base_ . '/lib/lib.download.php');

    $id_certificate = importVar('certificate_id', true, 0);
    $id_course = importVar('course_id', true, 0);
    $id_user = importVar('user_id', true, 0);

    $cert = new Certificate();

    $subs = $cert->getSubstitutionArray($id_user, $id_course, 0, $id_certificate);

    $cert->generate_certificate($id_certificate, $id_user, $id_course, $subs,true);
//    $cert->send_certificate($id_certificate, $id_user, $id_course, $subs, false, true);
}

function preview()
{
    checkPerm('view');

    require_once \Tangerine365\lib\Tangerine365::inc(_lms_ . '/lib/lib.certificate.php');

    $id_certificate = (int)importVar('id_certificate', true, 0);

    // the old HTML template with its [tags] left in, shown in the browser (it can be saved from there)
    list($name, $structure, $orientation, $bgimage) = sql_fetch_row(sql_query(
        'SELECT name, cert_structure, orientation, bgimage FROM %lms_certificate WHERE id_certificate = ' . $id_certificate
    )) ?: ['', '', 'P', ''];
    $pdf = (new Certificate())->show_certificate_preview((string)$structure, $orientation ?: 'P', $bgimage);

    while (ob_get_level() > 0) {
        ob_end_clean();
    }
    header('Content-Type: application/pdf');
    header('Content-Disposition: inline; filename="' . (preg_replace('/[^\w .-]+/u', '', (string)$name) ?: 'certificate') . ' (preview).pdf"');
    header('Content-Length: ' . strlen($pdf));
    echo $pdf;
    exit;
}

// the background image of an old HTML template, to reuse in the certificate designer
function download_background()
{
    checkPerm('view');

    require_once \Tangerine365\lib\Tangerine365::inc(_lms_ . '/lib/lib.certificate.php');
    require_once \Tangerine365\lib\Tangerine365::inc(_base_ . '/lib/lib.download.php');

    $id_certificate = (int)importVar('id_certificate', true, 0);

    $file = Certificate::backgroundImageFile($id_certificate);
    if ($file === null) {
        Util::jump_to('index.php?modname=certificate&op=certificate&of_platform=lms&result=err');
    }
    // stored as bgimage_{id}_{time}_{name}: send it as {name}
    sendFile(CERTIFICATE_PATH, $file, null, implode('_', array_slice(explode('_', $file), 3)) ?: $file);
}

function gen_zip_cert()
{
    require_once _base_ . '/' . _folder_lms_ . '/lib/lib.certificate.php';
    require_once _base_ . '/lib/lib.download.php';

    $str_rows = importVar('str_rows');

    $files = [];
    $zipName = date('YmdHis') . '_certs.zip';

    $filePath = _files_ . '/tmp/' . $zipName;

    $zip = new PclZip($filePath);

    $list_cert = explode(',', $str_rows);

    foreach ($list_cert as $certRow) {
        list($id_user, $id_certificate, $id_course) = explode('-', $certRow);

        $certificate = new Certificate();

        $report_info = $certificate->getInfoForCourseCertificate($id_course, $id_certificate, $id_user);

        $info_report = current($report_info);

        $file = $info_report[ASSIGN_CERT_FILE];
        if ($file === null) {
            continue;
        }

        $sendname = $info_report[ASSIGN_CERT_SENDNAME];
        $copyResult = copy(_files_ . '/appLms/certificate/' . $file, _files_ . '/tmp/' . $sendname);
        if ($copyResult) {
            $files[] = _files_ . '/tmp/' . $sendname;
        }
    }
    $zip->create($files, '', _files_ . '/tmp/');
    foreach ($files as $fileToRemove) {
        unlink($fileToRemove);
    }
    \Tangerine365\lib\Audit\AuditLog::record('Certificates Download', [
        'summary' => 'Issued certificates downloaded as ZIP',
        'event_type' => 'certificate.downloaded',
        'category' => 'certificate',
        'resource' => \Tangerine365\lib\Audit\AuditLog::resource('certificate', null, 'Issued certificates'),
        'context' => ['Certificates' => count($files), 'Format' => 'ZIP'],
    ]);
    sendFile(_files_ . '/tmp/', $zipName);
    unlink($filePath);
}


function certificateDispatch($op)
{
    // every action on one certificate (edit, save, delete, reports, preview...) only works on the current tenant's
    requireTenantAccess('%lms_certificate', 'id_certificate', Tangerine365\lib\Get::req('id_certificate', DOTY_INT, 0));

    if (isset($_POST['undo'])) {
        $op = 'certificate';
    }
    if (isset($_POST['undo_report'])) {
        $op = 'report_certificate';
    }
    if (isset($_POST['certificate_course_selection_back'])) {
        $op = 'report_certificate';
    }
    switch ($op) {
        case 'download_all':
            gen_zip_cert();
            break;
        case 'certificate':
            certificate();
            break;
        case 'addcertificate':
            showCertificateForm();
            break;
        case 'modcertificate':
            showCertificateForm(true);
            break;
        case 'savecertificate':
            savecertificate();
            break;
        case 'delcertificate':
            delcertificate();
            break;
        case 'elemcertificate':
            list_element_certificate();
            break;
        case 'report_certificate':
            report_certificate();
            break;
        case 'del_report_certificate':
            del_report_certificate();
            break;
        case 'del_gen_certificate':
            del_gen_certificate();
            break;
        case 'send_certificate':
            send_certificate();
            break;
        case 'send_zip_certificates':
            send_zip_certificates();
            break;
        case 'print_certificate':
            print_certificate();
            break;
        case 'preview':
            preview();
            break;
        case 'download_background':
            download_background();
            break;
        case 'save_certificate':
            savecertificateNew();
            break;
        default:
    }
}
