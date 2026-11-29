// Settings > Main Options: the Appearance colors (picker, HEX/RGBA display) and the Logo & Favicon cards.
// Markup: SettingAdm::colorField() and SettingAdm::brandImageCard(). A color always posts as rgba(r,g,b,a) in its
// hidden option[...] input, whatever format is displayed; the server checks it again (SettingAdm::validColor).
(function () {
    'use strict';

    var FORMAT_KEY = 'settings.colorFormat';
    var RECENT_KEY = 'settings.recentColors';

    function store(key, value) {
        try {
            if (value === undefined) {
                return window.localStorage.getItem(key);
            }
            window.localStorage.setItem(key, value);
        } catch (e) {
            // private mode or blocked storage: the page works without it
        }
        return null;
    }

    // ---- color values -------------------------------------------------------------------------------

    // '#abc', 'abc', '#aabbcc', '#aabbccdd', 'rgb(1,2,3)', 'rgba(1,2,3,0.5)', 'rgba(1 2 3 / 50%)' -> {r,g,b,a}; anything else -> null
    function parseColor(value) {
        var v = String(value || '').trim(), m;
        if ((m = /^#?([0-9a-f]{3,4}|[0-9a-f]{6}|[0-9a-f]{8})$/i.exec(v))) {
            var h = m[1];
            if (h.length < 6) {
                h = h.replace(/./g, '$&$&');
            }
            return {
                r: parseInt(h.substr(0, 2), 16), g: parseInt(h.substr(2, 2), 16), b: parseInt(h.substr(4, 2), 16),
                a: h.length === 8 ? Math.round(parseInt(h.substr(6, 2), 16) / 255 * 100) / 100 : 1
            };
        }
        m = /^rgba?\(\s*(\d{1,3})\s*[,\s]\s*(\d{1,3})\s*[,\s]\s*(\d{1,3})\s*(?:[,/]\s*(\d*\.?\d+)(%?)\s*)?\)$/i.exec(v);
        if (!m) {
            return null;
        }
        var c = {r: +m[1], g: +m[2], b: +m[3], a: m[4] === undefined ? 1 : +m[4] / (m[5] ? 100 : 1)};
        return c.r > 255 || c.g > 255 || c.b > 255 || c.a > 1 ? null : c;
    }

    function round(a) {
        return Math.round(a * 100) / 100;
    }

    function toRgba(c) {
        return 'rgba(' + c.r + ',' + c.g + ',' + c.b + ',' + round(c.a) + ')';
    }

    function toHex(c) {
        var hex = function (n) { return (n < 16 ? '0' : '') + n.toString(16).toUpperCase(); };
        return '#' + hex(c.r) + hex(c.g) + hex(c.b) + (round(c.a) < 1 ? hex(Math.round(c.a * 255)) : '');
    }

    var format = store(FORMAT_KEY) === 'hex' ? 'hex' : 'rgba';

    function display(c) {
        return c ? (format === 'hex' ? toHex(c) : toRgba(c)) : '';
    }

    // ---- one color row ------------------------------------------------------------------------------

    var rows = [];

    function setupRow(el) {
        var row = {
            el: el,
            value: el.querySelector('[data-color-value]'),
            text: el.querySelector('.color-row__text'),
            swatch: el.querySelector('.color-row__swatch span'),
            alpha: el.querySelector('[data-color-alpha]'),
            error: el.querySelector('.color-row__error'),
            cssVar: el.getAttribute('data-css-var'),
            color: null,
            invalid: false
        };
        var saved = row.value.value.trim();
        row.color = parseColor(saved);
        if (saved !== '' && !row.color) {
            // a saved value that is not a color: show it as typed so it can be fixed
            row.text.value = saved;
            setInvalid(row, true);
        } else {
            row.value.value = row.color ? toRgba(row.color) : '';
            render(row);
        }

        row.text.addEventListener('input', function () {
            var v = row.text.value.trim(), c = parseColor(v);
            if (v !== '' && !c) {
                setInvalid(row, true);
                return;
            }
            apply(row, c, true);
        });
        row.text.addEventListener('change', function () {
            if (!row.invalid) {
                render(row);
            }
        });
        Array.prototype.forEach.call(el.querySelectorAll('[data-color-open]'), function (btn) {
            btn.addEventListener('click', function () { openPopover(row, btn); });
        });
        rows.push(row);
    }

    function setInvalid(row, invalid) {
        row.invalid = invalid;
        row.el.classList.toggle('is-invalid', invalid);
        row.text.setAttribute('aria-invalid', invalid ? 'true' : 'false');
        row.text.setCustomValidity(invalid ? 'Enter a HEX or RGBA color' : '');
        row.error.textContent = invalid ? 'Enter a HEX (#4CAF50) or RGBA (rgba(76,175,80,1)) color.' : '';
    }

    // keepText: the user is typing in the field, leave what they typed
    function apply(row, c, keepText) {
        row.color = c;
        row.value.value = c ? toRgba(c) : '';
        setInvalid(row, false);
        render(row, keepText);
    }

    function render(row, keepText) {
        var c = row.color;
        if (!keepText) {
            row.text.value = display(c);
        }
        // an inset shadow paints the color over the checkerboard, so transparency shows
        row.swatch.style.boxShadow = c ? 'inset 0 0 0 40px ' + toRgba(c) : '';
        row.alpha.textContent = c ? Math.round(c.a * 100) + '%' : '—';
        // live preview on this page; the saved value is what the rest of the site uses
        if (row.cssVar) {
            if (c) {
                document.documentElement.style.setProperty(row.cssVar, toRgba(c));
            } else {
                document.documentElement.style.removeProperty(row.cssVar);
            }
        }
    }

    // ---- HEX / RGBA switch --------------------------------------------------------------------------

    function setupFormatSwitch(section) {
        var title = section && section.querySelector('.ut-group-title');
        if (!title) {
            return;
        }
        var box = document.createElement('div');
        box.className = 'color-format';
        box.setAttribute('role', 'group');
        box.setAttribute('aria-label', 'Color format');
        box.innerHTML = '<span>Color format:</span><button type="button" data-format="hex">HEX</button><button type="button" data-format="rgba">RGBA</button>';
        var sync = function () {
            Array.prototype.forEach.call(box.querySelectorAll('button'), function (b) {
                b.setAttribute('aria-pressed', b.getAttribute('data-format') === format ? 'true' : 'false');
            });
        };
        box.addEventListener('click', function (event) {
            var b = event.target.closest('button[data-format]');
            if (!b) {
                return;
            }
            format = b.getAttribute('data-format');
            store(FORMAT_KEY, format);
            sync();
            // display only: the stored rgba() value and its alpha do not change
            rows.forEach(function (row) {
                if (!row.invalid) {
                    render(row);
                }
            });
            if (active) {
                syncPopover(true);
            }
        });
        sync();
        title.appendChild(box);
    }

    // ---- picker popover -----------------------------------------------------------------------------

    var pop, picker, active, opener, openedWith;

    function recent() {
        try {
            var list = JSON.parse(store(RECENT_KEY) || '[]');
            return Array.isArray(list) ? list.filter(parseColor).slice(0, 8) : [];
        } catch (e) {
            return [];
        }
    }

    function buildPopover() {
        pop = document.createElement('div');
        pop.className = 'color-pop';
        pop.setAttribute('role', 'dialog');
        pop.setAttribute('aria-label', 'Color picker');
        pop.tabIndex = -1;
        pop.hidden = true;
        pop.innerHTML =
            '<div class="color-pop__picker"></div>'
            + '<div class="color-pop__opacity">Opacity (alpha) <strong data-pop-alpha>100%</strong></div>'
            + '<div class="color-pop__inputs">'
            + '<label>HEX<input type="text" class="form-control" data-pop-hex autocomplete="off" spellcheck="false"></label>'
            + '<label>RGBA<input type="text" class="form-control" data-pop-rgba autocomplete="off" spellcheck="false"></label>'
            + '</div>'
            + '<div class="color-pop__recent-title">Recent colors</div>'
            + '<div class="color-pop__recent" data-pop-recent></div>'
            + '<div class="color-pop__foot">'
            + '<button type="button" class="color-pop__copy" data-pop-copy>Copy</button>'
            + '<span class="color-pop__copied" data-pop-copied role="status"></span>'
            + '<button type="button" class="color-pop__done" data-pop-done>Done</button>'
            + '</div>';
        document.body.appendChild(pop);

        if (window.iro && window.iro.ColorPicker) {
            picker = new window.iro.ColorPicker(pop.querySelector('.color-pop__picker'), {
                width: 228,
                color: '#ffffff',
                layoutDirection: 'vertical',
                layout: [
                    {component: window.iro.ui.Box},
                    {component: window.iro.ui.Slider, options: {sliderType: 'hue'}},
                    {component: window.iro.ui.Slider, options: {sliderType: 'alpha'}}
                ]
            });
            picker.on('input:change', function (color) {
                if (active) {
                    var c = color.rgba;
                    apply(active, {r: c.r, g: c.g, b: c.b, a: round(c.a)});
                    syncPopover(true);
                }
            });
        } else {
            // the library could not load (offline, blocked CDN): typing a value still works
            pop.querySelector('.color-pop__picker').hidden = true;
        }

        ['hex', 'rgba'].forEach(function (kind) {
            var input = pop.querySelector('[data-pop-' + kind + ']');
            input.addEventListener('input', function () {
                var c = parseColor(input.value);
                input.setAttribute('aria-invalid', c ? 'false' : 'true');
                if (c && active) {
                    apply(active, c);
                    syncPopover(false, input);
                }
            });
        });
        pop.querySelector('[data-pop-recent]').addEventListener('click', function (event) {
            var b = event.target.closest('button[data-color]');
            if (b && active) {
                apply(active, parseColor(b.getAttribute('data-color')));
                syncPopover(false);
            }
        });
        pop.querySelector('[data-pop-copy]').addEventListener('click', copyValue);
        pop.querySelector('[data-pop-done]').addEventListener('click', function () { closePopover(true); });
    }

    // fromPicker: the picker itself moved, do not set it back (it would fight the drag)
    function syncPopover(fromPicker, skipInput) {
        var c = active.color || {r: 255, g: 255, b: 255, a: 1};
        if (picker && !fromPicker) {
            picker.color.rgba = {r: c.r, g: c.g, b: c.b, a: c.a};
        }
        var hex = pop.querySelector('[data-pop-hex]'), rgba = pop.querySelector('[data-pop-rgba]');
        if (skipInput !== hex) {
            hex.value = active.color ? toHex(c) : '';
            hex.removeAttribute('aria-invalid');
        }
        if (skipInput !== rgba) {
            rgba.value = active.color ? toRgba(c) : '';
            rgba.removeAttribute('aria-invalid');
        }
        pop.querySelector('[data-pop-alpha]').textContent = Math.round(c.a * 100) + '%';
    }

    function renderRecent() {
        var box = pop.querySelector('[data-pop-recent]'), list = recent();
        box.innerHTML = '';
        list.forEach(function (value) {
            var b = document.createElement('button');
            b.type = 'button';
            b.setAttribute('data-color', value);
            b.setAttribute('aria-label', 'Use ' + value);
            b.title = value;
            b.innerHTML = '<span></span>';
            b.firstChild.style.boxShadow = 'inset 0 0 0 40px ' + value;
            box.appendChild(b);
        });
        if (!list.length) {
            box.innerHTML = '<em>None yet</em>';
        }
    }

    function openPopover(row, button) {
        if (!pop) {
            buildPopover();
        }
        if (active && active !== row) {
            closePopover(false);
        }
        active = row;
        opener = button;
        openedWith = row.value.value;
        if (row.invalid) {
            // start from the last valid color, not from what was mistyped
            apply(row, row.color);
        }
        renderRecent();
        pop.querySelector('[data-pop-copied]').textContent = '';
        pop.hidden = false;
        syncPopover(false);
        place();
        pop.focus();
    }

    function place() {
        if (!active || !opener) {
            return;
        }
        var r = opener.getBoundingClientRect(), w = pop.offsetWidth, h = pop.offsetHeight;
        var vw = document.documentElement.clientWidth, vh = window.innerHeight;
        var left = Math.min(Math.max(8, r.right - w), vw - w - 8);
        var top = r.bottom + 6;
        if (top + h > vh - 8 && r.top - h - 6 > 8) {
            top = r.top - h - 6;
        }
        pop.style.left = (left + window.scrollX) + 'px';
        pop.style.top = (Math.max(8, top) + window.scrollY) + 'px';
    }

    function closePopover(focusBack) {
        if (!active) {
            return;
        }
        if (active.value.value !== openedWith && active.value.value !== '') {
            var list = recent().filter(function (v) { return v !== active.value.value; });
            list.unshift(active.value.value);
            store(RECENT_KEY, JSON.stringify(list.slice(0, 8)));
        }
        pop.hidden = true;
        if (focusBack && opener) {
            opener.focus();
        }
        active = opener = null;
    }

    function copyValue() {
        var text = display(active && active.color), done = pop.querySelector('[data-pop-copied]');
        if (!text) {
            done.textContent = 'Nothing to copy';
            return;
        }
        var ok = function () { done.textContent = 'Copied ' + text; };
        if (navigator.clipboard && window.isSecureContext) {
            navigator.clipboard.writeText(text).then(ok, function () { done.textContent = 'Copy failed'; });
            return;
        }
        var input = pop.querySelector(format === 'hex' ? '[data-pop-hex]' : '[data-pop-rgba]');
        input.select();
        done.textContent = document.execCommand('copy') ? 'Copied ' + text : 'Copy failed';
    }

    document.addEventListener('mousedown', function (event) {
        if (active && !pop.contains(event.target) && !event.target.closest('[data-color-open]')) {
            closePopover(false);
        }
    });
    document.addEventListener('keydown', function (event) {
        if (active && event.key === 'Escape') {
            closePopover(true);
        }
    });
    window.addEventListener('resize', place);

    // ---- logo & favicon cards -----------------------------------------------------------------------

    function setupCard(card) {
        var file = card.querySelector('[data-brand-file]');
        var img = card.querySelector('[data-brand-img]');
        var empty = card.querySelector('[data-brand-empty]');
        var status = card.querySelector('[data-brand-status]');
        var removeBtn = card.querySelector('[data-brand-remove]');
        var flag = card.querySelector('[data-brand-remove-flag]');
        var label = card.getAttribute('data-label');
        var maxBytes = (parseInt(card.getAttribute('data-max-mb'), 10) || 2) * 1024 * 1024;
        var saved = img.getAttribute('data-saved');
        var hasSaved = !removeBtn.hidden;
        var objectUrl = null;

        function show(src) {
            img.hidden = !src;
            empty.hidden = !!src;
            if (src) {
                img.src = src;
            } else {
                img.removeAttribute('src');
            }
        }

        function say(text, kind, undo) {
            status.className = 'brand-card__status' + (kind ? ' is-' + kind : '');
            status.textContent = text;
            if (undo) {
                var b = document.createElement('button');
                b.type = 'button';
                b.className = 'brand-card__undo';
                b.textContent = 'Undo';
                b.addEventListener('click', reset);
                status.appendChild(document.createTextNode(' '));
                status.appendChild(b);
            }
        }

        function dropPicked() {
            file.value = '';
            if (objectUrl) {
                URL.revokeObjectURL(objectUrl);
                objectUrl = null;
            }
        }

        // back to what is saved
        function reset() {
            dropPicked();
            flag.value = '';
            show(saved);
            removeBtn.hidden = !hasSaved;
            say('');
        }

        card.querySelector('[data-brand-change]').addEventListener('click', function () { file.click(); });

        file.addEventListener('change', function () {
            // file-name-check.js has already emptied the input (and said why) when the name or extension is refused
            var f = file.files && file.files[0];
            if (!f) {
                return;
            }
            var refuse = function (why) {
                dropPicked();
                say('"' + f.name + '" was not used: ' + why, 'error');
            };
            if (!/\.png$/i.test(f.name)) {
                return refuse('only *.png files are allowed.');
            }
            if (f.size > maxBytes) {
                return refuse('the file is larger than ' + (maxBytes / 1048576) + ' Mb.');
            }
            if (objectUrl) {
                URL.revokeObjectURL(objectUrl);
            }
            objectUrl = URL.createObjectURL(f);
            var probe = new Image();
            probe.onload = function () {
                flag.value = '';
                show(objectUrl);
                removeBtn.hidden = false;
                say('New image: saved when you click Save changes.', 'pending', true);
            };
            probe.onerror = function () { refuse('it is not a valid image.'); };
            probe.src = objectUrl;
        });

        removeBtn.addEventListener('click', function () {
            if (!window.confirm('Remove the ' + label + '? The default image is used once you save changes.')) {
                return;
            }
            dropPicked();
            if (hasSaved) {
                flag.value = '1';
                say(label + ' will be removed when you click Save changes.', 'pending', true);
            } else {
                say('');
            }
            show('');
            removeBtn.hidden = true;
        });
    }

    // ---- start --------------------------------------------------------------------------------------

    function init() {
        var colorRows = document.querySelectorAll('[data-color-row]');
        Array.prototype.forEach.call(colorRows, setupRow);
        if (colorRows.length) {
            setupFormatSwitch(colorRows[0].closest('.ut-group'));
            var form = colorRows[0].closest('form');
            if (form) {
                form.addEventListener('submit', function (event) {
                    var bad = rows.filter(function (r) { return r.invalid; })[0];
                    if (bad) {
                        event.preventDefault();
                        bad.text.focus();
                    }
                });
            }
        }
        Array.prototype.forEach.call(document.querySelectorAll('[data-brand-card]'), setupCard);
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
})();
