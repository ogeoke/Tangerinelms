// Course Creator: the pictures of a lesson are made one after the other and each one appears as soon as it is ready, with the count and a way to stop.
// Without this script (or when the browser cannot do it) the buttons submit the form and the page reloads with the pictures, as before.
(function () {
    'use strict';
    var form = document.getElementById('cc-courseform');
    if (!form || !window.fetch || !window.FormData) return;
    // the texts shown to a person, in the language of the LMS: the page gives them (English words -> translated); an unknown text is shown in English
    var texts = {};
    try { texts = JSON.parse(form.dataset.texts || '{}') || {}; } catch (e) { texts = {}; }
    function tr(text, vars) {
        var out = Object.prototype.hasOwnProperty.call(texts, text) && texts[text] ? texts[text] : text;
        if (vars) Object.keys(vars).forEach(function (name) { out = out.split('{' + name + '}').join(String(vars[name])); });
        return out;
    }
    var idField = form.querySelector('input[name="id"]');
    var draftId = idField ? idField.value : '';
    if (!draftId) return;
    var busy = false;
    var stopAfter = false;

    // the label a button has when the page is made: the page's own click handler changes it to a waiting text before this script sees the click
    Array.prototype.forEach.call(form.querySelectorAll('button[name="image_make"], button[name="image_make_empty"]'), function (b) { b.setAttribute('data-label', b.textContent); });

    function holder(slot) {
        return form.querySelector('.cc-picture[data-slot="' + slot + '"]');
    }

    function field(box, suffix) {
        return box.querySelector('input[name$="' + suffix + '"]');
    }

    function statusOf(box) {
        var line = box.querySelector('.cc-picture-status');
        if (!line) {
            line = document.createElement('p');
            line.className = 'cc-picture-status';
            line.setAttribute('role', 'status');
            box.appendChild(line);
        }
        return line;
    }

    function setLine(node, text, bad) {
        node.textContent = text;
        node.classList.toggle('cc-error', !!bad);
    }

    // the picture that was made takes the place of "Not made yet" (or of the picture that was there)
    function show(slot, picture) {
        var box = holder(slot);
        if (!box) return;
        field(box, '[key]').value = picture.key;
        field(box, '[source]').value = picture.source;
        var alt = box.querySelector('input[name$="[alt]"]');
        if (alt && picture.alt) alt.value = picture.alt;
        var subject = box.querySelector('input[name$="[subject]"]');
        if (subject && !subject.value && picture.subject) subject.value = picture.subject;
        var old = box.querySelector('img');
        var img = document.createElement('img');
        img.src = 'index.php?r=alms/coursecreator/image&id=' + encodeURIComponent(draftId) + '&k=' + encodeURIComponent(picture.key);
        img.alt = picture.alt || '';
        img.className = 'cc-picture-img';
        var note = document.createElement('small');
        note.textContent = tr('Made by AI and marked "AI Generated". AI pictures can be wrong or odd: look at it before you use it.');
        if (old) {
            old.parentNode.replaceChild(img, old);
            var oldNote = img.nextElementSibling;
            if (oldNote && oldNote.tagName === 'SMALL') oldNote.textContent = note.textContent;
        } else {
            var notMade = Array.prototype.filter.call(box.querySelectorAll('p'), function (p) { return p.classList.contains('cc-notmade'); })[0];
            if (notMade) {
                notMade.parentNode.insertBefore(img, notMade);
                notMade.parentNode.insertBefore(note, notMade);
                notMade.parentNode.removeChild(notMade);
            }
        }
        var make = box.querySelector('button[name="image_make"]');
        if (make) make.textContent = tr('Make another with AI (replaces this one)');
    }

    async function makeOne(slot) {
        var data = new FormData(form);
        Array.from(data.keys()).filter(function (k) { return k.indexOf('image_file') === 0 || k.indexOf('lesson_file') === 0; }).forEach(function (k) { data.delete(k); });
        data.set('slot', slot);
        var json;
        try {
            var response = await fetch('index.php?r=alms/coursecreator/makepicture&id=' + encodeURIComponent(draftId), {method: 'POST', body: data, credentials: 'same-origin'});
            json = await response.json();
        } catch (error) {
            json = {success: false, message: tr('The picture service did not answer. Please try again.')};
        }
        if (json && json.success) {
            show(slot, json.picture);
            return {ok: true};
        }
        return {ok: false, message: (json && json.message) || tr('The picture could not be made.')};
    }

    function submitButtons() {
        return form.querySelectorAll('button[type="submit"], input[type="submit"]');
    }

    async function run(slots, button, report) {
        busy = true;
        stopAfter = false;
        var label = button.getAttribute('data-label') || button.textContent;
        var buttons = Array.prototype.slice.call(submitButtons());
        buttons.forEach(function (b) { if (b !== button) b.disabled = true; });
        var made = 0;
        var problem = '';
        var stopper = slots.length > 1;
        if (stopper) {
            button.type = 'button';
            button.textContent = tr('Stop after this picture');
            button.onclick = function (event) { event.preventDefault(); event.stopPropagation(); stopAfter = true; button.disabled = true; setLine(report, tr('Stopping after this picture…')); };
        } else {
            button.disabled = true;
        }
        for (var i = 0; i < slots.length; i++) {
            if (stopAfter) break;
            var box = holder(slots[i]);
            setLine(report, tr('Making picture {n} of {total} (this takes up to a minute)…', {n: i + 1, total: slots.length}));
            if (box) box.classList.add('is-working');
            var result = await makeOne(slots[i]);
            if (box) box.classList.remove('is-working');
            if (!result.ok) { problem = result.message; break; }
            made++;
        }
        var left = slots.length - made;
        if (problem) setLine(report, tr('{made} made.', {made: made}) + ' ' + problem + (left > 1 ? ' ' + tr('{n} more were not tried.', {n: left - 1}) : ''), true);
        else if (stopAfter && left > 0) setLine(report, tr('{made} made. Stopped: {left} left. The pictures made are kept in the draft.', {made: made, left: left}));
        else setLine(report, made === 1 ? tr('The picture was made. Look at it, and change it if you want a different one.') : tr('{made} pictures were made. Look at them, and change any you do not like.', {made: made}));
        button.type = 'submit';
        button.onclick = null;
        button.textContent = button.name === 'image_make' && made === 1 ? tr('Make another with AI (replaces this one)') : label;
        buttons.forEach(function (b) { b.disabled = false; });
        busy = false;
        // the lesson may have no empty places left: the button for them is no longer needed
        if (button.name === 'image_make_empty' && !problem && !stopAfter) button.hidden = true;
    }

    form.addEventListener('click', function (event) {
        var button = event.target.closest ? event.target.closest('button[name="image_make"], button[name="image_make_empty"]') : null;
        if (!button || busy || button.type === 'button') return;
        var match = /^(\d+)-(\d+)(?:-(\d+))?$/.exec(button.value);
        if (!match) return;
        event.preventDefault();
        if (button.name === 'image_make') {
            var box = holder(button.value);
            if (!box) return;
            run([button.value], button, statusOf(box));
            return;
        }
        var prefix = match[1] + '-' + match[2] + '-';
        var slots = Array.prototype.filter.call(form.querySelectorAll('.cc-picture[data-slot^="' + prefix + '"]'), function (box) {
            var key = field(box, '[key]');
            return key && key.value === '';
        }).map(function (box) { return box.getAttribute('data-slot'); });
        if (!slots.length) return;
        var report = button.parentNode.querySelector('.cc-picture-status');
        if (!report) {
            report = document.createElement('span');
            report.className = 'cc-picture-status';
            report.setAttribute('role', 'status');
            report.style.marginLeft = '10px';
            button.parentNode.appendChild(report);
        }
        run(slots, button, report);
    });
})();
