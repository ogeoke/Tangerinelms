(function () {
    'use strict';
    var root = document.querySelector('.ca-widget');
    if (!root || root.dataset.ready) return;
    root.dataset.ready = '1';

    function el(tag, className, text) {
        var node = document.createElement(tag);
        if (className) node.className = className;
        if (text !== undefined) node.textContent = text;
        return node;
    }

    var trigger = el('button', 'ca-trigger', 'Course help');
    trigger.type = 'button';
    trigger.setAttribute('aria-expanded', 'false');
    var panel = el('section', 'ca-panel');
    panel.hidden = true;
    panel.setAttribute('aria-label', 'Course help');
    var header = el('header', 'ca-header');
    var title = el('strong', '', 'Course help');
    var close = el('button', 'ca-close', '×');
    close.type = 'button';
    close.setAttribute('aria-label', 'Close course help');
    header.appendChild(title);
    header.appendChild(close);
    var note = el('p', 'ca-note', 'Loading…');
    var actions = el('div', 'ca-actions');
    var summaryButton = el('button', 'ca-action', 'Summarise');
    var quizButton = el('button', 'ca-action', 'Practice quiz');
    var newButton = el('button', 'ca-action', 'New conversation');
    newButton.hidden = true;
    summaryButton.type = quizButton.type = newButton.type = 'button';
    actions.appendChild(summaryButton);
    actions.appendChild(quizButton);
    actions.appendChild(newButton);
    var memoryNote = el('p', 'ca-note ca-memory');
    memoryNote.hidden = true;
    // what the customer says about the use of what is typed here (its privacy notice), when it has given an address
    var privacy = null;
    if (/^https?:\/\//i.test(root.dataset.privacyUrl || '')) {
        privacy = el('p', 'ca-note');
        var link = el('a', '', 'How your questions are used');
        link.href = root.dataset.privacyUrl;
        link.target = '_blank';
        link.rel = 'noopener noreferrer';
        privacy.appendChild(el('span', '', 'Your questions are sent to an AI service to be answered. '));
        privacy.appendChild(link);
    }
    var messages = el('div', 'ca-messages');
    messages.setAttribute('aria-live', 'polite');
    var form = el('form', 'ca-form');
    var input = el('input', 'ca-input');
    input.type = 'text';
    input.maxLength = 1000;
    input.placeholder = 'Ask about this course…';
    input.setAttribute('aria-label', 'Ask about this course');
    var send = el('button', 'ca-send', 'Ask');
    send.type = 'submit';
    form.appendChild(input);
    form.appendChild(send);
    panel.appendChild(header);
    panel.appendChild(note);
    panel.appendChild(actions);
    panel.appendChild(memoryNote);
    if (privacy) panel.appendChild(privacy);
    panel.appendChild(messages);
    panel.appendChild(form);
    root.appendChild(trigger);
    root.appendChild(panel);

    var loaded = false;
    var busy = false;

    function url(base) {
        return base + (base.indexOf('?') === -1 ? '?' : '&') + 'course_id=' + encodeURIComponent(root.dataset.courseId) + '&authentic_request=' + encodeURIComponent(root.dataset.authenticRequest);
    }

    function addMessage(role, text) {
        var node = el('div', 'ca-message ca-' + role, text);
        messages.appendChild(node);
        messages.scrollTop = messages.scrollHeight;
        return node;
    }

    function addSources(sources) {
        if (!sources || !sources.length) return;
        var list = el('div', 'ca-sources', 'From: ' + sources.map(function (s) { return s.title; }).join(', '));
        messages.appendChild(list);
    }

    function addQuiz(quiz) {
        quiz.forEach(function (item, index) {
            var card = el('div', 'ca-question');
            card.appendChild(el('strong', '', (index + 1) + '. ' + item.question));
            var feedback = el('div', 'ca-feedback');
            var buttons = [];
            item.options.forEach(function (option, optionIndex) {
                var button = el('button', 'ca-option', String.fromCharCode(65 + optionIndex) + '. ' + option);
                button.type = 'button';
                button.addEventListener('click', function () {
                    buttons.forEach(function (b, i) {
                        b.disabled = true;
                        if (i === item.answer) b.classList.add('ca-correct');
                    });
                    if (optionIndex !== item.answer) button.classList.add('ca-wrong');
                    feedback.textContent = (optionIndex === item.answer ? 'Correct. ' : 'Not quite. ') + (item.explanation || '');
                });
                buttons.push(button);
                card.appendChild(button);
            });
            card.appendChild(feedback);
            messages.appendChild(card);
        });
        messages.scrollTop = messages.scrollHeight;
    }

    async function load() {
        if (loaded) return;
        loaded = true;
        try {
            var response = await fetch(url(root.dataset.statusUrl), {credentials: 'same-origin'});
            var json = await response.json();
            if (!json.success) throw new Error(json.message);
            title.textContent = json.data.course;
            note.textContent = json.data.readable
                ? 'Ask a question, get a summary, or practise with a short quiz. Answers come from this course’s material.'
                : 'I can see the lesson titles of this course but not the lessons themselves, so my help is limited.';
            if (!json.data.readable) {
                summaryButton.disabled = quizButton.disabled = true;
            }
            await loadHistory();
        } catch (error) {
            note.textContent = error.message || 'The course help is unavailable.';
            summaryButton.disabled = quizButton.disabled = send.disabled = true;
        }
    }

    // What was said before in this course: the learner's own conversation, kept for a number of days unless they start a new one.
    async function loadHistory() {
        if (!root.dataset.historyUrl) return;
        try {
            var response = await fetch(url(root.dataset.historyUrl), {credentials: 'same-origin'});
            var json = await response.json();
            if (!json.success || !json.data.enabled) return;
            memoryNote.textContent = 'This conversation is kept for you for ' + json.data.days + ' day' + (json.data.days === 1 ? '' : 's') + ', so you can ask follow-up questions. “New conversation” deletes it.';
            memoryNote.hidden = false;
            newButton.hidden = false;
            json.data.messages.forEach(function (message) { addMessage(message.role === 'assistant' ? 'assistant' : 'user', message.text); });
        } catch (error) {
            // the conversation is a convenience: the panel works without it
        }
    }

    async function startAgain() {
        if (busy || !root.dataset.clearUrl) return;
        busy = true;
        try {
            var response = await fetch(url(root.dataset.clearUrl), {method: 'POST', body: new FormData(), credentials: 'same-origin'});
            var json = await response.json();
            if (!json.success) throw new Error(json.message);
            while (messages.firstChild) messages.removeChild(messages.firstChild);
            addMessage('assistant', 'The conversation was deleted. Ask a new question.');
        } catch (error) {
            addMessage('assistant', error.message || 'The conversation could not be deleted.').classList.add('ca-error');
        } finally {
            busy = false;
        }
    }

    // Reads an answer that arrives as server-sent events: onDelta gets each new piece of text, and the "done" (or "error") event is
    // the result, the same JSON the ordinary answer has. A reply that is not a stream (an error with a status code, or a site where
    // streaming is off) is read as plain JSON, so the caller has one path.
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
        if (!result) throw new Error('The answer was interrupted. Please try again.');
        return result;
    }

    async function ask(mode, question, shown) {
        if (busy) return;
        busy = true;
        addMessage('user', shown);
        var waiting = addMessage('assistant', 'Thinking…');
        var data = new FormData();
        data.append('authentic_request', root.dataset.authenticRequest);
        data.append('mode', mode);
        data.append('question', question);
        // a quiz is one piece of data, not text to read as it is written: only the other answers stream
        if (mode !== 'quiz') data.append('stream', '1');
        var started = false;
        try {
            var response = await fetch(url(root.dataset.askUrl), {method: 'POST', body: data, credentials: 'same-origin'});
            var json = await readAnswer(response, function (text) {
                waiting.textContent = (started ? waiting.textContent : '') + text;
                started = true;
            });
            if (!json.success) throw new Error(json.message || 'The course help could not answer.');
            waiting.textContent = json.data.answer;
            addSources(json.data.sources);
            if (json.data.quiz && json.data.quiz.length) addQuiz(json.data.quiz);
        } catch (error) {
            waiting.textContent = error.message || 'The course help could not answer.';
            waiting.classList.add('ca-error');
        } finally {
            busy = false;
        }
    }

    function open(state) {
        panel.hidden = !state;
        trigger.setAttribute('aria-expanded', state ? 'true' : 'false');
        if (state) {
            load();
            input.focus();
        }
    }

    trigger.addEventListener('click', function () { open(panel.hidden); });
    close.addEventListener('click', function () { open(false); trigger.focus(); });
    panel.addEventListener('keydown', function (event) { if (event.key === 'Escape') { open(false); trigger.focus(); } });
    summaryButton.addEventListener('click', function () { ask('summary', '', 'Summarise this course'); });
    newButton.addEventListener('click', startAgain);
    quizButton.addEventListener('click', function () { ask('quiz', '', 'Give me a practice quiz'); });
    form.addEventListener('submit', function (event) {
        event.preventDefault();
        var question = input.value.trim();
        if (!question) return;
        input.value = '';
        ask('auto', question, question);
    });
})();
