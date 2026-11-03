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

switch ($step) {
    //step 1 : choose file and reading options
    case 1:
        echo getContentHeader(Lang::t('_ORG_CHART_IMPORT_USERS', 'organization_chart'), [
            ['label' => Lang::t('_USER_MANAGEMENT', 'admin_directory'), 'url' => 'index.php?r=' . $this->link . '/show'],
            ['label' => Lang::t('_ORG_CHART_IMPORT_USERS', 'organization_chart')]
        ]);

        echo '<div class="user-import-wrap">';

        // Stepper
        echo '
        <div class="import-stepper">
            <div class="step active">
                <span class="step-num">1</span>
                <span class="step-label">Select File</span>
            </div>
            <div class="step-line"></div>
            <div class="step">
                <span class="step-num">2</span>
                <span class="step-label">Map Fields & Options</span>
            </div>
            <div class="step-line"></div>
            <div class="step">
                <span class="step-num">3</span>
                <span class="step-label">Complete</span>
            </div>
        </div>';

        echo '<div class="import-card">';

        echo Form::openForm('directory_importgroupuser', 'index.php?r=' . $this->link . '/importusers', false, false, 'multipart/form-data');
        echo Form::getHidden('id', 'id', $id_org);
        echo Form::getHidden('step', 'step', 2);
        echo Form::openElementSpace();

        // Download Sample CSV
        echo '<div class="mb-4 d-flex justify-content-between align-items-center flex-wrap gap-2">';
        echo '<div><h4 class="m-0 text-dark font-weight-700">' . Lang::t('_ASSIGN_USERS', 'admin_directory') . '</h4></div>';
        echo '<a href="index.php?r=' . $this->link . '/downloadsamplecsv" class="forma-button btn-sm"><i data-lucide="download" class="mr-1"></i> Download sample CSV</a>';
        echo '</div>';

        // File selector
        echo '
        <div class="file-upload-container" onclick="document.getElementById(\'file_import\').click();">
            <span class="file-upload-icon"><i data-lucide="file-spreadsheet"></i></span>
            <div class="file-upload-text">Choose CSV File to Import</div>
            <div class="file-upload-subtext">Click here to select your <strong>.csv</strong> file.</div>
        </div>';

        echo '<div style="display:none;">';
        echo Form::getFilefield2(Lang::t('_GROUP_USER_IMPORT_FILE', 'admin_directory'), 'file_import', 'file_import', '', '', 'accept=".csv"');
        echo '</div>';

        echo '<div class="form-grid">';

        // Card 1: Separators
        echo '<div class="form-group-card">';
        echo '<div class="form-section-title"><i data-lucide="columns-3"></i> ' . Lang::t('_GROUP_USER_IMPORT_SEPARATOR', 'admin_directory') . '</div>';
        echo Form::getRadioSet('', 'import_separator', 'import_separator', [
            Lang::t('_AUTODETECT', 'standard') => 'auto',
            '<b>,</b>' => 'comma',
            '<b>;</b>' => 'dotcomma',
            Lang::t('_MANUAL', 'standard') . ':&nbsp;' . Form::getInputTextfield('', 'import_separator_manual', 'import_separator_manual', '', '', 255) => 'manual',
        ], 'auto');
        echo '</div>';

        // Card 2: Options & Charset
        echo '<div class="form-group-card">';
        echo '<div class="form-section-title"><i data-lucide="settings"></i> Options</div>';
        echo Form::getCheckbox(Lang::t('_GROUP_USER_IMPORT_HEADER', 'admin_directory'), 'import_first_row_header', 'import_first_row_header', 'true', true);
        echo '<div class="mt-4">';
        echo Form::getTextfield(Lang::t('_GROUP_USER_IMPORT_CHARSET', 'admin_directory'), 'import_charset', 'import_charset', 20, 'UTF-8');
        echo '</div>';
        echo '</div>';

        echo '</div>'; // form-grid

        echo Form::closeElementSpace();
        echo Form::openButtonSpace();
        echo Form::getButton('import_groupuser_2', 'import_groupuser_2', Lang::t('_NEXT', 'standard'), 'btn-sm forma-button');
        echo '&nbsp;';
        echo Form::getButton('import_groupcancel', 'import_groupcancel', Lang::t('_UNDO', 'standard'), 'btn-sm forma-button forma-button-v1');
        echo Form::closeButtonSpace();
        echo Form::closeForm();

        echo '</div>'; // import-card
        echo '</div>'; // user-import-wrap

        // JavaScript to bind drag-and-drop feedback
        echo '
        <script type="text/javascript">
            $(function() {
                var fileInput = document.getElementById("file_import");
                var uploadBox = document.querySelector(".file-upload-container");
                if (fileInput && uploadBox) {
                    fileInput.addEventListener("change", function() {
                        if (fileInput.files.length > 0) {
                            uploadBox.querySelector(".file-upload-text").textContent = "Selected: " + fileInput.files[0].name;
                            uploadBox.querySelector(".file-upload-subtext").textContent = "Click again to change file.";
                            uploadBox.style.borderColor = "var(--color-primary)";
                            uploadBox.style.backgroundColor = "#f1f6ff";
                        }
                    });
                }
            });
        </script>';

     break;

    //step 2 : set columns
    case 2:
        echo getContentHeader(Lang::t('_ORG_CHART_IMPORT_USERS', 'organization_chart'), [
            ['label' => Lang::t('_USER_MANAGEMENT', 'admin_directory'), 'url' => 'index.php?r=' . $this->link . '/show'],
            ['label' => Lang::t('_ORG_CHART_IMPORT_USERS', 'organization_chart')]
        ]);

        // Check if the user admin has reached the max number of users he can create
        $reached_max_user_created = false;
        if (\Tangerine365\lib\Tangerine365User::getCurrentUser()->getUserLevelId() != ADMIN_GROUP_GODADMIN) {
            $admin_pref = new AdminPreference();
            $pref = $admin_pref->getAdminRules(\Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt());
            if ($pref['admin_rules.limit_user_insert'] == 'on') {
                $user_pref = new UserPreferences(\Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt());
                if (($user_pref->getPreference('user_created_count') + $tot_row) > $pref['admin_rules.max_user_insert']) {
                    echo UIFeedback::perror(Lang::t('_USER_CREATED_MAX_REACHED', 'admin_directory'));
                    $reached_max_user_created = true;
                }
            }
        }

        // Check if the client license has reached the max number of users it can create
        if(!isSpecialUser()){
            $pg = new PluginManager('licmgr');
            if ($pg::is_plugin_active("LicenseManager")) {
                $exceedMaxUser = $pg->run('hasExceededMaxAllowedUsers')['LicenseManager'];
                if($exceedMaxUser){
                    echo UIFeedback::perror('You have exceeded the number of registered users allowed for your license');
                    $reached_max_user_created = true;
                }
            }
        }

        echo '<div class="user-import-wrap">';

        // Stepper
        echo '
        <div class="import-stepper">
            <div class="step completed">
                <span class="step-num">1</span>
                <span class="step-label">Select File</span>
            </div>
            <div class="step-line filled"></div>
            <div class="step active">
                <span class="step-num">2</span>
                <span class="step-label">Map Fields & Options</span>
            </div>
            <div class="step-line"></div>
            <div class="step">
                <span class="step-num">3</span>
                <span class="step-label">Complete</span>
            </div>
        </div>';

        echo '<div class="import-card">';

        echo Form::openForm('directory_importgroupuser', 'index.php?r=' . $this->link . '/importusers', false, false, 'multipart/form-data');
        echo Form::openElementSpace();
        echo Form::getHidden('id', 'id', $id_org);
        echo Form::getHidden('step', 'step', 3);

        echo '<div class="form-grid">';

        // Card 1: Org & Alerts
        echo '<div class="form-group-card">';
        echo '<div class="form-section-title"><i data-lucide="network"></i> Destinations</div>';
        echo Form::getCheckbox(Lang::t('_SEND_NEW_CREDENTIALS_ALERT', 'user_managment'), 'send_alert', 'send_alert', 1);
        echo '<div class="mt-4">';
        echo Form::getDropdown(Lang::t('_DIRECTORY_MEMBERTYPETREE', 'admin_directory'), 'id', 'id', $orgchart_list, $id_org);
        echo '</div>';
        echo '</div>';

        // Card 2: Action Policy
        echo '<div class="form-group-card">';
        echo '<div class="form-section-title"><i data-lucide="user-round-pen"></i> ' . Lang::t('_ACTION_ON_USERS', 'user_managment') . '</div>';
        echo Form::getRadioSet('',
            'action_on_users',
            'action_on_users',
            [
                Lang::t('_CREATE_AND_UPDATE', 'user_managment') => 'create_and_update',
                Lang::t('_ONLY_CREATE', 'user_managment') => 'only_create',
                Lang::t('_ONLY_UPDATE', 'user_managment') => 'only_update',
            ],
            'only_create'
        );
        echo '</div>';

        // Card 3: Passwords
        echo '<div class="form-group-card">';
        echo '<div class="form-section-title"><i data-lucide="key"></i> Passwords</div>';
        echo Form::getRadioSet(Lang::t('_FORCE_PASSWORD_CHANGE', 'admin_directory'),
            'pwd_force_change_policy',
            'pwd_force_change_policy',
            [
                Lang::t('_NO', 'standard') => 'false',
                Lang::t('_YES', 'standard') => 'true',
                Lang::t('_SERVERINFO', 'configuration') => 'by_setting',
            ],
            'false'
        );
        echo '<div class="mt-4">';
        echo Form::getRadioSet(Lang::t('_SET_PASSWORD', 'user_managment'),
            'set_password',
            'set_password',
            [
                Lang::t('_FROM_FILE', 'user_managment') => 'from_file',
                Lang::t('_INSERT_ALL', 'user_managment') => 'insert_all',
            ],
            'from_file'
        );
        echo '</div>';
        echo '<div class="mt-4">';
        echo Form::getRadioSet(Lang::t('_PASSWORD_TO_INSERT', 'user_managment'),
            'password_to_insert',
            'password_to_insert',
            [
                Lang::t('_AUTOMATIC_PASSWORD', 'user_managment') => 'use_automatic_password',
                Lang::t('_MANUAL_PASSWORD', 'user_managment') . ': ' . Form::getInputTextfield('', 'manual_password', 'manual_password', '', '', 50) => 'use_manual_password',
            ],
            'use_automatic_password'
        );
        echo '</div>';
        echo '</div>';

        echo '</div>'; // form-grid

        // Column Mapping
        echo '<div class="form-section-title mt-5"><i data-lucide="signpost"></i> ' . Lang::t('_IMPORT_MAP', 'organization_chart') . '</div>';
        echo '<div class="uimap-container mb-4">';
        echo $UIMap;
        echo '</div>';

        echo Form::getHidden('filename', 'filename', $filename);
        echo Form::getHidden('import_first_row_header', 'import_first_row_header', ($first_row_header ? 'true' : 'false'));
        echo Form::getHidden('import_separator', 'import_separator', $separator);
        echo Form::getHidden('import_charset', 'import_charset', $import_charset);

        echo Form::closeElementSpace();
        echo Form::openButtonSpace();
        echo Form::getButton('next_importusers_3', 'next_importusers_3', Lang::t('_NEXT', 'standard'), 'btn-sm forma-button', ($reached_max_user_created ? 'disabled' : ''));
        echo '&nbsp;';
        echo Form::getButton('import_groupcancel', 'import_groupcancel', Lang::t('_UNDO', 'standard'), 'btn-sm forma-button forma-button-v1');
        echo Form::closeButtonSpace();

        echo Form::closeForm();
        echo '</div>'; // import-card
        echo '</div>'; // user-import-wrap

        echo '
        <script type="text/javascript">
            $(function () {
                $( "#directory_importgroupuser" ).submit(function( event ) {
                    if ($("#send_alert").is(":not(:checked)") && $("input[name=set_password]:checked", "#directory_importgroupuser").val() == "insert_all"){
                        if (confirm("' . Lang::t('_SEND_NEW_CREDENTIALS_ALERT', 'user_managment') . '?")) {
                            $("#send_alert").prop( "checked", true );
                        } else {
                            $("#send_alert").prop( "checked", false );
                        }
                    }
                });
            });
        </script> ';

     break;

    //step 3 : do the import
    case 3:
        echo getContentHeader(Lang::t('_ORG_CHART_IMPORT_USERS', 'organization_chart'), [
            ['label' => Lang::t('_USER_MANAGEMENT', 'admin_directory'), 'url' => 'index.php?r=' . $this->link . '/show'],
            ['label' => Lang::t('_ORG_CHART_IMPORT_USERS', 'organization_chart')]
        ]);

        echo '<div class="user-import-wrap">';

        // Stepper
        echo '
        <div class="import-stepper">
            <div class="step completed">
                <span class="step-num">1</span>
                <span class="step-label">Select File</span>
            </div>
            <div class="step-line filled"></div>
            <div class="step completed">
                <span class="step-num">2</span>
                <span class="step-label">Map Fields & Options</span>
            </div>
            <div class="step-line filled"></div>
            <div class="step active completed">
                <span class="step-num">3</span>
                <span class="step-label">Complete</span>
            </div>
        </div>';

        echo '<div class="import-card">';

        // Metrics Summary Card
        $has_errors = (count($results) > 1);
        $imported_count = ($first_row_header ? $results[0] - 1 : $results[0]);
        if ($imported_count < 0) {
            $imported_count = 0;
        }

        echo '<div class="metrics-grid">';

        // Success Card
        echo '
        <div class="summary-metric-card success-card">
            <span class="summary-metric-icon">
                <i data-lucide="circle-check"></i>
            </span>
            <div>
                <div class="summary-metric-value">' . $imported_count . '</div>
                <div class="summary-metric-label">Users Successfully Processed</div>
            </div>
        </div>';

        echo '</div>';

        if ($has_errors) {
            echo '
            <div class="error-log-card">
                <div class="error-log-header">
                    <i data-lucide="bug" class="mr-2"></i> ' . Lang::t('_ERRORS', 'admin_directory') . ' (' . (count($results) - 1) . ')
                </div>
                <div class="error-table-container">';
            echo $table;
            echo '
                </div>
            </div>';
        } else {
            echo '
            <div class="alert alert-success my-4 d-flex align-items-center gap-3" style="border: none !important;">
                <i data-lucide="thumbs-up" class="lucide-2x text-success mr-3"></i>
                <div>
                    <h5 class="alert-heading text-success mb-1"><strong>Import Completed!</strong></h5>
                    <p class="m-0 text-success">All users from the CSV file have been successfully imported with zero errors.</p>
                </div>
            </div>';
        }

        echo '<div class="d-flex justify-content-between align-items-center mt-5">';
        echo $backUi;
        echo '</div>';

        echo '</div>'; // import-card
        echo '</div>'; // user-import-wrap

     break;
}
