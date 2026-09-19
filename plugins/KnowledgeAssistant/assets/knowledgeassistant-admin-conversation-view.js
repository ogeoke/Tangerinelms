(function () {
    'use strict';
    var view = document.querySelector('.ka-admin-conversation-view');
    if (!view) return;
    var status = view.querySelector('.ka-admin-status');
    var dialog = view.querySelector('.ka-admin-confirm');
    var lastFocused = null;
    var post = async function (url) {
        var data = new FormData();
        data.append('authentic_request', view.dataset.authenticRequest);
        data.append('conversation_id', view.dataset.conversationId);
        var response = await fetch(url, {method: 'POST', body: data, credentials: 'same-origin'});
        var json = await response.json();
        if (!response.ok || !json.success) throw new Error(json.message || 'The action failed.');
        return json;
    };
    var closeDialog = function () { if (!dialog) return; dialog.hidden = true; if (lastFocused) lastFocused.focus(); };
    document.addEventListener('click', async function (event) {
        var action = event.target.closest('[data-conversation-action]');
        if (action) {
            if (action.dataset.conversationAction === 'delete') { lastFocused = action; dialog.hidden = false; dialog.querySelector('[data-cancel-delete]').focus(); return; }
            var kind = action.dataset.conversationAction;
            action.disabled = true;
            try {
                var json = await post(kind === 'archive' ? view.dataset.archiveUrl : view.dataset.restoreUrl);
                var archived = kind === 'archive';
                var pill = view.querySelector('[data-conversation-status]');
                pill.textContent = archived ? 'Archived' : 'Active';
                pill.className = 'ka-status-pill ' + (archived ? 'is-archived' : 'is-active');
                action.dataset.conversationAction = archived ? 'restore' : 'archive';
                var textNodes = Array.prototype.filter.call(action.childNodes, function (node) { return node.nodeType === Node.TEXT_NODE; });
                if (textNodes.length) textNodes[textNodes.length - 1].nodeValue = ' ' + (archived ? 'Restore' : 'Archive') + ' ';
                var actionIcon = action.querySelector('[data-lucide]');
                if (actionIcon) {
                    actionIcon.setAttribute('data-lucide', archived ? 'undo-2' : 'archive');
                    if (window.lucide) window.lucide.createIcons({root: action});
                }
                status.textContent = json.message;
            } catch (error) { status.textContent = error.message; } finally { action.disabled = false; }
            return;
        }
        if (dialog && (event.target === dialog || event.target.closest('[data-cancel-delete]'))) { closeDialog(); return; }
        if (event.target.closest('[data-confirm-delete]')) {
            var confirm = event.target.closest('[data-confirm-delete]');
            confirm.disabled = true;
            try { await post(view.dataset.deleteUrl); window.location.assign(view.dataset.backUrl); }
            catch (error) { status.textContent = error.message; confirm.disabled = false; closeDialog(); }
        }
    });
    document.addEventListener('keydown', function (event) { if (event.key === 'Escape' && dialog && !dialog.hidden) closeDialog(); });
}());
