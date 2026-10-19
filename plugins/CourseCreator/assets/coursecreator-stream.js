// Course Creator: the text of a lesson appears as the AI writes it. Without this script (or when the site has streaming off) the
// "Write this lesson with AI" button submits the form and the page reloads with the finished lesson, as before.
(function () {
    'use strict';
    var form = document.getElementById('cc-courseform');
    if (!form || form.dataset.stream !== '1' || !window.fetch || !window.FormData || !window.AbortController || !window.TextDecoder) return;
    var busy = false;
    // the texts shown to a person, in the language of the LMS: the page gives them (English words -> translated); an unknown text is shown in English
    var texts = {};
    try { texts = JSON.parse(form.dataset.texts || '{}') || {}; } catch (e) { texts = {}; }
    function tr(text) { return Object.prototype.hasOwnProperty.call(texts, text) && texts[text] ? texts[text] : text; }

    // Reads the reply: a stream of events (delta, done, error), or plain JSON (an error with a status code, or a site where streaming is off).
    async function readAnswer(response, onDelta) {
        if ((response.headers.get('content-type') || '').indexOf('text/event-stream') === -1 || !response.body) return response.json();
        var reader = response.body.getReader();
        var decoder = new TextDecoder();
        var buffer = '';
        var result = null;
        function handle(block) {
            var name = 'message';
            var data = [];
            block.split(/\r?\n/).forEach(function (line) {
                if (line.indexOf('event:') === 0) name = line.slice(6).trim();
                else if (line.indexOf('data:') === 0) data.push(line.slice(5).replace(/^ /, ''));
            });
            if (!data.length) return;
            var payload = JSON.parse(data.join('\n'));
            if (name === 'delta') onDelta(payload.text || '');
            else if (name === 'done' || name === 'error') result = payload;
        }
        for (;;) {
            var chunk = await reader.read();
            if (chunk.done) break;
            buffer += decoder.decode(chunk.value, {stream: true});
            var blocks = buffer.split(/\r?\n\r?\n/);
            buffer = blocks.pop();
            blocks.forEach(handle);
        }
        if (buffer.trim()) handle(buffer);
        if (!result) throw new Error(tr('The lesson was interrupted. Please try again.'));
        return result;
    }

    function writeButtons() { return form.querySelectorAll('button[name="write"]'); }

    async function write(button) {
        var holder = button.closest('div[id^="l"]');
        var box = holder ? holder.querySelector('textarea[name$="[body]"]') : null;
        if (!box) return false;
        busy = true;
        var data = new FormData(form);
        data.set('write', button.value);
        // a picture chosen for upload is not sent with a lesson that is being written
        Array.from(data.keys()).filter(function (k) { return k.indexOf('image_file') === 0 || k.indexOf('lesson_file') === 0; }).forEach(function (k) { data.delete(k); });
        var oldText = box.value;
        var oldLabel = button.textContent;
        var stopper = new AbortController();
        var status = holder.querySelector('.cc-stream-status');
        if (!status) {
            status = document.createElement('span');
            status.className = 'cc-stream-status';
            status.setAttribute('role', 'status');
            status.style.marginLeft = '10px';
            button.parentNode.appendChild(status);
        }
        Array.prototype.forEach.call(writeButtons(), function (b) { if (b !== button) b.disabled = true; });
        button.type = 'button';
        button.textContent = tr('Stop');
        // the click that stops must not also reach the form's own listener, which would start a new lesson as soon as the stop has finished
        button.onclick = function (event) { event.preventDefault(); event.stopPropagation(); stopper.abort(); };
        status.textContent = tr('Writing…');
        var started = false;
        try {
            var response = await fetch('index.php?r=alms/coursecreator/streamlesson', {method: 'POST', body: data, credentials: 'same-origin', signal: stopper.signal});
            var json = await readAnswer(response, function (text) {
                if (!started) { box.value = ''; box.rows = 12; started = true; }
                box.value += text;
                box.scrollTop = box.scrollHeight;
            });
            if (!json.success) throw new Error(json.message || tr('The lesson could not be written.'));
            box.value = json.body || box.value;
            status.textContent = tr('The lesson was written. Read it and change what you need.');
            oldLabel = tr('Write it again with AI (replaces the text above)');
        } catch (error) {
            if (error && error.name === 'AbortError') {
                status.textContent = started ? tr('Stopped. This text is not saved yet: press Save to keep it, or write it again.') : tr('Stopped.');
            } else {
                if (started) box.value = oldText;
                status.textContent = (error && error.message) || tr('The lesson could not be written.');
            }
        } finally {
            button.type = 'submit';
            button.onclick = null;
            button.textContent = oldLabel;
            Array.prototype.forEach.call(writeButtons(), function (b) { b.disabled = false; });
            busy = false;
        }
        return true;
    }

    form.addEventListener('click', function (event) {
        var button = event.target.closest ? event.target.closest('button[name="write"]') : null;
        if (!button || busy || button.type === 'button') return;
        event.preventDefault();
        write(button);
    });
})();
