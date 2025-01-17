document.addEventListener("DOMContentLoaded", function () {
    const scrollableContent = document.getElementById("scrollableContent");
    const markAsCompletedLink = document.getElementById("markAsCompleted");
    const agreeCheckbox = document.getElementById('agreeCheckbox');
    const videos = document.querySelectorAll("video");
    let contentScrolledToBottom = false;
    let completedVideos = new Set();
    console.log("Total videos loaded: " + videos.length);

    // Disable link initially
    markAsCompletedLink.classList.add("disabled");

    // Track scroll to the bottom
    window.onscroll = function () {
            const buttonPosition = markAsCompletedLink.getBoundingClientRect();
            // Check if the button is visible in the viewport
            if (buttonPosition.top <= window.innerHeight && buttonPosition.bottom >= 0) {
                contentScrolledToBottom = true;
                checkCompletion();
            }
        };

    // Track video completion
    videos.forEach((video, index) => {
        video.addEventListener("ended", function () {
            completedVideos.add(index);
            checkCompletion();
        });
    });

    agreeCheckbox.addEventListener('change', function () {
        checkCompletion();
    });

    // Check if all conditions are met
    function checkCompletion() {
        const enableButton = contentScrolledToBottom && completedVideos.size === videos.length && agreeCheckbox.checked;
        markAsCompletedLink.classList.toggle("disabled", !enableButton);
    }


    // Prevent navigation if the link is clicked before requirements are met
    markAsCompletedLink.addEventListener("click", function (event) {
        if (!contentScrolledToBottom || completedVideos.size !== videos.length) {
            event.preventDefault(); // Prevent navigation
            alert("Please view the entire content and watch all embedded videos before marking as completed.");
        }
    });
});