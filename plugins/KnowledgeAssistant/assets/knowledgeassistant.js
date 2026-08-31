(function () {
    'use strict';
    var app = document.querySelector('.ka-app');
    if (!app) return;
    var form = app.querySelector('.ka-composer'), input = form.querySelector('textarea'),
        messages = app.querySelector('.ka-messages'), status = app.querySelector('.ka-status'),
        send = form.querySelector('button');
    var scrollToLatest = function () {
        messages.scrollTop = messages.scrollHeight;
    };
    var resizeInput = function () {
        input.style.height = 'auto';
        input.style.height = Math.min(input.scrollHeight, 140) + 'px';
    };
    var esc = function (value) {
        var node = document.createElement('div');
        node.textContent = value == null ? '' : String(value);
        return node.innerHTML;
    };
    var uniqueSources = function (sources) {
        var seen = {};
        return (sources || []).filter(function (source) {
            var key = String(source.url || '') + '|' + String(source.title || '');
            if (seen[key]) return false;
            seen[key] = true;
            return true;
        });
    };
    var sourceHtml = function (source) {
        var type = String(source.type || '').replace(/_/g, ' ');
        var section = String(source.section || '');
        var detail = [type, section].filter(Boolean).join(' • ');
        return '<a class="ka-source" href="' + esc(source.url) + '"><span class="ka-source-icon" aria-hidden="true"><i class="fas fa-file-alt"></i></span><span class="ka-source-copy"><strong>' + esc(source.title) + '</strong><small>' + esc(detail) + '</small></span><i class="fas fa-chevron-right ka-source-arrow" aria-hidden="true"></i><span class="sr-only">View Knowledge</span></a>';
    };
    var addMessage = function (role, text, sources, id) {
        var empty = messages.querySelector('.ka-empty');
        var displayedSources = uniqueSources(sources);
        if (empty) empty.remove();
        var article = document.createElement('article');
        article.className = 'ka-message ka-message--' + role;
        if (id) article.dataset.messageId = id;
        article.innerHTML = '<span class="ka-message-label">' + (role === 'user' ? 'You' : 'Assistant') + '</span><div class="ka-bubble">' + esc(text).replace(/\n/g, '<br>') + '</div>' + (displayedSources.length ? '<div class="ka-sources"><h4><i class="fas fa-link" aria-hidden="true"></i> Sources</h4>' + displayedSources.map(sourceHtml).join('') + '</div>' : '') + (role === 'assistant' ? '<div class="ka-feedback" aria-label="Rate this answer"><button type="button" data-rating="1" title="Helpful">👍</button><button type="button" data-rating="-1" title="Not helpful">👎</button></div>' : '');
        messages.appendChild(article);
        scrollToLatest();
    };
    var syncConversation = function (conversationId, conversationTitle, isNew) {
        app.dataset.conversationId = String(conversationId);
        var activeLink = null;
        app.querySelectorAll('.ka-sidebar nav a').forEach(function (link) {
            var linkUrl = new URL(link.href, window.location.href);
            var linkConversationId = linkUrl.searchParams.get('id') || linkUrl.searchParams.get('conversation_id') || '0';
            var isActive = String(linkConversationId) === String(conversationId);
            link.classList.toggle('is-active', isActive);
            if (isActive) activeLink = link;
        });
        if (activeLink) activeLink.querySelector('.ka-conversation-title').textContent = conversationTitle;
        if (isNew) {
            var nav = app.querySelector('.ka-sidebar nav');
            if (nav) {
                var link = document.createElement('a');
                link.className = 'is-active';
                link.href = 'index.php?r=lms/knowledgeassistant/show&id=' + encodeURIComponent(conversationId);
                link.innerHTML = '<i class="far fa-comment" aria-hidden="true"></i><span class="ka-conversation-title">' + esc(conversationTitle) + '</span><time datetime="' + new Date().toISOString() + '">' + esc(new Date().toLocaleTimeString([], {hour: 'numeric', minute: '2-digit'})) + '</time>';
                nav.insertBefore(link, nav.firstChild);
            }
        }
        if (window.history && window.history.replaceState) {
            var url = new URL(window.location.href);
            url.searchParams.delete('conversation_id');
            url.searchParams.set('id', String(conversationId));
            window.history.replaceState({}, '', url.toString());
        }
    };
    var submitQuestion = async function (value) {
        var question = String(value || '').trim();
        if (!question || send.disabled) return;
        var isNewConversation = !parseInt(app.dataset.conversationId || '0', 10);
        addMessage('user', question);
        input.value = '';
        resizeInput();
        send.disabled = true;
        status.textContent = 'Searching Knowledge Repository…';
        var data = new FormData();
        data.append('authentic_request', app.dataset.authenticRequest);
        data.append('question', question);
        if (app.dataset.conversationId) data.append('conversation_id', app.dataset.conversationId);
        try {
            status.textContent = 'Generating answer…';
            var response = await fetch(app.dataset.askUrl, {method: 'POST', body: data, credentials: 'same-origin'});
            var json = await response.json();
            if (!json.success) throw new Error(json.message || 'Unable to answer.');
            syncConversation(json.data.conversation_id, json.data.conversation_title || question, isNewConversation);
            addMessage('assistant', json.data.answer, json.data.sources, json.data.message_id);
        } catch (error) {
            addMessage('assistant', error.message || 'The assistant could not answer right now.');
        } finally {
            status.textContent = '';
            send.disabled = false;
            input.focus();
        }
    };
    form.addEventListener('submit', function (event) {
        event.preventDefault();
        submitQuestion(input.value);
    });
    app.addEventListener('click', async function (event) {
        var button = event.target.closest('.ka-feedback button');
        if (!button) return;
        var article = button.closest('.ka-message');
        if (!article.dataset.messageId) return;
        var data = new FormData();
        data.append('authentic_request', app.dataset.authenticRequest);
        data.append('message_id', article.dataset.messageId);
        data.append('rating', button.dataset.rating);
        try {
            var response = await fetch(app.dataset.feedbackUrl, {
                method: 'POST',
                body: data,
                credentials: 'same-origin'
            });
            var json = await response.json();
            if (json.success) {
                article.querySelectorAll('.ka-feedback button').forEach(function (item) {
                    item.classList.toggle('is-selected', item === button);
                });
            }
        } catch (ignore) {
        }
    });
    app.addEventListener('click', function (event) {
        var starter = event.target.closest('.ka-starter');
        if (!starter || !app.contains(starter)) return;
        event.preventDefault();
        if (send.disabled) return;
        var question = (starter.dataset.question || starter.textContent || '').trim();
        if (!question) return;
        input.value = question;
        input.dispatchEvent(new Event('input', {bubbles: true}));
        submitQuestion(question);
    });
    input.addEventListener('keydown', function (event) {
        if (event.key === 'Enter' && event.shiftKey) return;
        if (event.key === 'Enter' && !event.shiftKey && !event.isComposing) {
            event.preventDefault();
            if (!input.value.trim()) return;
            form.requestSubmit();
        }
    });
    input.addEventListener('input', resizeInput);
    scrollToLatest();
}());
