document.addEventListener('DOMContentLoaded', function () {
    document.addEventListener('click', async function (e) {
        const link = e.target.closest('a.certificate-preview-btn');
        if (!link) return;

        e.preventDefault();

        const id = link.getAttribute('data-certificate-id');
        const meta = link.getAttribute('data-meta') || '0'; // read meta from button
        if (!id) return;

        const authenticReq = document.getElementById('authenticRequestInput')?.value || '';

        if (!window.jspdf || !window.fabric) {
            console.error('jsPDF or Fabric.js not loaded');
            Swal.fire({
                icon: 'error',
                title: 'Preview Error',
                text: 'Preview libraries are not loaded. Please refresh the page.',
                customClass: {
                    confirmButton: 'forma-button'
                },
                buttonsStyling: false
            });
            return;
        }

        const {jsPDF} = window.jspdf;

        Swal.fire({
            title: 'Generating preview...',
            text: 'Please wait while we prepare the certificate.',
            allowOutsideClick: false,
            allowEscapeKey: false,
            didOpen: () => {
                Swal.showLoading();
            }
        });

        try {
            const url = 'ajax.adm_server.php?mn=certificate&plf=lms&op=ajax_preview'
                + '&id_certificate=' + encodeURIComponent(id)
                + '&meta=' + encodeURIComponent(meta)
                + '&authentic_request=' + encodeURIComponent(authenticReq);

            const response = await fetch(url, {
                method: 'GET',
                headers: {
                    'X-Requested-With': 'XMLHttpRequest',
                    'Accept': 'application/json'
                }
            });

            if (!response.ok) {
                const text = await response.text();
                throw new Error('Server error: ' + response.status + ' ' + text);
            }

            const data = await response.json();

            if (!data.success) {
                throw new Error(data.message || 'Unable to load certificate data.');
            }

            if(!data.template) {
                throw new Error('Certificate template data is missing.');
            }

            const templateJson = typeof data.template === 'string'
                ? JSON.parse(data.template)
                : data.template;

            const canvasEl = document.createElement('canvas');

            let orientation = 'landscape';
            if (data.orientation === 'P' || data.layout === 'portrait') {
                orientation = 'portrait';
            } else if (data.orientation === 'L' || data.layout === 'landscape') {
                orientation = 'landscape';
            }

            const A4_WIDTH_PX = 842;
            const A4_HEIGHT_PX = 595;

            let pdfWidth = A4_WIDTH_PX;
            let pdfHeight = A4_HEIGHT_PX;

            if (orientation === 'portrait') {
                pdfWidth = A4_HEIGHT_PX;
                pdfHeight = A4_WIDTH_PX;
            }
            const scaleFactor = 2; //94 / 72;

            canvasEl.width = pdfWidth;
            canvasEl.height = pdfHeight;

            const fabricCanvas = new fabric.Canvas(canvasEl, {
                preserveObjectStacking: true,
                selection: false
            });

            fabricCanvas.loadFromJSON(templateJson, function () {
                fabricCanvas.renderAll();

                const imgData = fabricCanvas.toDataURL({
                    format: 'png',
                    quality: 1,
                    multiplier: scaleFactor
                });

                const pdf = new jsPDF({
                    orientation: orientation,
                    unit: 'px',
                    format: [pdfWidth, pdfHeight]
                });

                pdf.addImage(imgData, 'PNG', 0, 0, pdfWidth, pdfHeight);

                const pdfBlob = pdf.output('blob');
                const pdfUrl = URL.createObjectURL(pdfBlob);

                Swal.close();
                window.open(pdfUrl, '_blank');
                setTimeout(() => URL.revokeObjectURL(pdfUrl), 2000);
            });

        } catch (err) {
            Swal.fire({
                icon: 'error',
                title: 'Preview Error',
                text: err.message || 'Failed to generate certificate preview.',
                customClass: {
                    confirmButton: 'forma-button'
                },
                buttonsStyling: false
            });
        }
    });
});
