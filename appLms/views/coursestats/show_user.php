<?php

include \Tangerine365\lib\Tangerine365::inc(_lib_ . '/formatable/include.php');

$csvUrl = 'index.php?r=coursestats/export_csv2&id_user=' . (int) $id_user;
$xlsUrl = 'index.php?r=coursestats/export_xls2&id_user=' . (int) $id_user;
$fullName = trim($info->firstname . ' ' . $info->lastname);
$esc = function ($value) {
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
};
?>
<?php if (use1GovBranding()) {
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
<div class="cs-page">
    <a class="cs-back" href="<?php echo $esc($base_url); ?>"><i data-lucide="arrow-left"></i><span>Back to users/objects grid</span></a>

    <div class="cs-head">
        <div class="cs-head-text">
            <h1 class="cs-heading">User learning activity</h1>
        </div>
        <div class="cs-head-actions">
            <a href="<?php echo $esc($csvUrl); ?>" class="cs-btn cs-btn-outline" title="<?php echo Lang::t('_EXPORT_CSV', 'report'); ?>">
                <i data-lucide="file"></i><span><?php echo Lang::t('_EXPORT_CSV', 'report'); ?></span>
            </a>
            <a href="<?php echo $esc($xlsUrl); ?>" class="cs-btn cs-btn-outline" title="<?php echo Lang::t('_EXPORT_XLS', 'report'); ?>">
                <i data-lucide="file-spreadsheet"></i><span><?php echo Lang::t('_EXPORT_XLS', 'report'); ?></span>
            </a>
        </div>
    </div>

    <div class="cs-summary">
        <div><strong><?php echo Lang::t('_NAME', 'standard'); ?>:</strong> <?php echo $esc($fullName); ?></div>
        <div><strong><?php echo Lang::t('_USERNAME', 'standard'); ?>:</strong> <?php echo $esc($info->userid); ?></div>
        <div><strong>Course status:</strong> <?php echo $esc($info->course_status); ?></div>
        <div><strong>First access:</strong> <?php echo $esc($info->first_access); ?></div>
        <div><strong><?php echo Lang::t('_COMPLETED', 'course'); ?>:</strong> <?php echo $esc($info->date_complete); ?></div>
    </div>

    <div class="cs-card cs-table-card">
        <div class="cs-card-head">
            <h2 class="cs-card-title">Learning objects</h2>
            <div class="cs-search-slot"></div>
        </div>
        <div class="cs-table-wrap">
            <table class="table table-striped table-bordered display cs-table cs-activity-table" style="width:100%" id="coursestats"></table>
        </div>
    </div>
</div>
<?php } ?>

<script>
$(function() {
    var typeLabels = {
        test: 'Test', scormorg: 'SCORM', poll: 'Poll', htmlpage: 'Page', item: 'File', faq: 'FAQ',
        glossary: 'Glossary', link: 'Link', video: 'Video', authoring: 'Authoring', folder: 'Folder'
    };
    var statusLabels = {
        'failed': <?php echo json_encode(Lang::t('failed', 'standard')); ?>,
        'incomplete': <?php echo json_encode(Lang::t('incomplete', 'standard')); ?>,
        'not attempted': <?php echo json_encode(Lang::t('not_attempted', 'standard')); ?>,
        'attempted': <?php echo json_encode(Lang::t('attempted', 'standard')); ?>,
        'in-progress': <?php echo json_encode(Lang::t('in-progress', 'standard')); ?>,
        'completed': <?php echo json_encode(Lang::t('completed', 'standard')); ?>,
        'passed': <?php echo json_encode(Lang::t('passed', 'standard')); ?>
    };
    var statusTypes = {
        'failed': 'danger', 'incomplete': 'progress', 'not attempted': 'muted', 'attempted': 'progress',
        'in-progress': 'progress', 'completed': 'done', 'passed': 'done'
    };
    var never = <?php echo json_encode(Lang::t('_NEVER', '')); ?>;
    var chevron = '<svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m9 18 6-6-6-6"/></svg>';

    function esc(value) {
        return $('<div>').text(value == null ? '' : value).html();
    }

    function dateCell(data, type) {
        if (type !== 'display') {
            return data;
        }
        return data ? esc(data) : '<span class="cs-muted">' + esc(never) + '</span>';
    }

    var table = $('#coursestats').FormaTable({
        rowId: "id",
        processing: true,
        serverSide: true,
        columns: [{
                data: 'id',
                title: '<?php echo Lang::t('_ID.', 'standard'); ?>',
                sortable: true,
                visible: false
            },
            {
                data: 'path',
                title: 'Order',
                sortable: true
            },
            {
                data: 'LO_name',
                title: '<?php echo Lang::t('_NAME', 'standard'); ?>',
                sortable: true,
                render: function(data, type, row, meta) {
                    if (type === 'display') {
                        return '<a class="cs-user-link" href="index.php?r=lms/coursestats/show_user_object&id_user=' +
                            <?php echo (int) $id_user; ?> + '&id_lo=' + row.id + '&from_user=1">' +
                            data + '</a>';
                    } else {
                        return data;
                    }
                }
            },
            {
                data: 'LO_type',
                title: '<?php echo Lang::t('_TYPE', 'standard'); ?>',
                sortable: true,
                render: function(data, type) {
                    return type === 'display' ? esc(typeLabels[data] || (data ? data.charAt(0).toUpperCase() + data.slice(1) : '')) : data;
                }
            },
            {
                data: 'LO_status',
                title: '<?php echo Lang::t('_STATUS', 'standard'); ?>',
                sortable: true,
                render: function(data, type) {
                    if (type !== 'display') {
                        return data;
                    }
                    return '<span class="cs-pill cs-pill-' + (statusTypes[data] || 'muted') + '">' + esc(statusLabels[data] || data) + '</span>';
                },
                edit: {
                    type: 'select',
                    options: {
                        'failed': <?php echo json_encode(Lang::t('failed', 'standard')); ?>,
                        'incomplete': <?php echo json_encode(Lang::t('incomplete', 'standard')); ?>,
                        'not attempted': <?php echo json_encode(Lang::t('not_attempted', 'standard')); ?>,
                        'attempted': <?php echo json_encode(Lang::t('attempted', 'standard')); ?>,
                        'in-progress': <?php echo json_encode(Lang::t('in-progress', 'standard')); ?>,
                        'completed': <?php echo json_encode(Lang::t('completed', 'standard')); ?>,
                        'passed': <?php echo json_encode(Lang::t('passed', 'standard')); ?>
                    }
                }
            },
            {
                data: 'first_access',
                title: 'First access',
                sortable: true,
                render: dateCell,
                edit: {
                    type: 'datetime'
                }
            },
            {
                data: 'last_access',
                title: 'Last access',
                sortable: true,
                render: dateCell,
                edit: {
                    type: 'datetime'
                }
            },
            {
                data: 'history',
                title: 'Details',
                sortable: false,
                className: 'cs-details-cell',
                render: function(data, type) {
                    return type === 'display' ?
                        '<button type="button" class="cs-expand" aria-expanded="false" aria-label="Show details">' + chevron + '</button>' :
                        '';
                }
            },
            {
                data: 'totaltime',
                title: '<?php echo Lang::t('_ACCESS_TOTAL_TIME', 'standard'); ?>',
                sortable: false,
                visible: false
            },
            {
                data: 'score',
                title: '<?php echo Lang::t('_SCORE', 'standard'); ?>',
                sortable: false,
                visible: false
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
                id_user: <?php echo (int) $id_user; ?>,
                id_course: <?php echo (int) $id_course; ?>
            },
            id: 'id_lo'
        }
    });

    var api = $('#coursestats').DataTable();
    var card = $('#coursestats').closest('.cs-card');
    var filter = $('#coursestats_filter');
    filter.find('input').attr('placeholder', 'Search learning objects').attr('aria-label', 'Search learning objects');
    card.find('.cs-search-slot').append(filter);

    function updateInfo() {
        var i = api.page.info();
        $('#coursestats_info').text(i.recordsDisplay === 0 ? 'No learning objects' :
            'Showing ' + (i.start + 1) + ' to ' + i.end + ' of ' + i.recordsDisplay + ' learning objects');
    }
    $('#coursestats').on('draw.dt', updateInfo);
    updateInfo();

    // the sessions of a learning object open under its row
    function detailsHtml(data) {
        var attempts = [];
        $('<div>').html(data.history || '').find('table.timesDetail tr').each(function(i) {
            var cells = $(this).children('td');
            if (cells.length >= 5 && !$(cells[1]).find('b').length) {
                attempts.push({
                    label: $.trim($(cells[0]).text()),
                    start: $.trim($(cells[1]).text()),
                    end: $.trim($(cells[2]).text()),
                    duration: $.trim($(cells[3]).text()),
                    result: $.trim($(cells[4]).text())
                });
            }
        });

        // the total access time and the score go on the same row as the last session
        var extra = [];
        if (data.totaltime) {
            extra.push('<div class="cs-detail"><span><?php echo addslashes(Lang::t('_ACCESS_TOTAL_TIME', 'standard')); ?></span><strong>' + esc(data.totaltime) + '</strong></div>');
        }
        if (data.score !== null && data.score !== undefined && data.score !== '') {
            extra.push('<div class="cs-detail"><span><?php echo addslashes(Lang::t('_SCORE', 'standard')); ?></span><strong>' + esc(data.score) + '</strong></div>');
        }
        var html = '<div class="cs-details">';
        if (!attempts.length) {
            html += '<p class="cs-muted">No sessions recorded for this learning object.</p>';
            if (extra.length) {
                html += '<div class="cs-details-grid">' + extra.join('') + '</div>';
            }
        }
        $.each(attempts, function(i, a) {
            html += '<div class="cs-details-grid">' +
                (attempts.length > 1 ? '<div class="cs-detail cs-detail-attempt"><span>Session</span><strong>' + esc(a.label || (i + 1)) + '</strong></div>' : '') +
                '<div class="cs-detail"><span>Session start</span><strong>' + esc(a.start || '-') + '</strong></div>' +
                '<div class="cs-detail"><span>Session end</span><strong>' + esc(a.end || '-') + '</strong></div>' +
                '<div class="cs-detail"><span>Duration</span><strong>' + esc(a.duration || 'Not recorded') + '</strong></div>' +
                '<div class="cs-detail"><span>Result</span><strong>' + esc(a.result ? a.result.charAt(0).toUpperCase() + a.result.slice(1) : '-') + '</strong></div>' +
                (i === attempts.length - 1 ? extra.join('') : '') +
                '</div>';
        });
        return html + '</div>';
    }

    $('#coursestats tbody').on('click', '.cs-expand', function(e) {
        e.preventDefault();
        e.stopPropagation();
        var btn = $(this);
        var tr = btn.closest('tr');
        var row = api.row(tr);
        if (row.child.isShown()) {
            row.child.hide();
            tr.removeClass('cs-open');
            btn.attr('aria-expanded', 'false');
        } else {
            row.child(detailsHtml(row.data()), 'cs-details-row').show();
            tr.addClass('cs-open');
            btn.attr('aria-expanded', 'true');
        }
    });
});
</script>
