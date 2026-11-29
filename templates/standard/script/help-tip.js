// Field tips: the "i" beside a field name (help_tip_label() in lib/lib.template.php).
// Hover and keyboard focus show the text in CSS. This script opens a tip on a tap or on Enter/Space,
// closes it on a tap elsewhere or on Escape, and stops the tap from reaching the field's label.
(function () {
    function closeTips() {
        document.querySelectorAll('.help-tip.is-open').forEach(function (tip) {
            tip.classList.remove('is-open');
        });
    }

    document.addEventListener('click', function (event) {
        var tip = event.target.closest('.help-tip');
        if (!tip) {
            closeTips();
            return;
        }
        // preventDefault keeps the click from activating the label's field
        event.preventDefault();
        var wasOpen = tip.classList.contains('is-open');
        closeTips();
        if (!wasOpen) {
            tip.classList.add('is-open');
        }
    });

    document.addEventListener('keydown', function (event) {
        if (event.key === 'Escape') {
            closeTips();
            return;
        }
        var tip = event.target.closest('.help-tip');
        if (tip && (event.key === 'Enter' || event.key === ' ')) {
            event.preventDefault();
            tip.click();
        }
    });
}());
