document.addEventListener("DOMContentLoaded", function () {
    const btnMarkCompleted = document.getElementById('mark-completed');
    const agreeCheckbox = document.getElementById('agreeCheckbox');
    let contentScrolledToBottom = false;
    const iframe = document.getElementById("lo-container");
    const errorMessage = document.getElementById("error-message");

    showLoadingModal('Loading learning material please wait...');

    function handleIframeLoad() {
        setTimeout(hideLoadingModal, 300);
    }

    // Check if iframe is already loaded
    if (iframe.contentDocument && iframe.contentDocument.readyState === 'complete') {
        handleIframeLoad();
    } else {
        iframe.onload = handleIframeLoad;
    }

    iframe.onerror = function() {
        hideLoadingModal();
        iframe.style.display = "none";
        errorMessage.style.display = "block";
    };

    // Track scroll to the bottom
    window.onscroll = function () {
        const buttonPosition = btnMarkCompleted.getBoundingClientRect();
        if (buttonPosition.top <= window.innerHeight && buttonPosition.bottom >= 0) {
            contentScrolledToBottom = true;
            checkCompletion();
        }
    };

    agreeCheckbox.addEventListener('change', checkCompletion);

    function checkCompletion() {
        const enableButton = contentScrolledToBottom && agreeCheckbox.checked;
        btnMarkCompleted.classList.toggle("disabled", !enableButton);
    }

    btnMarkCompleted.addEventListener('click', function(event) {
         if (!contentScrolledToBottom || agreeCheckbox.checked === false) {
             event.preventDefault();
             alert("Please view the entire content before marking as completed.");
         }
    });

    // Fallback timeout
    setTimeout(function() {
        if (document.getElementById("loadingModal")) {
            hideLoadingModal();
        }
    }, 10000);

});