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

defined('IN_TANGERINE365') or exit('Direct access is forbidden.');

if (\Tangerine365\lib\Tangerine365User::getCurrentUser()->isAnonymous()) {
  accessDenied();
}

if (!isAdmin()) {
    http_response_code(403);
    exit("Access denied");
}

require_once _base_ . '/lib/lib.form.php';
require_once _lms_ . '/lib/lib.report.php';
require_once _lms_ . '/admin/modules/report/report_schedule.php';

define('_REPORT_SESSION', 'report_tempdata');
define('_RS_ID', 'id_report');
define('_RS_ROWS_FILTER', 'rows_filter');
define('_RS_COLS_FILTER', 'columns_filter');
define('_RS_COLS_CATEGORY', 'columns_filter_category');

function _encode($data)
{
  return serialize($data);
} //{ return urlencode(Util::serialize($data)); }
function _decode($data)
{
  return unserialize($data, ['allowed_classes' => false]);
} //{ return Util::unserialize(urldecode($data)); }

function unload_filter($temp = false)
{
  $session = \Tangerine365\lib\Session\SessionManager::getInstance()->getSession();
  $session->set('report', []);
  if ($temp) {
    $session->set(_REPORT_SESSION, []);
  }
  if ($session->has('report_update')) {
    $session->remove('report_update');
  }

  $session->set('report_saved', false);
  $session->set('report_saved_data', ['id' => '', 'name' => '']);
  $session->save();
}

function load_filter($id, $tempdata = false, $update = false)
{
  if ($id == false) {
    return;
  }
  checkReport($id);
  require_once _lms_ . '/lib/lib.report.php';

  $session = \Tangerine365\lib\Session\SessionManager::getInstance()->getSession();

  $row = sql_fetch_assoc(sql_query("SELECT * FROM %lms_report_filter WHERE id_filter=$id"));
  $temp = unserialize($row['filter_data'], ['allowed_classes' => false]);
  if ($tempdata) {
    $session->set(_REPORT_SESSION, $temp);
  }
  $session->set('report', $temp);

  $session->set('report_saved', true);
  $session->set('report_saved_data', ['id' => $id, 'name' => getReportNameById($id)]);

  if ($update) {
    $session->set('report_update', $id);
  } else {
    $session->set('report_update', false);
  }
  $session->save();
}

function openreport($idrep = false)
{
  $lang = Tangerine365Language::createInstance('report');

  if ($idrep != false && $idrep > 0) {
    $id_report = $idrep;
  } else {
    $id_report = \Tangerine365\lib\Session\SessionManager::getInstance()->getSession()->get(_REPORT_SESSION)['id_report'];
    if ($id_report != false && $idrep > 0) {
      load_filter($idrep, true, false);
    }
  }
  $query_report = "
	 SELECT class_name, file_name, report_name
	 FROM %lms_report
	 WHERE id_report = '" . (int) $id_report . "'";
  $re_report = sql_query($query_report);

  if (sql_num_rows($re_report) == 0) {
    // no report in the builder (a bookmark, or a session that has expired): start again at the first step
    ob_end_clean();
    Util::jump_to('index.php?modname=report&op=report_category');
  }

  list($class_name, $file_name, $report_name) = sql_fetch_row($re_report);
  //when file name set use old style
  if ($file_name) {
    // only the report classes shipped in this folder may be loaded, whatever the table holds
    $file_name = basename($file_name);
    if (!preg_match('/^class\.report[a-z_]*\.php$/D', $file_name) || !is_file(_lms_ . '/admin/modules/report/' . $file_name)) {
      reportlist();

      return;
    }
    require_once \Tangerine365\lib\Tangerine365::inc(_lms_ . '/admin/modules/report/' . $file_name);

    $obj_report = new $class_name($id_report);
  } else {
    $pg = new PluginManager('Report');
    $obj_report = $pg->get_plugin($class_name, [$id_report]);
  }

  return $obj_report;
}

function get_update_info()
{
  $output = '';

  return $output;
}

//******************************************************************************

$lang = Tangerine365Language::createInstance('report');

/** the rows of the report list the current user may see, newest first */
function report_list_rows(): array
{
  $user = \Tangerine365\lib\Tangerine365User::getCurrentUser();
  $level = $user->getUserLevelId($user->getIdst());
  $where = $level == ADMIN_GROUP_GODADMIN ? '1 = 1' : '( t1.author = ' . (int) $user->getIdst() . ' OR t1.is_public = 1 )';
  $query = 'SELECT t1.id_filter, t1.id_report, t1.filter_name, t1.filter_data, t1.author, t1.creation_date, t1.is_public, t2.userid, rq.report_status, rq.file_path, rq.error_message, rq.updated_at AS generated_at'
    . ' FROM %lms_report_filter AS t1'
    . ' LEFT JOIN %adm_user AS t2 ON t1.author = t2.idst'
    . ' LEFT JOIN %lms_report_queue AS rq ON rq.report_id = t1.id_filter'
    . ' WHERE ' . $where . getTenantQuery('%lms_report_filter', 't1') // the report's own tenant, not its author's
    . ' ORDER BY t1.creation_date DESC, t1.id_filter DESC';

  $rows = [];
  $res = sql_query($query);
  while ($res && ($row = sql_fetch_assoc($res))) {
    $rows[] = $row;
  }

  return $rows;
}

function get_report_table()
{
  checkPerm('view', true);
  $can_mod = checkPerm('mod', true);

  require_once __DIR__ . '/report_ui.php';
  report_ui_assets();

  $acl_man = \Tangerine365\lib\Tangerine365::getAclManager();
  $user = \Tangerine365\lib\Tangerine365User::getCurrentUser();
  $me = (int) $user->getIdst();
  $is_god = $user->getUserLevelId($me) == ADMIN_GROUP_GODADMIN;
  $lang = Tangerine365Language::createInstance('report');
  $e = fn ($s) => htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8', false);

  $rows = report_list_rows();
  $stats = ['all' => count($rows), 'completed' => 0, 'busy' => 0, 'failed' => 0];
  $authors = [];
  $body = '';
  foreach ($rows as $row) {
    $id = (int) $row['id_filter'];
    $data = @unserialize((string) $row['filter_data'], ['allowed_classes' => false]);
    $type = report_ui_type_label($row['id_report'], is_array($data) ? ($data['columns_filter_category'] ?? '') : '');
    $name = $row['author'] == 0 ? $lang->def($row['filter_name']) : $row['filter_name'];
    $author = $row['author'] == 0 ? '—' : $acl_man->relativeId((string) $row['userid']);
    $authors[$author] = true;
    $status = $row['report_status'] ?: '';
    $files = !empty($row['file_path']) ? @unserialize($row['file_path'], ['allowed_classes' => false]) : [];
    // a report whose files were cleaned away has to be generated again
    if ($status === 'completed' && (!is_array($files) || !$files || !is_file(_files_ . '/common/report/' . basename((string) reset($files))))) {
      $status = '';
      $files = [];
    }
    if ($status === 'completed') {
      ++$stats['completed'];
    } elseif ($status === 'pending' || $status === 'processing') {
      ++$stats['busy'];
    } elseif ($status === 'failed') {
      ++$stats['failed'];
    }
    [$st_label, $st_mod, $st_icon] = report_ui_status($status);
    $mine = $row['author'] == $me || $can_mod;
    $can_public = $can_mod || ($is_god && $row['author'] == $me);

    $view = 'index.php?modname=report&amp;op=show_results&amp;idrep=' . $id;
    $download = 'index.php?modname=report&amp;op=download_report&amp;idrep=' . $id . '&amp;dt=';
    $actions = '<a class="rl-icon" href="' . $view . '" title="View results"><i data-lucide="eye"></i><span class="sr-only">View results</span></a>';
    if ($status === 'completed' && is_array($files) && $files) {
      $menu = '';
      foreach (['xls' => ['Excel (.xlsx)', 'file-spreadsheet'], 'pdf' => ['PDF (.pdf)', 'file-type'], 'csv' => ['CSV (.csv)', 'file-text'], 'html' => ['Web page (.html)', 'file-code']] as $dt => [$label, $icon]) {
        if (!empty($files[$dt]) || ($dt === 'pdf' && !empty($files['html']))) { // the PDF is printed on its first download
          $menu .= '<a href="' . $download . $dt . '"><i data-lucide="' . $icon . '"></i>' . $label . '</a>';
        }
      }
      $actions .= '<details class="rl-menu"><summary class="rl-icon" title="Download"><i data-lucide="download"></i><span class="sr-only">Download</span></summary><div class="rl-menu-list">' . $menu . '</div></details>';
    }
    if ($status !== 'processing') {
      $actions .= '<a class="rl-icon js-generate" href="index.php?modname=report&amp;op=generate_report&amp;idrep=' . $id . '" title="' . ($status ? 'Regenerate files' : 'Generate files') . '"><i data-lucide="refresh-cw"></i><span class="sr-only">Generate</span></a>';
    }
    if ($mine && ($is_god || $can_mod)) {
      $actions .= '<a class="rl-icon" href="index.php?modname=report&amp;op=report_open_filter&amp;action=modify&amp;idrep=' . $id . '" title="' . $e($lang->def('_MOD')) . '"><i data-lucide="pencil"></i><span class="sr-only">Edit</span></a>'
        . '<button type="button" class="rl-icon is-danger js-delete" data-id="' . $id . '" data-name="' . $e($name) . '" title="' . $e($lang->def('_DEL')) . '"><i data-lucide="trash-2"></i><span class="sr-only">Delete</span></button>';
    }

    $body .= '<tr data-search="' . $e(mb_strtolower($name . ' ' . $type . ' ' . $author)) . '" data-author="' . $e($author) . '">'
      . '<td class="rl-check">' . ($mine ? '<input type="checkbox" name="chkreport[]" value="' . $id . '" class="chkreport" aria-label="Select ' . $e($name) . '" />' : '') . '</td>'
      . '<td class="rl-name"><a href="' . $view . '">' . $e($name) . '</a><br><span class="rl-type">' . $e($type) . '</span></td>'
      . '<td class="rl-muted rl-hide-sm">' . $e($author) . '</td>'
      . '<td class="rl-muted rl-hide-sm">' . $e(Format::date($row['creation_date'], 'date')) . '</td>'
      . '<td class="rl-muted rl-hide-sm">' . ($status === 'completed' && $row['generated_at'] ? $e(Format::date($row['generated_at'])) : '—') . '</td>'
      . '<td><span class="rl-chip is-' . $st_mod . '"' . ($status === 'failed' && !empty($row['error_message']) ? ' title="' . $e($row['error_message']) . '"' : '') . '><i data-lucide="' . $st_icon . '"></i>' . $st_label . '</span></td>'
      . '<td><label class="rl-switch" title="Visible to other administrators"><input type="checkbox" class="js-public" data-id="' . $id . '"' . ($row['is_public'] == 1 ? ' checked' : '') . ($can_public ? '' : ' disabled') . ' aria-label="Public"><span></span></label></td>'
      . '<td><div class="rl-actions">' . $actions . '</div></td>'
      . '</tr>';
  }

  ksort($authors);
  $author_opts = '<option value="">All authors</option>';
  foreach (array_keys($authors) as $a) {
    $author_opts .= '<option value="' . $e($a) . '">' . $e($a) . '</option>';
  }

  $out = '<div class="rl">';
  $out .= '<div class="rl-stats">'
    . '<div class="rl-stat"><b>' . $stats['all'] . '</b><span>Saved reports</span></div>'
    . '<div class="rl-stat"><b>' . $stats['completed'] . '</b><span>Ready to download</span></div>'
    . '<div class="rl-stat"><b>' . $stats['busy'] . '</b><span>Queued or generating</span></div>'
    . '<div class="rl-stat"><b>' . $stats['failed'] . '</b><span>Failed</span></div>'
    . '</div>';

  if (!$rows) {
    $out .= '<div class="rl-card"><div class="rl-empty"><i data-lucide="chart-column"></i><h3>No reports yet</h3><p>Build your first report in a few steps: pick what to report on, who to include and which columns to show.</p>'
      . ($can_mod || $is_god ? '<p><a class="rb-btn rb-btn-primary" href="index.php?modname=report&amp;op=report_category"><i data-lucide="plus"></i>New report</a></p>' : '')
      . '</div></div></div>';

    return $out;
  }

  $out .= '<div class="rl-toolbar">'
    . Form::getSearchBox(['input_id' => 'rl-search', 'placeholder' => 'Search reports by name, type or author', 'label' => 'Search reports', 'css' => 'rl-search', 'reset' => true])
    . '<select id="rl-author" aria-label="Filter by author">' . $author_opts . '</select>'
    . '</div>';

  $out .= Form::openForm('repdel_form', 'index.php?modname=report&op=report_delete');
  $out .= '<div class="rl-card">'
    . '<div class="rl-bulk" id="rl-bulk"><span id="rl-bulk-count"></span><button type="submit" class="rb-btn rb-btn-sm js-bulk-delete"><i data-lucide="trash-2"></i>Delete selected</button></div>'
    . '<table class="rl-table"><thead><tr>'
    . '<th class="rl-check"><input type="checkbox" id="select_all_chkreport" aria-label="Select all" /></th>'
    . '<th>Report</th><th class="rl-hide-sm">' . $e($lang->def('_TAB_REP_CREATOR')) . '</th><th class="rl-hide-sm">' . $e($lang->def('_CREATION_DATE')) . '</th><th class="rl-hide-sm">Last generated</th><th>Status</th><th>Public</th><th><span class="sr-only">Actions</span></th>'
    . '</tr></thead><tbody>' . $body . '</tbody></table>'
    . '<div class="rl-empty" id="rl-nomatch" hidden><h3>No report matches your search</h3></div>'
    . '</div>';
  $out .= Form::closeForm();

  $ajax = Tangerine365\lib\Get::rel_path('lms') . '/ajax.adm_server.php?mn=report&plf=lms';
  $sig = Util::getSignature();
  $out .= <<<HTML
<script>
(function () {
  var rows = Array.prototype.slice.call(document.querySelectorAll('.rl-table tbody tr'));
  var search = document.getElementById('rl-search'), author = document.getElementById('rl-author');
  function filter() {
    var q = search.value.trim().toLowerCase(), a = author.value, shown = 0;
    rows.forEach(function (r) { var ok = (!q || r.dataset.search.indexOf(q) > -1) && (!a || r.dataset.author === a); r.hidden = !ok; shown += ok ? 1 : 0; });
    document.getElementById('rl-nomatch').hidden = shown > 0;
  }
  search.addEventListener('input', filter); author.addEventListener('change', filter);

  var boxes = Array.prototype.slice.call(document.querySelectorAll('.chkreport')), all = document.getElementById('select_all_chkreport');
  function bulk() { var n = boxes.filter(function (b) { return b.checked; }).length; document.getElementById('rl-bulk').classList.toggle('is-on', n > 0); document.getElementById('rl-bulk-count').textContent = n + (n === 1 ? ' report selected' : ' reports selected'); }
  all.addEventListener('change', function () { boxes.forEach(function (b) { if (!b.closest('tr').hidden) { b.checked = all.checked; } }); bulk(); });
  boxes.forEach(function (b) { b.addEventListener('change', bulk); });
  document.querySelector('.js-bulk-delete').addEventListener('click', function (ev) { if (!confirm('Delete the selected reports? This cannot be undone.')) { ev.preventDefault(); } });
  document.querySelectorAll('.js-delete').forEach(function (btn) {
    btn.addEventListener('click', function () {
      if (!confirm('Delete "' + btn.dataset.name + '"? This cannot be undone.')) { return; }
      boxes.forEach(function (b) { b.checked = b.value === btn.dataset.id; });
      document.getElementById('repdel_form').submit();
    });
  });
  document.querySelectorAll('.js-generate').forEach(function (a) {
    a.addEventListener('click', function () { a.classList.add('is-busy'); var chip = a.closest('tr').querySelector('.rl-chip'); chip.className = 'rl-chip is-busy'; chip.innerHTML = 'Generating…'; });
  });
  document.querySelectorAll('.js-public').forEach(function (box) {
    box.addEventListener('change', function () {
      box.disabled = true;
      var body = new URLSearchParams({ op: 'public_rep', id: box.dataset.id, val: box.checked ? 1 : 0, authentic_request: '$sig' });
      fetch('$ajax', { method: 'POST', body: body, credentials: 'same-origin', headers: { 'X-Requested-With': 'XMLHttpRequest' } })
        .then(function (r) { return r.json(); })
        .then(function (j) { if (!j || !j.success) { throw new Error(); } })
        .catch(function () { box.checked = !box.checked; alert('The change could not be saved. Please try again.'); })
        .then(function () { box.disabled = false; });
    });
  });
  document.addEventListener('click', function (ev) { document.querySelectorAll('.rl-menu[open]').forEach(function (m) { if (!m.contains(ev.target)) { m.removeAttribute('open'); } }); });
})();
</script>
HTML;

  return $out . '</div>';
}

//step functions

function reportlist()
{
  checkPerm('view', true);

  require_once _lms_ . '/admin/modules/report/report_schedule.php';
  require_once _lms_ . '/admin/modules/report/report_ui.php';
  require_once _base_ . '/lib/lib.form.php';
  require_once _lms_ . '/lib/lib.report.php';

  if (Tangerine365\lib\Get::req('action', DOTY_STRING, false) === 'sched_rem') {
    report_check_action_token();
    checkSchedule(Tangerine365\lib\Get::req('id_sched', DOTY_INT, 0), true);
    report_delete_schedulation(Tangerine365\lib\Get::req('id_sched', DOTY_INT, false));
  }

  //queue pending reports
  queue_reports();
  unload_filter(true);

  $lang = Tangerine365Language::createInstance('report');
  $user = \Tangerine365\lib\Tangerine365User::getCurrentUser();
  $can_create = checkPerm('mod', true) || $user->getUserLevelId($user->getIdst()) == ADMIN_GROUP_GODADMIN;

  report_ui_assets();
  cout(getContentHeader(
    $lang->def('_REPORT'),
    [['label' => $lang->def('_REPORT')]],
    'Build, generate and download reports on your learners and courses.',
    $can_create ? [['label' => 'New report', 'url' => 'index.php?modname=report&amp;op=report_category', 'class' => 'rb-btn rb-btn-primary', 'icon' => '<i data-lucide="plus"></i>']] : []
  ));
  cout('<div id="report_list" class="std_block rpt-list">');

  $flash = [
    'saverep' => ['true' => [true, $lang->def('_SAVE_REPORT_OK')], 'false' => [false, $lang->def('_SAVE_REPORT_FAIL')]],
    'modrep' => ['true' => [true, $lang->def('_OPERATION_SUCCESSFUL')], 'false' => [false, $lang->def('_MOD_REPORT_FAIL')]],
    'err' => ['plugin' => [false, $lang->def('_ERROR_NOTEXISTS')], 'nofile' => [false, 'That file is no longer available. Generate the report again to download it.']],
  ];
  foreach ($flash as $param => $messages) {
    $value = Tangerine365\lib\Get::req($param, DOTY_STRING, false);
    if (isset($messages[$value])) {
      [$ok, $text] = $messages[$value];
      cout('<div class="rl-flash">' . ($ok ? getResultUi($text) : getErrorUi($text)) . '</div>');
    }
  }

  cout(get_report_table());
  cout('</div>', 'content'); //std_block div
}

function report_category()
{
  checkPerm('mod', true);

  require_once _lms_ . '/admin/modules/report/report_ui.php';
  require_once _lms_ . '/lib/lib.report.php';

  // what was typed before, when the user comes back to this step
  $session = \Tangerine365\lib\Session\SessionManager::getInstance()->getSession();
  $prev = (array) $session->get(_REPORT_SESSION);
  unload_filter(true);
  load_categories();

  $lang = Tangerine365Language::createInstance('report');
  $e = fn ($s) => htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8', false);
  $catalog = report_ui_catalog();
  $enabled = array_keys($GLOBALS['report_categories']);

  $name = Tangerine365\lib\Get::req('report_name', DOTY_STRING, $prev['report_name'] ?? '');
  $emails = Tangerine365\lib\Get::req('recipient_emails', DOTY_STRING, $prev['recipient_emails'] ?? '');
  $sel_cat = (int) Tangerine365\lib\Get::req('id_report', DOTY_INT, (int) ($prev['id_report'] ?? 0));
  $sel_type = Tangerine365\lib\Get::req('columns_filter', DOTY_ALPHANUM, $prev['columns_filter_category'] ?? '');
  $sel_aggr = $prev['rows_filter']['selection_type'] ?? 'users';

  $errors = [
    'noname' => ['report_name', 'Give the report a name.'],
    'nocategory' => ['category', 'Choose what the report is about.'],
    'notype' => ['type', 'Choose the kind of report.'],
    'emails' => ['recipient_emails', 'One of the email addresses is not valid.'],
  ];
  $err = Tangerine365\lib\Get::req('err', DOTY_ALPHANUM, '');
  $err_field = $errors[$err][0] ?? '';

  cout(report_ui_header('New report', 1, 'Name your report and choose what it should show.') . '<div class="std_block rb">');
  if (isset($errors[$err])) {
    cout('<div class="rb-error-box" role="alert">' . $errors[$err][1] . '</div>');
  }

  $cats = '';
  $types = '';
  foreach ($catalog as $id => $cat) {
    if (!in_array($id, $enabled) || ($id == 5 && !report_can_use_restricted_reports())) {
      continue;
    }
    $cats .= '<label class="rb-choice"><input type="radio" name="id_report" value="' . $id . '"' . ($sel_cat === $id ? ' checked' : '') . ' required>'
      . '<span class="rb-choice-icon"><i data-lucide="' . $cat['icon'] . '"></i></span>'
      . '<span><strong>' . $cat['label'] . '</strong><span class="rb-choice-desc">' . $cat['desc'] . '</span></span></label>';

    $types .= '<div class="rb-types" data-cat="' . $id . '"' . ($sel_cat === $id ? '' : ' hidden') . '><fieldset class="rb-choices">';
    foreach ($cat['types'] as $key => [$label, $desc, $icon]) {
      if ($id == 2 && in_array($key, ['delay', 'communications', 'games'], true) && !report_can_use_restricted_reports()) {
        continue;
      }
      $types .= '<label class="rb-choice"><input type="radio" name="columns_filter" value="' . $e($key) . '"' . ($sel_cat === $id && $sel_type === $key ? ' checked' : '') . ($sel_cat === $id ? '' : ' disabled') . ' required>'
        . '<span class="rb-choice-icon"><i data-lucide="' . $icon . '"></i></span>'
        . '<span><strong>' . $label . '</strong><span class="rb-choice-desc">' . $desc . '</span></span></label>';
    }
    $types .= '</fieldset>';
    if ($id == 5) {
      $types .= '<div class="rb-aggr"><p class="rb-sub">Aggregate on</p><fieldset class="rb-choices">';
      foreach (['users' => ['Users', 'Pick individual users.', 'user-round'], 'groups' => ['Groups', 'Pick groups, org chart nodes or roles.', 'users-round']] as $key => [$label, $desc, $icon]) {
        $types .= '<label class="rb-choice"><input type="radio" name="selection_type" value="' . $key . '"' . ($sel_aggr === $key ? ' checked' : '') . ($sel_cat === $id ? '' : ' disabled') . '>'
          . '<span class="rb-choice-icon"><i data-lucide="' . $icon . '"></i></span>'
          . '<span><strong>' . $label . '</strong><span class="rb-choice-desc">' . $desc . '</span></span></label>';
      }
      $types .= '</fieldset></div>';
    }
    $types .= '</div>';
  }

  cout(
    Form::openForm('repcat_form', 'index.php?modname=report&op=report_rows_filter')
    . Form::getHidden('set_category', 'set_category', 1)
    . '<section class="rb-card"><h2>Details</h2><p class="rb-hint">The name is how you will find the report in the list.</p><div class="rb-fields">'
    . '<div class="rb-field' . ($err_field === 'report_name' ? ' has-error' : '') . '"><label for="report_name">Report name</label>'
    . '<input type="text" id="report_name" name="report_name" maxlength="200" required placeholder="e.g. Q4 compliance training progress" value="' . $e($name) . '"></div>'
    . '<div class="rb-field' . ($err_field === 'recipient_emails' ? ' has-error' : '') . '"><label for="recipient_emails">Email the files to <small>(optional)</small></label>'
    . '<input type="text" id="recipient_emails" name="recipient_emails" maxlength="2000" placeholder="name@company.com, other@company.com" value="' . $e($emails) . '">'
    . '<p class="rb-help">You always get an email when the report is ready. Separate extra addresses with commas.</p></div>'
    . '</div></section>'
    . '<section class="rb-card"><h2>What do you want to report on?</h2><p class="rb-hint">Each kind of report has its own set of columns and filters.</p>'
    . '<fieldset class="rb-choices rb-cats">' . $cats . '</fieldset></section>'
    . '<section class="rb-card" id="rb-type-card"' . ($sel_cat ? '' : ' hidden') . '><h2>Which report?</h2><p class="rb-hint">You choose the exact columns in step 3.</p>' . $types . '</section>'
    . '<div class="rb-footer"><a class="rb-btn" href="index.php?modname=report&amp;op=reportlist">' . $lang->def('_UNDO') . '</a><span class="rb-spacer"></span>'
    . '<span class="rb-summary" id="rb-summary"></span>'
    . '<button type="submit" class="rb-btn rb-btn-primary" name="cat_forward" value="1">Continue <i data-lucide="arrow-right"></i></button></div>'
    . Form::closeForm()
  );

  cout(<<<'HTML'
<script>
(function () {
  var form = document.getElementById('repcat_form'), card = document.getElementById('rb-type-card'), summary = document.getElementById('rb-summary');
  function text(input) { var s = input && input.closest('.rb-choice').querySelector('strong'); return s ? s.textContent : ''; }
  function sync() {
    var cat = form.querySelector('input[name=id_report]:checked');
    card.hidden = !cat;
    form.querySelectorAll('.rb-types').forEach(function (group) {
      var on = cat && group.dataset.cat === cat.value;
      group.hidden = !on;
      group.querySelectorAll('input').forEach(function (i) { i.disabled = !on; });
    });
    var type = form.querySelector('input[name=columns_filter]:checked:not(:disabled)');
    summary.textContent = cat ? text(cat) + (type ? ' · ' + text(type) : '') : '';
  }
  form.addEventListener('change', sync);
  form.addEventListener('submit', function (ev) {
    var emails = document.getElementById('recipient_emails'), bad = emails.value.split(',').map(function (s) { return s.trim(); }).filter(function (s) { return s && !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(s); });
    emails.setCustomValidity(bad.length ? 'Check this address: ' + bad[0] : '');
    if (!form.reportValidity()) { ev.preventDefault(); }
  });
  document.getElementById('recipient_emails').addEventListener('input', function () { this.setCustomValidity(''); });
  sync();
})();
</script>
HTML
  , 'content');
  cout('</div>', 'content');
}

function report_rows_filter()
{
  checkPerm('mod', true);

  if (Tangerine365\lib\Get::req('cat_undo', DOTY_MIXED, false)) {
    Util::jump_to('index.php?modname=report&op=reportlist');
  }

  $lang = Tangerine365Language::createInstance('report');
  $session = \Tangerine365\lib\Session\SessionManager::getInstance()->getSession();
  $reportTempData = $session->get(_REPORT_SESSION);

  if (Tangerine365\lib\Get::req('set_category', DOTY_INT, 0) == 1) {
    // kept first, so that the form shows them again when something is missing
    $reportTempData = [
      'id_report' => Tangerine365\lib\Get::req('id_report', DOTY_INT, 0) ?: false,
      'report_name' => trim((string) Tangerine365\lib\Get::req('report_name', DOTY_STRING, '')),
      'recipient_emails' => trim((string) Tangerine365\lib\Get::req('recipient_emails', DOTY_STRING, '')),
      'columns_filter_category' => Tangerine365\lib\Get::req('columns_filter', DOTY_ALPHANUM, ''),
      'rows_filter' => ['selection_type' => Tangerine365\lib\Get::req('selection_type', DOTY_ALPHANUM, 'users')],
    ];
    $session->set(_REPORT_SESSION, $reportTempData);
    $session->save();

    require_once __DIR__ . '/report_ui.php';
    $catalog = report_ui_catalog();
    $err = '';
    $restricted = (int) $reportTempData['id_report'] === 5
      || ((int) $reportTempData['id_report'] === 2 && in_array($reportTempData['columns_filter_category'], ['delay', 'communications', 'games'], true));
    if ($reportTempData['report_name'] === '') {
      $err = 'noname';
    } elseif (!isset($catalog[$reportTempData['id_report']]) || ($restricted && !report_can_use_restricted_reports())) {
      $err = 'nocategory';
    } elseif (!isset($catalog[$reportTempData['id_report']]['types'][$reportTempData['columns_filter_category']])) {
      $err = 'notype';
    } else {
      foreach (explode(',', $reportTempData['recipient_emails']) as $email) {
        if (trim($email) !== '' && !filter_var(trim($email), FILTER_VALIDATE_EMAIL)) {
          $err = 'emails';
        }
      }
    }
    if ($err !== '') {
      Util::jump_to('index.php?modname=report&op=report_category&err=' . $err);
    }
    // the rows filter of a user or course report starts from its defaults
    unset($reportTempData['rows_filter']);
    if ((int) $reportTempData['id_report'] === 5) {
      $reportTempData['rows_filter'] = ['selection_type' => Tangerine365\lib\Get::req('selection_type', DOTY_ALPHANUM, 'users')];
    }
    $session->set(_REPORT_SESSION, $reportTempData);
    $session->save();
  }

  if (isset($_POST['columns_filter'])) {
    $reportTempData['columns_filter_category'] = $_POST['columns_filter'];
    $session->set(_REPORT_SESSION, $reportTempData);
    $session->save();
  }
  $selectionType = (isset($_POST) && array_key_exists('selection_type', $_POST)) ? $_POST['selection_type'] : null;
  $obj_report = openreport();
  $obj_report->back_url = 'index.php?modname=report&op=report_category&of_platform=lms';
  $obj_report->jump_url = 'index.php?modname=report&op=report_rows_filter';
  $obj_report->next_url = 'index.php?modname=report&op=report_columns_filter';

  if ((int) $obj_report->id_report === 2) {
    ob_end_clean();
    return Util::jump_to('index.php?r=adm/userselector/show&showSelectAll=true&instance=reportuser&id=' . $obj_report->id_report);
  }

  if ((int) $obj_report->id_report === 5 && $selectionType) {

    $reportTempData = $session->get(_REPORT_SESSION);
    $reportTempData['rows_filter']['selection_type'] = $selectionType;
    $session->set(_REPORT_SESSION, $reportTempData);
    $session->save();
    if ($selectionType == 'users') {
      $tabFilters = '&tab_filters[]=user';
    }

    if ($selectionType == 'groups') {
      $tabFilters = '&tab_filters[]=group&tab_filters[]=org&tab_filters[]=role';
    }
    ob_end_clean();
    return Util::jump_to('index.php?r=adm/userselector/show&instance=reportuser&id=' . $obj_report->id_report . $tabFilters);
  }

  require_once __DIR__ . '/report_ui.php';
  $page_title = report_ui_header(report_ui_step_title($reportTempData), 2, 'Choose what the report covers.', false, [['label' => 'Back', 'url' => 'index.php?modname=report&amp;op=report_category', 'class' => 'rb-btn', 'icon' => '<i data-lucide="arrow-left"></i>']])
    . '<div class="std_block rpt-page">';

  if ($obj_report->usestandardtitle_rows) {
    cout($page_title);
  } else {
    //this is used just to pass std title string to object functions, who may use it
    $obj_report->page_title = $page_title;
  }

  $obj_report->get_rows_filter();

  if ($obj_report->usestandardtitle_rows) {
    cout('</div>'); //close title area
  }
}

function report_columns_filter()
{
  checkPerm('mod', true);

  $session = \Tangerine365\lib\Session\SessionManager::getInstance()->getSession();
  $reportTempData = $session->get(_REPORT_SESSION);
  if (isset($_POST['columns_filter'])) {
    $reportTempData['columns_filter_category'] = $_POST['columns_filter'];
    $session->set(_REPORT_SESSION, $reportTempData);
    $session->save();
  }

  if (!isset($reportTempData['columns_filter_category'])) {
    // no kind of columns chosen in this builder (a bookmark, or a session that has expired): start again at the first step
    ob_end_clean();
    Util::jump_to('index.php?modname=report&op=report_category');
  }

  $lang = Tangerine365Language::createInstance('report');

  $obj_report = openreport();
  $obj_report->back_url = 'index.php?modname=report&op=report_category';
  $obj_report->jump_url = 'index.php?modname=report&op=report_columns_filter';
  $obj_report->next_url = 'index.php?modname=report&op=report_save';



  //page title: the steps, and a button back to the selection
  require_once __DIR__ . '/report_ui.php';
  $page_title = report_ui_header(report_ui_step_title($reportTempData), 3, 'Pick the columns, filters and order of your report.', false, [
    ['label' => 'Back', 'url' => report_ui_selection_url($reportTempData), 'class' => 'rb-btn', 'icon' => '<i data-lucide="arrow-left"></i>'],
  ])
    . '<div class="std_block rpt-page">';
  //.  	getBackUi($obj_report->back_url, $lang->def('_BACK'), 'content');

  if ($obj_report->useStandardTitle_Columns()) {
    cout($page_title);
    cout(Form::openForm('report_columns_form', $obj_report->jump_url));
  } else {
    //this is used just to pass std title string to object functions, who may use it
    $obj_report->page_title = $page_title;
  }

  $obj_report->get_columns_filter($reportTempData['columns_filter_category']);

  if ((int) $obj_report->id_report === 4 && $reportTempData['columns_filter_category'] == 'users' && Tangerine365\lib\Get::req('substep', DOTY_STRING, '') != 'columns_selection') {
    ob_end_clean();
    return Util::jump_to('index.php?r=adm/userselector/show&showSelectAll=true&instance=reportuser&id=' . $obj_report->id_report);
  }

  if ($obj_report->useStandardTitle_Columns()) {
    cout(
      Form::openButtonSpace()
        . Form::getBreakRow()
       // . Form::getButton('pre_filter', 'pre_filter', $lang->def('_SHOW_NOSAVE', 'report'))
        . Form::getButton('undo_filter', 'undo_filter', $lang->def('_UNDO', 'report'), 'rb-btn')
        . Form::getButton('ok_filter', 'import_filter', 'Save and generate report', 'rb-btn rb-btn-primary')
        . Form::closeButtonSpace()
        . Form::closeForm()
    );
    cout('</div>'); //close std_block div
  }

  // the new look of the columns step (it reshapes the form of the report class; nothing happens on a step that has no columns to tick)
  require_once __DIR__ . '/report_columns_design.php';
  cout(report_columns_design($lang));
  cout(report_ui_columns_script());
}

function report_save_filter()
{
  checkPerm('mod', true);
  $session = \Tangerine365\lib\Session\SessionManager::getInstance()->getSession();
  $reportTempData = $session->get(_REPORT_SESSION);
  $report_id = $reportTempData['id_report'];
  $report_name = $reportTempData['report_name'];
  $nosave = Tangerine365\lib\Get::req('nosave', DOTY_INT, 0);
  $show = Tangerine365\lib\Get::req('show', DOTY_INT, 0);
  $idrep = Tangerine365\lib\Get::req('modid', DOTY_INT, false);

  if ($nosave > 0) {
    Util::jump_to('index.php?modname=report&op=show_results&nosave=1' . ($idrep ? '&modid=' . $idrep : ''));
  }

  if ($idrep) {
    require_once _lms_ . '/lib/lib.report.php';
    checkReport($idrep, true);
    $save_ok = report_update($idrep, $report_name, $reportTempData);
    $id = (int) $idrep;
  } else {
    $save_ok = report_save($report_id, $report_name, $reportTempData);
    $id = (int) $save_ok;
  }
  if (!$save_ok || !$id) {
    Util::jump_to('index.php?modname=report&op=reportlist&' . ($idrep ? 'modrep' : 'saverep') . '=false');
  }

  // the files are built now; when that is not possible the scheduler builds them
  require_once _lms_ . '/lib/lib.reportqueue.php';
  $ready = report_generate_now($id);
  unload_filter(true);
  Util::jump_to('index.php?modname=report&op=show_results&idrep=' . $id . '&gen=' . ($ready ? 'ok' : 'queued'));
}

function setup_report_js()
{
  YuiLib::load([
    'animation' => 'animation-min.js',
    'dragdrop' => 'dragdrop-min.js',
    'button' => 'button-min.js',
    'container' => 'container-min.js',
    'my_window' => 'windows.js',
  ], [
    'container/assets/skins/sam' => 'container.css',
    'button/assets/skins/sam' => 'button.css',
  ]);
  Util::get_js(Tangerine365\lib\Get::rel_path('lms') . '/admin/modules/report/ajax.report.js', true, true);
}

function report_show_results($idrep = false)
{
  require_once _base_ . '/lib/lib.form.php';
  require_once _base_ . '/lib/lib.download.php';

  //import yui pop-up stuff
  setup_report_js();
  $filter_data = '';
  $lang = Tangerine365Language::createInstance('report');
  $start_url = 'index.php?modname=report&op=reportlist';
  $download = Tangerine365\lib\Get::req('dl', DOTY_STRING, false);
  $no_download = Tangerine365\lib\Get::req('no_show_repdownload', DOTY_INT, 0);
  $nosave = Tangerine365\lib\Get::req('nosave', DOTY_INT, 0);

  $session = \Tangerine365\lib\Session\SessionManager::getInstance()->getSession();
  if ($idrep == false) {
    if (empty($session->get(_REPORT_SESSION))) {
      $reportTempData = $session->get('report');
    } else {
      $reportTempData = $session->get(_REPORT_SESSION);
    }
    $id_report = $reportTempData['id_report'];
    $res = sql_query('SELECT class_name, file_name FROM %lms_report WHERE id_report=' . $id_report . ' AND enabled=1');
    $author = 0;
    $filter_name = $reportTempData['report_name'];
    //['columns_filter_category']
    if ($res && (sql_num_rows($res) > 0)) {
      list($class_name, $file_name) = sql_fetch_row($res);
      if ($file_name) {
        require_once \Tangerine365\lib\Tangerine365::inc(_lms_ . '/admin/modules/report/' . $file_name);
        $obj_report = new $class_name($idrep);
      } else {
        $pg = new PluginManager('Report');
        $obj_report = $pg->get_plugin($class_name, [$idrep]);
      }
    } else {
      reportlist();
    }
  } else {
    checkReport($idrep);
    /// find main class report filename and report info
    $query_report = "
		SELECT r.class_name, r.file_name, r.report_name, f.filter_name, f.filter_data, f.author, f.tenant_id
		FROM %lms_report AS r
			JOIN %lms_report_filter AS f
			ON ( r.id_report = f.id_report )
		WHERE f.id_filter = '" . $idrep . "'";
    $re_report = sql_query($query_report);

    if (sql_num_rows($re_report) == 0) {
      reportlist();

      return;
    }

    // create the report object
    list($class_name, $file_name, $report_name, $filter_name, $filter_data, $author, $report_tenant) = sql_fetch_row($re_report);
    //when file name set use old style
    if ($file_name) {
      require_once \Tangerine365\lib\Tangerine365::inc(_lms_ . '/admin/modules/report/' . $file_name);
      $obj_report = new $class_name($idrep);
    } else {
      $pg = new PluginManager('Report');
      $obj_report = $pg->get_plugin($class_name, [$idrep]);
    }
  }

  $obj_report->back_url = $start_url;
  $obj_report->jump_url = 'index.php?modname=report&op=show_results&idrep=' . $idrep;

  if ($author == 0) {
    $filter_name = ($filter_name ? $lang->def($filter_name) : '');
  }

  $data = _decode($filter_data);
  // the engines keep their queries to this tenant's users and courses (as the scheduler does)
  // (0 on a cloud instance's main site: its own users and courses, not the tenants')
  $report_tenant = !empty($report_tenant) ? (int) $report_tenant : (isCloudInstance() ? (isTenantInstance() ? (int) getCurrentTenantId() : 0) : null);
  if (is_array($data) && $report_tenant !== null) {
    $data['tenant_id'] = $report_tenant;
  }

  require_once _lms_ . '/admin/modules/report/report_tableprinter.php';
  ReportTablePrinter::$title = (string) $filter_name;

  if ($download != false) {
    $export_filename = 'report_' . preg_replace('/[^A-Za-z0-9_-]+/', '_', html_entity_decode((string) $filter_name, ENT_QUOTES, 'UTF-8')) . '_' . date('Y-m-d');
    if (in_array($download, ['htm', 'csv', 'xls', 'pdf'], true)) {
      require_once _lms_ . '/lib/lib.report.php';
      report_audit_event('Report Export', 'Report exported', 'report.exported', 'report', $idrep ?: null, $filter_name, true, ['Format' => strtoupper($download === 'htm' ? 'html' : $download), 'Report Type' => $class_name ?? '']);
    }
    switch ($download) {
      case 'htm':
        sendStrAsFile($obj_report->getHTML($data['columns_filter_category'], $data), $export_filename . '.html');
        break;
      case 'csv':
        sendStrAsFile("\xEF\xBB\xBF" . $obj_report->getCSV($data['columns_filter_category'], $data), $export_filename . '.csv');
        break;
      case 'xls':
        require_once _lms_ . '/lib/lib.xlsx.php';
        sendStrAsFile(report_html_to_xlsx((string) $obj_report->getXLS($data['columns_filter_category'], $data), (string) $filter_name), $export_filename . '.xlsx');
        break;
      case 'pdf':
        $pdf = $obj_report->getPDF($data['columns_filter_category'], $data, html_entity_decode((string) $filter_name, ENT_QUOTES, 'UTF-8'));
        if ($pdf !== false) {
          sendStrAsFile($pdf, $export_filename . '.pdf');
        }
        $pdf_too_large = true;
        break;
    }
  }

  require_once __DIR__ . '/report_ui.php';
  $e = fn ($str) => htmlspecialchars((string) $str, ENT_QUOTES, 'UTF-8', false);
  $queue = $idrep ? sql_fetch_assoc(sql_query('SELECT report_status, error_message, updated_at FROM %lms_report_queue WHERE report_id = ' . (int) $idrep)) : null;
  [$st_label, $st_mod, $st_icon] = report_ui_status($queue['report_status'] ?? '');
  $type = report_ui_type_label($data['id_report'] ?? ($reportTempData['id_report'] ?? 0), $data['columns_filter_category'] ?? '');
  $user = \Tangerine365\lib\Tangerine365User::getCurrentUser();
  $can_edit = $idrep && (checkPerm('mod', true) || $user->getUserLevelId($user->getIdst()) == ADMIN_GROUP_GODADMIN);

  $actions = [['label' => 'All reports', 'url' => $start_url, 'class' => 'rb-btn', 'icon' => '<i data-lucide="arrow-left"></i>']];
  if ($can_edit) {
    $actions[] = ['label' => 'Edit', 'url' => 'index.php?modname=report&amp;op=report_open_filter&amp;action=modify&amp;idrep=' . (int) $idrep, 'class' => 'rb-btn', 'icon' => '<i data-lucide="pencil"></i>'];
  }
  if ($idrep) {
    $actions[] = ['label' => 'Regenerate files', 'url' => 'index.php?modname=report&amp;op=generate_report&amp;idrep=' . (int) $idrep, 'class' => 'rb-btn', 'icon' => '<i data-lucide="refresh-cw"></i>'];
  }

  report_ui_assets();
  cout(getContentHeader($e($filter_name), [
    ['label' => $lang->def('_REPORT'), 'url' => $start_url],
    ['label' => $e($filter_name)],
  ], $type ?: null, $actions));
  cout('<div class="std_block rr">');

  switch (Tangerine365\lib\Get::req('gen', DOTY_ALPHANUM, '')) {
    case 'ok':
      cout(getResultUi('Your report is ready. The files have also been emailed to you' . (!empty($data['recipient_emails']) ? ' and the recipients' : '') . '.'));
      break;
    case 'queued':
      cout(getInfoUi('The report is saved. Its files are being prepared in the background; you will get an email when they are ready. Below is a live preview.'));
      break;
  }

  if ($no_download <= 0) {
    $export = $obj_report->jump_url;
    cout('<section class="rr-card rr-summary">'
      . '<dl>'
      . '<div><dt>Report</dt><dd>' . $e($type ?: '—') . '</dd></div>'
      . ($idrep ? '<div><dt>Files</dt><dd><span class="rl-chip is-' . $st_mod . '"><i data-lucide="' . $st_icon . '"></i>' . $st_label . '</span>'
        . (($queue['report_status'] ?? '') === 'failed' && !empty($queue['error_message']) ? ' <small>' . $e($queue['error_message']) . '</small>' : '') . '</dd></div>' : '')
      . (!empty($queue['updated_at']) && ($queue['report_status'] ?? '') === 'completed' ? '<div><dt>Last generated</dt><dd>' . $e(Format::date($queue['updated_at'])) . '</dd></div>' : '')
      . '</dl>'
      . '<div class="rr-downloads">'
      . '<a class="rb-btn rb-btn-primary" href="' . $export . '&amp;dl=xls"><i data-lucide="file-spreadsheet"></i>Excel</a>'
      . '<a class="rb-btn" href="' . $export . '&amp;dl=pdf"><i data-lucide="file-type"></i>PDF</a>'
      . '<a class="rb-btn" href="' . $export . '&amp;dl=csv"><i data-lucide="file-text"></i>CSV</a>'
      . '<a class="rb-btn" href="' . $export . '&amp;dl=htm"><i data-lucide="file-code"></i>Web page</a>'
      . '</div>'
      . (!empty($pdf_too_large) || Tangerine365\lib\Get::req('err', DOTY_ALPHANUM, '') === 'pdf_too_large' ? '<p class="rb-error-box" role="alert">This report is too large for PDF. Use the Excel or CSV export.</p>' : '')
      . '</section>');
  }

  if ($nosave > 0) {
    $mod_id = Tangerine365\lib\Get::req('modid', DOTY_INT, false);
    cout(getBackUi('index.php?modname=report&op=report_save' . ($mod_id ? '&modid=' . $mod_id : ''), $lang->def('_SAVE_AND_BACK_TO_LIST')));
  }

  cout('<link href="' . getPathTemplate('lms') . 'style/report/style_report_user.css" rel="stylesheet" type="text/css" />' . "\n", 'page_head');

  if ($idrep) {
    sql_query('UPDATE %lms_report_filter SET views = views+1 WHERE id_filter = ' . (int) $idrep);
  }

  cout('<section class="rr-card rr-body">');
  cout(Form::openForm('user_report_columns_courses', $obj_report->jump_url));
  // the page is a preview: the first rows of each table; the files hold them all
  ReportTablePrinter::$previewLimit = 100;
  cout($obj_report->show_results(is_array($data) ? $data['columns_filter_category'] : null, $data));
  ReportTablePrinter::$previewLimit = 0;
  cout(Form::closeForm() . '</section>');
  // one scrollbar per direction: the page scrolls down; each wide table gets a sideways bar pinned to the bottom of the window
  cout(<<<'HTML'
<script>
(function () {
  // the "first 100 of N rows" notes go above the report, where they are seen first
  var body = document.querySelector('.rr-body');
  document.querySelectorAll('.rr-body .rr-preview-note').forEach(function (note, i) {
    if (i === 0 && body) { var top = note.cloneNode(true); top.classList.add('is-top'); body.insertBefore(top, body.firstChild); }
  });
  document.querySelectorAll('.rr-body .rpt-scroll').forEach(function (box) {
    var bar = document.createElement('div'), inner = document.createElement('div'), busy = false;
    bar.className = 'rr-hscroll'; bar.setAttribute('aria-hidden', 'true'); bar.appendChild(inner);
    var wrap = document.createElement('div'); // its own box, so each table's bar sticks only while that table is on screen
    box.parentNode.insertBefore(wrap, box); wrap.appendChild(box); wrap.appendChild(bar);
    function size() { inner.style.width = box.scrollWidth + 'px'; bar.hidden = box.scrollWidth <= box.clientWidth + 1; }
    function sync(from, to) { if (busy) { return; } busy = true; to.scrollLeft = from.scrollLeft; requestAnimationFrame(function () { busy = false; }); }
    bar.addEventListener('scroll', function () { sync(bar, box); });
    box.addEventListener('scroll', function () { sync(box, bar); });
    window.addEventListener('resize', size);
    size();
  });
})();
</script>
HTML
  );
  // no table: say so plainly, with the way to change the filters
  $edit = $can_edit ? '<p><a class="rb-btn" href="index.php?modname=report&amp;op=report_open_filter&amp;action=modify&amp;idrep=' . (int) $idrep . '"><i data-lucide="sliders-horizontal"></i>Change the filters</a></p>' : '';
  cout('<script>(function () { var b = document.querySelector(".rr-body"); if (b && !b.querySelector("table")) { b.classList.add("is-empty"); b.insertAdjacentHTML("afterbegin", ' . json_encode('<div class="rl-empty"><i data-lucide="search-x"></i><h3>No records match this report</h3><p>Nobody or nothing in the selection matches the filters yet. Widen the selection or the filters and generate it again.</p>' . $edit . '</div>') . '); } })();</script></div>');
}

function report_open_filter()
{
  require_once _lms_ . '/lib/lib.report.php';

  $url = 'index.php?modname=report&op=reportlist';
  $filter_id = Tangerine365\lib\Get::req('idrep', DOTY_INT, false);
  $action = Tangerine365\lib\Get::req('action', DOTY_STRING, '');
  if (!$filter_id) {
    Util::jump_to($url);

    return false;
  }
  checkReport($filter_id, $action !== 'open');

  switch ($action) {
    case 'schedule':
      load_filter($filter_id, true);
      Util::jump_to('index.php?modname=report&op=report_schedule');

      break;

    case 'open':
      load_filter($filter_id, true);
      Util::jump_to('index.php?modname=report&op=show_results');

      break;

    case 'modify':
      load_filter($filter_id, true, true); //will load it after the Util::jump_to
      Util::jump_to('index.php?modname=report&op=modify_name&modid=' . $filter_id);

      break;

    case 'delete':
      report_check_action_token();
      if (report_delete_filter($filter_id)) {
        $success = '&fdel=1&idrep=' . $filter_id;
      } else {
        $success = '&fdel=0&idrep=' . $filter_id;
      }
      Util::jump_to($url . $success);

      break;

    default:
      Util::jump_to($url);
  }
}

function schedulelist()
{
  checkPerm('schedule', true);

  require_once _lms_ . '/admin/modules/report/report_schedule.php';
  require_once _base_ . '/lib/lib.form.php';
  require_once _lms_ . '/lib/lib.report.php';

  //import yui pop-up stuff
  setup_report_js();

  if ($action = Tangerine365\lib\Get::req('action', DOTY_STRING, false)) {
    switch ($action) {
      case 'sched_rem':
        report_check_action_token();
        checkSchedule(Tangerine365\lib\Get::req('id_sched', DOTY_INT, 0), true);
        report_delete_schedulation(Tangerine365\lib\Get::req('id_sched', DOTY_INT, false));

        break;
    }
  }

  $session = \Tangerine365\lib\Session\SessionManager::getInstance()->getSession();

  if ($session->has('schedule_tempdata')) {
    $session->remove('schedule_tempdata');
  }
  if ($session->has('schedule_update')) {
    $session->remove('schedule_update');
  }
  $session->save();

  require_once _base_ . '/lib/lib.form.php';
  $lang = Tangerine365Language::createInstance('report');

  $idrep = Tangerine365\lib\Get::req('idrep', DOTY_INT, false);
  checkReport($idrep, true);
  cout(getContentHeader($lang->def('_SCHEDULE') . '"<b>' . getReportNameById($idrep) . '</b>"', [
    ['label' => $lang->def('_REPORT'), 'url' => 'index.php?modname=report&amp;op=reportlist'],
    ['label' => $lang->def('_SCHEDULE')],
  ], null, [
    ['label' => html_entity_decode($lang->def('_BACK'), ENT_QUOTES, 'UTF-8'), 'url' => 'index.php?modname=report&amp;op=reportlist', 'class' => 'forma-button forma-button-v1'],
  ]));

  cout('<div class="std_block rpt-page sch-page">');
  cout('<p class="sch-warning"><i data-lucide="triangle-alert"></i> ' . $lang->def('_WARNING_REPORT') . '</p>');
  cout(get_schedulations_table($idrep));

  cout('</div>', 'content'); //std_block div
}

function del_report(){
  require_once _lms_ . '/lib/lib.report.php';
  $can_mod = checkPerm('mod', true);

  $acl_man = \Tangerine365\lib\Tangerine365::getAclManager();
  $level = \Tangerine365\lib\Tangerine365User::getCurrentUser()->getUserLevelId(\Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdst());
  $selectedReports = [];
  foreach ((array) ($_POST['chkreport'] ?? []) as $id) {
    $selectedReports[] = (int) $id;
  }
  foreach ($selectedReports as $id) {
    checkReport($id, true); // only reports of this tenant the user may change
  }

  if ($level == ADMIN_GROUP_GODADMIN || $can_mod) {
     $res = report_delete_filters($selectedReports);
     Util::jump_to('index.php?modname=report&op=reportlist&of_platform=lms&modrep=' . ($res ? 'true' : 'false'));
  }
  else{
    Util::jump_to('index.php?modname=report&op=reportlist&of_platform=lms');
  }

}

//******************************************************************************

function report_modify_name()
{
  checkPerm('mod', true);

  require_once _lms_ . '/admin/modules/report/report_ui.php';
  require_once _lms_ . '/lib/lib.report.php';

  $lang = Tangerine365Language::createInstance('report');
  $idrep = Tangerine365\lib\Get::req('modid', DOTY_INT, 0);
  checkReport($idrep, true);
  $session = \Tangerine365\lib\Session\SessionManager::getInstance()->getSession();
  $data = (array) $session->get(_REPORT_SESSION);
  $e = fn ($str) => htmlspecialchars((string) $str, ENT_QUOTES, 'UTF-8', false);
  $name = getReportNameById($idrep);

  cout(report_ui_header($e($name), 1, report_ui_type_label($data['id_report'] ?? 0, $data['columns_filter_category'] ?? ''), true) . '<div class="std_block rb">');
  if (Tangerine365\lib\Get::req('err', DOTY_ALPHANUM, '') === 'noname') {
    cout('<div class="rb-error-box" role="alert">Give the report a name.</div>');
  }
  if (Tangerine365\lib\Get::req('err', DOTY_ALPHANUM, '') === 'emails') {
    cout('<div class="rb-error-box" role="alert">One of the email addresses is not valid.</div>');
  }
  cout(
    Form::openForm('repcat_form', 'index.php?modname=report&op=modify_rows&modid=' . $idrep)
    . Form::getHidden('mod_name', 'mod_name', 1)
    . '<section class="rb-card"><h2>Details</h2><p class="rb-hint">The kind of report cannot be changed; create a new report for another kind.</p><div class="rb-fields">'
    . '<div class="rb-field"><label for="report_name">Report name</label><input type="text" id="report_name" name="report_name" maxlength="200" required value="' . $e($name) . '"></div>'
    . '<div class="rb-field"><label for="recipient_emails">Email the files to <small>(optional)</small></label>'
    . '<input type="text" id="recipient_emails" name="recipient_emails" maxlength="2000" placeholder="name@company.com, other@company.com" value="' . $e($data['recipient_emails'] ?? '') . '">'
    . '<p class="rb-help">Separate addresses with commas.</p></div>'
    . '</div></section>'
    . '<div class="rb-footer"><a class="rb-btn" href="index.php?modname=report&amp;op=reportlist">' . $lang->def('_UNDO') . '</a><span class="rb-spacer"></span>'
    . '<button type="submit" class="rb-btn rb-btn-primary">Continue <i data-lucide="arrow-right"></i></button></div>'
    . Form::closeForm()
  );
  cout('</div>', 'content');
}

function report_modify_rows()
{
  checkPerm('mod', true);

  $lang = Tangerine365Language::createInstance('report');
  $session = \Tangerine365\lib\Session\SessionManager::getInstance()->getSession();

  $reportTempData = $session->get(_REPORT_SESSION);

  $idrep = Tangerine365\lib\Get::req('modid', DOTY_INT, false);
  require_once _lms_ . '/lib/lib.report.php';
  checkReport($idrep, true);

  if (Tangerine365\lib\Get::req('mod_name', DOTY_INT, 0) == 1) {
    $reportTempData['report_name'] = trim((string) Tangerine365\lib\Get::req('report_name', DOTY_STRING, ''));
    $reportTempData['recipient_emails'] = trim((string) Tangerine365\lib\Get::req('recipient_emails', DOTY_STRING, ''));
    $session->set(_REPORT_SESSION, $reportTempData);
    $session->save();
    if ($reportTempData['report_name'] === '') {
      Util::jump_to('index.php?modname=report&op=modify_name&modid=' . $idrep . '&err=noname');
    }
    foreach (explode(',', $reportTempData['recipient_emails']) as $email) {
      if (trim($email) !== '' && !filter_var(trim($email), FILTER_VALIDATE_EMAIL)) {
        Util::jump_to('index.php?modname=report&op=modify_name&modid=' . $idrep . '&err=emails');
      }
    }
  }

  $row = sql_fetch_assoc(sql_query("SELECT * FROM %lms_report_filter WHERE id_filter=$idrep"));
  if (!empty($row && isset($row['id_report']))) {
    $reportTempData['id_report'] = $row['id_report'];
    $session->set(_REPORT_SESSION, $reportTempData);
    $session->save();
  }

  $obj_report = openreport();
  $obj_report->back_url = 'index.php?modname=report&op=modify_name&modid=' . $idrep;
  $obj_report->jump_url = 'index.php?modname=report&op=modify_rows&modid=' . $idrep;
  $obj_report->next_url = 'index.php?modname=report&op=modify_cols&modid=' . $idrep;

  if ($obj_report->id_report == 2 && Tangerine365\lib\Get::req('substep', DOTY_STRING, '') != 'columns_selection') {
    ob_end_clean();
    return Util::jump_to('index.php?r=adm/userselector/show&showSelectAll=true&instance=reportuser&id=' . $obj_report->id_report . '_' . $idrep);
  }

  require_once __DIR__ . '/report_ui.php';
  $page_title = report_ui_header(report_ui_step_title($reportTempData), 2, 'Choose what the report covers.', true, [
    ['label' => 'Back', 'url' => 'index.php?modname=report&amp;op=modify_name&amp;modid=' . $idrep, 'class' => 'rb-btn', 'icon' => '<i data-lucide="arrow-left"></i>'],
  ]) . '<div class="std_block rpt-page">';

  if ($obj_report->usestandardtitle_rows) {
    cout($page_title);
    $info = get_update_info();
    if ($info) {
      cout(getInfoUi($info));
    }
    //cout(Form::openForm('user_report_rows_courses_mod', $obj_report->jump_url));
  } else {
    //this is just used to pass std title string to object functions, who may use it
    $obj_report->page_title = $page_title;
  }

  $obj_report->get_rows_filter();

  if ($obj_report->usestandardtitle_rows) {
    //cout(Form::closeForm());
    cout('</div>'); //close title area
  }
}

function report_modify_columns()
{
  checkPerm('mod', true);
  require_once _base_ . '/lib/lib.form.php';
  $session = \Tangerine365\lib\Session\SessionManager::getInstance()->getSession();
  $reportTempData = $session->get(_REPORT_SESSION);

  // echo "<pre>";var_dump(["POST"=>$_POST,"REPORT SESSION"=>$reportTempData]);echo "</pre>";exit;
  if (isset($_POST['columns_filter'])) {
    $reportTempData['columns_filter_category'] = $_POST['columns_filter'];
    $session->set(_REPORT_SESSION, $reportTempData);
    $session->save();
  }

  $idrep = Tangerine365\lib\Get::req('modid', DOTY_INT, false);
  if (!isset($reportTempData['columns_filter_category'])) {
    // no kind of columns in the builder (a bookmark, or a session that has expired): load the saved report and start the edit again
    ob_end_clean();
    Util::jump_to('index.php?modname=report&op=report_open_filter&action=modify&idrep=' . (int) $idrep);
  }
  require_once _lms_ . '/lib/lib.report.php';
  checkReport($idrep, true);
  $lang = Tangerine365Language::createInstance('report');
  $row = sql_fetch_assoc(sql_query("SELECT * FROM %lms_report_filter WHERE id_filter=" . (int) $idrep));
  if (!empty($row && isset($row['id_report']))) {
    $reportTempData['id_report'] = $row['id_report'];
    $session->set(_REPORT_SESSION, $reportTempData);
    $session->save();
  }

  $obj_report = openreport();

  $obj_report->back_url = 'index.php?modname=report&op=modify_rows&modid=' . $idrep;
  $obj_report->jump_url = 'index.php?modname=report&op=modify_cols&modid=' . $idrep;
  $obj_report->next_url = 'index.php?modname=report&op=report_save&modid=' . $idrep;



  if ($obj_report->id_report == 4 && Tangerine365\lib\Get::req('substep', DOTY_STRING, '') != 'columns_selection') {
    ob_end_clean();
    return Util::jump_to('index.php?r=adm/userselector/show&showSelectAll=true&instance=reportuser&id=' . $obj_report->id_report . '_' . $idrep);
  }

  //page title
  require_once __DIR__ . '/report_ui.php';
  $page_title = report_ui_header(report_ui_step_title($reportTempData), 3, 'Pick the columns, filters and order of your report.', true, [
    ['label' => 'Back', 'url' => report_ui_selection_url($reportTempData, $idrep), 'class' => 'rb-btn', 'icon' => '<i data-lucide="arrow-left"></i>'],
  ]) . '<div class="std_block rpt-page">';

  /*$info = get_update_info();
    if($info) cout( getInfoUi($info) );*/

  if ($obj_report->useStandardTitle_Columns()) {
    cout($page_title);
    $info = get_update_info();
    if ($info) {
      cout(getInfoUi($info));
    }
    cout(Form::openForm('user_report_columns_courses_mod', $obj_report->jump_url));
  } else {
    //this is used just to pass std title string to object functions, who may use it
    $obj_report->page_title = $page_title;
  }
  $obj_report->get_columns_filter($reportTempData['columns_filter_category']);

  if ($obj_report->useStandardTitle_Columns()) {
    cout(Form::openButtonSpace());
    cout(
      Form::getBreakRow()
        //. Form::getButton('pre_filter', 'pre_filter', $lang->def('_SHOW_NOSAVE', 'report'))
        . Form::getButton('undo_filter', 'undo_filter', $lang->def('_UNDO', 'report'), 'rb-btn')
        . Form::getButton('ok_filter', 'import_filter', 'Save and generate report', 'rb-btn rb-btn-primary')
    );
    cout(Form::closeButtonSpace());
    // cout(Form::closeForm());
  }
  cout('</div>'); //close std_block div
  // the new look of the columns step, as on the create path (see report_columns_filter)
  require_once __DIR__ . '/report_columns_design.php';
  cout(report_columns_design($lang));
  cout(report_ui_columns_script());
}

function send_email($idrep)
{
  //Verifica se esiste una pianificazione one shot attiva per l'utente
  $user_id = \Tangerine365\lib\Tangerine365User::getCurrentUser()->getId();
  $qry = "SELECT * FROM %lms_report_schedule schedules
				JOIN %lms_report_schedule_recipient recipients ON recipients.id_report_schedule = schedules.id_report_schedule AND recipients.id_user = $user_id
				WHERE schedules.period LIKE '%now%'
				AND schedules.id_report_filter=$idrep
				AND schedules.enabled = 1
			";
  $background_task_search = sql_query($qry);
  if ($background_task_search->num_rows == 0) {
    $recipients = [$user_id];
    report_save_schedulation($idrep, 'Send report email', 'now,', '', $recipients);
    report_audit_event('Report Send Request', 'Report e-mail to the person who asked requested', 'report.send_requested', 'report', $idrep, getReportNameById($idrep), true, ['Recipients' => '1 (the person who asked)']);
  } else {
    report_audit_event('Report Send Request', 'Report e-mail requested again while one is waiting', 'report.send_requested', 'report', $idrep, getReportNameById($idrep), true, ['Already waiting' => 'Yes']);
  }

  Util::jump_to('index.php?modname=report&op=reportlist');
}

function report_queue_update($report_id, $params,$redirect = false) {
  $dbDriver = getDatabaseDriver();
  try {
      if (empty($params)) {
          return false;
      }

      $setClauses = [];
      foreach ($params as $column => $value) {
          if (is_null($value)) {
              $setClauses[] = "$column = NULL";
          } else {
              $setClauses[] = "$column = '" . addslashes($value) . "'";
          }
      }

      $setClause = implode(", ", $setClauses);

      $currentDate = sql_get_current_date();

      //check if the report exist
      $reportExists = sql_query("SELECT * FROM learning_report_queue WHERE report_id = $report_id");

      if($reportExists && sql_num_rows($reportExists) > 0) {
         // update the existing record
          $updateQuery = "UPDATE learning_report_queue SET $setClause, updated_at = $currentDate WHERE report_id = $report_id
          ";
          $res = sql_query($updateQuery);

          if($redirect){
            Util::jump_to('index.php?modname=report&op=reportlist');
          }

          return $res !== false;
      }
      else{
        return report_queue_save($report_id, $redirect);
      }

  } catch (Exception $e) {
      return false;
  }
}

function create_report_queue_table():bool{
    $dbDriver = getDatabaseDriver();
    try {
        $createTableQuery = '';
        switch ($dbDriver) {
            case 'mssql':
                $createTableQuery = "
                  IF NOT EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_NAME = 'learning_report_queue')
                    BEGIN
                        CREATE TABLE learning_report_queue (
                            id INT IDENTITY(1,1) PRIMARY KEY,
                            report_id INT NOT NULL,
                            report_status VARCHAR(20) NOT NULL DEFAULT 'pending' CHECK (report_status IN ('pending', 'processing', 'completed', 'failed')),
                            file_path NVARCHAR(MAX) NULL,
                            error_message NVARCHAR(1000) NULL,
                            created_at DATETIME2 DEFAULT GETDATE(),
                            updated_at DATETIME2 DEFAULT GETDATE()
                        )
                    END";
                break;

                default:
                    $createTableQuery = "
                    CREATE TABLE IF NOT EXISTS learning_report_queue (
                        id INT AUTO_INCREMENT PRIMARY KEY,
                        report_id INT NOT NULL,
                        report_status ENUM('pending', 'processing', 'completed', 'failed') DEFAULT 'pending',
                        file_path TEXT NULL,
                        error_message VARCHAR(1000) NULL,
                        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                        updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
                    )
                ";
        }

         sql_query($createTableQuery);
        return true;
    } catch (Exception $e) {
        return false;
    }
}

function queue_reports():bool {
    try {
        // Ensure the queue table exists
        if (!create_report_queue_table()) {
            throw new Exception("Failed to create or verify the learning_report_queue table.");
        }

        // Fetch all reports not in the queue
        $missingReportsQuery = "SELECT r.id_filter FROM %lms_report_filter r LEFT JOIN learning_report_queue rq ON r.id_filter = rq.report_id WHERE rq.report_id IS NULL";

        $missingReports = sql_query($missingReportsQuery);

        if ($missingReports && sql_num_rows($missingReports) > 0) {
            $dbCurrentDate = sql_get_current_date();

            while ($row = sql_fetch_assoc($missingReports)) {
                $reportId = $row['id_filter'];

                $insertQuery = "
                    INSERT INTO learning_report_queue (report_id, report_status, created_at, updated_at)
                    VALUES ($reportId, 'pending', $dbCurrentDate, $dbCurrentDate)
                ";
                sql_query($insertQuery);
                notify_report_creator($reportId);
            }
        }

        return true;
    } catch (Exception $e) {
        return false;
    }
}

function report_queue_save($reportId, $redirect = false) {
    try {
        // Ensure the queue table exists
        if (!create_report_queue_table()) {
            throw new Exception("Failed to create or verify the learning_report_queue table.");
        }

        $dbCurrentDate = sql_get_current_date();

        $reportExists = sql_query("SELECT * FROM learning_report_queue WHERE report_id = $reportId");

        if (!$reportExists || sql_num_rows($reportExists) <= 0) {
            $insertQuery = "INSERT INTO learning_report_queue (report_id, report_status, created_at, updated_at)
                            VALUES ($reportId, 'pending', $dbCurrentDate, $dbCurrentDate)";
            $res = sql_query($insertQuery);
            notify_report_creator($reportId);
        }

        if ($redirect) {
            Util::jump_to('index.php?modname=report&op=reportlist');
        }

        return $res !== false;
    } catch (Exception $e) {
        return false;
    }
}

function notify_report_creator($reportId){
    $mailer = Tangerine365\lib\Mailer\Tangerine365Mailer::getInstance();

    $query = "SELECT u.email, u.firstname , r.filter_name AS report_name FROM core_user u INNER JOIN learning_report_filter r ON u.idst = r.author JOIN learning_report_queue rq ON rq.report_id = r.id_filter WHERE r.id_filter = $reportId";


    $result = sql_query($query);
    $row = sql_fetch_assoc($result);
    if(!empty($row)){
        $creatorEmail = $row['email'];
        $creatorName = $row['firstname'];
        $reportName = $row['report_name'];

        $emailBody = "
            <p>Hello <b>$creatorName</b>,</p>
            <p>Your requested report <strong>$reportName</strong> (ID: <strong>$reportId</strong>) has been queued for processing.</p>
            <p>Once the report is generated, you will receive another email with the download link or attachment.</p>
            <p>Thank you for your patience!</p>
            <p>Best Regards,</p>
        ";

        $params['use_recipient_aclname'] = true;
        $subject = "Report Queued: " . strtoupper($reportName);

        $mailer->SendMail([$creatorEmail], $subject, $emailBody, null, [], $params);
    }
}

function download_report()
{
  require_once _base_ . '/lib/lib.download.php';
  require_once _lms_ . '/lib/lib.report.php';
  require_once _lms_ . '/lib/lib.reportqueue.php';

  $report_id = Tangerine365\lib\Get::req('idrep', DOTY_INT, 0);
  $downloadType = Tangerine365\lib\Get::req('dt', DOTY_ALPHANUM, '');
  if (!$report_id || !in_array($downloadType, ['csv', 'xls', 'pdf', 'html'], true)) {
    Util::jump_to('index.php?modname=report&op=reportlist');
  }
  checkReport($report_id);

  $folder = _files_ . '/common/report';
  $file = function () use ($report_id, $downloadType, $folder) {
    $row = sql_fetch_assoc(sql_query('SELECT report_status, file_path FROM %lms_report_queue WHERE report_id = ' . (int) $report_id));
    $paths = ($row['report_status'] ?? '') === 'completed' && !empty($row['file_path']) ? unserialize($row['file_path'], ['allowed_classes' => false]) : [];
    $name = is_array($paths) && !empty($paths[$downloadType]) ? basename($paths[$downloadType]) : '';

    return $name !== '' && is_file($folder . '/' . $name) ? $name : '';
  };

  // the file may have been cleaned away: build it again rather than fail
  $fileName = $file();
  // the PDF is printed on its first download, from the stored HTML file (the HTML is made again if it is gone)
  for ($try = 0; $fileName === '' && $try < 2; ++$try) {
    if ($downloadType === 'pdf' && ($fileName = report_add_pdf($report_id)) === false) {
      Util::jump_to('index.php?modname=report&op=show_results&idrep=' . (int) $report_id . '&err=pdf_too_large');
    }
    if ($fileName === '' && $try === 0 && report_generate_now($report_id, false)) {
      $fileName = $file();
    }
  }
  if ($fileName === '') {
    Util::jump_to('index.php?modname=report&op=reportlist&err=nofile');
  }

  report_audit_event('Report Download', 'Generated report file downloaded', 'report.downloaded', 'report', $report_id, getReportNameById($report_id), true, ['Format' => $downloadType, 'File' => $fileName]);
  $niceName = trim(preg_replace('/[^A-Za-z0-9 _-]+/', '', html_entity_decode((string) getReportNameById($report_id), ENT_QUOTES, 'UTF-8'))) ?: 'report';
  $ext = strtolower(pathinfo($fileName, PATHINFO_EXTENSION)); // .xlsx now, .xls for files made before
  sendFile('/common/report/', $fileName, $ext, $niceName . '_' . date('Y-m-d', filemtime($folder . '/' . $fileName)) . '.' . $ext);
}

// switch
function reportDispatch($op)
{
  if (isset($_POST['save_showed'])) {
    $op = 'report_schedule';
  }

  switch ($op) {
    case 'reportlist':
      if (isset($_GET['action']) && isset($_GET['idrep']) && $_GET['action'] == 'send_email') {
          $idRep = sanitizeInt($_GET['idrep']);
        require_once _lms_ . '/lib/lib.report.php';
        checkReport($idRep);
        send_email($idRep);
      }
      reportlist();
      break;

    case 'report_category':
      report_category();
      break;

    case 'report_rows_filter':
      report_rows_filter();
      break;

    case 'report_sel_columns':
      // report_sel_columns();
      report_columns_filter();
      break;

    case 'report_columns_filter':
      report_columns_filter();
      break;

    case 'report_save':
      if (Tangerine365\lib\Get::req('nosave', DOTY_INT, 0) > 0) {
        report_show_results(false);
      }
      report_save_filter();

      break;

    case 'show_results':
      report_show_results(Tangerine365\lib\Get::req('idrep', DOTY_INT, false));

      break;

    case 'modify_name':
      report_modify_name();

      break;

    case 'modify_rows':
      report_modify_rows();

      break;

    case 'modify_cols':
      report_modify_columns();

      break;

    case 'sched_mod':
      require_once _lms_ . '/admin/modules/report/report_schedule.php';
      modify_schedulation();

      break;

    case 'report_open_filter':
      report_open_filter();

      break;

    case 'report_schedule':
      require_once _lms_ . '/admin/modules/report/report_schedule.php';
      schedule_report();

      break;

    case 'schedulelist':
      schedulelist();

      break;

    case 'report_delete':
      del_report();
      break;
    case 'download_report':
      download_report();
      break;
    case 'generate_report':
    case 'regenerate_report':
      // the files are built now; when that is not possible the scheduler picks the report up
      $reportId = Tangerine365\lib\Get::req('idrep', DOTY_INT, 0);
      require_once _lms_ . '/lib/lib.report.php';
      checkReport($reportId);
      report_audit_event('Report Generation Request', 'Report generation requested', 'report.generation_requested', 'report', $reportId, getReportNameById($reportId));
      require_once _lms_ . '/lib/lib.reportqueue.php';
      $ready = report_generate_now($reportId);
      Util::jump_to('index.php?modname=report&op=show_results&idrep=' . $reportId . '&gen=' . ($ready ? 'ok' : 'queued'));
      break;
  } // end switch
}
