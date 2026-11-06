<?php

include \Tangerine365\lib\Tangerine365::inc(_lib_ . '/formatable/include.php');
Util::get_js(Tangerine365\lib\Get::rel_path('lms') . '/views/coursestats/coursestats.js', true, true);

$loTypeLabels = ['test' => 'Test', 'scormorg' => 'SCORM', 'poll' => 'Poll', 'htmlpage' => 'Page', 'item' => 'File', 'faq' => 'FAQ', 'glossary' => 'Glossary', 'link' => 'Link', 'video' => 'Video', 'authoring' => 'Authoring', 'folder' => 'Folder'];

$columns = [
    ['label' => 'User'],
    ['label' => Lang::t('_LEVEL', 'standard')],
    ['label' => 'Course status'],
    ['label' => 'First access'],
    ['label' => Lang::t('_COMPLETED', 'course')],
];

$loHeads = [];
foreach ($lo_list as $lo) {
    $title = htmlspecialchars((string) $lo->title, ENT_QUOTES, 'UTF-8');
    switch ($lo->type) {
        case 'poll':
            $title = '<a title="" href="index.php?r=lms/coursestats/show_object&id_lo=' . (int) $lo->id . '">' . $title . '</a>';
            break;
    }
    $typeLabel = $loTypeLabels[$lo->type] ?? ucfirst((string) $lo->type);
    $loHeads[] = ['label' => '<span class="cs-lo-title">' . $title . '</span><span class="cs-lo-type">' . htmlspecialchars($typeLabel, ENT_QUOTES, 'UTF-8') . '</span>'];
}
$columns = array_merge($columns, $loHeads, [['label' => Lang::t('_RESET', 'Reset Course')]]);
$loCount = count($loHeads);
?>
<div class="cs-page">
    <div class="cs-card cs-grid-card">
        <div class="cs-card-head cs-card-head-wrap">
            <div>
                <h1 class="cs-heading cs-heading-card"><?php echo Lang::t('_COURSESTATS', 'menu_course'); ?></h1>
                <p class="cs-subtitle">Compare learner progress across course activities.</p>
            </div>
            <div class="cs-card-tools">
                <a href="index.php?r=coursestats/export_csv" class="cs-btn cs-btn-outline" title="<?php echo Lang::t('_EXPORT_CSV', 'report'); ?>">
                    <i data-lucide="file-spreadsheet"></i><span><?php echo Lang::t('_EXPORT_CSV', 'report'); ?></span>
                </a>
                <div class="cs-search-slot"></div>
            </div>
        </div>
        <?php if (!empty($result_message)) {
    echo '<div class="cs-message">' . $result_message . '</div>';
} ?>
        <div class="cs-table-wrap">
            <table class="table table-striped table-bordered display cs-table cs-grid-table" style="width:100%" id="coursestats">
                <thead>
                    <tr><?php
                foreach ($columns as $column) { ?>
                    <th scope="col"><?php echo $column['label']; ?></th><?php
                } ?>
                    </tr>
                </thead>
            </table>
        </div>
    </div>
</div>

<script>
    $(function() {
        var tableId = '#coursestats';
        var loCount = <?php echo (int) $loCount; ?>;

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

        var api = $(tableId).DataTable();
        var card = $(tableId).closest('.cs-card');
        var filter = $('#coursestats_filter');
        filter.find('input').attr('placeholder', 'Search users...').attr('aria-label', 'Search users');
        card.find('.cs-search-slot').append(filter);

        // the learning objects share a heading above their columns
        if (loCount > 0) {
            $(tableId).find('thead').prepend(
                '<tr class="cs-group-row"><th colspan="5" class="cs-gh-blank"></th>' +
                '<th colspan="' + loCount + '" class="cs-gh-group">Learning objects</th>' +
                '<th class="cs-gh-blank"></th></tr>'
            );
        }

        function updateInfo() {
            var i = api.page.info();
            $('#coursestats_info').text(i.recordsDisplay === 0 ? 'No users' :
                'Showing ' + (i.start + 1) + '-' + i.end + ' of ' + i.recordsDisplay + ' users');
        }
        $(tableId).on('draw.dt', updateInfo);
        updateInfo();
    });

    $(document).on('click', '.reset-course', function(e) {
        e.preventDefault();
        if (confirm("Are you sure you want to reset this course progress for this user? All Learning Objects will be reset. This action is irreversible")) {
            window.location.href = $(this).attr('href');
        }
    });
</script>
