(function () {
    function getAiChatbotUrl(action) {
        const ajaxServer = window.aiChatbotAjaxServer || 'ajax.server.php';

        return ajaxServer + '?r=lms/aichatbot/' + action;
    }

    document.addEventListener('click', function (e) {

        const drawer = document.getElementById('ai-drawer');
        const overlay = document.getElementById('ai-drawer-overlay');

        if (e.target.closest('#ai-widget-button')) {
            toggleWidget(true);
            return;
        }

        if (e.target.closest('.ai-close-btn')) {
            toggleWidget(false);
            return;
        }

        if (e.target.closest('#ai-send-btn')) {
            sendAI();
            return;
        }

        const feedbackBtn = e.target.closest('.ai-feedback-btn');
        if (feedbackBtn) {

            const messageId = feedbackBtn.dataset.id;
            const rating = parseInt(feedbackBtn.dataset.rating, 10);

            const container = feedbackBtn.closest('.ai-feedback');

            if (!messageId || isNaN(rating)) return;

            container.querySelectorAll('.ai-feedback-btn')
                .forEach(b => b.classList.remove('active'));

            feedbackBtn.classList.add('active');
            container.classList.add('rated');

            fetch(getAiChatbotUrl('rate'), {
                method: 'POST',
                body: new URLSearchParams({
                    id: messageId,
                    rating: rating
                })
            });

            return;
        }

        if (e.target.closest('#ai-view-sources')) {

            fetch(getAiChatbotUrl('knowledgesources'))
                .then(res => res.json())
                .then(data => {

                    if (!data || data.status !== 'ok') return;

                    const list = data.sources
                        .map(doc => `<li><strong>${doc.title}</strong></li>`)
                        .join('');

                    const chatBody = document.getElementById('ai-chat-body');

                    appendMessage(`
                <p><strong>Available Knowledge Sources:</strong></p>
                <ul>${list}</ul>
            `, 'bot', chatBody);

                    toggleDrawer(false);
                });

            return;
        }

        if (e.target.closest('#ai-clear-history')) {

            if (!confirm('Clear all chat history?')) return;

            fetch(getAiChatbotUrl('clearhistory'))
                .then(res => res.json())
                .then(() => {

                    const chatBody = document.getElementById('ai-chat-body');
                    chatBody.innerHTML = '';

                    appendMessage(
                        '<p>Your chat history has been cleared.</p>',
                        'bot',
                        chatBody
                    );

                    loadConversationList();
                    toggleDrawer(false);
                });

            return;
        }

        if (e.target.closest('.ai-menu-btn')) {
            toggleDrawer(true);
            return;
        }

        if (e.target.closest('#ai-drawer-overlay')) {
            toggleDrawer(false);
            return;
        }

        if (e.target.closest('#ai-new-chat-btn')) {

            fetch(getAiChatbotUrl('newchat'))
                .then(res => res.json())
                .then(() => {
                    toggleDrawer(false);
                    loadHistory();
                    loadConversationList();
                });

            return;
        }

        if (drawer && drawer.classList.contains('open')) {

            if (!e.target.closest('#ai-drawer') &&
                !e.target.closest('.ai-menu-btn')) {

                toggleDrawer(false);
            }
        }

    });


    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape') {
            toggleDrawer(false);
        }
    });


    document.addEventListener('keydown', function (e) {
        if (e.key === 'Enter' && e.target.id === 'ai-input') {
            e.preventDefault();
            sendAI();
        }
    });


    function toggleWidget(open) {

        const widget = document.getElementById('ai-widget-container');
        const button = document.getElementById('ai-widget-button');

        if (!widget || !button) return;

        if (open) {
            widget.style.display = 'flex';
            button.style.display = 'none';
            loadHistory();
        } else {
            widget.style.display = 'none';
            button.style.display = 'flex';
            toggleDrawer(false);
        }
    }


    function toggleDrawer(open) {
        const drawer = document.getElementById('ai-drawer');
        const overlay = document.getElementById('ai-drawer-overlay');

        if (!drawer || !overlay) return;

        if (open) {
            drawer.classList.add('open');
            overlay.classList.add('open');
            loadConversationList();
        } else {
            drawer.classList.remove('open');
            overlay.classList.remove('open');
        }
    }


    function sendAI() {

        const input = document.getElementById('ai-input');
        const chatBody = document.getElementById('ai-chat-body');

        if (!input || !chatBody) return;

        const message = input.value.trim();
        if (!message) return;

        appendMessage(message, 'user', chatBody);
        input.value = '';

        showTyping(chatBody);

        fetch(getAiChatbotUrl('send'), {
            method: 'POST',
            body: new URLSearchParams({message})
        })
            .then(res => res.json())
            .then(data => {
                removeTyping();
                appendMessage(
                    data.message,
                    'bot',
                    chatBody,
                    data.message_id,
                    null,
                    data.message_type
                );
            })
            .catch(() => {
                removeTyping();
                appendMessage('Something went wrong. Please try again.', 'bot', chatBody);
            });
    }


    function loadHistory() {

        fetch(getAiChatbotUrl('loadhistory'))
            .then(res => res.json())
            .then(messages => {

                const chatBody = document.getElementById('ai-chat-body');
                if (!chatBody) return;

                chatBody.innerHTML = '';

                if (!messages || messages.length === 0) {

                    const defaultMsg = document.createElement('div');
                    defaultMsg.className = 'ai-message bot';
                    defaultMsg.innerText = 'Ask me anything from the knowledge repository.';

                    chatBody.appendChild(defaultMsg);
                    return;
                }

                messages.forEach(msg => {
                    appendMessage(
                        msg.message,
                        msg.sender,
                        chatBody,
                        msg.id || null,
                        msg.rating ?? null,
                        msg.message_type || null
                    );
                });

                chatBody.scrollTop = chatBody.scrollHeight;
            })
            .catch(() => {

                const chatBody = document.getElementById('ai-chat-body');
                if (!chatBody) return;

                chatBody.innerHTML = '';

                const defaultMsg = document.createElement('div');
                defaultMsg.className = 'ai-message bot';
                defaultMsg.innerText = 'Ask me anything from the knowledge repository.';

                chatBody.appendChild(defaultMsg);
            });
    }


    function loadConversationList() {

        fetch(getAiChatbotUrl('listconversations'))
            .then(res => res.json())
            .then(list => {

                const container = document.getElementById('ai-conversation-list');
                if (!container) return;

                container.innerHTML = '';

                list.forEach(conv => {

                    const item = document.createElement('div');
                    item.className = 'ai-conversation-item';
                    item.innerText = conv.title || 'Conversation #' + conv.id;

                    if (conv.active) {
                        item.classList.add('active');
                    }

                    item.addEventListener('click', function () {
                        loadSpecificConversation(conv.id);
                    });

                    container.appendChild(item);
                });
            });
    }


    function loadSpecificConversation(conversationId) {

        fetch(getAiChatbotUrl('activateconversation'), {
            method: 'POST',
            body: new URLSearchParams({id: conversationId})
        })
            .then(res => res.json())
            .then(data => {

                if (!data || data.status !== 'ok') return;

                const chatBody = document.getElementById('ai-chat-body');
                if (!chatBody) return;

                chatBody.innerHTML = '';

                data.messages.forEach(msg => {
                    appendMessage(
                        msg.message,
                        msg.sender,
                        chatBody,
                        msg.id || null,
                        msg.rating ?? null,
                        msg.message_type || null
                    );
                });

                chatBody.scrollTop = chatBody.scrollHeight;

                toggleDrawer(false);

                loadConversationList();
            });
    }


    function appendMessage(text, type, chatBody, messageId = null, rating = null, messageType = null){

    const div = document.createElement('div');
        div.className = 'ai-message ' + type;
        div.innerHTML = text;

        if (type === 'bot' && messageId && messageType === 'ai'){
            const feedback = document.createElement('div');
            feedback.className = 'ai-feedback';

            feedback.innerHTML = `
                <button class="ai-feedback-btn" data-rating="1" data-id="${messageId}">
                    <i data-lucide="thumbs-up"></i>
                    <span>Helpful</span>
                </button>
    
                <button class="ai-feedback-btn" data-rating="0" data-id="${messageId}">
                    <i data-lucide="thumbs-down"></i>
                    <span>Not Helpful</span>
                </button>
            `;

            div.appendChild(feedback);
            if (window.lucide && window.lucide.createIcons) {
                window.lucide.createIcons({root: feedback});
            }

            if (rating == 1 || rating == 0) {

                const btn = feedback.querySelector(
                    `.ai-feedback-btn[data-rating="${rating}"]`
                );

                if (btn) {
                    btn.classList.add('active');
                    feedback.classList.add('rated');
                }
            }
        }

        chatBody.appendChild(div);
        chatBody.scrollTop = chatBody.scrollHeight;
    }

    function showTyping(chatBody) {
        const typing = document.createElement('div');
        typing.className = 'ai-typing';
        typing.id = 'ai-typing';
        typing.innerText = 'Bot is typing...';
        chatBody.appendChild(typing);
        chatBody.scrollTop = chatBody.scrollHeight;
    }

    function removeTyping() {
        const t = document.getElementById('ai-typing');
        if (t) t.remove();
    }

})();
