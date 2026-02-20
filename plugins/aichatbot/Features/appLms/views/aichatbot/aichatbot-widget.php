<!-- Floating Button -->
<div id="ai-widget-button" class="ai-float-pill">
    <i class="fa fa-robot"></i>
    <span>KR AI</span>
</div>

<!-- Chat Container -->
<div id="ai-widget-container">
    <!-- DRAWER OVERLAY -->
    <div class="ai-drawer-overlay" id="ai-drawer-overlay"></div>

    <!-- SLIDE DRAWER -->
    <div class="ai-drawer" id="ai-drawer">

        <div class="ai-drawer-header">
            <div class="ai-drawer-title">
                <strong>Knowledge Repository AI</strong>
                <small>Internal Sources Only</small>
            </div>
        </div>

        <button id="ai-new-chat-btn" class="ai-drawer-action">
            <i class="fa-solid fa-plus"></i> New Chat
        </button>

        <button class="ai-drawer-action" id="ai-view-sources">
            <i class="fa fa-book"></i> View Knowledge Sources
        </button>

        <button class="ai-drawer-action" id="ai-clear-history">
            <i class="fa fa-trash"></i> Clear History
        </button>

        <button class="ai-drawer-action d-none" id="ai-escalate">
            <i class="fa fa-user-shield"></i> Escalate Question
        </button>

        <div class="ai-conversation-list" id="ai-conversation-list">
            <!-- Conversations dynamically loaded -->
        </div>

    </div>

    <!-- HERO HEADER -->
    <div class="ai-header-hero">

        <button class="ai-menu-btn" aria-label="Menu">
            <i class="fa-solid fa-bars"></i>
        </button>

        <button class="ai-close-btn" aria-label="Close">
            <i class="fa-solid fa-xmark"></i>
        </button>

        <div class="ai-hero-content">
            <div class="ai-avatar">
                <!-- Reuse same SVG smaller -->
                <svg viewBox="0 0 851 851">
                    <!-- Main Bot Body -->
                    <path fill="#currentColor" fill-rule="evenodd"
                          d="m702.6 424.8c0 21.5-0.9 38.8-2.1 52.1-1.9 20.5-18.1 36.9-38.7 38.8q-1.2 0.2-2.5 0.3c-5.6 30.5-30.9 53.9-62.2 56.9-37.3 3.4-92.7 7-164.4 7-74.5 0-128.7-3.3-164.6-6.7-31.5-2.9-56.8-26.6-62.3-57.3q-1.1-0.1-2.2-0.2c-20.6-1.9-36.8-18.3-38.7-38.8-1.2-13.3-2.1-30.6-2.1-52.1 0-21 1-38.5 2.3-52.1 0.9-9.7 5-18.5 11.3-25.2v-45.3c0-5.6 4.5-10.2 10.1-10.2 2.8 0 5.3 1.2 7.2 3 1.8 1.8 2.9 4.4 2.9 7.2v33.1q3.5-0.9 7.2-1.3 1.1-0.1 2.3-0.2c5.5-30.6 30.8-54.2 62.3-57.1 37.2-3.5 92.7-7 164.3-7 74.5 0 128.7 3.3 164.6 6.6 31.6 3 57 26.8 62.3 57.5q1 0.1 2 0.2 3.7 0.4 7.2 1.3v-33.1c0-2.8 1.1-5.4 2.9-7.2 1.9-1.8 4.4-3 7.2-3 5.6 0 10.2 4.6 10.2 10.2v45.3c6.2 6.7 10.3 15.5 11.2 25.2 1.3 13.6 2.3 31.1 2.3 52.1zm-71.2 0c0-29.9-1.1-57.6-3.3-82.3-1.7-17.9-15.9-32.1-33.8-33.8-31.8-3-85.6-6.5-161.6-6.5-72.5 0-127.7 3.7-161.3 6.8-17.9 1.7-32.1 15.9-33.8 33.8-2.4 25.6-3.6 53.2-3.6 82 0 29.8 1.1 57.4 3.3 82 1.6 18.1 15.8 32.4 33.8 34.1 45.6 4.2 101.5 6.5 161.6 6.5 72.5 0 127.8-3.8 161.4-6.9 17.8-1.7 32-15.8 33.7-33.7 2.4-25.6 3.6-53.2 3.6-82z"/>

                    <!-- Eyes -->
                    <path fill="#currentColor"
                          d="m320.3 374.1c-15.7 0-28.4 12.7-28.4 28.4v31.5c0 15.6 12.7 28.3 28.4 28.3 15.6 0 28.3-12.7 28.3-28.3v-31.5c0-15.7-12.7-28.4-28.3-28.4z"/>

                    <path fill="#currentColor"
                          d="m545.1 374.1c-15.6 0-28.3 12.7-28.3 28.4v31.5c0 15.6 12.7 28.3 28.3 28.3 15.7 0 28.4-12.7 28.4-28.3v-31.5c0-15.7-12.7-28.4-28.4-28.4z"/>

                    <!-- Smile -->
                    <path fill="#currentColor"
                          d="m455.6 451.7h-45.8c-4.9 0-8.5 4.8-7 9.6 4 12.6 15.9 21.8 29.9 21.8 8.7 0 16.5-3.5 22.2-9.2 3.5-3.5 6.2-7.8 7.7-12.6 1.5-4.8-2.1-9.6-7-9.6z"/>
                </svg>
            </div>

            <h3 class="ai-title">
                <?php echo htmlspecialchars($greeting); ?> <?php echo htmlspecialchars($firstName); ?> 👋
            </h3>

            <p class="ai-subtitle">
                I’m your <strong>Knowledge Repository AI</strong>.
            </p>

            <p class="ai-subtitle-small">
                I answer strictly from approved internal policies, SOPs, manuals and course materials.
            </p>

            <div class="ai-trust-badge">
                🔒 Internal Knowledge Only
            </div>

        </div>

    </div>

    <!-- CHAT BODY -->
    <div class="ai-body" id="ai-chat-body">
        <div class="ai-message bot">
            <p>
                You can ask about <strong>policies, SOPs, compliance, procedures, or course content</strong>.
            </p>
            <p>
                I respond using approved internal knowledge sources only.
            </p>
        </div>
    </div>

    <!-- FOOTER -->
    <div class="ai-footer">
        <input type="text" id="ai-input" placeholder="Type your question..." />
        <button id="ai-send-btn">➜</button>
    </div>

    <div class="ai-powered-note">
        Powered by internal knowledge repository • No external internet responses
    </div>

</div>
