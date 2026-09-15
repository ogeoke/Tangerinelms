(function () {
    'use strict';

    document.addEventListener('change', function (event) {
        if (event.target.matches('.js-knr-per-page')) {
            event.target.form.submit();
        }
    });
}());
