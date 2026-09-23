/**
 * Question Form JavaScript
 * Handles dynamic answer addition, deletion, radio selection toggling,
 * association pair management, and question type selector redirection
 * for the modern Question Creation UI.
 */
document.addEventListener("DOMContentLoaded", function () {
    const triggerBtn = document.getElementById("question_type_trigger");
    const dropdownMenu = document.getElementById("question_type_menu");
    const typeSelector = document.getElementById("type_quest_selector");

    // Custom question type dropdown handling
    if (triggerBtn && dropdownMenu) {
        function openDropdown() {
            dropdownMenu.classList.add("show");
            triggerBtn.classList.add("open");
            triggerBtn.setAttribute("aria-expanded", "true");
        }

        function closeDropdown() {
            dropdownMenu.classList.remove("show");
            triggerBtn.classList.remove("open");
            triggerBtn.setAttribute("aria-expanded", "false");
        }

        // Toggle dropdown on trigger click
        triggerBtn.addEventListener("click", function (e) {
            e.stopPropagation();
            if (this.disabled || this.classList.contains("disabled")) return;
            const isOpen = dropdownMenu.classList.contains("show");
            if (isOpen) {
                closeDropdown();
            } else {
                openDropdown();
            }
        });

        // Close when clicking anywhere outside
        document.addEventListener("click", function (e) {
            if (!dropdownMenu.contains(e.target) && !triggerBtn.contains(e.target)) {
                closeDropdown();
            }
        });

        // Keyboard navigation and closing
        triggerBtn.addEventListener("keydown", function (e) {
            if (e.key === "ArrowDown" || e.key === "Enter" || e.key === " ") {
                if (!dropdownMenu.classList.contains("show")) {
                    e.preventDefault();
                    openDropdown();
                    const firstItem = dropdownMenu.querySelector(".question-type-menu-item");
                    if (firstItem) firstItem.focus();
                }
            }
        });

        document.addEventListener("keydown", function (e) {
            if (e.key === "Escape" && dropdownMenu.classList.contains("show")) {
                closeDropdown();
                triggerBtn.focus();
            }
        });

        // Question type menu item click / keyboard selection
        const menuItems = dropdownMenu.querySelectorAll(".question-type-menu-item");
        menuItems.forEach((item, index) => {
            item.addEventListener("click", function (e) {
                e.stopPropagation();
                const selectedType = this.getAttribute("data-value");
                if (!selectedType) return;

                if (typeSelector) {
                    typeSelector.value = selectedType;
                    const idTest = typeSelector.getAttribute("data-idtest");
                    const backUrl = typeSelector.getAttribute("data-back");

                    if (idTest) {
                        window.location.href = `index.php?modname=question&op=create&type_quest=${encodeURIComponent(selectedType)}&idTest=${encodeURIComponent(idTest)}&back_test=${backUrl}`;
                        return;
                    }
                    typeSelector.dispatchEvent(new Event("change"));
                }
                closeDropdown();
            });

            item.addEventListener("keydown", function (e) {
                if (e.key === "Enter" || e.key === " ") {
                    e.preventDefault();
                    this.click();
                } else if (e.key === "ArrowDown") {
                    e.preventDefault();
                    const next = menuItems[index + 1] || menuItems[0];
                    next.focus();
                } else if (e.key === "ArrowUp") {
                    e.preventDefault();
                    const prev = menuItems[index - 1] || menuItems[menuItems.length - 1];
                    prev.focus();
                }
            });
        });
    } else if (typeSelector) {
        // Fallback for native select
        typeSelector.addEventListener("change", function () {
            const selectedType = this.value;
            const idTest = this.getAttribute("data-idtest");
            const backUrl = this.getAttribute("data-back");

            if (selectedType && idTest) {
                window.location.href = `index.php?modname=question&op=create&type_quest=${encodeURIComponent(selectedType)}&idTest=${encodeURIComponent(idTest)}&back_test=${backUrl}`;
            }
        });
    }

    // --- Choice Answers Management (Single choice, Multiple choice, Inline choice) ---
    const answersContainer = document.getElementById("answers-container");
    const btnAddAnswer = document.getElementById("btn-add-answer");
    const numAnswerField = document.getElementById("num_answer");

    if (answersContainer) {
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
                if (scoreCorrect) {
                    scoreCorrect.id = "score_correct_" + idx;
                    scoreCorrect.name = "score_correct[" + idx + "]";
                    const lblCorrect = row.querySelector('label[for^="score_correct"]');
                    if (lblCorrect) lblCorrect.setAttribute("for", "score_correct_" + idx);
                }

                const scoreIncorrect = row.querySelector('input[name^="score_incorrect"]');
                if (scoreIncorrect) {
                    scoreIncorrect.id = "score_incorrect_" + idx;
                    scoreIncorrect.name = "score_incorrect[" + idx + "]";
                    const lblIncorrect = row.querySelector('label[for^="score_incorrect"]');
                    if (lblIncorrect) lblIncorrect.setAttribute("for", "score_incorrect_" + idx);
                }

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
                        <span class="badge-correct-pill d-none">Correct</span>
                    </div>
                    <div class="answer-score-stack d-flex flex-column gap-1 flex-shrink-0">
                        <div class="d-flex align-items-center justify-content-end gap-2">
                            <label for="score_correct_${newIndex}" class="text-muted small fw-semibold mb-0 text-nowrap">If correct</label>
                            <input type="text" 
                                   id="score_correct_${newIndex}" 
                                   name="score_correct[${newIndex}]" 
                                   value="1.0" 
                                   class="form-control custom-input-styled text-center answer-score-input" 
                                   placeholder="0.0">
                        </div>
                        <div class="d-flex align-items-center justify-content-end gap-2">
                            <label for="score_incorrect_${newIndex}" class="text-muted small fw-semibold mb-0 text-nowrap">If wrong</label>
                            <div class="d-flex align-items-center gap-1">
                                <span class="text-danger fw-bold fs-6 leading-none">-</span>
                                <input type="text" 
                                       id="score_incorrect_${newIndex}" 
                                       name="score_incorrect[${newIndex}]" 
                                       value="0.0" 
                                       class="form-control custom-input-styled text-center answer-score-input" 
                                       placeholder="0.0">
                            </div>
                        </div>
                    </div>
                    <button type="button" class="btn-delete-answer forma-button__action forma-delete btn-sm" title="Delete answer" aria-label="Delete answer">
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

        // Initial badge update
        updateCorrectBadges();
    }

    // --- Association Pairs Management (Associate questions) ---
    const pairsContainer = document.getElementById("pairs-container");
    const btnAddPair = document.getElementById("btn-add-pair");

    if (pairsContainer) {
        function reindexPairs() {
            const rows = pairsContainer.querySelectorAll(".pair-row");
            rows.forEach((row, idx) => {
                row.setAttribute("data-index", idx);
                const inputA = row.querySelector(".elem-a-input");
                if (inputA) inputA.name = "elem_a[" + idx + "]";
                const inputB = row.querySelector(".elem-b-input");
                if (inputB) inputB.name = "elem_b[" + idx + "]";
                const badge = row.querySelector(".pair-index-badge");
                if (badge) badge.textContent = (idx + 1);
            });
            if (numAnswerField) {
                numAnswerField.value = rows.length;
            }
        }

        if (btnAddPair) {
            btnAddPair.addEventListener("click", function () {
                const rows = pairsContainer.querySelectorAll(".pair-row");
                const newIdx = rows.length;
                const pairDiv = document.createElement("div");
                pairDiv.className = "pair-row d-flex align-items-center gap-3 mb-3";
                pairDiv.setAttribute("data-index", newIdx);
                pairDiv.innerHTML = `
                    <span class="pair-index-badge badge bg-light text-dark border px-2 py-1">${newIdx + 1}</span>
                    <div class="flex-grow-1">
                        <input type="text" name="elem_a[${newIdx}]" class="form-control custom-input-styled elem-a-input" placeholder="Group A item...">
                    </div>
                    <span class="text-muted fw-bold">↔</span>
                    <div class="flex-grow-1">
                        <input type="text" name="elem_b[${newIdx}]" class="form-control custom-input-styled elem-b-input" placeholder="Group B match...">
                    </div>
                    <button type="button" class="btn-delete-pair btn-delete-answer forma-button__action forma-delete btn-sm" title="Delete pair">
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                            <polyline points="3 6 5 6 21 6"/>
                            <path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"/>
                        </svg>
                    </button>
                `;
                pairsContainer.appendChild(pairDiv);
                reindexPairs();
                const firstInput = pairDiv.querySelector(".elem-a-input");
                if (firstInput) firstInput.focus();
            });
        }

        pairsContainer.addEventListener("click", function (e) {
            const deleteBtn = e.target.closest(".btn-delete-pair");
            if (!deleteBtn) return;
            const rows = pairsContainer.querySelectorAll(".pair-row");
            if (rows.length <= 2) {
                alert("An association question must have at least two pairs.");
                return;
            }
            const rowToDelete = deleteBtn.closest(".pair-row");
            if (rowToDelete) {
                rowToDelete.remove();
                reindexPairs();
            }
        });
    }
});

