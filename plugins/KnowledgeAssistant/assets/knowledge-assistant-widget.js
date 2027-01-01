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
        var sidebarToggle = root.querySelector('.ka-widget__sidebar-toggle');
        var sidebar = root.querySelector('.ka-widget__sidebar');
        var sidebarClose = root.querySelector('.ka-widget__sidebar-close');
        var sidebarScrim = root.querySelector('.ka-widget__sidebar-scrim');
        var conversationList = root.querySelector('.ka-widget__conversation-list');
        var archiveView = root.querySelector('.ka-widget__archive-view');
        var sidebarLabel = root.querySelector('.ka-widget__sidebar-label');
        var confirmDialog = root.querySelector('.ka-widget__confirm');
        var renameDialog = root.querySelector('.ka-widget__rename');
        var renameForm = renameDialog.querySelector('form');
        var renameInput = renameDialog.querySelector('input');
        var renameError = renameDialog.querySelector('.ka-widget__rename-error');
        var newChat = root.querySelector('.ka-widget__new');
        var newChatControls = root.querySelectorAll('.ka-widget__new, .ka-widget__toolbar-new');
        var messages = root.querySelector('.ka-widget__messages');
        var status = root.querySelector('.ka-widget__status');
        var form = root.querySelector('.ka-widget__composer');
        var input = root.querySelector('#ka-widget-question');
        var send = form ? form.querySelector('button[type="submit"]') : null;
        if (!trigger || !panel || !messages || !form || !input || !send) return;

        // the texts shown to a person, in the language of the LMS: the page gives them (English words -> translated); an unknown text is shown in English
        var texts = {};
        try { texts = JSON.parse((document.querySelector('.ka-widget__texts') || {}).textContent || '{}') || {}; } catch (e) { texts = {}; }
        function tr(text, vars) {
            var out = Object.prototype.hasOwnProperty.call(texts, text) && texts[text] ? texts[text] : text;
            if (vars) Object.keys(vars).forEach(function (name) { out = out.split('{' + name + '}').join(String(vars[name])); });
            return out;
        }

        function renderLucide(target) {
            if (window.lucide && window.lucide.createIcons) window.lucide.createIcons({root: target || root});
        }

        // inside a course the same assistant helps with that course: its own conversations, a summary, a practice quiz
        var course = root.dataset.courseId ? {id: root.dataset.courseId, name: root.dataset.courseName || '', askUrl: root.dataset.courseAskUrl || '', statusUrl: root.dataset.courseStatusUrl || ''} : null;
        var courseReadable = true;
        var storageKey = 'knowledgeAssistantConversation_' + root.dataset.userId + (course ? '_course' + course.id : '');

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
        var renderedConversationId = 0;
        var loadingConversation = false;
        var loadingConversations = false;
        var conversationsLoaded = false;
        var conversationMode = 'active';
        var pendingArchiveId = 0;
        var pendingRenameRow = null;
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

        // the face of the assistant: a few poses, one picture each; the pose follows what is happening (see setPose)
        var tariUrl = course ? '' : (root.dataset.tariUrl || '');   // no Tari in the course help
        var persona = root.querySelector('.ka-widget__persona img');
        var poseTimer = 0;
        var reduceMotion = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
        if (tariUrl) ['hello', 'listening', 'thinking', 'smiling', 'explaining', 'thumbsup', 'clapping', 'jubilating', 'laughing', 'sad'].forEach(function (name) { (new Image()).src = tariUrl + 'face-' + name + '.webp'; });
        function helloHtml() {
            return tariUrl ? '<img class="ka-widget__hello" src="' + escapeHtml(clip('hello')) + '" width="104" height="180" alt="" aria-hidden="true" decoding="async">' : '<span class="ka-widget__avatar"><i data-lucide="messages"></i></span>';
        }
        // Tari full length, standing under the last message: one moving picture for each reason (all the same size)
        function clip(name) { return tariUrl + (reduceMotion ? 'body-hello.webp' : 'anim-' + name + '.webp?v=2'); }   // still, when the device asks for it
        var clips = {hello: 'hello', smiling: 'idle', listening: 'idle', thinking: 'think', explaining: 'explain', thumbsup: 'thumbsup', laughing: 'thumbsup', clapping: 'clap', jubilating: 'clap', sad: 'sorry', no: 'no'};
        var currentClip = 'hello';
        var stage = null;
        if (tariUrl) {
            stage = document.createElement('div');
            stage.className = 'ka-widget__stage';
            stage.setAttribute('aria-hidden', 'true');
            stage.innerHTML = '<img width="89" height="160" alt="" decoding="async">';
            // always last while there is a conversation; not there on the empty screen, which has her own picture.
            // A picture is only fetched once she is on the screen.
            new MutationObserver(function () {
                if (!messages.querySelector('.ka-widget__message')) { if (stage.parentNode) stage.remove(); return; }
                if (messages.lastElementChild !== stage) {
                    if (!stage.firstChild.getAttribute('src')) stage.firstChild.setAttribute('src', clip(currentClip));
                    messages.appendChild(stage);
                    messages.scrollTop = messages.scrollHeight;
                }
            }).observe(messages, {childList: true});
        }
        function moveTari(name) {
            currentClip = clips[name] || 'idle';
            if (!stage || !stage.parentNode) { if (stage) stage.firstChild.removeAttribute('src'); return; }
            if (stage.firstChild.getAttribute('src') !== clip(currentClip)) stage.firstChild.setAttribute('src', clip(currentClip));
        }

        // hello (panel just opened), listening (the learner is typing), thinking (the answer is being made), smiling (rest)
        function setPose(name, backTo, delay) {
            if (!persona || !tariUrl) return;
            window.clearTimeout(poseTimer);
            persona.src = tariUrl + 'face-' + (name === 'no' ? 'sad' : name) + '.webp';
            persona.parentNode.setAttribute('data-pose', name);
            moveTari(name);
            if (backTo) poseTimer = window.setTimeout(function () { setPose(backTo); }, delay || 4200);
        }

        function courseEmptyHtml() {
            return '<div class="ka-widget__empty"><span class="ka-widget__avatar"><i data-lucide="graduation-cap"></i></span><strong>Help with this course</strong><p>' + (courseReadable
                ? escapeHtml(tr('Ask a question, get a summary, or practise with a short quiz. Answers come from the material of {course}.', {course: course.name || tr('this course')}))
                : escapeHtml(tr('I can see the lesson titles of this course but not the lessons themselves, so my help is limited.'))) + '</p></div>';
        }

        function emptyHtml() {
            if (course) return courseEmptyHtml();
            var shortcuts = cachedSuggestions.length ? '<span class="ka-widget__try">Try asking:</span>' + cachedSuggestions.map(function (suggestion) {
                return '<button type="button" class="ka-starter ka-widget__suggestion" data-question="' + escapeHtml(suggestion.question) + '">' + escapeHtml(suggestion.question) + '</button>';
            }).join('') : '';
            return '<div class="ka-widget__empty">' + helloHtml() + '<strong>' + escapeHtml(tr('Hi, I am Tari. How can I help you today?')) + '</strong><p>' + escapeHtml(tr('Ask about your courses, deadlines and results, problems using the platform, or information in the Knowledge Repository.')) + '</p>' + shortcuts + '</div>';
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

        // links to the learner's own courses and certificates are not "sources" of knowledge
        function sourcesHeading(sources) {
            if (sources.every(function (source) { return !source.url && !source.type; })) return tr('From this course');
            return sources.every(function (source) { return source.type === 'course' || source.type === 'certificate'; }) ? tr('Your learning') : tr('Sources');
        }

        function sourceHtml(source) {
            if (!source.url) return '<span class="ka-widget__source ka-widget__source--static"><i data-lucide="book-open" aria-hidden="true"></i><span><strong>' + escapeHtml(source.title) + '</strong><small>' + escapeHtml(tr('Lesson of this course')) + '</small></span></span>';
            return '<a class="ka-widget__source" href="' + escapeHtml(source.url) + '"><i data-lucide="file-text" aria-hidden="true"></i><span><strong>' + escapeHtml(source.title) + '</strong><small>' + escapeHtml(String(source.type || '').replace(/_/g, ' ') + (source.section ? ' • ' + source.section : '')) + '</small></span><i data-lucide="chevron-right" aria-hidden="true"></i></a>';
        }

        function relatedHtml(related) {
            if (!related || !related.length) return '';
            return '<div class="ka-widget__related"><strong>' + escapeHtml(tr('Related Knowledge')) + '</strong>' + related.map(function (item) { return '<a class="ka-widget__source" href="' + escapeHtml(item.url) + '"><i data-lucide="file-text"></i><span><strong>' + escapeHtml(item.title) + '</strong><small>' + escapeHtml([item.type, item.category].filter(Boolean).join(' • ')) + '</small></span><i data-lucide="chevron-right"></i></a>'; }).join('') + '</div>';
        }

        function followUpsHtml(followUps) {
            if (!followUps || !followUps.length) return '';
            return '<div class="ka-widget__follow-ups"><strong>' + escapeHtml(tr('You may also ask')) + '</strong>' + followUps.slice(0, 2).map(function (item) { return '<button type="button" class="ka-starter ka-follow-up" data-question="' + escapeHtml(item.question) + '">' + escapeHtml(item.question) + '</button>'; }).join('') + '</div>';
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
            if (!result) throw new Error(tr('The answer was interrupted. Please try again.'));
            return result;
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

        function appendMessage(role, text, sources, messageId, timestamp, related, followUps) {
            var empty = messages.querySelector('.ka-widget__empty');
            if (empty) empty.remove();
            ensureDateSeparator(timestamp);
            var article = document.createElement('article');
            article.className = 'ka-widget__message ka-widget__message--' + (role === 'user' ? 'user' : 'assistant');
            if (messageId) article.dataset.messageId = String(messageId);
            if (timestamp && timestamp.date_key) article.dataset.messageDate = timestamp.date_key;
            if (timestamp && timestamp.date_label) article.dataset.messageDateLabel = timestamp.date_label;
            article.innerHTML = '<div class="ka-widget__message-meta"><span class="ka-widget__message-label">' + (role === 'user' ? tr('You') : (course ? tr('Assistant') : tr('Tari'))) + '</span>' + timestampHtml(timestamp) + '</div><div class="ka-widget__bubble">' + escapeHtml(text).replace(/\n/g, '<br>') + '</div>' + (sources && sources.length ? '<div class="ka-widget__sources"><strong><span>' + sourcesHeading(sources) + '</span>' + (tariUrl ? '<img src="' + escapeHtml(tariUrl) + 'body-pointing.webp" width="38" height="46" alt="" aria-hidden="true" loading="lazy">' : '') + '</strong>' + sources.map(sourceHtml).join('') + '</div>' : '') + relatedHtml(related) + followUpsHtml(followUps) + (role === 'assistant' && messageId ? '<div class="ka-widget__feedback" aria-label="' + escapeHtml(tr('Rate this answer')) + '"><span>' + escapeHtml(tr('Was this helpful?')) + '</span><button type="button" data-rating="1" title="' + escapeHtml(tr('Helpful')) + '" aria-label="' + escapeHtml(tr('Helpful')) + '">👍</button><button type="button" data-rating="-1" title="' + escapeHtml(tr('Not helpful')) + '" aria-label="' + escapeHtml(tr('Not helpful')) + '">👎</button></div>' : '');
            messages.appendChild(article);
            renderLucide(article);
            messages.scrollTop = messages.scrollHeight;
            return article;
        }

        // a practice quiz: questions to answer, each with its options; the learner sees at once which was right and why (nothing is kept)
        function appendQuiz(quiz) {
            var quizDone = 0, quizRight = 0, quizTotal = (quiz || []).length;
            (quiz || []).forEach(function (item, index) {
                var card = document.createElement('div');
                card.className = 'ka-widget__quiz';
                var title = document.createElement('strong');
                title.textContent = (index + 1) + '. ' + item.question;
                card.appendChild(title);
                var feedback = document.createElement('div');
                feedback.className = 'ka-widget__quiz-feedback';
                var buttons = [];
                item.options.forEach(function (option, optionIndex) {
                    var button = document.createElement('button');
                    button.type = 'button';
                    button.className = 'ka-widget__quiz-option';
                    button.textContent = String.fromCharCode(65 + optionIndex) + '. ' + option;
                    button.addEventListener('click', function () {
                        buttons.forEach(function (other, i) {
                            other.disabled = true;
                            if (i === item.answer) other.classList.add('is-correct');
                        });
                        if (optionIndex !== item.answer) button.classList.add('is-wrong');
                        quizDone++;
                        if (optionIndex === item.answer) quizRight++;
                        // clapping for a right answer, thinking for a wrong one, jubilation when the whole quiz is right
                        if (quizDone === quizTotal && quizRight === quizTotal) setPose('jubilating', 'smiling');
                        else setPose(optionIndex === item.answer ? 'clapping' : 'thinking', 'smiling');
                        feedback.textContent = (optionIndex === item.answer ? tr('Correct.') + ' ' : tr('Not quite.') + ' ') + (item.explanation || '');
                    });
                    buttons.push(button);
                    card.appendChild(button);
                });
                card.appendChild(feedback);
                messages.appendChild(card);
            });
            messages.scrollTop = messages.scrollHeight;
        }

        var courseStatusLoaded = false;
        async function loadCourseStatus() {
            if (!course || courseStatusLoaded || !course.statusUrl) return;
            courseStatusLoaded = true;
            try {
                var separator = course.statusUrl.indexOf('?') === -1 ? '?' : '&';
                var response = await fetch(course.statusUrl + separator + 'course_id=' + encodeURIComponent(course.id) + '&authentic_request=' + encodeURIComponent(root.dataset.authenticRequest), {credentials: 'same-origin'});
                var json = await response.json();
                if (!json.success) throw new Error(json.message || tr('The course help is unavailable.'));
                courseReadable = !!json.data.readable;
                if (json.data.course) course.name = json.data.course;
                root.querySelectorAll('.ka-course-action').forEach(function (button) { button.disabled = !courseReadable; });
                var subtitle = root.querySelector('.ka-widget__identity small');
                if (subtitle) subtitle.textContent = course.name;
                if (!messages.querySelector('.ka-widget__message')) { messages.innerHTML = emptyHtml(); renderLucide(messages); }
            } catch (error) {
                status.textContent = error.message || tr('The course help is unavailable.');
                root.querySelectorAll('.ka-course-action').forEach(function (button) { button.disabled = true; });
            }
        }

        function setConversation(id) {
            conversationId = parseInt(id || '0', 10) || 0;
            storeConversation(conversationId);
            if (conversationList) conversationList.querySelectorAll('.ka-widget__conversation').forEach(function (item) {
                var active = parseInt(item.dataset.conversationId || '0', 10) === conversationId;
                item.classList.toggle('is-active', active);
                var openButton = item.querySelector('.ka-widget__conversation-open');
                if (openButton && active) openButton.setAttribute('aria-current', 'true');
                else if (openButton) openButton.removeAttribute('aria-current');
            });
        }

        async function loadConversation(id) {
            if (id !== undefined) setConversation(id);
            if (conversationId && renderedConversationId === conversationId) return;
            if (!conversationId || loadingConversation) {
                if (!conversationId && !messages.children.length) {
                    messages.innerHTML = emptyHtml();
                    renderLucide(messages);
                }
                return;
            }
            loadingConversation = true;
            status.textContent = tr('Loading conversation…');
            try {
                var separator = root.dataset.stateUrl.indexOf('?') === -1 ? '?' : '&';
                var response = await fetch(root.dataset.stateUrl + separator + 'conversation_id=' + encodeURIComponent(conversationId) + '&authentic_request=' + encodeURIComponent(root.dataset.authenticRequest), {credentials: 'same-origin'});
                var json = await response.json();
                if (!json.success) throw new Error(json.message || tr('Conversation unavailable.'));
                messages.innerHTML = '';
                json.data.messages.forEach(function (message) {
                    appendMessage(message.role, message.message, message.sources || [], message.id, message);
                });
                if (!json.data.messages.length) {
                    messages.innerHTML = emptyHtml();
                    renderLucide(messages);
                }
                setConversation(json.data.conversation_id);
                renderedConversationId = conversationId;
            } catch (error) {
                setConversation(0);
                renderedConversationId = 0;
                messages.innerHTML = emptyHtml();
                renderLucide(messages);
            } finally {
                status.textContent = '';
                loadingConversation = false;
            }
        }

        function conversationHtml(conversation) {
            var archived = !!conversation.archived;
            return '<div role="listitem" class="ka-widget__conversation' + (parseInt(conversation.id, 10) === conversationId ? ' is-active' : '') + '" data-conversation-id="' + escapeHtml(conversation.id) + '" data-conversation-title="' + escapeHtml(conversation.title) + '"><button type="button" class="ka-widget__conversation-open"' + (archived ? ' disabled' : '') + (parseInt(conversation.id, 10) === conversationId ? ' aria-current="true"' : '') + '><span class="ka-widget__conversation-title" title="' + escapeHtml(conversation.title) + '">' + escapeHtml(conversation.title || tr('New Chat')) + '</span><time class="ka-widget__conversation-time" datetime="' + escapeHtml(conversation.updated_at_iso) + '" title="' + escapeHtml(conversation.updated_at_title) + '">' + escapeHtml(conversation.updated_at_display) + '</time></button><button type="button" class="ka-widget__conversation-menu" title="' + escapeHtml(tr('Conversation actions')) + '" aria-label="' + escapeHtml(tr('Actions for {title}', {title: conversation.title})) + '"><i data-lucide="ellipsis-vertical"></i></button><div class="ka-widget__conversation-popover" hidden><button type="button" class="ka-widget__conversation-rename"><i data-lucide="pencil"></i> ' + escapeHtml(tr('Rename chat')) + '</button>' + (archived ? '<button type="button" class="ka-widget__conversation-restore"><i data-lucide="undo-2"></i> ' + escapeHtml(tr('Restore chat')) + '</button>' : '<button type="button" class="ka-widget__conversation-archive"><i data-lucide="archive"></i> ' + escapeHtml(tr('Archive chat')) + '</button>') + '</div></div>';
        }

        // The list's loading state. Rows follow .ka-widget__conversation (a title, a time and a menu slot), drawn as grey bones.
        function conversationSkeletonHtml(count) {
            var row = '<div class="ka-widget__conversation" aria-hidden="true"><button type="button" class="ka-widget__conversation-open" disabled>'
                + '<span class="ka-widget__conversation-title"><span class="ka-skeleton-bone ka-skeleton-conv__title"></span></span>'
                + '<span class="ka-widget__conversation-time"><span class="ka-skeleton-bone ka-skeleton-conv__time"></span></span>'
                + '</button><span class="ka-widget__conversation-menu ka-skeleton-bone"></span></div>';
            return '<div class="ka-skeleton-conv" role="status" aria-label="Loading conversations">' + new Array(count + 1).join(row) + '</div>';
        }

        async function loadConversationList(force) {
            if (!conversationList || !root.dataset.conversationsUrl || loadingConversations || (conversationsLoaded && !force)) return;
            loadingConversations = true;
            if (!conversationsLoaded) conversationList.innerHTML = conversationSkeletonHtml(4);
            try {
                var separator = root.dataset.conversationsUrl.indexOf('?') === -1 ? '?' : '&';
                var response = await fetch(root.dataset.conversationsUrl + separator + 'status=' + encodeURIComponent(conversationMode) + (course ? '&course_id=' + encodeURIComponent(course.id) : '') + '&authentic_request=' + encodeURIComponent(root.dataset.authenticRequest), {credentials: 'same-origin'});
                var json = await response.json();
                if (!json.success) throw new Error(json.message || tr('Conversations unavailable.'));
                var items = json.data.conversations || [];
                conversationList.innerHTML = items.length ? items.map(conversationHtml).join('') : '<div class="ka-widget__conversation-empty"><strong>' + (conversationMode === 'archived' ? tr('No archived chats') : tr('No active chats')) + '</strong>' + (conversationMode === 'archived' ? '<span>Chats you archive will appear here.</span>' : '') + '</div>';
                renderLucide(conversationList);
                conversationsLoaded = true;
            } catch (ignore) {
                conversationList.innerHTML = '<div class="ka-widget__conversation-empty">Could not load conversations.</div>';
            } finally {
                loadingConversations = false;
            }
        }

        async function resetConversationState() {
            var separator = root.dataset.stateUrl.indexOf('?') === -1 ? '?' : '&';
            var response = await fetch(root.dataset.stateUrl + separator + 'conversation_id=0&authentic_request=' + encodeURIComponent(root.dataset.authenticRequest), {credentials: 'same-origin'});
            var json = await response.json();
            if (!json.success) throw new Error(json.message || tr('Could not start a new chat.'));
            setConversation(0);
            renderedConversationId = 0;
        }

        async function startNewConversation() {
            status.textContent = tr('Starting a new chat…');
            newChatControls.forEach(function (control) { control.disabled = true; });
            try {
                await Promise.all([resetConversationState(), refreshSuggestions()]);
                messages.innerHTML = emptyHtml();
                renderLucide(messages);
                setSidebar(false, false);
                input.focus();
            } catch (error) {
                status.textContent = error.message || tr('Could not start a new chat.');
                return;
            } finally {
                newChatControls.forEach(function (control) { control.disabled = false; });
            }
            status.textContent = '';
        }

        async function postConversationAction(url, id, extra) {
            var data = new FormData();
            data.append('authentic_request', root.dataset.authenticRequest);
            data.append('conversation_id', String(id));
            Object.keys(extra || {}).forEach(function (key) { data.append(key, extra[key]); });
            var response = await fetch(url, {method: 'POST', body: data, credentials: 'same-origin'});
            var json = await response.json();
            if (!json.success) throw new Error(json.message || tr('The conversation could not be updated.'));
            return json;
        }

        function setConversationMode(mode) {
            conversationMode = mode === 'archived' ? 'archived' : 'active';
            conversationsLoaded = false;
            if (sidebarLabel) sidebarLabel.textContent = conversationMode === 'archived' ? tr('Archived Chats') : tr('Recent Chats');
            if (archiveView) {
                archiveView.dataset.status = conversationMode === 'archived' ? 'active' : 'archived';
                archiveView.innerHTML = conversationMode === 'archived' ? '<i data-lucide="chevron-left"></i><span>Recent Chats</span>' : '<i data-lucide="archive"></i><span>Archived Chats</span><i data-lucide="chevron-right"></i>';
                renderLucide(archiveView);
            }
            loadConversationList(true);
        }

        function setSidebar(open, returnFocus) {
            if (!sidebarToggle || !sidebar) return;
            panel.classList.toggle('is-sidebar-open', open);
            sidebarToggle.setAttribute('aria-expanded', String(open));
            sidebarToggle.setAttribute('aria-label', open ? tr('Hide conversations') : tr('Show conversations'));
            sidebar.setAttribute('aria-hidden', String(!open));
            if (open) {
                loadConversationList(false);
                window.setTimeout(function () { if (newChat) newChat.focus(); }, 250);
            } else if (returnFocus) sidebarToggle.focus();
        }

        function openPanel() {
            panel.classList.add('is-open');
            panel.setAttribute('aria-hidden', 'false');
            trigger.setAttribute('aria-expanded', 'true');
            trigger.setAttribute('aria-label', tr('Close Knowledge Assistant'));
            document.body.classList.add('ka-widget-open');
            setPose('hello', 'smiling');
            loadCourseStatus();
            loadConversation().then(function () {
                input.focus();
            });
        }

        function closePanel() {
            setSidebar(false, false);
            panel.classList.remove('is-open');
            panel.setAttribute('aria-hidden', 'true');
            trigger.setAttribute('aria-expanded', 'false');
            trigger.setAttribute('aria-label', tr('Open Knowledge Assistant'));
            document.body.classList.remove('ka-widget-open');
            trigger.focus();
        }

        function togglePanel() {
            if (panel.classList.contains('is-open')) closePanel();
            else openPanel();
        }

        trigger.addEventListener('click', togglePanel);
        if (close) close.addEventListener('click', closePanel);
        if (sidebarToggle) sidebarToggle.addEventListener('click', function () {
            setSidebar(!panel.classList.contains('is-sidebar-open'), true);
        });
        if (sidebarClose) sidebarClose.addEventListener('click', function () { setSidebar(false, true); });
        if (sidebarScrim) sidebarScrim.addEventListener('click', function () { setSidebar(false, true); });
        if (archiveView) archiveView.addEventListener('click', function () { setConversationMode(archiveView.dataset.status); });
        if (expand) expand.addEventListener('click', function () {
            window.location.href = root.dataset.fullUrl + (conversationId ? '&conversation_id=' + encodeURIComponent(conversationId) : '');
        });
        newChatControls.forEach(function (control) {
            control.addEventListener('click', startNewConversation);
        });

        root.addEventListener('click', async function (event) {
            var menu = event.target.closest('.ka-widget__conversation-menu');
            if (menu) {
                var popover = menu.parentNode.querySelector('.ka-widget__conversation-popover');
                var open = popover.hidden;
                conversationList.querySelectorAll('.ka-widget__conversation-popover').forEach(function (item) { item.hidden = true; });
                popover.hidden = !open;
                return;
            }
            var archiveAction = event.target.closest('.ka-widget__conversation-archive');
            if (archiveAction) {
                pendingArchiveId = parseInt(archiveAction.closest('.ka-widget__conversation').dataset.conversationId, 10);
                confirmDialog.hidden = false;
                confirmDialog.querySelector('.ka-widget__confirm-archive').focus();
                return;
            }
            var renameAction = event.target.closest('.ka-widget__conversation-rename');
            if (renameAction) {
                pendingRenameRow = renameAction.closest('.ka-widget__conversation');
                pendingRenameRow.querySelector('.ka-widget__conversation-popover').hidden = true;
                renameInput.value = pendingRenameRow.dataset.conversationTitle || pendingRenameRow.querySelector('.ka-widget__conversation-title').textContent;
                renameError.textContent = ''; renameDialog.hidden = false; renameInput.focus(); renameInput.select();
                return;
            }
            if (event.target.closest('.ka-widget__confirm-cancel')) { confirmDialog.hidden = true; pendingArchiveId = 0; return; }
            if (event.target.closest('.ka-widget__confirm-archive') && pendingArchiveId) {
                try {
                    await postConversationAction(root.dataset.archiveUrl, pendingArchiveId);
                    if (conversationId === pendingArchiveId) {
                        await resetConversationState(); await refreshSuggestions(); messages.innerHTML = emptyHtml(); renderLucide(messages);
                    }
                    confirmDialog.hidden = true; pendingArchiveId = 0; status.textContent = tr('Chat archived.');
                    await loadConversationList(true);
                    window.setTimeout(function () { status.textContent = ''; }, 2200);
                } catch (error) { confirmDialog.hidden = true; pendingArchiveId = 0; status.textContent = error.message; }
                return;
            }
            var restoreAction = event.target.closest('.ka-widget__conversation-restore');
            if (restoreAction) {
                var restoreId = parseInt(restoreAction.closest('.ka-widget__conversation').dataset.conversationId, 10);
                try { await postConversationAction(root.dataset.restoreUrl, restoreId); status.textContent = tr('Chat restored.'); await loadConversationList(true); window.setTimeout(function () { status.textContent = ''; }, 2200); }
                catch (error) { status.textContent = error.message; }
                return;
            }
            var conversation = event.target.closest('.ka-widget__conversation-open');
            if (conversation) {
                var selectedId = parseInt(conversation.closest('.ka-widget__conversation').dataset.conversationId || '0', 10);
                if (!selectedId || loadingConversation) return;
                if (selectedId === conversationId) {
                    setSidebar(false, false);
                    input.focus();
                    return;
                }
                setSidebar(false, false);
                await loadConversation(selectedId);
                input.focus();
                return;
            }
            var feedback = event.target.closest('.ka-widget__feedback button');
            if (feedback) {
                var message = feedback.closest('.ka-widget__message');
                if (!message || !message.dataset.messageId || !root.dataset.feedbackUrl) return;
                var feedbackData = new FormData();
                feedbackData.append('authentic_request', root.dataset.authenticRequest);
                feedbackData.append('message_id', message.dataset.messageId);
                feedbackData.append('rating', feedback.dataset.rating);
                feedback.disabled = true;
                if (feedback.dataset.rating === '1') setPose('thumbsup', 'smiling');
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

        renameForm.addEventListener('submit', async function (event) {
            event.preventDefault();
            if (!pendingRenameRow) return;
            var title = renameInput.value.trim();
            if (!title) { renameError.textContent = tr('Chat title is required.'); return; }
            try {
                var json = await postConversationAction(root.dataset.renameUrl, pendingRenameRow.dataset.conversationId, {title: title});
                conversationList.querySelectorAll('.ka-widget__conversation[data-conversation-id="' + json.data.conversation_id + '"]').forEach(function (row) {
                    row.dataset.conversationTitle = json.data.title;
                    var titleNode = row.querySelector('.ka-widget__conversation-title');
                    titleNode.textContent = json.data.title; titleNode.title = json.data.title;
                    var menuButton = row.querySelector('.ka-widget__conversation-menu');
                    if (menuButton) menuButton.setAttribute('aria-label', tr('Actions for {title}', {title: json.data.title}));
                });
                renameDialog.hidden = true; pendingRenameRow = null; status.textContent = tr('Chat renamed.');
                window.setTimeout(function () { status.textContent = ''; }, 2200);
            } catch (error) { renameError.textContent = error.message; }
        });
        renameDialog.querySelector('.ka-widget__rename-cancel').addEventListener('click', function () { renameDialog.hidden = true; pendingRenameRow = null; });

        if (window.KnowledgeAssistantSuggestions) window.KnowledgeAssistantSuggestions.bind(root, form, input, '.ka-starter', function () {
            return send.disabled || loadingConversation;
        });

        // mode: auto (a question), summary or quiz: the last two are buttons of the course help and need no question
        async function submitQuestion(question, mode) {
            if ((!question && mode !== 'summary' && mode !== 'quiz') || send.disabled) return;
            setPose('thinking');
            var shown = question || (mode === 'quiz' ? tr('Give me a practice quiz.') : tr('Summarise this course.'));
            var userArticle = appendMessage('user', shown, [], null, localTimestamp());
            input.value = '';
            send.disabled = true;
            status.textContent = course ? tr('Reading the course…') : tr('Searching Knowledge Repository…');
            var data = new FormData();
            data.append('authentic_request', root.dataset.authenticRequest);
            data.append('question', question);
            if (course) {
                data.append('course_id', course.id);
                data.append('mode', mode || 'auto');
                data.append('conversation_id', conversationId ? String(conversationId) : 'new');
            } else if (conversationId) data.append('conversation_id', String(conversationId));
            if (mode !== 'quiz') data.append('stream', '1');
            var writing = null;
            var written = '';
            var answered = false;
            var mood = '';
            var failed = false;
            try {
                var response = await fetch(course ? course.askUrl : root.dataset.askUrl, {
                    method: 'POST',
                    body: data,
                    credentials: 'same-origin'
                });
                var json = await readAnswer(response, function (text) {
                    if (!writing) {
                        setPose('explaining');
                        writing = appendMessage('assistant', '', [], null, localTimestamp());
                        status.textContent = tr('Writing answer…');
                    }
                    written += text;
                    writing.querySelector('.ka-widget__bubble').innerHTML = escapeHtml(written).replace(/\n/g, '<br>');
                    messages.scrollTop = messages.scrollHeight;
                });
                // the finished answer replaces the one being written: it has the sources, the rating buttons and the follow-up questions
                if (writing) { writing.remove(); writing = null; }
                if (!json.success) throw new Error(json.message || tr('Unable to answer.'));
                if (json.data.user_message) updateMessageTimestamp(userArticle, json.data.user_message);
                setConversation(json.data.conversation_id);
                renderedConversationId = conversationId;
                appendMessage('assistant', json.data.answer, json.data.sources || [], json.data.message_id, json.data.assistant_message, json.data.related || [], json.data.follow_ups || []);
                if (json.data.quiz && json.data.quiz.length) appendQuiz(json.data.quiz);
                mood = json.data.mood || '';
                answered = true;
                loadConversationList(true);
            } catch (error) {
                if (writing) writing.remove();
                failed = true;
                appendMessage('assistant', error.message || tr('The assistant could not answer right now.'), [], null, localTimestamp());
            } finally {
                // the gesture follows the reason: sorry, no, hello, thumbs up for thanks, otherwise she explains; then she rests
                var pose = failed ? 'sad' : !answered ? 'smiling' : mood === 'sorry' ? 'sad' : mood || (/\b(thanks|thank you|thx)\b/i.test(shown) ? 'thumbsup' : 'explaining');
                if (pose === 'smiling') setPose('smiling'); else setPose(pose, 'smiling', pose === 'sad' ? 6000 : 4200);
                status.textContent = '';
                send.disabled = false;
                input.focus();
            }
        }

        form.addEventListener('submit', function (event) {
            event.preventDefault();
            submitQuestion(input.value.trim(), 'auto');
        });

        root.addEventListener('click', function (event) {
            var action = event.target.closest('.ka-course-action');
            if (action && !action.disabled && !send.disabled) submitQuestion('', action.dataset.mode);
        });

        input.addEventListener('input', function () { if (!send.disabled) setPose(input.value.trim() ? 'listening' : 'smiling'); });
        input.addEventListener('blur', function () { if (!send.disabled) setPose('smiling'); });

        input.addEventListener('keydown', function (event) {
            if (event.key === 'Enter' && event.shiftKey) return;
            if (event.key === 'Enter' && !event.shiftKey && !event.isComposing) {
                event.preventDefault();
                if (!input.value.trim()) return;
                form.requestSubmit();
            }
        });

        document.addEventListener('keydown', function (event) {
            if (event.key !== 'Escape' || !panel.classList.contains('is-open')) return;
            if (renameDialog && !renameDialog.hidden) { renameDialog.hidden = true; pendingRenameRow = null; return; }
            if (confirmDialog && !confirmDialog.hidden) { confirmDialog.hidden = true; pendingArchiveId = 0; return; }
            if (panel.classList.contains('is-sidebar-open')) setSidebar(false, true);
            else closePanel();
        });

        setConversation(conversationId);
    });
}());
