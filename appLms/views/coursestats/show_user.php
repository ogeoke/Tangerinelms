<?php

include \Tangerine365\lib\Tangerine365::inc(_lib_ . '/formatable/include.php');

  $rel_actions = '<a href="index.php?r=coursestats/export_csv2&id_user=' . $id_user . '" class="ico-action subs_csv" title="' . Lang::t('_EXPORT_CSV', 'report') . '"><i data-lucide="file-text" aria-hidden="true"></i>'
          . '<span>' . Lang::t('_EXPORT_CSV', 'report') . '</span></a>';
  $rel_actions .= '<a href="index.php?r=coursestats/export_xls2&id_user=' . $id_user . '" class="ico-action subs_xls" title="' . Lang::t('_EXPORT_XLS', 'report') . '"><i data-lucide="file-spreadsheet" aria-hidden="true"></i>'
          . '<span>' . Lang::t('_EXPORT_XLS', 'report') . '</span></a>';
?>
<style type="text/css">
table.dataTable {
    overflow-x: scroll;
}

#coursestats td:nth-child(1),
#coursestats th:nth-child(1) {
    display: none;
}
</style>
<?php if (useNewUi()) {
    // 1Gov: header with the exports and the way back, the learner's course facts as tiles, the same grid below
    $og_name = trim($info->firstname . ' ' . $info->lastname) ?: $info->userid;
    echo getContentHeader('Learner progress', [], strip_tags((string) $og_name) . ' (' . strip_tags((string) $info->userid) . ') on each learning object of this course.', [
        ['label' => 'Users/objects grid', 'class' => 'btn btn-default', 'url' => $base_url, 'icon' => '<i data-lucide="arrow-left" aria-hidden="true"></i>'],
        ['label' => Lang::t('_EXPORT_CSV', 'report'), 'class' => 'btn btn-default', 'url' => 'index.php?r=coursestats/export_csv2&id_user=' . (int) $id_user, 'icon' => '<i data-lucide="file-down" aria-hidden="true"></i>'],
        ['label' => Lang::t('_EXPORT_XLS', 'report'), 'class' => 'btn btn-default', 'url' => 'index.php?r=coursestats/export_xls2&id_user=' . (int) $id_user, 'icon' => '<i data-lucide="file-spreadsheet" aria-hidden="true"></i>'],
    ]);
    $og_e = static fn ($v) => htmlspecialchars(strip_tags((string) $v), ENT_QUOTES, 'UTF-8', false); ?>
<div class="std_block og-cstats og-cstats--grid">
    <ul class="og-cstats__tiles">
        <li class="og-cstats__tile"><span class="og-cstats__tile-value og-cstats__tile-value--sm"><?php echo $og_e($info->course_status ?: '—'); ?></span><span class="og-cstats__tile-label"><?php echo Lang::t('_STATUS', 'course'); ?></span></li>
        <li class="og-cstats__tile"><span class="og-cstats__tile-value og-cstats__tile-value--sm"><?php echo $og_e($info->first_access); ?></span><span class="og-cstats__tile-label"><?php echo Lang::t('_DATE_FIRST_ACCESS', 'course'); ?></span></li>
        <li class="og-cstats__tile"><span class="og-cstats__tile-value og-cstats__tile-value--sm"><?php echo $og_e($info->date_complete); ?></span><span class="og-cstats__tile-label"><?php echo Lang::t('_COMPLETED', 'course'); ?></span></li>
    </ul>
    <section class="og-panel og-cstats__panel">
        <header class="og-panel__head"><div><h2 class="og-panel__title">Learning objects</h2>
            <p class="og-panel__sub">Open an object for its attempts; edit a status or date inline where allowed.</p></div></header>
        <div class="dtable-responsive"><table class="table table-striped table-bordered display" style="width:100%" id="coursestats"></table></div>
    </section>
</div>
<?php } else { ?>
<div class="std_block">
    <table style="width:100%">
        <tr>
            <td colspan="1"><?php echo '<b>' . Lang::t('_USERNAME', 'standard') . '</b>: ' . $info->userid; ?></td>
            <td colspan="2">
                <?php echo '<b>' . Lang::t('_NAME', 'standard') . '</b>: ' . $info->firstname . ' ' . $info->lastname; ?>
            </td>
        </tr>
        <tr>
            <td><?php echo '<b>' . Lang::t('_STATUS', 'course') . '</b>: ' . $info->course_status; ?></td>
            <td><?php echo '<b>' . Lang::t('_DATE_FIRST_ACCESS', 'course') . '</b>: ' . $info->first_access; ?></td>
            <td><?php echo '<b>' . Lang::t('_COMPLETED', 'course') . '</b>: ' . $info->date_complete; ?></td>
        </tr>
    </table>

    <br><?php
  echo $rel_actions; ?>
    <br><br>

    <table class="table table-striped table-bordered display" style="width:100%" id="coursestats"></table>

    <br><?php
  echo $rel_actions; ?>
    <br><br>
    <?php
  echo getBackUi($base_url, Lang::t('_BACK', 'standard'));
?>
</div>
<?php } ?>

<script>
$(function() {
    var table = $('#coursestats').FormaTable({
        rowId: "id",
        processing: true,
        serverSide: true,
        columns: [{
                data: 'id',
                title: '<?php echo Lang::t('_ID.', 'standard'); ?>',
                sortable: true
            },
            {
                data: 'path',
                title: '<?php echo Lang::t('_ORD.', 'standard'); ?>',
                sortable: true
            },
            {
                data: 'LO_name',
                title: '<?php echo Lang::t('_NAME', 'standard'); ?>',
                sortable: true,
                render: function(data, type, row, meta) {
                    if (type === 'display') {
                        return '<a href="index.php?r=lms/coursestats/show_user_object&id_user=' +
                            <?php echo $id_user; ?> + '&id_lo=' + row.id + '&from_user=1">' +
                            data + '</a>';
                    } else {
                        return data;
                    }
                }
            },
            {
                data: 'LO_type',
                title: '<?php echo Lang::t('_TYPE', 'standard'); ?>',
                sortable: true
            },
            {
                data: 'LO_status',
                title: '<?php echo Lang::t('_STATUS', 'standard'); ?>',
                sortable: true,
                edit: {
                    type: 'select',
                    options: {
                        'failed': '<?php echo Lang::t('failed', 'standard'); ?>',
                        'incomplete': '<?php echo Lang::t('incomplete', 'standard'); ?>',
                        'not attempted': '<?php echo Lang::t('not_attempted', 'standard'); ?>',
                        'attempted': '<?php echo Lang::t('attempted', 'standard'); ?>',
                        'in-progress': '<?php echo Lang::t('in-progress', 'standard'); ?>',
                        'completed': '<?php echo Lang::t('completed', 'standard'); ?>',
                        'passed': '<?php echo Lang::t('passed', 'standard'); ?>'
                    }
                }
            },
            {
                data: 'first_access',
                title: '<?php echo Lang::t('_DATE_FIRST_ACCESS', ''); ?>',
                sortable: true,
                edit: {
                    type: 'datetime'
                }
            },
            {
                data: 'last_access',
                title: '<?php echo Lang::t('_DATE_LAST_ACCESS', ''); ?>',
                sortable: true,
                edit: {
                    type: 'datetime'
                }
            },
            {
                data: 'history',
                title: '<?php echo Lang::t('_ACCESS_DETAIL', 'standard'); ?>',
                sortable: false
            },
            {
                data: 'totaltime',
                title: '<?php echo Lang::t('_ACCESS_TOTAL_TIME', 'standard'); ?>',
                sortable: false // not sortable server-side
            },
            {
                data: 'score',
                title: '<?php echo Lang::t('_SCORE', 'standard'); ?>',
                sortable: false // not sortable server-side
            }
        ],
        ajax: {
            url: "<?php echo getCurrentSiteUrl(); ?>appLms/ajax.server.php?r=coursestats/getusertabledata",
            type: "GET",
            data: function(d) {
                // keep DataTables' start/length/search/order (getusertabledata pages, sorts and filters with them);
                // returning only id_user always showed the first page in the default order
                d.id_user = <?php echo (int) $id_user; ?>;
                return d;
            }
        },
        order: [
            [1, "asc"]
        ],
        edit: {
            url: "<?php echo getCurrentSiteUrl(); ?>appLms/ajax.server.php?r=coursestats/user_inline_editor",
            type: "POST",
            data: {
                id_user: <?php echo $id_user; ?>,
                id_course: <?php echo $id_course; ?>
            },
            id: 'id_lo'
        }
    });
});
</script>
