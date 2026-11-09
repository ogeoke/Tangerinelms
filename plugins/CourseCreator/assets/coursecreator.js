// SCORM Builder pages (the AI help page and the planner): the little "i" tips open by hover, by a tap or with the keyboard, and the counter of the pasted text.
(function () {
    'use strict';
    function close() {
        Array.prototype.forEach.call(document.querySelectorAll('.cc-tip.is-open'), function (n) { n.classList.remove('is-open'); });
    }
    document.addEventListener('click', function (e) {
        var t = e.target && e.target.closest ? e.target.closest('.cc-tip') : null;
        var was = t && t.classList.contains('is-open');
        close();
        if (t) {
            e.preventDefault();
            if (!was) { t.classList.add('is-open'); }
        }
    });
    document.addEventListener('keydown', function (e) {
        var t = e.target;
        if (t && t.classList && t.classList.contains('cc-tip') && (e.key === 'Enter' || e.key === ' ')) {
            e.preventDefault();
            t.click();
        } else if (e.key === 'Escape') {
            close();
        }
    });
    var box = document.getElementById('cc-pasted');
    var out = document.getElementById('cc-count');
    if (box && out) {
        var show = function () { out.textContent = box.value.length.toLocaleString('en-US') + ' / 20,000'; };
        box.addEventListener('input', show);
        show();
    }
}());
