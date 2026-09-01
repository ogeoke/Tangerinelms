(function () {
    'use strict';
    var app = document.querySelector('.ka-admin-conversations');
    if (!app) return;
    var status = app.querySelector('.ka-admin-status');
    var dialog = app.querySelector('.ka-admin-confirm');
    var pendingRow = null;
    var post = async function (url, row) {
        var data = new FormData();
        data.append('authentic_request', app.dataset.authenticRequest);
        data.append('conversation_id', row.dataset.conversationId);
        var response = await fetch(url, {method: 'POST', body: data, credentials: 'same-origin'});
        var json = await response.json();
        if (!json.success) throw new Error(json.message || 'The action failed.');
        return json;
    };
    app.addEventListener('click', async function (event) {
        var action = event.target.closest('[data-action]');
        if (action) {
            var row = action.closest('tr');
            if (action.dataset.action === 'delete') { pendingRow = row; dialog.hidden = false; dialog.querySelector('[data-confirm-delete]').focus(); return; }
            try {
                var kind = action.dataset.action;
                var json = await post(kind === 'archive' ? app.dataset.archiveUrl : app.dataset.restoreUrl, row);
                status.textContent = json.message;
                var pill = row.querySelector('.ka-status-pill');
                var archived = kind === 'archive';
                pill.textContent = archived ? 'Archived' : 'Active';
                pill.className = 'ka-status-pill ' + (archived ? 'is-archived' : 'is-active');
                action.dataset.action = archived ? 'restore' : 'archive';
                action.textContent = archived ? 'Restore' : 'Archive';
            } catch (error) { status.textContent = error.message; }
            return;
        }
        if (event.target.closest('[data-cancel-delete]') || event.target === dialog) { dialog.hidden = true; pendingRow = null; return; }
        if (event.target.closest('[data-confirm-delete]') && pendingRow) {
            try { var json = await post(app.dataset.deleteUrl, pendingRow); pendingRow.remove(); dialog.hidden = true; pendingRow = null; status.textContent = json.message; }
            catch (error) { dialog.hidden = true; pendingRow = null; status.textContent = error.message; }
        }
    });
}());
