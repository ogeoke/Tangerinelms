document.addEventListener('DOMContentLoaded', function () {
  var form = document.getElementById('import_course_users');
  var input = document.getElementById('file_import');
  if (!form || !input) return;

  var MAX_BYTES = 20 * 1024 * 1024;
  var drop = document.getElementById('csi-drop');
  var selected = document.getElementById('csi-selected');
  var error = document.getElementById('csi-file-error');
  var submit = document.getElementById('csi-submit');
  var submitting = false;

  function formatSize(bytes) {
    if (bytes < 1024) return bytes + ' B';
    if (bytes < 1024 * 1024) return (bytes / 1024).toFixed(1) + ' KB';
    return (bytes / 1024 / 1024).toFixed(1) + ' MB';
  }

  function validate(file) {
    if (!/\.csv$/i.test(file.name)) return '"' + file.name + '" is not a CSV file. Only .csv files are allowed.';
    if (file.size > MAX_BYTES) return '"' + file.name + '" is ' + formatSize(file.size) + '. The maximum file size is 20MB.';
    if (file.size === 0) return '"' + file.name + '" is empty.';
    return '';
  }

  function update() {
    var file = input.files && input.files[0];
    var message = file ? validate(file) : '';
    if (message) input.value = '';
    error.textContent = message;
    var ok = !!file && !message;
    selected.hidden = !ok;
    drop.hidden = ok;
    submit.disabled = !ok;
    if (ok) {
      document.getElementById('csi-selected-name').textContent = file.name;
      document.getElementById('csi-selected-size').textContent = formatSize(file.size);
    }
  }

  input.addEventListener('change', update);
  document.getElementById('csi-remove').addEventListener('click', function () {
    input.value = '';
    update();
    input.focus();
  });

  ['dragenter', 'dragover'].forEach(function (type) {
    drop.addEventListener(type, function (event) {
      event.preventDefault();
      drop.classList.add('is-dragover');
    });
  });
  drop.addEventListener('dragleave', function () { drop.classList.remove('is-dragover'); });
  drop.addEventListener('drop', function (event) {
    event.preventDefault();
    drop.classList.remove('is-dragover');
    var files = event.dataTransfer && event.dataTransfer.files;
    if (!files || !files.length) return;
    var single = new DataTransfer();
    single.items.add(files[0]);
    input.files = single.files;
    update();
  });

  form.addEventListener('submit', function (event) {
    if (submitting || submit.disabled) {
      event.preventDefault();
      return;
    }
    submitting = true;
    submit.disabled = true;
    submit.setAttribute('aria-busy', 'true');
    document.getElementById('csi-submit-label').textContent = 'Importing…';
    var icon = submit.querySelector('svg');
    if (icon) icon.classList.add('csi-spin');
  });

  // Back/forward cache can restore the page mid-submit.
  window.addEventListener('pageshow', function () {
    submitting = false;
    submit.removeAttribute('aria-busy');
    document.getElementById('csi-submit-label').textContent = 'Import Subscriptions';
    update();
  });

  update();
});

// Results page (import_csv_step_2): search, pagination and report download.
document.addEventListener('DOMContentLoaded', function () {
  var table = document.getElementById('csi-results');
  if (!table) return;

  var PAGE_SIZE = 10;
  var rows = Array.prototype.slice.call(table.tBodies[0].rows).filter(function (tr) { return !tr.classList.contains('csi-noresults'); });
  var noResults = table.querySelector('.csi-noresults');
  var info = document.getElementById('csi-pager-info');
  var nav = document.getElementById('csi-pager-nav');
  var search = document.getElementById('csi-search');
  var page = 1;

  function button(label, target, opts) {
    var b = document.createElement('button');
    b.type = 'button';
    b.textContent = label;
    if (opts.aria) b.setAttribute('aria-label', opts.aria);
    if (opts.current) b.setAttribute('aria-current', 'page');
    b.disabled = !!opts.disabled;
    b.addEventListener('click', function () { page = target; render(); });
    return b;
  }

  function render() {
    var term = search.value.trim().toLowerCase();
    var matches = rows.filter(function (tr) {
      return !term || tr.textContent.toLowerCase().indexOf(term) !== -1;
    });
    var pages = Math.max(1, Math.ceil(matches.length / PAGE_SIZE));
    page = Math.min(Math.max(page, 1), pages);
    var start = (page - 1) * PAGE_SIZE;
    var visible = matches.slice(start, start + PAGE_SIZE);

    rows.forEach(function (tr) { tr.hidden = visible.indexOf(tr) === -1; });
    noResults.hidden = matches.length > 0;
    info.textContent = matches.length
      ? 'Showing ' + (start + 1) + ' to ' + (start + visible.length) + ' of ' + matches.length + ' records'
      : 'Showing 0 of ' + rows.length + ' records';

    nav.innerHTML = '';
    if (pages < 2) return;
    nav.appendChild(button('«', 1, { aria: 'First page', disabled: page === 1 }));
    nav.appendChild(button('‹', page - 1, { aria: 'Previous page', disabled: page === 1 }));
    var from = Math.max(1, Math.min(page - 2, pages - 4));
    for (var p = from; p <= Math.min(pages, from + 4); p++) {
      nav.appendChild(button(String(p), p, { aria: 'Page ' + p, current: p === page }));
    }
    nav.appendChild(button('›', page + 1, { aria: 'Next page', disabled: page === pages }));
    nav.appendChild(button('»', pages, { aria: 'Last page', disabled: page === pages }));
  }

  search.addEventListener('input', function () { page = 1; render(); });
  render();

  var reportButton = document.getElementById('csi-report');
  var data = document.getElementById('csi-report-data');
  if (!reportButton || !data) return;

  function cell(value) {
    var text = String(value == null ? '' : value);
    // Stop spreadsheet apps from evaluating CSV-sourced values as formulas.
    if (/^[=+\-@\t\r]/.test(text)) text = "'" + text;
    return '"' + text.replace(/"/g, '""') + '"';
  }

  reportButton.addEventListener('click', function () {
    var lines = [['Username', 'Last Name', 'First Name', 'Status', 'Message']].concat(JSON.parse(data.textContent));
    var csv = '﻿' + lines.map(function (line) { return line.map(cell).join(','); }).join('\r\n') + '\r\n';
    var url = URL.createObjectURL(new Blob([csv], { type: 'text/csv;charset=utf-8' }));
    var link = document.createElement('a');
    link.href = url;
    link.download = reportButton.getAttribute('data-filename');
    document.body.appendChild(link);
    link.click();
    link.remove();
    setTimeout(function () { URL.revokeObjectURL(url); }, 0);
  });
});
