/*
 * The reader of the Ebooks plugin. PDF: pdf.js (shipped in assets/vendor/pdfjs), one page at a time. EPUB: the server gives one safe chapter at a time.
 * Both remember where the learner is (saved to the server a moment after each turn of the page) and open there next time.
 */
const root = document.getElementById('ebk-reader');

if (root) {
    const cfg = root.dataset;
    const strings = JSON.parse(cfg.strings || '{}');
    const isPdf = cfg.format === 'pdf';
    const stage = document.getElementById('ebk-stage');
    const status = document.getElementById('ebk-status');
    const where = document.getElementById('ebk-where');
    const bar = document.getElementById('ebk-progressbar');
    const prev = document.getElementById('ebk-prev');
    const next = document.getElementById('ebk-next');
    const smaller = document.getElementById('ebk-smaller');
    const bigger = document.getElementById('ebk-bigger');
    const toc = document.getElementById('ebk-toc');

    let position = Math.max(1, parseInt(cfg.start, 10) || 1);
    let total = parseInt(cfg.total, 10) || 0;
    let scale = 1;
    let saveTimer = null;
    let finished = false;

    try {
        const stored = parseFloat(window.localStorage.getItem('ebk_scale_' + cfg.format));
        if (stored >= 0.6 && stored <= 2.4) {
            scale = stored;
        }
    } catch (e) { /* the size is simply the default */ }

    function remember() {
        try { window.localStorage.setItem('ebk_scale_' + cfg.format, String(scale)); } catch (e) { /* nothing */ }
    }

    function show(message) {
        status.textContent = message || '';
        status.style.display = message ? 'block' : 'none';
    }

    function form() {
        const data = new FormData();
        data.append('id', cfg.id);
        data.append('position', String(position));
        data.append('total', String(total));
        data.append('token', cfg.token || '');
        data.append('authentic_request', cfg.signature || '');
        return data;
    }

    function save(now) {
        clearTimeout(saveTimer);
        const send = function () {
            fetch(cfg.progressUrl, { method: 'POST', body: form(), credentials: 'same-origin', keepalive: true })
                .then(function (r) { return r.json(); })
                .then(function (answer) {
                    if (answer && answer.ok && answer.finished && !finished) {
                        finished = true;
                        where.textContent = (strings.finished || '') + ' ' + where.textContent;
                    }
                })
                .catch(function () { /* the next turn of the page saves again */ });
        };
        if (now) {
            send();
        } else {
            saveTimer = setTimeout(send, 800);
        }
    }

    function update(label) {
        const percent = total > 1 ? Math.round(((position - 1) / (total - 1)) * 100) : 100;
        bar.style.width = percent + '%';
        where.textContent = label;
        prev.disabled = position <= 1;
        next.disabled = total > 0 && position >= total;
        if (toc) {
            toc.value = String(position);
        }
    }

    // the reader's name, written faintly all over the page (a deterrent, not a lock)
    (function watermark() {
        const text = (cfg.watermark || '').trim();
        const layer = document.getElementById('ebk-watermark');
        if (!text || !layer) {
            return;
        }
        const safe = text.replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;');
        const svg = '<svg xmlns="http://www.w3.org/2000/svg" width="320" height="200"><text x="20" y="120" transform="rotate(-24 160 100)" font-family="sans-serif" font-size="20" fill="rgba(0,0,0,0.07)">' + safe + '</text></svg>';
        layer.style.backgroundImage = 'url("data:image/svg+xml;utf8,' + encodeURIComponent(svg) + '")';
        layer.style.display = 'block';
    }());

    // ---- PDF -------------------------------------------------------------------------------------------
    async function startPdf() {
        // the addresses are relative to the page, but an import is resolved against this file: make them absolute
        const absolute = function (url) { return new URL(url, document.baseURI).href; };
        const pdfjs = await import(absolute(cfg.pdfjs));
        pdfjs.GlobalWorkerOptions.workerSrc = absolute(cfg.worker);
        const doc = await pdfjs.getDocument({ url: cfg.fileUrl, withCredentials: true }).promise;
        total = doc.numPages;
        position = Math.min(position, total);
        const canvas = document.getElementById('ebk-canvas');
        const context = canvas.getContext('2d');
        let task = null;

        async function draw() {
            show(strings.loading);
            const page = await doc.getPage(position);
            const base = page.getViewport({ scale: 1 });
            const available = Math.max(280, stage.clientWidth - 24);
            const css = (available / base.width) * scale;
            const ratio = window.devicePixelRatio || 1;
            const viewport = page.getViewport({ scale: css * ratio });
            canvas.width = Math.floor(viewport.width);
            canvas.height = Math.floor(viewport.height);
            canvas.style.width = Math.floor(viewport.width / ratio) + 'px';
            canvas.style.height = Math.floor(viewport.height / ratio) + 'px';
            if (task) {
                try { task.cancel(); } catch (e) { /* already done */ }
            }
            task = page.render({ canvasContext: context, viewport: viewport });
            try {
                await task.promise;
            } catch (e) {
                return; // another page was asked for before this one was drawn
            }
            show('');
            update((strings.page || 'Page') + ' ' + position + ' ' + (strings.of || 'of') + ' ' + total);
            stage.scrollTop = 0;
        }

        function go(n) {
            n = Math.min(Math.max(1, n), total);
            if (n === position && canvas.width > 0) {
                return;
            }
            position = n;
            save(false);
            draw();
        }

        prev.addEventListener('click', function () { go(position - 1); });
        next.addEventListener('click', function () { go(position + 1); });
        smaller.addEventListener('click', function () { scale = Math.max(0.6, +(scale - 0.15).toFixed(2)); remember(); draw(); });
        bigger.addEventListener('click', function () { scale = Math.min(2.4, +(scale + 0.15).toFixed(2)); remember(); draw(); });
        document.addEventListener('keydown', function (e) {
            if (e.key === 'ArrowRight' || e.key === 'PageDown') { go(position + 1); }
            if (e.key === 'ArrowLeft' || e.key === 'PageUp') { go(position - 1); }
        });
        let resizeTimer = null;
        window.addEventListener('resize', function () { clearTimeout(resizeTimer); resizeTimer = setTimeout(draw, 250); });
        swipe(go);
        await draw();
        save(false);
    }

    // ---- EPUB ------------------------------------------------------------------------------------------
    async function startEpub() {
        const chapter = document.getElementById('ebk-chapter');
        const sizes = [90, 100, 112, 125, 140, 160, 185];
        let step = 1;
        try {
            const stored = parseInt(window.localStorage.getItem('ebk_epub_step'), 10);
            if (stored >= 0 && stored < sizes.length) { step = stored; }
        } catch (e) { /* the default size */ }
        const applySize = function () {
            chapter.style.fontSize = sizes[step] + '%';
            try { window.localStorage.setItem('ebk_epub_step', String(step)); } catch (e) { /* nothing */ }
        };
        applySize();

        async function load(n) {
            show(strings.loading);
            let answer = null;
            try {
                const response = await fetch(cfg.chapterUrl + n, { credentials: 'same-origin' });
                answer = await response.json();
            } catch (e) { answer = null; }
            if (!answer || !answer.ok) {
                show(strings.failed);
                return;
            }
            total = answer.total;
            position = answer.index;
            chapter.innerHTML = answer.html;
            show('');
            stage.scrollTop = 0;
            const label = toc && toc.selectedOptions && toc.options[position - 1] ? toc.options[position - 1].textContent : '';
            update((strings.chapter || 'Chapter') + ' ' + position + ' ' + (strings.of || 'of') + ' ' + total + (label ? ' · ' + label : ''));
            save(false);
        }

        function go(n) {
            if (n < 1 || (total && n > total) || n === position) {
                return;
            }
            load(n);
        }

        prev.addEventListener('click', function () { go(position - 1); });
        next.addEventListener('click', function () { go(position + 1); });
        smaller.addEventListener('click', function () { step = Math.max(0, step - 1); applySize(); });
        bigger.addEventListener('click', function () { step = Math.min(sizes.length - 1, step + 1); applySize(); });
        if (toc) {
            toc.addEventListener('change', function () { go(parseInt(toc.value, 10)); });
        }
        document.addEventListener('keydown', function (e) {
            if (e.target && /^(select|input|textarea)$/i.test(e.target.tagName)) { return; }
            if (e.key === 'ArrowRight') { go(position + 1); }
            if (e.key === 'ArrowLeft') { go(position - 1); }
        });
        swipe(go);
        await load(position);
    }

    // a swipe to the left turns to the next page, to the right to the previous one (phones)
    function swipe(go) {
        let x = null;
        let y = null;
        stage.addEventListener('touchstart', function (e) { x = e.changedTouches[0].clientX; y = e.changedTouches[0].clientY; }, { passive: true });
        stage.addEventListener('touchend', function (e) {
            if (x === null) { return; }
            const dx = e.changedTouches[0].clientX - x;
            const dy = e.changedTouches[0].clientY - y;
            x = null;
            if (Math.abs(dx) > 70 && Math.abs(dx) > Math.abs(dy) * 1.8) {
                go(position + (dx < 0 ? 1 : -1));
            }
        }, { passive: true });
    }

    window.addEventListener('pagehide', function () {
        if (total > 0 && navigator.sendBeacon) {
            navigator.sendBeacon(cfg.progressUrl, form());
        }
    });

    (isPdf ? startPdf() : startEpub()).catch(function () { show(strings.failed); });
}
