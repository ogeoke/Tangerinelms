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
    var deleteButton = el('button', 'ca-action', 'Delete this conversation');
    newButton.hidden = deleteButton.hidden = true;
    summaryButton.type = quizButton.type = newButton.type = deleteButton.type = 'button';
    actions.appendChild(summaryButton);
    actions.appendChild(quizButton);
    actions.appendChild(newButton);
    actions.appendChild(deleteButton);
    // the learner's conversations in this course (only shown when the platform keeps them)
    var threadsBox = el('label', 'ca-threads', 'Conversation ');
    var threads = el('select', 'ca-thread-list');
    threads.setAttribute('aria-label', 'Conversation');
    threadsBox.appendChild(threads);
    threadsBox.hidden = true;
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
    panel.appendChild(threadsBox);
    panel.appendChild(messages);
    panel.appendChild(form);
    panel.appendChild(memoryNote);
    if (privacy) panel.appendChild(privacy);
    root.appendChild(trigger);
    root.appendChild(panel);

    var loaded = false;
    var loading = null;   // the panel is still fetching its status and the conversation: nothing the learner does may be undone by it
    var busy = false;

    // while an answer is being written (or a conversation deleted) the buttons that would change the conversation wait
    function setBusy(state) {
        busy = state;
        newButton.disabled = deleteButton.disabled = threads.disabled = state;
    }
    // the conversation being read and added to: a number, 'new' (the next question starts one) or null (nothing yet)
    var current = null;
    var conversations = [];
    var maxConversations = 10;

    function url(base, extra) {
        return base + (base.indexOf('?') === -1 ? '?' : '&') + 'course_id=' + encodeURIComponent(root.dataset.courseId) + '&authentic_request=' + encodeURIComponent(root.dataset.authenticRequest) + (extra || '');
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

    function load() {
        if (loaded) return loading;
        loaded = true;
        loading = start();

        return loading;
    }

    async function start() {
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

    function clearMessages() {
        while (messages.firstChild) messages.removeChild(messages.firstChild);
    }

    function showConversations(list, selected) {
        conversations = list;
        while (threads.firstChild) threads.removeChild(threads.firstChild);
        list.forEach(function (c) {
            var option = el('option', '', c.title || 'Conversation');
            option.value = String(c.id);
            if (c.id === selected) option.selected = true;
            threads.appendChild(option);
        });
        threadsBox.hidden = list.length < 2;
        deleteButton.hidden = !(typeof current === 'number');
    }

    // What was said before in this course: the learner's own conversations, kept for a number of days unless they delete them.
    async function loadHistory(conversation) {
        if (!root.dataset.historyUrl) return;
        try {
            var response = await fetch(url(root.dataset.historyUrl, conversation ? '&conversation_id=' + encodeURIComponent(conversation) : ''), {credentials: 'same-origin'});
            var json = await response.json();
            if (!json.success || !json.data.enabled) return;
            maxConversations = json.data.max_conversations || maxConversations;
            memoryNote.textContent = 'Your conversations are kept for you for ' + json.data.days + ' day' + (json.data.days === 1 ? '' : 's') + ' (up to ' + maxConversations + ' in this course), so you can ask follow-up questions. Delete one at any time.';
            memoryNote.hidden = false;
            newButton.hidden = false;
            current = json.data.conversation_id || null;
            clearMessages();
            json.data.messages.forEach(function (message) { addMessage(message.role === 'assistant' ? 'assistant' : 'user', message.text); });
            showConversations(json.data.conversations, current);
        } catch (error) {
            // the conversation is a convenience: the panel works without it
        }
    }

    async function startNew() {
        if (loading) await loading;
        if (busy) return;
        if (conversations.length >= maxConversations) {
            addMessage('assistant', 'You already have ' + maxConversations + ' conversations in this course. Delete one to start a new one.').classList.add('ca-error');
            return;
        }
        current = 'new';
        clearMessages();
        addMessage('assistant', 'A new conversation. Ask your question.');
        deleteButton.hidden = true;
    }

    async function deleteCurrent() {
        if (busy || typeof current !== 'number' || !root.dataset.clearUrl) return;
        setBusy(true);
        try {
            var body = new FormData();
            body.append('conversation_id', String(current));
            var response = await fetch(url(root.dataset.clearUrl), {method: 'POST', body: body, credentials: 'same-origin'});
            var json = await response.json();
            if (!json.success) throw new Error(json.message);
            current = null;
            setBusy(false);
            await loadHistory();
            if (current === null) {
                clearMessages();
                showConversations([], null);
            }
            addMessage('assistant', 'The conversation was deleted.');
        } catch (error) {
            addMessage('assistant', error.message || 'The conversation could not be deleted.').classList.add('ca-error');
        } finally {
            setBusy(false);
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

    // the list after a first question started a conversation (the messages on the page stay as they are)
    async function refreshList() {
        try {
            var response = await fetch(url(root.dataset.historyUrl, '&conversation_id=' + encodeURIComponent(current)), {credentials: 'same-origin'});
            var json = await response.json();
            if (json.success && json.data.enabled) showConversations(json.data.conversations, current);
        } catch (error) {
            // the list is a convenience
        }
    }

    async function ask(mode, question, shown) {
        if (busy) return;
        setBusy(true);
        if (loading) await loading;
        addMessage('user', shown);
        var waiting = addMessage('assistant', 'Thinking…');
        var data = new FormData();
        data.append('authentic_request', root.dataset.authenticRequest);
        data.append('mode', mode);
        data.append('question', question);
        // a quiz is one piece of data, not text to read as it is written: only the other answers stream
        if (mode !== 'quiz') data.append('stream', '1');
        if (current !== null && mode !== 'quiz') data.append('conversation_id', String(current));
        var started = false;
        try {
            var response = await fetch(url(root.dataset.askUrl), {method: 'POST', body: data, credentials: 'same-origin'});
            var json = await readAnswer(response, function (text) {
                waiting.textContent = (started ? waiting.textContent : '') + text;
                started = true;
            });
            if (!json.success) throw new Error(json.message || 'The course help could not answer.');
            var startedNew = json.data.conversation_id && json.data.conversation_id !== current;
            if (json.data.conversation_id) current = json.data.conversation_id;
            waiting.textContent = json.data.answer;
            addSources(json.data.sources);
            if (json.data.quiz && json.data.quiz.length) addQuiz(json.data.quiz);
            if (startedNew) refreshList();
        } catch (error) {
            waiting.textContent = error.message || 'The course help could not answer.';
            waiting.classList.add('ca-error');
        } finally {
            setBusy(false);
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
    newButton.addEventListener('click', startNew);
    deleteButton.addEventListener('click', deleteCurrent);
    threads.addEventListener('change', function () { if (!busy) loadHistory(threads.value); });
    quizButton.addEventListener('click', function () { ask('quiz', '', 'Give me a practice quiz'); });
    form.addEventListener('submit', function (event) {
        event.preventDefault();
        var question = input.value.trim();
        if (!question) return;
        input.value = '';
        ask('auto', question, question);
    });
})();
