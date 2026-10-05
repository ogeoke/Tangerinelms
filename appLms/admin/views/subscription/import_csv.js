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
