// Refuse a picked file whose name has more than one extension (report.pdf.exe), or whose extension
// is not in the input's accept list, before the form is sent. The server checks again on save
// (Validator::strictUploadRejection in lib/lib.utils.php); this only saves a wasted upload.
(function () {
    function rejection(input, file) {
        if (file.name.split('.').length > 2) {
            return 'The file name must have only one extension.';
        }
        var exts = (input.getAttribute('accept') || '').split(',').map(function (a) { return a.trim().toLowerCase(); })
            .filter(function (a) { return a.charAt(0) === '.'; });
        var ext = file.name.indexOf('.') > 0 ? '.' + file.name.split('.').pop().toLowerCase() : '';
        if (exts.length && exts.indexOf(ext) === -1) {
            return 'Accepted formats: ' + exts.join(', ').toUpperCase().replace(/\./g, '') + '.';
        }
        return null;
    }

    // SweetAlert2 (loaded by the layouts), not a native alert(), which blocks the page; without it, the
    // browser's own non-blocking validation bubble on the input
    function notify(input, message) {
        if (window.Swal && typeof window.Swal.fire === 'function') {
            window.Swal.fire({ icon: 'error', title: 'File not accepted', text: message });
            return;
        }
        input.setCustomValidity(message);
        input.reportValidity();
        input.addEventListener('change', function () { input.setCustomValidity(''); }, { once: true });
    }

    // capture phase, so the page's own change handlers already see the cleared input
    document.addEventListener('change', function (event) {
        var input = event.target;
        if (!(input instanceof HTMLInputElement) || input.type !== 'file' || !input.files) {
            return;
        }
        for (var i = 0; i < input.files.length; i++) {
            var name = input.files[i].name, reason = rejection(input, input.files[i]);
            if (reason) {
                input.value = '';
                notify(input, '"' + name + '" cannot be uploaded. ' + reason);
                return;
            }
        }
    }, true);
})();
