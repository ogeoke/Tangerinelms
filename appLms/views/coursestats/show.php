<?php

include \Tangerine365\lib\Tangerine365::inc(_lib_ . '/formatable/include.php');
Util::get_js(Tangerine365\lib\Get::rel_path('lms') . '/views/coursestats/coursestats.js', true, true);

$og = useNewUi();
if ($og) {
    // 1Gov: header with the export, summary tiles and per-object completion from the controller's own data
    // (total_users, lo_list, lo_totals); the grid below is unchanged (same table id, AJAX source and handlers)
    echo getContentHeader('Users/objects grid', [], 'Every learner against every learning object of the course.',
        [['label' => Lang::t('_EXPORT_CSV', 'report'), 'class' => 'btn btn-default', 'url' => 'index.php?r=coursestats/export_csv', 'icon' => '<i data-lucide="file-down" aria-hidden="true"></i>']]);
}
if (!$og) {
    echo getTitleArea(Lang::t('_COURSESTATS', 'menu_course'));
}
?>
<div class="std_block<?php echo $og ? ' og-cstats og-cstats--grid' : ''; ?>">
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

        foreach ($lo_list as $lo) {
            $icon = $og ? '<span class="og-cstats__lo-type">' . htmlspecialchars(CoursestatsLmsController::loTypeLabel($lo->type), ENT_QUOTES, 'UTF-8') . '</span>' : '(' . $lo->type . ')';
            $link = '';
            switch ($lo->type) {
                case 'poll':
                    $link = '<a title="" href="index.php?r=lms/coursestats/show_object&id_lo=' . (int) $lo->id . '">' . $lo->title . '</a>';
                    break;
                default:
                    $link = $lo->title;
            }
            $columns[] = ['key' => 'lo_' . $lo->id, 'label' => $link . '<br />' . $icon, 'sortable' => false, 'formatter' =>'CourseStats.LOFormatter', 'className' => 'min-cell'];
        }

        $columns[] = ['key' => 'completed', 'label' => Lang::t('_COMPLETED', 'course'), 'sortable' => false, 'formatter'=>'CourseStats.completedFormatter', 'className' => 'min-cell'];
        $columns[] = ['key' => 'reset', 'label' => Lang::t('_RESET', 'Reset Course'), 'sortable' => false, 'formatter'=>'CourseStats.resetFormatter', 'className' => 'min-cell'];

        $fields = ['id', 'userid', 'firstname', 'lastname', 'level', 'status', 'status_id', 'completed'];
        foreach ($lo_list as $lo) {
            $fields[] = 'lo_' . $lo->id;
        }

        $a = isset($a) ? $a : null;
        $rel_actions = '
        <a href="index.php?r=coursestats/export_csv" class="ico-action subs_csv"
            title="' . Lang::t('_EXPORT_CSV', 'report') . '"><i data-lucide="file-text" aria-hidden="true"></i>
            <span>' . Lang::t('_EXPORT_CSV', 'report') . '</span>
        </a>';
        ?>

        <?php if ($og) {
            $og_users = (int) $total_users;
            $og_los = is_array($lo_list) ? count($lo_list) : 0;
            $og_rows = '';
            foreach ($lo_list as $lo) {
                $done = (int) ($lo_totals[$lo->id] ?? 0);
                $pct = $og_users > 0 ? round($done / $og_users * 100) : 0;
                $og_rows .= '<li class="og-cstats__lo"><span class="og-cstats__lo-name">' . htmlspecialchars(strip_tags((string) $lo->title), ENT_QUOTES, 'UTF-8', false)
                    . ' <span class="og-cstats__lo-type">' . htmlspecialchars(CoursestatsLmsController::loTypeLabel($lo->type), ENT_QUOTES, 'UTF-8') . '</span></span>'
                    . '<div class="og-cstats__bar"><div class="progress" role="progressbar" aria-label="Learners who completed it" aria-valuemin="0" aria-valuemax="100" aria-valuenow="' . $pct . '"><div class="progress-bar" style="width:' . $pct . '%"></div></div>'
                    . '<span>' . $done . ' / ' . $og_users . '</span></div></li>';
            }
            echo '<ul class="og-cstats__tiles">'
                . '<li class="og-cstats__tile"><span class="og-cstats__tile-value">' . $og_users . '</span><span class="og-cstats__tile-label">Learners</span></li>'
                . '<li class="og-cstats__tile"><span class="og-cstats__tile-value">' . $og_los . '</span><span class="og-cstats__tile-label">Learning objects</span></li>'
                . '</ul>'
                . ($og_los > 0 ? '<section class="og-panel og-cstats__panel"><header class="og-panel__head"><div><h2 class="og-panel__title">Completion by learning object</h2>'
                    . '<p class="og-panel__sub">Learners who completed or passed each object.</p></div></header><ul class="og-cstats__los">' . $og_rows . '</ul></section>' : '')
                . '<section class="og-panel og-cstats__panel"><header class="og-panel__head"><div><h2 class="og-panel__title">Learners and objects</h2>'
                . '<p class="og-panel__sub">Search, sort and page through the grid; edit a status or date inline where allowed.</p></div></header>';
        } else { ?>
        <br><?php
    echo $rel_actions; ?>
        <br><br>
        <?php } ?>
        <div class="dtable-responsive">
            <table class="table table-striped table-bordered display" style="width:100%; overflow: scroll" id="coursestats">
                <thead>
                    <tr><?php
                foreach ($columns as $column) { ?>
                    <th scope="col"><b><?php echo $column['label']; ?></b></th><?php
                } ?>
                                </tr>
                </thead>
            </table>
        </div>
        <?php if ($og) {
            echo '</section>';
        } else { ?>
        <br><?php
    echo $rel_actions; ?>
        <br><br>
        <?php } ?>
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
                },
            },
        });
    });

    // SweetAlert2 (loaded by the base layout), not the browser's blocking confirm()
    $(document).on('click', '.reset-course', function(e) {
        e.preventDefault();
        var href = $(this).attr('href');
        Swal.fire({
            icon: 'warning',
            title: 'Reset course progress?',
            text: 'All Learning Objects will be reset for this user. This action is irreversible.',
            showCancelButton: true,
            confirmButtonText: 'Reset progress',
            cancelButtonText: 'Cancel',
            focusCancel: true,
            reverseButtons: true,
            // the theme styles SweetAlert's buttons; only the destructive action takes the theme's red
            confirmButtonColor: getComputedStyle(document.body).getPropertyValue('--og-destructive').trim() || '#dc2626'
        }).then(function (result) {
            if (result.isConfirmed) {
                window.location.href = href;
            }
        });
    });
    </script>
