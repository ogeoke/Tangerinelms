<?php
/** @var bool $canDelete */
/** @var string $signature */
/** @var bool $canCheckFiles false on a remote file store, where missing files cannot be detected */

echo getContentHeader(
    'Media Library',
    [['label' => 'Contents'], ['label' => 'Media Library']],
    'Every file people have uploaded through the editor’s File Browser.'
);
?>
<style>
    /* rules start at #medialibrary so they outrank the shared body.og-ui control styles */
    #medialibrary {
        --ml-primary: var(--color-primary, #c62828);
        --ml-primary-soft: color-mix(in srgb, var(--ml-primary) 8%, white);
        --ml-border: #e5e7eb;
        --ml-text: #1f2937;
        --ml-muted: #6b7280;
        color: var(--ml-text);
        font-size: 14px;
    }

    #medialibrary .ml-stats {
        display: grid;
        gap: 16px;
        grid-template-columns: repeat(auto-fit, minmax(180px, 1fr));
        margin-bottom: 20px;
    }

    #medialibrary .ml-stat {
        align-items: center;
        background: #fff;
        border: 1px solid var(--ml-border);
        border-radius: 12px;
        display: flex;
        gap: 14px;
        padding: 16px 18px;
        text-align: left;
        width: 100%;
    }

    #medialibrary button.ml-stat {
        cursor: pointer;
        transition: border-color .15s ease, box-shadow .15s ease;
    }

    #medialibrary button.ml-stat:hover,
    #medialibrary button.ml-stat.is-active {
        border-color: #fca5a5;
        box-shadow: 0 0 0 3px #fef2f2;
    }

    #medialibrary .ml-stat__icon {
        align-items: center;
        background: var(--ml-primary-soft);
        border-radius: 10px;
        color: var(--ml-primary);
        display: inline-flex;
        flex-shrink: 0;
        height: 42px;
        justify-content: center;
        width: 42px;
    }

    #medialibrary .ml-stat__icon svg {
        height: 20px;
        width: 20px;
    }

    #medialibrary .ml-stat--warn .ml-stat__icon {
        background: #fef3f2;
        color: #d92d20;
    }

    #medialibrary .ml-stat__value {
        display: block;
        font-size: 20px;
        font-weight: 700;
        line-height: 1.2;
    }

    #medialibrary .ml-stat__label {
        color: var(--ml-muted);
        display: block;
        font-size: 13px;
    }

    #medialibrary .ml-card {
        background: #fff;
        border: 1px solid var(--ml-border);
        border-radius: 12px;
        overflow: hidden;
    }

    #medialibrary .ml-toolbar {
        align-items: center;
        border-bottom: 1px solid var(--ml-border);
        display: flex;
        flex-wrap: wrap;
        gap: 10px;
        padding: 14px 16px;
    }

    #medialibrary .ml-search {
        flex: 1 1 260px;
        margin: 0;
        max-width: 380px;
        position: relative;
    }

    #medialibrary .ml-search svg {
        color: var(--ml-muted);
        height: 16px;
        left: auto;
        right: 12px;
        pointer-events: none;
        position: absolute;
        top: 50%;
        transform: translateY(-50%);
        width: 16px;
    }

    #medialibrary .ml-input,
    #medialibrary .ml-select {
        background-color: #fff;
        border: 1px solid #d1d5db;
        border-radius: 8px;
        box-shadow: none;
        color: var(--ml-text);
        font-size: 14px;
        height: 38px;
        min-height: 38px;
        padding: 0 12px;
    }

    #medialibrary .ml-input {
        padding-left: 36px;
        width: 100%;
    }

    #medialibrary .ml-select {
        padding-right: 32px;
        width: auto;
    }

    #medialibrary .ml-input:focus,
    #medialibrary .ml-select:focus {
        border-color: var(--ml-primary);
        box-shadow: 0 0 0 3px color-mix(in srgb, var(--ml-primary) 18%, transparent);
        outline: none;
    }

    #medialibrary .ml-bulk {
        align-items: center;
        background: var(--ml-primary-soft);
        border-bottom: 1px solid var(--ml-border);
        display: flex;
        gap: 12px;
        padding: 10px 16px;
    }

    #medialibrary .ml-bulk[hidden] {
        display: none;
    }

    #medialibrary .ml-bulk__count {
        font-weight: 600;
        margin-right: auto;
    }

    #medialibrary .ml-btn {
        align-items: center;
        background: #fff;
        border: 1px solid #d1d5db;
        border-radius: 8px;
        color: var(--ml-text);
        cursor: pointer;
        display: inline-flex;
        font-size: 13px;
        font-weight: 600;
        gap: 6px;
        height: 34px;
        padding: 0 12px;
        white-space: nowrap;
    }

    #medialibrary .ml-btn svg {
        height: 15px;
        width: 15px;
    }

    #medialibrary .ml-btn:hover {
        background: #f9fafb;
    }

    #medialibrary .ml-btn--danger {
        background: #d92d20;
        border-color: #d92d20;
        color: #fff;
    }

    #medialibrary .ml-btn--danger:hover {
        background: #b42318;
    }

    #medialibrary .ml-btn:disabled {
        cursor: default;
        opacity: .5;
    }

    #medialibrary .ml-alert {
        align-items: center;
        border-radius: 8px;
        display: flex;
        font-size: 13px;
        gap: 8px;
        margin: 12px 16px 0;
        padding: 10px 12px;
    }

    #medialibrary .ml-alert[hidden] {
        display: none;
    }

    #medialibrary .ml-alert--success {
        background: #ecfdf3;
        color: #067647;
    }

    #medialibrary .ml-alert--error {
        background: #fef3f2;
        color: #b42318;
    }

    /* ---- Table ---- */
    #medialibrary .ml-table {
        border-collapse: collapse;
        margin: 0;
        width: 100%;
    }

    #medialibrary .ml-table th {
        background: #f9fafb;
        border-bottom: 1px solid var(--ml-border);
        color: var(--ml-muted);
        font-size: 12px;
        font-weight: 600;
        padding: 10px 12px;
        text-align: left;
        text-transform: uppercase;
        letter-spacing: .03em;
        white-space: nowrap;
    }

    #medialibrary .ml-table td {
        border-bottom: 1px solid #f0f1f3;
        padding: 10px 12px;
        vertical-align: middle;
    }

    #medialibrary .ml-table tbody tr:hover td {
        background: #fafafa;
    }

    #medialibrary .ml-table tbody tr.is-selected td {
        background: var(--ml-primary-soft);
    }

    #medialibrary .ml-col-check {
        width: 44px;
    }

    #medialibrary .ml-col-check input {
        accent-color: var(--ml-primary);
        height: 16px;
        width: 16px;
    }

    #medialibrary .ml-thumb {
        align-items: center;
        background: #f3f4f6;
        border-radius: 8px;
        color: var(--ml-muted);
        display: inline-flex;
        flex-shrink: 0;
        height: 48px;
        justify-content: center;
        overflow: hidden;
        width: 64px;
    }

    #medialibrary .ml-thumb img {
        height: 100%;
        object-fit: cover;
        width: 100%;
    }

    #medialibrary .ml-thumb svg {
        height: 20px;
        width: 20px;
    }

    #medialibrary .ml-file {
        align-items: center;
        display: flex;
        gap: 12px;
        min-width: 0;
    }

    #medialibrary .ml-file__text {
        min-width: 0;
    }

    #medialibrary .ml-name {
        display: block;
        font-weight: 600;
        max-width: 360px;
        overflow: hidden;
        text-overflow: ellipsis;
        white-space: nowrap;
    }

    #medialibrary .ml-badge {
        align-items: center;
        border-radius: 999px;
        display: inline-flex;
        font-size: 11px;
        font-weight: 600;
        gap: 4px;
        margin-top: 3px;
        padding: 2px 8px;
    }

    #medialibrary .ml-badge svg {
        height: 12px;
        width: 12px;
    }

    #medialibrary .ml-badge--missing {
        background: #fef3f2;
        color: #b42318;
    }

    #medialibrary .ml-badge--link {
        background: #eff6ff;
        color: #175cd3;
    }

    #medialibrary .ml-owner {
        display: block;
        font-weight: 500;
    }

    #medialibrary .ml-muted {
        color: var(--ml-muted);
        font-size: 12px;
    }

    #medialibrary .ml-actions {
        display: flex;
        gap: 4px;
        justify-content: flex-end;
    }

    #medialibrary .ml-icon-btn {
        align-items: center;
        background: transparent;
        border: 0;
        border-radius: 6px;
        color: var(--ml-muted);
        cursor: pointer;
        display: inline-flex;
        height: 32px;
        justify-content: center;
        width: 32px;
    }

    #medialibrary .ml-icon-btn svg {
        height: 16px;
        width: 16px;
    }

    #medialibrary .ml-icon-btn:hover {
        background: #f3f4f6;
        color: var(--ml-primary);
    }

    #medialibrary .ml-icon-btn--danger:hover {
        background: #fef3f2;
        color: #d92d20;
    }

    #medialibrary .ml-icon-btn[aria-disabled="true"] {
        opacity: .35;
        pointer-events: none;
    }

    #medialibrary .ml-skeleton td {
        height: 69px;
    }

    #medialibrary .ml-skeleton span {
        animation: ml-pulse 1.2s ease-in-out infinite;
        background: #f3f4f6;
        border-radius: 6px;
        display: block;
        height: 14px;
        width: 60%;
    }

    @keyframes ml-pulse {
        50% { opacity: .5; }
    }

    #medialibrary .ml-empty {
        padding: 48px 16px;
        text-align: center;
    }

    #medialibrary .ml-empty[hidden] {
        display: none;
    }

    #medialibrary .ml-empty__icon {
        align-items: center;
        background: #f3f4f6;
        border-radius: 50%;
        color: var(--ml-muted);
        display: inline-flex;
        height: 52px;
        justify-content: center;
        margin-bottom: 12px;
        width: 52px;
    }

    #medialibrary .ml-empty__title {
        font-size: 15px;
        font-weight: 600;
        margin: 0 0 4px;
    }

    #medialibrary .ml-empty__text {
        color: var(--ml-muted);
        font-size: 13px;
        margin: 0;
    }

    #medialibrary .ml-footer {
        align-items: center;
        color: var(--ml-muted);
        display: flex;
        font-size: 13px;
        gap: 12px;
        justify-content: space-between;
        padding: 12px 16px;
    }

    #medialibrary .ml-pager {
        display: flex;
        gap: 6px;
    }

    #medialibrary .ml-toolbar__end {
        align-items: center;
        display: flex;
        gap: 10px;
        margin-left: auto;
    }

    #medialibrary .ml-views {
        border: 1px solid #d1d5db;
        border-radius: 8px;
        display: inline-flex;
        overflow: hidden;
    }

    #medialibrary .ml-views .ml-icon-btn {
        border-radius: 0;
        height: 36px;
        width: 38px;
    }

    #medialibrary .ml-views .ml-icon-btn[aria-pressed="true"] {
        background: var(--ml-primary-soft);
        color: var(--ml-primary);
    }

    #medialibrary .ml-btn--primary {
        background: var(--ml-primary);
        border-color: var(--ml-primary);
        color: #fff;
        height: 38px;
    }

    #medialibrary .ml-btn--primary:hover {
        background: color-mix(in srgb, var(--ml-primary) 85%, black);
    }

    #medialibrary [hidden] {
        display: none !important;
    }

    /* ---- Grid ---- */
    #medialibrary .ml-grid {
        display: grid;
        gap: 16px;
        grid-template-columns: repeat(auto-fill, minmax(180px, 1fr));
        padding: 16px;
    }

    #medialibrary .ml-tile {
        border: 1px solid var(--ml-border);
        border-radius: 10px;
        overflow: hidden;
        position: relative;
        transition: border-color .15s ease, box-shadow .15s ease;
    }

    #medialibrary .ml-tile:hover {
        box-shadow: 0 2px 8px rgba(0, 0, 0, .06);
    }

    #medialibrary .ml-tile.is-selected {
        border-color: var(--ml-primary);
        box-shadow: 0 0 0 2px color-mix(in srgb, var(--ml-primary) 25%, transparent);
    }

    #medialibrary .ml-tile .ml-thumb {
        aspect-ratio: 4 / 3;
        border-radius: 0;
        display: flex;
        height: auto;
        width: 100%;
    }

    #medialibrary .ml-tile .ml-thumb svg {
        height: 32px;
        width: 32px;
    }

    #medialibrary .ml-tile__check {
        left: 8px;
        position: absolute;
        top: 8px;
    }

    #medialibrary .ml-tile__check input {
        accent-color: var(--ml-primary);
        height: 18px;
        width: 18px;
    }

    #medialibrary .ml-tile__body {
        padding: 10px 12px 4px;
    }

    #medialibrary .ml-tile .ml-name {
        max-width: none;
    }

    #medialibrary .ml-tile .ml-muted {
        display: block;
        overflow: hidden;
        text-overflow: ellipsis;
        white-space: nowrap;
    }

    #medialibrary .ml-tile .ml-actions {
        padding: 0 6px 6px;
    }

    @media (max-width: 767.98px) {
        #medialibrary .ml-grid {
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 10px;
            padding: 12px;
        }

        #medialibrary .ml-search {
            flex-basis: 100%;
            max-width: none;
        }

        #medialibrary .ml-select {
            flex: 1 1 0;
            min-width: 0;
        }

        #medialibrary .ml-table thead {
            display: none;
        }

        #medialibrary .ml-table,
        #medialibrary .ml-table tbody,
        #medialibrary .ml-table tr,
        #medialibrary .ml-table td {
            display: block;
            width: 100%;
        }

        #medialibrary .ml-table tbody tr {
            border-bottom: 1px solid var(--ml-border);
            display: grid;
            gap: 4px 12px;
            grid-template-columns: 28px 1fr auto;
            padding: 12px 16px;
        }

        #medialibrary .ml-table td {
            border: 0;
            padding: 0;
        }

        #medialibrary .ml-table td.ml-col-check {
            grid-row: 1 / span 3;
            padding-top: 16px;
        }

        #medialibrary .ml-table td.ml-col-file {
            grid-column: 2 / 4;
        }

        #medialibrary .ml-table td.ml-col-owner,
        #medialibrary .ml-table td.ml-col-meta {
            grid-column: 2;
            padding-left: 76px;
        }

        #medialibrary .ml-table td.ml-col-type,
        #medialibrary .ml-table td.ml-col-size,
        #medialibrary .ml-table td.ml-col-date {
            display: none;
        }

        #medialibrary .ml-table td.ml-col-actions {
            align-self: center;
            grid-column: 3;
            grid-row: 2 / span 2;
        }

        #medialibrary .ml-name {
            max-width: none;
            white-space: normal;
            word-break: break-word;
        }

        #medialibrary .ml-footer {
            flex-direction: column;
        }
    }

    @media (min-width: 768px) {
        #medialibrary .ml-table td.ml-col-meta {
            display: none;
        }
    }
</style>

<div id="medialibrary">
    <div class="ml-stats">
        <div class="ml-stat">
            <span class="ml-stat__icon"><i data-lucide="images" aria-hidden="true"></i></span>
            <span><span class="ml-stat__value" id="ml-stat-files">–</span><span class="ml-stat__label">Files</span></span>
        </div>
        <div class="ml-stat">
            <span class="ml-stat__icon"><i data-lucide="hard-drive" aria-hidden="true"></i></span>
            <span><span class="ml-stat__value" id="ml-stat-bytes">–</span><span class="ml-stat__label">Storage used</span></span>
        </div>
        <div class="ml-stat">
            <span class="ml-stat__icon"><i data-lucide="users" aria-hidden="true"></i></span>
            <span><span class="ml-stat__value" id="ml-stat-uploaders">–</span><span class="ml-stat__label">People uploading</span></span>
        </div>
        <?php if ($canCheckFiles): ?>
            <button type="button" class="ml-stat ml-stat--warn" id="ml-stat-missing-btn" title="Show only entries whose file is missing">
                <span class="ml-stat__icon"><i data-lucide="file-x" aria-hidden="true"></i></span>
                <span><span class="ml-stat__value" id="ml-stat-missing">–</span><span class="ml-stat__label">Missing files</span></span>
            </button>
        <?php endif; ?>
    </div>

    <div class="ml-card">
        <div class="ml-toolbar">
            <label class="ml-search">
                <i data-lucide="search" aria-hidden="true"></i>
                <span class="sr-only">Search by file name or uploader</span>
                <input type="search" class="ml-input" id="ml-q" placeholder="Search by file name or uploader" autocomplete="off">
            </label>
            <select class="ml-select" id="ml-type" aria-label="Type">
                <option value="">All types</option>
                <option value="image">Images</option>
                <option value="media">Videos</option>
                <option value="file">Other files</option>
                <option value="link">Links</option>
            </select>
            <?php if ($canCheckFiles): ?>
                <select class="ml-select" id="ml-status" aria-label="Status">
                    <option value="">Any status</option>
                    <option value="missing">File missing</option>
                </select>
            <?php endif; ?>
            <select class="ml-select" id="ml-sort" aria-label="Sort">
                <option value="newest">Newest first</option>
                <option value="oldest">Oldest first</option>
                <option value="largest">Largest first</option>
                <option value="name">Name A–Z</option>
            </select>
            <div class="ml-toolbar__end">
                <div class="ml-views" role="group" aria-label="View">
                    <button type="button" class="ml-icon-btn" data-view="list" title="List view" aria-label="List view" aria-pressed="false"><i data-lucide="list" aria-hidden="true"></i></button>
                    <button type="button" class="ml-icon-btn" data-view="grid" title="Grid view" aria-label="Grid view" aria-pressed="true"><i data-lucide="layout-grid" aria-hidden="true"></i></button>
                </div>
                <?php if ($canDelete): ?>
                    <button type="button" class="ml-btn ml-btn--primary" id="ml-upload"><i data-lucide="upload" aria-hidden="true"></i>Upload</button>
                    <input type="file" id="ml-upload-input" accept="image/*,video/*" multiple hidden>
                <?php endif; ?>
            </div>
        </div>

        <?php if ($canDelete): ?>
            <div class="ml-bulk" id="ml-bulk" hidden>
                <span class="ml-bulk__count" id="ml-bulk-count"></span>
                <button type="button" class="ml-btn" id="ml-bulk-clear">Clear selection</button>
                <button type="button" class="ml-btn ml-btn--danger" id="ml-bulk-delete"><i data-lucide="trash-2" aria-hidden="true"></i>Delete selected</button>
            </div>
        <?php endif; ?>

        <div class="ml-alert" id="ml-alert" role="status" hidden></div>

        <div class="ml-grid" id="ml-grid" hidden></div>

        <table class="ml-table" id="ml-table">
            <thead>
            <tr>
                <?php if ($canDelete): ?>
                    <th class="ml-col-check"><input type="checkbox" id="ml-check-all" aria-label="Select all on this page"></th>
                <?php endif; ?>
                <th>File</th>
                <th>Uploaded by</th>
                <th>Type</th>
                <th>Size</th>
                <th>Uploaded</th>
                <th><span class="sr-only">Actions</span></th>
            </tr>
            </thead>
            <tbody id="ml-rows">
            <?php for ($i = 0; $i < 5; ++$i): ?>
                <tr class="ml-skeleton" aria-hidden="true"><td colspan="<?= $canDelete ? 7 : 6; ?>"><span></span></td></tr>
            <?php endfor; ?>
            </tbody>
        </table>

        <div class="ml-empty" id="ml-empty" hidden>
            <span class="ml-empty__icon"><i data-lucide="images" aria-hidden="true"></i></span>
            <p class="ml-empty__title" id="ml-empty-title"></p>
            <p class="ml-empty__text" id="ml-empty-text"></p>
        </div>

        <div class="ml-footer" id="ml-footer" hidden>
            <span id="ml-range"></span>
            <div class="ml-pager">
                <button type="button" class="ml-btn" id="ml-prev"><i data-lucide="chevron-left" aria-hidden="true"></i>Previous</button>
                <button type="button" class="ml-btn" id="ml-next">Next<i data-lucide="chevron-right" aria-hidden="true"></i></button>
            </div>
        </div>
    </div>
</div>

<script>
(function () {
    const SIGNATURE = <?= json_encode($signature); ?>;
    const CAN_DELETE = <?= $canDelete ? 'true' : 'false'; ?>;
    const ITEMS_URL = 'ajax.adm_server.php?r=adm/medialibrary/items';
    const REMOVE_URL = 'ajax.adm_server.php?r=adm/medialibrary/remove';
    const UPLOAD_URL = 'ajax.adm_server.php?r=adm/medialibrary/upload';
    const TYPE_LABELS = { image: 'Image', media: 'Video', file: 'File', link: 'Link' };
    const $ = id => document.getElementById(id);

    const state = { q: '', type: '', status: '', sort: 'newest', page: 1 };
    const selected = new Set();
    let items = [];
    let lastData = null;
    let view = localStorage.getItem('medialibrary.view') === 'list' ? 'list' : 'grid';
    let searchTimer = null;

    function icons() {
        if (window.lucide && typeof window.lucide.createIcons === 'function') window.lucide.createIcons();
    }

    function el(tag, attrs, children) {
        const node = document.createElement(tag);
        Object.entries(attrs || {}).forEach(([k, v]) => {
            if (k === 'text') node.textContent = v; else node.setAttribute(k, v);
        });
        (children || []).forEach(c => c && node.appendChild(c));
        return node;
    }

    const lucideIcon = name => el('i', { 'data-lucide': name, 'aria-hidden': 'true' });

    // stored links come from users: only http(s) may become a link or an image source
    const safeUrl = url => (/^https?:\/\//i.test(url) ? url : '');

    function formatSize(bytes) {
        if (!bytes) return '—';
        const units = ['B', 'KB', 'MB', 'GB', 'TB'];
        let i = 0;
        let n = bytes;
        while (n >= 1024 && i < units.length - 1) { n /= 1024; i++; }
        return (i === 0 ? n : n.toFixed(n < 10 ? 1 : 0)) + ' ' + units[i];
    }

    function formatDate(value) {
        const d = value ? new Date(String(value).replace(' ', 'T')) : null;
        return d && !isNaN(d) ? d.toLocaleDateString(undefined, { day: 'numeric', month: 'short', year: 'numeric' }) : '—';
    }

    function showAlert(kind, text) {
        const box = $('ml-alert');
        box.className = 'ml-alert ml-alert--' + kind;
        box.replaceChildren(lucideIcon(kind === 'success' ? 'circle-check' : 'circle-alert'), el('span', { text: text }));
        box.hidden = false;
        icons();
    }

    function thumb(item) {
        const url = safeUrl(item.url);
        const box = el('span', { class: 'ml-thumb' });
        if (item.kind === 'image' && item.status !== 'missing' && url) {
            const img = el('img', { src: url, alt: '', loading: 'lazy' });
            img.addEventListener('error', () => { img.replaceWith(lucideIcon('image-off')); icons(); }, { once: true });
            box.appendChild(img);
        } else {
            box.appendChild(lucideIcon(item.status === 'missing' ? 'file-x' : ({ media: 'circle-play', link: 'link', image: 'image' }[item.kind] || 'file')));
        }
        return box;
    }

    function row(item) {
        const url = safeUrl(item.url);
        const tr = el('tr', { 'data-id': item.id });
        if (selected.has(item.id)) tr.classList.add('is-selected');

        if (CAN_DELETE) {
            const box = el('input', { type: 'checkbox', 'aria-label': 'Select ' + item.name });
            box.checked = selected.has(item.id);
            box.addEventListener('change', () => toggle(item.id, box.checked, tr));
            tr.appendChild(el('td', { class: 'ml-col-check' }, [box]));
        }

        const badges = [];
        if (item.status === 'missing') badges.push(el('span', { class: 'ml-badge ml-badge--missing' }, [lucideIcon('triangle-alert'), el('span', { text: 'File missing' })]));
        if (item.status === 'link') badges.push(el('span', { class: 'ml-badge ml-badge--link' }, [lucideIcon('link'), el('span', { text: 'External link' })]));

        tr.appendChild(el('td', { class: 'ml-col-file' }, [el('div', { class: 'ml-file' }, [
            thumb(item),
            el('div', { class: 'ml-file__text' }, [el('span', { class: 'ml-name', title: item.name, text: item.name || '(no name)' }), ...badges]),
        ])]));
        tr.appendChild(el('td', { class: 'ml-col-owner' }, [
            el('span', { class: 'ml-owner', text: item.owner }),
            item.username ? el('span', { class: 'ml-muted', text: item.username }) : null,
        ]));
        tr.appendChild(el('td', { class: 'ml-col-type', text: TYPE_LABELS[item.kind] || 'File' }));
        tr.appendChild(el('td', { class: 'ml-col-size', text: formatSize(item.bytes) }));
        tr.appendChild(el('td', { class: 'ml-col-date', text: formatDate(item.uploaded) }));
        // small screens: type, size and date on one line under the owner
        tr.appendChild(el('td', { class: 'ml-col-meta ml-muted', text: [TYPE_LABELS[item.kind], formatSize(item.bytes), formatDate(item.uploaded)].join(' · ') }));

        const open = el('a', { class: 'ml-icon-btn', title: 'Open', 'aria-label': 'Open ' + item.name, target: '_blank', rel: 'noopener' }, [lucideIcon('external-link')]);
        if (url && item.status !== 'missing') open.href = url; else open.setAttribute('aria-disabled', 'true');
        const actions = [open];
        if (CAN_DELETE) {
            const del = el('button', { type: 'button', class: 'ml-icon-btn ml-icon-btn--danger', title: 'Delete', 'aria-label': 'Delete ' + item.name }, [lucideIcon('trash-2')]);
            del.addEventListener('click', () => confirmDelete([item.id], '"' + item.name + '"'));
            actions.push(del);
        }
        tr.appendChild(el('td', { class: 'ml-col-actions' }, [el('div', { class: 'ml-actions' }, actions)]));

        return tr;
    }

    function tile(item) {
        const url = safeUrl(item.url);
        const card = el('div', { class: 'ml-tile', 'data-id': item.id });
        if (selected.has(item.id)) card.classList.add('is-selected');
        card.appendChild(thumb(item));
        if (CAN_DELETE) {
            const box = el('input', { type: 'checkbox', 'aria-label': 'Select ' + item.name });
            box.checked = selected.has(item.id);
            box.addEventListener('change', () => toggle(item.id, box.checked, card));
            card.appendChild(el('label', { class: 'ml-tile__check' }, [box]));
        }
        const badges = [];
        if (item.status === 'missing') badges.push(el('span', { class: 'ml-badge ml-badge--missing' }, [lucideIcon('triangle-alert'), el('span', { text: 'File missing' })]));
        if (item.status === 'link') badges.push(el('span', { class: 'ml-badge ml-badge--link' }, [lucideIcon('link'), el('span', { text: 'External link' })]));
        card.appendChild(el('div', { class: 'ml-tile__body' }, [
            el('span', { class: 'ml-name', title: item.name, text: item.name || '(no name)' }),
            el('span', { class: 'ml-muted', text: item.owner }),
            el('span', { class: 'ml-muted', text: [TYPE_LABELS[item.kind], formatSize(item.bytes), formatDate(item.uploaded)].join(' · ') }),
            ...badges,
        ]));
        const open = el('a', { class: 'ml-icon-btn', title: 'Open', 'aria-label': 'Open ' + item.name, target: '_blank', rel: 'noopener' }, [lucideIcon('external-link')]);
        if (url && item.status !== 'missing') open.href = url; else open.setAttribute('aria-disabled', 'true');
        const actions = [open];
        if (CAN_DELETE) {
            const del = el('button', { type: 'button', class: 'ml-icon-btn ml-icon-btn--danger', title: 'Delete', 'aria-label': 'Delete ' + item.name }, [lucideIcon('trash-2')]);
            del.addEventListener('click', () => confirmDelete([item.id], '"' + item.name + '"'));
            actions.push(del);
        }
        card.appendChild(el('div', { class: 'ml-actions' }, actions));
        return card;
    }

    // the rendered rows or tiles, whichever view is showing
    const shown = () => document.querySelectorAll('#ml-rows [data-id], #ml-grid [data-id]');

    function setView(next) {
        view = next;
        localStorage.setItem('medialibrary.view', view);
        document.querySelectorAll('#medialibrary [data-view]').forEach(b => b.setAttribute('aria-pressed', String(b.dataset.view === view)));
        if (lastData) render(lastData);
    }

    function toggle(id, on, tr) {
        if (on) selected.add(id); else selected.delete(id);
        if (tr) tr.classList.toggle('is-selected', on);
        syncSelection();
    }

    function syncSelection() {
        if (!CAN_DELETE) return;
        $('ml-bulk').hidden = selected.size === 0;
        $('ml-bulk-count').textContent = selected.size + (selected.size === 1 ? ' file selected' : ' files selected');
        const onPage = items.filter(i => selected.has(i.id)).length;
        $('ml-check-all').checked = items.length > 0 && onPage === items.length;
        $('ml-check-all').indeterminate = onPage > 0 && onPage < items.length;
    }

    function render(data) {
        lastData = data;
        items = data.items || [];
        const grid = view === 'grid';
        $('ml-grid').replaceChildren(...(grid ? items.map(tile) : []));
        $('ml-rows').replaceChildren(...(grid ? [] : items.map(row)));
        $('ml-grid').hidden = !grid || !items.length;
        $('ml-table').hidden = grid || !items.length;

        const s = data.stats || {};
        $('ml-stat-files').textContent = (s.files || 0).toLocaleString();
        $('ml-stat-bytes').textContent = formatSize(s.bytes || 0);
        $('ml-stat-uploaders').textContent = (s.uploaders || 0).toLocaleString();
        if ($('ml-stat-missing')) $('ml-stat-missing').textContent = (s.missing || 0).toLocaleString();

        const filtered = state.q || state.type || state.status;
        $('ml-empty').hidden = items.length > 0;
        if (!items.length) {
            $('ml-empty-title').textContent = filtered ? 'No files match these filters' : 'No media uploaded yet';
            $('ml-empty-text').textContent = filtered ? 'Try a different search or clear the filters.' : 'Files people upload through the editor’s File Browser appear here.';
        }

        $('ml-footer').hidden = !items.length;
        if (items.length) {
            const from = (data.page - 1) * 40 + 1;
            $('ml-range').textContent = 'Showing ' + from + '–' + (from + items.length - 1) + ' of ' + data.total.toLocaleString();
            $('ml-prev').disabled = data.page <= 1;
            $('ml-next').disabled = data.page >= data.pages;
        }
        state.page = data.page || 1;
        syncSelection();
        icons();
    }

    function load() {
        const qs = new URLSearchParams(state).toString();
        return fetch(ITEMS_URL + '&' + qs, { headers: { 'X-Signature': SIGNATURE, 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' })
            .then(r => r.json())
            .then(data => {
                if (!data.success) throw new Error(data.message || 'failed');
                render(data);
            })
            .catch(() => {
                render({ items: [], stats: {} });
                $('ml-empty-title').textContent = 'The media library could not be loaded';
                $('ml-empty-text').textContent = 'Reload the page to try again.';
            });
    }

    function confirmDelete(ids, label) {
        const many = ids.length > 1;
        if (!many && !label) {
            const item = items.find(i => i.id === ids[0]);
            label = '"' + (item ? item.name : 'this file') + '"';
        }
        confirmAction({
            isDelete: true,
            title: many ? 'Delete ' + ids.length + ' files?' : 'Delete ' + label + '?',
            text: 'The ' + (many ? 'files are' : 'file is') + ' removed from the server. Pages that already show '
                + (many ? 'them' : 'it') + ' will show a broken image or link. This cannot be undone.',
            confirmText: 'Delete',
            onConfirm: function () {
                const body = new URLSearchParams();
                ids.forEach(id => body.append('ids[]', id));
                fetch(REMOVE_URL, { method: 'POST', body: body, headers: { 'X-Signature': SIGNATURE, 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' })
                    .then(r => r.json())
                    .then(res => {
                        if (!res.success) throw new Error(res.message || 'The files could not be deleted.');
                        ids.forEach(id => selected.delete(id));
                        showAlert('success', res.deleted === 1 ? '1 file deleted.' : res.deleted + ' files deleted.');
                        return load();
                    })
                    .catch(err => showAlert('error', err.message || 'The files could not be deleted.'));
            },
        });
    }

    $('ml-q').addEventListener('input', e => {
        clearTimeout(searchTimer);
        searchTimer = setTimeout(() => { state.q = e.target.value.trim(); state.page = 1; load(); }, 250);
    });
    ['type', 'status', 'sort'].forEach(key => {
        const select = $('ml-' + key);
        if (select) select.addEventListener('change', () => { state[key] = select.value; state.page = 1; load(); syncMissingCard(); });
    });
    $('ml-prev').addEventListener('click', () => { state.page--; load(); });
    $('ml-next').addEventListener('click', () => { state.page++; load(); });

    function syncMissingCard() {
        const card = $('ml-stat-missing-btn');
        if (card) card.classList.toggle('is-active', state.status === 'missing');
    }
    if ($('ml-stat-missing-btn')) {
        $('ml-stat-missing-btn').addEventListener('click', () => {
            state.status = state.status === 'missing' ? '' : 'missing';
            $('ml-status').value = state.status;
            state.page = 1;
            syncMissingCard();
            load();
        });
    }

    if (CAN_DELETE) {
        $('ml-check-all').addEventListener('change', e => {
            items.forEach(i => (e.target.checked ? selected.add(i.id) : selected.delete(i.id)));
            shown().forEach(node => {
                const on = selected.has(Number(node.dataset.id));
                node.classList.toggle('is-selected', on);
                node.querySelector('input[type=checkbox]').checked = on;
            });
            syncSelection();
        });
        $('ml-bulk-clear').addEventListener('click', () => {
            selected.clear();
            shown().forEach(node => {
                node.classList.remove('is-selected');
                node.querySelector('input[type=checkbox]').checked = false;
            });
            syncSelection();
        });
        $('ml-bulk-delete').addEventListener('click', () => confirmDelete([...selected], ''));

        // one request per file, in turn; the server runs the same checks as the editor's File Browser
        $('ml-upload').addEventListener('click', () => $('ml-upload-input').click());
        $('ml-upload-input').addEventListener('change', async e => {
            const files = [...e.target.files];
            e.target.value = '';
            if (!files.length) return;
            const btn = $('ml-upload');
            btn.disabled = true;
            const errors = [];
            let done = 0;
            for (const file of files) {
                showAlert('success', 'Uploading ' + (done + errors.length + 1) + ' of ' + files.length + '…');
                const body = new FormData();
                body.append('file', file);
                try {
                    const res = await fetch(UPLOAD_URL, { method: 'POST', body: body, headers: { 'X-Signature': SIGNATURE, 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' }).then(r => r.json());
                    if (!res.success) throw new Error(res.message);
                    done++;
                } catch (err) {
                    errors.push(file.name + ': ' + (err.message || 'upload failed'));
                }
            }
            btn.disabled = false;
            if (errors.length) showAlert('error', (done ? done + ' uploaded. ' : '') + 'Not uploaded — ' + errors.join('; '));
            else showAlert('success', done === 1 ? '1 file uploaded.' : done + ' files uploaded.');
            state.page = 1;
            load();
        });
    }

    document.querySelectorAll('#medialibrary [data-view]').forEach(b => b.addEventListener('click', () => setView(b.dataset.view)));
    document.querySelectorAll('#medialibrary [data-view]').forEach(b => b.setAttribute('aria-pressed', String(b.dataset.view === view)));

    load();
})();
</script>
