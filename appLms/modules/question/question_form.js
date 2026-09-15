/**
 * Question Form JavaScript
 * Handles dynamic answer addition, deletion, radio selection toggling,
 * and question type selector redirection for the modern Question Creation UI.
 */
document.addEventListener("DOMContentLoaded", function () {
    const answersContainer = document.getElementById("answers-container");
    const btnAddAnswer = document.getElementById("btn-add-answer");
    const numAnswerField = document.getElementById("num_answer");
    const typeSelector = document.getElementById("type_quest_selector");

    if (!answersContainer) return;

    // Update 'Correct' pill badge visibility based on checked radio or checkbox
    function updateCorrectBadges() {
        const rows = answersContainer.querySelectorAll(".answer-row");
        rows.forEach(row => {
            const input = row.querySelector(".answer-radio-input, .answer-checkbox-input");
            const badge = row.querySelector(".badge-correct-pill");
            if (badge) {
                if (input && input.checked) {
                    badge.classList.remove("d-none");
                } else {
                    badge.classList.add("d-none");
                }
            }
        });
    }

    // Re-index answer rows to ensure contiguous array keys for PHP backend
    function reindexAnswerRows() {
        const rows = answersContainer.querySelectorAll(".answer-row");
        rows.forEach((row, idx) => {
            row.setAttribute("data-index", idx);

            const radio = row.querySelector(".answer-radio-input");
            if (radio) {
                radio.id = "is_correct_" + idx;
                radio.value = idx;
            }

            const checkbox = row.querySelector(".answer-checkbox-input");
            if (checkbox) {
                checkbox.id = "is_correct_" + idx;
                checkbox.name = "is_correct[" + idx + "]";
            }

            const input = row.querySelector(".answer-text-input");
            if (input) {
                input.id = "answer_" + idx;
                input.name = "answer[" + idx + "]";
            }

            const comment = row.querySelector('input[name^="comment"]');
            if (comment) comment.name = "comment[" + idx + "]";

            const scoreCorrect = row.querySelector('input[name^="score_correct"]');
            if (scoreCorrect) scoreCorrect.name = "score_correct[" + idx + "]";

            const scoreIncorrect = row.querySelector('input[name^="score_incorrect"]');
            if (scoreIncorrect) scoreIncorrect.name = "score_incorrect[" + idx + "]";

            const ansId = row.querySelector('input[name^="answer_id"]');
            if (ansId) ansId.name = "answer_id[" + idx + "]";
        });

        if (numAnswerField) {
            numAnswerField.value = rows.length;
        }

        updateCorrectBadges();
    }

    // Event listener for radio or checkbox change
    answersContainer.addEventListener("change", function (e) {
        if (e.target && (e.target.classList.contains("answer-radio-input") || e.target.classList.contains("answer-checkbox-input"))) {
            updateCorrectBadges();
        }
    });

    // Event listener for adding answer
    if (btnAddAnswer) {
        btnAddAnswer.addEventListener("click", function () {
            const rows = answersContainer.querySelectorAll(".answer-row");
            const newIndex = rows.length;
            const isMultiple = Boolean(answersContainer.querySelector(".answer-checkbox-input"));

            const rowDiv = document.createElement("div");
            rowDiv.className = "answer-row d-flex align-items-center gap-3 mb-3";
            rowDiv.setAttribute("data-index", newIndex);

            const indicatorHtml = isMultiple
                ? `<input type="checkbox" id="is_correct_${newIndex}" name="is_correct[${newIndex}]" value="1" class="answer-checkbox-input form-check-input">`
                : `<input type="radio" id="is_correct_${newIndex}" name="is_correct" value="${newIndex}" class="answer-radio-input">`;

            rowDiv.innerHTML = `
                <div class="answer-choice-indicator">
                    ${indicatorHtml}
                </div>
                <div class="answer-input-container flex-grow-1 position-relative">
                    <input type="text" id="answer_${newIndex}" name="answer[${newIndex}]" value="" class="form-control answer-text-input" placeholder="Enter answer text...">
                    <input type="hidden" name="comment[${newIndex}]" value="">
                    <input type="hidden" name="score_correct[${newIndex}]" value="1.0">
                    <input type="hidden" name="score_incorrect[${newIndex}]" value="0.0">
                    <span class="badge-correct-pill d-none">Correct</span>
                </div>
                <button type="button" class="btn-delete-answer" title="Delete answer" aria-label="Delete answer">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                        <polyline points="3 6 5 6 21 6"/>
                        <path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"/>
                    </svg>
                </button>
            `;

            answersContainer.appendChild(rowDiv);
            reindexAnswerRows();

            const newInput = rowDiv.querySelector(".answer-text-input");
            if (newInput) newInput.focus();
        });
    }

    // Event listener for deleting answer
    answersContainer.addEventListener("click", function (e) {
        const deleteBtn = e.target.closest(".btn-delete-answer");
        if (!deleteBtn) return;

        const rows = answersContainer.querySelectorAll(".answer-row");
        if (rows.length <= 2) {
            if (typeof LMSNotification !== "undefined" && LMSNotification.warning) {
                LMSNotification.warning("A question must have at least two answer options.");
            } else {
                alert("A question must have at least two answer options.");
            }
            return;
        }

        const rowToDelete = deleteBtn.closest(".answer-row");
        if (!rowToDelete) return;

        const radio = rowToDelete.querySelector(".answer-radio-input");
        const wasCheckedRadio = radio && radio.checked;

        rowToDelete.remove();
        reindexAnswerRows();

        if (wasCheckedRadio) {
            const firstRadio = answersContainer.querySelector(".answer-radio-input");
            if (firstRadio) {
                firstRadio.checked = true;
                updateCorrectBadges();
            }
        }
    });

    // Question type selector redirection
    if (typeSelector) {
        typeSelector.addEventListener("change", function () {
            const selectedType = this.value;
            const idTest = this.getAttribute("data-idtest");
            const backUrl = this.getAttribute("data-back");

            if (selectedType && idTest) {
                window.location.href = `index.php?modname=question&op=create&type_quest=${encodeURIComponent(selectedType)}&idTest=${encodeURIComponent(idTest)}&back_test=${backUrl}`;
            }
        });
    }

    // Initial badge update
    updateCorrectBadges();
});
