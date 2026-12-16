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
        document.getElementById('upgrade-cancel').hidden = false;

        if (success) {
            title.textContent = 'Upgrade Completed';
            subtitle.textContent = 'The database migration has been completed successfully.';
            document.getElementById('upgrade-completed-at').textContent = new Intl.DateTimeFormat(undefined, {
                dateStyle: 'medium',
                timeStyle: 'short'
            }).format(new Date());
            setStep(4);
        } else {
            title.textContent = 'Upgrade Failed';
            subtitle.textContent = 'A database migration could not be completed.';
            banner.classList.remove('is-success');
            banner.classList.add('is-error');
            banner.querySelector(':scope > svg, :scope > i').outerHTML = '<i data-lucide="circle-x" aria-hidden="true"></i>';
            banner.querySelector('strong').textContent = 'Upgrade Failed';
            banner.querySelector('span').textContent = 'Review the migration output below before taking further action.';
            document.getElementById('upgrade-sql').hidden = false;
            document.getElementById('upgrade-sql-actions').hidden = false;
            setStep(4);
        }
        if (window.lucide) window.lucide.createIcons();
    }

    $('#upgrade-next').on('click', function () {
        if (!this.disabled && root.dataset.ready === '1') setStep(2);
    });
    $('#upgrade-review-back').on('click', function () {
        setStep(1);
    });
    $('#upgrade-review-next').on('click', function () {
        setStep(3);
    });
    $('#upgrade-back').on('click', function () {
        if (!running) setStep(2);
    });
    $('#language').on('change', function () {
        $.post(window.frontend.config.url.base + '/appCore/ajax.adm_server.php?r=adm/system/set', {sel_lang: this.value}).always(function () {
            location.reload();
        });
    });
    // Lock file generation is a single request (the backend only creates tangerine365.lock),
    // so it gets an indeterminate progress bar and a result banner, not staged progress.
    var generatingLock = false;
    var appLink = {href: window.frontend.config.url.base, text: 'Go to the application'};

    // Renders a result banner (upgrade-readiness markup) with an optional trailing link {href, text}.
    function showResult(id, state, title, text, link) {
        var result = document.getElementById(id);
        var icons = {success: 'circle-check', info: 'info', error: 'circle-x'};
        result.classList.remove('is-success', 'is-info', 'is-error');
        result.classList.add('is-' + state);
        result.querySelector('.upgrade-lock-icon').innerHTML = '<i data-lucide="' + icons[state] + '"></i>';
        result.querySelector(':scope > div > strong').textContent = title;
        var span = result.querySelector(':scope > div > span');
        span.textContent = text;
        if (link) {
            var a = document.createElement('a');
            a.href = link.href;
            a.textContent = link.text;
            span.appendChild(document.createTextNode(' '));
            span.appendChild(a);
        }
        result.hidden = false;
    }

    $('#generate-upgrade-lock').on('click', function () {
        if (generatingLock) return;
        generatingLock = true;

        var button = this;
        var label = button.innerHTML;
        button.disabled = true;
        button.setAttribute('aria-busy', 'true');
        button.innerHTML = '<i data-lucide="loader-circle" class="upgrade-spin" aria-hidden="true"></i> Generating…';
        document.getElementById('upgrade-lock-result').hidden = true;
        document.getElementById('upgrade-lock-running').hidden = false;
        if (window.lucide) window.lucide.createIcons();

        $.ajax({
            type: 'POST',
            dataType: 'json',
            url: window.frontend.config.url.base + '/appCore/ajax.adm_server.php?r=adm/system/generateLock'
        }).done(function (response) {
            var message = $('<div>').html(String((response.messages || [])[0] || '')).text();
            if (response.success) {
                showResult('upgrade-lock-result', 'success', 'Lock file generated successfully', message, appLink);
            } else if (response.type === 'exists') {
                showResult('upgrade-lock-result', 'info', 'Lock file already exists', message + ' No new file was generated.', appLink);
            } else {
                showResult('upgrade-lock-result', 'error', 'Lock file generation failed', message || 'Unable to generate the lock file.');
            }
        }).fail(function (xhr) {
            var reason = xhr.status ? xhr.status + ' ' + xhr.statusText : 'The server could not be reached.';
            showResult('upgrade-lock-result', 'error', 'Lock file generation failed', 'Unable to generate the lock file (' + reason + '). Please try again.');
        }).always(function () {
            generatingLock = false;
            document.getElementById('upgrade-lock-running').hidden = true;
            button.innerHTML = label;
            button.disabled = false;
            button.removeAttribute('aria-busy');
            if (window.lucide) window.lucide.createIcons();
        });
    });
    // Upgrade SQL export: reuses the original testMigrations endpoint (Doctrine dry run with --write-sql),
    // which writes the pending migrations' SQL to files/logs/migration<timestamp>.sql without running it.
    var generatingSql = false;
    var sqlLabel = 'Generate Upgrade SQL';

    $('#upgrade-generate-sql').on('click', function () {
        if (generatingSql) return;
        generatingSql = true;

        var button = this;
        var download = document.getElementById('upgrade-download-sql');
        var failed = true;
        button.disabled = true;
        button.setAttribute('aria-busy', 'true');
        button.innerHTML = '<i data-lucide="loader-circle" class="upgrade-spin" aria-hidden="true"></i> Generating SQL…';
        download.hidden = true;
        document.getElementById('upgrade-sql-result').hidden = true;
        document.getElementById('upgrade-sql-running').hidden = false;
        if (window.lucide) window.lucide.createIcons();

        $.ajax({
            type: 'POST',
            dataType: 'json',
            data: {debug: 1, upgrade: 0},
            url: window.frontend.config.url.base + '/appCore/ajax.adm_server.php?r=adm/system/testMigrations'
        }).done(function (response) {
            var message = String((response.messages || [])[0] || '');
            var file = (message.match(/migration\d+\.sql/) || [])[0];
            if (response.success && file) {
                failed = false;
                download.href = window.frontend.config.url.base + '/index.php?r=adm/system/downloadMigrationSql&file=' + encodeURIComponent(file);
                download.hidden = false;
                showResult('upgrade-sql-result', 'success', 'Upgrade SQL generated successfully',
                    'The SQL of the pending migrations has been written to files/logs/' + file + '. It has not been executed.');
            } else {
                showResult('upgrade-sql-result', 'error', 'Unable to generate upgrade SQL', $('<div>').html(message).text() || 'No SQL file was generated.');
            }
        }).fail(function (xhr) {
            var reason = (xhr.responseJSON && xhr.responseJSON.messages && xhr.responseJSON.messages[0])
                || (xhr.status ? xhr.status + ' ' + xhr.statusText : 'The server could not be reached.');
            showResult('upgrade-sql-result', 'error', 'Unable to generate upgrade SQL', reason);
        }).always(function () {
            generatingSql = false;
            document.getElementById('upgrade-sql-running').hidden = true;
            button.innerHTML = '<i data-lucide="' + (failed ? 'rotate-ccw' : 'file-code') + '" aria-hidden="true"></i> ' + (failed ? 'Try Again' : sqlLabel);
            button.disabled = false;
            button.removeAttribute('aria-busy');
            if (window.lucide) window.lucide.createIcons();
        });
    });
    $('#upgrade-start').on('click', function () {
        if (running) return;
        running = true;
        output = [];
        this.disabled = true;
        document.getElementById('upgrade-back').disabled = true;
        // a running migration cannot be cancelled safely, so remove the exit link until it ends
        document.getElementById('upgrade-cancel').hidden = true;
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
