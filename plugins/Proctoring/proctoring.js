var cssLink = document.createElement("link");
cssLink.rel = "stylesheet";
cssLink.href = "https://cdn.jsdelivr.net/npm/sweetalert2@11.10.5/dist/sweetalert2.min.css";
document.head.appendChild(cssLink);

// Add sweetalert script to the end of the page body
var script = document.createElement("script");
script.src = "https://cdn.jsdelivr.net/npm/sweetalert2@11.10.5/dist/sweetalert2.all.min.js";
document.head.appendChild(script);

// Function to start recording
function startRecording(stream, cameraStream=null, previousVideoChunk = null) {
    document.getElementById('container').classList.remove('hidden');

    // Display the camera preview if available
    if (cameraStream) {
        var cameraPreview            = document.createElement("video");
        cameraPreview.id             = "cameraPreview";
        cameraPreview.srcObject      = cameraStream;
        cameraPreview.style.position = "fixed";
        cameraPreview.style.bottom   = "5px";
        cameraPreview.style.right    = "10px";
        cameraPreview.style.width    = "120px";
        cameraPreview.style.height   = "auto";
        cameraPreview.style.border   = "2px solid orange";
        cameraPreview.style.zIndex   = "99999";
        cameraPreview.autoplay = true;
        document.body.appendChild(cameraPreview);
    }

    var mediaRecorder = new MediaRecorder(stream);

    const chunks = [];

    // Push stored video data chunk to the chunks array if available
    if (previousVideoChunk) {
        chunks.push(previousVideoChunk);
    }

    mediaRecorder.ondataavailable = function (e) {
        if (e.data.size > 0) {
            chunks.push(e.data);
            saveVideoDataInLocalStorage(new Blob(chunks, { type: "video/mp4" }));
        } else {
            handleStreamError("There is a problem recording your screen/camera");
        }
    };

    mediaRecorder.start();

    var notification = new SpeechSynthesisUtterance("Recording in progress");
    speechSynthesis.speak(notification);

    mediaRecorder.onstop = function () {
        var videoBlob = new Blob(chunks, {
            type: "video/mp4",
        });
        saveVideoData(videoBlob);
    }

    var testForm = document.getElementById("test_play");
    if(testForm){
        // Attach event listener to the form's submit event
        testForm.addEventListener("submit", function(event) {
            // Prevent the default form submission behavior
            event.preventDefault();
            var proctoringLoader =  document.getElementById("proctoring_loading-overlay");
            if(proctoringLoader){
                proctoringLoader.style.display = "flex";
            }
            mediaRecorder.stop();
            console.log("Submitting form now");
        });
    }

}


// Function to send recorded video data
function saveVideoData(videoBlob) {
    // Convert the video blob to base64
    var reader = new FileReader();
    reader.onloadend = function() {
        var base64Data = reader.result;

        // Send an AJAX request to store the recorded video
        $.ajax({
            type: 'POST',
            url: 'ajax.server.php?r=lms/proctoring/saverecording',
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
                        tempSubmitBtnVal.name = submitButton.name;
                        tempSubmitBtnVal.value = submitButton.value;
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
                    console.error("Error sending the recorded video(success):", jsonResponse.error);
                    var notification = new SpeechSynthesisUtterance("There is a problem");
                    speechSynthesis.speak(notification);
                }
            },
            error: function(xhr, status, error) {
                console.error("Error sending the recorded video. Status:", status);
                var notification = new SpeechSynthesisUtterance("There is a problem");
                speechSynthesis.speak(notification);
            }
        });
    };
    reader.readAsDataURL(videoBlob);
}


// Function to start the recording process
function startRecordingProcess(recordMode) {
    document.getElementById('container').classList.add('hidden');
    var storedVideoBlob = null;
    const storedVideoData = getStoredVideoData();
    if (storedVideoData) {
        storedVideoBlob = base64toBlob(storedVideoData);
        localStorage.removeItem("proctoringRecordedVideo");
    }

    // Check if recordMode is undefined, if so, set it to both
    if (recordMode === undefined) {
        recordMode = "both"; // Default value
    }
    if (recordMode === "screen") {
        handleScreenRecording();
    } else if (recordMode === "camera") {
        handleCameraRecording();
    } else{
        handleCombineRecoding();
    }
}

//Handles the screen recording process
function handleScreenRecording(storedVideoBlob = null){
    navigator.mediaDevices.getDisplayMedia({
        video: {
            cursor: "always",
            displaySurface: "monitor",
        },
        audio: false,
    })
    .then(function (screenStream) {
        let displaySurface = screenStream.getVideoTracks()[0].getSettings().displaySurface;
        if (displaySurface !== "monitor") {
            handleStreamError("Sharing of your entire screen is mandatory!");
        }
        else{
            startRecording(screenStream, null,storedVideoBlob);
        }
    })
    .catch(handleStreamError);
}

//Handles the camera recording process
function handleCameraRecording(storedVideoBlob = null){
    navigator.mediaDevices.getUserMedia({ video: true, audio: false })
    .then(function (cameraStream) {
        startRecording(cameraStream, cameraStream,storedVideoBlob);
    })
    .catch(handleStreamError);
}

//Handles the screen+camera recording process
function handleCombineRecoding(storedVideoBlob = null){
    navigator.mediaDevices.getDisplayMedia({
        video: {
            cursor: "always",
            displaySurface: "monitor",
        },
        audio: false,
    })
    .then(function (screenStream) {
        let displaySurface = screenStream.getVideoTracks()[0].getSettings().displaySurface;
        if (displaySurface !== "monitor") {
            handleStreamError("Sharing of your entire screen is mandatory!");
        }
        else{
            navigator.mediaDevices.getUserMedia({ video: true, audio: false })
            .then(function (cameraStream) {
                // Combine screen and camera streams
                const combinedStream = new MediaStream([...screenStream.getTracks(), ...cameraStream.getTracks()]);
                startRecording(combinedStream, cameraStream,storedVideoBlob);
            })
            .catch(handleStreamError);
        }
    })
    .catch(handleStreamError);
}

// Function to handle errors when accessing the user media stream
function handleStreamError(error) {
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
            location.href = "./";
        }
    });
}

// Function to store recorded video data in localStorage
function saveVideoDataInLocalStorage(videoBlob) {
    const reader = new FileReader();
    reader.onload = function(event) {
        const base64Data = event.target.result;
        localStorage.setItem("proctoringRecordedVideo", base64Data);
    };
    reader.readAsDataURL(videoBlob);
}

// Function to check for stored video data on page load
function getStoredVideoData() {
    return localStorage.getItem("proctoringRecordedVideo");
}

// Helper function to convert base64 string to Blob
function base64toBlob(dataURI, callback) {
    // Convert base64 to raw binary data held in a string
    var byteString = atob(dataURI.split(',')[1]);

    // Separate out the mime component
    var mimeString = dataURI.split(',')[0].split(':')[1].split(';')[0];

    // Write the bytes of the string to an ArrayBuffer
    var ab = new ArrayBuffer(byteString.length);
    var ia = new Uint8Array(ab);
    for (var i = 0; i < byteString.length; i++) {
        ia[i] = byteString.charCodeAt(i);
    }

    // Write the ArrayBuffer to a blob, and you're done
    return new Blob([ab], { type: mimeString });
}
