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

    $elementGroups = [
        'Design' => [
            ['tag' => '[text]', 'icon' => 'mdi-textbox', 'title' => 'Text',],
            ['tag' => '[image]', 'icon' => 'mdi-image', 'title' => 'Image',],
            ['tag' => '[shape]', 'icon' => 'mdi-shape-plus', 'title' => 'Shape',],
        ],

        'Date' => [
            ['tag' => '[today]', 'icon' => 'mdi-calendar-clock', 'title' => 'Certificate date',],
            ['tag' => '[year]', 'icon' => 'mdi-calendar-clock', 'title' => 'Certificate year',],
        ],

        'Student' => [
            ['tag' => '[display_name]', 'icon' => 'mdi-account', 'title' => 'Student Name',],
            [ 'tag' => '[username]', 'icon' => 'mdi-account-edit', 'title' => 'Username',],
            [ 'tag' => '[firstname]', 'icon' => 'mdi-account-circle', 'title' => 'First name',],
            [ 'tag' => '[lastname]', 'icon' => 'mdi-account-circle', 'title' => 'Last name',],
        ],

        'Meta Certificate' => [
            [ 'tag' => '[meta_assoc]', 'icon' => 'mdi-link-variant', 'title' => 'Meta assoc',],
            [ 'tag' => '[meta_complete]', 'icon' => 'mdi-check-circle-outline', 'title' => 'Meta complete',],
            [ 'tag' => '[meta_inscr]', 'icon' => 'mdi-clipboard-account-outline', 'title' => 'Meta inscr',],
            [ 'tag' => '[meta_access]', 'icon' => 'mdi-login-variant', 'title' => 'Meta access',],
            [ 'tag' => '[table_blended]', 'icon' => 'mdi-table', 'title' => 'Table blended',],
            [ 'tag' => '[table_course]', 'icon' => 'mdi-table-large', 'title' => 'Table of courses completed',],
        ],
    ];

    $code = $metacert['code'] ?? '';
    $name = $metacert['name'] ?? '';
    $description = $metacert['description'] ?? '';
    $cert_structure = $metacert['cert_structure'] ?? '';
    $user_release = $metacert['user_release'] ?? 1;

    $html = '';

    $html .= '
            <div class="tangerine-certificate-header">
                <div class="tangerine-certificate-header__back">
                    <a href="index.php?r=alms/aggregatedcertificate/show" class="tangerine-back-link" id="backBtn" title="Back"><i data-lucide="chevron-left"></i> </a>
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
                        <div class="tab-pane tangerine-certificate-controls__content-elements active" id="control-sidebar-element-tab">';
                            foreach ($elementGroups as $section => $items) {
                                $html .= '
                                    <div class="tangerine-certificate-section_title">
                                        ' . $section . '
                                    </div>
                                ';

                                foreach ($items as $item) {
                                    $html .= '
                                    <div class="tangerine-certificate-controls__item" data-tag="' . $item['tag'] . '">
                                        <span class="tangerine-certificate-controls__item-icon mdi ' . $item['icon'] . '"></span>
                                        <span class="tangerine-certificate-controls__item-title">  ' . $item['title'] . ' </span>
                                        <button class="tangerine-certificate-controls__item-add"> Add </button>
                                    </div>';
                                }
                            }

                            $html .= '
                        </div>
                        <div class="tab-pane tangerine-certificate-controls__content-backgrounds" id="control-sidebar-properties-tab">
                            <div class="tangerine-certificate-section_title">Certificate Properties</div>';
                            $html .= $form->openForm('certificate-properties-form', 'index.php?r=alms/' . $controller_name . '/saveMetaDataNew');

                            $html .= '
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
                                </div>';
                            $html .= $form->closeForm();
                            $html .= '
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
            </div>';

        cout($html);

        if (!$load) {
            cout('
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
                </div>
            ');
        }

