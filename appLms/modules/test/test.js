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
    
    // Support both old and new delete button IDs
    const newDeleteBtn = document.getElementById("btn-delete-selected");
    const oldDeleteBtn = document.getElementById("delete-selected-quest");

    if (newDeleteBtn) {
        newDeleteBtn.style.display = anyChecked ? "inline-flex" : "none";
        const label = document.getElementById("delete-selected-text");
        if (label) {
            label.textContent = anyChecked ? `Delete selected (${checkedList.length})` : "Delete selected";
        }
    }
    if (oldDeleteBtn) {
        oldDeleteBtn.style.display = anyChecked ? "inline-block" : "none";
    }
}

function deleteSubmit() {
    const checkquest = document.querySelectorAll(".deleteselected");
    const deleteBtn = document.getElementById("btn-delete-selected") || document.getElementById("delete-selected-quest");
    if (!deleteBtn) return;

    const idTest = deleteBtn.dataset.idtest;
    const uriBack = deleteBtn.dataset.uriback || "";

    let con = confirm("Are you sure you want to delete all selected questions?");
    if (!con) return;

    let checkedQuestValues = [];
    checkquest.forEach(cb => {
        if (cb.checked && cb.value) {
            checkedQuestValues.push(cb.value);
        }
    });

    if (checkedQuestValues.length === 0) return;

    window.location = "index.php?modname=test&op=deleteselectedquest&idTest=" + encodeURIComponent(idTest) + uriBack + "&idQuest=" + encodeURIComponent(checkedQuestValues.join(",") + ",");
}

// Attach click listener for new delete button
document.addEventListener("DOMContentLoaded", function () {
    const newDeleteBtn = document.getElementById("btn-delete-selected");
    if (newDeleteBtn) {
        newDeleteBtn.addEventListener("click", deleteSubmit);
    }

    // --- Add Question Dropdown Menu Toggle ---
    const addBtn = document.getElementById("btn-add-question-trigger");
    const addMenu = document.getElementById("add-question-menu");

    if (addBtn && addMenu) {
        addBtn.addEventListener("click", function (e) {
            e.stopPropagation();
            const isOpen = addMenu.classList.contains("show");
            closeAllMenus();
            if (!isOpen) {
                addMenu.classList.add("show");
                addBtn.classList.add("open");
                addBtn.setAttribute("aria-expanded", "true");
            }
        });
    }

    // --- Export Dropdown Menu Toggle ---
    const exportBtn = document.getElementById("test-export-btn");
    const exportMenu = document.getElementById("test-export-menu");

    if (exportBtn && exportMenu) {
        exportBtn.addEventListener("click", function (e) {
            e.stopPropagation();
            const isOpen = exportMenu.classList.contains("show");
            closeAllMenus();
            if (!isOpen) {
                exportMenu.classList.add("show");
                exportBtn.classList.add("open");
                exportBtn.setAttribute("aria-expanded", "true");
            }
        });
    }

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
        if (addMenu) addMenu.classList.remove("show");
        if (addBtn) {
            addBtn.classList.remove("open");
            addBtn.setAttribute("aria-expanded", "false");
        }
        if (exportMenu) exportMenu.classList.remove("show");
        if (exportBtn) {
            exportBtn.classList.remove("open");
            exportBtn.setAttribute("aria-expanded", "false");
        }
        if (filterMenu) filterMenu.classList.remove("show");
        if (filterBtn) {
            filterBtn.classList.remove("open");
            filterBtn.setAttribute("aria-expanded", "false");
        }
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