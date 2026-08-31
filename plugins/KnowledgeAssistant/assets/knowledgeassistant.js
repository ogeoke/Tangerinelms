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
    var localTimestamp = function () {
        var now = new Date();
        var dateKey = [now.getFullYear(), String(now.getMonth() + 1).padStart(2, '0'), String(now.getDate()).padStart(2, '0')].join('-');
        return {
            created_at_iso: now.toISOString(),
            created_at_display: now.toLocaleTimeString([], {hour: 'numeric', minute: '2-digit'}),
            created_at_title: now.toLocaleString([], {dateStyle: 'medium', timeStyle: 'short'}),
            date_key: dateKey,
            date_label: 'Today'
        };
    };
    var dateSeparatorHtml = function (dateKey, dateLabel) {
        return '<div class="ka-date-separator" data-date="' + esc(dateKey) + '"><span>' + esc(dateLabel) + '</span></div>';
    };
    var ensureDateSeparator = function (timestamp) {
        if (!timestamp || !timestamp.date_key) return;
        var rendered = messages.querySelectorAll('.ka-message');
        var lastMessage = rendered.length ? rendered[rendered.length - 1] : null;
        if (!lastMessage || lastMessage.dataset.messageDate !== timestamp.date_key) {
            messages.insertAdjacentHTML('beforeend', dateSeparatorHtml(timestamp.date_key, timestamp.date_label || timestamp.date_key));
        }
    };
    var rebuildDateSeparators = function () {
        messages.querySelectorAll('.ka-date-separator').forEach(function (separator) { separator.remove(); });
        var previousDate = null;
        messages.querySelectorAll('.ka-message').forEach(function (article) {
            var dateKey = article.dataset.messageDate || '';
            if (dateKey && dateKey !== previousDate) {
                article.insertAdjacentHTML('beforebegin', dateSeparatorHtml(dateKey, article.dataset.messageDateLabel || dateKey));
                previousDate = dateKey;
            }
        });
    };
    var timestampHtml = function (timestamp) {
        if (!timestamp || !timestamp.created_at_display) return '';
        return '<span class="ka-message-separator" aria-hidden="true">•</span><time class="ka-message-time" datetime="' + esc(timestamp.created_at_iso || timestamp.created_at || '') + '" title="' + esc(timestamp.created_at_title || '') + '">' + esc(timestamp.created_at_display) + '</time>';
    };
    var updateMessageTimestamp = function (article, timestamp) {
        if (!article || !timestamp) return;
        var meta = article.querySelector('.ka-message-meta');
        if (!meta) return;
        meta.querySelectorAll('.ka-message-separator, .ka-message-time').forEach(function (node) {
            node.remove();
        });
        meta.insertAdjacentHTML('beforeend', timestampHtml(timestamp));
        if (timestamp.id) article.dataset.messageId = String(timestamp.id);
        if (timestamp.date_key) article.dataset.messageDate = timestamp.date_key;
        if (timestamp.date_label) article.dataset.messageDateLabel = timestamp.date_label;
        rebuildDateSeparators();
    };
    var addMessage = function (role, text, sources, id, timestamp) {
        var empty = messages.querySelector('.ka-empty');
        var displayedSources = uniqueSources(sources);
        if (empty) empty.remove();
        ensureDateSeparator(timestamp);
        var article = document.createElement('article');
        article.className = 'ka-message ka-message--' + role;
        if (id) article.dataset.messageId = id;
        if (timestamp && timestamp.date_key) article.dataset.messageDate = timestamp.date_key;
        if (timestamp && timestamp.date_label) article.dataset.messageDateLabel = timestamp.date_label;
        article.innerHTML = '<div class="ka-message-meta"><span class="ka-message-label">' + (role === 'user' ? 'You' : 'Assistant') + '</span>' + timestampHtml(timestamp) + '</div><div class="ka-bubble">' + esc(text).replace(/\n/g, '<br>') + '</div>' + (displayedSources.length ? '<div class="ka-sources"><h4><i class="fas fa-link" aria-hidden="true"></i> Sources</h4>' + displayedSources.map(sourceHtml).join('') + '</div>' : '') + (role === 'assistant' ? '<div class="ka-feedback" aria-label="Rate this answer"><button type="button" data-rating="1" title="Helpful">👍</button><button type="button" data-rating="-1" title="Not helpful">👎</button></div>' : '');
        messages.appendChild(article);
        scrollToLatest();
        return article;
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
                link.innerHTML = '<i class="far fa-comment" aria-hidden="true"></i><span class="ka-conversation-title">' + esc(conversationTitle) + '</span><time datetime="' + new Date().toISOString() + '">' + esc(new Date().toLocaleTimeString([], {
                    hour: 'numeric',
                    minute: '2-digit'
                })) + '</time>';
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
        var userArticle = addMessage('user', question, [], null, localTimestamp());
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
            updateMessageTimestamp(userArticle, json.data.user_message);
            syncConversation(json.data.conversation_id, json.data.conversation_title || question, isNewConversation);
            addMessage('assistant', json.data.answer, json.data.sources, json.data.message_id, json.data.assistant_message);
        } catch (error) {
            addMessage('assistant', error.message || 'The assistant could not answer right now.', [], null, localTimestamp());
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
