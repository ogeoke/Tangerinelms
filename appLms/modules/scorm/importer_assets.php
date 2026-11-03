<?php

/*
 * Inline CSS/JS for the SCORM importer page (scorm.php::additem).
 * Colours come from the theme tokens in templates/standard/static/theme.css so light/dark and client branding keep working.
 */

defined('IN_TANGERINE365') or exit('Direct access is forbidden.');

const SCORM_IMPORTER_CSS = <<<'CSS'
.scorm-importer{--si-primary:var(--color-primary,#166534);--si-border:var(--theme-border,#e5e7eb);--si-text:var(--theme-text,#323338);--si-muted:var(--theme-text-muted,#6b7280);--si-surface:var(--theme-surface-raised,#fff);--si-soft:var(--theme-surface-muted,#f5f6f8);color:var(--si-text)}
.scorm-importer *{box-sizing:border-box}
/* the host theme injects empty pseudo-elements on forms/lists/cards, which show up as stray boxes and become grid items */
.scorm-importer *::before,.scorm-importer *::after,.scorm-importer::before,.scorm-importer::after{content:none!important}
.scorm-importer .si-head{display:flex;justify-content:space-between;align-items:flex-start;gap:16px;margin:4px 0 20px}
.scorm-importer .si-sub{margin:0 0 6px;font-size:18px;font-weight:600;color:var(--si-primary)}
.scorm-importer .si-desc{margin:0;color:var(--si-text);max-width:760px}
.scorm-importer .si-back{display:inline-flex;align-items:center;gap:8px;padding:9px 16px;border:1px solid var(--si-primary);border-radius:8px;color:var(--si-primary);background:var(--si-surface);text-decoration:none;font-weight:500;white-space:nowrap}
.scorm-importer .si-back:hover{background:color-mix(in srgb,var(--si-primary) 8%,transparent);text-decoration:none}
.scorm-importer .si-grid>div{display:grid;grid-template-columns:minmax(0,65fr) minmax(0,35fr);gap:20px;align-items:start;margin:0}
.scorm-importer .si-side{display:flex;flex-direction:column;gap:20px}
.scorm-importer .si-card{background:var(--si-surface);border:1px solid var(--si-border);border-radius:12px;padding:20px;box-shadow:0 1px 2px var(--theme-shadow,rgba(0,0,0,.08))}
.scorm-importer .si-title{display:flex;align-items:center;gap:12px;margin-bottom:14px}
.scorm-importer .si-title h3{margin:0;font-size:17px;font-weight:600;color:var(--theme-heading,#212529)}
.scorm-importer .si-title p{margin:2px 0 0;color:var(--si-muted);font-size:14px}
.scorm-importer .si-title-2{margin-top:24px}
.scorm-importer .si-ico{flex:none;width:44px;height:44px;border-radius:10px;display:inline-flex;align-items:center;justify-content:center}
.scorm-importer .si-ico-green{background:var(--si-primary);color:#fff}
.scorm-importer .si-ico-blue{background:#2563eb;color:#fff;border-radius:50%}
.scorm-importer .si-ico-amber{background:#f59e0b;color:#fff;border-radius:50%}
.scorm-importer .si-drop{display:flex;flex-direction:column;align-items:center;gap:6px;text-align:center;padding:28px 16px;border:2px dashed var(--si-primary);border-radius:12px;background:color-mix(in srgb,var(--si-primary) 6%,transparent);cursor:pointer;transition:background .15s,border-color .15s}
.scorm-importer .si-drop:hover,.scorm-importer .si-drop:focus-visible,.scorm-importer .si-drop.is-over{background:color-mix(in srgb,var(--si-primary) 14%,transparent);outline:none}
.scorm-importer .si-drop.is-over{border-style:solid}
.scorm-importer .si-drop.is-locked{opacity:.6;cursor:not-allowed;pointer-events:none}
.scorm-importer .si-drop-ico{color:var(--si-primary)}
.scorm-importer .si-drop strong{font-size:16px;color:var(--theme-heading,#212529)}
.scorm-importer .si-muted{color:var(--si-muted)}
.scorm-importer .si-small{font-size:13px}
.scorm-importer .si-btn{display:inline-flex;align-items:center;justify-content:center;gap:8px;min-height:44px;padding:8px 20px;text-align:center;border-radius:8px;font-weight:600;font-size:15px;cursor:pointer;border:1px solid var(--si-primary)}
.scorm-importer .si-btn-outline{background:var(--si-surface);color:var(--si-primary);margin:8px 0 4px}
.scorm-importer .si-actions{display:flex;flex-wrap:wrap;gap:12px;margin-top:20px}
.scorm-importer .si-actions .si-btn{margin:0}
.scorm-importer .si-btn-primary{background:var(--si-primary);color:#fff;margin-top:20px}
.scorm-importer .si-btn:disabled{opacity:.5;cursor:not-allowed}
.scorm-importer .si-btn-primary:not(:disabled):hover{filter:brightness(1.1)}
.scorm-importer .si-file{display:flex;align-items:center;gap:12px;margin-top:12px;padding:12px 14px;border:1px solid var(--si-border);border-radius:10px;background:var(--si-soft)}
.scorm-importer .si-file[hidden],.scorm-importer [hidden]{display:none!important}
.scorm-importer .si-file-ico{color:var(--si-muted);flex:none}
.scorm-importer .si-file-meta{min-width:0;flex:1}
.scorm-importer .si-file-name{font-weight:600;overflow-wrap:anywhere}
.scorm-importer .si-icon-btn{flex:none;border:0;background:transparent;color:var(--si-muted);padding:8px;border-radius:8px;cursor:pointer;line-height:0}
.scorm-importer .si-icon-btn:hover:not(:disabled){background:var(--si-border)}
.scorm-importer .si-icon-btn:disabled{opacity:.4;cursor:not-allowed}
.scorm-importer .si-progress{margin-top:4px}
.scorm-importer .si-bar-row{display:flex;align-items:center;gap:12px}
.scorm-importer .si-track{position:relative;flex:1;height:12px;border-radius:999px;background:var(--si-border);overflow:hidden}
.scorm-importer .si-fill{height:100%;width:0;border-radius:999px;background:var(--si-primary);transition:width .2s}
.scorm-importer .si-track.is-busy .si-fill{width:35%!important;animation:si-slide 1.2s ease-in-out infinite}
.scorm-importer .si-track.is-error .si-fill{background:#dc2626}
@keyframes si-slide{0%{margin-left:-35%}100%{margin-left:100%}}
.scorm-importer .si-pct{min-width:64px;text-align:right;font-weight:600;font-size:14px}
.scorm-importer .si-status{margin-top:8px;font-size:14px;color:var(--si-muted)}
.scorm-importer .si-alert{display:flex;gap:12px;margin-top:12px;padding:12px 14px;border-radius:10px;border:1px solid #fca5a5;background:#fef2f2;color:#7f1d1d}
.scorm-importer .si-alert-ico{color:#dc2626;flex:none;line-height:0;padding-top:2px}
.scorm-importer .si-alert p{margin:4px 0 0}
.scorm-importer .si-alert code{display:inline-block;margin-top:6px;font-size:13px;background:transparent;color:inherit;padding:0}
.scorm-importer .si-alert.is-ok{border-color:#86efac;background:#f0fdf4;color:#14532d}
.scorm-importer .si-alert.is-ok .si-alert-ico{color:#16a34a}
.scorm-importer .si-info{background:color-mix(in srgb,#2563eb 8%,var(--si-surface));border-color:color-mix(in srgb,#2563eb 25%,var(--si-border))}
.scorm-importer .si-warn{background:color-mix(in srgb,#f59e0b 10%,var(--si-surface));border-color:color-mix(in srgb,#f59e0b 30%,var(--si-border))}
.scorm-importer .si-list,.scorm-importer .si-bullets{margin:0;padding:0;list-style:none}
.scorm-importer .si-list li{display:flex;align-items:center;gap:10px;padding:6px 0}
.scorm-importer .si-ok{color:var(--si-primary);line-height:0;flex:none}
.scorm-importer .si-bullets{list-style:disc;padding-left:20px}
.scorm-importer .si-bullets li{padding:3px 0}
@media (max-width:991px){.scorm-importer .si-grid>div{grid-template-columns:minmax(0,1fr)}}
@media (max-width:575px){.scorm-importer .si-head{flex-direction:column}.scorm-importer .si-card{padding:16px}.scorm-importer .si-actions .si-btn{width:100%}.scorm-importer .si-drop{padding:22px 12px}}
CSS;

const SCORM_IMPORTER_JS = <<<'JS'
(function () {
    var root = document.querySelector(".scorm-importer");
    if (!root) { return; }
    var $ = function (id) { return document.getElementById(id); };
    var form = $("scormform"), input = $("attach"), drop = $("si-drop"), submit = $("scorm_add_submit"),
        fileBox = $("si-file"), remove = $("si-remove"), progress = $("si-progress"), track = $("si-track"),
        fill = $("si-fill"), pct = $("si-pct"), status = $("si-status"), alertBox = $("si-alert"), cancel = $("si-cancel");
    var maxMb = parseInt(root.getAttribute("data-max-mb"), 10) || 0;
    var file = null, busy = false, xhr = null;

    function fmt(bytes) {
        if (bytes >= 1048576) { return (bytes / 1048576).toFixed(1) + " MB"; }
        return Math.max(1, Math.round(bytes / 1024)) + " KB";
    }
    function showAlert(title, msg, code, ok) {
        alertBox.classList.toggle("is-ok", !!ok);
        $("si-alert-title").textContent = title;
        $("si-alert-msg").textContent = msg;
        var c = $("si-alert-code");
        c.hidden = !code;
        c.textContent = code ? "Error code: " + code : "";
        alertBox.hidden = false;
    }
    function setProgress(p, text, mode) {
        progress.hidden = false;
        track.classList.toggle("is-busy", mode === "busy");
        track.classList.toggle("is-error", mode === "error");
        fill.style.width = p + "%";
        track.setAttribute("aria-valuenow", p);
        status.textContent = text;
    }
    function lock(on) {
        busy = on;
        remove.disabled = on;
        drop.classList.toggle("is-locked", on);
        submit.disabled = on || !file;
        cancel.hidden = !on;
        cancel.disabled = false;
        cancel.title = "";
        submit.querySelector("span").style.opacity = on ? ".7" : "";
    }
    function setFile(f) {
        alertBox.hidden = true;
        if (!f) { file = null; fileBox.hidden = true; progress.hidden = true; input.value = ""; submit.disabled = true; return; }
        var name = f.name || "";
        if (!/\.(zip|pif)$/i.test(name)) { showAlert("Unsupported file type", "Only .zip and .pif SCORM packages can be uploaded.", null); return; }
        if (!f.size) { showAlert("Empty file", "The selected file is empty.", null); return; }
        if (maxMb && f.size > maxMb * 1048576) { showAlert("File too large", "The selected file is " + fmt(f.size) + ". The maximum allowed size is " + maxMb + " MB.", null); return; }
        file = f;
        $("si-file-name").textContent = name;
        $("si-file-size").textContent = fmt(f.size);
        fileBox.hidden = false;
        setProgress(0, "Ready to upload", "idle");
        pct.textContent = "0%";
        submit.disabled = false;
    }

    $("si-choose").addEventListener("click", function (e) { e.stopPropagation(); if (!busy) { input.click(); } });
    drop.addEventListener("click", function () { if (!busy) { input.click(); } });
    drop.addEventListener("keydown", function (e) { if ((e.key === "Enter" || e.key === " ") && !busy) { e.preventDefault(); input.click(); } });
    input.addEventListener("change", function () { if (input.files.length) { setFile(input.files[0]); } });
    remove.addEventListener("click", function () { if (!busy) { setFile(null); } });

    // a drop anywhere outside the zone must not make the browser open the file
    ["dragover", "drop"].forEach(function (t) { window.addEventListener(t, function (e) { e.preventDefault(); }); });
    ["dragenter", "dragover"].forEach(function (t) { drop.addEventListener(t, function (e) { e.preventDefault(); if (!busy) { drop.classList.add("is-over"); } }); });
    ["dragleave", "drop"].forEach(function (t) { drop.addEventListener(t, function () { drop.classList.remove("is-over"); }); });
    drop.addEventListener("drop", function (e) {
        e.preventDefault();
        if (busy) { return; }
        var files = e.dataTransfer && e.dataTransfer.files;
        if (!files || !files.length) { return; }
        if (files.length > 1) { showAlert("Too many files", "Upload one SCORM package at a time.", null); return; }
        setFile(files[0]);
    });

    // only the transfer can be stopped: once the server has the file it imports to the end, cancelling then would just hide the result
    cancel.addEventListener("click", function () { if (xhr && !cancel.disabled) { xhr.abort(); } });

    window.addEventListener("beforeunload", function (e) { if (busy) { e.preventDefault(); e.returnValue = ""; } });

    function fail(title, msg, code) {
        lock(false);
        setProgress(0, "Import failed", "error");
        progress.hidden = true;
        showAlert(title, msg, code, false);
    }

    form.addEventListener("submit", function (e) {
        e.preventDefault();
        if (busy || !file) { return; }
        alertBox.hidden = true;
        lock(true);
        pct.textContent = "0%";
        setProgress(0, "Uploading package", "idle");

        var fd = new FormData(form);
        fd.set("attach", file, file.name);
        var action = form.getAttribute("action");
        xhr = new XMLHttpRequest();
        xhr.open("POST", action + (action.indexOf("?") === -1 ? "?" : "&") + "ajax=1", true);
        xhr.setRequestHeader("X-Requested-With", "XMLHttpRequest");

        xhr.upload.addEventListener("progress", function (ev) {
            if (!ev.lengthComputable) { return; }
            var p = Math.round(ev.loaded / ev.total * 100);
            pct.textContent = p + "%";
            setProgress(p, "Uploading package", "idle");
        });
        // transfer finished: the server still has to extract, validate and import, and reports no granular progress
        xhr.upload.addEventListener("load", function () {
            cancel.disabled = true;
            cancel.title = "The package is already uploaded and is being imported";
            pct.textContent = "Processing";
            setProgress(100, "Upload complete. Validating package and importing learning object", "busy");
        });
        xhr.addEventListener("error", function () { fail("Upload failed", "The connection was interrupted. Check your network and try again.", null); });
        xhr.addEventListener("abort", function () {
            lock(false);
            pct.textContent = "0%";
            setProgress(0, "Upload cancelled. Ready to upload", "idle");
        });
        xhr.addEventListener("timeout", function () { fail("Upload timed out", "The server took too long to respond. Try again.", null); });
        xhr.addEventListener("load", function () {
            var r = null;
            try { r = JSON.parse(xhr.responseText); } catch (err) {}
            if (xhr.status === 413) { return fail("File too large", "The server rejected the file because it is too large.", null); }
            if (!r) { return fail("Unexpected server response", "The server returned an unexpected response (HTTP " + xhr.status + "). Your session may have expired; reload the page and try again.", null); }
            if (!r.success) { return fail(r.title || "Import failed", r.message || "The package could not be imported.", r.code || null); }
            pct.textContent = "100%";
            setProgress(100, "Import completed", "idle");
            showAlert("Import completed", r.message || "SCORM package imported successfully.", null, true);
            if (r.redirect) { busy = false; setTimeout(function () { window.location.href = r.redirect; }, 1200); }
        });
        xhr.send(fd);
    });
})();
JS;
