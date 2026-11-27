<?php

/*
 * Tangerine365 - The E-Learning Suite
 *
 * The look of the report pages: the catalogue of report kinds, the steps of the builder and the status of a report.
 */

defined('IN_TANGERINE365') or exit('Direct access is forbidden.');

/** the report kinds the builder offers: category (lms_report.id_report) => its types (columns_filter_category) */
function report_ui_catalog(): array
{
    return [
        2 => [
            'label' => 'User reports',
            'desc' => 'One row per learner: progress, scores and activity.',
            'icon' => 'user-round',
            'types' => [
                'courses' => ['Course progress', 'Enrolment, status, score and time spent per course.', 'book-open-check'],
                'LO' => ['Learning objects', 'Status, score and time for every learning object.', 'layers'],
                'TESTSTAT' => ['Test results', 'Test scores and attempts per learner.', 'clipboard-check'],
                'delay' => ['Delay analysis', 'Learners who are behind on their courses.', 'alarm-clock'],
                'competences' => ['Competences', 'Competences each learner has gained.', 'award'],
                'communications' => ['Communications', 'Which learners have seen each communication.', 'megaphone'],
                'games' => ['Contests', 'Learner participation in corporate contests.', 'trophy'],
            ],
        ],
        4 => [
            'label' => 'Course reports',
            'desc' => 'One row per course: enrolments, completion and ratings.',
            'icon' => 'library',
            'types' => [
                'users' => ['Enrolment summary', 'Enrolled, in progress and completed learners per course.', 'users-round'],
                'course_valutation' => ['Course ratings', 'How learners rated each course (from polls).', 'star'],
                'doc_valutation' => ['Teacher ratings', 'How learners rated the teachers (from polls).', 'graduation-cap'],
            ],
        ],
        5 => [
            'label' => 'Aggregate reports',
            'desc' => 'Totals for a group of users or groups.',
            'icon' => 'chart-column',
            'types' => [
                'courses' => ['By course', 'Totals per course for the chosen users or groups.', 'book-open'],
                'coursecategories' => ['By course category', 'Totals per course category.', 'folder-tree'],
                'time' => ['By year', 'Totals per year.', 'calendar-range'],
                'communications' => ['Communications', 'Reach of each communication.', 'megaphone'],
                'games' => ['Contests', 'Participation in corporate contests.', 'trophy'],
            ],
        ],
    ];
}

/** "Users · Course progress", for a saved report */
function report_ui_type_label($idReport, $cat): string
{
    $catalog = report_ui_catalog();
    $category = $catalog[(int) $idReport] ?? null;
    if (!$category) {
        return '';
    }
    $type = $category['types'][$cat][0] ?? (string) $cat;

    return preg_replace('/ reports$/', '', $category['label']) . ' · ' . $type;
}

/** the style sheet and the script of the report pages, once per page */
function report_ui_assets(): void
{
    static $done = false;
    if ($done) {
        return;
    }
    $done = true;
    $base = Tangerine365\lib\Get::rel_path('lms') . '/admin/modules/report/';
    $v = '?v=' . filemtime(__DIR__ . '/report_ui.css');
    cout('<link rel="stylesheet" type="text/css" href="' . $base . 'report_ui.css' . $v . '" />', 'page_head');
}

/**
 * The header of a builder page: breadcrumbs, title and the steps.
 * $step: 1 details, 2 selection, 3 columns, 4 results.
 */
function report_ui_header(string $title, int $step, string $subtitle = '', bool $edit = false, array $actions = []): string
{
    report_ui_assets();
    $crumbs = [
        ['label' => Lang::t('_REPORT', 'report'), 'url' => 'index.php?modname=report&amp;op=reportlist'],
        ['label' => $edit ? 'Edit report' : 'New report'],
    ];

    return getContentHeader($title, $crumbs, $subtitle !== '' ? $subtitle : null, $actions) . report_ui_steps($step);
}

function report_ui_steps(int $current): string
{
    $steps = [1 => 'Details', 2 => 'Selection', 3 => 'Columns & filters', 4 => 'Results'];
    $out = '<ol class="rb-steps" aria-label="Report builder steps">';
    foreach ($steps as $n => $label) {
        $state = $n < $current ? 'is-done' : ($n === $current ? 'is-current' : '');
        $out .= '<li class="' . $state . '"' . ($n === $current ? ' aria-current="step"' : '') . '>'
            . '<span class="rb-step-dot">' . ($n < $current ? '<i data-lucide="check" aria-hidden="true"></i>' : $n) . '</span>'
            . '<span class="rb-step-label">' . $label . '</span></li>';
    }

    return $out . '</ol>';
}

/** the status of a report's files: [label, css modifier, icon] */
function report_ui_status($status): array
{
    switch ($status) {
        case 'completed':
            return ['Ready', 'ok', 'circle-check'];
        case 'processing':
            return ['Generating', 'busy', 'loader'];
        case 'pending':
            return ['Queued', 'wait', 'clock'];
        case 'failed':
            return ['Failed', 'bad', 'circle-alert'];
        default:
            return ['Not generated', 'none', 'circle-dashed'];
    }
}

/** the title of a builder step: the report's name once it has one */
function report_ui_step_title($data): string
{
    $name = trim((string) ($data['report_name'] ?? ''));

    return $name !== '' ? $name : 'New report';
}

/** where the "selection" step of a report is, to go back to it from the columns */
function report_ui_selection_url($data, $modid = 0): string
{
    $id = (int) ($data['id_report'] ?? 0);
    $suffix = $modid ? '_' . (int) $modid : '';
    switch ($id) {
        case 2:
            return 'index.php?r=adm/userselector/show&amp;showSelectAll=true&amp;instance=reportuser&amp;id=2' . $suffix;
        case 5:
            $tabs = ($data['rows_filter']['selection_type'] ?? 'users') === 'groups'
                ? '&amp;tab_filters[]=group&amp;tab_filters[]=org&amp;tab_filters[]=role'
                : '&amp;tab_filters[]=user';

            return 'index.php?r=adm/userselector/show&amp;instance=reportuser&amp;id=5' . $suffix . $tabs;
        default:
            return $modid ? 'index.php?modname=report&amp;op=modify_rows&amp;modid=' . (int) $modid : 'index.php?modname=report&amp;op=report_rows_filter';
    }
}

/**
 * Helps on the columns step that the report classes draw: select all / clear per group, a live count of the
 * chosen columns next to the save button, and no saving a report without columns. It leaves the fields as they are.
 */
function report_ui_columns_script(): string
{
    return <<<'HTML'
<script>
(function () {
  function start() {
    if (document.getElementById('rc-root')) { return; } // the columns step has its own picker
    var page = document.querySelector('.rpt-page');
    if (!page) { return; }
    var groups = Array.prototype.filter.call(page.querySelectorAll('fieldset'), function (fs) { return !fs.closest('#other_options'); });
    var all = [];
    groups.forEach(function (fs) {
      var boxes = Array.prototype.slice.call(fs.querySelectorAll('input[type=checkbox]'));
      if (!boxes.length) { if (!fs.querySelector('input, select, textarea')) { fs.hidden = true; } return; }
      all = all.concat(boxes);
      fs.classList.add('rb-colgroup');
      var legend = fs.querySelector('legend');
      if (legend && boxes.length > 1) {
        var tools = document.createElement('span');
        tools.className = 'rb-colgroup-tools';
        tools.innerHTML = '<button type="button" data-v="1">Select all</button><button type="button" data-v="0">Clear</button>';
        tools.addEventListener('click', function (ev) {
          var v = ev.target.getAttribute('data-v'); if (v === null) { return; }
          boxes.forEach(function (b) { if (!b.disabled && b.checked !== (v === '1')) { b.checked = v === '1'; b.dispatchEvent(new Event('change', { bubbles: true })); } });
        });
        legend.appendChild(tools);
      }
    });
    var bar = page.querySelector('.form_elem_button');
    if (!all.length || !bar) { return; }
    var count = document.createElement('span');
    count.className = 'rb-summary';
    bar.insertBefore(count, bar.querySelector('[name=import_filter]'));
    function refresh() { var n = all.filter(function (b) { return b.checked; }).length; count.textContent = n + (n === 1 ? ' column selected' : ' columns selected'); return n; }
    page.addEventListener('change', refresh);
    refresh();
    var save = bar.querySelector('[name=import_filter]');
    if (save) {
      save.addEventListener('click', function (ev) {
        var pick = document.getElementById('sel_courses'), foot = document.getElementById('csel_foot');
        if (pick && pick.checked && foot && foot.textContent.trim() === '0') { ev.preventDefault(); alert('Choose at least one course, or select "All courses".'); pick.scrollIntoView({ behavior: 'smooth', block: 'center' }); return; }
        if (!refresh()) { ev.preventDefault(); alert('Pick at least one column for your report.'); var first = groups.filter(function (g) { return !g.hidden; })[0]; if (first) { first.scrollIntoView({ behavior: 'smooth', block: 'center' }); } return; }
        save.classList.add('is-busy'); save.value = 'Generating…';
      });
    }
  }
  if (document.readyState === 'loading') { document.addEventListener('DOMContentLoaded', start); } else { start(); }
})();
</script>
HTML;
}
