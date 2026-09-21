/**
 * Test Management JavaScript
 * Handles row selection, bulk delete, question type filtering,
 * real-time search, and modern dropdown menus.
 */

// --- Checkbox Selection & Bulk Delete ---
function checkAll(master) {
    document.querySelectorAll("#test-questions-body .question-row").forEach(row => {
        if (row.style.display !== "none") {
            const cb = row.querySelector(".deleteselected");
            if (cb) cb.checked = master.checked;
        }
    });
    updateButtonVisibility();
}
const checkAllQuestions = checkAll;

function updateSelectAll() {
    const visibleRows = [...document.querySelectorAll("#test-questions-body .question-row")].filter(row => row.style.display !== "none");
    const visibleCb = visibleRows.map(row => row.querySelector(".deleteselected")).filter(Boolean);
    const allChecked = visibleCb.length > 0 && visibleCb.every(cb => cb.checked);
    const masterCb = document.getElementById("deleteselectedall");
    if (masterCb) masterCb.checked = allChecked;
    updateButtonVisibility();
}
const updateSelectAllQuestions = updateSelectAll;

function updateButtonVisibility() {
    const allQuest = document.querySelectorAll(".deleteselected");
    const checkedList = [...allQuest].filter(cb => cb.checked);
    const anyChecked = checkedList.length > 0;
    const countText = anyChecked ? `Delete selected (${checkedList.length})` : "Delete selected";
    
    document.querySelectorAll(".btn-delete-selected").forEach(btn => {
        btn.style.display = anyChecked ? "inline-flex" : "none";
        const label = btn.querySelector(".delete-selected-text") || btn.querySelector("#delete-selected-text");
        if (label) {
            label.textContent = countText;
        }
    });

    const oldDeleteBtn = document.getElementById("delete-selected-quest");
    if (oldDeleteBtn) {
        oldDeleteBtn.style.display = anyChecked ? "inline-block" : "none";
    }
}

function confirmDelete(title, text, onConfirm) {
    if (typeof window.confirmAction === "function") {
        window.confirmAction({
            title: title || "Are you sure?",
            text: text || "",
            isDelete: true,
            onConfirm: onConfirm
        });
    } else if (window.confirm(text ? title + "\n\n" + text : title)) {
        onConfirm();
    }
}

function deleteSubmit() {
    const checkquest = document.querySelectorAll(".deleteselected");
    const checkedQuestValues = [];
    checkquest.forEach(cb => {
        if (cb.checked && cb.value) {
            checkedQuestValues.push(cb.value);
        }
    });

    if (checkedQuestValues.length === 0) return;

    const deleteBtn = document.querySelector(".btn-delete-selected") || document.getElementById("delete-selected-quest");
    if (!deleteBtn) return;

    const idTest = deleteBtn.dataset.idtest;
    const uriBack = deleteBtn.dataset.uriback || "";

    confirmDelete(
        "Are you sure?",
        `Are you sure you want to delete ${checkedQuestValues.length} selected question${checkedQuestValues.length > 1 ? 's' : ''}?`,
        function () {
            window.location = "index.php?modname=test&op=deleteselectedquest&idTest=" + encodeURIComponent(idTest) + uriBack + "&idQuest=" + encodeURIComponent(checkedQuestValues.join(",") + ",");
        }
    );
}

function deleteAllSubmit(btn) {
    const idTest = btn.dataset.idtest;
    const uriBack = btn.dataset.uriback || "";
    if (!idTest) return;

    confirmDelete(
        "Are you sure?",
        "Are you sure you want to delete all questions? This action cannot be undone.",
        function () {
            window.location = "index.php?modname=test&op=clearquest&idTest=" + encodeURIComponent(idTest) + uriBack;
        }
    );
}

// Attach listeners on DOM ready
document.addEventListener("DOMContentLoaded", function () {
    // Delete selected buttons (top & bottom)
    document.querySelectorAll(".btn-delete-selected").forEach(btn => {
        btn.addEventListener("click", deleteSubmit);
    });

    // Delete all buttons (top & bottom)
    document.querySelectorAll(".btn-delete-all").forEach(btn => {
        btn.addEventListener("click", function () {
            deleteAllSubmit(this);
        });
    });

    // Row-level delete question links
    document.querySelectorAll(".test-delquest-btn").forEach(link => {
        link.addEventListener("click", function (e) {
            e.preventDefault();
            const href = this.href;
            confirmDelete(
                "Are you sure?",
                "Are you sure you want to delete this question?",
                function () {
                    window.location.href = href;
                }
            );
        });
    });

    // --- Add Question Dropdown Menu Toggle (Top & Bottom) ---
    document.querySelectorAll(".btn-add-question-trigger").forEach(addBtn => {
        addBtn.addEventListener("click", function (e) {
            e.stopPropagation();
            const wrapper = this.closest(".test-add-question-wrapper");
            const addMenu = wrapper ? wrapper.querySelector(".test-add-dropdown-menu") : null;
            const isOpen = addMenu && addMenu.classList.contains("show");
            closeAllMenus();
            if (addMenu && !isOpen) {
                addMenu.classList.add("show");
                this.classList.add("open");
                this.setAttribute("aria-expanded", "true");
            }
        });
    });

    // --- Export Dropdown Menu Toggle (Top & Bottom) ---
    document.querySelectorAll(".test-export-btn").forEach(exportBtn => {
        exportBtn.addEventListener("click", function (e) {
            e.stopPropagation();
            const wrapper = this.closest(".test-export-wrapper");
            const exportMenu = wrapper ? wrapper.querySelector(".test-action-dropdown-menu") : null;
            const isOpen = exportMenu && exportMenu.classList.contains("show");
            closeAllMenus();
            if (exportMenu && !isOpen) {
                exportMenu.classList.add("show");
                this.classList.add("open");
                this.setAttribute("aria-expanded", "true");
            }
        });
    });

    // --- Filter by Question Type Dropdown ---
    const filterBtn = document.getElementById("test-filter-btn");
    const filterMenu = document.getElementById("test-filter-menu");
    const filterLabel = document.getElementById("test-filter-label");
    let currentFilterType = "all";
    let currentFilterName = "All question types";

    const typeNameFallback = {
        choice: "SC - Single choice",
        choice_multiple: "MC - Multiple choice",
        extended_text: "ET - Extended text",
        text_entry: "TE - Text entry",
        inline_choice: "IC - Inline choice",
        upload: "UP - Upload file",
        associate: "AS - Association",
        title: "TL - Title",
        break_page: "BR - Page break"
    };

    if (filterBtn && filterMenu) {
        filterBtn.addEventListener("click", function (e) {
            e.stopPropagation();
            const isOpen = filterMenu.classList.contains("show");
            closeAllMenus();
            if (!isOpen) {
                filterMenu.classList.add("show");
                filterBtn.classList.add("open");
                filterBtn.setAttribute("aria-expanded", "true");
            }
        });

        const filterItems = filterMenu.querySelectorAll(".filter-menu-item");
        filterItems.forEach(item => {
            item.addEventListener("click", function (e) {
                e.stopPropagation();
                filterItems.forEach(i => i.classList.remove("active"));
                this.classList.add("active");
                currentFilterType = this.getAttribute("data-type") || "all";
                currentFilterName = this.getAttribute("data-name") || this.textContent.trim();
                if (filterLabel) {
                    filterLabel.textContent = this.textContent.trim();
                }
                closeAllMenus();
                applyFilters();
            });
        });
    }

    // --- Real-time Search Input ---
    const searchInput = document.getElementById("test-search-input");
    if (searchInput) {
        searchInput.addEventListener("input", function () {
            applyFilters();
        });
    }

    // Combined filter function
    function applyFilters() {
        const query = searchInput ? searchInput.value.toLowerCase().trim() : "";
        const rows = document.querySelectorAll("#test-questions-body .question-row");

        let visibleCount = 0;
        rows.forEach(row => {
            const rowType = row.getAttribute("data-type") || "";
            const textContent = row.textContent.toLowerCase();

            const matchesQuery = query === "" || textContent.includes(query);
            const matchesType = currentFilterType === "all" || rowType === currentFilterType;

            if (matchesQuery && matchesType) {
                row.style.display = "";
                visibleCount++;
            } else {
                row.style.display = "none";
            }
        });

        // Dynamic empty state for filtered questions
        const filterEmptyRow = document.getElementById("test-filter-empty-row");
        const filterEmptyTitle = document.getElementById("test-filter-empty-title");
        const filterEmptyDesc = document.getElementById("test-filter-empty-desc");

        if (filterEmptyRow) {
            if (visibleCount === 0 && rows.length > 0) {
                filterEmptyRow.style.display = "";

                if (currentFilterType !== "all") {
                    const typeName = currentFilterName && currentFilterName !== "All question types"
                        ? currentFilterName
                        : (typeNameFallback[currentFilterType] || currentFilterType);
                    if (filterEmptyTitle) {
                        filterEmptyTitle.textContent = "No " + typeName + " found";
                    }
                    if (filterEmptyDesc) {
                        if (query !== "") {
                            filterEmptyDesc.textContent = 'No ' + typeName + ' questions match "' + query + '".';
                        } else {
                            filterEmptyDesc.textContent = 'No ' + typeName + ' questions found in this assessment.';
                        }
                    }
                } else if (query !== "") {
                    if (filterEmptyTitle) {
                        filterEmptyTitle.textContent = "No questions found";
                    }
                    if (filterEmptyDesc) {
                        filterEmptyDesc.textContent = 'No questions match "' + query + '".';
                    }
                } else {
                    if (filterEmptyTitle) {
                        filterEmptyTitle.textContent = "No questions found";
                    }
                    if (filterEmptyDesc) {
                        filterEmptyDesc.textContent = "Try changing your filter settings.";
                    }
                }
            } else {
                filterEmptyRow.style.display = "none";
            }
        }

        // If no questions are visible, uncheck select-all master checkbox
        if (visibleCount === 0) {
            const masterCb = document.getElementById("deleteselectedall");
            if (masterCb) masterCb.checked = false;
        }
        updateButtonVisibility();
    }

    // Expose clear function for the "View all questions" button in empty state
    window.clearTestFilters = function() {
        if (searchInput) searchInput.value = "";
        currentFilterType = "all";
        currentFilterName = "All question types";
        if (filterLabel) filterLabel.textContent = "All question types";
        if (filterMenu) {
            const items = filterMenu.querySelectorAll(".filter-menu-item");
            items.forEach(i => {
                if (i.getAttribute("data-type") === "all") i.classList.add("active");
                else i.classList.remove("active");
            });
        }
        applyFilters();
    };

    // Close all menus on outside click or escape
    function closeAllMenus() {
        document.querySelectorAll(".test-add-dropdown-menu.show, .test-action-dropdown-menu.show, .test-filter-menu.show").forEach(m => {
            m.classList.remove("show");
        });
        document.querySelectorAll(".btn-add-question-trigger.open, .test-export-btn.open, .test-filter-trigger.open").forEach(b => {
            b.classList.remove("open");
            b.setAttribute("aria-expanded", "false");
        });
    }

    document.addEventListener("click", function (e) {
        closeAllMenus();
    });

    document.addEventListener("keydown", function (e) {
        if (e.key === "Escape") {
            closeAllMenus();
        }
    });

    // Initialize Lucide icons
    if (window.lucide && window.lucide.createIcons) {
        window.lucide.createIcons();
    }
});