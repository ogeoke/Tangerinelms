// Plain text fields and textareas may not hold < or > (markup). Flag the field as it is typed in and stop
// the form or dialog from being sent while one is flagged. The server refuses such a request anyway
// (Boot::rejectMarkupInPlainFields in lib/lib.bootstrap.php); this only says so before the round trip.
// Rich text editors (TinyMCE), passwords and search boxes are left alone.
(function () {
    var MESSAGE = 'This field cannot contain the characters < or >.';
    var TEXT_TYPES = ['text', 'email', 'tel', 'url', ''];

    function isPlainField(el) {
        if (!el || el.disabled || el.readOnly || el.hasAttribute('data-allow-markup')) {
            return false;
        }
        if (el.tagName === 'TEXTAREA') {
            // TinyMCE hides its textarea; the classes mark the ones it is about to take over
            return !/(^|\s)(tinymce_simple|tinymce_complex|sd-deferred-editor)(\s|$)/.test(el.className)
                && !(window.tinymce && el.id && window.tinymce.get && window.tinymce.get(el.id));
        }
        if (el.tagName !== 'INPUT' || TEXT_TYPES.indexOf((el.getAttribute('type') || '').toLowerCase()) === -1) {
            return false;
        }
        return !/pass|pwd|search/i.test((el.name || '') + ' ' + (el.id || '') + ' ' + el.className);
    }

    function check(el) {
        var bad = isPlainField(el) && /[<>]/.test(el.value);
        var note = el.nextElementSibling && el.nextElementSibling.classList.contains('field-check-error') ? el.nextElementSibling : null;
        el.setCustomValidity(bad ? MESSAGE : '');
        if (bad) {
            el.setAttribute('aria-invalid', 'true');
            if (!note) {
                note = document.createElement('div');
                note.className = 'field-check-error';
                note.setAttribute('role', 'alert');
                note.textContent = MESSAGE;
                note.style.cssText = 'color:#d32f2f;font-size:12px;margin-top:4px;';
                el.insertAdjacentElement('afterend', note);
            }
        } else if (note) {
            el.removeAttribute('aria-invalid');
            note.remove();
        }
        return !bad;
    }

    // the fields that a submit button sends: its form, or the dialog it sits in
    function fieldsFor(target) {
        var scope = target.form || target.closest('form, .yui-dialog, .modal, [role="dialog"], .ui-dialog');
        return scope ? scope.querySelectorAll('input, textarea') : [];
    }

    function firstInvalid(fields) {
        var first = null;
        Array.prototype.forEach.call(fields, function (el) {
            if (!check(el) && !first) {
                first = el;
            }
        });
        return first;
    }

    function block(event, invalid) {
        event.preventDefault();
        event.stopImmediatePropagation();
        invalid.focus();
    }

    document.addEventListener('input', function (event) {
        if (event.target.matches && event.target.matches('input, textarea')) {
            check(event.target);
        }
    }, true);

    document.addEventListener('submit', function (event) {
        var invalid = firstInvalid(event.target.querySelectorAll('input, textarea'));
        if (invalid) {
            block(event, invalid);
        }
    }, true);

    // dialogs (YUI, Bootstrap) often send with a button handler instead of a form submit
    document.addEventListener('click', function (event) {
        var button = event.target.closest && event.target.closest('button, input[type="submit"], input[type="button"], a.btn, .yui-button');
        if (!button) {
            return;
        }
        var label = ((button.name || '') + ' ' + (button.value || '') + ' ' + button.className + ' ' + button.textContent).toLowerCase();
        if (button.hasAttribute('data-dismiss') || button.hasAttribute('data-bs-dismiss') || /cancel|close|undo|back|annulla|reset|×/.test(label)) {
            return;
        }
        var invalid = firstInvalid(fieldsFor(button));
        if (invalid) {
            block(event, invalid);
        }
    }, true);

    // a request the server refused (rejectRequest in lib/lib.bootstrap.php): show its message, whatever the screen does with the error
    function showRejection(text) {
        try {
            var data = JSON.parse(text);
            if (data && data.rejected && data.message) {
                // LMSNotification is a top-level const in lms-notifications.js, so not on window
                if (typeof LMSNotification !== 'undefined' && window.jQuery && jQuery.toast) {
                    LMSNotification.error(data.message, data.title || 'Validation Error');
                } else {
                    alert(data.message);
                }
            }
        } catch (e) { /* not a rejection */ }
    }

    var send = XMLHttpRequest.prototype.send;
    XMLHttpRequest.prototype.send = function () {
        this.addEventListener('load', function () {
            if (this.status === 422 && (this.responseType === '' || this.responseType === 'text')) {
                showRejection(this.responseText);
            }
        });
        return send.apply(this, arguments);
    };
    if (window.fetch) {
        var fetchOriginal = window.fetch;
        window.fetch = function () {
            return fetchOriginal.apply(this, arguments).then(function (response) {
                if (response.status === 422) {
                    response.clone().text().then(showRejection);
                }
                return response;
            });
        };
    }
})();
