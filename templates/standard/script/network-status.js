const NETWORK_COLORS = {
    strong: '#22c55e',
    good: '#84cc16',
    weak: '#f59e0b',
    poor: '#ef4444',
    inactive: 'rgba(107, 114, 128, 0.8)'
};

const NETWORK_CONFIG = {
    endpoint: 'index.php?r=adm/homepage/network_status',
    interval: 30000,
    timeout: 10000
};

let networkTooltip = null;
let lastNetworkSync = null;
let lastSyncTimer = null;


/*
|--------------------------------------------------------------------------
| Tooltip
|--------------------------------------------------------------------------
*/

function initializeNetworkTooltip() {

    const networkMenu =
        document.querySelector('.network-menu');

    if (
        !networkMenu ||
        typeof bootstrap === 'undefined' ||
        typeof bootstrap.Tooltip === 'undefined'
    ) {
        return;
    }

    networkTooltip =
        new bootstrap.Tooltip(
            networkMenu,
            {
                placement: 'bottom',
                trigger: 'hover focus',
                title: 'Checking Connection'
            }
        );
}

function updateNetworkTooltip(label, strength, connectionType) {

    const networkMenu =
        document.querySelector('.network-menu');

    if (!networkMenu) {
        return;
    }

    let tooltipText;

    if (label === 'No Connection') {

        tooltipText =
            'No Connection';

    } else {

        tooltipText =
            `${label.replace(' Connection', '')} · ${strength}% · ${connectionType}`;
    }


    /*
    |--------------------------------------------------------------------------
    | Dispose existing tooltip
    |--------------------------------------------------------------------------
    */

    if (networkTooltip) {
        networkTooltip.dispose();
        networkTooltip = null;
    }


    /*
    |--------------------------------------------------------------------------
    | Remove Bootstrap's cached title
    |--------------------------------------------------------------------------
    */

    networkMenu.removeAttribute(
        'data-bs-original-title'
    );


    /*
    |--------------------------------------------------------------------------
    | Create updated tooltip
    |--------------------------------------------------------------------------
    */

    if (
        typeof bootstrap !== 'undefined' &&
        typeof bootstrap.Tooltip !== 'undefined'
    ) {
        networkTooltip =
            new bootstrap.Tooltip(
                networkMenu,
                {
                    placement: 'bottom',
                    trigger: 'hover focus',
                    title: tooltipText
                }
            );
    }
}


/*
|--------------------------------------------------------------------------
| Color helper
|--------------------------------------------------------------------------
*/

function colorElement(element, color) {
    if (element) {
        element.style.color = color;
    }
}


/*
|--------------------------------------------------------------------------
| Update network SVG
|--------------------------------------------------------------------------
*/

function setNetworkStatus(status) {

    const inner = document.getElementById('networkInner');
    const middle = document.getElementById('networkMiddle');
    const outer = document.getElementById('networkOuter');
    const dot = document.getElementById('networkDot');

    /*
     * Reset all elements to gray.
     */
    colorElement(inner, NETWORK_COLORS.inactive);
    colorElement(middle, NETWORK_COLORS.inactive);
    colorElement(outer, NETWORK_COLORS.inactive);
    colorElement(dot, NETWORK_COLORS.inactive);

    switch (status) {

        case 'strong':
            colorElement(inner, NETWORK_COLORS.strong);
            colorElement(middle, NETWORK_COLORS.strong);
            colorElement(outer, NETWORK_COLORS.strong);
            colorElement(dot, NETWORK_COLORS.strong);
            break;


        case 'good':
            colorElement(inner, NETWORK_COLORS.good);
            colorElement(middle, NETWORK_COLORS.good);
            colorElement(dot, NETWORK_COLORS.good);
            break;


        case 'weak':
            colorElement(inner, NETWORK_COLORS.weak);
            colorElement(dot, NETWORK_COLORS.weak);
            break;


        case 'poor':

            colorElement(
                dot,
                NETWORK_COLORS.poor
            );

            break;
    }
}


/*
|--------------------------------------------------------------------------
| Update header indicator
|--------------------------------------------------------------------------
*/

function setHeaderNetworkStatus(status) {
    const inner = document.getElementById('networkMenuInner');
    const middle = document.getElementById('networkMenuMiddle');
    const outer = document.getElementById('networkMenuOuter');
    const dot = document.getElementById('networkMenuDot');

    colorElement(
        inner,
        NETWORK_COLORS.inactive
    );

    colorElement(
        middle,
        NETWORK_COLORS.inactive
    );

    colorElement(
        outer,
        NETWORK_COLORS.inactive
    );

    colorElement(
        dot,
        NETWORK_COLORS.inactive
    );


    switch (status) {

        case 'strong':

            colorElement(
                inner,
                NETWORK_COLORS.strong
            );

            colorElement(
                middle,
                NETWORK_COLORS.strong
            );

            colorElement(
                outer,
                NETWORK_COLORS.strong
            );

            colorElement(
                dot,
                NETWORK_COLORS.strong
            );

            break;

        case 'good':

            colorElement(
                inner,
                NETWORK_COLORS.good
            );

            colorElement(
                middle,
                NETWORK_COLORS.good
            );

            colorElement(
                dot,
                NETWORK_COLORS.good
            );

            break;

        case 'weak':

            colorElement(
                inner,
                NETWORK_COLORS.weak
            );

            colorElement(
                dot,
                NETWORK_COLORS.weak
            );

            break;

        case 'poor':

            colorElement(
                dot,
                NETWORK_COLORS.poor
            );

            break;
    }
}


/*
|--------------------------------------------------------------------------
| Determine connection quality
|--------------------------------------------------------------------------
*/

function getNetworkState(latency) {

    if (latency <= 150) {
        return {
            status: 'strong',
            label: 'Strong Connection',
            strength: 100
        };
    }


    if (latency <= 400) {
        return {
            status: 'good',
            label: 'Good Connection',
            strength: 75
        };
    }


    if (latency <= 600) {
        return {
            status: 'weak',
            label: 'Weak Connection',
            strength: 45
        };
    }


    return {
        status: 'poor',
        label: 'Poor Connection',
        strength: 25
    };
}


/*
|--------------------------------------------------------------------------
| Update online/offline SVG visibility
|--------------------------------------------------------------------------
*/

function setOfflineVisual(isOffline) {

    const onlineIcon =
        document.getElementById(
            'networkOnlineIcon'
        );

    const offlineIcon =
        document.getElementById(
            'networkOfflineIcon'
        );

    const menuOnlineIcon =
        document.getElementById(
            'networkMenuOnlineIcon'
        );

    const menuOfflineIcon =
        document.getElementById(
            'networkMenuOfflineIcon'
        );


    if (isOffline) {

        if (onlineIcon) {
            onlineIcon.style.display = 'none';
        }

        if (offlineIcon) {
            offlineIcon.style.display = '';
        }

        if (menuOnlineIcon) {
            menuOnlineIcon.style.display = 'none';
        }

        if (menuOfflineIcon) {
            menuOfflineIcon.style.display = '';
        }

    } else {

        if (onlineIcon) {
            onlineIcon.style.display = '';
        }

        if (offlineIcon) {
            offlineIcon.style.display = 'none';
        }

        if (menuOnlineIcon) {
            menuOnlineIcon.style.display = '';
        }

        if (menuOfflineIcon) {
            menuOfflineIcon.style.display = 'none';
        }
    }
}


/*
|--------------------------------------------------------------------------
| Update network text
|--------------------------------------------------------------------------
*/

function updateNetworkText(network, latency) {
    const statusElement =
        document.getElementById('networkStatus');

    const strengthElement =
        document.getElementById('networkStrength');

    const latencyElement =
        document.getElementById('networkLatency');

    if (statusElement) {
        statusElement.textContent = network.label;
    }

    if (strengthElement) {
        strengthElement.textContent =
            `${network.strength}% strength`;
    }

    if (latencyElement) {
        latencyElement.textContent =
            `${latency}ms`;
    }
}


/*
|--------------------------------------------------------------------------
| Detect browser connection type
|--------------------------------------------------------------------------
*/

function updateConnectionType() {

    const typeElement =
        document.getElementById('networkType');

    const connection =
        navigator.connection ||
        navigator.mozConnection ||
        navigator.webkitConnection;

    let type = 'Unknown';

    if (connection && connection.effectiveType) {

        type =
            connection.effectiveType.toUpperCase();
    }

    if (typeElement) {

        typeElement.textContent =
            type;
    }

    return type;
}


/*
|--------------------------------------------------------------------------
| Update last synced time
|--------------------------------------------------------------------------
*/

function updateLastSync() {

    lastNetworkSync = new Date();

    updateLastSyncDisplay();


    if (!lastSyncTimer) {
        lastSyncTimer = setInterval(
            updateLastSyncDisplay,
            5000
        );
    }
}


function updateLastSyncDisplay() {

    const element =
        document.getElementById(
            'networkLastSync'
        );

    if (!element || !lastNetworkSync) {
        return;
    }

    const elapsed =
        Math.floor(
            (Date.now() - lastNetworkSync.getTime()) / 1000
        );


    if (elapsed < 5) {

        element.textContent =
            'Just now';

    } else if (elapsed < 60) {

        element.textContent =
            `${elapsed}s ago`;

    } else if (elapsed < 3600) {

        const minutes =
            Math.floor(elapsed / 60);

        element.textContent =
            `${minutes}m ago`;

    } else if (elapsed < 86400) {

        const hours =
            Math.floor(elapsed / 3600);

        element.textContent =
            `${hours}h ago`;

    } else {

        const days =
            Math.floor(elapsed / 86400);

        element.textContent =
            `${days}d ago`;
    }
}


/*
|--------------------------------------------------------------------------
| Handle successful server response
|--------------------------------------------------------------------------
*/

function handleOnline(latency) {

    setOfflineVisual(false);

    const network =
        getNetworkState(latency);

    setNetworkStatus(
        network.status
    );


    setHeaderNetworkStatus(
        network.status
    );

    updateNetworkText(
        network,
        latency
    );

    const connectionType =
        updateConnectionType();

    updateLastSync();

    updateNetworkTooltip(
        network.label,
        network.strength,
        connectionType
    );
}


/*
|--------------------------------------------------------------------------
| Handle offline/server unavailable
|--------------------------------------------------------------------------
*/

function handleOffline() {

    setOfflineVisual(true);


    const statusElement =
        document.getElementById('networkStatus');

    const strengthElement =
        document.getElementById('networkStrength');

    const latencyElement =
        document.getElementById('networkLatency');

    const typeElement =
        document.getElementById('networkType');

    if (statusElement) {
        statusElement.textContent = 'No Connection';
    }

    if (strengthElement) {
        strengthElement.textContent =
            'Unable to reach LMS server';
    }

    if (latencyElement) {
        latencyElement.textContent = '--';
    }

    if (typeElement) {
        typeElement.textContent = 'Unknown';
    }

    updateNetworkTooltip(
        'No Connection',
        0,
        'Unknown'
    );
}


/*
|--------------------------------------------------------------------------
| AJAX network check
|--------------------------------------------------------------------------
*/

function checkNetworkStatus() {

    if (!navigator.onLine) {

        handleOffline();

        return;
    }


    const xhr =
        new XMLHttpRequest();


    const startTime =
        performance.now();


    xhr.open(
        'GET',
        NETWORK_CONFIG.endpoint +
        '&_=' +
        Date.now(),
        true
    );


    xhr.timeout =
        NETWORK_CONFIG.timeout;


    xhr.setRequestHeader(
        'X-Requested-With',
        'XMLHttpRequest'
    );


    xhr.onload = function () {

        const latency =
            Math.round(
                performance.now() -
                startTime
            );


        if (
            xhr.status >= 200 &&
            xhr.status < 300
        ) {

            try {

                const response =
                    JSON.parse(
                        xhr.responseText
                    );


                if (
                    response.success === true
                ) {

                    handleOnline(
                        latency
                    );

                    return;
                }

            } catch (error) {

                console.error(
                    'Invalid network status response:',
                    error
                );
            }
        }


        handleOffline();
    };


    xhr.onerror = function () {

        handleOffline();
    };


    xhr.ontimeout = function () {

        handleOffline();
    };


    xhr.send();
}


/*
|--------------------------------------------------------------------------
| Sync Now button
|--------------------------------------------------------------------------
*/

function setupNetworkSyncButton() {

    const button =
        document.getElementById(
            'networkSyncButton'
        );


    if (!button) {
        return;
    }


    button.addEventListener(
        'click',
        function (event) {

            event.stopPropagation();

            if (
                button.dataset.syncing === 'true'
            ) {
                return;
            }


            button.dataset.syncing =
                'true';


            const originalText =
                button.textContent;


            button.textContent =
                'Checking...';


            checkNetworkStatus();


            setTimeout(
                function () {

                    button.dataset.syncing =
                        'false';

                    button.textContent =
                        originalText;

                },
                1000
            );
        }
    );
}

/*
|--------------------------------------------------------------------------
| Initialize
|--------------------------------------------------------------------------
*/

function initializeNetworkStatus() {

    initializeNetworkTooltip();
    checkNetworkStatus();
    setupNetworkSyncButton();
    setInterval(
        checkNetworkStatus,
        NETWORK_CONFIG.interval
    );
}


document.addEventListener(
    'DOMContentLoaded',
    initializeNetworkStatus
);


/*
|--------------------------------------------------------------------------
| Browser online event
|--------------------------------------------------------------------------
*/

window.addEventListener('online', function () {
    checkNetworkStatus();
});

/*
|--------------------------------------------------------------------------
| Browser offline event
|--------------------------------------------------------------------------
*/

window.addEventListener('offline', function () {
        handleOffline();
    }
);


/*
|--------------------------------------------------------------------------
| Network Information API
|--------------------------------------------------------------------------
*/

const connection =
    navigator.connection ||
    navigator.mozConnection ||
    navigator.webkitConnection;

if (connection) {

    connection.addEventListener(
        'change',
        function () {
            checkNetworkStatus();
        }
    );
}
