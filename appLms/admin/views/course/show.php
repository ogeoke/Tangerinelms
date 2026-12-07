<?php 
    $titles = [
        'all' => 'All '.Lang::t("_COURSE", "course"),
        'active' => Lang::t('_ACTIVE_COURSE', 'dashboard'),
        'subscribed' => Lang::t('_USER_STATUS_SUBS', 'standard'). " Courses",
        'awaiting_subs' => Lang::t('_WAITING_SUBSCRIPTION', 'dashboard'),
        'monthly_subs' => "Monthly " .Lang::t('_SUBSCRIPTION', 'course'),
    ];
   
    echo getContentHeader(Lang::t("_COURSE", "course"),[
            ['label' => 'E-learning'],
            ['label' => Lang::t("_COURSE", "course"), 'url' => 'index.php?r=adm/course/show']
        ]);
?>
<link href="<?= getPathTemplate() ?>style/course-mask.css" rel="stylesheet" type="text/css" />
<div class="std_block">
    <?php
//Categories tree
$languages = [
    "_ROOT" => $root_name,
    "_NEW_FOLDER_NAME" => Lang::t("_NEW_CATEGORY", "course"),
    "_MOD" => Lang::t("_MOD", "course"),
    "_AREYOUSURE" => Lang::t("_AREYOUSURE", "standard"),
    "_NAME" => Lang::t("_NAME", "standardt"),
    "_MOD" => Lang::t("_MOD", "standard"),
    "_DEL" => Lang::t("_DEL", "standard"),
    "_MOVE" => Lang::t("_MOVE", "standard"),
    "_SAVE" => Lang::t("_SAVE", "standard"),
    "_CONFIRM" => Lang::t("_CONFIRM", "standard"),
    "_UNDO" => Lang::t("_UNDO", "standard"),
    "_ADD" => Lang::t("_ADD", "standard"),
    "_YES" => Lang::t("_YES", "standard"),
    "_NO" => Lang::t("_NO", "standard"),
    "_INHERIT" => Lang::t("_ORG_CHART_INHERIT", "organization_chart"),
    "_NEW_FOLDER" => Lang::t("_NEW_FOLDER", "organization_chart"),
    "_DEL" => Lang::t("_DEL", "standard"),
    "_AJAX_FAILURE" => Lang::t("_CONNECTION_ERROR", "standard"),
];

//** CR : LR TABLE OF COURSE , RESPONSIVE **
$modifica = $languages["_MOD"];
$cancella = $languages["_DEL"];
$nome = $languages["_NAME"];

$info_course =
    '<style>
              @media
        only screen and (max-width: 870px),
        (min-device-width: 870px) and (max-device-width: 1024px)  {

                    #yuievtautoid-0 td:nth-of-type(1):before { content: "' .
    Lang::t("_DIRECTORY_GROUPID", "admin_directory") .
    '"; }
                    #yuievtautoid-0 td:nth-of-type(1):before { content: "' .
    Lang::t("_CODE", "cart") .
    '"; }
                    #yuievtautoid-0 td:nth-of-type(2):before { content: "' .
    $nome .
    '"; }
                    #yuievtautoid-0 td:nth-of-type(3):before { content: "' .
    Lang::t("_TYPE", "standard") .
    '"; }
                    #yuievtautoid-0 td:nth-of-type(4):before { content: "' .
    Lang::t("_STUDENTS", "coursereport") .
    '"; }
                    #yuievtautoid-0 td:nth-of-type(5):before { content: "' .
    Lang::t("_WAITING", "standard") .
    '"; }
                    #yuievtautoid-0 td:nth-of-type(6):before { content: "' .
    Lang::t("_INSCR", "report") .
    '"; }
                    #yuievtautoid-0 td:nth-of-type(7):before { content: "' .
    Lang::t("_CLASSROOM_EDITION", "course") .
    '"; }
                    #yuievtautoid-0 td:nth-of-type(8):before { content: "' .
    Lang::t("_CERTIFICATE_ASSIGN", "certificate") .
    '"; }
                    #yuievtautoid-0 td:nth-of-type(9):before { content: "' .
    Lang::t("_MYCOMPETENCES", "menu_over") .
    '"; }
                    #yuievtautoid-0 td:nth-of-type(10):before { content: "' .
    Lang::t("_ASSIGN_MENU", "course") .
    '"; }
                    #yuievtautoid-0 td:nth-of-type(11):before { content: "' .
    Lang::t("_MAKE_A_COPY", "standard") .
    '"; }
                    #yuievtautoid-0 td:nth-of-type(12):before { content: "' .
    $modifica .
    '"; }
                    #yuievtautoid-0 td:nth-of-type(13):before { content: "' .
    $cancella .
    '"; }
                    }
                    </style>
                ';

echo $info_course;

// Default-course switch. Inline on purpose: style_override.css is cached under an unchanged ?v= URL.
echo '<style>
    .default-course-switch {
        position: relative;
        display: inline-block;
        width: 52px;
        height: 24px;
        padding: 0;
        border: 0;
        border-radius: 12px;
        background-color: #bfc3c9;
        vertical-align: middle;
        cursor: pointer;
        transition: background-color 0.2s;
    }

    .default-course-switch:focus-visible {
        outline: 2px solid var(--color-primary);
        outline-offset: 2px;
    }

    .default-course-switch.active {
        background-color: var(--color-primary);
    }

    .default-course-switch > .handle {
        position: absolute;
        top: 3px;
        left: 3px;
        width: 18px;
        height: 18px;
        border-radius: 50%;
        background-color: #fff;
        box-shadow: 0 1px 2px rgba(0, 0, 0, 0.25);
        transition: left 0.2s;
    }

    .default-course-switch.active > .handle {
        left: calc(100% - 21px);
    }

    .default-course-switch::before,
    .default-course-switch::after {
        position: absolute;
        top: 0;
        font-family: inherit;
        font-size: 11px;
        font-weight: 600;
        line-height: 24px;
        letter-spacing: 0.04em;
        text-transform: uppercase;
        transition: opacity 0.2s;
    }

    .default-course-switch::before {
        content: "Off";
        right: 6px;
        color: #343a40;
    }

    .default-course-switch::after {
        content: "On";
        left: 8px;
        color: #fff;
        opacity: 0;
    }

    .default-course-switch.active::before {
        opacity: 0;
    }

    .default-course-switch.active::after {
        opacity: 1;
    }
</style>';
//***********************

if ($isSuperAdmin && $isCloudInstance) {
    echo '<div class="tenant_filter_wrap mb-20">
            <label for="tenant_id" class="fw-bold mb-5 d-block">Filter by Tenant</label>'
            . Form::getInputDropdown('',"tenant_id", "tenant_id", $tenants, $filter["tenant_id"], "style='width:100%'") .
         '</div>';
}

$_tree_params = [
    "id" => "category_tree",
    "ajaxUrl" => "ajax.adm_server.php?r=" . $base_link_course . "/gettreedata",
    "treeClass" => "CourseFolderTree",
    "treeFile" =>
        Tangerine365\lib\Get::rel_path("lms") .
        "/admin/views/course/coursefoldertree.js",
    "languages" => $languages,
    "initialSelectedNode" => $initial_selected_node,
    "dragDrop" => true,
];

if ($permissions["add_category"]) {
    $rel_title = Lang::t("_NEW_CATEGORY", "course");
    $rel_action =
        '<a id="category_tree_add_folder_button" href="ajax.adm_server.php?r=adm/course/addfolder&id=' .
        $initial_selected_node .
        '" ' .
        ' title="' .
        $rel_title .
        '"><i data-lucide="folder-plus" class="me-1"></i><span>' .
        $rel_title .
        "</span></a>";
    $_tree_params["rel_action"] = $rel_action;
    $_tree_params["addFolderButton"] = "add_folder_button";
}

$this->widget("tree", $_tree_params);

echo '<div class="quick_search_form og-course-search">' .
    "<div style='width:100%'>" .
    Form::openForm(
        "course_filters",
        "index.php?r=" . $base_link_course . "/show"
    ) .

    '<div class="og-search-row">'
    . Form::getSearchBox(['input_id' => 'text', 'input_name' => 'text', 'value' => $filter["text"], 'placeholder' => 'Search for a course', 'button_id' => 'c_filter_set', 'button_name' => 'c_filter_set', 'button_type' => 'submit'])
    . Form::getButton('c_filter_reset', 'c_filter_reset', Lang::t('_RESET', 'standard'), 'reset_b mb-0')
    . '</div>'
    .
    Form::closeForm() .
    "</div>" .
    '<div class="common_options">' .
    Form::getInputCheckbox(
        "classroom",
        "classroom",
        "1",
        $filter["classroom"] ? true : false,
        ""
    ) .
    ' <label class="label_normal" for="classroom">' .
    Lang::t("_CLASSROOM", "admin_directory") .
    "</label>" .
    "&nbsp;&nbsp;&nbsp;&nbsp;" .
    Form::getInputCheckbox(
        "descendants",
        "descendants",
        "1",
        $filter["descendants"] ? true : false,
        ""
    ) .
    ' <label class="label_normal" for="descendants">' .
    Lang::t("_DIRECTORY_FILTER_FLATMODE", "admin_directory") .
    "</label>" .
    "&nbsp;&nbsp;&nbsp;&nbsp;" .
    Form::getInputCheckbox(
        "waiting",
        "waiting",
        "1",
        $filter["waiting"] ? true : false,
        ""
    ) .
    ' <label class="label_normal" for="waiting">' .
    Lang::t("_WAITING_USERS", "organization_chart") .
    "</label>" .
    "</div>" .
    "</div>";

$columns_arr = [
    [
        "key" => "code",
        "label" => Lang::t("_CODE", "course"),
        "sortable" => true,
    ],
    [
        "key" => "name",
        "label" => Lang::t("_NAME", "course"),
        "sortable" => true,
    ],
    [
        "key" => "type",
        "label" => Lang::t("_TYPE", "course"),
        "className" => "min-cell",
    ],
];

if(isBaseSuperAdmin() && isCloudInstance()){ // default courses: base Super Administrator only
    $columns_arr[] = [
        "key" => "is_default_course_btn",
        "label" => 'Default Course'
    ];
}

$columns_arr[] = [
    "key" => "autoregcode",
    "label" => "AutoReg Code",
];

$columns_arr[] = [
    "key" => "students",
    "label" => Lang::t("_STUDENTS", "coursereport"),
    "className" => "img-cell1",
];



if ($permissions["moderate"]) {
    //if(checkPerm('moderate', true, 'course', 'lms'))
    $columns_arr[] = [
        "key" => "wait",
        "label" => Lang::t("_WAITING", "course"),
        "className" => "img-cell1",
    ];
}

if ($permissions["subscribe"]) {
    //if(checkPerm('subscribe', true, 'course', 'lms'))
    $columns_arr[] = [
        "key" => "user",
        "label" => '<i data-lucide="users" title="' . Lang::t("_USER_STATUS_SUBS", "course") . '"></i>',
        "className" => "img-cell1",
    ];

}


$pg = new \PluginManager('coursereminder');
$reminderColumnExists = sql_column_exists('learning_course','reminders_enabled');
if ($pg::is_plugin_active("Coursereminder") && $reminderColumnExists) {
    if ($permissions["mod"]) {
        $columns_arr[] = [
            "key" => "coursereminder",
            "label" => '<i data-lucide="bell" title="Course reminders"></i>',
            "className" => "img-cell1",
        ];
    }
}

if ($permissions["view"]) {
    $columns_arr[] = [
        "key" => "edition",
        "label" => '<i data-lucide="calendar" title="' . Lang::t("_CLASSROOM_EDITION", "course") . '"></i>',
        "className" => "img-cell1",
    ];
}

$perm_assign = checkPerm("assign", true, "certificate", "lms");
$perm_release = checkPerm("release", true, "certificate", "lms");

if ($perm_assign) {
    $columns_arr[] = [
        "key" => "certificate",
        "label" => '<i data-lucide="file-text" title="' . Lang::t("_CERTIFICATE_ASSIGN", "certificate") . '"></i>',
        "className" => "img-cell1",
    ];
}

if ($permissions["view_cert"] && $perm_release) {
    $columns_arr[] = [
        "key" => "certreleased",
        "label" => '<i data-lucide="printer" title="' .
            Lang::t("_CERTIFICATE_RELEASE", "course")
        . '"></i>',
        "className" => "img-cell1",
    ];
}

if ($permissions["mod"]) {
    $columns_arr[] = [
        "key" => "competences",
        "label" => '<i data-lucide="star" title="' .
            Lang::t("_COMPETENCES", "course")
        . '"></i>',
        "className" => "img-cell1",
    ];
    $columns_arr[] = [
        "key" => "menu",
        "label" => '<i data-lucide="menu" title="' .
            Lang::t("_ASSIGN_MENU", "course")
        . '"></i>',
        "className" => "img-cell1",
    ];
}

if ($permissions["add"]) {
    $columns_arr[] = [
        "key" => "dup",
        "label" => '<i data-lucide="copy" title="' . Lang::t("_MAKE_A_COPY", "course") . '"></i>',
        "className" => "img-cell1",
        "formatter" => "dup",
    ];
}

if ($permissions["mod"]) {
    $columns_arr[] = [
        "key" => "mod",
        "label" => '<i data-lucide="pencil" title="' . Lang::t("_MOD", "course") . '"></i>',
        "className" => "img-cell1",
    ];
}

if ($permissions["del"] && !Tangerine365\lib\Get::cfg("demo_mode")) {
    $columns_arr[] = [
        "key" => "del",
        "label" => '<i data-lucide="trash-2" title="' . Lang::t("_DEL", "course") . '"></i>',
        "formatter" => "doceboDelete",
        "className" => "img-cell1",
    ];
}

$fields = [
    "id",
    "code",
    "name",
    "type",
    "type_id",
    "autoregcode",
    "students",
    "wait",
    "user",
    "edition",
    "certificate",
    "certreleased",
    "competences",
    "menu",
    "dup",
    "mod",
    "del",
    "coursereminder",
    'is_default_course',
    'is_default_course_btn',
    'tenant_copies'
];

$event = Events::trigger("core.course.columns.listing", [
    "columns" => $columns_arr,
    "fields" => $fields,
    "permissions" => $permissions,
]);

$_table_params = [
    "id" => "course_table",
    "ajaxUrl" =>
        "ajax.adm_server.php?r=" . $base_link_course . "/getcourselist" .  (!empty($courseStatus) ? '&view=' . $courseStatus : ''),
    "rowsPerPage" => Tangerine365\lib\Get::sett("visuItem", 25),
    "startIndex" => 0,
    "results" => Tangerine365\lib\Get::sett("visuItem", 25),
    "sort" => "name",
    "dir" => "asc",
    "columns" => $event["columns"],
    "fields" => $event["fields"],
    "show" => "table",
    "delDisplayField" => "name",
    "generateRequest" => "Courses.requestBuilder",
    'events' => [
      'beforeRenderEvent' => 'Courses.beforeRenderEvent',
      'postRenderEvent' => 'Courses.postRenderEvent',
    ],
];



// $filter_dropdown = '
//     <div class="d-inline-flex align-items-center flex-wrap ms-3 form_line_l">
//         <p class="me-2 mb-0"><b>Filter By:</b></p>
//         ' . Form::getInputDropdown('course_status_filter', 'course_status_filter', 'course_status_filter', $titles, $courseStatus, 'style="min-width: 150px; max-width: 180px;"') . '
//     </div>';

$_table_params["rel_actions"] = "";

if ($permissions["add"]) {
    $_table_params["rel_actions"] .=
        '<a href="index.php?r=' .
        $base_link_course .
        '/newcourse"><i data-lucide="file-plus-2" class="me-5"></i><span>' .
        Lang::t("_NEW", "course") .
        "</span></a>";
}

if ($permissions["subscribe"]) {
    $_table_params["rel_actions"] .=
        ' <a href="index.php?r=adm/userselector/show&instance=multiplecoursesubscription&clearSelection=true"><i data-lucide="users" class="me-5"></i><span>' .
        Lang::t("_MULTIPLE_SUBSCRIPTION", "course") .
        "</span></a>" .
        ((int) $unsubscribe_requests > 0
            ? '<a href="index.php?r=' .
                $base_link_subscription .
                '/unsubscriberequests"><i data-lucide="users-round" class="me-5"></i>' .
                "<span>" .
                Lang::t("_UNSUBSCRIBE_REQUESTS", "course") .
                " (" .
                (int) $unsubscribe_requests .
                ")</span></a>"
            : "");
}

// bulk actions on the ticked courses (the table widget's own selection: row boxes, page box, "All pages / None"):
// a dropdown and an Apply button, shown above and below the table while a course is ticked
$bulk_actions = [];
if ($permissions["del"] && !Tangerine365\lib\Get::cfg("demo_mode")) {
    $bulk_actions["delete"] = "Delete";
}
if ($permissions["add"]) {
    $bulk_actions["copy"] = "Copy";
}
if ($permissions["mod"] && $permissions["add"] && isBaseSuperAdmin() && isCloudInstance()) {
    $bulk_actions["default_set"] = "Set as default";
    $bulk_actions["default_remove"] = "Remove default";
}
if ($bulk_actions) {
    $bulk_html = function ($where) use ($bulk_actions) {
        return '<span class="course-bulk"><span class="course-bulk__count"><b>0</b> ' . Lang::t("_SELECTED", "admin_directory") . '</span>'
            . Form::getInputDropdown('', 'course_bulk_action_' . $where, 'course_bulk_action', ['' => 'Bulk action'] + $bulk_actions, '', 'aria-label="Bulk action"')
            . Form::getButton('course_bulk_apply_' . $where, 'course_bulk_apply', 'Apply', 'course-bulk__apply mb-0')
            . '</span>';
    };
    $_table_params["stdSelection"] = true;
    $_table_params["selectAllAdditionalFilter"] = "function () { return Courses.requestBuilder(this.getState(), this); }";
    $_table_params["rel_actions"] = [$_table_params["rel_actions"] . $bulk_html('top'), $_table_params["rel_actions"] . $bulk_html('bottom')];
}

if ($pg::is_plugin_active("Coursereminder") && $reminderColumnExists && $permissions["mod"]) { include _base_ . '/plugins/Coursereminder/Features/appLms/admin/views/coursereminder/_coursemodal.php'; } $this->widget("table", $_table_params);
?>
</div>
<script type="text/javascript">
YAHOO.util.Event.onDOMReady(function() {
    var classroom = YAHOO.util.Dom.get('classroom');
    var descendants = YAHOO.util.Dom.get('descendants');
    var waiting = YAHOO.util.Dom.get('waiting');
    var tenant_id = YAHOO.util.Dom.get('tenant_id');
    var courseStatus = YAHOO.util.Dom.get('course_status_filter');
    var button_sub = YAHOO.util.Dom.get('c_filter_set');
    var button_res = YAHOO.util.Dom.get('c_filter_reset');
    var form = YAHOO.util.Dom.get('course_filters');

    YAHOO.util.Event.addListener(classroom, 'change', filterEvent);
    YAHOO.util.Event.addListener(descendants, 'change', filterEvent);
    YAHOO.util.Event.addListener(waiting, 'change', filterEvent);
    if (tenant_id) YAHOO.util.Event.addListener(tenant_id, 'change', filterEvent);
    if (courseStatus) {
        YAHOO.util.Event.addListener(courseStatus, 'change', function (e) {
            YAHOO.util.Event.preventDefault(e);
            DataTable_course_table.refresh();
        });
    }
    YAHOO.util.Event.addListener(button_sub, 'click', filterEvent);
    YAHOO.util.Event.addListener(button_res, 'click', resetEvent);
    YAHOO.util.Event.addListener(form, 'submit', filterEvent);
});

function filterEvent(e) {
    YAHOO.util.Event.preventDefault(e);

    var classroom = YAHOO.util.Dom.get('classroom');
    var descendants = YAHOO.util.Dom.get('descendants');
    var waiting = YAHOO.util.Dom.get('waiting');
    var tenant_id = YAHOO.util.Dom.get('tenant_id');
    var text = YAHOO.util.Dom.get('text');

    var postdata = 'waiting=' + waiting.checked +
        '&descendants=' + descendants.checked +
        '&classroom=' + classroom.checked;

    if (tenant_id) postdata += '&tenant_id=' + tenant_id.value;
    if (text.value !== '')
        postdata += '&text=' + text.value;

    YAHOO.util.Connect.asyncRequest("POST", "ajax.adm_server.php?r=<?php echo $base_link_course; ?>/filterevent&", {
        success: function(o) {
            DataTable_course_table.refresh();
            if (typeof TreeView_category_tree !== 'undefined') TreeView_category_tree.reload();
        },
        failure: function() {
            DataTable_course_table.refresh();
        }
    }, postdata);
}

function resetEvent(e) {
    var classroom = YAHOO.util.Dom.get('classroom');
    var descendants = YAHOO.util.Dom.get('descendants');
    var waiting = YAHOO.util.Dom.get('waiting');
    var tenant_id = YAHOO.util.Dom.get('tenant_id');
    var text = YAHOO.util.Dom.get('text');

    text.value = '';
    waiting.checked = false;
    descendants.checked = true;
    classroom.checked = false;
    if (tenant_id) tenant_id.selectedIndex = 0;

    YAHOO.util.Connect.asyncRequest("POST", "ajax.adm_server.php?r=<?php echo $base_link_course; ?>/resetevent&", {
        success: function(o) {
            DataTable_course_table.refresh();
            if (typeof TreeView_category_tree !== 'undefined') TreeView_category_tree.reload();
        },
        failure: function() {
            DataTable_course_table.refresh();
        }
    });
}

var Courses = {

    selectedFolder: <?php echo (int) $initial_selected_node; ?>,
    selectedCourse: <?php echo (int) $idCourse; ?>,

    requestBuilder: function(oState, oSelf) {
        var sort, dir, startIndex, results;
        oState = oState || {
            pagination: null,
            sortedBy: null
        };
        startIndex = (oState.pagination) ? oState.pagination.recordOffset : 0;
        results = (oState.pagination) ? oState.pagination.rowsPerPage : null;
        sort = (oState.sortedBy) ? oState.sortedBy.key : oSelf.getColumnSet().keys[0].getKey();
        dir = (oState.sortedBy && oState.sortedBy.dir === YAHOO.widget.DataTable.CLASS_DESC) ? "desc" : "asc";
        var courseStatus = YAHOO.util.Dom.get('course_status_filter');
        var output = "&results=" + results +
            "&startIndex=" + startIndex +
            "&sort=" + sort +
            "&dir=" + dir +
            "&node_id=" + Courses.selectedFolder;

        if (Courses.selectedCourse > 0) {
            output += "&idCourse=" + Courses.selectedCourse
        }
        if (courseStatus) {
            output += "&view=" + courseStatus.value;
        }
        return output;
    },

    beforeRenderEvent: function() {
        // nothing to clean before a redraw: the reminder bell is a plain link now
    },

    // what happens to the tenants' copies of a default course (TenantCourseRemoval::choiceHtml, {n} = number of copies)
    tenantChoice: function (copies) {
        return <?php require_once _lms_ . '/lib/lib.tenantcourseremoval.php'; echo json_encode(TenantCourseRemoval::choiceHtml('{n}')); ?>.replace('{n}', copies);
    },

    // base course id => number of tenant copies (only the base Super Administrator gets any)
    tenantCopies: <?php echo json_encode((object) (TenantCourseRemoval::allowed() ? TenantCourseRemoval::copyCounts() : [])); ?>,

    // the ticked courses, across pages (the table widget's selector)
    bulkCount: function () {
        var n = DataTable_course_table.innerSelector.num_selected;
        document.querySelectorAll('.course-bulk').forEach(function (el) {
            el.classList.toggle('is-active', n > 0);
            el.querySelector('b').textContent = n;
        });
    },

    // one action on the ticked courses: the page's usual confirm dialog, posted to bulkcourse
    bulk: function (e) {
        var link = e.target.closest('.course-bulk__apply');
        if (!link) return;
        e.preventDefault();
        var action = link.parentNode.querySelector('select').value;
        if (!action) {
            LMSNotification.error('Choose a bulk action.');
            return;
        }
        var sel = DataTable_course_table.innerSelector, ids = sel.toString(), n = sel.num_selected;
        if (!ids) {
            LMSNotification.error('Select at least one course.');
            return;
        }
        var check = function (name, label) {
            return '<div><input class="check filled-in" type="checkbox" id="bulk_' + name + '" name="' + name + '" value="1">'
                + '<label class="label_normal" for="bulk_' + name + '"> ' + label + '</label></div>';
        };
        var copies = ids.split(',').reduce(function (sum, id) { return sum + (Courses.tenantCopies[id] || 0); }, 0);
        var tenantChoice = copies ? Courses.tenantChoice(copies).replace('of this course', 'of the selected courses') : '';
        var body = {
            'delete': '<p>Delete <b>' + n + '</b> selected course(s)? This cannot be undone.</p>' + tenantChoice,
            'copy': '<p>Make a copy of <b>' + n + '</b> selected course(s)?</p>'
                + check('image', <?php echo json_encode(Lang::t('_IMAGES', 'standard')); ?>)
                + check('certificate', <?php echo json_encode(Lang::t('_CERTIFICATE_ASSIGN_STATUS', 'course')); ?>)
                + check('advice', <?php echo json_encode(Lang::t('_ADVICE', 'advice')); ?>),
            'default_set': '<p>Add <b>' + n + '</b> selected course(s) to base courses for new tenants?</p>'
                + check('applyToExistingTenants', 'Also apply to existing tenants'),
            'default_remove': '<p>Remove <b>' + n + '</b> selected course(s) from base courses for new tenants?</p>' + tenantChoice
        }[action];

        CreateDialog("course_bulk_dialog", {
            width: "560px",
            modal: true,
            close: true,
            visible: false,
            fixedcenter: true,
            constraintoviewport: true,
            draggable: true,
            hideaftersubmit: false,
            isDynamic: false,
            header: <?php echo json_encode(Lang::t('_AREYOUSURE')); ?>,
            body: '<form method="POST" id="course_bulk_dialog_form" action="ajax.adm_server.php?r=<?php echo $base_link_course; ?>/bulkcourse">'
                + '<input type="hidden" name="bulk_action" value="' + action + '">'
                + '<input type="hidden" name="ids" value="' + ids + '">'
                + body
                + '</form>',
            callback: function () {
                this.destroy();
                sel.reset();
                document.querySelectorAll('.course-bulk select').forEach(function (el) { el.value = ''; });
                DataTable_course_table.refresh();
            }
        }).call(link, e);
    },

    postRenderEvent: function() {
        var sel = DataTable_course_table.innerSelector;
        if (sel && !Courses.bulkReady) {
            Courses.bulkReady = true;
            ['add', 'remove', 'reset'].forEach(function (ev) { sel.subscribe(ev, Courses.bulkCount); });
            document.addEventListener('click', Courses.bulk);
        }

        // Delete of a course that tenants have copies of: the same dialog as the table's, with the choice for the copies.
        // Bound after the table's own delete listener (setTimeout), which it replaces on these links only.
        setTimeout(function () {
            YAHOO.util.Selector.query('a[id^=course_table_del_]').forEach(function (link) {
                var oRecord = DataTable_course_table.getRecord(link);
                var copies = oRecord ? parseInt(oRecord.getData("tenant_copies"), 10) || 0 : 0;
                if (!copies) {
                    return;
                }
                YAHOO.util.Event.purgeElement(link);
                YAHOO.util.Event.addListener(link, "click", function (e) {
                    YAHOO.util.Event.preventDefault(e);
                    CreateDialog("course_table_del_dialog", {
                        width: "560px",
                        modal: true,
                        close: true,
                        visible: false,
                        fixedcenter: true,
                        constraintoviewport: true,
                        draggable: true,
                        hideaftersubmit: false,
                        isDynamic: false,
                        header: <?php echo json_encode(Lang::t('_AREYOUSURE')); ?>,
                        body: '<div id="course_table_del_dialog_message"></div>'
                            + '<form method="POST" id="course_table_del_dialog_form" action="' + link.href + '">'
                            + '<p>' + <?php echo json_encode(Lang::t('_DEL', 'standard')); ?> + ':&nbsp;<b>' + oRecord.getData("name") + '</b></p>'
                            + Courses.tenantChoice(copies)
                            + '</form>',
                        callback: function () {
                            this.destroy();
                            DataTable_course_table.refresh();
                        }
                    }).call(link, e);
                });
            });
        }, 0);

        // Attach click event to all "default course" buttons
        YAHOO.util.Event.addListener(
            YAHOO.util.Selector.query('button[id^=default_course_]'),
            "click",
            function (e) {
                YAHOO.util.Event.preventDefault(e);
                var btn = this;

                CreateDialog("coursetable_default_course_dialog", {
                    width: "500px",
                    modal: true,
                    close: true,
                    visible: false,
                    fixedcenter: true,
                    constraintoviewport: true,
                    draggable: true,
                    hideaftersubmit: false,
                    isDynamic: false,
                    header: "Are you sure?",
                    body: function () {
                        var oRecord = DataTable_course_table.getRecord(this);
                        var isDefault = oRecord.getData("is_default_course");
                        var action = isDefault ? 'remove' : 'set';
                        var coursename = oRecord.getData("name");

                        var message = isDefault
                            ? "Remove this course <strong>(" + coursename + ")</strong> from base courses for new tenants?"
                            : "Add this course <strong>(" + coursename + ")</strong> to base courses for new tenants";

                        var courseId = oRecord.getData("id");

                        // only build the wrapper when action === 'set'; on 'remove', the choice for the tenants' copies
                        var existingTenantsHtml = '';
                        var copies = parseInt(oRecord.getData("tenant_copies"), 10) || 0;
                        if (action === 'remove' && copies) {
                            existingTenantsHtml = Courses.tenantChoice(copies);
                        }
                        if (action === 'set') {
                            existingTenantsHtml = `
                                <div id="existingTenantsWrapper">
                                    <input class="check filled-in" type="checkbox" id="applyToExistingTenants" name="applyToExistingTenants" value="1">
                                    <label class="label_normal" for="applyToExistingTenants">Also apply to existing tenants</label>
                                </div>`;
                        }

                        return `
                            <form method="POST" id="default_course_dialog_form" action="ajax.adm_server.php?r=alms/course/updateDefaultCourse">
                                <input type="hidden" name="action" value="${action}">
                                <input type="hidden" name="courseId" value="${courseId}">
                                <div id="default_course_dialog_message"></div>
                                <p>${message}</p>
                                ${existingTenantsHtml}
                            </form>`;
                    },
                    callback: function (o) {
                        this.destroy();
                        DataTable_course_table.refresh();
                    },
                    undoCallback: function (){
                        var isDefault = btn.classList.contains('active') ? 1 : 0;
                        if (isDefault) {
                            btn.classList.remove('active'); // Removed
                            btn.setAttribute('aria-pressed', 'false');
                        } else {
                            btn.classList.add('active'); // Added
                            btn.setAttribute('aria-pressed', 'true');
                        }
                    }
                }).call(this, e);
            }
        );

	},
}

</script>
