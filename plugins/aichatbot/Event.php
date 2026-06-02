<?php


defined("IN_FORMA") or die('Direct access is forbidden.');

Events::listen('core.ai.widget', function($event) {
    $cssPath = \FormaLms\lib\Get::rel_path('base') . '/plugins/aichatbot/Features/appLms/views/aichatbot/aichatbot-widget.css?v=' . time();
    $jsPath = \FormaLms\lib\Get::rel_path('base') . '/plugins/aichatbot/Features/appLms/views/aichatbot/aichatbot-widget.js?v=' . time();
    $ajaxServer = 'ajax.server.php';

    if (defined('CORE') && CORE === true) {
        $ajaxServer = 'ajax.adm_server.php';
    } elseif (defined('LMS') && LMS === true) {
        $ajaxServer = 'ajax.server.php';
    }

    echo '
    <div id="ai-widget-root"></div>
    <script>
        document.addEventListener("DOMContentLoaded", function() {
            if(!isStylesheetLoaded("aichat-widget.css")){
                var cssLink = document.createElement("link");
                cssLink.rel = "stylesheet";
                cssLink.href = "' . $cssPath . '";
                document.head.appendChild(cssLink);
            }
            if(!isScriptLoaded("aichatbot-widget.js")){
                var jsScript = document.createElement("script");
                jsScript.src = "' . $jsPath . '";
                document.head.appendChild(jsScript);
            }
        });
        window.aiChatbotAjaxServer = "' . $ajaxServer . '";
        if (!window.aiWidgetLoaded) {
            window.aiWidgetLoaded = true;

            fetch(window.aiChatbotAjaxServer + "?r=lms/aichatbot/getwidget")
                .then(res => res.text())
                .then(html => {
                    document.getElementById("ai-widget-root").innerHTML = html;
                });
        }
    </script>
    ';

});
