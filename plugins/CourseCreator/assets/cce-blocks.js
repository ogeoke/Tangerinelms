// Course Creator lesson editor, part 2: the formatted-text field and what each kind of block shows to be edited.
// A block is a plain object (the same fields the server keeps); each editor below changes that object and says so by calling ctx.changed().
(function (w) {
    'use strict';
    var CCE = w.CCE;
    if (!CCE) return;
    var el = CCE.el;
    var tr = CCE.tr;
    var limits = CCE.cfg.limits || {};

    // ---- the words the server uses for what a block still needs (it sends them in English)
    var REASONS = [
        tr('It has no text.'), tr('It has no items.'), tr('It needs a label and an address (http or https).'), tr('No picture has been added.'), tr('No video has been uploaded.'),
        tr('Paste a YouTube or Vimeo link.'), tr('No file has been added.'), tr('It has no cards.'), tr('It has no question.'), tr('It needs at least two answers, one of them correct.')
    ];
    CCE.reason = function (english) { return tr(english); };
    CCE.reasons = REASONS;

    // ---- formatted text: bold, italic, underline and links, in a field that grows with its text
    // Only these tags are kept when text is put in the field (the server rebuilds it again before it is saved)
    function clean(html) {
        var doc = new DOMParser().parseFromString('<div id="r">' + (html || '') + '</div>', 'text/html');
        function walk(node) {
            var out = '';
            node.childNodes.forEach(function (n) {
                if (n.nodeType === 3) { out += n.nodeValue.replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;'); return; }
                if (n.nodeType !== 1) return;
                var tag = n.nodeName.toLowerCase();
                if (['script', 'style', 'template', 'noscript', 'iframe', 'object', 'embed', 'svg', 'math'].indexOf(tag) !== -1) return;
                var inner = walk(n);
                if (tag === 'strong' || tag === 'b') out += inner ? '<strong>' + inner + '</strong>' : '';
                else if (tag === 'em' || tag === 'i') out += inner ? '<em>' + inner + '</em>' : '';
                else if (tag === 'u') out += inner ? '<u>' + inner + '</u>' : '';
                else if (tag === 'br') out += '<br>';
                else if (tag === 'a') {
                    var href = CCE.safeUrl(n.getAttribute('href'));
                    out += href && inner ? '<a href="' + href.replace(/&/g, '&amp;').replace(/"/g, '&quot;') + '">' + inner + '</a>' : inner;
                } else if (['div', 'p', 'li', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6'].indexOf(tag) !== -1) out += (inner ? '<br>' + inner + '<br>' : '');
                else out += inner;
            });
            return out;
        }
        return walk(doc.getElementById('r')).replace(/^(<br>)+|(<br>)+$/g, '');
    }
    CCE.cleanHtml = clean;
    CCE.safeUrl = function (url) {
        url = (url || '').trim();
        if (!url || url.length > 500 || /[\s"<>\\]/.test(url)) return '';
        return /^(https?:\/\/[^\s\/?#]+|mailto:|tel:)/i.test(url) ? url : '';
    };

    var toolbar = null;
    var activeRich = null;
    function ensureToolbar() {
        if (toolbar) return toolbar;
        var linkInput = el('input', {type: 'url', class: 'ccx-linkinput', placeholder: 'https://', 'aria-label': tr('Address of the link')});
        var linkRow = el('div', {class: 'ccx-linkrow', hidden: true}, [linkInput,
            el('button', {type: 'button', class: 'ccx-mini', text: tr('Add link'), onclick: function () {
                var url = CCE.safeUrl(linkInput.value);
                if (!url) { linkInput.classList.add('is-bad'); return; }
                linkInput.classList.remove('is-bad');
                if (activeRich) { activeRich.focus(); restoreSelection(); document.execCommand('createLink', false, url); activeRich.dispatchEvent(new Event('input', {bubbles: true})); }
                linkRow.hidden = true; linkInput.value = '';
            }})]);
        var saved = null;
        function save() { var s = w.getSelection(); saved = s && s.rangeCount ? s.getRangeAt(0).cloneRange() : null; }
        function restoreSelection() { if (saved) { var s = w.getSelection(); s.removeAllRanges(); s.addRange(saved); } }
        function cmd(name) {
            return function () { if (!activeRich) return; activeRich.focus(); document.execCommand(name, false, null); activeRich.dispatchEvent(new Event('input', {bubbles: true})); };
        }
        var bar = el('div', {class: 'ccx-ftoolbar', role: 'toolbar', 'aria-label': tr('Text formatting'), hidden: true}, [
            el('div', {class: 'ccx-ftools'}, [
                CCE.iconButton('bold', tr('Bold'), cmd('bold')), CCE.iconButton('italic', tr('Italic'), cmd('italic')), CCE.iconButton('underline', tr('Underline'), cmd('underline')),
                CCE.iconButton('link', tr('Link'), function () { save(); linkRow.hidden = !linkRow.hidden; if (!linkRow.hidden) linkInput.focus(); }),
                CCE.iconButton('eraser', tr('Remove formatting'), function () { if (!activeRich) return; activeRich.focus(); document.execCommand('removeFormat'); document.execCommand('unlink'); activeRich.dispatchEvent(new Event('input', {bubbles: true})); })
            ]), linkRow
        ]);
        bar.addEventListener('mousedown', function (e) { if (e.target.tagName !== 'INPUT') e.preventDefault(); });
        CCE.root.appendChild(bar);
        toolbar = bar;
        return bar;
    }
    function placeToolbar(field) {
        var bar = ensureToolbar();
        var host = CCE.root.getBoundingClientRect();
        var r = field.getBoundingClientRect();
        bar.hidden = false;
        var top = r.top - host.top - bar.offsetHeight - 6;
        bar.style.top = Math.max(4, top) + 'px';
        bar.style.left = Math.max(4, Math.min(r.left - host.left, host.width - bar.offsetWidth - 4)) + 'px';
    }
    document.addEventListener('focusin', function (e) {
        if (e.target && e.target.classList && e.target.classList.contains('ccx-rich')) { activeRich = e.target; placeToolbar(e.target); }
        else if (toolbar && !toolbar.contains(e.target)) { toolbar.hidden = true; activeRich = null; }
    });
    document.addEventListener('scroll', function () { if (activeRich && toolbar && !toolbar.hidden) placeToolbar(activeRich); }, true);

    // rich(html, onChange, {label, placeholder, onEnter, small}) -> the field
    CCE.rich = function (html, onChange, opts) {
        opts = opts || {};
        var f = el('div', {class: 'ccx-rich' + (opts.small ? ' is-small' : ''), contenteditable: 'true', role: 'textbox', 'aria-multiline': 'true', 'aria-label': opts.label || tr('Text'), 'data-placeholder': opts.placeholder || tr('Write here…'), spellcheck: 'true'});
        f.innerHTML = clean(html);
        f.addEventListener('input', function () { onChange(f.innerHTML); });
        f.addEventListener('paste', function (e) {
            e.preventDefault();
            var text = (e.clipboardData || w.clipboardData).getData('text/plain');
            document.execCommand('insertText', false, text);
        });
        f.addEventListener('keydown', function (e) {
            if (e.key === 'Enter') {
                e.preventDefault();
                if (opts.onEnter && !e.shiftKey) opts.onEnter(f); else document.execCommand('insertLineBreak');
            } else if (e.key === 'Backspace' && opts.onBackspaceEmpty && f.textContent === '') { e.preventDefault(); opts.onBackspaceEmpty(f); }
        });
        return f;
    };

    // ---- the parts the block editors are made of
    function field(label, input, hint) {
        return el('label', {class: 'ccx-field'}, [el('span', {class: 'ccx-label', text: label}), input, hint ? el('span', {class: 'ccx-hint', text: hint}) : null]);
    }
    function textInput(value, onChange, opts) {
        opts = opts || {};
        var i = el('input', {type: opts.type || 'text', class: 'ccx-input' + (opts.big ? ' is-big' : ''), value: value || '', maxlength: opts.max || 200, placeholder: opts.placeholder || '', 'aria-label': opts.label || ''});
        i.addEventListener('input', function () { onChange(i.value); });
        return i;
    }
    function select(value, options, onChange, label) {
        var s = el('select', {class: 'ccx-select', 'aria-label': label || ''}, options.map(function (o) { return el('option', {value: o[0], text: o[1], selected: String(o[0]) === String(value)}); }));
        s.addEventListener('change', function () { onChange(s.value); });
        return s;
    }
    function button(label, onclick, extra) {
        return el('button', {type: 'button', class: 'ccx-btn' + (extra ? ' ' + extra : ''), onclick: onclick, text: label});
    }
    CCE.ui = {field: field, textInput: textInput, select: select, button: button};

    // ---- uploads into a block
    var KIND_HINT = {image: 'png,jpg,jpeg,webp', video: 'mp4,webm', file: ''};
    function checkFile(kind, file) {
        var ext = (file.name.split('.').pop() || '').toLowerCase();
        if (kind === 'image' && limits.image_bytes && file.size > limits.image_bytes) return tr('The picture must be a file of up to {n} MB.', {'{n}': Math.round(limits.image_bytes / 1000000)});
        if (kind === 'image' && !/^(png|jpe?g|webp)$/.test(ext)) return tr('Only PNG, JPEG or WebP pictures can be used.');
        if (kind === 'video' && !/^(mp4|m4v|webm)$/.test(ext)) return tr('Only MP4 and WebM videos can be uploaded.');
        if (kind === 'video' && limits.video_bytes && file.size > limits.video_bytes) return tr('The video is larger than {n} MB, the most that can be uploaded.', {'{n}': Math.round(limits.video_bytes / 1048576)});
        if (kind === 'file' && limits.file_bytes && file.size > limits.file_bytes) return tr('The file is larger than {n} MB.', {'{n}': Math.round(limits.file_bytes / 1048576)});
        return '';
    }
    CCE.classify = function (file) {
        var ext = (file.name.split('.').pop() || '').toLowerCase();
        if (/^image\//.test(file.type) || /^(png|jpe?g|webp)$/.test(ext)) return 'image';
        if (/^video\//.test(file.type) || /^(mp4|m4v|webm)$/.test(ext)) return 'video';
        return 'file';
    };
    // Sends a file into a lesson; ui = {progress(done, total), error(message)}; resolves with the media row the server made
    CCE.upload = function (lid, kind, file, ui) {
        var bad = checkFile(kind, file);
        if (bad) { ui.error(bad); return Promise.reject(new Error(bad)); }
        var progress = function (done, total) { ui.progress(done, total); };
        return CCE.send('editorupload', {lid: lid, kind: kind, file: file}, progress).then(function (json) {
            var lesson = CCE.S.lessons[lid];
            var row = json.media;
            if (lesson) {
                lesson.media = lesson.media || {image: [], video: [], file: []};
                lesson.media[kind].push(kind === 'image' ? {key: row.key, alt: ''} : {key: row.key, name: row.name, size: row.size, ext: row.ext});
            }
            return row;
        }).catch(function (err) { CCE.lockOnConflict(err); ui.error(err.message); throw err; });
    };
    function dropzone(kind, accept, labels, onFile) {
        var input = el('input', {type: 'file', accept: accept, class: 'ccx-hidden', 'aria-label': labels.browse});
        input.addEventListener('change', function () { if (input.files && input.files[0]) onFile(input.files[0]); input.value = ''; });
        var zone = el('div', {class: 'ccx-drop', tabindex: '0', role: 'button', 'aria-label': labels.browse}, [
            CCE.icon(kind === 'file' ? 'file' : kind, 28), el('strong', {text: labels.title}), el('span', {text: labels.hint})
        ]);
        zone.addEventListener('click', function () { input.click(); });
        zone.addEventListener('keydown', function (e) { if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); input.click(); } });
        zone.addEventListener('dragover', function (e) { if (e.dataTransfer && Array.prototype.indexOf.call(e.dataTransfer.types || [], 'Files') !== -1) { e.preventDefault(); e.stopPropagation(); zone.classList.add('is-over'); } });
        zone.addEventListener('dragleave', function () { zone.classList.remove('is-over'); });
        zone.addEventListener('drop', function (e) {
            zone.classList.remove('is-over');
            if (e.dataTransfer && e.dataTransfer.files && e.dataTransfer.files[0]) { e.preventDefault(); e.stopPropagation(); onFile(e.dataTransfer.files[0]); }
        });
        return el('div', {}, [zone, input]);
    }
    function progressBar() {
        var bar = el('div', {class: 'ccx-bar'});
        var box = el('div', {class: 'ccx-progress', hidden: true, role: 'progressbar', 'aria-valuemin': '0', 'aria-valuemax': '100'}, [bar, el('span', {class: 'ccx-progress-text'})]);
        box.set = function (done, total) {
            box.hidden = false;
            var pct = total ? Math.round(done * 100 / total) : 0;
            bar.style.width = pct + '%';
            box.setAttribute('aria-valuenow', pct);
            box.lastChild.textContent = pct >= 100 ? tr('Saving…') : (CCE.bytes(done) + ' / ' + CCE.bytes(total) + ' (' + pct + '%)');
        };
        box.done = function () { box.hidden = true; };
        return box;
    }
    function errorLine() {
        var e = el('p', {class: 'ccx-error', role: 'alert', hidden: true});
        e.show = function (m) { e.textContent = m; e.hidden = !m; };
        return e;
    }
    // the pictures, videos or files this lesson already has, to use again
    function library(kind, b, ctx, current) {
        var rows = ((CCE.S.lessons[ctx.lid] || {}).media || {})[kind] || [];
        var used = {};
        ctx.lesson().blocks.forEach(function (x) { if (x.key && x !== b) used[x.key] = true; });
        var others = rows.filter(function (r) { return r.key !== current; });
        if (!others.length) return null;
        return el('div', {class: 'ccx-library'}, [el('span', {class: 'ccx-label', text: kind === 'image' ? tr('Use a picture you already added') : (kind === 'video' ? tr('Use a video you already added') : tr('Use a file you already added'))}),
            el('div', {class: 'ccx-library-row'}, others.map(function (r) {
                var inner = kind === 'image' ? el('img', {src: CCE.mediaUrl('image', r.key), alt: r.alt || '', loading: 'lazy'}) : el('span', {text: r.name || r.key});
                return el('button', {type: 'button', class: 'ccx-thumb', title: tr('Use this'), onclick: function () {
                    b.key = r.key;
                    if (kind === 'file') b.name = r.name || '';
                    ctx.changed(); ctx.rerender();
                }}, [inner]);
            }))]);
    }

    // ---- the editors, one for each kind of block
    var T = CCE.types = {};
    function imagePart(b, ctx) {
        var err = errorLine();
        var bar = progressBar();
        var preview = null;
        function send(file) {
            err.show('');
            preview = URL.createObjectURL(file);
            ctx.node.querySelectorAll('.ccx-imgprev').forEach(function (n) { n.src = preview; });
            CCE.upload(ctx.lid, 'image', file, {progress: bar.set, error: function (m) { bar.done(); err.show(m); }}).then(function (row) {
                bar.done(); b.key = row.key; ctx.changed(); ctx.rerender();
            }).catch(function () {});
        }
        var holder = el('div', {class: 'ccx-media'});
        if (b.key) {
            holder.appendChild(el('img', {class: 'ccx-imgprev', src: CCE.mediaUrl('image', b.key), alt: b.alt || ''}));
            holder.appendChild(dropzone('image', 'image/png,image/jpeg,image/webp', {title: tr('Replace the picture'), hint: tr('Drop a file here or choose one'), browse: tr('Choose a picture to replace this one')}, send));
        } else {
            holder.appendChild(dropzone('image', 'image/png,image/jpeg,image/webp', {title: tr('Add a picture'), hint: tr('Drop a file here or choose one (PNG, JPEG or WebP)'), browse: tr('Choose a picture')}, send));
        }
        return [holder, bar, err, library('image', b, ctx, b.key)];
    }
    T.heading = {label: tr('Heading'), icon: 'heading', group: 'text', make: function () { return {type: 'heading', text: '', level: 2}; },
        edit: function (b, ctx) { return [el('div', {class: 'ccx-row'}, [textInput(b.text, function (v) { b.text = v; ctx.changed(); }, {big: true, max: 160, placeholder: tr('Heading'), label: tr('Heading')}),
            select(b.level, [[2, tr('Large')], [3, tr('Small')]], function (v) { b.level = parseInt(v, 10); ctx.changed(); }, tr('Size of the heading'))])]; }};
    T.text = {label: tr('Text'), icon: 'text', group: 'text', make: function () { return {type: 'text', html: ''}; },
        edit: function (b, ctx) { return [CCE.rich(b.html, function (v) { b.html = v; ctx.changed(); }, {label: tr('Text'), placeholder: tr('Write your text here…')})]; }};
    T.list = {label: tr('List'), icon: 'list', group: 'text', make: function () { return {type: 'list', style: 'bullet', items: ['']}; },
        edit: function (b, ctx) {
            var holder = el('div', {class: 'ccx-items'});
            function draw(focus) {
                holder.textContent = '';
                b.items.forEach(function (item, i) {
                    var r = CCE.rich(item, function (v) { b.items[i] = v; ctx.changed(); }, {small: true, label: tr('List item {n}', {'{n}': i + 1}), placeholder: tr('Item'), onEnter: function () {
                        if (b.items.length >= 20) return;
                        b.items.splice(i + 1, 0, ''); ctx.changed(); draw(i + 1);
                    }, onBackspaceEmpty: function () { if (b.items.length > 1) { b.items.splice(i, 1); ctx.changed(); draw(Math.max(0, i - 1)); } }});
                    holder.appendChild(el('div', {class: 'ccx-listrow'}, [el('span', {class: 'ccx-bullet', text: b.style === 'number' ? (i + 1) + '.' : '•'}), r, CCE.iconButton('x', tr('Remove this item'), function () { if (b.items.length > 1) { b.items.splice(i, 1); } else { b.items[0] = ''; } ctx.changed(); draw(); })]));
                    if (focus === i) setTimeout(function () { r.focus(); }, 0);
                });
            }
            draw();
            return [el('div', {class: 'ccx-row'}, [select(b.style, [['bullet', tr('Bullets')], ['number', tr('Numbers')]], function (v) { b.style = v; ctx.changed(); draw(); }, tr('Kind of list'))]), holder,
                button(tr('Add item'), function () { if (b.items.length < 20) { b.items.push(''); ctx.changed(); draw(b.items.length - 1); } }, 'is-quiet')];
        }};
    T.quote = {label: tr('Quote'), icon: 'quote', group: 'text', make: function () { return {type: 'quote', html: '', cite: ''}; },
        edit: function (b, ctx) { return [CCE.rich(b.html, function (v) { b.html = v; ctx.changed(); }, {label: tr('Quote'), placeholder: tr('The quote')}), field(tr('Who said it (optional)'), textInput(b.cite, function (v) { b.cite = v; ctx.changed(); }, {max: 120}))]; }};
    T.divider = {label: tr('Divider'), icon: 'divider', group: 'layout', make: function () { return {type: 'divider'}; },
        edit: function () { return [el('hr', {class: 'ccx-hr'}), el('p', {class: 'ccx-hint', text: tr('A line that separates two parts of the lesson.')})]; }};
    T.callout = {label: tr('Callout'), icon: 'callout', group: 'layout', make: function () { return {type: 'callout', tone: 'info', html: ''}; },
        edit: function (b, ctx) {
            var box = el('div', {class: 'ccx-calloutbox tone-' + b.tone});
            box.appendChild(CCE.rich(b.html, function (v) { b.html = v; ctx.changed(); }, {label: tr('Callout'), placeholder: tr('A tip, a warning or something to remember')}));
            return [el('div', {class: 'ccx-row'}, [select(b.tone, [['info', tr('Information')], ['tip', tr('Tip')], ['warning', tr('Warning')], ['success', tr('Success')]], function (v) { b.tone = v; box.className = 'ccx-calloutbox tone-' + v; ctx.changed(); }, tr('Kind of callout'))]), box];
        }};
    T.button = {label: tr('Button'), icon: 'button', group: 'layout', make: function () { return {type: 'button', label: '', url: ''}; },
        edit: function (b, ctx) {
            var warn = el('p', {class: 'ccx-hint'});
            function check() { warn.textContent = b.url && !CCE.safeUrl(b.url) ? tr('The address must start with http:// or https://') : tr('The button opens in a new tab.'); warn.classList.toggle('is-bad', !!(b.url && !CCE.safeUrl(b.url))); }
            check();
            return [el('div', {class: 'ccx-grid2'}, [field(tr('Text on the button'), textInput(b.label, function (v) { b.label = v; ctx.changed(); }, {max: 60, placeholder: tr('Read more')})),
                field(tr('Where it goes'), textInput(b.url, function (v) { b.url = v; check(); ctx.changed(); }, {type: 'url', max: 500, placeholder: 'https://'}))]), warn];
        }};
    T.image = {label: tr('Image'), icon: 'image', group: 'media', make: function () { return {type: 'image', key: '', alt: '', caption: '', size: 'full'}; },
        edit: function (b, ctx) {
            return imagePart(b, ctx).concat([el('div', {class: 'ccx-grid2'}, [field(tr('Text for people who cannot see it (alt text)'), textInput(b.alt, function (v) { b.alt = v; ctx.changed(); }, {max: 200})),
                field(tr('Caption (optional)'), textInput(b.caption, function (v) { b.caption = v; ctx.changed(); }, {max: 200}))]),
                el('div', {class: 'ccx-row'}, [select(b.size, [['full', tr('Full width')], ['wide', tr('Wide')], ['medium', tr('Medium')], ['small', tr('Small')]], function (v) { b.size = v; ctx.changed(); }, tr('Size of the picture'))])]);
        }};
    T.imagetext = {label: tr('Image and text'), icon: 'imagetext', group: 'media', make: function () { return {type: 'imagetext', key: '', alt: '', side: 'left', html: ''}; },
        edit: function (b, ctx) {
            return imagePart(b, ctx).concat([field(tr('Text for people who cannot see it (alt text)'), textInput(b.alt, function (v) { b.alt = v; ctx.changed(); }, {max: 200})),
                el('div', {class: 'ccx-row'}, [select(b.side, [['left', tr('Picture on the left')], ['right', tr('Picture on the right')]], function (v) { b.side = v; ctx.changed(); }, tr('Where the picture is'))]),
                CCE.rich(b.html, function (v) { b.html = v; ctx.changed(); }, {label: tr('Text beside the picture'), placeholder: tr('The text beside the picture')})]);
        }};
    function youtubeFrom(b) {
        if (b.provider === 'youtube' && b.vid) return 'https://www.youtube.com/watch?v=' + b.vid;
        if (b.provider === 'vimeo' && b.vid) return 'https://vimeo.com/' + b.vid;
        return b.url || '';
    }
    function videoLink(url) {
        var m;
        url = (url || '').trim();
        if ((m = url.match(/^(?:https?:\/\/)?(?:www\.|m\.)?(?:youtube\.com\/(?:embed|shorts|live|v)\/|youtu\.be\/)([A-Za-z0-9_-]{11})(?:[/?#&]|$)/i))) return {provider: 'youtube', vid: m[1]};
        if ((m = url.match(/^(?:https?:\/\/)?(?:www\.|m\.)?youtube(?:-nocookie)?\.com\/watch\?(?:[^#]*&)?v=([A-Za-z0-9_-]{11})(?:[&#]|$)/i))) return {provider: 'youtube', vid: m[1]};
        if ((m = url.match(/^(?:https?:\/\/)?(?:www\.)?youtube-nocookie\.com\/embed\/([A-Za-z0-9_-]{11})(?:[/?#]|$)/i))) return {provider: 'youtube', vid: m[1]};
        if ((m = url.match(/^(?:https?:\/\/)?(?:www\.)?(?:vimeo\.com\/(?:channels\/[^/]+\/|groups\/[^/]+\/videos\/|video\/)?|player\.vimeo\.com\/video\/)(\d{6,12})(?:[/?#]|$)/i))) return {provider: 'vimeo', vid: m[1]};
        return null;
    }
    T.video = {label: tr('Video'), icon: 'video', group: 'media', make: function () { return {type: 'video', source: 'upload', key: '', url: '', title: '', caption: ''}; },
        edit: function (b, ctx) {
            if (b.source === 'link' && !b.url) b.url = youtubeFrom(b);
            var body = el('div', {class: 'ccx-videobody'});
            var err = errorLine();
            var bar = progressBar();
            function tabs() {
                return el('div', {class: 'ccx-seg', role: 'tablist'}, [['upload', tr('Upload a video')], ['link', tr('YouTube or Vimeo link')]].map(function (t) {
                    return el('button', {type: 'button', role: 'tab', 'aria-selected': b.source === t[0] ? 'true' : 'false', class: 'ccx-segbtn' + (b.source === t[0] ? ' is-on' : ''), text: t[1], onclick: function () { b.source = t[0]; ctx.changed(); ctx.rerender(); }});
                }));
            }
            function send(file) {
                err.show('');
                CCE.upload(ctx.lid, 'video', file, {progress: bar.set, error: function (m) { bar.done(); err.show(m); }}).then(function (row) {
                    bar.done(); b.key = row.key; b.title = b.title || row.name; ctx.changed(); ctx.rerender();
                }).catch(function () {});
            }
            if (b.source === 'link') {
                var note = el('p', {class: 'ccx-hint'});
                var show = function () {
                    var l = videoLink(b.url);
                    note.textContent = !b.url ? tr('Paste the address of a YouTube or Vimeo video.') : (l ? (l.provider === 'youtube' ? tr('YouTube video found.') : tr('Vimeo video found.')) : tr('This is not a YouTube or Vimeo address.'));
                    note.classList.toggle('is-bad', !!b.url && !l);
                };
                show();
                body.appendChild(field(tr('Video address'), textInput(b.url, function (v) { b.url = v; show(); ctx.changed(); }, {type: 'url', max: 300, placeholder: 'https://www.youtube.com/watch?v=…'})));
                body.appendChild(note);
            } else if (b.key) {
                var row = ((CCE.S.lessons[ctx.lid] || {}).media || {}).video || [];
                var info = row.filter(function (r) { return r.key === b.key; })[0];
                body.appendChild(el('video', {class: 'ccx-videoprev', controls: true, preload: 'metadata', src: CCE.mediaUrl('video', b.key)}));
                if (info) body.appendChild(el('p', {class: 'ccx-hint', text: info.name + ' · ' + CCE.bytes(info.size || 0)}));
                body.appendChild(dropzone('video', 'video/mp4,video/webm,.mp4,.m4v,.webm', {title: tr('Replace the video'), hint: tr('Drop a file here or choose one'), browse: tr('Choose a video to replace this one')}, send));
            } else {
                body.appendChild(dropzone('video', 'video/mp4,video/webm,.mp4,.m4v,.webm', {title: tr('Add a video'), hint: tr('Drop a file here or choose one (MP4 or WebM, up to {n} MB)', {'{n}': Math.round((limits.video_bytes || 0) / 1048576)}), browse: tr('Choose a video')}, send));
                if (limits.video_server_limit && limits.video_server_limit < 200 * 1048576 && limits.video_bytes >= limits.video_server_limit) body.appendChild(el('p', {class: 'ccx-hint', text: tr('This server accepts uploads of up to {n} MB.', {'{n}': Math.round(limits.video_server_limit / 1048576)})}));
            }
            return [tabs(), body, bar, err, b.source === 'upload' ? library('video', b, ctx, b.key) : null,
                el('div', {class: 'ccx-grid2'}, [field(tr('Title (read out by screen readers)'), textInput(b.title, function (v) { b.title = v; ctx.changed(); }, {max: 120})), field(tr('Caption (optional)'), textInput(b.caption, function (v) { b.caption = v; ctx.changed(); }, {max: 200}))])];
        }};
    T.file = {label: tr('File to download'), icon: 'file', group: 'media', make: function () { return {type: 'file', key: '', name: ''}; },
        edit: function (b, ctx) {
            var err = errorLine();
            var bar = progressBar();
            var rows = ((CCE.S.lessons[ctx.lid] || {}).media || {}).file || [];
            var info = rows.filter(function (r) { return r.key === b.key; })[0];
            function send(file) {
                err.show('');
                CCE.upload(ctx.lid, 'file', file, {progress: bar.set, error: function (m) { bar.done(); err.show(m); }}).then(function (row) {
                    bar.done(); b.key = row.key; b.name = b.name || row.name; ctx.changed(); ctx.rerender();
                }).catch(function () {});
            }
            var parts = [];
            if (b.key) parts.push(el('p', {class: 'ccx-filechip'}, [CCE.icon('file', 18), el('span', {text: (info ? info.name + '.' + info.ext + ' · ' + CCE.bytes(info.size || 0) : tr('File added'))})]));
            parts.push(dropzone('file', '.pdf,.docx,.xlsx,.pptx,.odt,.ods,.odp,.txt,.csv,.rtf', {title: b.key ? tr('Replace the file') : tr('Add a file'), hint: tr('Drop a file here or choose one. Allowed: {kinds}, up to {n} MB.', {'{kinds}': limits.file_kinds || '', '{n}': Math.round((limits.file_bytes || 0) / 1048576)}), browse: tr('Choose a file')}, send));
            parts.push(bar, err, library('file', b, ctx, b.key), field(tr('Name learners see'), textInput(b.name, function (v) { b.name = v; ctx.changed(); }, {max: 80})));
            parts.push(el('p', {class: 'ccx-hint', text: tr('Learners download the file from the course, right after this lesson. In a SCORM package only PDF files are included.')}));
            return parts;
        }};
    T.columns = {label: tr('Columns'), icon: 'columns', group: 'layout', make: function () { return {type: 'columns', count: 2, cols: ['', '']}; },
        edit: function (b, ctx) {
            var holder = el('div', {class: 'ccx-cols cols-' + b.count});
            function draw() {
                holder.className = 'ccx-cols cols-' + b.count;
                holder.textContent = '';
                while (b.cols.length < b.count) b.cols.push('');
                for (var i = 0; i < b.count; i++) (function (i) { holder.appendChild(CCE.rich(b.cols[i], function (v) { b.cols[i] = v; ctx.changed(); }, {label: tr('Column {n}', {'{n}': i + 1}), placeholder: tr('Column {n}', {'{n}': i + 1})})); }(i));
            }
            draw();
            return [el('div', {class: 'ccx-row'}, [select(b.count, [[2, tr('Two columns')], [3, tr('Three columns')]], function (v) { b.count = parseInt(v, 10); ctx.changed(); draw(); }, tr('Number of columns'))]), holder];
        }};
    // accordion, tabs and steps share one editor: a list of items, each with a title and a text
    function itemsEditor(max, titleLabel, addLabel) {
        return function (b, ctx) {
            var holder = el('div', {class: 'ccx-itemcards'});
            function draw(focus) {
                holder.textContent = '';
                b.items.forEach(function (item, i) {
                    var card = el('div', {class: 'ccx-itemcard'}, [
                        el('div', {class: 'ccx-itemhead'}, [el('strong', {text: (i + 1) + '.'}), textInput(item.title, function (v) { item.title = v; ctx.changed(); }, {max: 120, placeholder: titleLabel, label: titleLabel}),
                            CCE.iconButton('up', tr('Move up'), function () { if (i > 0) { b.items.splice(i - 1, 0, b.items.splice(i, 1)[0]); ctx.changed(); draw(i - 1); } }),
                            CCE.iconButton('down', tr('Move down'), function () { if (i < b.items.length - 1) { b.items.splice(i + 1, 0, b.items.splice(i, 1)[0]); ctx.changed(); draw(i + 1); } }),
                            CCE.iconButton('x', tr('Remove this item'), function () { b.items.splice(i, 1); ctx.changed(); draw(); })]),
                        CCE.rich(item.html, function (v) { item.html = v; ctx.changed(); }, {label: tr('Text of item {n}', {'{n}': i + 1}), placeholder: tr('Write here…')})
                    ]);
                    holder.appendChild(card);
                    if (focus === i) setTimeout(function () { var t = card.querySelector('input'); if (t) t.focus(); }, 0);
                });
            }
            draw();
            return [holder, button(addLabel, function () { if (b.items.length < max) { b.items.push({title: '', html: ''}); ctx.changed(); draw(b.items.length - 1); } }, 'is-quiet')];
        };
    }
    T.accordion = {label: tr('Accordion'), icon: 'accordion', group: 'interactive', make: function () { return {type: 'accordion', items: [{title: '', html: ''}, {title: '', html: ''}]}; }, edit: itemsEditor(12, tr('Heading of the section'), tr('Add a section'))};
    T.tabs = {label: tr('Tabs'), icon: 'tabs', group: 'interactive', make: function () { return {type: 'tabs', items: [{title: '', html: ''}, {title: '', html: ''}]}; }, edit: itemsEditor(8, tr('Name of the tab'), tr('Add a tab'))};
    T.steps = {label: tr('Process steps'), icon: 'steps', group: 'interactive', make: function () { return {type: 'steps', items: [{title: '', html: ''}, {title: '', html: ''}, {title: '', html: ''}]}; }, edit: itemsEditor(12, tr('Name of the step'), tr('Add a step'))};
    T.flipcards = {label: tr('Flip cards'), icon: 'flipcards', group: 'interactive', make: function () { return {type: 'flipcards', cards: [{front: '', back: ''}, {front: '', back: ''}]}; },
        edit: function (b, ctx) {
            var holder = el('div', {class: 'ccx-itemcards'});
            function draw() {
                holder.textContent = '';
                b.cards.forEach(function (c, i) {
                    holder.appendChild(el('div', {class: 'ccx-itemcard'}, [
                        el('div', {class: 'ccx-itemhead'}, [el('strong', {text: tr('Card {n}', {'{n}': i + 1})}), el('span', {class: 'ccx-grow'}),
                            CCE.iconButton('x', tr('Remove this card'), function () { b.cards.splice(i, 1); ctx.changed(); draw(); })]),
                        el('div', {class: 'ccx-grid2'}, [field(tr('Front'), CCE.rich(c.front, function (v) { c.front = v; ctx.changed(); }, {small: true, label: tr('Front of card {n}', {'{n}': i + 1}), placeholder: tr('The question or the term')})),
                            field(tr('Back'), CCE.rich(c.back, function (v) { c.back = v; ctx.changed(); }, {small: true, label: tr('Back of card {n}', {'{n}': i + 1}), placeholder: tr('The answer')}))])]));
                });
            }
            draw();
            return [holder, button(tr('Add a card'), function () { if (b.cards.length < 8) { b.cards.push({front: '', back: ''}); ctx.changed(); draw(); } }, 'is-quiet')];
        }};
    T.check = {label: tr('Knowledge check'), icon: 'check', group: 'interactive', make: function () { return {type: 'check', question: '', options: [{text: '', correct: true}, {text: '', correct: false}], explanation: ''}; },
        edit: function (b, ctx) {
            var holder = el('div', {class: 'ccx-options'});
            function draw(focus) {
                holder.textContent = '';
                b.options.forEach(function (o, i) {
                    var box = el('input', {type: 'checkbox', class: 'ccx-correct', 'aria-label': tr('This answer is correct'), checked: !!o.correct});
                    box.addEventListener('change', function () { o.correct = box.checked; ctx.changed(); });
                    var t = textInput(o.text, function (v) { o.text = v; ctx.changed(); }, {max: 200, placeholder: tr('Answer {n}', {'{n}': i + 1}), label: tr('Answer {n}', {'{n}': i + 1})});
                    holder.appendChild(el('div', {class: 'ccx-optrow'}, [el('label', {class: 'ccx-correctlabel', title: tr('This answer is correct')}, [box, el('span', {text: tr('Correct')})]), t, CCE.iconButton('x', tr('Remove this answer'), function () { b.options.splice(i, 1); ctx.changed(); draw(); })]));
                    if (focus === i) setTimeout(function () { t.focus(); }, 0);
                });
            }
            draw();
            return [field(tr('Question'), CCE.rich(b.question, function (v) { b.question = v; ctx.changed(); }, {small: true, label: tr('Question'), placeholder: tr('Ask the learner a question')})), holder,
                button(tr('Add an answer'), function () { if (b.options.length < 6) { b.options.push({text: '', correct: false}); ctx.changed(); draw(b.options.length - 1); } }, 'is-quiet'),
                field(tr('Explanation shown with the answer (optional)'), CCE.rich(b.explanation, function (v) { b.explanation = v; ctx.changed(); }, {small: true, label: tr('Explanation'), placeholder: tr('Why this is the answer')})),
                el('p', {class: 'ccx-hint', text: tr('A practice question: learners can try an answer and then show the correct one. It is not graded.')})];
        }};
    CCE.groups = [['text', tr('Text')], ['media', tr('Media')], ['interactive', tr('Interactive')], ['layout', tr('Layout')]];
    // normalise a block read from the server, so that every field the editor uses is there
    CCE.fill = function (b) {
        var t = T[b.type];
        if (!t) return null;
        var base = t.make();
        Object.keys(base).forEach(function (k) { if (b[k] === undefined || b[k] === null) b[k] = base[k]; });
        if (b.type === 'video' && b.source === 'link' && !b.url) b.url = youtubeFrom(b);
        if (b.type === 'list' && !b.items.length) b.items = [''];
        return b;
    };
}(window));
