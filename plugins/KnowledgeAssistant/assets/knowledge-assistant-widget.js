(function () {
    'use strict';

    if (window.knowledgeAssistantWidgetLoaded) return;
    window.knowledgeAssistantWidgetLoaded = true;

    function ready(callback) {
        if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', callback);
        else callback();
    }

    ready(function () {
        var root = document.querySelector('.ka-widget');
        if (!root) return;

        var trigger = root.querySelector('.ka-widget__trigger');
        var panel = root.querySelector('.ka-widget__panel');
        var close = root.querySelector('.ka-widget__close');
        var expand = root.querySelector('.ka-widget__expand');
        var newChat = root.querySelector('.ka-widget__new');
        var toolbar = root.querySelector('.ka-widget__toolbar');
        var messages = root.querySelector('.ka-widget__messages');
        var status = root.querySelector('.ka-widget__status');
        var form = root.querySelector('.ka-widget__composer');
        var input = root.querySelector('#ka-widget-question');
        var send = form ? form.querySelector('button[type="submit"]') : null;
        if (!trigger || !panel || !messages || !form || !input || !send) return;

        var storageKey = 'knowledgeAssistantConversation_' + root.dataset.userId;

        function readStoredConversation() {
            try {
                return localStorage.getItem(storageKey);
            } catch (ignore) {
                return null;
            }
        }

        function storeConversation(value) {
            try {
                if (value) localStorage.setItem(storageKey, String(value));
                else localStorage.removeItem(storageKey);
            } catch (ignore) {
            }
        }

        var conversationId = parseInt(readStoredConversation() || '0', 10) || 0;
        var loadingConversation = false;
        var suggestionsData = document.querySelector('.ka-widget__suggestions-data');
        var cachedSuggestions = [];
        try {
            cachedSuggestions = JSON.parse(suggestionsData ? suggestionsData.textContent : '[]') || [];
        } catch (ignore) {
        }

        function escapeHtml(value) {
            var element = document.createElement('div');
            element.textContent = value == null ? '' : String(value);
            return element.innerHTML;
        }

        function emptyHtml() {
            var shortcuts = cachedSuggestions.length ? '<span class="ka-widget__try">Try asking:</span>' + cachedSuggestions.map(function (suggestion) {
                return '<button type="button" class="ka-starter ka-widget__suggestion" data-question="' + escapeHtml(suggestion.question) + '">' + escapeHtml(suggestion.question) + '</button>';
            }).join('') : '';
            return '<div class="ka-widget__empty"><span class="ka-widget__avatar"><i class="fa fa-comments"></i></span><strong>How can I help you today?</strong><p>Ask about information in the Knowledge Repository.</p>' + shortcuts + '</div>';
        }

        async function refreshSuggestions() {
            if (!root.dataset.suggestionsUrl) return;
            try {
                var separator = root.dataset.suggestionsUrl.indexOf('?') === -1 ? '?' : '&';
                var response = await fetch(root.dataset.suggestionsUrl + separator + 'limit=3&authentic_request=' + encodeURIComponent(root.dataset.authenticRequest), {credentials: 'same-origin'});
                var json = await response.json();
                if (json.success) cachedSuggestions = json.data.suggestions || [];
            } catch (ignore) {
            }
        }

        function sourceHtml(source) {
            return '<a class="ka-widget__source" href="' + escapeHtml(source.url) + '"><i class="fa fa-file-text-o" aria-hidden="true"></i><span><strong>' + escapeHtml(source.title) + '</strong><small>' + escapeHtml(String(source.type || '').replace(/_/g, ' ') + (source.section ? ' • ' + source.section : '')) + '</small></span><i class="fa fa-chevron-right" aria-hidden="true"></i></a>';
        }

        function localTimestamp() {
            var now = new Date();
            var dateKey = [now.getFullYear(), String(now.getMonth() + 1).padStart(2, '0'), String(now.getDate()).padStart(2, '0')].join('-');
            return {
                created_at_iso: now.toISOString(),
                created_at_display: now.toLocaleTimeString([], {hour: 'numeric', minute: '2-digit'}),
                created_at_title: now.toLocaleString([], {dateStyle: 'medium', timeStyle: 'short'}),
                date_key: dateKey,
                date_label: 'Today'
            };
        }

        function dateSeparatorHtml(dateKey, dateLabel) {
            return '<div class="ka-widget__date-separator" data-date="' + escapeHtml(dateKey) + '"><span>' + escapeHtml(dateLabel) + '</span></div>';
        }

        function ensureDateSeparator(timestamp) {
            if (!timestamp || !timestamp.date_key) return;
            var rendered = messages.querySelectorAll('.ka-widget__message');
            var lastMessage = rendered.length ? rendered[rendered.length - 1] : null;
            if (!lastMessage || lastMessage.dataset.messageDate !== timestamp.date_key) {
                messages.insertAdjacentHTML('beforeend', dateSeparatorHtml(timestamp.date_key, timestamp.date_label || timestamp.date_key));
            }
        }

        function rebuildDateSeparators() {
            messages.querySelectorAll('.ka-widget__date-separator').forEach(function (separator) { separator.remove(); });
            var previousDate = null;
            messages.querySelectorAll('.ka-widget__message').forEach(function (article) {
                var dateKey = article.dataset.messageDate || '';
                if (dateKey && dateKey !== previousDate) {
                    article.insertAdjacentHTML('beforebegin', dateSeparatorHtml(dateKey, article.dataset.messageDateLabel || dateKey));
                    previousDate = dateKey;
                }
            });
        }

        function timestampHtml(timestamp) {
            if (!timestamp || !timestamp.created_at_display) return '';
            return '<span class="ka-widget__message-separator" aria-hidden="true">•</span><time class="ka-widget__message-time" datetime="' + escapeHtml(timestamp.created_at_iso || timestamp.created_at || '') + '" title="' + escapeHtml(timestamp.created_at_title || '') + '">' + escapeHtml(timestamp.created_at_display) + '</time>';
        }

        function updateMessageTimestamp(article, timestamp) {
            if (!article || !timestamp) return;
            var meta = article.querySelector('.ka-widget__message-meta');
            if (!meta) return;
            meta.querySelectorAll('.ka-widget__message-separator, .ka-widget__message-time').forEach(function (node) {
                node.remove();
            });
            meta.insertAdjacentHTML('beforeend', timestampHtml(timestamp));
            if (timestamp.id) article.dataset.messageId = String(timestamp.id);
            if (timestamp.date_key) article.dataset.messageDate = timestamp.date_key;
            if (timestamp.date_label) article.dataset.messageDateLabel = timestamp.date_label;
            rebuildDateSeparators();
        }

        function appendMessage(role, text, sources, messageId, timestamp) {
            var empty = messages.querySelector('.ka-widget__empty');
            if (empty) empty.remove();
            ensureDateSeparator(timestamp);
            var article = document.createElement('article');
            article.className = 'ka-widget__message ka-widget__message--' + (role === 'user' ? 'user' : 'assistant');
            if (messageId) article.dataset.messageId = String(messageId);
            if (timestamp && timestamp.date_key) article.dataset.messageDate = timestamp.date_key;
            if (timestamp && timestamp.date_label) article.dataset.messageDateLabel = timestamp.date_label;
            article.innerHTML = '<div class="ka-widget__message-meta"><span class="ka-widget__message-label">' + (role === 'user' ? 'You' : 'Assistant') + '</span>' + timestampHtml(timestamp) + '</div><div class="ka-widget__bubble">' + escapeHtml(text).replace(/\n/g, '<br>') + '</div>' + (sources && sources.length ? '<div class="ka-widget__sources"><strong>Sources</strong>' + sources.map(sourceHtml).join('') + '</div>' : '') + (role === 'assistant' && messageId ? '<div class="ka-widget__feedback" aria-label="Rate this answer"><span>Was this helpful?</span><button type="button" data-rating="1" title="Helpful" aria-label="Helpful">👍</button><button type="button" data-rating="-1" title="Not helpful" aria-label="Not helpful">👎</button></div>' : '');
            messages.appendChild(article);
            messages.scrollTop = messages.scrollHeight;
            return article;
        }

        function setConversation(id) {
            conversationId = parseInt(id || '0', 10) || 0;
            storeConversation(conversationId);
            if (toolbar) toolbar.hidden = !conversationId;
        }

        async function loadConversation() {
            if (!conversationId || loadingConversation) {
                if (!conversationId && !messages.children.length) messages.innerHTML = emptyHtml();
                return;
            }
            loadingConversation = true;
            status.textContent = 'Loading conversation…';
            try {
                var separator = root.dataset.stateUrl.indexOf('?') === -1 ? '?' : '&';
                var response = await fetch(root.dataset.stateUrl + separator + 'conversation_id=' + encodeURIComponent(conversationId) + '&authentic_request=' + encodeURIComponent(root.dataset.authenticRequest), {credentials: 'same-origin'});
                var json = await response.json();
                if (!json.success) throw new Error(json.message || 'Conversation unavailable.');
                messages.innerHTML = '';
                json.data.messages.forEach(function (message) {
                    appendMessage(message.role, message.message, message.sources || [], message.id, message);
                });
                if (!json.data.messages.length) messages.innerHTML = emptyHtml();
                setConversation(json.data.conversation_id);
            } catch (error) {
                setConversation(0);
                messages.innerHTML = emptyHtml();
            } finally {
                status.textContent = '';
                loadingConversation = false;
            }
        }

        function openPanel() {
            panel.classList.add('is-open');
            panel.setAttribute('aria-hidden', 'false');
            trigger.setAttribute('aria-expanded', 'true');
            document.body.classList.add('ka-widget-open');
            loadConversation().then(function () {
                input.focus();
            });
        }

        function closePanel() {
            panel.classList.remove('is-open');
            panel.setAttribute('aria-hidden', 'true');
            trigger.setAttribute('aria-expanded', 'false');
            document.body.classList.remove('ka-widget-open');
            trigger.focus();
        }

        trigger.addEventListener('click', openPanel);
        if (close) close.addEventListener('click', closePanel);
        if (expand) expand.addEventListener('click', function () {
            window.location.href = root.dataset.fullUrl + (conversationId ? '&conversation_id=' + encodeURIComponent(conversationId) : '');
        });
        if (newChat) newChat.addEventListener('click', async function () {
            setConversation(0);
            await refreshSuggestions();
            messages.innerHTML = emptyHtml();
            status.textContent = '';
            input.focus();
        });

        root.addEventListener('click', async function (event) {
            var feedback = event.target.closest('.ka-widget__feedback button');
            if (feedback) {
                var message = feedback.closest('.ka-widget__message');
                if (!message || !message.dataset.messageId || !root.dataset.feedbackUrl) return;
                var feedbackData = new FormData();
                feedbackData.append('authentic_request', root.dataset.authenticRequest);
                feedbackData.append('message_id', message.dataset.messageId);
                feedbackData.append('rating', feedback.dataset.rating);
                feedback.disabled = true;
                try {
                    var feedbackResponse = await fetch(root.dataset.feedbackUrl, {
                        method: 'POST',
                        body: feedbackData,
                        credentials: 'same-origin'
                    });
                    var feedbackJson = await feedbackResponse.json();
                    if (feedbackJson.success) {
                        message.querySelectorAll('.ka-widget__feedback button').forEach(function (button) {
                            button.classList.toggle('is-selected', button === feedback);
                        });
                    }
                } catch (ignore) {
                } finally {
                    feedback.disabled = false;
                }
                return;
            }
        });

        if (window.KnowledgeAssistantSuggestions) window.KnowledgeAssistantSuggestions.bind(root, form, input, '.ka-starter', function () {
            return send.disabled || loadingConversation;
        });

        form.addEventListener('submit', async function (event) {
            event.preventDefault();
            var question = input.value.trim();
            if (!question || send.disabled) return;
            var userArticle = appendMessage('user', question, [], null, localTimestamp());
            input.value = '';
            send.disabled = true;
            status.textContent = 'Searching Knowledge Repository…';
            var data = new FormData();
            data.append('authentic_request', root.dataset.authenticRequest);
            data.append('question', question);
            if (conversationId) data.append('conversation_id', String(conversationId));
            try {
                var response = await fetch(root.dataset.askUrl, {
                    method: 'POST',
                    body: data,
                    credentials: 'same-origin'
                });
                var json = await response.json();
                if (!json.success) throw new Error(json.message || 'Unable to answer.');
                updateMessageTimestamp(userArticle, json.data.user_message);
                setConversation(json.data.conversation_id);
                appendMessage('assistant', json.data.answer, json.data.sources || [], json.data.message_id, json.data.assistant_message);
            } catch (error) {
                appendMessage('assistant', error.message || 'The assistant could not answer right now.', [], null, localTimestamp());
            } finally {
                status.textContent = '';
                send.disabled = false;
                input.focus();
            }
        });

        input.addEventListener('keydown', function (event) {
            if (event.key === 'Enter' && event.shiftKey) return;
            if (event.key === 'Enter' && !event.shiftKey && !event.isComposing) {
                event.preventDefault();
                if (!input.value.trim()) return;
                form.requestSubmit();
            }
        });

        document.addEventListener('keydown', function (event) {
            if (event.key === 'Escape' && panel.classList.contains('is-open')) closePanel();
        });

        setConversation(conversationId);
    });
}());
