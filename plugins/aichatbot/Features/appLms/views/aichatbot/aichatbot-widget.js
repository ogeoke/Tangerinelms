(function () {

    /* ===============================
       GLOBAL CLICK HANDLER
    =============================== */

    document.addEventListener('click', function (e) {

        const drawer = document.getElementById('ai-drawer');
        const overlay = document.getElementById('ai-drawer-overlay');

        /* ===============================
           WIDGET OPEN / CLOSE
        =============================== */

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

        /* ===============================
           DRAWER TOGGLE
        =============================== */

        if (e.target.closest('.ai-menu-btn')) {
            toggleDrawer(true);
            return;
        }

        if (e.target.closest('#ai-drawer-overlay')) {
            toggleDrawer(false);
            return;
        }

        /* ===============================
           NEW CHAT
        =============================== */

        if (e.target.closest('#ai-new-chat-btn')) {

            fetch('ajax.server.php?r=lms/aichatbot/newchat')
                .then(res => res.json())
                .then(() => {
                    toggleDrawer(false);
                    loadHistory();
                    loadConversationList();
                });

            return;
        }

        /* ===============================
           CLOSE DRAWER IF CLICK OUTSIDE
        =============================== */

        if (drawer && drawer.classList.contains('open')) {

            if (!e.target.closest('#ai-drawer') &&
                !e.target.closest('.ai-menu-btn')) {

                toggleDrawer(false);
            }
        }

    });


    /* ===============================
       ESC KEY CLOSE DRAWER
    =============================== */

    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape') {
            toggleDrawer(false);
        }
    });


    /* ===============================
       ENTER KEY SEND
    =============================== */

    document.addEventListener('keydown', function (e) {
        if (e.key === 'Enter' && e.target.id === 'ai-input') {
            e.preventDefault();
            sendAI();
        }
    });


    /* ===============================
       TOGGLE WIDGET
    =============================== */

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


    /* ===============================
       TOGGLE DRAWER
    =============================== */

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


    /* ===============================
       SEND MESSAGE
    =============================== */

    function sendAI() {

        const input = document.getElementById('ai-input');
        const chatBody = document.getElementById('ai-chat-body');

        if (!input || !chatBody) return;

        const message = input.value.trim();
        if (!message) return;

        appendMessage(message, 'user', chatBody);
        input.value = '';

        showTyping(chatBody);

        fetch('ajax.server.php?r=lms/aichatbot/send', {
            method: 'POST',
            body: new URLSearchParams({message})
        })
            .then(res => res.json())
            .then(data => {
                removeTyping();
                appendMessage(data.message, 'bot', chatBody);
            })
            .catch(() => {
                removeTyping();
                appendMessage('Something went wrong. Please try again.', 'bot', chatBody);
            });
    }


    /* ===============================
       LOAD CHAT HISTORY
    =============================== */

    function loadHistory() {

        fetch('ajax.server.php?r=lms/aichatbot/loadhistory')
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
                    appendMessage(msg.message, msg.sender, chatBody);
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


    /* ===============================
       LOAD CONVERSATION LIST
    =============================== */

    function loadConversationList() {

        fetch('ajax.server.php?r=lms/aichatbot/listconversations')
            .then(res => res.json())
            .then(list => {

                const container = document.getElementById('ai-conversation-list');
                if (!container) return;

                container.innerHTML = '';

                list.forEach(conv => {

                    const item = document.createElement('div');
                    item.className = 'ai-conversation-item';
                    item.innerText = conv.title || 'Conversation #' + conv.id;

                    item.addEventListener('click', function () {
                        loadSpecificConversation(conv.id);
                        toggleDrawer(false);
                    });

                    container.appendChild(item);
                });
            });
    }


    /* ===============================
       LOAD SPECIFIC CONVERSATION
    =============================== */

    function loadSpecificConversation(conversationId) {

        fetch('ajax.server.php?r=lms/aichatbot/loadconversation&id=' + conversationId)
            .then(res => res.json())
            .then(messages => {

                const chatBody = document.getElementById('ai-chat-body');
                if (!chatBody) return;

                chatBody.innerHTML = '';

                messages.forEach(msg => {
                    appendMessage(msg.message, msg.sender, chatBody);
                });

                chatBody.scrollTop = chatBody.scrollHeight;
            });
    }


    /* ===============================
       MESSAGE HELPERS
    =============================== */

    function appendMessage(text, type, chatBody) {
        const div = document.createElement('div');
        div.className = 'ai-message ' + type;
        div.innerHTML = text;
        chatBody.appendChild(div);
        chatBody.scrollTop = chatBody.scrollHeight;
    }

    function showTyping(chatBody) {
        const typing = document.createElement('div');
        typing.className = 'ai-typing';
        typing.id = 'ai-typing';
        typing.innerText = 'AI is typing...';
        chatBody.appendChild(typing);
        chatBody.scrollTop = chatBody.scrollHeight;
    }

    function removeTyping() {
        const t = document.getElementById('ai-typing');
        if (t) t.remove();
    }

})();
