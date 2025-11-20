document.addEventListener("DOMContentLoaded", () => {
    const backgroundImageInput = document.getElementById('backgroundImageInput');
    const previewImg = document.querySelector('.tangerine-certificate-controls__background-image-preview');
    const deleteButton = document.querySelector('.tangerine-certificate-controls__background-image-delete');
    const canvasWrapper = document.querySelector('.tangerine-certificate-canvas__wrapper');
    const canvasWrap = document.querySelector('.canvas-wrap');
    const canvasElement = document.getElementById('certificate-canvas');
    const horizontalAxis = document.querySelector('.tangerine-certificate__axis-horizontal');
    const verticalAxis = document.querySelector('.tangerine-certificate__axis-vertical');
    const defaultPreview = previewImg?.src || '';
    const controlSidebar = document.querySelector('.control-sidebar');
    const controlSidebarToggler = document.querySelector('.tangerine-certificate_controls__toggler');
    const previewButton = document.getElementById('preview-certificate-btn');
    const saveButton = document.getElementById('save-certificate-btn');
    const loadInput = document.getElementById('certificate-load');
    const layoutInput = document.getElementById('certificate-layout');
    const structureField = document.getElementById('certificate-structure');
    const isEdit = loadInput && loadInput.value === '1';

    const CERT_SIZES = {
        landscape: {width: 842, height: 595},
        portrait: {width: 595, height: 842}
    };


    let currentOrientation = 'landscape';
    let bgImage = null;

    const canvas = new fabric.Canvas('certificate-canvas', {
        preserveObjectStacking: true,
        selection: true,
        width: CERT_SIZES.landscape.width,
        height: CERT_SIZES.landscape.height
    });

    if (layoutInput && layoutInput.value) {
        currentOrientation = layoutInput.value;
        switchToLayout(currentOrientation, true);
    } else {
        switchToLayout('landscape', true);
    }

    function setCanvasSize(width, height) {
        if (canvasElement) {
            canvasElement.width = width;
            canvasElement.height = height;
        }

        const canvasWrap = document.querySelector('.tangerine-certificate-canvas-wrap .canvas-wrap');
        if (canvasWrap) {
            canvasWrap.style.width = `${width}px`;
            canvasWrap.style.height = `${height}px`;
        }

        canvas.setWidth(width);
        canvas.setHeight(height);
        canvas.renderAll();
    }

    function switchToLayout(layout, updateDom = true) {
        if (!CERT_SIZES[layout]) return;

        currentOrientation = layout;
        const size = CERT_SIZES[layout];
        setCanvasSize(size.width, size.height);

        if (updateDom) {
            canvasWrapper?.classList.remove('landscape', 'portrait');
            canvasWrap?.classList.remove('landscape', 'portrait');
            horizontalAxis?.classList.remove('landscape-axis', 'portrait-axis');
            verticalAxis?.classList.remove('landscape-axis', 'portrait-axis');

            if (layout === 'landscape') {
                canvasWrapper?.classList.add('landscape');
                canvasWrap?.classList.add('landscape');
                horizontalAxis?.classList.add('landscape-axis');
                verticalAxis?.classList.add('landscape-axis');
            } else if (layout === 'portrait') {
                canvasWrapper?.classList.add('portrait');
                canvasWrap?.classList.add('portrait');
                horizontalAxis?.classList.add('portrait-axis');
                verticalAxis?.classList.add('portrait-axis');
            }
        }

        fitBackgroundToCanvas();
        canvas.renderAll();
    }

    function restrictToBounds(obj, canvas) {
        const canvasWidth = canvas.getWidth();
        const canvasHeight = canvas.getHeight();
        const objWidth = obj.getScaledWidth();
        const objHeight = obj.getScaledHeight();

        obj.set({
            left: Math.max(0, Math.min(obj.left, canvasWidth - objWidth)),
            top: Math.max(0, Math.min(obj.top, canvasHeight - objHeight))
        });

        obj.setCoords();
    }

    function fitBackgroundToCanvas() {
        if (!bgImage) return;
        const cw = canvas.getWidth();
        const ch = canvas.getHeight();
        const scale = Math.max(cw / bgImage.width, ch / bgImage.height);

        bgImage.scale(scale);
        bgImage.set({
            originX: "left",
            originY: "top",
            left: 0,
            top: 0,
            selectable: false,
            evented: false,
            hasControls: false,
            hasBorders: false,
            lockMovementX: true,
            lockMovementY: true,
            lockScalingX: true,
            lockScalingY: true,
            lockRotation: true,
            hoverCursor: 'default'
        });
        canvas.setBackgroundImage(bgImage, canvas.renderAll.bind(canvas));
        canvas.requestRenderAll();
    }

    function clearBackground() {
        bgImage = null;
        canvas.setBackgroundImage(null);
        previewImg && (previewImg.src = defaultPreview);
        backgroundImageInput && (backgroundImageInput.value = '');
        canvas.renderAll();
    }

    function createTextbox(text, opts = {}) {
        const defaults = {
            left: canvas.getWidth() / 2 - 100,
            top: canvas.getHeight() / 2 - 20,
            width: 300,
            fontSize: 28,
            fill: '#000',
            fontFamily: 'Montserrat, Arial, sans-serif',
            textAlign: "center",
            fontStyle: 'normal',
            editable: true,
            objectCaching: false
        };
        const tb = new fabric.Textbox(text, Object.assign({}, defaults, opts));

        tb.setControlsVisibility({
            mt: true, mb: true, ml: true, mr: true,
            tl: true, tr: true, bl: true, br: true,
            mtr: true
        });

        return tb;
    }

    const tagHandlers = {
        '[text]': (tag) => {
            const tb = createTextbox(tag);
            canvas.add(tb);
            return tb;
        },

        '[image]': (tag) => {
            const input = document.createElement('input');
            input.type = 'file';
            input.accept = 'image/*';

            input.onchange = (e) => {
                const file = e.target.files[0];
                if (!file) return;

                if (file.size > 2 * 1024 * 1024) {
                    Swal.fire({
                        icon: 'error',
                        title: 'File Too Large',
                        text: 'The selected image exceeds the 2MB size limit. Please choose a smaller image.',
                        confirmButtonText: 'OK'
                    });
                    return;
                }

                const reader = new FileReader();
                reader.onload = (f) => {
                    fabric.Image.fromURL(f.target.result, (img) => {
                        img.scaleToWidth(300);
                        img.set({left: 100, top: 100});
                        canvas.add(img);
                        canvas.setActiveObject(img);
                        restrictToBounds(img, canvas);
                        canvas.requestRenderAll();
                    });
                };
                reader.readAsDataURL(file);
            };

            input.click();
            return null;
        },

        '[shape]': (tag) => {
            const shape = new fabric.Rect({
                left: 120,
                top: 100,
                width: 150,
                height: 80,
                fill: "transparent",
                stroke: "#000",
                strokeWidth: 1
            });
            canvas.add(shape);
            return shape;
        },

        '[qrcode]': () => {
            const size = 150;
            const qrImageUrl = `https://api.qrserver.com/v1/create-qr-code/?size=150x150&data=${encodeURIComponent('[cert_verification_url]')}`;

            fabric.Image.fromURL(qrImageUrl, (img) => {
                img.set({
                    left: canvas.getWidth() / 2 - size / 2,
                    top: canvas.getHeight() / 2 - size / 2,
                    width: size,
                    height: size,
                    scaleX: 1,
                    scaleY: 1,
                });

                img.objectType = 'qrcode';
                img.qrDataTemplate = '[cert_verification_url]';

                canvas.add(img);
            }, {crossOrigin: "anonymous"});
            return null;
        },

        defaultTextHandler: (tag) => {
            const tb = createTextbox(tag, {fontSize: 20, fontStyle: 'normal'});
            canvas.add(tb);
            return tb;
        }
    };

    function addElementToCanvas(tag) {
        const handler = tagHandlers[tag] || tagHandlers.defaultTextHandler;
        const addedObj = handler(tag);

        if (addedObj) {
            const canvasWidth = canvas.getWidth();
            const canvasHeight = canvas.getHeight();

            if (addedObj.left + addedObj.width > canvasWidth) {
                addedObj.set({left: canvasWidth - addedObj.width});
            }
            if (addedObj.top + addedObj.height > canvasHeight) {
                addedObj.set({top: canvasHeight - addedObj.height});
            }

            canvas.setActiveObject(addedObj);
            canvas.requestRenderAll();
        }
    }

    previewButton.addEventListener('click', previewCertificate);
    saveButton.addEventListener('click', saveCertificate);
    document.getElementById('certificate-properties-form')?.addEventListener('submit', function (e) {
        e.preventDefault();
        saveCertificate();
    });

    function previewCertificate() {
        if (layoutModalEl && layoutModalEl.classList.contains('show')) {
            return;
        }
        try {
            const objects = canvas.getObjects();
            if (objects.length === 0) {
                Swal.fire({
                    icon: 'warning',
                    title: 'Empty Certificate',
                    text: 'Your certificate appears to be empty. Add some elements before previewing.',
                    confirmButtonText: 'OK',
                    customClass: {
                        confirmButton: 'forma-button'
                    },
                    buttonsStyling: false
                });
                return;
            }

            Swal.fire({
                title: 'Generating Preview...',
                text: 'Please wait while we generate your certificate PDF',
                allowOutsideClick: false,
                didOpen: () => {
                    Swal.showLoading();
                }
            });

            const originalCanvas = canvas;

            const scaleFactor = 3;
            const pdfWidth = currentOrientation === 'landscape' ? 842 : 595;
            const pdfHeight = currentOrientation === 'landscape' ? 595 : 842;

            const dataURL = originalCanvas.toDataURL({
                format: 'png',
                quality: 1,
                multiplier: scaleFactor
            });

            const {jsPDF} = window.jspdf;
            const pdf = new jsPDF({
                orientation: currentOrientation === 'landscape' ? 'landscape' : 'portrait',
                unit: 'px',
                format: [pdfWidth, pdfHeight]
            });

            pdf.addImage(dataURL, 'PNG', 0, 0, pdfWidth, pdfHeight);

            const pdfBlob = pdf.output('blob');
            const pdfUrl = URL.createObjectURL(pdfBlob);

            Swal.close();

            window.open(pdfUrl, '_blank');

            setTimeout(() => URL.revokeObjectURL(pdfUrl), 1000);

        } catch (error) {
            console.error('Error generating preview:', error);
            Swal.fire({
                icon: 'error',
                title: 'Preview Error',
                text: 'Failed to generate certificate preview. Please try again.',
                confirmButtonText: 'OK',
                customClass: {
                    confirmButton: 'forma-button'
                },
                buttonsStyling: false
            });
        }
    }

    function exportCanvasToJSON() {
        const vpt = canvas.viewportTransform;

        canvas.setViewportTransform([1, 0, 0, 1, 0, 0]);
        canvas.renderAll();

        const json = canvas.toJSON([
            'objectType',
            'qrDataTemplate'
        ]);

        json.orientation = currentOrientation;

        canvas.setViewportTransform(vpt);
        canvas.renderAll();

        return json;
    }

    async function saveCertificate() {
        if (layoutModalEl && layoutModalEl.classList.contains('show')) {
            return;
        }
        const code = document.getElementById('certificate-code').value.trim();
        const name = document.getElementById('certificate-name').value.trim();

        if (!code || !name) {
            Swal.fire({
                icon: 'error',
                title: 'Required Fields Missing',
                text: 'Please fill in both Code and Name fields before saving.',
                confirmButtonText: 'OK',
                customClass: {
                    confirmButton: 'forma-button'
                },
                buttonsStyling: false
            });
            return;
        }

        const objects = canvas.getObjects();
        if (objects.length === 0) {
            Swal.fire({
                icon: 'warning',
                title: 'Empty Certificate',
                text: 'Your certificate appears to be empty. Add some elements before saving.',
                confirmButtonText: 'OK',
                customClass: {
                    confirmButton: 'forma-button'
                },
                buttonsStyling: false
            });
            return;
        }

        Swal.fire({
            title: 'Saving Certificate...',
            text: 'Please wait while we save your certificate',
            allowOutsideClick: false,
            didOpen: () => {
                Swal.showLoading();
            }
        });

        try {
            const canvasJSON = exportCanvasToJSON();
            const encodedTemplate = encodeURIComponent(JSON.stringify(canvasJSON));

            const certificateData = {
                layout: currentOrientation,
                code: code,
                name: name,
                id_certificate: document.getElementById('certificate-id').value.trim(),
                load: document.getElementById('certificate-load').value.trim(),
                user_release: document.getElementById('certificate-user_release').checked ? '1' : '0',
                description: document.getElementById('certificate-description').value.trim(),
                template: encodedTemplate,
                created_at: new Date().toISOString(),
                of_platform: 'lms'
            };

            console.log('Saving certificate data:', {
                code: certificateData.code,
                name: certificateData.name,
                layout: certificateData.layout,
                templateSize: certificateData.template.length,
                hasBackground: !!bgImage,
                template: canvasJSON,
            });

            const result = await saveCertificateToServer(certificateData);

            if (result.success) {
                Swal.close();
                await Swal.fire({
                    icon: 'success',
                    title: 'Certificate Saved!',
                    text: 'Your certificate has been saved successfully.',
                    confirmButtonText: 'OK',
                    customClass: {
                        confirmButton: 'forma-button'
                    },
                    buttonsStyling: false
                });

                window.location.href = 'index.php?modname=certificate&op=certificate&of_platform=lms';

            } else {
                throw new Error(result.message || 'Failed to save certificate');
            }

        } catch (error) {
            console.error('Error saving certificate:', error);
            Swal.fire({
                icon: 'error',
                title: 'Save Failed',
                text: error.message || 'Failed to save certificate. Please try again.',
                confirmButtonText: 'OK',
                customClass: {
                    confirmButton: 'forma-button'
                },
                buttonsStyling: false
            });
        }
    }

    async function saveCertificateToServer(certificateData) {
        try {
            const formData = new FormData();

            Object.keys(certificateData).forEach(key => {
                if (certificateData[key] !== null && certificateData[key] !== undefined) {
                    formData.append(key, certificateData[key]);
                }
            });

            const csrfToken = document.getElementById('authentic_request_certificate-properties-form')?.value.trim();
            if (csrfToken) {
                formData.append('authentic_request', csrfToken);
            }

            const response = await fetch('index.php?modname=certificate&op=save_certificate', {
                method: 'POST',
                body: formData,
                headers: {
                    'X-Requested-With': 'XMLHttpRequest'
                }
            });

            if (!response.ok) {
                const errorText = await response.text();
                throw new Error(`Server error: ${response.status} - ${errorText}`);
            }

            const result = await response.json();
            return result;

        } catch (error) {
            console.error('Server save error:', error);
            throw new Error(`Network error: ${error.message}`);
        }
    }

    if (backgroundImageInput && previewImg) {
        previewImg.addEventListener('click', () => backgroundImageInput.click());

        backgroundImageInput.addEventListener('change', e => {
            const file = e.target.files?.[0];
            if (!file) return;

            if (!/jpe?g|png/i.test(file.type)) {
                alert('Only JPG and PNG images are allowed.');
                backgroundImageInput.value = '';
                return;
            }
            if (file.size > 2 * 1024 * 1024) {
                alert('Image size cannot exceed 2MB.');
                backgroundImageInput.value = '';
                return;
            }

            const reader = new FileReader();
            reader.onload = ev => {
                previewImg.src = ev.target.result;
                bgImage = null;
                canvas.setBackgroundImage(null, canvas.renderAll.bind(canvas));

                fabric.Image.fromURL(ev.target.result, img => {
                    bgImage = img;
                    fitBackgroundToCanvas();
                });
            };
            reader.readAsDataURL(file);
            backgroundImageInput.value = '';
        });
    }

    deleteButton?.addEventListener('click', e => {
        e.preventDefault();

        if (bgImage) {
            Swal.fire({
                title: 'Are you sure?',
                text: 'After deleting, this certificate will not have a background and you can add another one.',
                icon: 'warning',
                showCancelButton: true,
                confirmButtonText: 'Yes, delete it!',
                cancelButtonText: 'Cancel',
                customClass: {
                    confirmButton: 'forma-button__action forma-delete me-3',
                    cancelButton: 'forma-button forma-button-v1'
                },
                buttonsStyling: false
            }).then((result) => {
                if (result.isConfirmed) {
                    clearBackground();
                }
            });
        }

    });

    document.addEventListener('click', (e) => {
        const t = e.target;

        if (!controlSidebar.contains(t) && !controlSidebarToggler.contains(t) && controlSidebar.classList.contains('control-sidebar-open')) {
            controlSidebarToggler.click();
        }

        const parentItem = t.closest('.tangerine-certificate-controls__item');
        if (parentItem && parentItem.dataset.tag) {
            addElementToCanvas(parentItem.dataset.tag);
            return;
        }

        if (t.id === 'other-add-btn') {
            const select = document.getElementById('other-placeholder-select');
            if (!select || !select.value) return;
            addElementToCanvas(select.value);
            return;
        }
    });

    const layoutModalEl = document.getElementById('layoutModal');
    let modal = null;
    let selectedLayout = null;
    const layoutSelectors = document.querySelectorAll('.layout-selector');
    const layoutVerticalButton = document.getElementById('layout-vertical');
    const layoutHorizontalButton = document.getElementById('layout-horizontal');
    const cancelButton = document.getElementById('cancel-button');
    const confirmButton = document.getElementById('confirm-button');

    if (!isEdit && layoutModalEl) {
        modal = new bootstrap.Modal(layoutModalEl);
        modal.show();
        if (layoutHorizontalButton) {
            layoutHorizontalButton.checked = true;
            updateSelection(layoutHorizontalButton.closest('.layout-selector'));
        }
    } else {
        if (layoutModalEl) {
            layoutModalEl.parentNode.removeChild(layoutModalEl);
        }
    }
    layoutSelectors.forEach(label => {
        label.addEventListener('click', function () {
            const radioInput = this.querySelector('input[type="radio"]');
            radioInput.checked = true;
            updateSelection(this);
        });
    });
    if (isEdit && structureField && structureField.value) {
        try {
            const json = JSON.parse(structureField.value);
            canvas.loadFromJSON(json, () => {
                canvas.renderAll();

                if (canvas.backgroundImage) {
                    bgImage = canvas.backgroundImage;
                    const src =
                        (bgImage._originalElement && bgImage._originalElement.src) ||
                        (typeof bgImage.getSrc === 'function' ? bgImage.getSrc() : null);

                    if (src && previewImg) {
                        previewImg.src = src;
                    }
                }
            });
        } catch (e) {
            console.error('Failed to load certificate structure JSON', e);
        }
    }

    function updateSelection(selectedLabel) {
        layoutSelectors.forEach(label => label.classList.remove('selected'));
        selectedLabel.classList.add('selected');

        const selectedInput = selectedLabel.querySelector('input[type="radio"]');
        selectedLayout = selectedInput.value;
        switchToLayout(selectedLayout);
    }

    if (confirmButton) {
        confirmButton.addEventListener('click', () => {
            const code = document.getElementById('layout-code').value.trim();
            const name = document.getElementById('layout-name').value.trim();
            const userRelease = document.getElementById('layout-user_release').checked ? '1' : '0';
            const description = document.getElementById('layout-description').value.trim();

            if (!selectedLayout) {
                Swal.fire({
                    icon: 'error',
                    title: 'Layout Required!',
                    text: 'Please select a layout for the certificate.',
                    customClass: {
                        confirmButton: 'forma-button'
                    },
                    buttonsStyling: false
                });
                return;
            }

            if (!code || !name) {
                Swal.fire({
                    icon: 'error',
                    title: 'Required Fields Missing!',
                    text: 'Code and Name are required fields.',
                    customClass: {
                        confirmButton: 'forma-button'
                    },
                    buttonsStyling: false
                });
                return;
            }

            document.getElementById('certificate-code').value = code;
            document.getElementById('certificate-name').value = name;
            document.getElementById('certificate-user_release').checked = (userRelease === '1');
            document.getElementById('certificate-description').value = description;
            layoutInput.value = selectedLayout;

            modal.hide();
        });
    }

    if (cancelButton) {
        cancelButton.addEventListener('click', () => {
            window.location.href = document.getElementById('backBtn').href;
        });
    }

    let toolbar = document.getElementById('tc-toolbar');
    if (!toolbar) {
        toolbar = document.createElement('div');
        toolbar.id = 'tc-toolbar';
        toolbar.className = 'tc-toolbar';
        toolbar.innerHTML = `
              <!-- TEXT CONTROLS -->
              <div class="tc-panel" id="tc-text-panel">
                <!-- Row 1: Font & Size & Color -->
                <div class="tc-row">
                  <select id="tc-font" class="tc-select"></select>
                  <select id="tc-fontsize" class="tc-select"></select>
                  <div class="tc-color"><input id="tc-color" type="color"></div>
                </div>
            
                <!-- Row 2: Bold/Italic/Align/Clone/Delete -->
                <div class="tc-row">
                  <div id="tc-bold" class="tc-btn small"><i class="fa-solid fa-bold"></i></div>
                  <div id="tc-italic" class="tc-btn small"><i class="fa-solid fa-italic"></i></div>
                  <div id="tc-align-left" class="tc-btn small"><i class="fa-solid fa-align-left"></i></div>
                  <div id="tc-align-center" class="tc-btn small"><i class="fa-solid fa-align-center"></i></div>
                  <div id="tc-align-right" class="tc-btn small"><i class="fa-solid fa-align-right"></i></div>
                  <div id="tc-clone" class="tc-btn small"><i class="fa-solid fa-clone"></i></div>
                  <div id="tc-delete" class="tc-btn small"><i class="fa-solid fa-trash"></i></div>
                </div>
              </div>
            
              <!-- SHAPE CONTROLS -->
              <div class="tc-panel" id="tc-shape-panel">
                <div class="tc-row">
                  <div class="tc-shape-dropdown">
                    <span id="tc-shape-current"><i class="fa-solid fa-shapes"></i> Shape <i class="fa fa-chevron-down"></i> </span>
                  </div>
                  <div class="tc-color"><input id="tc-fill" type="color"></div>
                  <div class="tc-color"><input id="tc-stroke" type="color"></div>
                  <input id="tc-border-width" type="number" min="0" step="1" class="tc-number tc-input" style="width:70px" />
                  <div id="tc-clone-shape" class="tc-btn small"><i class="fa-solid fa-clone"></i></div>
                  <div id="tc-delete-shape" class="tc-btn small"><i class="fa-solid fa-trash"></i></div>
                </div>
            
                <!-- Shape gallery -->
                <div class="tc-shape-gallery" id="tc-shape-gallery">
                  <select id="tc-shape-select" class="tc-select d-none"></select>
                  <div class="tc-shape-grid" id="tc-shape-grid"></div>
                </div>
              </div>
            
            <!-- IMAGE CONTROLS -->
            <div class="tc-panel" id="tc-image-panel">
                <div class="tc-row">
                    <div id="tc-replace-image" class="tc-btn small w-p75">
                        <i class="fa-solid fa-image me-2"></i> Replace
                    </div>
                    <input id="tc-image-input" type="file" accept="image/*" style="display:none" />
                    <div id="tc-delete-image" class="tc-btn small"><i class="fa-solid fa-trash"></i></div>
                </div>
            </div>
            
            <!-- QR CONTROLS -->
            <div class="tc-panel" id="tc-qr-panel">
                <div class="tc-row">
                    <div id="tc-delete-qr" class="tc-btn small w-p100">
                        <i class="fa-solid fa-trash me-2"></i> Remove
                    </div>
                </div>
            </div>

            `;

        document.body.appendChild(toolbar);
    }

    const fontSelect = toolbar.querySelector('#tc-font');
    const sizeSelect = toolbar.querySelector('#tc-fontsize');
    const colorInput = toolbar.querySelector('#tc-color');
    const boldBtn = toolbar.querySelector('#tc-bold');
    const italicBtn = toolbar.querySelector('#tc-italic');
    const alignLeft = toolbar.querySelector('#tc-align-left');
    const alignCenter = toolbar.querySelector('#tc-align-center');
    const alignRight = toolbar.querySelector('#tc-align-right');

    const cloneBtn = toolbar.querySelector('#tc-clone');
    const deleteBtn = toolbar.querySelector('#tc-delete');

    const replaceImageBtn = toolbar.querySelector('#tc-replace-image');
    const imageFileInput = toolbar.querySelector('#tc-image-input');

    const shapeGallery = toolbar.querySelector('#tc-shape-gallery');
    const shapeSelect = toolbar.querySelector('#tc-shape-select');
    const shapeGrid = toolbar.querySelector('#tc-shape-grid');
    const fillInput = toolbar.querySelector('#tc-fill');
    const strokeInput = toolbar.querySelector('#tc-stroke');
    const borderWidthInput = toolbar.querySelector('#tc-border-width');
    const shapeCurrent = toolbar.querySelector('#tc-shape-current');

    const fonts = ['Arial', 'Montserrat', 'Georgia', 'Times New Roman', 'Roboto', 'Open Sans'];
    fonts.forEach(f => {
        const o = document.createElement('option');
        o.value = f;
        o.textContent = f;
        fontSelect.appendChild(o);
    });
    [10, 12, 14, 16, 18, 20, 24, 28, 32, 36, 48].forEach(s => {
        const o = document.createElement('option');
        o.value = s;
        o.textContent = s + 'px';
        sizeSelect.appendChild(o);
    });

    const shapesB = [
        {id: 'rect', label: 'Square', glyph: '■'},
        {id: 'circle', label: 'Circle', glyph: '●'},
        {id: 'triangle', label: 'Triangle', glyph: '▲'},
        {id: 'diamond', label: 'Diamond', glyph: '◆'},
        {id: 'pentagon', label: 'Pentagon', glyph: '⬟'},
        {id: 'hexagon', label: 'Hexagon', glyph: '⬢'},
        {id: 'arrow', label: 'Arrow', glyph: '➤'},
        {id: 'check', label: 'Check', glyph: '✔'},
        {id: 'star', label: 'Star', glyph: '★'},
        {id: 'heart', label: 'Heart', glyph: '❤'},
        {id: 'line', label: 'Line', glyph: '—'}
    ];
    shapesB.forEach(s => {
        const o = document.createElement('option');
        o.value = s.id;
        o.textContent = s.label;
        shapeSelect.appendChild(o);
        const el = document.createElement('div');
        el.className = 'tc-shape-item';
        el.dataset.shape = s.id;
        el.title = s.label;
        el.innerHTML = s.glyph;
        shapeGrid.appendChild(el);
    });

    let activeObject = null;
    let currentType = null;

    function showToolbarFor(type) {
        toolbar.style.display = 'flex';

        document.getElementById("tc-text-panel").style.display = "none";
        document.getElementById("tc-shape-panel").style.display = "none";
        document.getElementById("tc-image-panel").style.display = "none";
        document.getElementById("tc-qr-panel").style.display = "none";

        if (type === 'text') {
            document.getElementById("tc-text-panel").style.display = "block";
        } else if (type === 'shape') {
            document.getElementById("tc-shape-panel").style.display = "block";
            shapeGallery.style.display = "none";
        } else if (type === 'image') {
            document.getElementById("tc-image-panel").style.display = "block";
        } else if (type === 'qrcode') {
            document.getElementById("tc-qr-panel").style.display = "block";
        }
    }

    function hideToolbar() {
        toolbar.style.display = 'none';
        activeObject = null;
        currentType = null;
    }

    document.addEventListener('keydown', (e) => {

        if (layoutModalEl && layoutModalEl.classList.contains('show')) {
            return;
        }

        if ((e.ctrlKey || e.metaKey) && e.key === 'p') {
            e.preventDefault();
            previewCertificate();
        }
        if ((e.ctrlKey || e.metaKey) && e.key === 's') {
            e.preventDefault();
            saveCertificate();
        }

        const activeObject = canvas.getActiveObject();
        if (!activeObject) return;

        if (e.target.tagName === 'INPUT' || e.target.tagName === 'TEXTAREA' || e.target.isContentEditable) {
            return;
        }

        const step = e.shiftKey ? 10 : (e.ctrlKey || e.metaKey ? 0.5 : 1);
        let handled = true;

        switch (e.key) {
            case 'ArrowUp':
                activeObject.set('top', activeObject.top - step);
                break;
            case 'ArrowDown':
                activeObject.set('top', activeObject.top + step);
                break;
            case 'ArrowLeft':
                activeObject.set('left', activeObject.left - step);
                break;
            case 'ArrowRight':
                activeObject.set('left', activeObject.left + step);
                break;
            case 'Delete':
            case 'Backspace':
                if (!activeObject.isEditing) {
                    canvas.remove(activeObject);
                    canvas.requestRenderAll();
                }
                break;
            case 'Escape':
                canvas.discardActiveObject();
                canvas.requestRenderAll();
                break;
            case '[':
                if (activeObject !== canvas.backgroundImage) {
                    activeObject.sendBackwards();
                    canvas.requestRenderAll();
                }
                break;
            case ']':
                if (activeObject !== canvas.backgroundImage) {
                    activeObject.sendToFront();
                    canvas.requestRenderAll();
                }
                break;
            default:
                handled = false;
        }

        if (handled && e.key !== 'Escape' && e.key !== 'Delete' && e.key !== 'Backspace') {
            e.preventDefault();

            restrictToBounds(activeObject, canvas);
            activeObject.setCoords();
            canvas.requestRenderAll();

            const toolbar = document.getElementById('tc-toolbar');
            if (toolbar && toolbar.style.display !== 'none') {
                positionToolbarFor(activeObject);
            }
        }
    });

    function positionToolbarFor(obj) {
        if (!obj) return;
        const bound = obj.getBoundingRect(true, true);
        const canvasRect = canvas.upperCanvasEl.getBoundingClientRect();
        toolbar.style.visibility = 'hidden';
        toolbar.style.display = 'flex';
        const tRect = toolbar.getBoundingClientRect();
        toolbar.style.visibility = '';
        const objCenterX = canvasRect.left + bound.left + bound.width / 2;
        let x = objCenterX - tRect.width / 2;
        let yAbove = canvasRect.top + bound.top - tRect.height - 12; // 12px gap for arrow
        let yBelow = canvasRect.top + bound.top + bound.height + 12;
        const minLeft = 8, maxRight = window.innerWidth - tRect.width - 8;
        x = Math.min(Math.max(x, minLeft), maxRight);
        const fitsAbove = (yAbove >= 8);
        if (fitsAbove) {
            toolbar.style.left = (x + window.scrollX) + 'px';
            toolbar.style.top = (yAbove + window.scrollY) + 'px';
            toolbar.classList.remove('tc-flipped');
        } else {
            toolbar.style.left = (x + window.scrollX) + 'px';
            toolbar.style.top = (yBelow + window.scrollY) + 'px';
            toolbar.classList.add('tc-flipped');
        }
    }

    function rgbToHex(val) {
        if (!val) return '#000000';
        if (typeof val === 'string' && val[0] === '#') return val;
        const m = ('' + val).match(/rgba?\((\d+),\s*(\d+),\s*(\d+)/);
        if (!m) return '#000000';
        return '#' + [1, 2, 3].map(i => {
            const v = parseInt(m[i], 10).toString(16);
            return v.length === 1 ? '0' + v : v;
        }).join('');
    }

    function refreshToolbar(obj) {
        if (!obj) return;
        activeObject = obj;

        const t = (obj.type === 'textbox' || obj.type === 'i-text' || (obj.class && obj.class === 'fabric.Textbox')) ? 'text' :
            (obj.objectType === 'qrcode') ? 'qrcode' :
                (obj.type === 'image') ? 'image' :
                    (obj.type === 'rect' || obj.type === 'circle' || obj.type === 'triangle' || obj.type === 'path' || obj instanceof fabric.Shape) ? 'shape' : 'unknown';

        currentType = t;
        showToolbarFor(t);

        if (t === 'text') {
            fontSelect.value = obj.fontFamily || 'Montserrat';
            fontSelect.dispatchEvent(new Event('change'));
            sizeSelect.value = Math.round(obj.fontSize || 14);
            sizeSelect.dispatchEvent(new Event('change'));
            colorInput.value = rgbToHex(obj.fill || '#000000');
            boldBtn.classList.toggle('active', ('' + obj.fontWeight).toLowerCase().indexOf('bold') !== -1);
            italicBtn.classList.toggle('active', obj.fontStyle === 'italic');
            alignLeft.classList.toggle('active', obj.textAlign === 'left');
            alignCenter.classList.toggle('active', obj.textAlign === 'center');
            alignRight.classList.toggle('active', obj.textAlign === 'right');
        } else if (t === 'image') {
        } else if (t === 'shape') {
            fillInput.value = rgbToHex(obj.fill || '#eaeef2');
            strokeInput.value = rgbToHex(obj.stroke || '#000000');
            borderWidthInput.value = obj.strokeWidth || 1;
            shapeSelect.value = detectShapeType(obj) || 'rect';
        }

        positionToolbarFor(obj);
    }

    function detectShapeType(obj) {
        if (obj.type === 'circle' || obj instanceof fabric.Circle) return 'circle';
        if (obj.type === 'triangle' || obj instanceof fabric.Triangle) return 'triangle';
        if (obj.type === 'rect' || obj instanceof fabric.Rect) return 'rect';
        if (obj instanceof fabric.Polygon) {
            // heuristic: number of points
            const pts = obj.points || obj.get('points') || [];
            if (pts.length === 4) return 'diamond';
            if (pts.length === 5) return 'pentagon';
            if (pts.length === 6) return 'hexagon';
            // fallback polygon
            return 'polygon';
        }
        // fallback:
        return obj.type || 'rect';
    }

    fontSelect.addEventListener('change', () => {
        if (!activeObject || currentType !== 'text') return;
        activeObject.set('fontFamily', fontSelect.value);
        canvas.requestRenderAll();
    });
    sizeSelect.addEventListener('change', () => {
        if (!activeObject || currentType !== 'text') return;
        activeObject.set('fontSize', parseInt(sizeSelect.value, 10));
        canvas.requestRenderAll();
    });
    colorInput.addEventListener('input', () => {
        if (!activeObject) return;
        if (currentType === 'text') activeObject.set('fill', colorInput.value);
        else if (currentType === 'shape') activeObject.set('fill', colorInput.value);
        canvas.requestRenderAll();
    });
    boldBtn.addEventListener('click', () => {
        if (!activeObject || currentType !== 'text') return;
        const on = boldBtn.classList.toggle('active');
        activeObject.set('fontWeight', on ? 'bold' : 'normal');
        canvas.requestRenderAll();
    });
    italicBtn.addEventListener('click', () => {
        if (!activeObject || currentType !== 'text') return;
        const on = italicBtn.classList.toggle('active');
        activeObject.set('fontStyle', on ? 'italic' : 'normal');
        canvas.requestRenderAll();
    });
    shapeCurrent.style.cursor = 'pointer';
    shapeCurrent.addEventListener('click', () => {
        if (!shapeGallery) return;
        shapeGallery.style.display = (shapeGallery.style.display === 'block') ? 'none' : 'block';
    });
    alignLeft.addEventListener('click', () => setTextAlign('left'));
    alignCenter.addEventListener('click', () => setTextAlign('center'));
    alignRight.addEventListener('click', () => setTextAlign('right'));

    document.getElementById('tc-clone-shape').onclick = () => cloneBtn.click();
    document.getElementById('tc-delete-shape').onclick = () => deleteBtn.click();
    document.getElementById('tc-delete-image').onclick = () => deleteBtn.click();
    document.getElementById('tc-delete-qr').onclick = () => deleteBtn.click();
    shapeGrid.addEventListener('click', () => {
        shapeGallery.style.display = 'none';
    });
    shapeSelect.addEventListener('change', () => {
        shapeGallery.style.display = 'none';
    });

    function setTextAlign(v) {
        if (!activeObject || currentType !== 'text') return;
        activeObject.set('textAlign', v);
        alignLeft.classList.toggle('active', v === 'left');
        alignCenter.classList.toggle('active', v === 'center');
        alignRight.classList.toggle('active', v === 'right');
        canvas.requestRenderAll();
    }

    cloneBtn.addEventListener('click', () => {
        if (!activeObject) return;
        activeObject.clone(cloned => {
            cloned.set({left: activeObject.left + 16, top: activeObject.top + 16});
            canvas.add(cloned);
            canvas.setActiveObject(cloned);
            canvas.requestRenderAll();
        }, ['left', 'top', 'scaleX', 'scaleY']);
    });
    deleteBtn.addEventListener('click', () => {
        if (!activeObject) return;
        canvas.remove(activeObject);
        hideToolbar();
        canvas.requestRenderAll();
    });

    replaceImageBtn.addEventListener('click', () => {
        imageFileInput.click();
    });
    imageFileInput.addEventListener('change', (e) => {
        const f = e.target.files && e.target.files[0];
        if (!f || !activeObject || activeObject.type !== 'image') return;
        const reader = new FileReader();
        reader.onload = (ev) => {
            fabric.Image.fromURL(ev.target.result, img => {
                img.set({
                    left: activeObject.left,
                    top: activeObject.top,
                    scaleX: activeObject.scaleX || 1,
                    scaleY: activeObject.scaleY || 1,
                    angle: activeObject.angle || 0
                });
                canvas.remove(activeObject);
                canvas.add(img);
                canvas.setActiveObject(img);
                canvas.requestRenderAll();
            });
        };
        reader.readAsDataURL(f);
    });

    fillInput.addEventListener('input', () => {
        if (!activeObject || currentType !== 'shape') return;
        activeObject.set('fill', fillInput.value);
        canvas.requestRenderAll();
    });
    strokeInput.addEventListener('input', () => {
        if (!activeObject || currentType !== 'shape') return;
        activeObject.set('stroke', strokeInput.value);
        canvas.requestRenderAll();
    });
    borderWidthInput.addEventListener('change', () => {
        if (!activeObject || currentType !== 'shape') return;
        activeObject.set('strokeWidth', parseFloat(borderWidthInput.value) || 0);
        canvas.requestRenderAll();
    });

    shapeGrid.addEventListener('click', (ev) => {
        const item = ev.target.closest('.tc-shape-item');
        if (!item || !activeObject || currentType !== 'shape') return;
        const shapeId = item.dataset.shape;
        replaceShapeWith(shapeId, activeObject);
    });

    shapeSelect.addEventListener('change', () => {
        if (!activeObject || currentType !== 'shape') return;
        replaceShapeWith(shapeSelect.value, activeObject);
    });

    function replaceShapeWith(shape, oldObj) {
        const bound = oldObj.getBoundingRect(true, true);
        const w = bound.width, h = bound.height;
        const opts = {
            left: oldObj.left,
            top: oldObj.top,
            angle: oldObj.angle,
            originX: oldObj.originX || 'left',
            originY: oldObj.originY || 'top',
            selectable: true
        };
        let newObj = null;
        const fill = fillInput.value || oldObj.fill || '#e9eef5';
        const stroke = strokeInput.value || oldObj.stroke || '#000';
        const sw = parseFloat(borderWidthInput.value) || (oldObj.strokeWidth || 1);

        if (shape === 'line') {
            newObj = new fabric.Line([opts.left, opts.top, opts.left + 200, opts.top], {
                left: opts.left,
                top: opts.top,
                stroke: stroke,
                strokeWidth: sw
            });
        } else if (shape === 'arrow') {
            const arrowPath = 'M18.3039 5.79815L12.1785 0.595703V6.99818H0.428589V15.0022H12.1785V21.4047L18.3039 16.2023L24.4286 11.0006L18.3039 5.79815Z';
            newObj = new fabric.Path(arrowPath, Object.assign(opts, {
                fill,
                stroke,
                strokeWidth: sw,
                originX: 'center',
                originY: 'center',
                left: opts.left + w / 2,
                top: opts.top + h / 2,
                scaleX: 5,
                scaleY: 3
            }));
        } else if (shape === 'check') {
            const checkPath = 'M8.05342 19.935L0.285645 12.1665L3.92296 8.52919L8.05342 12.6596L20.6476 0.0654297L24.2856 3.70345L8.05342 19.935Z';
            newObj = new fabric.Path(checkPath, Object.assign(opts, {
                fill,
                stroke,
                strokeWidth: sw,
                originX: 'center',
                originY: 'center',
                left: opts.left + w / 2,
                top: opts.top + h / 2,
                scaleX: 5,
                scaleY: 4
            }));
            console.log(w / 25, h / 22);
        } else if (shape === 'heart') {
            const heartPath = 'M12.022 21.4433L1.83571 11.2562C-0.612285 8.80824 -0.611523 4.84035 1.83571 2.39235C4.28295 -0.0556446 8.2516 -0.0548821 10.6996 2.39235L12.0227 3.71548L13.3001 2.43811C15.7481 -0.00988954 19.716 -0.00988954 22.164 2.43811C24.612 4.8861 24.612 8.854 22.164 11.302L12.0227 21.4433H12.022Z';
            newObj = new fabric.Path(heartPath, Object.assign(opts, {
                fill,
                stroke,
                strokeWidth: sw,
                originX: 'center',
                originY: 'center',
                left: opts.left + w / 2,
                top: opts.top + h / 2,
                scaleX: 4.5,
                scaleY: 5
            }));
        } else if (shape === 'rect') {
            newObj = new fabric.Rect(Object.assign(opts, {width: w, height: h, fill, stroke, strokeWidth: sw}));
        } else if (shape === 'circle') {
            const radius = Math.max(w, h) / 2;
            newObj = new fabric.Circle(Object.assign(opts, {
                radius,
                left: oldObj.left,
                top: oldObj.top,
                fill,
                stroke,
                strokeWidth: sw
            }));
        } else if (shape === 'triangle') {
            newObj = new fabric.Triangle(Object.assign(opts, {width: w, height: h, fill, stroke, strokeWidth: sw}));
        } else if (shape === 'diamond') {
            const pts = [
                {x: w / 2, y: 0},
                {x: w, y: h / 2},
                {x: w / 2, y: h},
                {x: 0, y: h / 2}
            ];
            newObj = new fabric.Polygon(
                pts,
                Object.assign(opts, {
                    left: oldObj.left,
                    top: oldObj.top,
                    fill,
                    stroke,
                    strokeWidth: sw
                })
            );
        } else if (shape === 'pentagon' || shape === 'hexagon' || shape === 'star' || shape === 'heart') {
            let pts = [];
            if (shape === 'pentagon') {
                pts = [
                    {x: w * 0.5, y: 0},
                    {x: w, y: h * 0.35},
                    {x: w * 0.78, y: h},
                    {x: w * 0.22, y: h},
                    {x: 0, y: h * 0.35}
                ];
            } else if (shape === 'star') {
                pts = [
                    {x: w * 0.5, y: 0},
                    {x: w * 0.62, y: h * 0.35},
                    {x: w, y: h * 0.38},
                    {x: w * 0.69, y: h * 0.62},
                    {x: w * 0.8, y: h},
                    {x: w * 0.5, y: h * 0.78},
                    {x: w * 0.2, y: h},
                    {x: w * 0.31, y: h * 0.62},
                    {x: 0, y: h * 0.38},
                    {x: w * 0.38, y: h * 0.35}
                ];
            } else if (shape === 'heart') {
                pts = [
                    {x: w * 0.5, y: 0},
                    {x: w * 0.7, y: 0},
                    {x: w, y: h * 0.3},
                    {x: w * 0.8, y: h},
                    {x: w * 0.5, y: h * 0.8},
                    {x: w * 0.2, y: h},
                    {x: 0, y: h * 0.3},
                    {x: w * 0.3, y: 0}
                ];
            } else if (shape === 'hexagon') {
                pts = [
                    {x: w * 0.25, y: 0},
                    {x: w * 0.75, y: 0},
                    {x: w, y: h * 0.5},
                    {x: w * 0.75, y: h},
                    {x: w * 0.25, y: h},
                    {x: 0, y: h * 0.5}
                ];
            }

            newObj = new fabric.Polygon(pts, Object.assign(opts, {fill, stroke, strokeWidth: sw}));
        }
        if (!newObj) newObj = new fabric.Rect(Object.assign(opts, {
            width: w,
            height: h,
            fill,
            stroke,
            strokeWidth: sw
        }));
        canvas.remove(oldObj);
        canvas.add(newObj);
        canvas.setActiveObject(newObj);
        canvas.requestRenderAll();
    }

    function onSelectionCreated(e) {
        const obj = e.target || (e.selected && e.selected[0]);
        if (!obj) {
            hideToolbar();
            return;
        }
        refreshToolbar(obj);
    }

    canvas.on('selection:created', onSelectionCreated);
    canvas.on('selection:updated', onSelectionCreated);
    canvas.on('selection:cleared', () => hideToolbar());

    canvas.on('object:moving', function (e) {
        const obj = e.target;
        const canvasWidth = canvas.getWidth();
        const canvasHeight = canvas.getHeight();

        const objWidth = obj.getScaledWidth();
        const objHeight = obj.getScaledHeight();

        obj.set({
            left: Math.max(0, Math.min(obj.left, canvasWidth - objWidth)),
            top: Math.max(0, Math.min(obj.top, canvasHeight - objHeight))
        });
    });

    canvas.on('object:scaling', function (e) {
        const obj = e.target;
        const canvasWidth = canvas.getWidth();
        const canvasHeight = canvas.getHeight();

        const maxWidth = canvasWidth - obj.left;
        const maxHeight = canvasHeight - obj.top;

        if (obj.getScaledWidth() > maxWidth) {
            obj.set({
                scaleX: maxWidth / obj.width
            });
        }

        if (obj.getScaledHeight() > maxHeight) {
            obj.set({
                scaleY: maxHeight / obj.height
            });
        }
    });
    canvas.on('object:rotating', (e) => {
        const o = e.target;
        if (activeObject && o === activeObject) positionToolbarFor(activeObject);
    });
    canvas.on('object:modified', (e) => {
        const o = e.target;
        if (activeObject && o === activeObject) positionToolbarFor(activeObject);
    });

    canvas.on('mouse:down', function (e) {
        const clicked = e.target;
        if (clicked && clicked.type === 'image') {
            canvas.setActiveObject(clicked);
            refreshToolbar(clicked);
        }
    });
    canvas.on('mouse:dblclick', function (e) {
        const clicked = e.target;
        if (clicked && clicked.type === 'image') {
            imageFileInput.click();
        }
    });

    document.addEventListener('mousedown', (ev) => {
        if (!toolbar.contains(ev.target) && !ev.target.closest('.upper-canvas') && !ev.target.closest('.lower-canvas')) {
            hideToolbar();
        }
    });

    window.TangerineCertificate = window.TangerineCertificate || {};
    window.TangerineCertificate.showPropertyToolbarFor = function (obj) {
        if (!obj) return;
        canvas.setActiveObject(obj);
        refreshToolbar(obj);
    };

    let lastActive = null;
    setInterval(() => {
        const obj = canvas.getActiveObject();
        if (obj !== lastActive) {
            lastActive = obj;
            if (obj) {
                refreshToolbar(obj);
            } else {
                hideToolbar();
            }
        }
    }, 220);

});