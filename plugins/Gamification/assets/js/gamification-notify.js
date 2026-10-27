/**
 * LMS Gamification - celebration notifications for the signed-in learner.
 * Loaded after gamification-core.js on the Gamification learner pages and,
 * through NotificationFeed (the plugin's lms.layout.selecting listener), on
 * every other LMS learner page. It only acts when the page has a toast
 * container carrying the notifications endpoint and CSRF token.
 */
(function () {
    'use strict';

    // ------------------------------------------------------ Notifications
    // The learner's queued celebrations (XP, level up, badge, achievement)
    // are claimed from the server (POST op with the CSRF token; plan §14) on
    // page load, every POLL_MS while the page is visible, when it becomes
    // visible again, and after an action that may reward (checkNotifications).
    // The server marks each row delivered as it returns it, so a toast never
    // shows twice. The container only carries the endpoint while
    // celebrations are delivered (Gamification, the Notifications module and
    // "Show achievement popups" on); a refusal (4xx) stops polling.
    var POLL_MS = 30000;
    function initNotifications() {
        var stack = document.getElementById('gmf-toast-stack');
        var endpoint = stack && stack.getAttribute('data-gmf-notify-endpoint');
        if (!endpoint) return;
        var token = stack.getAttribute('data-gmf-csrf') || '';
        var busy = false;
        var stopped = false;
        var timer = null;
        function check() {
            if (busy || stopped || document.hidden) return;
            busy = true;
            var body = new FormData();
            body.append('authentic_request', token);
            window.fetch(endpoint, {
                method: 'POST', body: body, credentials: 'same-origin',
                headers: { 'X-Signature': token, 'Accept': 'application/json' }
            }).then(function (response) {
                if (response.status >= 400 && response.status < 500) stopped = true;
                return response.json().catch(function () { return null; });
            }, function () { return null; }).then(function (result) {
                busy = false;
                if (!result || !result.ok || !Array.isArray(result.toasts)) return;
                result.toasts.forEach(function (t) {
                    window.Gamification.toast({ type: t.type, title: t.title, message: t.message, icon: t.icon || undefined });
                });
            });
        }
        function schedule() {
            window.clearInterval(timer);
            timer = window.setInterval(check, POLL_MS);
        }
        document.addEventListener('visibilitychange', function () {
            if (!document.hidden) { check(); schedule(); }
        });
        window.Gamification.checkNotifications = function () { window.setTimeout(check, 400); };
        check();
        schedule();
    }

    document.addEventListener('DOMContentLoaded', initNotifications);
})();
