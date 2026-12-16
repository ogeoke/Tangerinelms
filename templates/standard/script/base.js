"use strict";

function showAlertBox(text, parentdiv = "") {
    var alertdiv = document.body;
    if (parentdiv !== "") {
        alertdiv = document.getElementById(parentdiv);
    }

    if (alertdiv) {
        window.scrollTo(0, 0);
        // Create the feedback container
        var feedbackContainer = document.createElement("div");
        feedbackContainer.id = "container-feedback";
        feedbackContainer.className = "container-feedback";
        feedbackContainer.innerHTML =
            '<span class="ico-only fd_info"><i data-lucide="info" aria-hidden="true"></i><span class="ico-label">Details</span></span>' + text;

        // Append the feedback container to the alertdiv
        alertdiv.appendChild(feedbackContainer);

        // Add onclick event to container-feedback after creation
        feedbackContainer.addEventListener("click", function () {
            this.style.transition = "opacity 0.5s";
            this.style.opacity = 0;
            setTimeout(() => {
                this.remove();
            }, 500);
        });
    }
}

function confirmAction(options = {}) {
    var isConfirmation = options.showCancelButton !== undefined ? options.showCancelButton : (typeof options.onConfirm === 'function');

    var isDelete = Boolean(options.isDelete);
    var isUninstall = Boolean(options.isUninstall);
    var isDestructive = isDelete || isUninstall || Boolean(options.isDestructive);

    var defaultTitle = 'Are you sure?';
    var defaultText = '';
    if (isConfirmation) {
        if (isUninstall) {
            defaultTitle = 'Confirm Uninstallation';
            defaultText = 'Are you sure you want to uninstall this? This action cannot be reversed.';
        } else if (isDelete) {
            defaultTitle = 'Confirm Deletion';
            defaultText = 'Are you sure you want to delete this? This action cannot be reversed.';
        } else {
            defaultText = 'This action cannot be reversed.';
        }
    } else {
        var iconType = options.type || options.icon || 'warning';
        if (iconType === 'error') {
            defaultTitle = 'Error';
        } else if (iconType === 'success') {
            defaultTitle = 'Success';
        } else if (iconType === 'info') {
            defaultTitle = 'Information';
        } else {
            defaultTitle = 'Notice';
        }
    }

    var defaultConfirmText = isUninstall ? 'Uninstall' : (isDelete ? 'Delete' : (isConfirmation ? 'Yes, continue' : 'OK'));

    var swalOptions = {
        icon: options.type || options.icon || 'warning',
        title: options.title || defaultTitle,
        text: options.message || options.text || defaultText,
        showCancelButton: isConfirmation,
        confirmButtonText: options.confirmText || options.confirmButtonText || defaultConfirmText,
        cancelButtonText: options.cancelText || options.cancelButtonText || 'Cancel',
        buttonsStyling: false,
        customClass: {
            confirmButton: options.confirmClass || (isDestructive ? 'forma-button__action forma-delete btn-sm me-2' : 'forma-button btn-sm me-2'),
            cancelButton: options.cancelClass || (isDestructive ? 'forma-button forma-button-v1 btn-sm' : 'forma-button forma-button-v1 btn-sm')
        },
        reverseButtons: options.reverseButtons !== undefined ? options.reverseButtons : false
    };

    if (options.swalOverrides) {
        Object.assign(swalOptions, options.swalOverrides);
    }

    if (typeof Swal === 'undefined') {
        var fallbackMsg = (options.title ? options.title + '\n\n' : '') + (options.message || options.text || defaultText);
        if (window.confirm(fallbackMsg)) {
            if (typeof options.onConfirm === 'function') {
                options.onConfirm();
            }
            return Promise.resolve({ isConfirmed: true });
        }
        return Promise.resolve({ isConfirmed: false, isDismissed: true });
    }

    return Swal.fire(swalOptions).then((result) => {
        if (result.isConfirmed && typeof options.onConfirm === 'function') {
            options.onConfirm();
        }
        return result;
    });
}

function confirmUninstall(options = {}) {
    if (typeof options === 'string') {
        options = { message: options };
    }
    return confirmAction(Object.assign({
        isUninstall: true,
        title: options.title || 'Confirm Uninstallation',
        text: options.text || options.message || 'Are you sure you want to uninstall this? This action cannot be reversed.',
        confirmText: options.confirmText || 'Uninstall',
        cancelText: options.cancelText || 'Cancel'
    }, options));
}

function confirmDelete(options = {}) {
    if (typeof options === 'string') {
        options = { message: options };
    }
    return confirmAction(Object.assign({
        isDelete: true,
        title: options.title || 'Confirm Deletion',
        text: options.text || options.message || 'Are you sure you want to delete this? This action cannot be reversed.',
        confirmText: options.confirmText || 'Delete',
        cancelText: options.cancelText || 'Cancel'
    }, options));
}

window.confirmAction = confirmAction;
window.confirmUninstall = confirmUninstall;
window.confirmDelete = confirmDelete;

// Global confirmation interceptor for elements using native confirm() or data-confirm
document.addEventListener('click', function (event) {
    if (event.__confirmActionHandled) return;

    var el = event.target ? event.target.closest('a, button, input[type="submit"], [data-confirm], [onclick*="confirm"]') : null;
    if (!el) return;

    var onclickAttr = el.getAttribute('onclick');
    var dataConfirm = el.getAttribute('data-confirm');
    var confirmMessage = null;

    if (dataConfirm) {
        confirmMessage = dataConfirm;
    } else if (onclickAttr && /\b(?:window\.)?confirm\s*\(/.test(onclickAttr)) {
        var match = onclickAttr.match(/\b(?:window\.)?confirm\s*\(\s*\\?(['"])([\s\S]*?)\\?\1\s*\)/);
        if (match) {
            confirmMessage = match[2].replace(/^['"\\]+|['"\\]+$/g, '');
        } else {
            confirmMessage = 'Are you sure you want to proceed?';
        }
    }

    if (confirmMessage !== null) {
        event.preventDefault();
        event.stopImmediatePropagation();

        var lowerMsg = (confirmMessage + ' ' + (el.textContent || '') + ' ' + (el.href || '') + ' ' + (el.title || '')).toLowerCase();
        var isUninstall = /uninstall/.test(lowerMsg);
        var isDelete = !isUninstall && (/delete|remove|purge|trash|del/.test(lowerMsg) || el.classList.contains('forma-delete') || el.classList.contains('btn-delete-confirm') || el.classList.contains('btn-danger'));

        var confirmTitle = isUninstall ? 'Confirm Uninstallation' : (isDelete ? 'Confirm Deletion' : 'Are you sure?');
        var confirmButtonText = isUninstall ? 'Uninstall' : (isDelete ? 'Delete' : 'Yes, continue');

        confirmAction({
            title: confirmTitle,
            message: confirmMessage,
            isUninstall: isUninstall,
            isDelete: isDelete,
            confirmText: confirmButtonText,
            onConfirm: function () {
                if (el.tagName.toLowerCase() === 'a' && el.href && !el.href.startsWith('javascript:') && el.getAttribute('href') !== '#' && !el.href.endsWith('#')) {
                    window.location.href = el.href;
                } else if ((el.tagName.toLowerCase() === 'button' || el.tagName.toLowerCase() === 'input') && el.type === 'submit' && el.form) {
                    if (typeof el.form.requestSubmit === 'function') {
                        el.form.requestSubmit(el);
                    } else {
                        el.form.submit();
                    }
                } else {
                    var oldOnclick = el.getAttribute('onclick');
                    el.removeAttribute('onclick');
                    var oldOnclickFn = el.onclick;
                    el.onclick = null;

                    var clickEvt = new MouseEvent('click', {
                        bubbles: true,
                        cancelable: true,
                        view: window
                    });
                    clickEvt.__confirmActionHandled = true;
                    el.dispatchEvent(clickEvt);

                    if (oldOnclick) el.setAttribute('onclick', oldOnclick);
                    if (oldOnclickFn) el.onclick = oldOnclickFn;
                }
            }
        });
    }
}, true);

function showUserPanelCareerStats() {
    const userPanelCareerStats = document.getElementById(
        "user-panel__career-statlist"
    );
    const caretIcon = document.getElementById("caret-icon");

    if (userPanelCareerStats.hasAttribute("hidden")) {
        userPanelCareerStats.removeAttribute("hidden");
        caretIcon.setAttribute("data-lucide", "chevron-down");
    } else {
        userPanelCareerStats.setAttribute("hidden", true);
        caretIcon.setAttribute("data-lucide", "chevron-right");
    }

    if (window.lucide) window.lucide.createIcons({root: caretIcon.parentElement || caretIcon});
}

window.renderLucideIcons = function (root) {
    if (window.lucide && window.lucide.createIcons) {
        window.lucide.createIcons({root: root || document});
    }
};

// Content that is put into the page after it was loaded (the dialogs of the dashboard, tabs, ajax lists) carries <i data-lucide="..."> placeholders that nobody
// draws: they stayed empty boxes. Every time such a placeholder is added, its icon is drawn.
(function () {
    if (!window.MutationObserver) return;
    var timer = null;
    var pending = [];
    // YUI calendars draw their month arrows as empty links, and data tables mark their editable cells. The Lucide
    // icons for both are put into the markup here, as they used to be CSS backgrounds.
    var addCalendarArrowIcons = function (root) {
        var arrows = root.querySelectorAll ? Array.prototype.slice.call(root.querySelectorAll('.calnavleft, .calnavright')) : [];
        if (root.matches && root.matches('.calnavleft, .calnavright')) arrows.push(root);
        arrows.forEach(function (a) {
            if (a.querySelector('i[data-lucide], svg')) return;
            a.insertAdjacentHTML('afterbegin', '<i data-lucide="' + (a.classList.contains('calnavleft') ? 'chevron-left' : 'chevron-right') + '" aria-hidden="true"></i>');
        });
    };
    var addEditableCellIcons = function (root) {
        var cells = root.querySelectorAll ? Array.prototype.slice.call(root.querySelectorAll('td.yui-dt-editable')) : [];
        if (root.matches && root.matches('td.yui-dt-editable')) cells.push(root);
        cells.forEach(function (td) {
            var liner = td.firstElementChild;
            if (!liner || liner.querySelector('.yui-dt-edit-icon')) return;
            liner.insertAdjacentHTML('beforeend', '<i class="yui-dt-edit-icon" data-lucide="pencil" aria-hidden="true"></i>');
        });
    };
    // YUI sortable headers drew their sort arrow as a CSS background: the two arrows are put into the markup here.
    var addSortArrowIcons = function (root) {
        var liners = root.querySelectorAll ? Array.prototype.slice.call(root.querySelectorAll('th.yui-dt-sortable .yui-dt-liner')) : [];
        if (root.matches && root.matches('th.yui-dt-sortable .yui-dt-liner')) liners.push(root);
        liners.forEach(function (liner) {
            if (liner.querySelector('.yui-sort-up')) return;
            liner.insertAdjacentHTML('beforeend', '<i class="yui-sort-up" data-lucide="arrow-up" aria-hidden="true"></i><i class="yui-sort-down" data-lucide="arrow-down" aria-hidden="true"></i>');
        });
    };
    // A table cell is one of three kinds: text (left aligned), icons only (centred), or a cell with form controls (keeps its own
    // alignment). The class says which, and style_override.css centres or aligns the cell by it. Visually hidden text does not count.
    var hasVisibleText = function (td) {
        var walker = document.createTreeWalker(td, NodeFilter.SHOW_TEXT);
        var node;
        while ((node = walker.nextNode())) {
            if (!node.nodeValue.trim()) continue;
            var parent = node.parentElement;
            if (parent && parent.closest('svg, script, style, .screenreader, .sr-only, .visually-hidden')) continue;
            return true;
        }
        return false;
    };
    var markCellContent = function (root) {
        var cells = [];
        var own = root.closest ? root.closest('td') : null;
        if (own) cells.push(own);
        if (root.querySelectorAll) cells = cells.concat(Array.prototype.slice.call(root.querySelectorAll('td')));
        cells.forEach(function (td) { td.classList.remove('cell-text', 'cell-icon-only', 'cell-control', 'cell-keep'); });
        // read everything first, then write: the alignment must be read without the classes above applied
        var kinds = cells.map(function (td) {
            if (td.closest('.yui-calendar, .fc, #calendar, #classroom_calendar, .course-calendar')) return null;
            if (td.querySelector('button, input, select, textarea, label')) return 'cell-control';
            // a cell aligned right on purpose (amounts, counts) keeps that alignment. Icon-only action cells are centred even when
            // the table aligns them right; TreeView action cells keep the alignment the tree gives them.
            var align = window.getComputedStyle(td).textAlign;
            var visible = hasVisibleText(td);
            var treeCell = !!td.closest('[class*="ygtv"]');
            if ((align === 'right' || align === 'end') && (visible || treeCell)) return 'cell-keep';
            // an editable cell holds a value, even when it is empty: its pencil sits after the text, as in every text cell
            return td.classList.contains('yui-dt-editable') || visible ? 'cell-text' : 'cell-icon-only';
        });
        cells.forEach(function (td, i) { if (kinds[i]) td.classList.add(kinds[i]); });
    };
    var draw = function () {
        timer = null;
        var roots = pending;
        pending = [];
        roots.forEach(function (root) { if (root.isConnected) { addCalendarArrowIcons(root); addEditableCellIcons(root); addSortArrowIcons(root); markCellContent(root); } });
        if (!window.lucide || !window.lucide.createIcons) return;
        roots.forEach(function (root) {
            if (root.isConnected) window.lucide.createIcons({root: root});
        });
    };
    var watch = function () {
        new MutationObserver(function (mutations) {
            mutations.forEach(function (mutation) {
                Array.prototype.forEach.call(mutation.addedNodes, function (node) {
                    if (node.nodeType !== 1) return;
                    if ((node.matches && node.matches('i[data-lucide], .calnavleft, .calnavright, td, td.yui-dt-editable, th.yui-dt-sortable .yui-dt-liner')) || (node.querySelector && node.querySelector('i[data-lucide], .calnavleft, .calnavright, td, th.yui-dt-sortable .yui-dt-liner'))) {
                        pending.push(node);
                    }
                });
            });
            if (pending.length && !timer) timer = window.setTimeout(draw, 30);
        }).observe(document.body, {childList: true, subtree: true});
    };
    if (document.body) watch(); else document.addEventListener('DOMContentLoaded', watch);
    // the tables that were in the page before the observer started
    var markAll = function () { if (document.body) markCellContent(document.body); };
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', markAll); else markAll();
})();

window.replaceLegacySliderIcons = function () {
    document.querySelectorAll('.slider-menu__arrow .glyphicon-menu-left, .slider-menu__arrow .glyphicon-menu-right').forEach(function (legacyIcon) {
        var icon = document.createElement('i');
        icon.setAttribute('data-lucide', legacyIcon.classList.contains('glyphicon-menu-left') ? 'chevron-left' : 'chevron-right');
        legacyIcon.parentNode.replaceChild(icon, legacyIcon);
    });
    window.renderLucideIcons();
};

if (window.jQuery) {
    window.jQuery(function () {
        window.setTimeout(window.replaceLegacySliderIcons, 0);
    });
}

// Bootstrap-treeview renders icon placeholders itself. Convert only the
// explicitly Lucide-prefixed placeholders; database-provided legacy icons are
// intentionally left untouched.
window.enableLucideTreeview = function (treeElement) {
    var root = treeElement && treeElement.jquery ? treeElement[0] : treeElement;
    if (!root) return;

    var renderIcons = function () {
        var placeholders = root.querySelectorAll('span.icon');
        placeholders.forEach(function (placeholder) {
            var classes = (placeholder.className || '').split(/\s+/);
            var lucideClass = classes.find(function (className) {
                return className.indexOf('lucide-') === 0;
            });
            if (!lucideClass) return;

            var icon = document.createElement('i');
            Array.prototype.forEach.call(placeholder.attributes, function (attribute) {
                icon.setAttribute(attribute.name, attribute.value);
            });
            icon.setAttribute('data-lucide', lucideClass.substring(7));
            placeholder.parentNode.replaceChild(icon, placeholder);
        });

        if (window.lucide && window.lucide.createIcons) {
            window.lucide.createIcons({root: root});
        }
    };

    var tree = window.jQuery ? window.jQuery(root).data('treeview') : null;
    if (tree && !tree.__lucideRenderPatched) {
        var originalRender = tree.render;
        tree.render = function () {
            originalRender.apply(this, arguments);
            renderIcons();
        };
        tree.__lucideRenderPatched = true;
    }

    renderIcons();
};

function setDialogLoadingMsg(dlg) {
    var i,
        el = document.createElement("DIV"),
        butts = dlg.getButtons();
    el.innerHTML =
        '<div id="dialog_loading_msg_' +
        dlg.id +
        '" class="dialog_loading_msg">' +
        "<span>Loading...</span></div>";
    dlg.footer.appendChild(el);
    for (i = 0; i < butts.length; i++) butts[i].set("disabled", true);
}

function unsetDialogLoadingMsg(dlg) {
    var i,
        el = YAHOO.util.Dom.get("dialog_loading_msg_" + dlg.id),
        butts = dlg.getButtons();
    if (el) el.parentNode.removeChild(el);
    if (butts) for (i = 0; i < butts.length; i++) butts[i].set("disabled", false);
}

//  Footer News animation
document.addEventListener("DOMContentLoaded", () => {
    const loginFooter = document.getElementById("login_footer");
    if (loginFooter) {
        const externalPages = loginFooter.dataset.externalPages ?? null;
        if (externalPages) {
            try {
                const newsFeed = JSON.parse(externalPages);
                const newsDom = document.getElementById("login_news-item");
                let currentNewsIndex = 0;
                let iteration = 0;

                const showNextNews = async () => {
                    return new Promise((resolve) => {
                        newsDom.setAttribute("class", "flip-in");
                        newsDom.innerHTML = `
                ${newsFeed[currentNewsIndex].title}...<a style="color: var(--color-primary)" href="${newsFeed[currentNewsIndex].link}">Read more</a>
              `;

                        let timeoutms = 7000;
                        setTimeout(() => {
                            newsDom.setAttribute("class", "flip-out");
                            resolve();
                        }, timeoutms);
                    });
                };

                const runNewsLoop = async () => {
                    while (true) {
                        if (currentNewsIndex === newsFeed.length) currentNewsIndex = 0;

                        await showNextNews();
                        await new Promise((resolve) => setTimeout(resolve, 2000));

                        currentNewsIndex++;
                        iteration++;
                    }
                };

                runNewsLoop();
            } catch (error) {
                //console.error("Error parsing JSON:", error);
            }
        }
    }

    const inputs = document.querySelectorAll('.otp-input');
    const totalInputs = inputs.length;
    if (inputs.length > 0) {
        inputs.forEach((input, idx) => {
            // Allow only digits
            input.addEventListener('input', () => {
                input.value = input.value.replace(/\D/g, '');
                if (input.value.length === 1 && idx < totalInputs - 1) {
                    inputs[idx + 1].focus();
                }
            });

            // Backspace navigation
            input.addEventListener('keydown', (e) => {
                if (e.key === "Backspace" && !input.value && idx > 0) {
                    inputs[idx - 1].focus();
                }

                // Submit on Enter at last input
                if (e.key === "Enter" && idx === totalInputs - 1) {
                    e.preventDefault();
                    document.querySelector('form').submit();
                }
            });

            // Manual paste handling
            input.addEventListener('paste', (e) => {
                e.preventDefault();
                let pasted = e.clipboardData.getData('text').replace(/\D/g, '');
                for (let i = 0; i < totalInputs; i++) {
                    inputs[i].value = pasted[i] || '';
                }
                const nextEmpty = [...inputs].find(input => input.value === '');
                (nextEmpty || inputs[totalInputs - 1]).focus();
            });
        });

        // Autofill/extension fix: Detect multi-digit value in first input
        window.addEventListener('DOMContentLoaded', () => {
            inputs[0].focus();

            const observer = new MutationObserver(() => {
                const value = inputs[0].value;
                if (value.length > 1) {
                    const digits = value.replace(/\D/g, '');
                    for (let i = 0; i < totalInputs; i++) {
                        inputs[i].value = digits[i] || '';
                    }
                    const nextEmpty = [...inputs].find(input => input.value === '');
                    (nextEmpty || inputs[totalInputs - 1]).focus();
                }
            });

            observer.observe(inputs[0], {attributes: true, childList: true, subtree: true});

            // Also check value changes via polling as fallback
            let lastVal = '';
            setInterval(() => {
                const val = inputs[0].value;
                if (val !== lastVal && val.length > 1) {
                    const digits = val.replace(/\D/g, '');
                    for (let i = 0; i < totalInputs; i++) {
                        inputs[i].value = digits[i] || '';
                    }
                    const nextEmpty = [...inputs].find(input => input.value === '');
                    (nextEmpty || inputs[totalInputs - 1]).focus();
                }
                lastVal = val;
            }, 200); // poll every 200ms
        });
    }

    const otpValidationFrm = document.getElementById('otp_validation');
    const otpValidationBtn = document.getElementById('validateotp');
    if (otpValidationFrm && otpValidationBtn) {
        otpValidationFrm.addEventListener("submit", function (event) {
            otpValidationBtn.value = "Verifying...";
            otpValidationBtn.disabled = true;
        });
    }
});

// scroll to id on auth page
function scrollToId(id) {
    document.getElementById(id).scrollIntoView({
        behavior: "smooth",
    });
}

window.loadingOverlay = window.loadingOverlay || null;

function showLoadingModal(message = "Please wait...") {
    message = message.trim() !== "" ? message : "Please wait...";

    if (!window.loadingOverlay) {
        const overlay = document.createElement("div");
        overlay.id = "loadingOverlay";
        overlay.innerHTML = `
            <div class="loading-box">
                <div class="lds-spinner">
                    ${"<div></div>".repeat(12)}
                </div>
                <p id="loadingmsg"></p>
            </div>
        `;
        overlay.querySelector("#loadingmsg").textContent = message;

        document.body.appendChild(overlay);
        window.loadingOverlay = overlay;
    } else {
        window.loadingOverlay.querySelector("#loadingmsg").textContent = message;
    }

    document.body.classList.add("loading-active");
}

function hideLoadingModal() {
    if (!window.loadingOverlay) return;

    window.loadingOverlay.remove();
    window.loadingOverlay = null;
    document.body.classList.remove("loading-active");
}

// Calls back once the page has loaded, the loading overlay has stayed away for a short quiet period, and no other
// tour is running. A tour therefore never opens behind a spinner or over another tour; waiting tours run in turn.
window.whenPageReady = function (callback) {
    const quietMs = 1200;
    const giveUpAt = Date.now() + 30000;
    let quietSince = null;

    const check = function () {
        // The overlay wait gives up after 30 seconds so a stuck spinner cannot block a tour forever
        const overlayBusy = document.body.classList.contains("loading-active") && Date.now() < giveUpAt;
        const tourBusy = document.body.classList.contains("driver-active") || !!document.querySelector(".enjoyhint");
        if (overlayBusy || tourBusy) {
            quietSince = null;
            setTimeout(check, 200);
            return;
        }
        if (quietSince === null) quietSince = Date.now();
        if (Date.now() - quietSince < quietMs) {
            setTimeout(check, 200);
            return;
        }
        callback();
    };

    if (document.readyState === "complete") check();
    else window.addEventListener("load", check, { once: true });
};

// Skeleton loading functions
// function showSkeleton(elementId, skeletonType = 'default') {
//   const container = document.getElementById(elementId);
//   if (!container) return;

//   // Check if skeleton already exists
//   if (container.querySelector('.skeleton-wrap')) return;

//   const skeletonHtml = generateSkeletonHTML(skeletonType);
//   const skeletonElement = document.createElement('div');
//   skeletonElement.className = 'skeleton-wrap';
//   skeletonElement.innerHTML = skeletonHtml;

//   container.appendChild(skeletonElement);
// }

// function hideSkeleton(elementId) {
//   const container = document.getElementById(elementId);
//   if (!container) return;

//   const skeletonWrap = container.querySelector('.skeleton-wrap');
//   if (skeletonWrap) {
//     skeletonWrap.remove();
//   }
// }

// function generateSkeletonHTML(skeletonType = 'default') {
//   const skeletonTemplates = {
//     'default': `
//       <div class="skeleton skeleton-title"></div>
//       <div class="skeleton skeleton-text"></div>
//       <div class="skeleton skeleton-text"></div>
//     `,
//     'tree': `
//       <div class="skeleton skeleton-title"></div>
//       <div class="skeleton skeleton-text"></div>
//       <div class="skeleton skeleton-text"></div>
//       <div class="skeleton skeleton-text"></div>
//     `,
//     'table': `
//       <div class="skeleton skeleton-title"></div>
//       <div class="skeleton skeleton-card"></div>
//     `,
//     'card': `
//       <div class="skeleton skeleton-card"></div>
//     `,
//     'text': `
//       <div class="skeleton skeleton-text"></div>
//       <div class="skeleton skeleton-text"></div>
//       <div class="skeleton skeleton-text"></div>
//     `
//   };

//   return skeletonTemplates[skeletonType] || skeletonTemplates['default'];
// }

// ===== Skeleton loading =====
(function (window) {

  function showSkeleton(elementId, skeletonType = 'default') {
    const container = document.getElementById(elementId);
    if (!container) return;

    if (container.querySelector('.skeleton-wrap')) return;

    const skeletonWrap = document.createElement('div');
    skeletonWrap.className = 'skeleton-wrap';
    skeletonWrap.innerHTML = generateSkeletonHTML(skeletonType);

    container.appendChild(skeletonWrap);
  }

  function hideSkeleton(elementId) {
    const container = document.getElementById(elementId);
    if (!container) return;

    container.remove();
  }

  function generateSkeletonHTML(type) {
    const templates = {
      default: `
        <div class="skeleton skeleton-title"></div>
        <div class="skeleton skeleton-text"></div>
        <div class="skeleton skeleton-text"></div>
      `,
      tree: `
        <div class="skeleton skeleton-title"></div>
        <div class="skeleton skeleton-text"></div>
        <div class="skeleton skeleton-text"></div>
        <div class="skeleton skeleton-text"></div>
      `,
      table: `
        <div class="skeleton skeleton-title"></div>
        <div class="skeleton skeleton-card"></div>
      `,
      card: `
        <div class="skeleton skeleton-card"></div>
      `,
      text: `
        <div class="skeleton skeleton-text"></div>
        <div class="skeleton skeleton-text"></div>
        <div class="skeleton skeleton-text"></div>
      `
    };

    return templates[type] || templates.default;
  }

  // Expose globally
  window.showSkeleton = showSkeleton;
  window.hideSkeleton = hideSkeleton;

})(window);


$(document).ready(function () {
    // Function to allow only integers (whole numbers)
    $(".number").on("keypress paste", function (event) {
        var text =
            event.type === "keypress"
                ? String.fromCharCode(event.which)
                : event.originalEvent.clipboardData.getData("Text");
        if (!/^\d*$/.test(text)) {
            event.preventDefault();
        }
    });

    $(".score-input").on("keypress paste input", function (event) {
        let el = $(this);
        let text;
        let min = el.attr("data-min") ? parseInt(el.attr("data-min"), 10) : 0;
        let max = el.attr("data-max") ? parseInt(el.attr("data-max"), 10) : 100;

        if (event.type === "keypress") {
            text = String.fromCharCode(event.which);
            if (!/^\d$/.test(text)) {
                event.preventDefault();
                return;
            }
        }

        if (event.type === "paste") {
            event.preventDefault();
            text = (event.originalEvent.clipboardData || window.clipboardData).getData("text");
            text = text.replace(/\D/g, "");
            el.val(text);
        }

        // clamp between 0 and 100
        let value = el.val().replace(/\D/g, "");

        if (value === "") {
            el.val("");
            return;
        }

        let num = parseInt(value, 10);

        if (num < min) num = min;
        if (num > max) num = max;

        el.val(num);
    });


    //handle message rceived from tinymce dialogs
    window.addEventListener("message", (event) => {
        if (event.origin !== window.location.origin) {
            return;
        }
        const {data} = event;
        if (!data || !data.mceAction) return;
        switch (data.mceAction) {
            case "hideLoadingModal":
                hideLoadingModal();
                break;
            case "showLoadingModal":
                showLoadingModal(data.content);
                break;
            default:
                break;
        }
    });


    const certPreviewBtn = document.getElementById("previewcert");
    if (certPreviewBtn) {
        certPreviewBtn.addEventListener("click", async function () {
            const editor = tinymce.get("structure");
            if (!editor) return;

            const templateContent = editor.getContent({format: "html"});
            const orientation = document.querySelector(
                'input[name="orientation"]:checked'
            ).value;
            const modalBody = $("#cert_preview_modal .modal-body");
            const certId = document.getElementById("id_certificate").value;
            const bgImageInput = document.getElementById("bgimage");
            const oldBgImageInput = document.getElementById("old_bgimage");

            if (
                templateContent.trim() === "" ||
                !(
                    (bgImageInput && bgImageInput.files.length > 0) ||
                    (oldBgImageInput && oldBgImageInput.value.trim() !== "")
                )
            ) {
                hideLoadingModal();
                window.scrollTo(0, 0);
                showAlertBox(
                    "Please enter the certificate content and select the background image."
                );
                return;
            }

            const formData = new FormData();
            formData.append("certId", certId);
            formData.append("templateContent", templateContent);
            formData.append("orientation", orientation);

            if (bgImageInput && bgImageInput.files.length > 0) {
                const bgImageFile = bgImageInput.files[0];
                const validFileTypes = ["image/jpeg", "image/jpg", "image/png"];

                if (!validFileTypes.includes(bgImageFile.type)) {
                    showAlertBox(
                        "Invalid file type. Please select a .jpeg, .jpg, or .png file."
                    );
                    return;
                }

                formData.append("newBgImage", true);
                formData.append("bgImageFile", bgImageFile);
            } else if (oldBgImageInput.value.trim() !== "") {
                formData.append("newBgImage", false);
                formData.append("oldBgImage", oldBgImageInput.value.trim());
            }

            showLoadingModal();
            $.ajax({
                type: "POST",
                url: "ajax.adm_server.php?mn=certificate&op=previewcert&plf=lms",
                data: formData,
                processData: false,
                contentType: false,
                success: function (response) {
                    const jsonResponse = JSON.parse(response);
                    if (jsonResponse.success) {
                        const pdfData = atob(jsonResponse.pdf);
                        const byteArray = new Uint8Array(pdfData.length);
                        for (let i = 0; i < pdfData.length; i++) {
                            byteArray[i] = pdfData.charCodeAt(i);
                        }
                        const blob = new Blob([byteArray], {type: "application/pdf"});
                        const url = window.URL.createObjectURL(blob);
                        const iframe = `<iframe src="${url}" width="100%" height="500px"></iframe>`;
                        modalBody.html(iframe);
                        hideLoadingModal();
                        $("#cert_preview_modal").modal("show");
                    } else {
                        hideLoadingModal();
                        showAlertBox(
                            jsonResponse.message || "Failed to generate certificate preview."
                        );
                    }
                },
                error: function (e) {
                    hideLoadingModal();
                    showAlertBox(
                        "An error occurred while generating the certificate preview."
                    );
                },
            });
        });
    }

    const targetDiv = document.querySelector('.folderView');
    let showModalTimeout;
    const toggleModal = () => {
        if (!targetDiv) return;

        const loNotFound = targetDiv.querySelector('#lo-not-found') !== null;
        const liCount = targetDiv.querySelectorAll('li').length;
        const divCount = targetDiv.querySelectorAll('div').length;

        if (loNotFound) {
            clearTimeout(showModalTimeout);
            hideLoadingModal();
        } else if (liCount === 0 || divCount === 0) {
            showModalTimeout = setTimeout(() => {
                showLoadingModal('Processing please wait...');
            }, 1000);
        } else {
            clearTimeout(showModalTimeout);
            hideLoadingModal();
        }
    };

    // 1Gov shows the wait inside the list panel instead (OneGovTheme.listLoading in custom/1gov/js/1gov-theme.js)
    const panelLoading = document.body.classList.contains('og-ui') && targetDiv
        && targetDiv.closest('.fv-is-teacher-area, .fv-is-student-area');
    if (targetDiv && !panelLoading) {
        new MutationObserver(toggleModal).observe(targetDiv, {childList: true, subtree: true});
        toggleModal();
    }

    $(document).on("click", ".folderView__action.fv-is-play", function (event) {
        const urlParams = new URLSearchParams(window.location.search);
        const route = urlParams.get('r');
        if (route == 'lms/lomanager/show') {
        } else {
            event.preventDefault();
        }
        const li = this.closest("li");
        if (li) {
            li.click();
        }
    });

    // Toggle folder view actions menu open/close on click of the toggle buttons
    document.addEventListener("click", function (event) {
        var target = event.target;
        var openBtn = target.closest(".js-fv-open-actions");
        var closeBtn = target.closest(".js-fv-close-actions");

        if (openBtn || closeBtn) {
            var li = target.closest(".folderView__li");
            if (li) {
                event.stopPropagation();
                event.preventDefault();

                if (li.classList.contains("fv-is-selected")) {
                    li.classList.remove("fv-is-selected");
                } else {
                    var container = li.closest(".folderView__ul") || li.closest(".folderView");
                    if (container) {
                        container.querySelectorAll(".fv-is-selected").forEach(function (el) {
                            el.classList.remove("fv-is-selected");
                        });
                    }
                    li.classList.add("fv-is-selected");
                }
            }
        }
    }, true);

    $(document).on('click', '.pcontainer-feedback', function (event) {
        event.preventDefault();
        $(this).fadeOut(500);
    });

});

function isScriptLoaded(fileName) {
    var scripts = document.getElementsByTagName("script");
    for (var i = 0; i < scripts.length; i++) {
        // Extract the base part of the URL before any query parameters
        var scriptSrc = scripts[i].src.split("?")[0];
        if (scriptSrc.endsWith(fileName)) {
            return true;
        }
    }
    return false;
}

function isStylesheetLoaded(fileName) {
    var links = document.getElementsByTagName("link");
    for (var i = 0; i < links.length; i++) {
        // Extract the base part of the URL before any query parameters
        var linkHref = links[i].href.split("?")[0];
        if (linkHref.endsWith(fileName) && links[i].rel === "stylesheet") {
            return true;
        }
    }
    return false;
}

function fetchNewsById(newsId) {
    const modalEl = document.getElementById("newsModal");
    if (!modalEl) {
        console.warn("newsModal not found in DOM");
        return;
    }

    const modal = new bootstrap.Modal(modalEl);

    showLoadingModal();

    $.ajax({
        url: "index.php?r=adm/homepage/getnewsitem",
        type: "GET",
        data: {id: newsId},
        success: function (data) {
            try {
                const resp = JSON.parse(data);

                if (resp.error) {
                    alert(resp.error);
                    hideLoadingModal();
                    return;
                }

                modalEl.querySelector(".modal-title").textContent = resp.title;
                modalEl.querySelector("#newsModalBody").innerHTML = resp.content;

                const footer = modalEl.querySelector(".modal-footer");
                footer.innerHTML = "";

                const wrapper = document.createElement("div");
                wrapper.className = "d-flex w-100 gap-3 justify-content-between";

                const prevWrap = document.createElement("div");
                prevWrap.className = "news-nav-box w-50 text-start";

                if (resp.prev) {
                    prevWrap.innerHTML = `
            <a class="text-decoration-none" href="#">
              <div class="fw-bold small text-muted mb-1">Previous Post</div>
              <div class="d-flex align-items-center justify-content-start w-100 text-start text-truncate-2 primary-color">
                <i data-lucide="chevron-left" class="me-2"></i>
                ${resp.prev.title}
              </div>
            </a>
          `;
                    prevWrap.querySelector("a").onclick = (e) => {
                        e.preventDefault();
                        fetchNewsById(resp.prev.idPages);
                    };
                } else {
                    prevWrap.innerHTML = `&nbsp;`; // keep spacing without content
                }

                const nextWrap = document.createElement("div");
                nextWrap.className = "news-nav-box w-50 text-end";

                if (resp.next) {
                    nextWrap.innerHTML = `
            <a class="text-decoration-none" href="#">
              <div class="fw-bold small text-muted mb-1">Next Post</div>
              <div class="d-flex align-items-center justify-content-end w-100 text-end text-truncate-2 primary-color">
                ${resp.next.title}
                <i data-lucide="chevron-right" class="ms-2"></i>
              </div>
            </a>
          `;
                    nextWrap.querySelector("a").onclick = (e) => {
                        e.preventDefault();
                        fetchNewsById(resp.next.idPages);
                    };
                } else {
                    nextWrap.innerHTML = `&nbsp;`;
                }

                wrapper.appendChild(prevWrap);
                wrapper.appendChild(nextWrap);
                footer.appendChild(wrapper);

                if (window.lucide) {
                    window.lucide.createIcons({root: wrapper});
                }

                hideLoadingModal();
                modal.show();
            } catch (err) {
                console.error("Parse error:", err);
                hideLoadingModal();
                alert("Failed to load news content.");
            }
        },
        error: function () {
            hideLoadingModal();
            alert("Failed to fetch news.");
        },
    });
}

(function () {
    if (window.__inactivityHeartbeatStarted) return;
    window.__inactivityHeartbeatStarted = true;

    const HEARTBEAT_INTERVAL = 30000;
    let heartbeatTimer = null;
    let logoutTriggered = false;
    let warningTimer = null;
    let remainingSeconds = 0;
    let warningVisible = false;

    function forceLogout() {
        if (logoutTriggered) return;
        logoutTriggered = true;

        stopHeartbeat();
        clearWarning();

        Swal.fire({
            title: 'Session Expired',
            text: 'Your session has expired due to inactivity. You will be logged out.',
            icon: 'warning',
            allowOutsideClick: false,
            allowEscapeKey: false,
            confirmButtonText: 'OK',
            customClass: {
                confirmButton: 'forma-button'
            },
            buttonsStyling: false,
            showCancelButton: false
        }).finally(() => {
            window.location.href = '/index.php?r=adm/homepage/logout';
        });
    }

    function clearWarning() {
        if (warningTimer) {
            clearInterval(warningTimer);
            warningTimer = null;
        }
        warningVisible = false;
        Swal.close();
    }

    function showInactivityWarning(seconds) {
        if (warningVisible || logoutTriggered) return;

        stopHeartbeat();
        warningVisible = true;
        remainingSeconds = seconds;

        Swal.fire({
            title: 'You are about to be logged out',
            html: `<p>You will be logged out in <b id="countdown">${remainingSeconds}</b> seconds.</p>`,
            icon: 'warning',
            allowOutsideClick: false,
            allowEscapeKey: false,
            confirmButtonText: 'Stay Logged In',
            cancelButtonText: 'Log out',
            showCancelButton: true,
            customClass: {confirmButton: 'forma-button'},
            buttonsStyling: false,
            didOpen: () => {
                const el = document.getElementById('countdown');
                warningTimer = setInterval(() => {
                    remainingSeconds--;
                    if (el) el.textContent = remainingSeconds;
                    if (remainingSeconds <= 0) {
                        clearWarning();
                        forceLogout();
                    }
                }, 1000);
            }
        }).then(result => {
            clearWarning();

            if (result.isConfirmed && !logoutTriggered) {
                fetch('index.php?r=adm/homepage/keep_alive', {
                    method: 'POST',
                    credentials: 'same-origin',
                    cache: 'no-store'
                }).finally(() => {
                    startHeartbeat();
                });
            } else {
                forceLogout();
            }
        });
    }

    function checkSession() {
        fetch('index.php?r=adm/homepage/check_inactivity', {
            method: 'GET',
            credentials: 'same-origin',
            cache: 'no-store'
        })
            .then(res => res.json())
            .then(data => {
                if (data.status === 'expired') {
                    forceLogout();
                    return;
                }

                if (data.status === 'warning') {
                    showInactivityWarning(data.remaining);
                    return;
                }

                if (data.status === 'guest' || data.status === 'disabled') {
                    stopHeartbeat();
                    clearWarning();
                    return;
                }

                // active session → ensure warning is cleared
                clearWarning();
            })
            .catch(() => {
                // silent fail by design
            });
    }

    function startHeartbeat() {
        if (heartbeatTimer || logoutTriggered) return;
        checkSession();
        heartbeatTimer = setInterval(checkSession, HEARTBEAT_INTERVAL);
    }

    function stopHeartbeat() {
        if (!heartbeatTimer) return;
        clearInterval(heartbeatTimer);
        heartbeatTimer = null;
    }

    window.addEventListener('load', startHeartbeat);

    document.addEventListener('visibilitychange', () => {
        if (document.hidden) {
            stopHeartbeat();
        } else {
            startHeartbeat();
        }
    });
})();

// Resolve conflicts with legacy helpdesk addon by unbinding its event listeners
window.unbindLegacyHelpdesk = function () {
    if ($('#modal_helpdesk').length) {
        $('#modal_helpdesk').off('hide.bs.modal');
        $('#disclaimer').off('change');
        $('#send_request').off('click');
        $('#contact').off('submit');
    }
};

$(document).on('show.bs.modal', '.modal', function () {
    if (this.parentNode !== document.body) {
        document.body.appendChild(this);
    }
});

// Any element with data-confirm-dialog asks in a dialog first (see getConfirmDialogAttrs() in lib.template.php).
// With data-confirm-fields it POSTs them; otherwise it follows the href with data-confirm-query appended.
document.addEventListener('click', function (e) {
    var el = e.target.closest('[data-confirm-dialog]');
    if (!el || typeof confirmAction !== 'function') {
        return;
    }
    e.preventDefault();
    confirmAction({
        isDelete: true,
        title: el.dataset.confirmTitle || undefined,
        message: el.dataset.confirmMessage || undefined,
        onConfirm: function () {
            var url = el.dataset.confirmUrl || el.getAttribute('href') || window.location.href;
            if (el.dataset.confirmFields) {
                var fields = JSON.parse(el.dataset.confirmFields);
                var form = document.createElement('form');
                form.method = 'post';
                form.action = url;
                Object.keys(fields).forEach(function (name) {
                    var input = document.createElement('input');
                    input.type = 'hidden';
                    input.name = name;
                    input.value = fields[name];
                    form.appendChild(input);
                });
                document.body.appendChild(form);
                form.submit();
            } else {
                window.location.href = url + (url.indexOf('?') === -1 ? '?' : '&') + (el.dataset.confirmQuery || 'confirm=1');
            }
        }
    });
});

// Links registered through setupHrefDialogBox() (lib.dialog.php): ask in the dialog, then follow the link with &confirm=1.
window.hrefConfirmRules = window.hrefConfirmRules || [];
document.addEventListener('click', function (e) {
    if (!window.hrefConfirmRules.length || typeof confirmAction !== 'function' || !e.target.closest) {
        return;
    }
    var link = null;
    var rule = null;
    for (var i = 0; i < window.hrefConfirmRules.length && !link; i++) {
        try {
            link = e.target.closest(window.hrefConfirmRules[i].selector);
        } catch (err) {
            link = null;
        }
        rule = window.hrefConfirmRules[i];
    }
    if (!link) {
        return;
    }
    e.preventDefault();
    confirmAction({
        isDelete: true,
        title: rule.title,
        message: (link.getAttribute('title') || '').trim(),
        confirmText: rule.okButton || undefined,
        cancelText: rule.cancelButton,
        onConfirm: function () {
            window.location.href = link.href + '&confirm=1';
        }
    });
});

// The learning object manager (compiled bundle) asks "Are you sure you want to delete ..." with the browser's confirm().
// Show the same dialog as the other deletes instead: cancel the native call, ask in confirmAction, then replay the click
// that started it and let that one confirm() answer yes.
(function () {
    var nativeConfirm = window.confirm;
    var lastClicked = null;
    var approved = false;

    document.addEventListener('mousedown', function (e) {
        lastClicked = e.target;
    }, true);
    document.addEventListener('click', function (e) {
        lastClicked = e.target;
    }, true);

    window.confirm = function (message) {
        var text = String(message || '');
        if (approved) {
            approved = false;

            return true;
        }
        if (text.indexOf('Are you sure you want to delete') !== 0 || typeof window.confirmAction !== 'function'
            || !lastClicked || !lastClicked.isConnected) {
            return nativeConfirm.call(window, message);
        }
        var target = lastClicked;
        var named = text.match(/"(.*)"/);
        window.confirmAction({
            isDelete: true,
            message: named ? 'Are you sure you want to delete "' + named[1] + '"? This action cannot be reversed.' : undefined,
            onConfirm: function () {
                approved = true;
                target.click();
                approved = false;
            }
        });

        return false;
    };
})();

// A dropdown that opens below the visible area (e.g. "Create new" in a short window) is scrolled into view,
// so its last items are not hidden until the page is scrolled by hand.
document.addEventListener('click', function (e) {
    var toggle = e.target.closest && e.target.closest('[data-bs-toggle="dropdown"], [data-toggle="dropdown"], .dropdown-toggle');
    if (!toggle) {
        return;
    }
    setTimeout(function () {
        var menu = (toggle.parentElement && toggle.parentElement.querySelector('.dropdown-menu.show')) || null;
        if (menu && menu.getBoundingClientRect().bottom > window.innerHeight) {
            menu.scrollIntoView({block: 'nearest', behavior: 'smooth'});
        }
    }, 80);
});

// Shared search field (Form::getSearchBox without button_id): the icon runs the input's Enter handler.
$(document).on('click', '.filterBar__searchInput button[data-search-for]', function (e) {
    e.preventDefault();
    $('#' + $(this).attr('data-search-for')).trigger($.Event('keydown', { which: 13, keyCode: 13 }));
});