/*
 * Sends the certificate the browser has just drawn to the server once, in the formats the server asks for (store_formats in the
 * downloadcert / downloadmetacert answer). The server keeps them as set in Configuration > LMS > Certificate storage.
 * It runs in the background: a failure never gets in the way of the download.
 *
 * CertificateStore.save({certificate_id, course_id, user_id, id_association}, data.store_formats, pngDataUrl, makePdfBlob, authenticRequest)
 */
window.CertificateStore = {
    save: function (ids, formats, pngDataUrl, makePdfBlob, authenticRequest) {
        if (!Array.isArray(formats) || !formats.length) {
            return Promise.resolve();
        }
        return Promise.all(formats.map(function (format) {
            var blob;
            try {
                blob = format === 'pdf' ? makePdfBlob() : CertificateStore.dataUrlToBlob(pngDataUrl);
            } catch (e) {
                console.warn('Certificate storage: could not make the ' + format, e);
                return null;
            }
            var form = new FormData();
            form.append('certificate_id', ids.certificate_id || 0);
            form.append('course_id', ids.course_id || 0);
            form.append('user_id', ids.user_id || 0);
            form.append('id_association', ids.id_association || 0);
            form.append('format', format);
            // the page's own signature, unless the caller's is missing or a PHP tag left in a static script
            var signature = authenticRequest && authenticRequest.indexOf('<?') === -1 ? authenticRequest : (window.CERT_STORE_SIGNATURE || '');
            form.append('authentic_request', signature);
            form.append('file', blob, 'certificate.' + format);

            // relative, like the download request of the same page (appLms/ or appCore/ajax.adm_server.php)
            return fetch('ajax.adm_server.php?mn=certificate&plf=lms&op=storecert', {
                method: 'POST',
                body: form,
                headers: {'X-Requested-With': 'XMLHttpRequest'}
            }).then(function (response) {
                return response.json();
            }).then(function (answer) {
                if (!answer || !answer.success) {
                    console.warn('Certificate storage: ' + ((answer && answer.message) || 'not stored'));
                }
            }).catch(function (e) {
                console.warn('Certificate storage failed', e);
            });
        }));
    },

    dataUrlToBlob: function (dataUrl) {
        var parts = dataUrl.split(',');
        var mime = (parts[0].match(/:(.*?);/) || [])[1] || 'image/png';
        var bytes = atob(parts[1]);
        var array = new Uint8Array(bytes.length);
        for (var i = 0; i < bytes.length; i++) {
            array[i] = bytes.charCodeAt(i);
        }
        return new Blob([array], {type: mime});
    }
};
