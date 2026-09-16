(function ($) {
    'use strict';

    var root = document.getElementById('database-upgrade-wizard');
    if (!root) return;

    var running = false;
    var output = [];

    function setStep(step) {
        root.querySelectorAll('[data-upgrade-step]').forEach(function (panel) {
            var active = Number(panel.dataset.upgradeStep) === step;
            panel.hidden = !active;
            panel.classList.toggle('is-active', active);
        });
        root.querySelectorAll('[data-step-marker]').forEach(function (marker) {
            var number = Number(marker.dataset.stepMarker);
            marker.classList.toggle('is-active', number === step);
            marker.classList.toggle('is-complete', number < step);
            marker.setAttribute('aria-current', number === step ? 'step' : 'false');
            marker.querySelector('.upgrade-step-number').textContent = number < step ? '✓' : number;
        });
        window.scrollTo({top: root.offsetTop, behavior: 'smooth'});
    }

    function appendMessages(messages) {
        (messages || []).forEach(function (message) {
            var text = $('<div>').html(String(message)).text().trim();
            if (text) output.push(text);
        });
        var value = output.join('\n');
        $('#migration-log, #migration-log-final').text(value);
        var log = document.getElementById('migration-log');
        if (log) log.scrollTop = log.scrollHeight;
    }

    function runBackendStep(check) {
        return $.ajax({
            type: 'POST',
            dataType: 'json',
            data: {check: check, upgrade: true, debug: $('#debug').val()},
            url: window.frontend.config.url.base + '/appCore/ajax.adm_server.php?r=adm/system/finalize'
        });
    }

    function finish(success) {
        running = false;
        var title = document.getElementById('upgrade-result-title');
        var subtitle = document.getElementById('upgrade-result-subtitle');
        var banner = document.getElementById('upgrade-result-banner');
        var start = document.getElementById('upgrade-start');
        start.disabled = false;

        if (success) {
            title.textContent = 'Upgrade Completed';
            subtitle.textContent = 'The database migration has been completed successfully.';
            document.getElementById('upgrade-completed-at').textContent = new Intl.DateTimeFormat(undefined, {dateStyle: 'medium', timeStyle: 'short'}).format(new Date());
            setStep(3);
        } else {
            title.textContent = 'Upgrade Failed';
            subtitle.textContent = 'A database migration could not be completed.';
            banner.classList.remove('is-success');
            banner.classList.add('is-error');
            banner.querySelector('strong').textContent = 'Upgrade Failed';
            banner.querySelector('span').textContent = 'Review the migration output below before taking further action.';
            setStep(3);
        }
        if (window.lucide) window.lucide.createIcons();
    }

    $('#upgrade-next').on('click', function () {
        if (!this.disabled && root.dataset.ready === '1') setStep(2);
    });
    $('#upgrade-back').on('click', function () { if (!running) setStep(1); });
    $('#language').on('change', function () {
        $.post(window.frontend.config.url.base + '/appCore/ajax.adm_server.php?r=adm/system/set', {sel_lang: this.value}).always(function () { location.reload(); });
    });
    $('#generate-upgrade-lock').on('click', function () {
        var button = this;
        button.disabled = true;
        $.post(window.frontend.config.url.base + '/appCore/ajax.adm_server.php?r=adm/system/generateLock')
            .done(function (data) {
                try { if (JSON.parse(data).success) window.location.replace(window.frontend.config.url.base); } catch (e) {}
            }).always(function () { button.disabled = false; });
    });
    $('#upgrade-start').on('click', function () {
        if (running) return;
        running = true;
        output = [];
        this.disabled = true;
        document.getElementById('upgrade-back').disabled = true;
        document.getElementById('upgrade-running').hidden = false;
        document.getElementById('migration-log-wrap').hidden = false;
        appendMessages(['Starting database upgrade…']);

        runBackendStep(1).done(function (response) {
            appendMessages(response.messages);
            if (!response.success) return finish(false);
            return runBackendStep(2).done(function (migrationResponse) {
                appendMessages(migrationResponse.messages);
                finish(Boolean(migrationResponse.success) && migrationResponse.type === 'standard');
            }).fail(function (xhr) {
                appendMessages(['[ERROR] ' + (xhr.statusText || 'The migration request failed.')]);
                finish(false);
            });
        }).fail(function (xhr) {
            appendMessages(['[ERROR] ' + (xhr.statusText || 'The version check failed.')]);
            finish(false);
        });
    });
})(jQuery);
