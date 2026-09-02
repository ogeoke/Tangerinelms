(function () {
    'use strict';
    var app = document.querySelector('.ka-unanswered-admin');
    if (!app) return;
    var status = app.querySelector('.ka-admin-status');
    app.addEventListener('click', async function (event) {
        var button = event.target.closest('[data-status]');
        if (!button) return;
        var row = button.closest('tr'); var data = new FormData();
        data.append('authentic_request', app.dataset.authenticRequest); data.append('id', row.dataset.id); data.append('status', button.dataset.status);
        try { var response = await fetch(app.dataset.url, {method: 'POST', body: data, credentials: 'same-origin'}); var json = await response.json(); if (!json.success) throw new Error(json.message); row.querySelector('.ka-gap-status').textContent = button.dataset.status.charAt(0).toUpperCase() + button.dataset.status.slice(1); status.textContent = json.message; }
        catch (error) { status.textContent = error.message || 'Unable to update the knowledge gap.'; }
    });
}());
