/*
 * PDF learning object viewer (PDF.js 4, addons/pdfjs, imported as an ES module from data-lib). Pages render as they
 * come near the screen. A page counts as
 * viewed once most of it (or most of the screen, for a page taller than the screen) has stayed in view for a second.
 * Viewed pages and the page on screen go to modname=pdf&op=progress, which adds them to the learner's saved pages and
 * answers whether the PDF's completion rule is met; the next visit opens at the last page.
 */
function ogPdfFailed(box) {
    box.querySelector('[data-pdf="pages"]').innerHTML = '<div class="og-empty" role="alert"><span class="og-empty__icon"><i data-lucide="file-x" aria-hidden="true"></i></span>'
        + '<p class="og-empty__title">The PDF could not be shown</p>'
        + '<p class="og-empty__text">Please reload the page. If it keeps failing, contact your course administrator or Help Desk.</p></div>';
    if (window.lucide && window.lucide.createIcons) {
        window.lucide.createIcons();
    }
}

function ogPdfInit(box, pdfjsLib) {
    const $ = function (name) { return box.querySelector('[data-pdf="' + name + '"]'); };
    const scroller = $('pages');
    const status = $('status');
    const pageInput = document.getElementById('og-pdf-page');
    const VIEW_RATIO = 0.6;
    const DWELL_MS = 1000;
    let done = box.dataset.completed === '1';
    let pdf = null;
    let sheets = [];
    let viewed = '';
    let current = 1;
    let zoom = 1;
    let baseW = 1;
    let baseH = 1.414; // page 1's size, for pages not rendered yet
    let dirty = false;
    let sendTimer = null;
    let near = null; // renders pages as they come near the screen
    const dwell = {};

    function setStatus(html) {
        status.innerHTML = html;
        if (window.lucide && window.lucide.createIcons) {
            window.lucide.createIcons();
        }
    }

    function showProgress() {
        if (done) {
            setStatus('<i data-lucide="circle-check" aria-hidden="true"></i> Completed');
        } else if (status.dataset.rule) {
            const n = viewed.split('1').length - 1;
            setStatus(status.dataset.rule + ' ' + n + ' of ' + viewed.length + ' pages viewed.');
        }
    }

    // ---- progress ----------------------------------------------------------------------------------------------
    function payload() {
        const data = new FormData();
        data.append('authentic_request', box.dataset.signature);
        data.append('id_ref', box.dataset.reference);
        data.append('pages', viewed);
        data.append('page', String(current));
        return data;
    }

    function send() {
        clearTimeout(sendTimer);
        if (!dirty || !box.dataset.progressUrl) {
            return;
        }
        dirty = false;
        fetch(box.dataset.progressUrl, {method: 'POST', body: payload(), credentials: 'same-origin'})
            .then(function (res) { return res.ok ? res.json() : Promise.reject(res.status); })
            .then(function (json) {
                if (json.completed) {
                    done = true;
                }
                showProgress();
            })
            .catch(function () {
                dirty = true; // try again with the next change
            });
    }

    function changed() {
        dirty = true;
        clearTimeout(sendTimer);
        sendTimer = setTimeout(send, 1500);
    }

    // leaving the page: the last page and pages viewed since the last send still reach the server
    window.addEventListener('pagehide', function () {
        if (dirty && box.dataset.progressUrl && navigator.sendBeacon) {
            navigator.sendBeacon(box.dataset.progressUrl, payload());
            dirty = false;
        }
    });

    function markViewed(n) {
        if (viewed[n - 1] === '1') {
            return;
        }
        viewed = viewed.slice(0, n - 1) + '1' + viewed.slice(n);
        showProgress();
        changed();
    }

    // ---- rendering ---------------------------------------------------------------------------------------------
    function fitWidth() {
        return Math.max(200, scroller.clientWidth - 32);
    }

    function layout() {
        const width = fitWidth() * zoom;
        sheets.forEach(function (sheet) {
            const w = sheet.dataset.w ? +sheet.dataset.w : baseW;
            const h = sheet.dataset.h ? +sheet.dataset.h : baseH;
            sheet.style.width = width + 'px';
            sheet.style.height = (width * h / w) + 'px';
            sheet.dataset.rendered = '';
            sheet.innerHTML = '';
        });
    }

    function render(sheet) {
        if (sheet.dataset.rendered) {
            return;
        }
        sheet.dataset.rendered = '1';
        pdf.getPage(+sheet.dataset.page).then(function (page) {
            const base = page.getViewport({scale: 1});
            sheet.dataset.w = base.width;
            sheet.dataset.h = base.height;
            const width = parseFloat(sheet.style.width);
            sheet.style.height = (width * base.height / base.width) + 'px';
            const ratio = window.devicePixelRatio || 1;
            const viewport = page.getViewport({scale: width / base.width * ratio});
            const canvas = document.createElement('canvas');
            canvas.width = Math.floor(viewport.width);
            canvas.height = Math.floor(viewport.height);
            canvas.setAttribute('aria-label', 'Page ' + sheet.dataset.page);
            canvas.setAttribute('role', 'img');
            sheet.innerHTML = '';
            sheet.appendChild(canvas);
            return page.render({canvasContext: canvas.getContext('2d'), viewport: viewport}).promise;
        }).catch(function () {
            sheet.dataset.rendered = '';
        });
    }

    function goTo(n, smooth) {
        n = Math.max(1, Math.min(sheets.length, n));
        scroller.scrollTo({top: sheets[n - 1].offsetTop - 16, behavior: smooth ? 'smooth' : 'auto'}); // the scroller is position:relative
    }

    // the page taking most of the screen is the current one
    function updateCurrent() {
        const top = scroller.getBoundingClientRect().top;
        const bottom = top + scroller.clientHeight;
        let best = current;
        let bestSeen = 0;
        sheets.forEach(function (sheet, i) {
            const r = sheet.getBoundingClientRect();
            const seen = Math.min(r.bottom, bottom) - Math.max(r.top, top);
            if (seen > bestSeen) {
                bestSeen = seen;
                best = i + 1;
            }
        });
        if (best !== current) {
            current = best;
            changed();
        }
        if (document.activeElement !== pageInput) {
            pageInput.value = current;
        }
    }

    function watchViewed(entries) {
        const viewport = scroller.clientHeight;
        entries.forEach(function (entry) {
            const n = +entry.target.dataset.page;
            const needed = Math.min(entry.boundingClientRect.height, viewport) * VIEW_RATIO;
            if (entry.isIntersecting && entry.intersectionRect.height >= needed) {
                if (!dwell[n]) {
                    dwell[n] = setTimeout(function () { markViewed(n); }, DWELL_MS);
                }
            } else if (dwell[n]) {
                clearTimeout(dwell[n]);
                delete dwell[n];
            }
        });
    }

    function start(doc) {
        pdf = doc;
        const count = doc.numPages;
        viewed = (box.dataset.pages || '').length === count ? box.dataset.pages : '0'.repeat(count);
        $('count').textContent = count;
        pageInput.max = count;

        doc.getPage(1).then(function (first) {
            const base = first.getViewport({scale: 1});
            baseW = base.width;
            baseH = base.height;
            scroller.innerHTML = '';
            for (let i = 1; i <= count; i++) {
                const sheet = document.createElement('div');
                sheet.className = 'og-pdf__sheet';
                sheet.dataset.page = i;
                scroller.appendChild(sheet);
                sheets.push(sheet);
            }
            layout();

            near = new IntersectionObserver(function (entries) {
                entries.forEach(function (entry) {
                    if (entry.isIntersecting) {
                        render(entry.target);
                    }
                });
            }, {root: scroller, rootMargin: '150% 0px'});
            const thresholds = [];
            for (let t = 0; t <= 1; t += 0.05) {
                thresholds.push(t);
            }
            const seen = new IntersectionObserver(watchViewed, {root: scroller, threshold: thresholds});
            sheets.forEach(function (sheet) {
                near.observe(sheet);
                seen.observe(sheet);
            });

            scroller.addEventListener('scroll', updateCurrent, {passive: true});
            let resizeTimer = null;
            window.addEventListener('resize', function () {
                clearTimeout(resizeTimer);
                resizeTimer = setTimeout(function () { setZoom(zoom); }, 200);
            });

            showProgress();
            const last = Math.max(1, Math.min(count, parseInt(box.dataset.lastPage, 10) || 1));
            requestAnimationFrame(function () {
                goTo(last, false);
                updateCurrent();
            });
        });
    }

    function setZoom(z) {
        const keep = current;
        zoom = Math.max(0.5, Math.min(3, Math.round(z * 100) / 100));
        $('zoom').textContent = Math.round(zoom * 100) + '%';
        layout();
        goTo(keep, false);
        // layout() cleared every page; pages already near the screen never "enter" again, so re-observe them to
        // get a fresh callback and render them at the new size
        if (near) {
            sheets.forEach(function (sheet) {
                near.unobserve(sheet);
                near.observe(sheet);
            });
        }
    }

    // ---- controls ----------------------------------------------------------------------------------------------
    $('prev').addEventListener('click', function () { goTo(current - 1, true); });
    $('next').addEventListener('click', function () { goTo(current + 1, true); });
    $('zoom-in').addEventListener('click', function () { setZoom(zoom + 0.25); });
    $('zoom-out').addEventListener('click', function () { setZoom(zoom - 0.25); });
    pageInput.addEventListener('change', function () { goTo(parseInt(pageInput.value, 10) || 1, true); });

    pdfjsLib.GlobalWorkerOptions.workerSrc = box.dataset.worker;
    // PDF.js 4.2.67+ fixes CVE-2024-4367; eval stays off as defence in depth (fonts are drawn without it)
    pdfjsLib.getDocument({url: box.dataset.src, isEvalSupported: false}).promise.then(start, function () {
        ogPdfFailed(box);
    });
}

// PDF.js 4 is an ES module: import it here, so this file stays a plain script (Util::get_js)
function ogPdfLoad() {
    const box = document.getElementById('og-pdf');
    if (!box) {
        return;
    }
    import(new URL(box.dataset.lib, document.baseURI).href)
        .then(function (pdfjsLib) { ogPdfInit(box, pdfjsLib); })
        .catch(function () { ogPdfFailed(box); });
}
// the script is loaded in the page head, before the viewer markup
if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', ogPdfLoad);
} else {
    ogPdfLoad();
}
