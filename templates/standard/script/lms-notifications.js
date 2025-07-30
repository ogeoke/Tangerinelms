
const LMSNotification = (function() {
    const defaults = {
        position: 'top-right',
        loaderBg: '#ff6849',
        hideAfter: 8000,
        stack: 6
    };

    const iconMap = {
        success: 'success',
        error: 'error',
        warning: 'warning',
        info: 'info'
    };

    function show(type, message, title, options = {}) {
        const toastOptions = {
            ...defaults,
            ...options,
            icon: iconMap[type] || 'info'
        };

        $.toast({
            heading: title,
            text: message,
            position: toastOptions.position,
            loaderBg: toastOptions.loaderBg,
            icon: toastOptions.icon,
            hideAfter: toastOptions.hideAfter,
            stack: toastOptions.stack
        });
    }

    return {
        success: function(type, message, title, options = {}) {
            show('success', type, message, title, options);
        },

        error: function(type, message, title, options = {}) {
            show('error', type, message, title, options);
        },

        warning: function(type, message, title, options = {}) {
            show('warning', type, message, title, options);
        },

        info: function(type, message, title, options = {}) {
            show('info', type, message, title, options);
        }
    };
})();
