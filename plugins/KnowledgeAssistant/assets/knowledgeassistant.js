(function () {
    'use strict';
    var app = document.querySelector('.ka-app');
    if (!app) return;
    var renderLucide = function (root) {
        if (window.lucide && window.lucide.createIcons) window.lucide.createIcons({root: root || app});
    };
    var form = app.querySelector('.ka-composer'), input = form.querySelector('textarea'),
        messages = app.querySelector('.ka-messages'), status = app.querySelector('.ka-status'),
        send = form.querySelector('button');
    // the face of the assistant (Tari): the pose follows what is happening (hello, listening, thinking, smiling)
    var tariUrl = app.dataset.tariUrl || '';
    var persona = app.querySelector('.ka-tari img');
    var poseTimer = 0;
    if (tariUrl) ['hello', 'listening', 'thinking', 'smiling', 'explaining', 'thumbsup', 'clapping', 'jubilating', 'laughing', 'sad'].forEach(function (name) { (new Image()).src = tariUrl + 'face-' + name + '.webp'; });
    var setPose = function (name, backTo, delay) {
        if (!persona || !tariUrl) return;
        window.clearTimeout(poseTimer);
        persona.src = tariUrl + 'face-' + name + '.webp';
        if (backTo) poseTimer = window.setTimeout(function () { setPose(backTo); }, delay || 2600);
    };
    setPose('hello', 'smiling');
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
    var postConversationAction = async function (url, conversationId, extra) {
        var data = new FormData();
        data.append('authentic_request', app.dataset.authenticRequest);
        data.append('conversation_id', String(conversationId));
        Object.keys(extra || {}).forEach(function (key) { data.append(key, extra[key]); });
        var response = await fetch(url, {method: 'POST', body: data, credentials: 'same-origin'});
        var json = await response.json();
        if (!json.success) throw new Error(json.message || 'The conversation could not be updated.');
        return json;
    };
    var emptyChatHtml = async function () {
        var suggestions = [];
        try {
            var separator = app.dataset.suggestionsUrl.indexOf('?') === -1 ? '?' : '&';
            var response = await fetch(app.dataset.suggestionsUrl + separator + 'limit=4&authentic_request=' + encodeURIComponent(app.dataset.authenticRequest), {credentials: 'same-origin'});
            var json = await response.json();
            if (json.success) suggestions = json.data.suggestions || [];
        } catch (ignore) {}
        return '<div class="ka-empty">' + (tariUrl ? '<img class="ka-hello" src="' + esc(tariUrl) + 'body-hello.webp" width="104" height="180" alt="" aria-hidden="true" decoding="async">' : '<span class="ka-empty-icon"><i data-lucide="messages" aria-hidden="true"></i></span>') + '<h2>Hi, I am Tari. How can I help you today?</h2><p>' + esc(app.dataset.emptyText || 'Ask about information in the Knowledge Repository.') + '</p>' + (suggestions.length ? '<div class="ka-starters">' + suggestions.map(function (item) { return '<button type="button" class="ka-starter" data-question="' + esc(item.question) + '">' + esc(item.question) + '</button>'; }).join('') + '</div>' : '') + '</div>';
    };
    var addActiveSidebarRow = function (id, title) {
        var nav = app.querySelector('[data-view="active"] nav');
        if (!nav || nav.querySelector('[data-conversation-id="' + id + '"]')) return;
        var empty = nav.querySelector('.ka-conversation-empty');
        if (empty) empty.remove();
        var row = document.createElement('div');
        row.className = 'ka-conversation-row'; row.dataset.conversationId = String(id); row.dataset.conversationTitle = title;
        row.innerHTML = '<a href="index.php?r=lms/knowledgeassistant/show&amp;id=' + encodeURIComponent(id) + '"><i data-lucide="message-circle" aria-hidden="true"></i><span class="ka-conversation-title">' + esc(title) + '</span><time datetime="' + new Date().toISOString() + '">Now</time></a><button type="button" class="ka-conversation-menu" aria-label="Conversation actions" aria-expanded="false"><i data-lucide="ellipsis-vertical"></i></button><div class="ka-conversation-menu-popover" hidden><button type="button" class="ka-rename-action"><i data-lucide="pencil"></i> Rename chat</button><button type="button" class="ka-archive-action"><i data-lucide="archive"></i> Archive chat</button></div>';
        nav.prepend(row);
        renderLucide(row);
        return row;
    };
    var addArchivedSidebarRow = function (id, title) {
        var nav = app.querySelector('[data-view="archived"] nav');
        if (!nav) return;
        var empty = nav.querySelector('.ka-conversation-empty');
        if (empty) empty.remove();
        var row = document.createElement('div');
        row.className = 'ka-conversation-row ka-conversation-row--archived'; row.dataset.conversationId = String(id); row.dataset.conversationTitle = title;
        row.innerHTML = '<a href="index.php?r=lms/knowledgeassistant/show&amp;id=' + encodeURIComponent(id) + '"><i data-lucide="archive"></i><span class="ka-conversation-title">' + esc(title) + '</span><time datetime="' + new Date().toISOString() + '">Today</time></a><button type="button" class="ka-conversation-menu" aria-label="Conversation actions" aria-expanded="false"><i data-lucide="ellipsis-vertical"></i></button><div class="ka-conversation-menu-popover" hidden><button type="button" class="ka-rename-action"><i data-lucide="pencil"></i> Rename chat</button><button type="button" class="ka-restore-action"><i data-lucide="undo-2"></i> Restore chat</button></div>';
        nav.prepend(row);
        renderLucide(row);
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
        return '<a class="ka-source" href="' + esc(source.url) + '"><span class="ka-source-icon" aria-hidden="true"><i data-lucide="file-text"></i></span><span class="ka-source-copy"><strong>' + esc(source.title) + '</strong><small>' + esc(detail) + '</small></span><i data-lucide="chevron-right" class="ka-source-arrow" aria-hidden="true"></i><span class="sr-only">View Knowledge</span></a>';
    };
    var relatedHtml = function (related) {
        if (!related || !related.length) return '';
        return '<div class="ka-related"><h4>Related Knowledge</h4>' + related.map(function (item) { return '<a class="ka-source" href="' + esc(item.url) + '"><span class="ka-source-icon"><i data-lucide="file-text"></i></span><span class="ka-source-copy"><strong>' + esc(item.title) + '</strong><small>' + esc([item.type, item.category].filter(Boolean).join(' • ')) + '</small></span><i data-lucide="chevron-right" class="ka-source-arrow"></i></a>'; }).join('') + '</div>';
    };
    var followUpsHtml = function (followUps) {
        if (!followUps || !followUps.length) return '';
        return '<div class="ka-follow-ups"><strong>You may also ask</strong>' + followUps.map(function (item) { return '<button type="button" class="ka-starter ka-follow-up" data-question="' + esc(item.question) + '">' + esc(item.question) + '</button>'; }).join('') + '</div>';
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
    var addMessage = function (role, text, sources, id, timestamp, related, followUps) {
        var empty = messages.querySelector('.ka-empty');
        var displayedSources = uniqueSources(sources);
        if (empty) empty.remove();
        ensureDateSeparator(timestamp);
        var article = document.createElement('article');
        article.className = 'ka-message ka-message--' + role;
        if (id) article.dataset.messageId = id;
        if (timestamp && timestamp.date_key) article.dataset.messageDate = timestamp.date_key;
        if (timestamp && timestamp.date_label) article.dataset.messageDateLabel = timestamp.date_label;
        article.innerHTML = '<div class="ka-message-meta">' + (role !== 'user' && tariUrl ? '<img class="ka-message-face" src="' + esc(tariUrl) + 'face-smiling.webp" width="22" height="22" alt="" aria-hidden="true">' : '') + '<span class="ka-message-label">' + (role === 'user' ? 'You' : 'Tari') + '</span>' + timestampHtml(timestamp) + '</div><div class="ka-bubble">' + esc(text).replace(/\n/g, '<br>') + '</div>' + (displayedSources.length ? '<div class="ka-sources"><h4><span><i data-lucide="link" aria-hidden="true"></i> Sources</span>' + (tariUrl ? '<img class="ka-pointer" src="' + esc(tariUrl) + 'body-pointing.webp" width="38" height="46" alt="" aria-hidden="true">' : '') + '</h4>' + displayedSources.map(sourceHtml).join('') + '</div>' : '') + relatedHtml(related) + followUpsHtml(followUps) + (role === 'assistant' ? '<div class="ka-feedback" aria-label="Rate this answer"><button type="button" data-rating="1" title="Helpful">👍</button><button type="button" data-rating="-1" title="Not helpful">👎</button></div>' : '');
        messages.appendChild(article);
        renderLucide(article);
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
        var addedRow = addActiveSidebarRow(conversationId, conversationTitle);
        if (addedRow) addedRow.querySelector('a').classList.add('is-active');
        if (window.history && window.history.replaceState) {
            var url = new URL(window.location.href);
            url.searchParams.delete('conversation_id');
            url.searchParams.set('id', String(conversationId));
            window.history.replaceState({}, '', url.toString());
        }
    };
    var pendingArchive = null;
    var confirmDialog = app.querySelector('.ka-confirm');
    var renameDialog = app.querySelector('.ka-rename-dialog');
    var renameForm = renameDialog.querySelector('form');
    var renameInput = renameDialog.querySelector('input');
    var renameError = renameDialog.querySelector('.ka-rename-error');
    var pendingRename = null;
    var closeConfirm = function () {
        if (!confirmDialog) return;
        confirmDialog.hidden = true; pendingArchive = null;
    };
    app.addEventListener('click', async function (event) {
        var viewToggle = event.target.closest('[data-show-view]');
        if (viewToggle) {
            app.querySelectorAll('.ka-conversation-view').forEach(function (view) { view.hidden = view.dataset.view !== viewToggle.dataset.showView; });
            return;
        }
        var menu = event.target.closest('.ka-conversation-menu');
        if (menu) {
            var popover = menu.parentNode.querySelector('.ka-conversation-menu-popover');
            var open = popover.hidden;
            app.querySelectorAll('.ka-conversation-menu-popover').forEach(function (item) { item.hidden = true; });
            popover.hidden = !open; menu.setAttribute('aria-expanded', String(open));
            return;
        }
        var archive = event.target.closest('.ka-archive-action');
        if (archive) {
            pendingArchive = archive.closest('.ka-conversation-row');
            pendingArchive.querySelector('.ka-conversation-menu-popover').hidden = true;
            confirmDialog.hidden = false;
            confirmDialog.querySelector('.ka-confirm-archive').focus();
            return;
        }
        var rename = event.target.closest('.ka-rename-action');
        if (rename) {
            pendingRename = rename.closest('.ka-conversation-row');
            pendingRename.querySelector('.ka-conversation-menu-popover').hidden = true;
            renameInput.value = pendingRename.dataset.conversationTitle || pendingRename.querySelector('.ka-conversation-title').textContent;
            renameError.textContent = '';
            renameDialog.hidden = false;
            renameInput.focus(); renameInput.select();
            return;
        }
        if (event.target.closest('.ka-confirm-cancel') || event.target === confirmDialog) { closeConfirm(); return; }
        if (event.target.closest('.ka-confirm-archive') && pendingArchive) {
            var row = pendingArchive, id = parseInt(row.dataset.conversationId, 10);
            var title = row.querySelector('.ka-conversation-title').textContent;
            try {
                await postConversationAction(app.dataset.archiveUrl, id);
                row.remove(); addArchivedSidebarRow(id, title); closeConfirm();
                status.textContent = 'Chat archived.';
                if (parseInt(app.dataset.conversationId || '0', 10) === id) {
                    app.dataset.conversationId = '';
                    messages.innerHTML = await emptyChatHtml();
                    renderLucide(messages);
                    var url = new URL(window.location.href); url.searchParams.delete('id'); url.searchParams.delete('conversation_id'); window.history.replaceState({}, '', url.toString());
                }
                window.setTimeout(function () { status.textContent = ''; }, 2500);
            } catch (error) { status.textContent = error.message; closeConfirm(); }
            return;
        }
        var restore = event.target.closest('.ka-restore-action, .ka-restore-current');
        if (restore) {
            var restoreRow = restore.closest('.ka-conversation-row');
            var restoreId = restoreRow ? parseInt(restoreRow.dataset.conversationId, 10) : parseInt(app.dataset.conversationId, 10);
            var currentArchivedRow = app.querySelector('[data-view="archived"] [data-conversation-id="' + restoreId + '"]');
            var restoreTitle = (restoreRow || currentArchivedRow) ? (restoreRow || currentArchivedRow).querySelector('.ka-conversation-title').textContent : 'Restored chat';
            try {
                await postConversationAction(app.dataset.restoreUrl, restoreId);
                if (restoreRow) restoreRow.remove();
                else if (currentArchivedRow) currentArchivedRow.remove();
                addActiveSidebarRow(restoreId, restoreTitle);
                var banner = app.querySelector('.ka-archived-banner');
                if (banner && restoreId === parseInt(app.dataset.conversationId, 10)) { banner.remove(); form.hidden = false; app.dataset.conversationArchived = 'false'; }
                status.textContent = 'Chat restored.'; window.setTimeout(function () { status.textContent = ''; }, 2500);
            } catch (error) { status.textContent = error.message; }
        }
    });
    renameForm.addEventListener('submit', async function (event) {
        event.preventDefault();
        if (!pendingRename) return;
        var title = renameInput.value.trim();
        if (!title) { renameError.textContent = 'Chat title is required.'; return; }
        try {
            var json = await postConversationAction(app.dataset.renameUrl, pendingRename.dataset.conversationId, {title: title});
            app.querySelectorAll('.ka-conversation-row[data-conversation-id="' + json.data.conversation_id + '"]').forEach(function (row) {
                row.dataset.conversationTitle = json.data.title;
                var titleNode = row.querySelector('.ka-conversation-title');
                titleNode.textContent = json.data.title; titleNode.title = json.data.title;
                var menuButton = row.querySelector('.ka-conversation-menu');
                if (menuButton) menuButton.setAttribute('aria-label', 'Actions for ' + json.data.title);
            });
            renameDialog.hidden = true; pendingRename = null; status.textContent = 'Chat renamed.';
            window.setTimeout(function () { status.textContent = ''; }, 2200);
        } catch (error) { renameError.textContent = error.message; }
    });
    renameDialog.querySelector('.ka-rename-cancel').addEventListener('click', function () { renameDialog.hidden = true; pendingRename = null; });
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

    var submitQuestion = async function (value) {
        var question = String(value || '').trim();
        if (!question || send.disabled) return;
        var isNewConversation = !parseInt(app.dataset.conversationId || '0', 10);
        var userArticle = addMessage('user', question, [], null, localTimestamp());
        input.value = '';
        resizeInput();
        send.disabled = true;
        setPose('thinking');
        status.textContent = 'Searching Knowledge Repository…';
        var data = new FormData();
        data.append('authentic_request', app.dataset.authenticRequest);
        data.append('question', question);
        if (app.dataset.conversationId) data.append('conversation_id', app.dataset.conversationId);
        data.append('stream', '1');
        var writing = null;
        var written = '';
        var answered = false;
        var failed = false;
        try {
            status.textContent = 'Generating answer…';
            var response = await fetch(app.dataset.askUrl, {method: 'POST', body: data, credentials: 'same-origin'});
            var json = await readAnswer(response, function (text) {
                if (!writing) { setPose('explaining'); writing = addMessage('assistant', '', [], null, localTimestamp()); }
                written += text;
                writing.querySelector('.ka-bubble').innerHTML = esc(written).replace(/\n/g, '<br>');
                scrollToLatest();
            });
            // the finished answer replaces the one being written: it has the sources, the rating buttons and the follow-up questions
            if (writing) { writing.remove(); writing = null; }
            if (!json.success) throw new Error(json.message || 'Unable to answer.');
            updateMessageTimestamp(userArticle, json.data.user_message);
            syncConversation(json.data.conversation_id, json.data.conversation_title || question, isNewConversation);
            addMessage('assistant', json.data.answer, json.data.sources, json.data.message_id, json.data.assistant_message, json.data.related || [], json.data.follow_ups || []);
            answered = true;
        } catch (error) {
            if (writing) writing.remove();
            failed = true;
            addMessage('assistant', error.message || 'The assistant could not answer right now.', [], null, localTimestamp());
        } finally {
            // a thank-you makes her laugh; an answer is explained for a moment before she goes back to smiling
            if (failed) setPose('sad', 'smiling', 6000); else if (answered) setPose(/\b(thanks|thank you|thx)\b/i.test(question) ? 'laughing' : 'explaining', 'smiling'); else setPose('smiling');
            status.textContent = '';
            send.disabled = false;
            input.focus();
        }
    };
    input.addEventListener('input', function () { if (!send.disabled) setPose(input.value.trim() ? 'listening' : 'smiling'); });
    input.addEventListener('blur', function () { if (!send.disabled) setPose('smiling'); });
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
        if (button.dataset.rating === '1') setPose('thumbsup', 'smiling');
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
    document.addEventListener('keydown', function (event) {
        if (event.key !== 'Escape') return;
        if (renameDialog && !renameDialog.hidden) { renameDialog.hidden = true; pendingRename = null; return; }
        if (confirmDialog && !confirmDialog.hidden) closeConfirm();
    });
    scrollToLatest();
}());
