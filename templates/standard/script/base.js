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
            '<span class="ico-sprite fd_info"><span>Details</span></span>' + text;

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
    var draw = function () {
        timer = null;
        var roots = pending;
        pending = [];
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
                    if ((node.matches && node.matches('i[data-lucide]')) || (node.querySelector && node.querySelector('i[data-lucide]'))) {
                        pending.push(node);
                    }
                });
            });
            if (pending.length && !timer) timer = window.setTimeout(draw, 30);
        }).observe(document.body, {childList: true, subtree: true});
    };
    if (document.body) watch(); else document.addEventListener('DOMContentLoaded', watch);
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
                <p id="loadingmsg">${message}</p>
            </div>
        `;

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

    if (targetDiv) {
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


// ===== EnjoyHint Enhancements (Dark Theme Overlay, Element Visibility Filtering, Active Element Focus) =====
(function () {
    // EnjoyHint places the button row 100px left of the hint and can pull it toward the target.
    // Centre the row under the hint and keep it inside the viewport once a step is rendered.
    function alignTourButtons() {
        var $ = window.jQuery;
        var label = document.getElementById('enjoyhint_label');
        var $btns = $('.enjoyhint_prev_btn, .enjoyhint_next_btn, .enjoyhint_skip_btn').not('.enjoyhint_hide').filter(':visible');
        if (!label || !$btns.length) return;

        var rowLeft = Infinity;
        var rowRight = -Infinity;
        $btns.each(function () {
            var r = this.getBoundingClientRect();
            rowLeft = Math.min(rowLeft, r.left);
            rowRight = Math.max(rowRight, r.right);
        });
        var rowWidth = rowRight - rowLeft;
        var labelRect = label.getBoundingClientRect();
        var target = labelRect.left + (labelRect.width - rowWidth) / 2;
        target = Math.max(10, Math.min(window.innerWidth - rowWidth - 10, target));

        var shift = target - rowLeft;
        $btns.each(function () {
            var $b = $(this);
            $b.css('left', (parseFloat($b.css('left')) || 0) + shift + 'px');
        });
    }

    // Wrap the jQuery plugin once so every step's render is followed by an alignment pass.
    function hookTourPlacement() {
        var $ = window.jQuery;
        if (!$ || !$.fn.enjoyhint || $.fn.enjoyhint.alignsButtons) return;
        var plugin = $.fn.enjoyhint;
        $.fn.enjoyhint = function (method) {
            var result = plugin.apply(this, arguments);
            if (method === 'render_label_with_shape') {
                // The hint is swapped into the DOM after animation_time / 2; align once it is there.
                var obj = this[0] && this[0].enjoyhint_obj;
                var swapDelay = obj && obj.options ? obj.options.animation_time / 2 : 0;
                setTimeout(alignTourButtons, swapDelay + 10);
            }
            return result;
        };
        $.fn.enjoyhint.alignsButtons = true;
    }

    function patchEnjoyHint(EnjoyHintCtor) {
        if (!EnjoyHintCtor || EnjoyHintCtor.__enhanced) return EnjoyHintCtor;

        function EnhancedEnjoyHint(configs) {
            var opts = configs || {};
            if (!opts.backgroundColor) {
                var isDark = document.body.classList.contains('dark-skin') ||
                             document.body.classList.contains('dark') ||
                             document.documentElement.classList.contains('dark') ||
                             (document.documentElement.getAttribute('data-theme') === 'dark');
                opts.backgroundColor = isDark ? 'rgba(0, 0, 0, 0.82)' : 'rgba(0, 0, 0, 0.6)';
            }

            var origOnEnd = opts.onEnd;
            var origOnSkip = opts.onSkip;

            opts.onEnd = function () {
                if (window.jQuery) {
                    window.jQuery('.enjoyhint-active-element').removeClass('enjoyhint-active-element');
                }
                if (typeof origOnEnd === 'function') origOnEnd.apply(this, arguments);
            };

            opts.onSkip = function () {
                if (window.jQuery) {
                    window.jQuery('.enjoyhint-active-element').removeClass('enjoyhint-active-element');
                }
                if (typeof origOnSkip === 'function') origOnSkip.apply(this, arguments);
            };

            hookTourPlacement();
            var instance = new EnjoyHintCtor(opts);

            function getStepSelector(step) {
                if (!step) return null;
                if (step.selector) return step.selector;
                for (var prop in step) {
                    if (step.hasOwnProperty(prop) && prop.split(' ')[1]) {
                        return prop.split(' ')[1];
                    }
                }
                return null;
            }

            function isNodeVisible(node) {
                if (!node) return false;
                var rect = node.getBoundingClientRect ? node.getBoundingClientRect() : null;
                var hasDimensions = (node.offsetWidth > 0 && node.offsetHeight > 0) || (rect && rect.width > 0 && rect.height > 0);
                var style = window.getComputedStyle(node);
                var isCssVisible = style.display !== 'none' && style.visibility !== 'hidden' && style.opacity !== '0';
                var parentHidden = Boolean(node.closest && node.closest('.d-none, [hidden]'));
                return hasDimensions && isCssVisible && !parentHidden;
            }

            function unclusterTourButtons() {
                if (!window.jQuery) return;
                var $ = window.jQuery;
                var btns = [];
                var $prev = $('.enjoyhint_prev_btn');
                var $next = $('.enjoyhint_next_btn');
                var $skip = $('.enjoyhint_skip_btn');

                if ($prev.length && $prev.is(':visible') && !$prev.hasClass('enjoyhint_hide')) btns.push($prev);
                if ($next.length && !$next.hasClass('enjoyhint_hide') && ($next.is(':visible') || $next.css('visibility') !== 'hidden')) btns.push($next);
                if ($skip.length && !$skip.hasClass('enjoyhint_hide') && ($skip.is(':visible') || $skip.css('visibility') !== 'hidden')) btns.push($skip);

                if (btns.length < 2) return;
                var gap = 12;
                for (var i = 1; i < btns.length; i++) {
                    var prevEl = btns[i - 1];
                    var currEl = btns[i];
                    var prevLeft = parseFloat(prevEl.css('left')) || 0;
                    var prevW = Math.max(prevEl.outerWidth() || 0, 80);
                    var currLeft = parseFloat(currEl.css('left')) || 0;
                    if (currLeft < prevLeft + prevW + gap) {
                        currEl.css('left', (prevLeft + prevW + gap) + 'px');
                    }
                }
            }

            window.addEventListener('resize', unclusterTourButtons);

            var origSet = instance.set;
            if (typeof origSet === 'function') {
                instance.set = function (steps) {
                    if (Array.isArray(steps)) {
                        steps = steps.filter(function (step) {
                            var sel = getStepSelector(step);
                            if (!sel) return true;
                            if (typeof step.onBeforeStart === 'function') return true;
                            var el = document.querySelector(sel);
                            return el && isNodeVisible(el);
                        });

                        steps.forEach(function (step) {
                            var sel = getStepSelector(step);
                            var origBefore = step.onBeforeStart;

                            step.onBeforeStart = function () {
                                if (typeof origBefore === 'function') {
                                    origBefore.apply(this, arguments);
                                }
                                setTimeout(function () {
                                    if (!sel) return;
                                    var el = document.querySelector(sel);
                                    if (!el || !isNodeVisible(el)) {
                                        if (typeof instance.trigger === 'function') {
                                            instance.trigger('next');
                                        }
                                    } else if (window.jQuery) {
                                        window.jQuery('.enjoyhint-active-element').removeClass('enjoyhint-active-element');
                                        window.jQuery(el).addClass('enjoyhint-active-element');
                                    }
                                }, 120);

                                [50, 150, 300, 500].forEach(function (d) {
                                    setTimeout(unclusterTourButtons, d);
                                });
                            };
                        });
                    }
                    return origSet.call(this, steps);
                };
            }

            return instance;
        }

        EnhancedEnjoyHint.prototype = EnjoyHintCtor.prototype;
        EnhancedEnjoyHint.__enhanced = true;
        return EnhancedEnjoyHint;
    }

    var _eh = window.EnjoyHint;
    if (_eh) {
        window.EnjoyHint = patchEnjoyHint(_eh);
    } else {
        Object.defineProperty(window, 'EnjoyHint', {
            configurable: true,
            enumerable: true,
            get: function () {
                return _eh;
            },
            set: function (val) {
                _eh = patchEnjoyHint(val);
            }
        });
    }
})();
