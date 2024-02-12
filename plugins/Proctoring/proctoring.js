
var cssLink = document.createElement("link");
cssLink.rel = "stylesheet";
cssLink.href = "https://cdn.jsdelivr.net/npm/sweetalert2@11.10.5/dist/sweetalert2.min.css";
document.head.appendChild(cssLink);

// Add sweetalert script to the end of the page body
var script = document.createElement("script");
script.src = "https://cdn.jsdelivr.net/npm/sweetalert2@11.10.5/dist/sweetalert2.all.min.js";
document.head.appendChild(script);

document.addEventListener("DOMContentLoaded", function() {
    var submitButton = document.getElementById("show_result");
    if(submitButton){
        // Attach event listener to the form submit event
        submitButton.addEventListener("click", function(event) {
            // Prevent the default form submission behavior
            event.preventDefault();
            var proctoringLoader = document.getElementById("proctoring_loading-overlay");
            if(proctoringLoader){
                proctoringLoader.style.display = "flex";
            }
            proctoringPopup.mediaRecorder.stop();
        });
    }
});

window.addEventListener("message", function(event) {
    const { functionName, data } = event.data;
    var proctoringLoader =  document.getElementById("proctoring_loading-overlay");
    if (functionName === "saveProcturingVideoData") {
        saveProcturingVideoData(data);
    }
    else if(functionName === "handleStreamError") {
        if(proctoringLoader){
            proctoringLoader.style.display = "none";
        }
        handleStreamError(data);
    }
    else if(functionName === "handleErrors") {
        if(proctoringLoader){
            proctoringLoader.style.display = "none";
        }
        handleErrors(data);
    }
    else if(functionName === "stopScreenShare") {
        Swal.fire({
            icon: "error",
            title: "You have stop sharing your screen",
            html: "This test will now be submitted.",
            showCancelButton: false,
            cancelButtonText: "Exit",
            confirmButtonText: "Ok",
            cancelButtonColor: "#DD6B55",
            confirmButtonColor: "#980B80",
            backdrop: "rgba(0,0,0,0.1)"
        }).then((result) => {
            if(proctoringLoader){
                proctoringLoader.style.display = "flex";
            }
            saveProcturingVideoData(data);
        });
    }
});


// Function to send recorded video data
function saveProcturingVideoData(videoBlob) {
    // Convert the video blob to base64
    var reader = new FileReader();
    reader.onloadend = function() {
        var base64Data = reader.result;
        // Send an AJAX request to store the recorded video
        $.ajax({
            type: "POST",
            url: "ajax.server.php?r=lms/proctoring/saverecording",
            data: {
                proctoringvideo: base64Data,
                idTrack: document.getElementById("idTrack").value
            },
            async: true,
            success: function(data) {
                var jsonResponse = JSON.parse(data);
                if (jsonResponse.success) {
                    var testForm = document.getElementById("test_play");
                    var submitButton = document.getElementById("show_result");
                    if (testForm) {
                        // Add a hidden input field to the form to hold the submit button name and value
                        var tempSubmitBtnVal = document.createElement("input");
                        tempSubmitBtnVal.type = "hidden";
                        tempSubmitBtnVal.name = (submitButton) ? submitButton.name : "show_result";
                        tempSubmitBtnVal.value = (submitButton) ? submitButton.value : "Submit (test completed)";
                        testForm.appendChild(tempSubmitBtnVal);
                        testForm.submit();
                        var proctoringLoader =  document.getElementById("proctoring_loading-overlay");
                        if(proctoringLoader){
                            proctoringLoader.style.display = "none";
                        }
                    }
                    var notification = new SpeechSynthesisUtterance("Recording stopped");
                    speechSynthesis.speak(notification);
                } else {
                    handleErrors("Error sending the recorded video:", jsonResponse.message);
                    var notification = new SpeechSynthesisUtterance("There is a problem");
                    speechSynthesis.speak(notification);
                }
            },
            error: function(xhr, status, error) {
                handleErrors("Error sending the recorded video:", status);
                var notification = new SpeechSynthesisUtterance("There is a problem");
                speechSynthesis.speak(notification);
            }
        });
    };
    reader.readAsDataURL(videoBlob);
}
// Function to handle errors when accessing the user media stream
function handleStreamError(error) {
    var back_url = document.getElementById("back_url");
    if (Swal){
        Swal.fire({
            icon: "error",
            title: "Error accessing user media",
            html: error + "<br>To continue, please grant permission to access your screen and microphone.",
            showCancelButton: true,
            cancelButtonText: "Exit",
            confirmButtonText: "Reload",
            cancelButtonColor: "#DD6B55",
            confirmButtonColor: "#980B80",
            backdrop: "rgba(0,0,0,0.1)"
        }).then((result) => {
            if (result.isConfirmed) {
                location.reload();
            }
            else {
                if(back_url){
                    location.href = cleanUrl(back_url.value);
                }
                else{
                    location.href = "./index.php";
                }
            }
        });
    }
    else{
        alert("Error accessing user media:"+error + "\nTo continue, please grant permission to access your screen and microphone.");
        location.reload();
    }

}
function handleErrors(error) {
    var back_url = document.getElementById("back_url");
    Swal.fire({
        icon: "error",
        title: "Error",
        html: error,
        showCancelButton: true,
        cancelButtonText: "Exit",
        confirmButtonText: "Reload",
        cancelButtonColor: "#DD6B55",
        confirmButtonColor: "#980B80",
        backdrop: "rgba(0,0,0,0.1)"
    }).then((result) => {
        if (result.isConfirmed) {
            location.reload();
        }
        else {
            if(back_url){
                location.href = cleanUrl(back_url.value);
            }
            else{
                location.href = "./index.php";
            }
        }
    });
}
