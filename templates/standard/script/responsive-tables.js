// Phones: DataTables scroll-mode tables (scrollX) show the body's own header row (responsive.css).
// A tap there is forwarded to the pinned header cell so sorting still works, and the pinned
// header's sort classes are copied back on every draw so the visible arrows stay right.
(function () {
    function isPhone() {
        return window.innerWidth <= 767.98;
    }

    function syncSortClasses(scroll) {
        var pinned = scroll.querySelectorAll('.dataTables_scrollHeadInner > table > thead > tr > th');
        var visible = scroll.querySelectorAll('.dataTables_scrollBody > table > thead > tr > th');
        for (var i = 0; i < visible.length && i < pinned.length; i++) {
            visible[i].className = pinned[i].className;
        }
    }

    document.addEventListener('click', function (e) {
        var th = e.target.closest('.dataTables_scrollBody > table > thead > tr > th');
        if (!th || !isPhone()) {
            return;
        }
        var scroll = th.closest('.dataTables_scroll');
        var index = Array.prototype.indexOf.call(th.parentNode.children, th);
        var headerCell = scroll && scroll.querySelectorAll('.dataTables_scrollHeadInner > table > thead > tr > th')[index];
        if (headerCell) {
            headerCell.click();
        }
    });

    if (window.jQuery) {
        jQuery(document).on('draw.dt', function (e) {
            var wrapper = e.target.closest ? e.target.closest('.dataTables_wrapper') : null;
            var scroll = wrapper && wrapper.querySelector('.dataTables_scroll');
            if (scroll && isPhone()) {
                syncSortClasses(scroll);
            }
        });
    }
})();
