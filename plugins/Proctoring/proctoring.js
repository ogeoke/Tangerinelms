
var proctoringPopup;
var streamingInProgress = false;

function loadProctoringWindow(strPluginPath,prevChunks=null){
    console.log("strPluginPath: " + strPluginPath);
    var baseUrl = window.frontend.config['url']['base'];
    if(!strPluginPath || strPluginPath.trim().length===0){
        strPluginPath = baseUrl + '/';
    }
    const popupWidth = 1024;
    const popupHeight = 569;
    const leftPos = (window.screen.width - popupWidth) / 2;
    const topPos = (window.screen.height - popupHeight) / 2;
    const features = `width=${popupWidth},height=${popupHeight},left=${leftPos},top=${topPos},directories=no,titlebar=no,toolbar=no,location=no,status=no,menubar=no,resizable=no`;
    proctoringPopup = window.open("", "ProctoringWindow", features);
    if(proctoringPopup){
        proctoringPopup.focus();
        proctoringPopup.document.title="PROCTORING VIDEO PREVIEW";
        if (proctoringPopup.proctoringStream !== undefined) {
            proctoringPopup.updateCameraPreview();
            streamingInProgress =true;
            document.getElementById("container").classList.remove("hidden");
        } else {
            //Fetch content from another file
            fetch(strPluginPath+"Plugins/Proctoring/proctoring-viewer.html")
            .then(response => response.text())
            .then(html => {
                // update the popup window document with the fetched HTML content
                proctoringPopup.document.write(html);
                proctoringPopup.loadScripts(`${strPluginPath}`);
                proctoringPopup.requestPermissionAndStartRecording("'.$this->recordingMode.'",prevChunks);
                streamingInProgress =true;
            })
            .catch(error => showError(error,"Error fetching file"));
        }
    }else{
        showError("Please allow popup in your browser to continue","Error: Popup blocked");
    }
}

function loadScripts(scriptPath){
    var cssFile = scriptPath + 'plugins/Proctoring/assets/sweetalert2.min.css';
    var cssLink = document.createElement('link');
    cssLink.rel = 'stylesheet';
    cssLink.href = cssFile;
    document.head.appendChild(cssLink);

    var jsFile = scriptPath + 'plugins/Proctoring/assets/sweetalert2.all.min.js';
    var jsScript = document.createElement('script');
    jsScript.src = jsFile;
    document.body.appendChild(jsScript);
}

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
    if (streamingInProgress && typeof activateCounter === 'function'){
        console.log("Starting timer::" + typeof activateCounter);
        activateCounter();
    }
});

function stopTestandEndRecording(){
    var proctoringLoader = document.getElementById("proctoring_loading-overlay");
    if(proctoringPopup){
        if(proctoringLoader){
            proctoringLoader.style.display = "flex";
        }
        proctoringPopup.mediaRecorder.stop();
    }else{
        var submit_btn = document.getElementById('test_play');
        if(submit_btn) submit_btn.submit();
    }
}

window.addEventListener("message", function(event) {
    const { functionName, data, data2 } = event.data;
    var proctoringLoader =  document.getElementById("proctoring_loading-overlay");
    if (functionName === "saveProcturingVideoData") {
        saveProcturingVideoData(data);
    }
    else if(functionName === "handleErrors") {
        if(proctoringLoader){
            proctoringLoader.style.display = "none";
        }
        handleErrors(data,data2);
    }
    else if(functionName === "stopScreenShare") {
        Swal.fire({
            icon: "error",
            title: "You have stop sharing your screen",
            title: "This test will now be submitted.",
            showCancelButton: false,
            allowOutsideClick: false,
            timer: 5000,
            timerProgressBar: true,
            cancelButtonText: "Reshare Screen",
            confirmButtonText: "Submit Test",
            cancelButtonColor: "#DD6B55",
            confirmButtonColor: "#980B80",
            backdrop: "rgba(0,0,0,0.1)"
        }).then((result) => {
            // if(result.isConfirmed){
            //     //call screen share again
            //     loadProctoringWindow();
            // }
            // else{
            if(proctoringLoader){
                proctoringLoader.style.display = "flex";
            }
            saveProcturingVideoData(data);
            // }

        });
    }
    else if(functionName === "startTimer"){
        if (typeof activateCounter === 'function'){
            activateCounter();
        }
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
function handleErrors(error, isStreamError) {
    var back_url = document.getElementById("back_url");
    if (typeof Swal === 'function') {
        var title = isStreamError ? "Error accessing user media" : "Error";
        var message = isStreamError ? error + "<br>To continue, please grant permission to access your screen and microphone." : error;

        Swal.fire({
            icon: "error",
            title: title,
            html: message,
            showCancelButton: true,
            allowOutsideClick: false,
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
                if (back_url) {
                    location.href = cleanUrl(back_url.value);
                } else {
                    location.href = "./index.php";
                }
            }
        });
    } else {
        var errorMessage = isStreamError ? "Error accessing user media:" + error + "\nTo continue, please grant permission to access your screen and microphone." : "Error: " + error;

        if (isStreamError && confirm(errorMessage)) {
            if (back_url) {
                location.href = cleanUrl(back_url.value);
            } else {
                location.href = "./index.php";
            }
        } else {
            location.reload();
        }
    }
}

function cleanUrl(urlStr){
    return(decodeURIComponent(urlStr).replace(/\\/g,'').replace(/"/g,''));
}

function showError(error,title="Error"){
    var back_url = document.getElementById("back_url");
    title = (title=="") ? "Error" : title;
    if (typeof Swal === "function") {
        Swal.fire({
            icon: "error",
            title: title,
            html: error,
            showCancelButton: false,
            allowOutsideClick: false,
            confirmButtonText: "OK",
            cancelButtonColor: "#DD6B55",
            confirmButtonColor: "#980B80",
            backdrop: "rgba(0,0,0,0.1)"
        }).then((result) => {
            if (back_url) {
                location.href = cleanUrl(back_url.value);
            } else {
                location.href = "./index.php";
            }
        });
    } else {
        alert(error);
        if (back_url) {
            location.href = cleanUrl(back_url.value);
        } else {
            location.href = "./index.php";
        }
    }

}