var proctoringPopup;
var streamingInProgress = false;
var isFirstCall = true;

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

window.addEventListener("message", function (event) {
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
        cancelButtonColor: "#DD6B55",
        confirmButtonColor: "#980B80",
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


  function markLastChunkInDb(chunkIndex, sessionToken) {
    if (chunkIndex > 0) {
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
    } else {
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
        cancelButtonColor: "#DD6B55",
        confirmButtonColor: "#980B80",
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
        cancelButtonColor: "#DD6B55",
        confirmButtonColor: "#980B80",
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


  function startProctoringViolations() {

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
        })
        .catch(error => console.error('Error:', error));

    // Display a modal informing the user of the violation
    if (type !== 'NO_FACE_DETECTED' && type !== 'MULTIPLE_FACES') {
      showViolationModal(type);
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
    // Check if the div container already exists
    var cameraDiv = document.getElementById("cameraDiv");
    if (!cameraDiv) {
      // Create the div container
      cameraDiv = document.createElement("div");
      cameraDiv.id = "cameraDiv";
      cameraDiv.style.cssText = `
      position: fixed;
      top: 90px;
      right: 10px;
      width: 272px;
      /*height: 250px;*/
      border: 1px solid var(--color-primary);
      z-index: 99999;
      border-radius: 16px;
      background: var(--color-white);
      display: flex;
      flex-direction: column;
    `;
      document.body.appendChild(cameraDiv);

      // Create the header
      var cheader = document.createElement("div");
      cheader.id = "cameradiv-header";
      cheader.style.cssText = `
      display: flex;
      justify-content: flex-start;
      align-items: center;
      margin: 10px;
      border-top-left-radius: inherit;
      border-top-right-radius: inherit;
      height: 20px;
      cursor:move;
    `;
      cameraDiv.appendChild(cheader);

      // Add SVG to the header
      var csvg = document.createElementNS("http://www.w3.org/2000/svg", "svg");
      csvg.setAttribute("width", "20");
      csvg.setAttribute("height", "24");
      csvg.setAttribute("viewBox", "0 0 20 24");
      csvg.setAttribute("fill", "none");
      csvg.setAttribute("xmlns", "http://www.w3.org/2000/svg");
      csvg.innerHTML = `
      <mask id="mask0_243_215" style="mask-type:alpha" maskUnits="userSpaceOnUse" x="0" y="0" width="20" height="24">
        <rect width="20" height="23.4783" fill="#D9D9D9"/>
      </mask>
      <g mask="url(#mask0_243_215)">
        <path d="M9.99739 16.9908C11.1502 16.9908 12.1328 16.5813 12.9453 15.7624C13.7578 14.9434 14.1641 13.953 14.1641 12.791C14.1641 11.6291 13.7578 10.6386 12.9453 9.81967C12.1328 9.00071 11.1502 8.59123 9.99739 8.59123C8.84462 8.59123 7.86198 9.00071 7.04948 9.81967C6.23698 10.6386 5.83073 11.6291 5.83073 12.791C5.83073 13.953 6.23698 14.9434 7.04948 15.7624C7.86198 16.5813 8.84462 16.9908 9.99739 16.9908ZM9.99739 21.1906C8.84462 21.1906 7.76128 20.9701 6.74739 20.5291C5.73351 20.0881 4.85156 19.4897 4.10156 18.7337C3.35156 17.9777 2.75781 17.0888 2.32031 16.0668C1.88281 15.0449 1.66406 13.953 1.66406 12.791C1.66406 11.6291 1.88281 10.5371 2.32031 9.51518C2.75781 8.49324 3.35156 7.60428 4.10156 6.84832C4.85156 6.09236 5.73351 5.49389 6.74739 5.05291C7.76128 4.61194 8.84462 4.39145 9.99739 4.39145C11.1502 4.39145 12.2335 4.61194 13.2474 5.05291C14.2613 5.49389 15.1432 6.09236 15.8932 6.84832C16.6432 7.60428 17.237 8.49324 17.6745 9.51518C18.112 10.5371 18.3307 11.6291 18.3307 12.791C18.3307 13.953 18.112 15.0449 17.6745 16.0668C17.237 17.0888 16.6432 17.9777 15.8932 18.7337C15.1432 19.4897 14.2613 20.0881 13.2474 20.5291C12.2335 20.9701 11.1502 21.1906 9.99739 21.1906ZM9.99739 19.5107C11.8585 19.5107 13.4349 18.8597 14.7266 17.5578C16.0182 16.2558 16.6641 14.6669 16.6641 12.791C16.6641 10.9151 16.0182 9.32619 14.7266 8.02426C13.4349 6.72233 11.8585 6.07136 9.99739 6.07136C8.13628 6.07136 6.5599 6.72233 5.26823 8.02426C3.97656 9.32619 3.33073 10.9151 3.33073 12.791C3.33073 14.6669 3.97656 16.2558 5.26823 17.5578C6.5599 18.8597 8.13628 19.5107 9.99739 19.5107Z" fill="#D41304"/>
      </g>
    `;
      cheader.appendChild(csvg);

      var statusText = document.createElement("p");
      statusText.id = "status-text";
      statusText.style.cssText = `
      margin: 0 10px;
      color: var(--color-delete-text);
      font-style: italic;
      font-weight: 600;
    `;
      statusText.innerText = "Recording in Progress";
      cheader.appendChild(statusText);

      // Create the video element
      var cameraPreview = document.createElement("video");
      cameraPreview.id = "cameraPreview";
      cameraPreview.style.cssText = `
      width: 100%;
      height: 100%;
      background: var(--color-grey);
    `;
      cameraDiv.appendChild(cameraPreview);

      // Create the footer
      var cfooter = document.createElement("div");
      cfooter.id = "cameradiv-footer";
      cfooter.style.cssText = `
      display: flex;
      justify-content: center;
      align-items: center;
      margin: 10px;
      border-bottom-left-radius: inherit;
      border-bottom-right-radius: inherit;
      height: 20px;
    `;
      cameraDiv.appendChild(cfooter);

      var proctorUser = document.createElement("p");
      proctorUser.id = "proctor-user";
      proctorUser.style.cssText = `
      font-size: 16px;
      font-weight: 600;
      color: var(--color-primary);
    `;
      proctorUser.innerText = (proctorUserName !== null && proctorUserName !== '') ? proctorUserName : '';
      cfooter.appendChild(proctorUser);
    }

    // Attach draggable functionality to the header
    var cameraDivHeader = document.getElementById("cameradiv-header");
    document.getElementById("proctor-user").innerText = (proctorUserName !== null && proctorUserName !== '') ? proctorUserName : '';
    makeElementDraggable(cameraDiv, cameraDivHeader);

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

});