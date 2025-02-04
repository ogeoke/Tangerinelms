document.addEventListener("DOMContentLoaded", function () {
    const btnMarkCompleted = document.getElementById('mark-completed');
    const agreeCheckbox = document.getElementById('agreeCheckbox');
    let contentScrolledToBottom = false;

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

});