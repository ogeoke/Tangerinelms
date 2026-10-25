var proctoringPopup;
var streamingInProgress = false;
var isFirstCall = true;

// the learner ticked the proctoring rules (the test cannot be started without) and the attempt begins: the server keeps the consent with the attempt
function proctoringSaveConsent() {
  var track = document.getElementById("idTrack");
  if (!track || !track.value) { return; }
  fetch('ajax.server.php?r=lms/proctoring/saveconsent', {
    method: 'POST',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify({ idTrack: track.value }),
  }).catch(function (error) { console.error('Error:', error); });
}

function loadProctoringWindow(strPluginPath, prevChunks = null, recordingMode = "both") {
  var baseUrl = window.frontend.config["url"]["base"];
  if (!strPluginPath || strPluginPath.trim().length === 0) {
    strPluginPath = baseUrl + "/";
  }
  if(recordingMode != 'none'){
    const popupWidth = 1024;
    const popupHeight = 569;
    const leftPos = (window.screen.width - popupWidth) / 2;
    const topPos = (window.screen.height - popupHeight) / 2;
    const features = `width=${popupWidth},height=${popupHeight},left=${leftPos},top=${topPos},directories=no,titlebar=no,toolbar=no,location=no,status=no,menubar=no,resizable=no`;
    proctoringPopup = window.open("", "ProctoringWindow", features);
    if (proctoringPopup) {
      proctoringPopup.focus();
      proctoringPopup.document.title = "PROCTORING VIDEO PREVIEW";
      if (proctoringPopup.proctoringStream !== undefined) {
        proctoringPopup.updateCameraPreview();
        streamingInProgress = true;
        document.getElementById("content-container").classList.remove("hidden");
      } else {
        //Fetch content from another file
        fetch(strPluginPath + "plugins/Proctoring/proctoring-viewer.html")
          .then((response) => response.text())
          .then((html) => {
            // update the popup window document with the fetched HTML content
            proctoringPopup.document.write(html);
            proctoringPopup.loadScripts(`${strPluginPath}`);
            proctoringPopup.requestPermissionAndStartRecording(recordingMode,prevChunks);
            streamingInProgress = true;
          })
          .catch((error) => showError(error, "Error fetching file"));
      }
    } else {
      showError(
        "Please allow popup in your browser to continue",
        "Error: Popup blocked",
      );
    }
  }
}

function loadScripts(scriptPath) {
  var cssFile = scriptPath + "plugins/Proctoring/assets/sweetalert2.min.css";
  var cssLink = document.createElement("link");
  cssLink.rel = "stylesheet";
  cssLink.href = cssFile;
  document.head.appendChild(cssLink);

  var jsFile = scriptPath + "plugins/Proctoring/assets/sweetalert2.all.min.js";
  var jsScript = document.createElement("script");
  jsScript.src = jsFile;
  document.body.appendChild(jsScript);
}

document.addEventListener("DOMContentLoaded", function () {
  var submitButton = document.getElementById("show_result");
  if (submitButton && recordingMode !== 'none') {
    // Attach event listener to the form submit event
    submitButton.addEventListener("click", function (event) {
      // Prevent the default form submission behavior
      event.preventDefault();
      var proctoringLoader = document.getElementById(
        "proctoring_loading-overlay",
      );
      if (proctoringLoader) {
        proctoringLoader.style.display = "flex";
      }
      proctoringPopup.mediaRecorder.stop();
    });
  }

  if ((streamingInProgress || recordingMode == 'none') && typeof activateCounter === "function") {
    activateCounter();
  }
  if(streamingInProgress || recordingMode == 'none'){
    document.getElementById("content-container").classList.remove("hidden");
    startProctoringViolations();
  }

});

function stopTestandEndRecording() {
  var proctoringLoader = document.getElementById("proctoring_loading-overlay");
  if (proctoringPopup) {
    if (proctoringLoader) {
      proctoringLoader.style.display = "flex";
    }
    proctoringPopup.mediaRecorder.stop();
  } else {
    var submit_btn = document.getElementById("test_play");
    if (submit_btn) submit_btn.submit();
  }
}

// one listener for the messages of the recording window (it used to be registered inside itself: every message added a listener, so the last message was handled once more each time)
window.addEventListener("message", function (event) {
    if (event.origin !== window.location.origin) {
      console.warn("Rejected postMessage from unauthorized origin:", event.origin);
      return;
    }

    if (event.source !== proctoringPopup) {
      console.warn("Rejected postMessage from unknown window");
      return;
    }

    const {functionName, data, data2} = event.data || {};
    var proctoringLoader = document.getElementById("proctoring_loading-overlay");
    if (functionName === "markLastChunkInDb") {
      // saveProcturingVideoData(data);
      markLastChunkInDb(data, data2);
    } else if (functionName === "handleErrors") {
      handleErrors(data, data2);
    } else if (functionName === "stopScreenShare") {
      Swal.fire({
        icon: "error",
        title: "You have stop sharing your screen",
        html: "This test will now be submitted.",
        showCancelButton: false,
        allowOutsideClick: false,
        timer: 5000,
        timerProgressBar: true,
        cancelButtonText: "Reshare Screen",
        confirmButtonText: "Submit Test",
        cancelButtonColor: "#6b7280",
        confirmButtonColor: "var(--color-primary)",
        backdrop: "rgba(0,0,0,0.1)",
      }).then((result) => {
        if (proctoringLoader) {
          proctoringLoader.style.display = "flex";
        }
        // saveProcturingVideoData(data);
        markLastChunkInDb(data, data2);
        // }
      });
    } else if (functionName === "startTimer") {
      if (typeof activateCounter === "function") {
        activateCounter();
      }
      startProctoringViolations();
    }
  });


  // the test is submitted once, however many times the recording window reports the end
  var testSubmittedWithRecording = false;

  function markLastChunkInDb(chunkIndex, sessionToken) {
    if (testSubmittedWithRecording) { return; }
    if (chunkIndex > 0) {
      testSubmittedWithRecording = true;
      $.ajax({
        type: "POST",
        url: "ajax.server.php?r=lms/proctoring/saveChunkPath",
        data: {
          chunkIndex: chunkIndex,
          idTrack: document.getElementById("idTrack").value,
          sessionToken: sessionToken
        },
        async: true,
        success: function (data) {
          var jsonResponse = JSON.parse(data);
          if (jsonResponse.success) {
            var testForm = document.getElementById("test_play");
            var submitButton = document.getElementById("show_result");
            if (testForm) {
              // Add a hidden input field to the form to hold the submit button name and value
              var tempSubmitBtnVal = document.createElement("input");
              tempSubmitBtnVal.type = "hidden";
              tempSubmitBtnVal.name = submitButton
                  ? submitButton.name
                  : "show_result";
              tempSubmitBtnVal.value = submitButton
                  ? submitButton.value
                  : "Submit (test completed)";
              testForm.appendChild(tempSubmitBtnVal);
              testForm.submit();
              var proctoringLoader = document.getElementById(
                  "proctoring_loading-overlay",
              );
              if (proctoringLoader) {
                proctoringLoader.style.display = "none";
              }
            }
            var notification = new SpeechSynthesisUtterance("Recording stopped");
            speechSynthesis.speak(notification);
          } else {
            testSubmittedWithRecording = false;
            handleErrors(
                "Error sending the recorded video:",
                jsonResponse.message,
            );
            var notification = new SpeechSynthesisUtterance("There is a problem");
            speechSynthesis.speak(notification);
          }
        },
        error: function (xhr, status, error) {
          testSubmittedWithRecording = false;
          handleErrors("Error sending the recorded video:", status);
          var notification = new SpeechSynthesisUtterance("There is a problem");
          speechSynthesis.speak(notification);
        },
      });
    } else {
      testSubmittedWithRecording = false;
      handleErrors("Error sending the recorded video:", status);
      var notification = new SpeechSynthesisUtterance("There is a problem");
      speechSynthesis.speak(notification);
    }
  }

// Function to send recorded video data
  function saveProcturingVideoData(videoBlob) {
    // Convert the video blob to base64
    var reader = new FileReader();
    reader.onloadend = function () {
      var base64Data = reader.result;
      // Send an AJAX request to store the recorded video
      $.ajax({
        type: "POST",
        url: "ajax.server.php?r=lms/proctoring/saverecording",
        data: {
          proctoringvideo: base64Data,
          idTrack: document.getElementById("idTrack").value,
        },
        async: true,
        success: function (data) {
          var jsonResponse = JSON.parse(data);
          if (jsonResponse.success) {
            var testForm = document.getElementById("test_play");
            var submitButton = document.getElementById("show_result");
            if (testForm) {
              // Add a hidden input field to the form to hold the submit button name and value
              var tempSubmitBtnVal = document.createElement("input");
              tempSubmitBtnVal.type = "hidden";
              tempSubmitBtnVal.name = submitButton
                  ? submitButton.name
                  : "show_result";
              tempSubmitBtnVal.value = submitButton
                  ? submitButton.value
                  : "Submit (test completed)";
              testForm.appendChild(tempSubmitBtnVal);
              testForm.submit();
              var proctoringLoader = document.getElementById(
                  "proctoring_loading-overlay",
              );
              if (proctoringLoader) {
                proctoringLoader.style.display = "none";
              }
            }
            var notification = new SpeechSynthesisUtterance("Recording stopped");
            speechSynthesis.speak(notification);
          } else {
            handleErrors(
                "Error sending the recorded video:",
                jsonResponse.message,
            );
            var notification = new SpeechSynthesisUtterance("There is a problem");
            speechSynthesis.speak(notification);
          }
        },
        error: function (xhr, status, error) {
          handleErrors("Error sending the recorded video:", status);
          var notification = new SpeechSynthesisUtterance("There is a problem");
          speechSynthesis.speak(notification);
        },
      });
    };
    reader.readAsDataURL(videoBlob);
  }

// Function to handle errors when accessing the user media stream
  function handleErrors(error, isStreamError) {
    var back_url = document.getElementById("back_url");
    var proctoringLoader = document.getElementById("proctoring_loading-overlay");
    if (proctoringLoader) {
      proctoringLoader.style.display = "none";
    }
    if (typeof Swal === "function") {
      var title = isStreamError ? "Error accessing user media" : "Error";
      var message = isStreamError
          ? error +
          "\nTo continue, please grant permission to access your screen and microphone."
          : error;

      Swal.fire({
        icon: "error",
        title: title,
        text: message,
        showCancelButton: true,
        allowOutsideClick: false,
        cancelButtonText: "Exit",
        confirmButtonText: "Reload",
        cancelButtonColor: "#6b7280",
        confirmButtonColor: "var(--color-primary)",
        backdrop: "rgba(0,0,0,0.1)",
      }).then((result) => {
        if (result.isConfirmed) {
          location.reload();
        } else {
          if (back_url) {
            location.href = cleanUrl(back_url.value);
          } else {
            location.href = "./index.php";
          }
        }
      });
    } else {
      var errorMessage = isStreamError
          ? "Error accessing user media:" +
          error +
          "\nTo continue, please grant permission to access your screen and microphone."
          : "Error: " + error;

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

  function cleanUrl(urlStr) {
    return decodeURIComponent(urlStr).replace(/\\/g, "").replace(/"/g, "");
  }

  function showError(error, title = "Error") {
    var back_url = document.getElementById("back_url");
    title = title == "" ? "Error" : title;
    if (typeof Swal === "function") {
      Swal.fire({
        icon: "error",
        title: title,
        text: error,
        showCancelButton: false,
        allowOutsideClick: false,
        confirmButtonText: "OK",
        cancelButtonColor: "#6b7280",
        confirmButtonColor: "var(--color-primary)",
        backdrop: "rgba(0,0,0,0.1)",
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


  var proctoringViolationsStarted = false;
  function startProctoringViolations() {
    if (proctoringViolationsStarted) { return; }
    proctoringViolationsStarted = true;

    if (tabswitchDetection) {
      activateTabSwitchDetection();
    }

    if (faceDetection) {
      activateFaceDetection();
    }

    if (multipleMonitors) {
      activateMultipleMonitorsDetection();
    }
  }

  function showFullscreenModal() {
    // Create the modal structure
    const modalHtml = `
    <div class="modal fade" id="fullscreenModal" tabindex="-1" data-bs-backdrop="static" role="dialog" aria-labelledby="fullscreenModalLabel">
      <div class="modal-dialog modal-dialog-centered" role="document">
        <div class="modal-content">
          <div class="modal-header primary-bg secondary-text">
            <h3 class="modal-title text-center secondary-text" id="fullscreenModalLabel">Enable Fullscreen Mode</h3>
          </div>
          <div class="modal-body">
            <p>To maintain the integrity of the test, please enable fullscreen mode. Failure to do so may be recorded as a violation.</p>
          </div>
          <div class="modal-footer">
            <button type="button" class="forma-button" onclick="enterFullscreen()">Enable Fullscreen</button>
          </div>
        </div>
      </div>
    </div>
  `;

    document.body.insertAdjacentHTML('beforeend', modalHtml);

    var modal = $('#fullscreenModal');
    modal.modal('show');
  }

  function enterFullscreen() {
    const elem = document.documentElement;
    if (elem.requestFullscreen) {
      elem.requestFullscreen();
    } else if (elem.mozRequestFullScreen) {
      elem.mozRequestFullScreen(); // Firefox
    } else if (elem.webkitRequestFullscreen) {
      elem.webkitRequestFullscreen(); // Chrome, Safari, Opera
    } else if (elem.msRequestFullscreen) {
      elem.msRequestFullscreen(); // IE/Edge
    } else {
      alert('Fullscreen API is not supported in this browser.');
    }

    localStorage.setItem('fullscreen', 'true');

    var modalElement = $('#fullscreenModal');
    if (modalElement) {
      modalElement.modal('hide');
    }

    // Close the modal after entering fullscreen
    var modalElement = $('#violationModal');
    if (modalElement) {
      modalElement.modal('hide');
    }

  }


  function activateFullscreenDetection() {
    if (localStorage.getItem('fullscreen') === 'true' && !document.fullscreenElement) {
      enterFullscreen();
    } else if (localStorage.getItem('fullscreen') === null) {
      showFullscreenModal();
    }

    document.addEventListener('fullscreenchange', () => {
      if (!document.fullscreenElement) {
        reportViolation('EXITED_FULL_SCREEN');
      }
    });

    document.addEventListener('webkitfullscreenchange', () => {
      if (!document.webkitFullscreenElement) {
        reportViolation('EXITED_FULL_SCREEN');
      }
    });

    document.addEventListener('mozfullscreenchange', () => {
      if (!document.mozFullScreenElement) {
        reportViolation('EXITED_FULL_SCREEN');
      }
    });

    document.addEventListener('msfullscreenchange', () => {
      if (!document.msFullscreenElement) {
        reportViolation('EXITED_FULL_SCREEN');
      }
    });
  }


  function activateFaceDetection() {
    let facedetection;
    const MODEL_URL = window.frontend.config["url"]["base"] + "/plugins/Proctoring/faceapi/models";

    async function loadModels() {
      await Promise.all([
        faceapi.loadTinyFaceDetectorModel(MODEL_URL),
        faceapi.loadSsdMobilenetv1Model(MODEL_URL),
        faceapi.loadFaceLandmarkModel(MODEL_URL),
        faceapi.loadFaceRecognitionModel(MODEL_URL),
      ]);
    }


    async function getCameraPreview() {
      let cameraPreview = document.querySelector("#cameraPreview");
      if (!cameraPreview) {
        cameraPreview = createCameraPreview();
      }
      const constraints = {
        video: {width: {max: 1280}, height: {max: 720}, frameRate: {max: 15}},
        audio: false,
      };

      try {
        const stream = await navigator.mediaDevices.getUserMedia(constraints);
        cameraPreview.srcObject = stream;
        cameraPreview.play();
      } catch (error) {
        handleErrors(error, true);
      }
    }

    async function detectFaces(cameraPreview, displaySize) {
      try {
        const detections = await faceapi.detectAllFaces(
            cameraPreview,
            new faceapi.TinyFaceDetectorOptions()
        );
        if (detections.length === 0) {
          reportViolation("NO_FACE_DETECTED");
        } else if (detections.length > 1) {
          reportViolation("MULTIPLE_FACES");
        }
      } catch (error) {
        //console.error("Face detection error:", error);
      }
    }

    // Initialize face detection
    async function initFaceDetection() {
      await loadModels();

      await getCameraPreview();
      const cameraPreview = document.querySelector("#cameraPreview");

      $("#cameraPreview").bind("loadedmetadata", function () {
        const displaySize = {width: this.scrollWidth, height: this.scrollHeight};

        detectFaces(cameraPreview, displaySize);

        facedetection = setInterval(() => {
          detectFaces(cameraPreview, displaySize);
        }, violationInterval);
      });
    }

    initFaceDetection();
  }

  function activateTabSwitchDetection() {
    document.addEventListener('visibilitychange', () => {
      if (document.hidden) {
        reportViolation('TAB_SWITCHED');
      }
    });

    window.addEventListener('blur', () => {
      reportViolation('TAB_SWITCHED');
    });
  }

  function activateMultipleMonitorsDetection() {
    if (window.screen.availWidth > window.screen.width) {
      reportViolation('MULTIPLE_MONITORS');
    }

    const monitorCheckInterval = 5000;
    setInterval(() => {
      if (window.screen.availWidth > window.screen.width) {
        reportViolation('MULTIPLE_MONITORS');
      }
    }, monitorCheckInterval);

  }


  function reportViolation(type) {
    // Store the violation
    const data = {
      violation: type,
      idTrack: document.getElementById("idTrack").value,
      timestamp: new Date().toISOString().slice(0, 19).replace('T', ' '),
      clear_previous: isFirstCall,
    };

    isFirstCall = false;

    fetch('ajax.server.php?r=lms/proctoring/reportviolation', {
      method: 'POST',
      headers: {
        'Content-Type': 'application/json',
      },
      body: JSON.stringify(data),
    })
        .then(response => response.json())
        .then(data => {
          // the limit of violations chosen for the site is reached and the site fails such an attempt: the test ends now
          if (data && data.terminate) {
            endTestBecauseOfViolations();
          }
        })
        .catch(error => console.error('Error:', error));

    // Display a modal informing the user of the violation
    if (type !== 'NO_FACE_DETECTED' && type !== 'MULTIPLE_FACES') {
      showViolationModal(type);
    }
  }

  var testEndedForViolations = false;
  function endTestBecauseOfViolations() {
    if (testEndedForViolations) { return; }
    testEndedForViolations = true;
    var message = 'Too many violations were recorded, so the test is ended and counted as failed.';
    if (window.Swal) {
      Swal.fire({ icon: 'error', title: 'Test ended', text: message, allowOutsideClick: false, confirmButtonText: 'OK' }).then(function () { stopTestandEndRecording(); });
    } else {
      alert(message);
      stopTestandEndRecording();
    }
  }

  function showViolationModal(type) {
    // Define violation messages based on type
    const violationMessages = {
      'NOISE_DETECTED': 'Excessive noise has been detected. Please ensure a quiet environment to maintain test integrity.',
      'NO_FACE_DETECTED': 'No face detected. Please ensure your face is visible to the camera.',
      'MULTIPLE_FACES': 'Multiple faces detected. Please ensure only you are present in the frame.',
      'EXITED_FULL_SCREEN': 'You have exited fullscreen mode. Please re-enter fullscreen to continue the test.',
      'TAB_SWITCHED': 'Tab switching is not allowed during the test. Please stay on the test page.',
      'MULTIPLE_MONITORS': 'Multiple monitors detected. Please use only one screen during the test.',
    };

    const message = violationMessages[type] || 'A violation has been detected. Please adhere to the test guidelines.';
    // Additional button for fullscreen violation
    const fullscreenButton = type === 'EXITED_FULL_SCREEN'
        ? `<button type="button" class="forma-button" onclick="enterFullscreen()">Return to Fullscreen</button>`
        : '';

// Create the modal structure
    const modalHtml = `
<div class="modal fade" id="violationModal" tabindex="-1" data-bs-backdrop="static" role="dialog" aria-labelledby="violationModalLabel">
  <div class="modal-dialog modal-dialog-centered" role="document">
    <div class="modal-content">
      <div class="modal-header danger-bg secondary-text">
        <h3 class="modal-title text-center secondary-text" id="violationModalLabel">Violation Detected</h3>
        ${fullscreenButton ? '' : '<button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>'}
      </div>
      <div class="modal-body">
        <p>${message}</p>
      </div>
      <div class="modal-footer">
        ${fullscreenButton}
        ${fullscreenButton ? '' : '<button type="button" class="btn btn-danger" data-bs-dismiss="modal">Close</button>'}
      </div>
    </div>
  </div>
</div>
`;


    // Append the modal to the body and display it
    document.body.insertAdjacentHTML('beforeend', modalHtml);

    const modal = $('#violationModal');
    modal.modal('show');

    // Remove the modal from the DOM after it's hidden
    modal.on('hidden.bs.modal', () => {
      modal.remove();
    });
  }

  function createCameraPreview() {
    // Inject pulse animation once for the recording status indicator.
    if (!document.getElementById("proctoring-widget-style")) {
      var widgetStyle = document.createElement("style");
      widgetStyle.id = "proctoring-widget-style";
      widgetStyle.textContent = `
        @keyframes proctoringPulse {
          0% { transform: scale(1); opacity: 0.95; }
          70% { transform: scale(1.35); opacity: 0.45; }
          100% { transform: scale(1); opacity: 0.95; }
        }
      `;
      document.head.appendChild(widgetStyle);
    }

    // Check if the div container already exists
    var cameraDiv = document.getElementById("cameraDiv");
    if (!cameraDiv) {
      // Create the div container
      cameraDiv = document.createElement("div");
      cameraDiv.id = "cameraDiv";
      cameraDiv.style.cssText = `
      position: fixed;
      top: 98px;
      right: 220px;
      width: 360px;
      min-height: 122px;
      padding: 10px 14px;
      border: 1px solid var(--color-primary);
      z-index: 99999;
      border-radius: 16px;
      background: var(--color-primary);
      box-shadow: 0 8px 18px rgba(0, 0, 0, 0.16);
      display: flex;
      align-items: center;
      cursor: move;
    `;
      document.body.appendChild(cameraDiv);

      var cheader = document.createElement("div");
      cheader.id = "cameradiv-header";
      cheader.style.cssText = `
      display: flex;
      justify-content: flex-start;
      align-items: center;
      gap: 14px;
      width: 100%;
    `;
      cameraDiv.appendChild(cheader);

      var cameraPreview = document.createElement("video");
      cameraPreview.id = "cameraPreview";
      cameraPreview.style.cssText = `
      width: 100px;
      height: 100px;
      border-radius: 50%;
      object-fit: cover;
      background: rgba(0, 0, 0, 0.2);
      border: 2px solid rgba(255, 255, 255, 0.35);
      flex-shrink: 0;
    `;
      cheader.appendChild(cameraPreview);

      var metaWrapper = document.createElement("div");
      metaWrapper.style.cssText = `
      display: flex;
      flex-direction: column;
      justify-content: center;
      gap: 6px;
      min-width: 0;
    `;
      cheader.appendChild(metaWrapper);

      var studentLabel = document.createElement("p");
      studentLabel.style.cssText = `
      margin: 0;
      color: rgba(255, 255, 255, 0.95);
      font-size: 13px;
      line-height: 1.2;
    `;
      studentLabel.innerText = "Student Name:";
      metaWrapper.appendChild(studentLabel);

      var proctorUser = document.createElement("p");
      proctorUser.id = "proctor-user";
      proctorUser.style.cssText = `
      margin: 0;
      color: var(--color-white);
      font-size: 16px;
      font-weight: 700;
      line-height: 1;
      max-width: 210px;
      overflow: hidden;
      text-overflow: ellipsis;
      white-space: nowrap;
    `;
      proctorUser.innerText = (proctorUserName !== null && proctorUserName !== "") ? proctorUserName : "";
      metaWrapper.appendChild(proctorUser);

      var statusRow = document.createElement("div");
      statusRow.style.cssText = `
      display: flex;
      align-items: center;
      gap: 6px;
    `;
      metaWrapper.appendChild(statusRow);

      var pulseDot = document.createElement("span");
      pulseDot.style.cssText = `
      width: 9px;
      height: 9px;
      border-radius: 50%;
      background: #ff3d3d;
      display: inline-block;
      animation: proctoringPulse 1.2s infinite;
    `;
      statusRow.appendChild(pulseDot);

      var statusText = document.createElement("p");
      statusText.id = "status-text";
      statusText.style.cssText = `
      margin: 0;
      color: rgba(255, 255, 255, 0.95);
      font-style: italic;
      font-weight: 600;
      font-size: 12px;
      line-height: 1.2;
    `;
      statusText.innerText = "Recording in Progress";
      statusRow.appendChild(statusText);
    }

    // Attach draggable functionality to the header
    var cameraDivHeader = document.getElementById("cameradiv-header");
    document.getElementById("proctor-user").innerText = (proctorUserName !== null && proctorUserName !== "") ? proctorUserName : "";
    makeElementDraggable(cameraDiv, cameraDivHeader || cameraDiv);

    var cameraPreviewEl = document.getElementById("cameraPreview");
    return cameraPreviewEl;

  }


// Function to make an element draggable using a handle
  function makeElementDraggable(elmnt, elhandle) {
    var pos1 = 0, pos2 = 0, pos3 = 0, pos4 = 0;
    elhandle.onmousedown = dragMouseDown;

    function dragMouseDown(e) {
      e = e || window.event;
      e.preventDefault();
      // get the mouse cursor position at startup:
      pos3 = e.clientX;
      pos4 = e.clientY;
      document.onmouseup = closeDragElement;
      // call a function whenever the cursor moves:
      document.onmousemove = elementDrag;
    }

    function elementDrag(e) {
      e = e || window.event;
      e.preventDefault();
      // calculate the new cursor position:
      pos1 = pos3 - e.clientX;
      pos2 = pos4 - e.clientY;
      pos3 = e.clientX;
      pos4 = e.clientY;
      // set the element's new position:
      elmnt.style.top = (elmnt.offsetTop - pos2) + "px";
      elmnt.style.left = (elmnt.offsetLeft - pos1) + "px";
    }

    function closeDragElement() {
      // stop moving when mouse button is released:
      document.onmouseup = null;
      document.onmousemove = null;
    }
  }

