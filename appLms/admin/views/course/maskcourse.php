<?php
$title = ($id_course === false
    ? Lang::t('_NEW_COURSE', 'course')
    : Lang::t('_MOD', 'course') . ': ' . ($course['code'] !== '' ? '[' . $course['code'] . '] ' : '') . $course['name']);

echo getContentHeader($title, [
    ['label' => Lang::t('_COURSE', 'course'), 'url' => 'index.php?r=' . $base_link_course . '/show'],
    ['label' => $title]
]);

//TODO: EVT_OBJECT (§)
//$event = new \appLms\Events\Lms\CourseCreateAndUpdateEvent($id_course);
//$event->setPostData($course);

$htmlData = '';

?>

<div class="std_block">
    <?php
    $session = \FormaLms\lib\Session\SessionManager::getInstance()->getSession();

    // Section card markup (styles at the bottom of this view, scoped to .t365-cf)
    $openCard = function ($icon, $title, $desc, $modifier = '') {
        return '<section class="t365-cf-card' . ($modifier ? ' ' . $modifier : '') . '">'
            . '<header class="t365-cf-card__head">'
            . '<span class="t365-cf-card__icon" aria-hidden="true"><i data-lucide="' . $icon . '"></i></span>'
            . '<div><h2 class="t365-cf-card__title">' . $title . '</h2>'
            . '<p class="t365-cf-card__desc">' . $desc . '</p></div>'
            . '</header><div class="t365-cf-card__body">';
    };
    $closeCard = '</div></section>';

    // Documents upload: one file control (same field/checkbox/hidden names Form::getExtendedFileField used)
    $docPath = '/appLms/' . trim(FormaLms\lib\Get::sett('pathcourse'), '/\\') . '/';
    $docMaxMb = min(iniSizeToMb(ini_get('post_max_size')), iniSizeToMb(ini_get('upload_max_filesize')));
    $docField = function ($label, $id, $stored, $exts) use ($docPath, $docMaxMb) {
        $esc = fn($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
        $name = $meta = '';
        $thumb = '<span class="t365-doc__ph" data-doc-ph><i data-lucide="image-off" aria-hidden="true"></i></span>';
        $empty = $stored === false || $stored === null || $stored === '';
        if (!$empty) {
            $name = preg_replace('/^(?:(?:\d+_)?' . preg_quote($id, '/') . '_\d+_\d+_)+/', '', basename($stored));
            $abs = _files_ . $docPath . basename($stored);
            if (is_file($abs)) {
                $ext = strtolower(pathinfo($abs, PATHINFO_EXTENSION));
                $meta = strtoupper($ext) . ' &bull; ' . round(filesize($abs) / 1024, 1) . ' KB';
                if (in_array($ext, ['jpg', 'jpeg', 'png', 'gif', 'webp'], true)) {
                    $dim = @getimagesize($abs);
                    if ($dim) {
                        $meta .= ' &bull; ' . (int) $dim[0] . ' &times; ' . (int) $dim[1];
                    }
                    $thumb = '<img src="' . $esc($GLOBALS['where_files_relative'] . $docPath . rawurlencode(basename($stored))) . '" alt="">';
                } else {
                    $thumb = '<span class="t365-doc__ph"><i data-lucide="file-text" aria-hidden="true"></i></span>';
                }
            } else {
                $meta = 'File not found on server';
            }
        }
        $btn = $empty ? 'Upload file' : 'Replace file';
        $out = '<div class="t365-doc" data-doc data-empty="' . ($empty ? '1' : '0') . '">'
            . '<h3 class="t365-doc__label">' . $label . '</h3>'
            . '<p class="t365-doc__hint">Accepted formats: ' . $esc($exts) . ' (Max. ' . (int) $docMaxMb . ' MB)</p>'
            . '<div class="t365-doc__box"><div class="t365-doc__thumb" data-doc-thumb>' . $thumb . '</div>'
            . '<div class="t365-doc__info">'
            . '<div class="t365-doc__name" data-doc-name title="' . $esc($name) . '">' . ($empty ? 'No file uploaded' : $esc($name)) . '</div>'
            . '<div class="t365-doc__meta" data-doc-meta>' . ($empty ? 'Nothing uploaded yet' : $meta) . '</div>'
            . '<input type="file" class="t365-doc__input" id="' . $id . '" name="' . $id . '"'
            . ($exts !== 'Any file type' ? ' accept=".jpg,.jpeg,.png"' : '') . '>'
            . '<label for="' . $id . '" class="t365-doc__btn"><i data-lucide="upload" aria-hidden="true"></i> <span data-doc-btn>' . $btn . '</span></label>'
            . '</div></div>';
        if (!$empty) {
            $out .= '<div class="t365-doc__del"><input type="checkbox" id="file_to_del_' . $id . '" name="file_to_del[' . $id . ']" value="' . $esc($stored) . '">'
                . '<label for="file_to_del_' . $id . '">' . Lang::t('_DELETE_FILE', 'standard', 'framework') . '</label></div>';
        }
        return $out . Form::getHidden('old_' . $id, 'old_' . $id, $stored) . '</div>';
    };

    // Category picker data. Create starts from the category selected in the course list tree,
    // edit from the course's own category; both post the chosen id as idCategory.
    $categories = $model->getCategoryForDropdown();
    $sel_category = (int) ($id_course === false ? $session->get('course_category')['filter_status']['id_category'] : $course['idCategory']);
    $sel_category_name = $id_course === false ? $name_category : trim(str_replace('&nbsp;', '', $categories[$sel_category] ?? ''));
    $lbl_change = Lang::t('_CHANGE', 'course', [], false, 'Change');
    $lbl_select_category = Lang::t('_SELECT_CATEGORY', 'course', [], false, 'Select category');

    $htmlData .= (Form::openForm('maskcourse_form', 'index.php?r=' . $base_link_course . '/' . ($id_course === false ? 'newcourse' : 'modcourse'), false, 'post', 'multipart/form-data')
        . Form::getHidden('id_course', 'id_course', $id_course)
        . Form::openElementSpace('form_elem t365-cf')
        . $openCard('book-open', 'Basic Information', 'Set the core details and description for the course.', 't365-cf-card--basic')
        . '<div class="t365-cf-cols t365-cf-cols--basic"><div class="t365-cf-col t365-cf-col--stack">'
        . '<div class="form_line_l t365-cf-category">'
        . '<p><label class="floating" for="t365-cf-category-name">' . Lang::t('_CATEGORY_SELECTED', 'course') . '</label></p>'
        . '<div class="t365-cf-category__row">'
        . '<input type="text" class="form-control textfield" id="t365-cf-category-name" value="' . htmlspecialchars($sel_category_name, ENT_QUOTES) . '" readonly>'
        . '<button type="button" class="t365-cf-btn t365-cf-btn--outline" id="t365-cf-category-change" aria-haspopup="dialog" aria-controls="t365-cf-catdlg">'
        . '<i data-lucide="folder-open" aria-hidden="true"></i> ' . $lbl_change . '</button>'
        . '</div>'
        . Form::getHidden('idCategory', 'idCategory', $sel_category)
        . '</div>'
        . Form::getTextfield(Lang::t('_CODE', 'course'), 'course_code', 'course_code', '10', $course['code'], '', '<small class="t365-cf-help">Maximum of 10 alphanumeric characters</small>', '', 'required')
        . Form::getTextfield(Lang::t('_COURSE_NAME', 'course'), 'course_name', 'course_name', '70', stripslashes($course['name']), '', '<small class="t365-cf-help">Maximum of 70 characters</small>', '', 'required'));

    if ($course['course_type'] == 'classroom' && $has_editions_or_classrooms) {
        //this is a classroom course with editions
        $htmlData .= (Form::getLineBox(Lang::t('_COURSE_TYPE', 'course'), $course_type['classroom'])
            . Form::getHidden('course_type', 'course_type', 'classroom'));
    } elseif ($course['course_edition'] > 0 && $has_editions_or_classrooms) {
        //this is a classroom course with editions
        $htmlData .= (Form::getLineBox(Lang::t('_COURSE_TYPE', 'course'), $course_type['edition'])
            . Form::getHidden('course_type', 'course_type', 'edition'));
    } else {
        //echo Form::getDropdown(Lang::t('_COURSE_TYPE', 'course'), 'course_type', 'course_type', $course_type, $course['course_type']);
        $htmlData .= (Form::getDropdown(Lang::t('_COURSE_TYPE', 'course'), 'course_type', 'course_type', $course_type, $id_course === false ? 'elearning' : $course['course_type']));
    }
    $htmlData .= Form::getDropdown(Lang::t('_STATUS', 'course'), 'course_status', 'course_status', $status, $course['status'])
        . Form::getCheckbox(Lang::t('_DIRECT_PLAY', 'course'), 'direct_play', 'direct_play', '1', $course['direct_play'] == 1)
        . Form::getCheckbox('Enable For Course Recommendation', 'enable_recommendation', 'enable_recommendation', '1', $course['enable_recommendation'] == 1);

    if (isSuperAdmin() && isCloudInstance()) {
        $htmlData .= Form::getCheckbox('Make a default course for new tenants', 'is_default_course', 'is_default_course', '1', $course['is_default_course'] == 1);

        $displayStyle = $course['is_default_course'] == 1 ? '' : 'style="display:none;"';
        $htmlData .= '<div id="existingTenantsWrapper" class="ms-3" ' . $displayStyle . '>';
        $htmlData .= Form::getCheckbox('Also apply to existing tenants', 'applyToExistingTenants', 'applyToExistingTenants', '1', $course['applyToExistingTenants'] == 1);
        $htmlData .= '</div>';
    }

    // hiding the "show results" option - is not used (missing functions)
        //. Form::getCheckbox(Lang::t('_SHOW_RESULTS', 'course'), 'show_result', 'show_result', '1', $course['show_result'] == 1)
    $htmlData .= ($id_course !== false && $course['course_type'] != 'elearning' ? Form::getCheckbox(Lang::t('_CASCADE_MOD_ON_EDITION', 'course'), 'cascade_on_ed', 'cascade_on_ed', 1) : '')
        . '</div><div class="t365-cf-col t365-cf-col--stack">'
        . Form::getSimpleTextarea(Lang::t('_COURSE_BOX_DESCRIPTION', 'course'), 'course_box_descr', 'course_box_descr', $course['box_description'], 'form_line_l t365-cf-boxdescr', false, false, 3, 22,
            '<span class="t365-cf-counter" aria-live="polite"><span id="t365-cf-box-count">' . mb_strlen((string) $course['box_description']) . '</span>/120</span>', 120)
        . Form::getTextarea(Lang::t('_DESCRIPTION', 'course'), 'course_descr', 'course_descr', $course['description'])
        . '</div></div>'
        . $closeCard
        //-----------------------MISCELLANEOUS ---------------------------
        . $openCard('settings', Lang::t('_DETAILS', 'course'), 'Configure general course settings and properties.')
        . '<div class="t365-cf-grid">'
        //-where-show-course----------------------------------------------
        . ($id_course === false ? Form::getDropdown(Lang::t('_COURSE_MENU_TO_ASSIGN', 'course'), 'selected_menu', 'selected_menu', $menu_custom, $sel_custom) : '')
        . Form::getDropdown(Lang::t('_COURSE_LANG_METHOD', 'course'), 'course_lang', 'course_lang', $array_lang, array_search($course['lang_code'], $array_lang))
        . Form::getDropdown(Lang::t('_DIFFICULTY', 'course'), 'course_difficult', 'course_difficult', $difficult_lang, $course['difficult'])
        . Form::getTextfield(Lang::t('_CREDITS', 'course'), 'credits', 'credits', '50', $course['credits'])
        . Form::getDropdown(Lang::t('_LABELS', 'label'), 'label', 'label', $label_model->getLabelFromDropdown(true), ($id_course === false ? false : $label_model->getCourseLabel($course['idCourse'])));
    //. (!$classroom ? Form::getCheckbox(Lang::t('_COURSE_EDITION', 'course'), 'course_edition_yes', 'course_edition', 1, $course['course_edition'] == 1) : '' )
    //. Form::getCloseCombo()

    $htmlData .= '</div>' . $closeCard;

    $htmlData .= ('<div class="t365-cf-row">'
        . $openCard('users', Lang::t('_COURSE_SUBSCRIPTION', 'course'), 'Manage enrollment and subscription settings.')
        //-----------------------COURSE SUBSCRIPTION ---------------------
        . Form::getOpenCombo(Lang::t('_COURSE_SUBSRIBE', 'course'))
        . Form::getRadio(Lang::t('_COURSE_S_GODADMIN', 'course'), 'course_subs_godadmin', 'course_subs', '0', $course['subscribe_method'] == 0)
        . Form::getRadio(Lang::t('_COURSE_S_MODERATE', 'course'), 'course_subs_moderate', 'course_subs', '1', $course['subscribe_method'] == 1)
        . Form::getRadio(Lang::t('_COURSE_S_FREE', 'course'), 'course_subs_free', 'course_subs', '2', $course['subscribe_method'] == 2)
        . Form::getCloseCombo()

        . Form::getOpenCombo(Lang::t('_USER_CAN_SUBSCRIBE', 'course'))
        . Form::getRadio(Lang::t('_SUBSCRIPTION_CLOSED', 'course'), 'subscription_closed', 'can_subscribe', '0', $course['can_subscribe'] == 0)
        . Form::getRadio(Lang::t('_SUBSCRIPTION_OPEN', 'course'), 'subscription_open', 'can_subscribe', '1', $course['can_subscribe'] == 1)
        . Form::getRadio(Lang::t('_SUBSCRIPTION_IN_PERIOD', 'course') . ':', 'subscription_period', 'can_subscribe', '2', $course['can_subscribe'] == 2)
        . Form::getCloseCombo()

        . '<div class="t365-cf-sub">'
        . Form::getLineDateLocalField(Lang::t('_SUBSCRIPTION_DATE_BEGIN', 'course') . ':', 'sub_start_date', 'sub_start_date', Format::dbToPicker($course['sub_start_date'],'date'))
        . Form::getLineDateLocalField(Lang::t('_SUBSCRIPTION_DATE_END', 'course') . ':', 'sub_end_date', 'sub_end_date', Format::dbToPicker($course['sub_end_date'],'date'))
        . '</div>'

        . Form::getBreakRow()
        . Form::getOpenCombo(Lang::t('_USER_CAN_UNSUBSCRIBE', 'course'))
        . Form::getRadio(Lang::t('_COURSE_S_GODADMIN', 'course'), 'no_user_unsubscription', 'auto_unsubscribe', '0', $course['auto_unsubscribe'] == 0)
        . Form::getRadio(Lang::t('_COURSE_S_MODERATE', 'course'), 'moderated_user_unsubscription', 'auto_unsubscribe', '1', $course['auto_unsubscribe'] == 1)
        . Form::getRadio(Lang::t('_COURSE_S_FREE', 'course'), 'yes_user_unsubscription', 'auto_unsubscribe', '2', $course['auto_unsubscribe'] == 2)
        . Form::getCloseCombo()
        . Form::getLineDateLocalField(Lang::t('_UNSUBSCRIBE_DATE_LIMIT', 'course'), 'unsubscribe_date_limit', 'unsubscribe_date_limit', $course['unsubscribe_date_limit'], false, false, '', '',
            Form::getInputCheckbox('use_unsubscribe_date_limit', 'use_unsubscribe_date_limit', 1, $use_unsubscribe_date_limit, '') . ' ')

        . Form::getBreakRow()
        . Form::getTextfield(Lang::t('_COURSE_AUTOREGISTRATION_CODE', 'course'), 'course_autoregistration_code', 'course_autoregistration_code', '255', $course['autoregistration_code'])
        . Form::getCheckbox(Lang::t('_RANDOM_COURSE_AUTOREGISTRATION_CODE', 'course'), 'random_course_autoregistration_code', 'random_course_autoregistration_code', 0)
        // . Form::getBreakRow()
        // . Form::getCheckbox(Lang::t('_COURSE_SELL', 'course'), 'course_sell', 'course_sell', '1', $course['selling'] == 1)
        // . Form::getTextfield(Lang::t('_COURSE_PRIZE', 'course'), 'course_prize', 'course_prize', '11', $course['prize'])
        // . Form::getTextfield(Lang::t('_COURSE_ADVANCE', 'course'), 'advance', 'advance', '11', $course['advance'])
        . Form::getHidden('course_em', 'course_em', '0')

        . $closeCard

        //-display-mode----------------------------------------------------
        . $openCard('monitor', Lang::t('_COURSE_DISPLAY_MODE', 'course'), 'Control how the course is shown to users.')

        //-where-show-course----------------------------------------------
        . Form::getOpenCombo(Lang::t('_WHERE_SHOW_COURSE', 'course'))
        . Form::getRadio(Lang::t('_SC_EVERYWHERE', 'course'), 'course_show_rules_every', 'course_show_rules', '0', $course['show_rules'] == 0)
        . Form::getRadio(Lang::t('_SC_ONLY_IN', 'course'), 'course_show_rules_only_in', 'course_show_rules', '1', $course['show_rules'] == 1)
        . Form::getRadio(Lang::t('_SC_ONLYINSC_USER', 'course'), 'course_show_rules_onlyinsc_user', 'course_show_rules', '2', $course['show_rules'] == 2)
        . Form::getRadio('Nobody', 'course_show_rules_nobody', 'course_show_rules', '3', $course['show_rules'] == 3)
        . Form::getCloseCombo()

        //-what-show------------------------------------------------------
        . Form::getOpenCombo(Lang::t('_WHAT_SHOW', 'course'))
        . Form::getCheckbox(Lang::t('_SHOW_PROGRESS', 'course'), 'course_progress', 'course_progress', '1', $course['show_progress'] == 1)
        . Form::getCheckbox(Lang::t('_SHOW_TIME', 'course'), 'course_time', 'course_time', '1', $course['show_time'] == 1)
        . Form::getCheckbox(Lang::t('_SHOW_ADVANCED_INFO', 'course'), 'course_advanced', 'course_advanced', '1', $course['show_extra_info'] == 1)
        . Form::getCloseCombo()
        . Form::getDropdown(Lang::t('_SHOW_WHOISONLINE', 'course'), 'show_who_online', 'show_who_online', $show_who_online, $course['show_who_online'])

        //-list-of-user---------------------------------------------------
        . Form::getOpenCombo(Lang::t('_SHOW_USER_OF_LEVEL', 'course')));

    foreach ($levels as $level => $level_name) {
        $htmlData .= (Form::getCheckbox($level_name, 'course_show_level_' . $level, 'course_show_level[' . $level . ']', $level, $course['level_show_user'] & (1 << $level)));
    }
    $htmlData .= (Form::getCloseCombo()
        . Form::getOpenCombo(Lang::t('_COURSE_STATUS_CANNOT_ENTER', 'course'))
        . Form::getCheckbox(Lang::t('_USER_STATUS_SUBS', 'course'), 'user_status_' . _CUS_SUBSCRIBED, 'user_status[' . _CUS_SUBSCRIBED . ']', _CUS_SUBSCRIBED,
            $course['userStatusOp'] & (1 << _CUS_SUBSCRIBED))
        . Form::getCheckbox(Lang::t('_USER_STATUS_BEGIN', 'course'), 'user_status_' . _CUS_BEGIN, 'user_status[' . _CUS_BEGIN . ']', _CUS_BEGIN,
            $course['userStatusOp'] & (1 << _CUS_BEGIN))
        . Form::getCheckbox(Lang::t('_USER_STATUS_END', 'course'), 'user_status_' . _CUS_END, 'user_status[' . _CUS_END . ']', _CUS_END,
            $course['userStatusOp'] & (1 << _CUS_END))
        . Form::getCheckbox(Lang::t('_USER_STATUS_SUSPEND', 'course'), 'user_status_' . _CUS_SUSPEND, 'user_status[' . _CUS_SUSPEND . ']', _CUS_SUSPEND,
            $course['userStatusOp'] & (1 << _CUS_SUSPEND))
        . Form::getCloseCombo()

        . $closeCard
        . '</div>'

        . '<div class="t365-cf-row">'
        . $openCard('calendar', Lang::t('_COURSE_TIME_OPTION', 'course'), 'Set the availability period and time limits.')
        . Form::getLineDateLocalField(Lang::t('_DATE_BEGIN', 'course'), 'course_date_begin', 'course_date_begin', Format::dbToPicker($course['date_begin'],'date'))
        . Form::getLineDateLocalField(Lang::t('_DATE_END', 'course'), 'course_date_end', 'course_date_end', Format::dbToPicker($course['date_end'],'date'))
        . Form::getLineBox(
            '<label for="hour_begin_hour">' . Lang::t('_HOUR_BEGIN', 'course') . '</label>',
            Form::getInputDropdown('dropdown_nw', 'hour_begin_hour', 'hour_begin[hour]', $hours, $hb_sel, '')
            . ' : '
            . Form::getInputDropdown('dropdown_nw', 'hour_begin_quarter', 'hour_begin[quarter]', $quarter, $qe_sel, '')
        )
        . Form::getLineBox(
            '<label for="hour_end_hour">' . Lang::t('_HOUR_END', 'course') . '</label>',
            Form::getInputDropdown('dropdown_nw', 'hour_end_hour', 'hour_end[hour]', $hours, $he_sel, '')
            . ' : '
            . Form::getInputDropdown('dropdown_nw', 'hour_end_quarter', 'hour_end[quarter]', $quarter, $qe_sel, '')
        )
        . Form::getTextfield(Lang::t('_DAY_OF_VALIDITY', 'course'), 'course_day_of', 'course_day_of', '10', $course['valid_time'])
        . Form::getTextfield(Lang::t('_MEDIUM_TIME', 'course'), 'course_medium_time', 'course_medium_time', '10', $course['mediumTime'])
        . Form::getCheckbox(Lang::t('_SEND_CALENDAR', 'course'), 'send_calendar', 'send_calendar', 1, $course['sendCalendar'])
        . $closeCard

        . $openCard('sliders-horizontal', Lang::t('_COURSE_SPECIAL_OPTION', 'course'), 'Additional limits and booking options.')
        . Form::getTextfield('Minimum subscriptions', 'min_num_subscribe', 'min_num_subscribe', '11', $course['min_num_subscribe'], '', '<small class="t365-cf-help">Enter 0 for unlimited</small>')
        . Form::getTextfield(Lang::t('_MAX_NUM_SUBSCRIBE', 'course'), 'max_num_subscribe', 'max_num_subscribe', '11', $course['max_num_subscribe'])
        . Form::getCheckbox(Lang::t('_ALLOW_OVERBOOKING', 'course'), 'allow_overbooking', 'allow_overbooking', '1', $course['allow_overbooking'] == 1)
        . Form::getTextfield(Lang::t('_COURSE_QUOTA', 'course'), 'course_quota', 'course_quota', '11', ($course['course_quota'] != COURSE_QUOTA_INHERIT ? $course['course_quota'] : 0))
        . Form::getCheckbox(Lang::t('_INHERIT_QUOTA', 'course'), 'inherit_quota', 'inherit_quota', '1', $course['course_quota'] == COURSE_QUOTA_INHERIT)
        . $closeCard
        . '</div>'

        . $openCard('paperclip', Lang::t('_DOCUMENT_UPLOAD', 'course'), 'Upload course logo and demo material.')
        . '<div class="t365-cf-cols t365-cf-cols--docs"><div class="t365-cf-col">'
        //. Form::getExtendedFilefield(Lang::t('_USER_MATERIAL', 'course'), 'course_user_material', 'course_user_material', $course["img_material"])
        //. Form::getExtendedFilefield(Lang::t('_OTHER_USER_MATERIAL', 'course'), 'course_otheruser_material', 'course_otheruser_material', $course["img_othermaterial"])
        // . Form::getTextfield(Lang::t('_SPONSOR_LINK', 'course'), 'course_sponsor_link', 'course_sponsor_link', '255', $course['linkSponsor'])
        // . Form::getExtendedFilefield(Lang::t('_PATHSPONSOR', 'configuration'), 'course_sponsor_logo', 'course_sponsor_logo', $course['imgSponsor'])
        . $docField(Lang::t('_COURSE_LOGO', 'course'), 'course_logo', $course['img_course'], 'JPG, JPEG, PNG')
        . '<div class="t365-doc__extra">' . Form::getCheckbox(Lang::t('_USE_LOGO_IN_COURSELIST', 'course'), 'use_logo_in_courselist', 'use_logo_in_courselist', 1, $course['use_logo_in_courselist']) . '</div>'
        . '</div><div class="t365-cf-col">'
        . $docField(Lang::t('_COURSE_DEMO', 'course'), 'course_demo', $course['course_demo'], 'Any file type')
        . '</div></div>'
        . $closeCard);

    // Visualizzazione CustomFields
    require_once _adm_ . '/lib/lib.customfield.php';
    $fman = new CustomFieldList();
    $fman->setFieldArea('COURSE');

    if ($fman->getNumberFieldbyArea() > 0) {
        $fields_mask = $fman->playFields($id_course);
        $htmlData .= ($openCard('settings-2', Lang::t('_CUSTOM_OPTIONS', 'course'), 'Additional fields configured for courses.')
            . $fields_mask
            . $closeCard);
    }

    //TODO: EVT_LAUNCH (&)
    //\appCore\Events\DispatcherManager::dispatch(\appLms\Events\Lms\CourseCreateAndUpdateEvent::EVENT_NAME_MASK, $event);

    $eventResult = Events::trigger('lms.course.mask.showing', ['idCourse' => $id_course, 'courseData' => $course, 'htmlData' => $htmlData]);
    $htmlData = $eventResult['htmlData'];

    $htmlData .= (Form::openButtonSpace('form_elem_button t365-cf-actions')
        . '<div class="t365-cf-actions__opts">'
        . ((($_REQUEST['r'] == 'alms/course/newcourse') || ($_REQUEST['r'] == 'alms/course/modcourse' && !$subscribed)) ? Form::getCheckbox(Lang::t('_AUTO_SUBSCRIPTION'), 'auto_subscription', 'auto_subscription', '1', true) : '')
        . '</div><div class="t365-cf-actions__btns">'
        . Form::getButton('save', 'save', Lang::t('_SAVE'), 'forma-button t365-cf-btn t365-cf-btn--primary')
        . Form::getButton('undo', 'undo', Lang::t('_UNDO'), 'forma-button t365-cf-btn t365-cf-btn--secondary', 'formnovalidate')
        . '</div>'
        . Form::closeButtonSpace()
        . Form::closeElementSpace());

    $htmlData .= (Form::closeForm());

    echo $htmlData;
    ?>
    <dialog class="t365-cf-catdlg" id="t365-cf-catdlg" aria-labelledby="t365-cf-catdlg-title">
        <form method="dialog" class="t365-cf-catdlg__box">
            <header class="t365-cf-catdlg__head">
                <h2 id="t365-cf-catdlg-title"><?= $lbl_select_category ?></h2>
                <button type="submit" value="cancel" class="t365-cf-catdlg__close" aria-label="<?= Lang::t('_UNDO') ?>"><i data-lucide="x" aria-hidden="true"></i></button>
            </header>
            <input type="search" class="form-control t365-cf-catdlg__search" id="t365-cf-catdlg-search" placeholder="<?= Lang::t('_SEARCH') ?>" aria-label="<?= Lang::t('_SEARCH') ?>">
            <ul class="t365-cf-catdlg__list" role="radiogroup" aria-labelledby="t365-cf-catdlg-title">
                <?php foreach ($categories as $cat_id => $cat_label) {
                    // getCategoryForDropdown indents each level with two &nbsp;
                    $depth = substr_count($cat_label, '&nbsp;&nbsp;');
                    $cat_name = trim(str_replace('&nbsp;', '', $cat_label)); ?>
                    <li style="--depth: <?= (int) $depth ?>">
                        <label>
                            <input type="radio" name="t365_cf_category" value="<?= (int) $cat_id ?>" data-name="<?= htmlspecialchars($cat_name, ENT_QUOTES) ?>">
                            <i data-lucide="<?= $cat_id == 0 ? 'house' : 'folder' ?>" aria-hidden="true"></i>
                            <span><?= htmlspecialchars($cat_name) ?></span>
                        </label>
                    </li>
                <?php } ?>
            </ul>
            <footer class="t365-cf-catdlg__foot">
                <button type="submit" value="cancel" class="t365-cf-btn t365-cf-btn--secondary"><?= Lang::t('_UNDO') ?></button>
                <button type="submit" value="confirm" class="t365-cf-btn t365-cf-btn--primary"><?= Lang::t('_SELECT') ?></button>
            </footer>
        </form>
    </dialog>
</div>
<script type="text/javascript">
    var D = YAHOO.util.Dom, E = YAHOO.util.Event;
    E.onDOMReady(function () {
        var c = D.get("use_unsubscribe_date_limit"), d = D.get("unsubscribe_date_limit");
        E.addListener("no_user_unsubscription", "click", function (e) {
            var checked = this.checked;
            c.disabled = checked;
            d.disabled = checked;
        });
        E.addListener("moderated_user_unsubscription", "click", function (e) {
            var checked = this.checked;
            c.disabled = !checked;
            d.disabled = !checked;
        });
        E.addListener("yes_user_unsubscription", "click", function (e) {
            var checked = this.checked;
            c.disabled = !checked;
            d.disabled = !checked;
        });
    });

    // Ignore repeat submits while the first one is in flight. Buttons are not disabled because
    // the controller reads the clicked button's name (save / undo) from POST. The loading overlay
    // is shown here rather than on click, so it no longer sticks when HTML5 validation fails.
    (function () {
        var form = document.getElementById("maskcourse_form"), submitting = false;
        if (!form) return;
        form.addEventListener("submit", function (e) {
            if (submitting) {
                e.preventDefault();
                return;
            }
            submitting = true;
            var isSave = e.submitter ? e.submitter.id === "save" : true;
            if (isSave && typeof showLoadingModal === "function") showLoadingModal("Processing please wait...");
            // another handler cancelled this submit: allow the user to retry
            setTimeout(function () {
                if (!e.defaultPrevented) return;
                submitting = false;
                if (isSave && typeof hideLoadingModal === "function") hideLoadingModal();
            }, 0);
        });
        window.addEventListener("pageshow", function () { submitting = false; });
    })();

    // Category picker: Change opens the dialog on the current category; only "Select" applies
    // the choice, so Cancel / Esc keep the previous idCategory.
    (function () {
        var dlg = document.getElementById("t365-cf-catdlg"),
            btn = document.getElementById("t365-cf-category-change"),
            idInput = document.getElementById("idCategory"),
            nameInput = document.getElementById("t365-cf-category-name"),
            search = document.getElementById("t365-cf-catdlg-search");
        if (!dlg || !btn || !idInput || typeof dlg.showModal !== "function") return;
        var radios = dlg.querySelectorAll('input[name="t365_cf_category"]');

        function filter(term) {
            term = term.trim().toLowerCase();
            radios.forEach(function (r) {
                r.closest("li").hidden = term !== "" && r.dataset.name.toLowerCase().indexOf(term) === -1;
            });
        }

        btn.addEventListener("click", function () {
            search.value = "";
            filter("");
            radios.forEach(function (r) {
                var current = r.value === idInput.value;
                r.checked = current;
                r.closest("li").classList.toggle("is-current", current);
            });
            dlg.returnValue = "";
            dlg.showModal();
            var checked = dlg.querySelector('input[name="t365_cf_category"]:checked');
            if (checked) checked.scrollIntoView({block: "nearest"});
            search.focus();
        });
        search.addEventListener("input", function () { filter(search.value); });
        // Enter in the search box would submit the dialog form as a confirm
        search.addEventListener("keydown", function (e) { if (e.key === "Enter") e.preventDefault(); });
        dlg.addEventListener("close", function () {
            var picked = dlg.querySelector('input[name="t365_cf_category"]:checked');
            if (dlg.returnValue === "confirm" && picked) {
                idInput.value = picked.value;
                nameInput.value = picked.dataset.name;
            }
            btn.focus();
        });
    })();

    // Course box description counter (bottom-right of the textarea)
    (function () {
        var box = document.getElementById("course_box_descr"), out = document.getElementById("t365-cf-box-count");
        if (!box || !out) return;
        box.addEventListener("input", function () {
            out.textContent = box.value.length;
            out.parentNode.classList.toggle("is-over", box.value.length > 120);
        });
    })();

    // Description editor: TinyMCE is initialised globally at 250px, which leaves little writing
    // room here. Grow this one editor so its editable area is at least 350px and keep that as
    // the resize minimum. Other pages keep the global setting.
    (function () {
        var EDIT_MIN = 350;
        function grow(ed) {
            if (ed.id !== "course_descr") return;
            var box = ed.getContainer(), area = box && box.querySelector(".tox-edit-area");
            if (!area) return;
            var chrome = box.offsetHeight - area.offsetHeight;
            if (area.offsetHeight < EDIT_MIN) box.style.height = (chrome + EDIT_MIN) + "px";
            ed.settings.min_height = chrome + EDIT_MIN;
        }
        function hook() {
            if (typeof tinymce === "undefined") return;
            var ed = tinymce.get("course_descr");
            if (ed) {
                if (ed.initialized) grow(ed); else ed.on("init", function () { grow(ed); });
            }
            tinymce.on("AddEditor", function (e) { e.editor.on("init", function () { grow(e.editor); }); });
        }
        if (document.readyState === "loading") document.addEventListener("DOMContentLoaded", hook); else hook();
    })();

    document.addEventListener("DOMContentLoaded", function () {
        const defaultCourseCheckbox = document.getElementById("is_default_course");
        const tenantsWrapper = document.getElementById("existingTenantsWrapper");

        if (defaultCourseCheckbox && tenantsWrapper) {
            defaultCourseCheckbox.addEventListener("change", function () {
                tenantsWrapper.style.display = this.checked ? "block" : "none";
            });
        }
    });

    // Documents upload: preview a newly picked file before saving
    (function () {
        document.querySelectorAll('[data-doc]').forEach(function (doc) {
            var input = doc.querySelector('input[type="file"]'),
                thumb = doc.querySelector('[data-doc-thumb]'),
                nameEl = doc.querySelector('[data-doc-name]'),
                metaEl = doc.querySelector('[data-doc-meta]'),
                btn = doc.querySelector('[data-doc-btn]'),
                del = doc.querySelector('.t365-doc__del input'),
                orig = { t: thumb.innerHTML, n: nameEl.textContent, nt: nameEl.title, m: metaEl.innerHTML, b: btn.textContent },
                url = null;
            function fmt(f) { return f.name.split('.').pop().toUpperCase() + ' \u2022 ' + (f.size / 1024).toFixed(1) + ' KB'; }
            input.addEventListener('change', function () {
                if (url) { URL.revokeObjectURL(url); url = null; }
                var f = input.files && input.files[0];
                doc.classList.toggle('is-new', !!f);
                if (!f) { thumb.innerHTML = orig.t; nameEl.textContent = orig.n; nameEl.title = orig.nt; metaEl.innerHTML = orig.m; btn.textContent = orig.b; return; }
                nameEl.textContent = nameEl.title = f.name;
                metaEl.textContent = fmt(f) + ' \u2022 selected, not saved yet';
                btn.textContent = 'Replace file';
                if (/^image\/(jpeg|png|gif|webp)$/.test(f.type)) {
                    url = URL.createObjectURL(f);
                    var img = new Image();
                    img.onload = function () { metaEl.textContent = fmt(f) + ' \u2022 ' + img.naturalWidth + ' \u00d7 ' + img.naturalHeight + ' \u2022 not saved yet'; };
                    img.src = url; img.alt = '';
                    thumb.innerHTML = ''; thumb.appendChild(img);
                } else {
                    thumb.innerHTML = '<span class="t365-doc__ph"><i data-lucide="file-text" aria-hidden="true"></i></span>';
                    if (window.lucide) { lucide.createIcons(); }
                }
            });
            if (del) { del.addEventListener('change', function () { doc.classList.toggle('is-deleting', del.checked); }); }
        });
    })();
</script>
<style>
    /* Course create/edit form (maskcourse). Everything is scoped to .t365-cf. */
    .t365-cf, .t365-cf-catdlg {
        --cf-primary: var(--color-primary, #2e5a27);
        --cf-title: var(--theme-primary-text, var(--cf-primary));
        --cf-surface: var(--theme-surface, #fff);
        --cf-muted-bg: var(--theme-surface-muted, #f5f6f8);
        --cf-border: var(--theme-border, #e5e7eb);
        --cf-text: var(--theme-text, #323338);
        --cf-heading: var(--theme-heading, #212529);
        --cf-muted: var(--theme-text-muted, #6b7280);
        --cf-control: var(--theme-control, #fff);
        --cf-control-text: var(--theme-control-text, #323338);
        --cf-shadow: var(--theme-shadow, rgba(0, 0, 0, .12));
        --cf-focus: color-mix(in srgb, var(--cf-primary) 25%, transparent);
        --cf-label-w: minmax(120px, 38%);
    }
    .t365-cf {
        display: flex;
        flex-direction: column;
        gap: 20px;
        color: var(--cf-text);
        font-size: 14px;
    }
    .t365-cf *, .t365-cf *::before, .t365-cf *::after { box-sizing: border-box; }
    /* Cards sit on the page background, not inside the default white std_block */
    .std_block:has(.t365-cf) { background: transparent !important; padding: 0 !important; box-shadow: none !important; border: 0 !important; }

    /* Cards */
    .t365-cf-row { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 20px; align-items: stretch; }
    .t365-cf-card {
        min-width: 0;
        background: var(--cf-surface);
        border: 1px solid var(--cf-border);
        border-radius: 12px;
        box-shadow: 0 1px 4px color-mix(in srgb, var(--cf-shadow) 45%, transparent);
    }
    .t365-cf-card__head { display: flex; align-items: center; gap: 14px; padding: 20px 24px 8px; }
    .t365-cf-card__icon {
        display: grid;
        place-items: center;
        flex: none;
        width: 40px;
        height: 40px;
        border-radius: 8px;
        color: #fff;
        background: var(--cf-primary);
    }
    .t365-cf-card__icon svg { width: 20px; height: 20px; }
    .t365-cf .t365-cf-card__title { margin: 0; font-size: 17px; font-weight: 600; line-height: 1.3; color: var(--cf-title); }
    .t365-cf .t365-cf-card__desc { margin: 2px 0 0; font-size: 12.5px; line-height: 1.4; color: var(--cf-muted); }
    .t365-cf-card__body { padding: 16px 24px 12px; }

    .t365-cf-cols { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 0 32px; }
    .t365-cf-col { min-width: 0; }
    .t365-cf-grid { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 0 32px; }
    .t365-cf-sub { margin: -4px 0 4px calc(38% + 16px); }

    /* Field lines from lib.form.php: label on the left, control on the right */
    .t365-cf .form_line_l {
        float: none;
        width: auto;
        max-width: 100%;
        margin: 0 0 14px;
        padding: 0;
        background: none;
        border: 0;
    }
    .t365-cf .form_line_l:has(> p:first-child) {
        display: grid;
        grid-template-columns: var(--cf-label-w) minmax(0, 1fr);
        align-items: center;
        gap: 8px 16px;
    }
    .t365-cf .form_line_l:has(> .grouping) { align-items: start; }
    .t365-cf .form_line_l > p:first-child { grid-column: 1; margin: 0; padding: 0; float: none; width: auto; }
    .t365-cf .form_line_l label.floating,
    .t365-cf .form_line_l p.label_effect,
    .t365-cf .form_line_l > p > .label_effect {
        display: block;
        float: none;
        width: auto;
        margin: 0;
        padding: 0;
        font-size: 13px;
        font-weight: 600;
        line-height: 1.4;
        color: var(--cf-heading);
        text-align: left;
    }
    /* getTextfield wraps required labels in an inline nowrap span */
    .t365-cf .form_line_l label.floating > span { display: inline; width: auto; white-space: normal !important; }
    .t365-cf .form_line_l label.floating small { font-weight: 400; font-size: 11px; color: var(--cf-muted); }
    .t365-cf .t365-cf-sub .form_line_l label.floating { font-weight: 400; }

    /* Stacked lines: description column and the course box counter */
    .t365-cf-col--stack .form_line_l:has(> p:first-child) { display: block; }
    .t365-cf-col--stack .form_line_l > p:first-child { margin-bottom: 8px; }

    .t365-cf input.textfield,
    .t365-cf input[type="text"],
    .t365-cf input[type="date"],
    .t365-cf input[type="number"],
    .t365-cf select.form-control,
    .t365-cf textarea.form-control {
        display: block;
        width: 100%;
        max-width: 100%;
        min-height: 38px;
        margin: 0;
        padding: 7px 12px;
        font-size: 13.5px;
        line-height: 1.4;
        color: var(--cf-control-text);
        background-color: var(--cf-control);
        border: 1px solid var(--cf-border);
        border-radius: 6px;
        box-shadow: none;
    }
    .t365-cf select.form-control { padding-right: 32px; }
    .t365-cf textarea.form-control { min-height: 110px; resize: vertical; }
    .t365-cf input:focus-visible,
    .t365-cf select:focus-visible,
    .t365-cf textarea:focus-visible {
        outline: none;
        border-color: var(--cf-primary);
        box-shadow: 0 0 0 3px var(--cf-focus);
    }
    .t365-cf input:disabled, .t365-cf select:disabled { opacity: .6; cursor: not-allowed; }

    /* Hour : quarter pickers (the " : " text node becomes its own grid cell) */
    .t365-cf .form_line_l:has(select.dropdown_nw) { grid-template-columns: var(--cf-label-w) minmax(0, 1fr) auto minmax(0, 1fr); gap: 8px; }
    .t365-cf .form_line_l:has(select.dropdown_nw) > p:first-child { margin-right: 8px; }

    /* Checkbox and radio lines */
    .t365-cf .form_line_l:has(> input[type="checkbox"]:first-child),
    .t365-cf .form_line_l:has(> input[type="radio"]:first-child) {
        display: flex;
        align-items: flex-start;
        gap: 10px;
    }
    .t365-cf .grouping { display: flex; flex-direction: column; gap: 9px; }
    .t365-cf .grouping .form_line_l { margin: 0; }
    .t365-cf input[type="checkbox"],
    .t365-cf input[type="radio"] {
        position: static;
        opacity: 1;
        pointer-events: auto;
        flex: none;
        width: 16px;
        height: 16px;
        margin: 1px 0 0;
        accent-color: var(--cf-primary);
        cursor: pointer;
    }
    .t365-cf label.label_normal,
    .t365-cf label.nofloat {
        float: none;
        width: auto;
        margin: 0;
        padding: 0;
        font-size: 13px;
        font-weight: 400;
        line-height: 1.4;
        color: var(--cf-text);
        cursor: pointer;
    }
    .t365-cf label.label_normal::before, .t365-cf label.label_normal::after { display: none; }

    /* Basic Information */
    .t365-cf-cols--basic { gap: 0 40px; }
    .t365-cf .t365-cf-help { display: block; margin-top: 5px; font-size: 12px; line-height: 1.4; color: var(--cf-muted); }
    /* in label/input grid rows, sit the helper under the input */
    .t365-cf .form_line_l:has(> p:first-child) > .t365-cf-help { grid-column: 2; margin-top: -6px; }
    @media (max-width: 900px) { .t365-cf .form_line_l:has(> p:first-child) > .t365-cf-help { grid-column: 1; } }
    .t365-cf-category__row { display: flex; gap: 10px; }
    .t365-cf-category__row input[readonly] { flex: 1; min-width: 0; cursor: default; background-color: var(--cf-muted-bg); }
    :is(.t365-cf, .t365-cf-catdlg) .t365-cf-btn--outline {
        display: inline-flex;
        align-items: center;
        gap: 6px;
        flex: none;
        min-width: 0;
        color: var(--cf-primary);
        background: var(--cf-surface);
        border: 1px solid var(--cf-primary);
    }
    :is(.t365-cf, .t365-cf-catdlg) .t365-cf-btn--outline:hover { background: color-mix(in srgb, var(--cf-primary) 8%, var(--cf-surface)); }
    .t365-cf-btn--outline svg { width: 16px; height: 16px; }
    .t365-cf-col--stack .form_line_l:has(> input[type="checkbox"]:first-child) { margin: 4px 0 12px; align-items: center; }
    .t365-cf-col--stack .form_line_l:has(> input[type="checkbox"]:first-child) label { font-size: 14px; }

    /* Course box description: compact textarea, counter in its bottom-right corner */
    .t365-cf-boxdescr { position: relative; }
    .t365-cf-boxdescr label.floating br,
    .t365-cf-boxdescr label.floating small:last-of-type { display: none; }
    .t365-cf .t365-cf-boxdescr textarea.form-control { height: 80px; min-height: 80px; padding-bottom: 24px; }
    .t365-cf-counter {
        position: absolute;
        right: 12px;
        bottom: 7px;
        font-size: 11.5px;
        color: var(--cf-muted);
        pointer-events: none;
    }
    .t365-cf-counter.is-over { color: var(--theme-danger, #c62828); }

    /* Rich text editor */
    .t365-cf .tox-tinymce, .t365-cf .cke { max-width: 100%; border-radius: 6px; }

    /* File uploads: label pinned left like the other rows */
    .t365-cf .form_extended_file_field {
        position: relative;
        margin-bottom: 14px;
        padding-left: calc(38% + 16px);
        font-size: 12.5px;
        line-height: 1.6;
        color: var(--cf-muted);
    }
    .t365-cf .form_extended_file_field > .form_line_l:first-child { display: block; margin-bottom: 0; }
    .t365-cf .form_extended_file_field > .form_line_l:first-child > p:first-child { position: absolute; left: 0; top: 4px; width: 38%; }
    .t365-cf .form_extended_file_field .form_line_l { margin-bottom: 0; }
    .t365-cf .form_extended_file_field .form_line_l p { margin: 0; }
    .t365-cf .form_extended_file_field input[type="file"] { display: block; max-width: 100%; margin: 0 0 2px; font-size: 13px; color: var(--cf-text); }
    .t365-cf .form_extended_file_field img { vertical-align: middle; }
    .t365-cf .form_extended_file_field + .form_line_l { margin-left: calc(38% + 16px); }

    /* Actions */
    .t365-cf-actions {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        justify-content: space-between;
        gap: 16px;
        margin: 0;
        padding: 4px 0 8px;
        background: none;
        border: 0;
    }
    .t365-cf-actions .form_line_l { margin: 0; }
    .t365-cf-actions__btns { display: flex; gap: 10px; margin-left: auto; }
    :is(.t365-cf, .t365-cf-catdlg) .t365-cf-btn {
        min-height: 40px;
        min-width: 96px;
        margin: 0;
        padding: 0 20px;
        font-size: 13.5px;
        font-weight: 600;
        border-radius: 6px;
        cursor: pointer;
    }
    :is(.t365-cf, .t365-cf-catdlg) .t365-cf-btn--primary { color: #fff; background: var(--cf-primary); border: 1px solid var(--cf-primary); }
    :is(.t365-cf, .t365-cf-catdlg) .t365-cf-btn--primary:hover { filter: brightness(1.1); }
    :is(.t365-cf, .t365-cf-catdlg) .t365-cf-btn--secondary { color: var(--cf-text); background: var(--cf-surface); border: 1px solid var(--cf-border); }
    :is(.t365-cf, .t365-cf-catdlg) .t365-cf-btn--secondary:hover { background: var(--cf-muted-bg); }
    :is(.t365-cf, .t365-cf-catdlg) .t365-cf-btn:focus-visible { outline: none; box-shadow: 0 0 0 3px var(--cf-focus); }

    /* Category picker dialog */
    .t365-cf-catdlg {
        position: fixed;
        inset: 0;
        margin: auto;
        width: min(480px, calc(100vw - 32px));
        max-height: min(640px, calc(100vh - 32px));
        padding: 0;
        color: var(--cf-text);
        background: var(--cf-surface);
        border: 1px solid var(--cf-border);
        border-radius: 12px;
        box-shadow: 0 20px 50px var(--cf-shadow);
    }
    .t365-cf-catdlg::backdrop { background: rgba(15, 23, 42, .45); }
    .t365-cf-catdlg *, .t365-cf-catdlg *::before, .t365-cf-catdlg *::after { box-sizing: border-box; }
    .t365-cf-catdlg__box { display: flex; flex-direction: column; max-height: inherit; margin: 0; }
    .t365-cf-catdlg__head { display: flex; align-items: center; justify-content: space-between; gap: 12px; padding: 16px 20px 12px; }
    .t365-cf-catdlg .t365-cf-catdlg__head h2 { margin: 0; font-size: 16px; font-weight: 600; color: var(--cf-heading); }
    .t365-cf-catdlg__close { display: grid; place-items: center; width: 32px; height: 32px; padding: 0; color: var(--cf-muted); background: none; border: 0; border-radius: 6px; cursor: pointer; }
    .t365-cf-catdlg__close:hover { background: var(--cf-muted-bg); }
    .t365-cf-catdlg__close svg { width: 18px; height: 18px; }
    .t365-cf-catdlg .t365-cf-catdlg__search {
        width: calc(100% - 40px);
        min-height: 38px;
        margin: 0 20px 10px;
        padding: 7px 12px;
        font-size: 13.5px;
        color: var(--cf-control-text);
        background: var(--cf-control);
        border: 1px solid var(--cf-border);
        border-radius: 6px;
    }
    .t365-cf-catdlg__list { flex: 1; min-height: 120px; margin: 0; padding: 4px 12px; overflow-y: auto; list-style: none; border-top: 1px solid var(--cf-border); border-bottom: 1px solid var(--cf-border); }
    .t365-cf-catdlg__list li { margin: 0; padding: 0; }
    .t365-cf-catdlg__list label {
        display: flex;
        align-items: center;
        gap: 8px;
        margin: 2px 0;
        padding: 8px 10px 8px calc(10px + var(--depth, 0) * 20px);
        font-size: 13.5px;
        font-weight: 400;
        color: var(--cf-text);
        border-radius: 6px;
        cursor: pointer;
    }
    .t365-cf-catdlg__list label:hover { background: var(--cf-muted-bg); }
    .t365-cf-catdlg__list label:has(input:checked) { color: var(--cf-primary); font-weight: 600; background: color-mix(in srgb, var(--cf-primary) 10%, transparent); }
    .t365-cf-catdlg__list input[type="radio"] { flex: none; width: 16px; height: 16px; margin: 0; accent-color: var(--cf-primary); }
    .t365-cf-catdlg__list svg { flex: none; width: 16px; height: 16px; color: var(--cf-muted); }
    .t365-cf-catdlg__list label:has(input:checked) svg { color: var(--cf-primary); }
    .t365-cf-catdlg__foot { display: flex; justify-content: flex-end; gap: 10px; padding: 12px 20px 16px; }

    /* Tablet: paired cards stack */
    @media (max-width: 1199px) {
        .t365-cf-row { grid-template-columns: minmax(0, 1fr); }
    }
    /* Mobile: one column, labels above controls */
    @media (max-width: 767px) {
        .t365-cf { gap: 16px; }
        .t365-cf-cols, .t365-cf-grid { grid-template-columns: minmax(0, 1fr); }
        .t365-cf .form_line_l:has(> p:first-child) { grid-template-columns: minmax(0, 1fr); gap: 6px; }
        .t365-cf .form_line_l:has(select.dropdown_nw) { grid-template-columns: minmax(0, 1fr) auto minmax(0, 1fr); }
        .t365-cf .form_line_l:has(select.dropdown_nw) > p:first-child { grid-column: 1 / -1; }
        .t365-cf-sub { margin-left: 26px; }
        .t365-cf .form_extended_file_field { padding-left: 0; }
        .t365-cf .form_extended_file_field > .form_line_l:first-child > p:first-child { position: static; width: auto; margin-bottom: 6px; }
        .t365-cf .form_extended_file_field + .form_line_l { margin-left: 0; }
        .t365-cf-card__head { padding: 16px 16px 4px; }
        .t365-cf-card__body { padding: 12px 16px 8px; }
        .t365-cf-actions__btns { width: 100%; }
        .t365-cf-actions .t365-cf-btn { flex: 1; min-width: 0; }
    }

    /* Documents upload */
    .t365-cf-cols--docs { gap: 0 40px; position: relative; }
    .t365-cf-cols--docs > .t365-cf-col + .t365-cf-col { border-left: 1px solid var(--cf-border); padding-left: 40px; margin-left: -20px; }
    .t365-doc__label { margin: 0; font-size: 15px; font-weight: 600; color: var(--cf-heading); }
    .t365-doc__hint { margin: 2px 0 12px; font-size: 12.5px; color: var(--cf-muted); }
    .t365-doc__box { display: flex; align-items: center; gap: 16px; padding: 14px; border: 1px solid var(--cf-border); border-radius: 12px; background: var(--cf-surface); }
    .t365-doc__thumb { flex: 0 0 120px; width: 120px; height: 96px; border: 1px solid var(--cf-border); border-radius: 8px; background: var(--cf-muted-bg); overflow: hidden; display: flex; align-items: center; justify-content: center; }
    .t365-doc__thumb img { width: 100%; height: 100%; object-fit: contain; display: block; }
    .t365-doc__ph { color: var(--cf-muted); display: flex; }
    .t365-doc__ph svg { width: 32px; height: 32px; }
    .t365-doc__info { flex: 1 1 auto; min-width: 0; }
    .t365-doc__name { font-size: 14px; font-weight: 500; color: var(--cf-heading); white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
    .t365-doc__meta { margin: 2px 0 10px; font-size: 12.5px; color: var(--cf-muted); }
    .t365-doc__input { position: absolute; width: 1px; height: 1px; opacity: 0; overflow: hidden; }
    .t365-doc__btn { display: inline-flex; align-items: center; gap: 6px; margin: 0; padding: 7px 14px; font-size: 13.5px; font-weight: 500; color: var(--cf-primary); background: var(--cf-surface); border: 1px solid var(--cf-primary); border-radius: 8px; cursor: pointer; }
    .t365-doc__btn:hover { background: color-mix(in srgb, var(--cf-primary) 8%, transparent); }
    .t365-doc__input:focus-visible + .t365-doc__btn { box-shadow: 0 0 0 3px var(--cf-focus); }
    .t365-doc__btn svg { width: 16px; height: 16px; }
    .t365-doc__del { display: flex; align-items: center; gap: 8px; margin: 12px 0 4px; }
    .t365-doc__del input { margin: 0; flex: 0 0 auto; }
    .t365-doc__del label { margin: 0; font-size: 14px; cursor: pointer; color: var(--cf-heading); }
    .t365-doc.is-deleting .t365-doc__box { opacity: .55; }
    .t365-doc.is-new .t365-doc__meta { color: var(--cf-primary); }
    .t365-doc__extra { margin-top: 8px; }
    @media (max-width: 900px) {
        .t365-cf-cols--docs > .t365-cf-col + .t365-cf-col { border-left: 0; padding-left: 0; margin-left: 0; margin-top: 24px; }
    }
    @media (max-width: 480px) {
        .t365-doc__box { flex-direction: column; align-items: stretch; }
        .t365-doc__thumb { flex-basis: auto; width: 100%; }
    }
</style>
