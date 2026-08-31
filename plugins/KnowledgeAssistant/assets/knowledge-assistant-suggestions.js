(function (window) {
    'use strict';

    window.KnowledgeAssistantSuggestions = {
        bind: function (container, composer, textarea, selector, isPending) {
            container.addEventListener('click', function (event) {
                var starter = event.target.closest(selector);
                if (!starter || !container.contains(starter) || (isPending && isPending())) return;
                event.preventDefault();
                var question = (starter.dataset.question || starter.textContent || '').trim();
                if (!question) return;
                textarea.value = question;
                textarea.dispatchEvent(new Event('input', {bubbles: true}));
                composer.requestSubmit();
            });
        }
    };
    document.dispatchEvent(new Event('knowledgeAssistantSuggestionsReady'));
}(window));
