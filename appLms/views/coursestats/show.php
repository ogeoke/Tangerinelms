<?php

include \FormaLms\lib\Forma::inc(_lib_ . '/formatable/include.php');
Util::get_js(FormaLms\lib\Get::rel_path('lms') . '/views/coursestats/coursestats.js', true, true);

echo getTitleArea(Lang::t('_COURSESTATS', 'menu_course'));
?>
<div class="std_block">
    <?php if (isset($result_message)) {
    echo $result_message;
} ?>
    <div class="std_block"><?php

    $columns = [
        ['key' => 'userid', 'label' => Lang::t('_USERNAME', 'standard'), 'sortable' => true, 'formatter' => 'CourseStats.useridFormatter', 'className' => 'min-cell'],
        ['key' => 'fullname', 'label' => Lang::t('_NAME', 'standard'), 'sortable' => true, 'formatter' => 'CourseStats.fullnameFormatter', 'className' => 'min-cell'],
        ['key' => 'level', 'label' => Lang::t('_LEVEL', 'standard'), 'sortable' => true, 'className' => 'min-cell'],
        ['key' => 'status', 'label' => Lang::t('_STATUS', 'standard'), 'sortable' => true, 'className' => 'min-cell', 'editor' => 'CourseStats.statusEditor'],
        ['key' => 'first_access', 'label' => Lang::t('_DATE_FIRST_ACCESS', ''), 'sortable' => true, 'className' => '', 'editor' => '', 'edit' => "{ type: 'datetime' }"],
        ['key' => 'date_complete', 'label' => Lang::t('_DATE_COMPLETE', ''), 'sortable' => true, 'className' => '', 'editor' => '', 'edit' => "{ type: 'datetime' }"],
    ];

    /*
     * { data: 'first_access', title: '<?php echo Lang::t('_DATE_FIRST_ACCESS', ''); ?>', sortable: true, edit: { type:
        'datetime' } },
        { data: 'last_access', title: '<?php echo Lang::t('_DATE_LAST_ACCESS', ''); ?>', sortable: true, edit: { type:
        'datetime' } },
        */

        foreach ($lo_list as $lo) {
        $icon = '(' . $lo->type . ')';
        $link = '';
        switch ($lo->type) {
        case 'poll':
        $link = '<a title="" href="index.php?r=lms/coursestats/show_object&id_lo=' . (int) $lo->id . '">' . $lo->title .
            '</a>';
        break;
        default:
        $link = $lo->title;
        }
        $columns[] = ['key' => 'lo_' . $lo->id, 'label' => $link . '<br />' . $icon, 'sortable' => false, 'formatter' =>
        'CourseStats.LOFormatter', 'className' => 'min-cell'];
        }

        $columns[] = ['key' => 'completed', 'label' => Lang::t('_COMPLETED', 'course'), 'sortable' => false, 'formatter'
        =>
        'CourseStats.completedFormatter', 'className' => 'min-cell'];
        $columns[] = ['key' => 'reset', 'label' => Lang::t('_RESET', 'Reset Course'), 'sortable' => false, 'formatter'
        =>
        'CourseStats.resetFormatter', 'className' => 'min-cell'];

        $fields = ['id', 'userid', 'firstname', 'lastname', 'level', 'status', 'status_id', 'completed'];
        foreach ($lo_list as $lo) {
        $fields[] = 'lo_' . $lo->id;
        }
        $a = isset($a) ? $a : null;
        $rel_actions = '
        <a href="index.php?r=coursestats/export_csv" class="ico-wt-sprite subs_csv"
            title="' . Lang::t('_EXPORT_CSV', 'report') . '">
            <span>' . Lang::t('_EXPORT_CSV', 'report') . '</span>
        </a>
        <a href="index.php?r=coursestats/export_csv3" class="ico-wt-sprite subs_csv"
            title="' . Lang::t('_EXPORT_REPORT_DETAIL_CSV', 'report') . '">
            <span>' . Lang::t('_EXPORT_REPORT_DETAIL_CSV', 'report') . '</span>
        </a>
        <a href="index.php?r=coursestats/export_Xls" class="ico-wt-sprite subs_xls"
            title="' . Lang::t('_EXPORT_REPORT_DETAIL_XLS', 'report') . '">
            <span>' . Lang::t('_EXPORT_REPORT_DETAIL_XLS', 'report') . '</span>
        </a>'; ?>

        <br><?php
    echo $rel_actions; ?>
        <br><br>

        <table class="table table-striped table-bordered display" style="width:100%; overflow: scroll" id="coursestats">
            <thead>
                <tr><?php
            foreach ($columns as $column) { ?>
                    <th scope="col"><b><?php echo $column['label']; ?></b></th><?php
            } ?>
                </tr>
            </thead>
        </table>

        <br><?php
    echo $rel_actions; ?>
        <br><br>
    </div>

    <script>
    $(function() {
        var tableId = '#coursestats';

        var tableFields = [{
                name: 'status',
                field: 'LO_status',
                date: false,
                position: 3
            },
            {
                name: 'first_access',
                field: 'first_access',
                date: true,
                position: 4
            },
            {
                name: 'date_complete',
                field: 'date_complete',
                date: true,
                position: 5
            },
        ];

        $(tableId).FormaTable({
            processing: true,
            serverSide: true,
            /*columns: [
<?php foreach ($columns as $column) { ?>
        { data: "<?php echo $column['key']; ?>", title: "<?php echo $column['label']; ?>", orderable: "<?php echo $column['sortable']; ?>" <?php if (array_key_exists('edit', $column)) {
        echo ', edit' . $column['edit'];
    }?> },
      <?php } ?>
    ],*/
            scrollX: true,
            order: [
                [0, "asc"]
            ],
            ajax: {
                url: 'ajax.server.php?r=coursestats/gettabledata',
                type: "POST",
                complete: function(json) {
                    var tr = $(tableId).find('> tbody > tr');

                    $.each(tableFields, function(i, item) {
                        $(tr).find('> td:nth-child(' + item.position + ')').attr(
                            'data-field',
                            item.name);
                    });

                    $(tr).each(function() {
                        var resetButton = '<?php
                            $_url = 'index.php?r=coursestats/resetCourse&amp;id_user=' . (int) $id_user . '&amp;id_course=' . (int) $id_course;
                            $_title = Lang::t('_RESET', 'course');
                            echo '<a href="' . $_url . '" title="' . $_title . '" class="reset-course"><span>' . $_title . '</span></a>';
                        ?>';
                        $(this).find('td:last').append(resetButton);
                    });
                },
            },
        });
    });

    $(document).on('click', '.reset-course', function(e) {
        e.preventDefault();
        if (confirm("Are you sure you want to reset this course progress for this user? All Learning Objects will be reset. This action is irreversible")) {
            window.location.href = $(this).attr('href');
        }
    });
    </script>
