$(function() {
  "use strict";

  const openBtn = document.getElementById("openBtn");
  const notificationBox = document.getElementById("notificationBox");
  const closeBtn = document.querySelector(".closeBtn");

  function openNotification() {
    notificationBox.style.right = "20px";
  }

  function closeNotification() {
    notificationBox.style.right = "-300px";
  }

  function toggleNotification() {
    var isOpen = notificationBox.style.right === "20px";
    if (isOpen) {
      closeNotification();
    } else {
      openNotification();
    }
  }

  if (openBtn !== null) {
    openBtn.addEventListener("click", toggleNotification);
  }

  if (openBtn !== null) {
    closeBtn.addEventListener("click", closeNotification);
  }

  $(".gpoll-table").dataTable({
    sort: true,
    aLengthMenu: [
      [5, 10, 15, 25, 50, 100, -1],
      [5, 10, 15, 25, 50, 100, "All"]
    ],
    iDisplayLength: 10
  });

  $(".gquiz-table").dataTable({
    sort: true,
    aLengthMenu: [
      [5, 10, 15, 25, 50, 100, -1],
      [5, 10, 15, 25, 50, 100, "All"]
    ],
    iDisplayLength: 10
  });
});

function renderTigaLucideIcons(root) {
  if (window.lucide && window.lucide.createIcons) {
    window.lucide.createIcons({root: root || document});
  }
}

function addOption(allowCheck = false) {
  const optionsContainer = document.getElementById("options");
  const optionGroup = document.createElement("div");
  optionGroup.className = "option-group d-flex align-items-center mb-2 gap-2";
  const optionCount = document.getElementById("optionCount");
  const currentCount = parseInt(optionCount.value);

  if (allowCheck) {
    optionGroup.innerHTML = `
        <label style="flex: 0 0 120px;">Option ${currentCount + 1}</label>
        <input type="text" name="option_text[]" id="option_text_${currentCount + 1}" class="form-control" placeholder="Add Option" style="flex: 1;" required>
        <button type="button" class="forma-button__action forma-delete remove-btn" title="Remove Option" onclick="removeOption(this)"><i data-lucide="x"></i></button>
        <div style="margin-left:8px; display:flex; align-items:center; gap:6px;">
          <input class="form-check-input" type="radio" name="correct_option" id="correct_option_${currentCount + 1}" value="${currentCount + 1}">
          <label class="form-check-label" for="correct_option_${currentCount + 1}">Correct Answer</label>
        </div>
    `;
  } else {
    optionGroup.innerHTML = `
        <label style="flex: 0 0 120px;">Option ${currentCount + 1}</label>
        <input type="text" name="option_text[]" id="option_text_${currentCount + 1}" class="form-control" placeholder="Add Option" style="flex: 1;" required>
        <button type="button" class="forma-button__action forma-delete remove-btn" title="Remove Option" onclick="removeOption(this)"><i data-lucide="x"></i></button>
    `;
  }

  optionsContainer.appendChild(optionGroup);
  renderTigaLucideIcons(optionGroup);
  // Update the option count
  optionCount.value = currentCount + 1;
}

function removeOption(button) {
  const optionsContainer = document.getElementById("options");
  if (optionsContainer.children.length > 2) {
    button.closest(".option-group").remove();
    updatePollOptionLabels();
  } else {
    alert("You must have at least two options.");
  }
}

function updatePollOptionLabels() {
  const optionGroups = document.querySelectorAll(".option-group");
  optionGroups.forEach((group, index) => {
    const label = group.querySelector("label");
    const correct_option = group.querySelector(".form-check-input");
    if(correct_option){
        correct_option.value = index + 1;
    }
    label.textContent = `Option ${index + 1}`;
  });
}

function validateQuestionForm() {
    const correctOptionSelected = document.querySelector('input[name="correct_option"]:checked');
    if (!correctOptionSelected) {
        alert('Please select the correct answer.');
        return false;
    }
    return true;
}

function submitPoll(poupId='pollPopup') {
  var formData = new FormData();
  var pollId = document.getElementById("pollId").value;
  var optionElement = document.querySelector(
    'input[name="pollOption"]:checked'
  );
  var optionId = optionElement ? optionElement.value : null;

  if (!optionId) {
    alert("Please select a an option to continue");
    return;
  }

  const submitBtn = document.getElementById("pollvotebtn");
  submitBtn.innerHTML = '<i data-lucide="loader-circle" class="lucide-spin"></i> Submitting Poll...';
  renderTigaLucideIcons(submitBtn);
  submitBtn.disabled = true;

  formData.append("pollId", pollId);
  formData.append("optionId", optionId);
  formData.append("authentic_request", $("#authentic_pollreq").val());
  $.ajax({
    type: "POST",
    url: "index.php?r=alms/tiga/save_pollvote",
    data: formData,
    cache: false,
    contentType: false,
    processData: false,
    success: function(data) {
      submitBtn.innerHTML = 'Submit Vote';
      renderTigaLucideIcons(submitBtn);
      submitBtn.disabled = false;
      var resp = JSON.parse(data);
      if (resp.success === true || resp.success === "true") {
        if(resp.pollreport && Object.keys(resp.pollreport).length > 0){
          var pollreportHtml = `<div class="poll_container px-1"><div class="tiga-question-container mb-3">${resp.pollreport.question}</div>`;
          resp.pollreport.options.forEach((option, index) => {
              const optionCard = `
                <div class="card poll-repoort-card px-1 mb-3 border-0">
                  <div class="card-body py-0">
                    <h4 class="card-title fw-bold pt-0 mt-2">
                      ${index + 1}. ${option.option_text} <span class="float-end">${option.vote_percentage}%</span>
                    </h4>
                    <div class="progress poll-progress poll-pgb mb-1 primary-bg">
                      <div class="progress-bar primary-bg progress-bar-striped" role="progressbar" aria-valuenow="${option.vote_percentage}" aria-valuemin="0" aria-valuemax="100" style="width: ${option.vote_percentage}%;"></div>
                    </div>
                    <p class="float-start my-0 mb-2 primary-color">
                      ${option.vote_count} ${option.vote_count > 1 ? 'Votes' : 'Vote'}
                    </p>
                  </div>
                </div>
              `;
              pollreportHtml += optionCard;
          });
          pollreportHtml += '</div>';

          updateTigaPopup(poupId,'title',"POLL RESULT");
          updateTigaPopup(poupId,'body',pollreportHtml);
        }
      }
      else {
        submitBtn.innerHTML = 'Submit Vote';
        renderTigaLucideIcons(submitBtn);
        submitBtn.disabled = false;
        alert('An error occured while submitting the poll');
      }
    },
    error: function(error) {
      submitBtn.innerHTML = 'Submit Vote';
      renderTigaLucideIcons(submitBtn);
      submitBtn.disabled = false;
      alert('An error occured:'+ error);
    }
  });
}

function closeTigaDialog(button){
  $(button).closest(".tiga-popup").fadeOut(300, function() {
    $(this).remove();
  });
}

function startQuiz(quizId,poupId='quizPopup') {
  if (!quizId) {
    return;
  }

  const formData = new FormData();
  const startQuizBtn = document.getElementById("startquizbtn");
  startQuizBtn.innerHTML = '<i data-lucide="loader-circle" class="lucide-spin"></i> Loading Quiz...';
  renderTigaLucideIcons(startQuizBtn);
  startQuizBtn.disabled = true;

  formData.append("quizid", quizId);
  formData.append("authentic_request", $("#authentic_quizreq").val());

  $.ajax({
    type: "POST",
    url: "index.php?r=alms/tiga/loadquiz",
    data: formData,
    cache: false,
    contentType: false,
    processData: false,
    success: function(data) {
      startQuizBtn.innerHTML = 'Start Quiz';
      renderTigaLucideIcons(startQuizBtn);
      startQuizBtn.disabled = false;

      try {
        const resp = JSON.parse(data);
        if (resp.success) {
          const { userQuizId, quizdata, authentic_request } = resp.data;
          const quizQuestions = quizdata.questions;

          let quizHtml = `<div class="tiga-question-container">${quizdata.title}</div>
          <div class="quiz_container" id="quiz_container">
          <input type="hidden" name="authentic_quizreq" id="authentic_quizreq" value="${authentic_request}"/>
          <input type="hidden" name="quizId" id="quizId" value="${quizdata.id}"/>
          <input type="hidden" name="userQuizId" id="userQuizId" value="${userQuizId}"/>`;

          // Loop through the questions and render them with options
          quizQuestions.forEach((question, index) => {
            quizHtml += `<div class="quiz-question py-3"><h5 class="primary-color">${index + 1}. ${question.question_text}</h5>`;
            quizHtml += `<div class="options-container mt-4">`;
            question.options.forEach(option => {
              quizHtml += `<div class="form-check quiz-check">
                              <input type="hidden" name="question_id_${index}" id="question_id_${index}_${option.option_id}" value="${question.question_id}"/>
                              <input class="form-check-input" type="radio" name="question_${index}" id="option_${index}_${option.option_id}" value="${option.option_id}">
                              <label class="form-check-label options-label" for="option_${index}_${option.option_id}">${option.option_text}</label>
                          </div>`;
            });
            quizHtml += `</div></div>`;
          });

          quizHtml += `<div class="text-center px-3"><button type="button" id="quizsubmitbtn" class="forma-button w-p100" onclick="submitQuiz('${poupId}');">Submit Quiz</button></div></div>`;

          updateTigaPopup(poupId,'body',quizHtml)
        } else {
          alert("Failed to load quiz:", resp.message);
        }
      } catch (e) {
        //alert("Error parsing response:", e);
      }
    },
    error: function(error) {
      startQuizBtn.innerHTML = 'Start Quiz';
      renderTigaLucideIcons(startQuizBtn);
      startQuizBtn.disabled = false;
      alert('An error has occured');
    }
  });
}

function submitQuiz(poupId='quizPopup') {
  const quizId = document.getElementById('quizId').value;
  const userQuizId = document.getElementById('userQuizId').value;
  const quizAnswers = {};
  const quizQuestions = document.querySelectorAll('.quiz-question');

  const submitBtn = document.getElementById("quizsubmitbtn");
  submitBtn.innerHTML = '<i data-lucide="loader-circle" class="lucide-spin"></i> Submitting Quiz...';
  renderTigaLucideIcons(submitBtn);
  submitBtn.disabled = true;

  for (let index = 0; index < quizQuestions.length; index++) {
    const question = quizQuestions[index];
    const question_id = question.querySelector(`input[name="question_id_${index}"]`).value;
    const selectedOption = question.querySelector(`input[name="question_${index}"]:checked`);
    if (selectedOption) {
      quizAnswers[question_id] = selectedOption.value;
    } else {
      // Alert if question is unanswered and scroll to the question
      alert(`Please answer question ${index + 1}.`);
      question.scrollIntoView({ behavior: 'smooth', block: 'center' });
      return;
    }
  }
  const formData = new FormData();
  formData.append("userQuizId", userQuizId);
  formData.append("quizId", quizId);
  formData.append("quizAnswers", JSON.stringify(quizAnswers));
  formData.append("authentic_request", $("#authentic_quizreq").val());

  $.ajax({
    type: "POST",
    url: "index.php?r=alms/tiga/save_user_quiz",
    data: formData,
    cache: false,
    contentType: false,
    processData: false,
    success: function(data) {
      submitBtn.innerHTML = 'Submit Quiz';
      renderTigaLucideIcons(submitBtn);
      submitBtn.disabled = false;
      const resp = JSON.parse(data);
      if (resp.success) {
        var respHtml = '';
        if(resp.passed){
            respHtml = `<div class="pyro"><div class="before"></div><div class="after"></div></div>
            <div class="d-flex flex-column justify-content-center align-items-center text-center">
            <image class="img-fluid trophy-img" id="trophy-img" src="${resp.trophy_image}" />
            <h4 class="mt-0 primary-color">Congratulations!</h4>
            <h5 class="my-0 primary-color">You got ${resp.score} out of ${resp.totalq_questions}</h5>
            <p id="point_label" class="mt-3">Earned points</p>
            <div class="earned-point" id="earned-point">${resp.quizData.point_incentive} pts</div>
            <div class="text-center mt-3 px-3 mb-5"><a href="${resp.dashboardUrl}" class="forma-button forma-button-v1">View in dashbooard</a></div>
            </div>`;
        }else{
          respHtml = `<div class="d-flex flex-column justify-content-center align-items-center text-center">
          <button type="button" class="toast-close-button align-self-end" role="button" onclick="closeTigaDialog(this);">×</button>
          <i data-lucide="thumbs-down" class="lucide-5x primary-color mb-5"></i>
          <h4 class="mt-0 primary-color">Oops!!!</h4>
          <h5 class="my-0 primary-color">You got ${resp.score} out of ${resp.totalq_questions}</h5>
          <p id="point_label" class="mt-3 mb-5">Better luck next time</p>
          </div>`;
        }
        updateTigaPopup(poupId,'body',respHtml)
      } else {
        submitBtn.innerHTML = 'Submit Quiz';
        renderTigaLucideIcons(submitBtn);
        submitBtn.disabled = false;
        alert("Failed to submit quiz: " + resp.message);
      }
    },
    error: function() {
      submitBtn.innerHTML = 'Submit Quiz';
      renderTigaLucideIcons(submitBtn);
      submitBtn.disabled = false;
      alert("Error submitting quiz. Please try again.");
    }
  });
}

function showTigaPopup({
  id = 'tigaPopup',
  title = '',
  body = '',
  popupClass = '',
  autoClose = true,
  autoCloseTime = 5000,
  showCloseButton = true,
  position = 'tiga-bottom-right',
  delay = 0,
  onClose = null
} = {}) {
  const popupContainer = document.createElement('div');
  popupContainer.classList.add('tiga-popup-container');
  if(position){
    popupContainer.classList.add(position);
  }
  if (id) {
    popupContainer.id = id;
  }

  const popup = document.createElement('div');
  popup.classList.add('tiga-popup');
  if(popupClass){
    popup.classList.add(popupClass);
  }


  // Create the header (title and close button)
  let popupTitle;
  if (title || showCloseButton) {
    const popupHeader = document.createElement('div');
    popupHeader.classList.add('tiga-popup-header');
    if (title) {
      popupTitle = document.createElement('div');
      popupTitle.classList.add('tiga-popup-title');
      popupTitle.innerHTML = title;
      popupHeader.appendChild(popupTitle);
    }

    if (showCloseButton) {
      const closeButton = document.createElement('button');
      closeButton.innerText = '×';
      closeButton.classList.add('tiga-popup-close-button');
      closeButton.onclick = () => {
          if (onClose) onClose();
          popupContainer.remove();
      };
      popupHeader.appendChild(closeButton);
    }

    popup.appendChild(popupHeader);
  }

  // Add the body content (supports HTML content)
  const popupBody = document.createElement('div');
  popupBody.classList.add('tiga-popup-body');
  popupBody.innerHTML = body;
  renderTigaLucideIcons(popupBody);
  popup.appendChild(popupBody);

  popupContainer.appendChild(popup);

  if (delay) {
    setTimeout(() => {
      document.body.appendChild(popupContainer);
    }, delay);
  }
  else{
    document.body.appendChild(popupContainer);
  }

  // Auto-close the popup if autoClose is true
  if (autoClose) {
    setTimeout(() => {
        popupContainer.remove();
    }, autoCloseTime);
  }
}

function closeTigaPopupById(popupId) {
  const popupElement = document.getElementById(popupId);
  if (popupElement) {
    popupElement.remove();
  }
}

function updateTigaPopup(popupId, contentType, newContent) {
  var popupElement = document.getElementById(popupId);
  if (popupElement) {
      if (contentType === 'title') {
        var titleElement = popupElement.querySelector('.tiga-popup-title');
        if (titleElement) {
            titleElement.innerHTML = newContent;
        }
      } else if (contentType === 'body') {
        var bodyElement = popupElement.querySelector('.tiga-popup-body');
        if (bodyElement) {
            bodyElement.innerHTML = newContent;
            renderTigaLucideIcons(bodyElement);
        }
      }
  }
}
