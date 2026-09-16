<div class="plugin-page">
    <header class="plugin-page__header">
        <h1>Plugin List</h1>
        <p>Manage, install and configure plugins to extend the functionality of your platform.</p>
    </header>

    <?php echo Form::openForm('plugin_upload', 'index.php?r=adm/pluginmanager/upload', false, false, 'multipart/form-data'); ?>
    <section class="plugin-upload" aria-labelledby="plugin-upload-title">
        <span class="plugin-upload__icon"><i data-lucide="upload"></i></span>
        <div class="plugin-upload__copy"><strong
                    id="plugin-upload-title"><?php echo Lang::t('_UPLOAD_PLUGIN', 'configuration'); ?></strong><span>Select a plugin package file (.zip) to install.</span>
        </div>
        <input id="plugin_file_upload" name="plugin_file_upload" type="file" accept=".zip,application/zip" required>
        <button type="submit" name="submit_upload" class="forma-button">Upload Plugin</button>
    </section>
    <?php echo Form::closeForm(); ?>

    <?php if ($feedback) {
        $feedbackIsSuccess = $res === 'ok';
        ?>
        <div class="plugin-feedback alert <?php echo $feedbackIsSuccess ? 'alert-success plugin-feedback--success' : 'alert-danger plugin-feedback--error'; ?>"
             role="alert" aria-live="polite">
            <i data-lucide="<?php echo $feedbackIsSuccess ? 'circle-check' : 'triangle-alert'; ?>"></i>
            <div>
                <strong><?php echo $feedbackIsSuccess ? 'Success' : 'Operation failed'; ?></strong>
                <span><?php echo nl2br(htmlspecialchars($feedback, ENT_QUOTES, 'UTF-8')); ?></span>
            </div>
        </div>
    <?php } ?>

    <section class="plugin-toolbar" aria-label="Plugin filters">
        <label class="plugin-search"><i data-lucide="search"></i><span class="sr-only">Search plugins</span><input
                    type="search" id="plugin-search"
                    placeholder="Search plugins by name, description or author…"></label>
        <select id="plugin-status" aria-label="Filter by status">
            <option value="all">All statuses</option>
            <option value="active">Active</option>
            <option value="inactive">Inactive</option>
            <option value="available">Not installed</option>
            <option value="attention">Needs attention</option>
        </select>
        <select id="plugin-category" aria-label="Filter by category">
            <option value="all">All categories</option>
        </select>
        <select id="plugin-sort" aria-label="Sort plugins">
            <option value="name-asc">Sort by: Name (A–Z)</option>
            <option value="name-desc">Sort by: Name (Z–A)</option>
            <option value="status">Sort by: Status</option>
        </select>
        <div class="plugin-view-toggle" aria-label="View style">
            <button type="button" class="is-active" data-view="grid" aria-label="Grid view"><i
                        data-lucide="layout-grid"></i></button>
            <button type="button" data-view="list" aria-label="List view"><i data-lucide="list"></i></button>
        </div>
    </section>

    <div id="plugin-card-grid" class="plugin-grid" aria-live="polite">
        <div class="plugin-empty"><span class="spinner-border text-primary"
                                        role="status"></span><span>Loading plugins…</span></div>
    </div>

    <aside class="dependency-legend" aria-label="Plugin dependency status">
        <strong>Plugin Dependency Status</strong>
        <span><i data-lucide="circle-check" class="is-ok"></i> Dependency satisfied — plugin can be used.</span>
        <span><i data-lucide="triangle-alert" class="is-warning"></i> Dependency missing — install required plugin(s) first.</span>
        <span><i data-lucide="info"
                 class="is-info"></i> Optional dependency — additional functionality available.</span>
    </aside>
</div>

<script>
    (function () {
        'use strict';
        var allPlugins = [], grid = document.getElementById('plugin-card-grid'),
            search = document.getElementById('plugin-search'), statusFilter = document.getElementById('plugin-status'),
            categoryFilter = document.getElementById('plugin-category'),
            sortFilter = document.getElementById('plugin-sort');

        function text(value) {
            return value == null ? '' : String(value);
        }

        function el(tag, className, content) {
            var node = document.createElement(tag);
            if (className) node.className = className;
            if (content != null) node.textContent = text(content);
            return node;
        }

        function icon(name, className) {
            var node = el('i', className || '');
            node.setAttribute('data-lucide', name);
            return node;
        }

        function action(label, href, className, confirmation) {
            var node = el('a', 'btn btn-sm ' + className, label);
            node.href = href;
            if (confirmation) node.addEventListener('click', function (event) {
                if (!window.confirm(confirmation)) event.preventDefault();
            });
            return node;
        }

        function blockedAction(label, message) {
            var node = el('span', 'plugin-action-disabled', label);
            node.setAttribute('role', 'button');
            node.setAttribute('aria-disabled', 'true');
            node.setAttribute('tabindex', '0');
            node.setAttribute('title', message);
            node.setAttribute('aria-label', label + ' unavailable. ' + message);
            return node;
        }

        function route(actionName, plugin) {
            return 'index.php?r=adm/pluginmanager/' + actionName + '&plugin=' + encodeURIComponent(plugin.name);
        }

        function statusOf(plugin) {
            if (!plugin.plugin_id) return plugin.dependencies_unsatisfied && plugin.dependencies_unsatisfied.length ? 'attention' : 'available';
            if (plugin.version_error || (plugin.dependencies_unsatisfied && plugin.dependencies_unsatisfied.length)) return 'attention';
            return String(plugin.active) === '1' ? 'active' : 'inactive';
        }

        function addDependencies(card, plugin) {
            var dependencies = Array.isArray(plugin.dependency_statuses) ? plugin.dependency_statuses : [];
            if (!dependencies.length) return;
            var section = el('section', 'plugin-dependencies'), heading = el('strong', 'plugin-dependencies__heading');
            heading.appendChild(icon('link-2'));
            heading.appendChild(document.createTextNode(' Dependencies'));
            section.appendChild(heading);
            dependencies.forEach(function (dependency) {
                var row = el('div', 'plugin-dependency plugin-dependency--' + dependency.status);
                row.appendChild(icon(dependency.satisfied ? 'circle-check' : (dependency.required ? 'triangle-alert' : 'info')));
                row.appendChild(el('span', 'plugin-dependency__name', dependency.title || dependency.name));
                row.appendChild(el('span', 'plugin-dependency__version', dependency.version ? '≥ ' + dependency.version : 'Any version'));
                var labels = {
                    satisfied: 'Installed',
                    missing: 'Not installed',
                    inactive: 'Inactive',
                    incompatible: 'Update required'
                }, badge = el('span', 'plugin-dependency__badge', labels[dependency.status] || dependency.status);
                if (!dependency.required) badge.textContent += ' · Optional';
                row.appendChild(badge);
                section.appendChild(row);
            });
            card.appendChild(section);
        }

        function renderCard(plugin) {
            var card = el('article', 'plugin-card'), top = el('div', 'plugin-card__top'),
                iconBox = el('span', 'plugin-card__icon');
            card.dataset.status = statusOf(plugin);
            iconBox.appendChild(icon(text(plugin.icon) || 'puzzle'));
            top.appendChild(iconBox);
            var identity = el('div', 'plugin-card__identity'), meta = el('div', 'plugin-card__meta');
            identity.appendChild(el('h2', '', plugin.title || plugin.name));
            meta.appendChild(el('span', '', plugin.author || 'Unknown vendor'));
            if (plugin.category) meta.appendChild(el('span', '', plugin.category));
            identity.appendChild(meta);
            top.appendChild(identity);
            top.appendChild(el('span', 'plugin-version', 'v' + text(plugin.version)));
            card.appendChild(top);
            card.appendChild(el('p', 'plugin-card__description', plugin.description || 'No description provided.'));
            addDependencies(card, plugin);
            var footer = el('div', 'plugin-card__footer'), actions = el('div', 'plugin-card__actions');
            var dependants = plugin.dependence_of ? Object.keys(plugin.dependence_of) : [];
            var dependencyBlockMessage = dependants.length
                ? 'First deactivate or uninstall the following dependent plugin' + (dependants.length > 1 ? 's' : '') + ': ' + dependants.join(', ') + '.'
                : '';
            if (plugin.plugin_id) actions.appendChild(action('Settings', route('showSettings', plugin), 'plugin-button--settings'));
            if (plugin.plugin_id && String(plugin.core) === '0' && !plugin.version_error) {
                if (dependants.length) actions.appendChild(blockedAction('Uninstall', dependencyBlockMessage));
                else actions.appendChild(action('Uninstall', route('uninstall', plugin), 'btn-danger', <?php echo json_encode(Lang::t('_PLUGIN_UNINSTALL_CONFIRMATION', 'configuration')); ?>));
                if (plugin.update) actions.appendChild(action('Update', route('update', plugin) + (plugin.online ? '&online=true' : ''), 'btn-success'));
                if (String(plugin.active) === '1') {
                    if (dependants.length) actions.appendChild(blockedAction('Deactivate', dependencyBlockMessage)); else actions.appendChild(action('Deactivate', route('deactivate', plugin), 'btn-warning'));
                } else if (plugin.dependencies_unsatisfied && plugin.dependencies_unsatisfied.length) actions.appendChild(blockedAction('Activate', 'Activate all required dependencies first.')); else actions.appendChild(action('Activate', route('activate', plugin), 'btn-success'));
            } else if (!plugin.plugin_id) {
                if (plugin.dependencies_unsatisfied && plugin.dependencies_unsatisfied.length) actions.appendChild(blockedAction('Install', 'Install and activate all required dependencies first.')); else actions.appendChild(action('Install', route('install', plugin), 'btn-success'));
                actions.appendChild(action('Delete', route('purge', plugin), 'btn-danger', <?php echo json_encode(Lang::t('_PLUGIN_PURGE_CONFIRMATION', 'configuration')); ?>));
            }
            if (plugin.version_error) actions.appendChild(el('span', 'plugin-error-badge', 'Version error'));
            footer.appendChild(actions);
            if (dependants.length) {
                var notice = el('div', 'plugin-dependant-notice');
                notice.appendChild(icon('info'));
                notice.appendChild(el('span', '', dependencyBlockMessage));
                footer.appendChild(notice);
            }
            if (plugin.plugin_id) {
                var priority = el('form', 'plugin-priority');
                priority.method = 'get';
                priority.action = 'index.php';
                [['r', 'adm/pluginmanager/set_priority'], ['plugin', plugin.name]].forEach(function (item) {
                    var hidden = document.createElement('input');
                    hidden.type = 'hidden';
                    hidden.name = item[0];
                    hidden.value = item[1];
                    priority.appendChild(hidden);
                });
                priority.appendChild(el('label', '', 'Priority:'));
                var input = document.createElement('input');
                input.type = 'number';
                input.name = 'priority';
                input.value = plugin.priority || 0;
                input.className = 'form-control form-control-sm';
                priority.appendChild(input);
                var submit = el('button', 'btn btn-sm plugin-button--settings', 'Set');
                submit.type = 'submit';
                priority.appendChild(submit);
                footer.appendChild(priority);
            }
            card.appendChild(footer);
            return card;
        }

        function refresh() {
            var query = search.value.trim().toLowerCase(), status = statusFilter.value, category = categoryFilter.value;
            var plugins = allPlugins.filter(function (plugin) {
                var haystack = [plugin.title, plugin.name, plugin.author, plugin.category, plugin.description].map(text).join(' ').toLowerCase();
                return (!query || haystack.indexOf(query) !== -1) && (status === 'all' || statusOf(plugin) === status) && (category === 'all' || text(plugin.category) === category);
            });
            plugins.sort(function (a, b) {
                if (sortFilter.value === 'status') return statusOf(a).localeCompare(statusOf(b));
                var result = text(a.title || a.name).localeCompare(text(b.title || b.name));
                return sortFilter.value === 'name-desc' ? -result : result;
            });
            grid.replaceChildren();
            if (!plugins.length) grid.appendChild(el('div', 'plugin-empty', 'No plugins match your filters.')); else plugins.forEach(function (plugin) {
                grid.appendChild(renderCard(plugin));
            });
            if (window.lucide) window.lucide.createIcons({root: document.querySelector('.plugin-page')});
        }

        function setCategories() {
            Array.from(new Set(allPlugins.map(function (p) {
                return text(p.category);
            }).filter(Boolean))).sort().forEach(function (category) {
                var option = el('option', '', category);
                option.value = category;
                categoryFilter.appendChild(option);
            });
        }

        [search, statusFilter, categoryFilter, sortFilter].forEach(function (control) {
            control.addEventListener(control === search ? 'input' : 'change', refresh);
        });
        document.querySelectorAll('.plugin-view-toggle button').forEach(function (button) {
            button.addEventListener('click', function () {
                document.querySelectorAll('.plugin-view-toggle button').forEach(function (item) {
                    item.classList.remove('is-active');
                });
                button.classList.add('is-active');
                grid.classList.toggle('plugin-grid--list', button.dataset.view === 'list');
            });
        });
        fetch(<?php echo json_encode(FormaLms\lib\Get::rel_path() . '/ajax.adm_server.php?r=pluginmanager/getTableData'); ?>, {credentials: 'same-origin'}).then(function (response) {
            if (!response.ok) throw new Error('Request failed');
            return response.json();
        }).then(function (payload) {
            allPlugins = Array.isArray(payload.data) ? payload.data : [];
            setCategories();
            refresh();
        }).catch(function () {
            grid.replaceChildren(el('div', 'plugin-empty plugin-empty--error', 'Unable to load plugins. Please refresh and try again.'));
        });
    }());
</script>

<style>
    .plugin-page {
        --plugin-navy: #102a50;
        --plugin-muted: #62748c;
        --plugin-border: #dce5f0;
        color: var(--plugin-navy);
        padding: 8px 0 28px
    }

    .plugin-page__header {
        margin: 0 0 22px
    }

    .plugin-page__header h1 {
        font-size: 30px;
        font-weight: 700;
        margin: 0 0 5px
    }

    .plugin-page__header p {
        color: var(--plugin-muted);
        margin: 0
    }

    .plugin-upload {
        display: grid;
        grid-template-columns:auto minmax(220px, 1fr) minmax(260px, 1.4fr) auto;
        gap: 16px;
        align-items: center;
        padding: 20px;
        background: #fff;
        border: 1px solid var(--plugin-border);
        border-radius: 10px;
        box-shadow: 0 5px 18px rgba(30, 65, 105, .06)
    }

    .plugin-upload__icon {
        display: grid;
        place-items: center;
        width: 44px;
        height: 44px;
        border-radius: 8px;
        background: #edf4ff;
        color: #1d63ad
    }

    .plugin-upload__copy {
        display: flex;
        flex-direction: column;
        gap: 3px
    }

    .plugin-upload__copy span {
        color: var(--plugin-muted);
        font-size: 13px
    }

    .plugin-upload input {
        width: 100%;
        padding: 9px;
        border: 1px solid var(--plugin-border);
        border-radius: 6px
    }

    .plugin-feedback {
        display: flex;
        align-items: flex-start;
        gap: 10px;
        margin-top: 14px;
        padding: 12px 15px;
        border: 1px solid transparent;
        border-radius: 7px;
        font-size: 13px
    }

    .plugin-feedback svg {
        flex: 0 0 20px;
        width: 20px;
        height: 20px
    }

    .plugin-feedback div {
        display: flex;
        flex-direction: column;
        gap: 2px
    }

    .plugin-feedback strong {
        font-size: 14px
    }

    .plugin-feedback.plugin-feedback--success {
        background: #e9f8ef;
        border-color: #a7dfba;
        color: #176b37
    }

    .plugin-feedback.plugin-feedback--error {
        background: #fdecec;
        border-color: #efb1b1;
        color: #9f2424
    }

    .plugin-toolbar {
        display: grid;
        grid-template-columns:minmax(260px, 1.8fr) repeat(3, minmax(145px, .7fr)) auto;
        gap: 12px;
        margin: 22px 0 16px
    }

    .plugin-toolbar select, .plugin-search {
        height: 42px;
        background: #fff;
        border: 1px solid var(--plugin-border);
        border-radius: 7px
    }

    .plugin-toolbar select {
        padding: 0 34px 0 12px;
        color: #334962
    }

    .plugin-search {
        display: flex;
        align-items: center;
        gap: 9px;
        padding: 0 13px;
        color: #70839b
    }

    .plugin-search input {
        border: 0;
        outline: 0;
        width: 100%;
        color: #243b59
    }

    .plugin-search svg {
        width: 17px
    }

    .plugin-view-toggle {
        display: flex;
        background: #fff;
        border: 1px solid var(--plugin-border);
        border-radius: 7px;
        overflow: hidden
    }

    .plugin-view-toggle button {
        width: 42px;
        border: 0;
        background: #fff;
        color: #6b7e95
    }

    .plugin-view-toggle button.is-active {
        background: #e9f2ff;
        color: #1769ce
    }

    .plugin-grid {
        display: grid;
        grid-template-columns:repeat(3, minmax(0, 1fr));
        gap: 18px
    }

    .plugin-grid--list {
        grid-template-columns:1fr
    }

    .plugin-grid--list .plugin-card__description {
        min-height: 0
    }

    .plugin-card {
        display: flex;
        flex-direction: column;
        min-width: 0;
        min-height: 272px;
        padding: 20px;
        background: #fff;
        border: 1px solid var(--plugin-border);
        border-radius: 9px;
        box-shadow: 0 5px 18px rgba(30, 65, 105, .055);
        transition: .18s
    }

    .plugin-card:hover {
        border-color: #b9cbe0;
        box-shadow: 0 9px 25px rgba(30, 65, 105, .11)
    }

    .plugin-card__top {
        display: flex;
        align-items: flex-start;
        gap: 13px
    }

    .plugin-card__icon {
        display: grid;
        place-items: center;
        flex: 0 0 44px;
        height: 44px;
        border-radius: 8px;
        color: #fff;
        background: var(--color-primary)
    }

    .plugin-card__icon svg {
        width: 23px;
        height: 23px
    }

    .plugin-card__identity {
        min-width: 0;
        flex: 1
    }

    .plugin-card h2 {
        font-size: 16px;
        font-weight: 700;
        line-height: 1.3;
        margin: 1px 0 5px
    }

    .plugin-card__meta {
        display: flex;
        gap: 12px;
        flex-wrap: wrap;
        color: #71839a;
        font-size: 12px
    }

    .plugin-version {
        flex: 0 0 auto;
        padding: 3px 7px;
        border-radius: 4px;
        background: #397132;
        color: #fff;
        font-size: 11px;
        font-weight: 700
    }

    .plugin-card__description {
        min-height: 48px;
        margin: 14px 0;
        color: #435a75;
        font-size: 13px;
        line-height: 1.45
    }

    .plugin-dependencies {
        padding-top: 11px;
        margin-bottom: 13px;
        border-top: 1px solid #e7edf4
    }

    .plugin-dependencies__heading {
        display: block;
        margin-bottom: 8px;
        font-size: 13px
    }

    .plugin-dependencies__heading svg {
        width: 15px;
        vertical-align: -3px
    }

    .plugin-dependency {
        display: grid;
        grid-template-columns:auto minmax(90px, 1fr) auto auto;
        gap: 7px;
        align-items: center;
        padding: 6px;
        border-radius: 5px;
        background: #f7f9fc;
        font-size: 11px
    }

    .plugin-dependency svg {
        width: 15px
    }

    .plugin-dependency--satisfied svg {
        color: #16a05d
    }

    .plugin-dependency--missing svg, .plugin-dependency--inactive svg {
        color: #e49b16
    }

    .plugin-dependency--incompatible svg {
        color: #d63b3b
    }

    .plugin-dependency__version {
        color: #71839a
    }

    .plugin-dependency__badge {
        padding: 2px 5px;
        border-radius: 4px;
        background: #e4f6eb;
        color: #18864d;
        font-weight: 600
    }

    .plugin-dependency--missing .plugin-dependency__badge, .plugin-dependency--inactive .plugin-dependency__badge {
        background: #fff1d6;
        color: #9a6610
    }

    .plugin-dependency--incompatible .plugin-dependency__badge {
        background: #fde5e5;
        color: #b72f2f
    }

    .plugin-card__footer {
        margin-top: auto
    }

    .plugin-card__actions {
        display: flex;
        flex-wrap: wrap;
        gap: 7px
    }

    .plugin-card .btn {
        padding: 5px 10px;
        font-size: 12px
    }

    .plugin-button--settings {
        background: #496782;
        color: #fff
    }

    .plugin-button--settings:hover {
        color: #fff;
        background: #38556f
    }

    .plugin-action-disabled, .plugin-error-badge {
        display: inline-flex;
        align-items: center;
        padding: 5px 9px;
        border-radius: 4px;
        background: #e7ebef;
        color: #798694;
        font-size: 12px
    }

    .plugin-action-disabled {
        cursor: not-allowed;
        user-select: none
    }

    .plugin-action-disabled:focus {
        outline: 2px solid var(--color-primary);
        outline-offset: 2px
    }

    .plugin-dependant-notice {
        display: flex;
        align-items: flex-start;
        gap: 7px;
        margin-top: 10px;
        padding: 8px 10px;
        border-radius: 5px;
        background: #fff7e6;
        color: #805b16;
        font-size: 11px;
        line-height: 1.4
    }

    .plugin-dependant-notice svg {
        flex: 0 0 14px;
        width: 14px;
        margin-top: 1px
    }

    .plugin-error-badge {
        background: #fde5e5;
        color: #b72f2f
    }

    .plugin-priority {
        display: flex;
        align-items: center;
        gap: 7px;
        margin-top: 10px;
        color: #60748c;
        font-size: 12px
    }

    .plugin-priority input {
        width: 65px
    }

    .plugin-empty {
        grid-column: 1/-1;
        display: flex;
        justify-content: center;
        align-items: center;
        gap: 10px;
        min-height: 180px;
        color: var(--plugin-muted)
    }

    .plugin-empty--error {
        color: #b72f2f
    }

    .dependency-legend {
        display: flex;
        flex-direction: column;
        gap: 7px;
        width: min(100%, 430px);
        margin: 18px 0 0 auto;
        padding: 14px 17px;
        background: #fff;
        border: 1px solid var(--plugin-border);
        border-radius: 8px;
        color: #5e7188;
        font-size: 11px
    }

    .dependency-legend strong {
        color: var(--plugin-navy);
        font-size: 12px
    }

    .dependency-legend span {
        display: flex;
        align-items: center;
        gap: 7px
    }

    .dependency-legend svg {
        width: 14px
    }

    .dependency-legend .is-ok {
        color: #16a05d
    }

    .dependency-legend .is-warning {
        color: #e49b16
    }

    .dependency-legend .is-info {
        color: #7990aa
    }

    @media (max-width: 1100px) {
        .plugin-grid {
            grid-template-columns:repeat(2, minmax(0, 1fr))
        }

        .plugin-toolbar {
            grid-template-columns:1fr 1fr 1fr
        }

        .plugin-search {
            grid-column: span 2
        }

        .plugin-upload {
            grid-template-columns:auto 1fr auto
        }

        .plugin-upload input {
            grid-column: 2/4
        }
    }

    @media (max-width: 700px) {
        .plugin-page__header h1 {
            font-size: 25px
        }

        .plugin-upload {
            grid-template-columns:auto 1fr
        }

        .plugin-upload input, .plugin-upload button {
            grid-column: 1/-1
        }

        .plugin-toolbar {
            grid-template-columns:1fr 1fr
        }

        .plugin-search {
            grid-column: 1/-1
        }

        .plugin-toolbar select {
            min-width: 0
        }

        .plugin-grid {
            grid-template-columns:1fr
        }

        .plugin-card {
            min-height: 0
        }

        .plugin-dependency {
            grid-template-columns:auto 1fr
        }

        .plugin-dependency__version, .plugin-dependency__badge {
            grid-column: 2
        }

        .plugin-view-toggle {
            display: none
        }
    }
</style>
