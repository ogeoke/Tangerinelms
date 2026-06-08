// Tangerinelive Admin Settings JavaScript

document.addEventListener('DOMContentLoaded', function() {
    // Handle enable/disable of dependent fields based on provider toggles
    const jitsimeetEnabled = document.getElementById('jitsimeet_enabled');
    const zoomEnabled = document.getElementById('zoom_enabled');
    const msteamsEnabled = document.getElementById('msteams_enabled');

    function updateProviderSettings() {
        // You can add logic here to enable/disable provider-specific settings
        // based on whether the provider is enabled or not
    }

    if (jitsimeetEnabled) {
        jitsimeetEnabled.addEventListener('change', updateProviderSettings);
    }
    if (zoomEnabled) {
        zoomEnabled.addEventListener('change', updateProviderSettings);
    }
    if (msteamsEnabled) {
        msteamsEnabled.addEventListener('change', updateProviderSettings);
    }
});

