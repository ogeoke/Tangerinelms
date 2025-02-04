document.addEventListener("DOMContentLoaded", function () {
    const btnMarkCompleted = document.getElementById('mark-completed');
    const agreeCheckbox = document.getElementById('agreeCheckbox');
    let contentScrolledToBottom = false;

    const iframe = document.getElementById("lo-container");
    const errorMessage = document.getElementById("error-message");
    let loadTimeout;
    showLoadingModal('Loading learning material please wait...');

    // Track scroll to the bottom
    window.onscroll = function () {
        const buttonPosition = btnMarkCompleted.getBoundingClientRect();
        // Check if the button is visible in the viewport
        if (buttonPosition.top <= window.innerHeight && buttonPosition.bottom >= 0) {
            contentScrolledToBottom = true;
            checkCompletion();
        }
    };

    agreeCheckbox.addEventListener('change', function () {
        checkCompletion();
    });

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

    // Function to display error message
    function showError() {
        hideLoadingModal();
        iframe.style.display = "none";
        errorMessage.style.display = "block";
    }

    // Check if iframe loads successfully
    iframe.onload = function() {
        hideLoadingModal();
        clearTimeout(loadTimeout);
    };

    // Set a timeout in case iframe gets stuck loading
    loadTimeout = setTimeout(function() {
        showError();
    }, 20000);

    // Error handling if iframe completely fails
    iframe.onerror = function() {
        showError();
    };

});