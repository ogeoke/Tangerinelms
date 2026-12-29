<?php

include \Tangerine365\lib\Tangerine365::inc(_lib_ . '/formatable/include.php');

$certIcon = static function (string $name): string {
    return '<i data-lucide="' . $name . '" aria-hidden="true"></i>';
};
$onegov = useNewUi();
if ($onegov) {
    // 1Gov My Certificates (Gov Knowledge learner design, page 7)
    echo getContentHeader('My Certificates', [['label' => 'Achievements'], ['label' => 'Certificates']], 'View your certificates and download a copy.',
        [['label' => is1Gov() ? 'My Skills' : 'Competences', 'url' => 'index.php?modname=mycompetences&op=mycompetences&sop=unregistercourse', 'class' => 'btn og-btn-link', 'icon' => $certIcon('badge-check')]]);
} else {
    echo '<div class="cert-head"><h1 class="cert-heading">' . Lang::t('_MY_CERTIFICATE', 'certificate') . '</h1><p class="cert-subtitle">' . Lang::t('_CERT_PAGE_SUBTITLE', 'certificate') . '</p></div>';
}

$cert_columns = [
    ['key' => 'on_date', 'label' => Lang::t('_DATE'), 'className' => 'min-cell', 'sortable' => true],
    ['key' => 'code', 'label' => Lang::t('_CODE')],
    ['key' => 'course_name', 'label' => Lang::t('_COURSE', 'certificate')],
    ['key' => 'cert_name', 'label' => Lang::t('_CERTIFICATE_NAME', 'course')],
    ['key' => 'date_complete', 'label' => Lang::t('_CERT_COL_COURSE_COMPLETED', 'certificate')],
    ['key' => 'download', 'label' => Lang::t('_CERT_COL_DOWNLOAD', 'certificate'), 'className' => 'img-cell'],
];

// tabs
$selected_tab = Tangerine365\lib\Get::req('current_tab', DOTY_STRING, 'cert');
// 1Gov: a segmented control; style_override.css styles .nav-tabs.cert-tabs with !important throughout
$tabs_header = '<ul class="' . ($onegov ? 'nav og-cert-tabs' : 'nav nav-tabs cert-tabs') . '" role="tablist">'
    . '<li role="presentation" class="' . ($selected_tab == 'cert' ? 'active' : '') . '"><a href="#cert" aria-controls="cert" role="tab" data-toggle="tab">' . $certIcon('award') . ' <em>' . Lang::t('_CERT_TAB_CERTS', 'certificate') . '</em></a></li>'
    . '<li role="presentation" class="' . ($selected_tab == 'meta' ? 'active' : '') . '"><a href="#meta" aria-controls="meta" role="tab" data-toggle="tab">' . $certIcon('file-text') . ' <em>' . Lang::t('_CERT_TAB_META', 'certificate') . '</em></a></li>'
    . '</ul>';

?>

    <div class="std_block cert-page">
        <?php echo $tabs_header; ?>
        <div class="tab-content">
            <div role="tabpanel" class="tab-pane fade in <?php echo ($selected_tab == 'cert' ? ' active show ' : '');?>" id="cert">
                <div class="cert-card">
                <h2 class="cert-card-title"><?php echo Lang::t('_CERT_TITLE_CERTS', 'certificate'); ?> <span id="cert-count"></span></h2>
                <table class="table display cert-table<?php echo $onegov ? ' og-cert-cards' : ''; ?>" style="width:100%" id="mycertificates">
                  <thead>
                    <tr><?php
                      foreach ($cert_columns as $column) {?>
                        <th scope="col"><b><?php echo $column['label']; ?></b></th><?php
                      }?>
                    </tr>
                  </thead>
                </table>
                </div>
            </div><!-- close tabs -->

            <div role="tabpanel" class="tab-pane fade in <?php echo ($selected_tab == 'meta' ? ' active show ' : '');?>" id="meta">
                    <div class="cert-card">
                    <h2 class="cert-card-title"><?php echo Lang::t('_CERT_TITLE_META', 'certificate'); ?> <span id="meta-count"></span></h2>
                    <table class="table display cert-table<?php echo $onegov ? ' og-cert-cards' : ''; ?>" style="width:100%" id="mymetacertificates">
                    </table>
                    </div>
                    <p class="cert-note"><?php echo Lang::t('_CERT_META_NOTE', 'certificate'); ?></p>
            </div> <!-- close tabs -->
        </div> <!-- close content -->
    </div> <!-- close std_block -->

<script>

// New UI: each certificate row is shown as a card (1gov-pages.css .og-cert-cards). Cells get their column name as a
// label; an empty issue date reads "Not issued yet" and a missing certificate name "Certificate"; dates read
// "7 Aug 2024" (the stored value, with its time, stays in the title). The download stays a button and the PNG and
// sharing actions go into one "More" menu. Data, paging, search and sorting stay with the DataTables feed.
var OG_DATE = /^(\d{4})-(\d{2})-(\d{2})(?:[ T](\d{2}):(\d{2})(?::\d{2})?)?$/;
function ogCertDate(td) {
    var raw = td.textContent.trim(), m = OG_DATE.exec(raw);
    if (!m) { return; }
    var d = new Date(+m[1], +m[2] - 1, +m[3]);
    td.textContent = d.toLocaleDateString(undefined, { day: 'numeric', month: 'short', year: 'numeric' });
    td.title = raw;
}
function ogCertMenu(td) {
    var buttons = td.querySelectorAll('.cert-actions:not(.cert-share) .cert-btn'), share = td.querySelector('.cert-share');
    if (buttons[0]) { buttons[0].classList.add('og-cert-primary'); }
    if (buttons.length < 2 && !share) { return; }
    var more = document.createElement('details');
    more.className = 'og-cert-more';
    more.innerHTML = '<summary class="cert-btn" aria-label="More actions"><i data-lucide="ellipsis" aria-hidden="true"></i> More <i data-lucide="chevron-down" aria-hidden="true"></i></summary><div class="og-cert-more__menu"></div>';
    var menu = more.lastChild;
    [].slice.call(buttons, 1).forEach(function (b) { b.insertAdjacentText('beforeend', ' image'); menu.appendChild(b); }); // "PNG image"
    if (share) {
        if (menu.children.length) { menu.appendChild(document.createElement('hr')); }
        [].slice.call(share.children).forEach(function (b) { menu.appendChild(b); });
        share.remove();
    }
    td.appendChild(more);
}
function ogCertCards(tableSel, nameCol) {
    if (!<?php echo $onegov ? 'true' : 'false'; ?>) { return; }
    var table = document.querySelector(tableSel);
    if (!table) { return; }
    // title and count on one line with the search (moved once; DataTables keeps its handlers)
    var card = table.closest('.cert-card'), title = card && card.querySelector(':scope > .cert-card-title');
    var search = card && card.querySelector('.dataTables_filter, .dt-search');
    if (title && search && !title.parentElement.classList.contains('og-cert-head')) {
        var head = document.createElement('div');
        head.className = 'og-cert-head';
        title.replaceWith(head);
        head.append(title, search);
    }
    var labels = [].map.call(table.querySelectorAll('thead th'), function (th) { return th.textContent.trim(); });
    table.querySelectorAll('tbody tr').forEach(function (tr) {
        var cells = tr.querySelectorAll('td');
        if (cells.length < 2) { return; } // the empty-state row
        cells.forEach(function (td, i) {
            td.setAttribute('data-label', i === 0 ? 'Issued on' : (labels[i] || ''));
            if (i === 0 && td.textContent.trim() === '') { td.textContent = 'Not issued yet'; td.classList.add('is-muted'); }
            if (i === nameCol && td.textContent.trim() === '') { td.textContent = 'Certificate'; }
            else if (i > 0 && i < cells.length - 1 && td.textContent.trim() === '') { td.textContent = '\u2014'; td.classList.add('is-muted'); }
            if (i < cells.length - 1 && !td.classList.contains('is-muted')) { ogCertDate(td); }
            if (i === cells.length - 1) { td.classList.add('og-cert-cards__actions'); ogCertMenu(td); }
        });
    });
}
if (<?php echo $onegov ? 'true' : 'false'; ?>) {
    // one "More" menu open at a time; a click elsewhere or Escape closes it
    document.addEventListener('click', function (e) {
        document.querySelectorAll('.og-cert-more[open]').forEach(function (d) { if (!d.contains(e.target)) { d.open = false; } });
    });
    document.addEventListener('keydown', function (e) {
        if (e.key !== 'Escape') { return; }
        document.querySelectorAll('.og-cert-more[open]').forEach(function (d) { d.open = false; d.querySelector('summary').focus(); });
    });
    // "Copy link" says it worked, then closes the menu
    document.addEventListener('click', function (e) {
        var btn = e.target.closest('.og-cert-more [data-copy]');
        if (!btn) { return; }
        var label = btn.lastChild, text = label.textContent;
        label.textContent = ' Link copied';
        setTimeout(function () { label.textContent = text; var d = btn.closest('details'); if (d) { d.open = false; } }, 1200);
    });
}
$("body").on("click", "#pdf_download", function () {
    $(this).text("<?php echo Lang::t('_DOWNLOAD'); ?>")
});



$(function() {
  var tableId = '#mycertificates';
  var languageObj = {
                    'sInfo' : <?php echo json_encode(Lang::t('_CERT_SHOWING_CERTS', 'certificate')); ?>,
                    'infoEmpty': '',
                    'sSearch': <?php echo json_encode(Lang::t('_CERT_SEARCH_CERTS', 'certificate')); ?>,
                    'searchPlaceholder': <?php echo json_encode(Lang::t('_CERT_SEARCH_CERTS_PLACEHOLDER', 'certificate')); ?>,
                    'sEmptyTable' : <?php echo json_encode($onegov
                        ? '<div class="og-empty og-empty--plain"><span class="og-empty__icon">' . $certIcon('award') . '</span>'
                          . '<p class="og-empty__title">No certificates yet</p>'
                          . '<p class="og-empty__text">Finish a course to earn your first certificate. It will appear here, ready to download.</p>'
                          . '<a class="btn btn-primary" href="index.php?r=lms/mycourses/show&amp;sop=unregistercourse">Go to My Courses ' . $certIcon('arrow-right') . '</a></div>'
                        : Lang::t('_NO_CERT_AVAILABLE', 'certificate') . ' '); ?>
                 }
  var metaLanguageObj = Object.assign({}, languageObj, {
                    'sInfo' : <?php echo json_encode(Lang::t('_CERT_SHOWING_META', 'certificate')); ?>,
                    'sSearch': <?php echo json_encode(Lang::t('_CERT_SEARCH_META', 'certificate')); ?>,
                    'searchPlaceholder': <?php echo json_encode(Lang::t('_CERT_SEARCH_META_PLACEHOLDER', 'certificate')); ?>
                 });


  // New UI: certificate card skeletons until the first page arrives
  var certSkeleton = <?php echo $onegov ? "$(OneGovTheme.certSkeleton(6)).insertBefore(tableId)" : '$()'; ?>;

  $(tableId).FormaTable({
    processing: true,
    serverSide: true,
    scrollX: false,
    autoWidth: false,
    order: [[ 0, "asc" ]],
    ajax: {
      url: 'ajax.server.php?r=mycertificate/getMyCertificates',
      type: "POST",
      complete: function (xhr, status) {
        // New UI: the first page failed (FormaTable hides DataTables errors), so say so in place of the skeleton
        if (status === 'success' || status === 'abort' || !certSkeleton.closest('body').length) { return; }
        var failed = $('<div class="og-catalog-error" role="alert"><p class="og-catalog-error__title">Certificates could not be loaded</p>'
          + '<p class="og-catalog-error__text">Check your connection and try again.</p><button type="button" class="btn btn-default">Retry</button></div>');
        failed.find('button').on('click', function () {
          var loading = $(OneGovTheme.certSkeleton(6));
          certSkeleton.replaceWith(loading);
          certSkeleton = loading;
          $(tableId).DataTable().ajax.reload();
        });
        certSkeleton.replaceWith(failed);
        certSkeleton = failed;
      },
    },
    drawCallback: function () { certSkeleton.remove(); try { var n = $('#mycertificates').DataTable().page.info().recordsTotal; $('#cert-count').text(<?php echo $onegov ? 'String(n)' : "'(' + n + ')'"; ?>); } catch (e) {} ogCertCards('#mycertificates', 3); if (window.lucide) { lucide.createIcons(); } },
    language:languageObj
  });
  ogCertCards('#mycertificates', 3); // title and search move into their row now, so the header does not shift when rows arrive



  var metacert_tb =  $('#mymetacertificates').FormaTable({
       data:  <?php echo $metacertificates; ?>,
       columns:[
       { data: 'id_certificate', title: 'id_certificate', sortable: false, visible: false, searchable: false },
       { data: 'idAssociation', title: 'idAssociation', sortable: false, visible: false, searchable: false },
       { data: 'on_date', title: '<?php echo Lang::t('_DATE'); ?>', sortable: true, visible: true, searchable: false, render: function(data){
           // an empty or zero date, or one that is not a date (or is 1970), is shown as nothing
           if (data && !/^0{4}[-\/]0{2}[-\/]0{2}/.test(data)) {
               var d = new Date(data);
               if (!isNaN(d.getTime()) && d.getFullYear() > 1970) {
                   return <?php echo $onegov ? "d.toLocaleDateString(undefined, { day: 'numeric', month: 'short', year: 'numeric' })" : 'd.toLocaleDateString()'; ?>;
               }
           }
           return '';
       }},
       { data: 'code', title: '<?php echo Lang::t('_CODE'); ?>', sortable: true, visible: true, searchable: false },
       { data: 'name', title: '<?php echo Lang::t('_CERTIFICATE_NAME', 'course'); ?>', sortable: true, visible: true, searchable: true },
       { data: 'course_name', title: '<?php echo Lang::t('_COURSES'); ?>', sortable: true, visible: true, searchable: true, render: function(data){return data.split("|").join("<br>");} },
       { data: 'path_name', title: '<?php echo Lang::t('_CERT_COL_CURRICULA', 'certificate'); ?>', sortable: true, visible: true, searchable: true, render: function(data){return data.split("|").join("<br>");} },
       { data: 'cert_file', title: '<?php echo Lang::t('_CERT_COL_DOWNLOAD', 'certificate'); ?>',
                sortable: false, visible: true, searchable: false, render: function(data, type, row){
                    if(row.on_date){
                        return  `<div class="cert-actions">
                                    <button type="button" class="cert-btn" onclick="download_certificate( <?php echo $this->id_user; ?>, 0, ${row.id_certificate}, 'pdf',  ${row.idAssociation} );">
                                        <i data-lucide="file-text"></i> PDF
                                    </button>
                                    <button type="button" class="cert-btn" onclick="download_certificate( <?php echo $this->id_user; ?>, 0, ${row.id_certificate}, 'png',  ${row.idAssociation} );">
                                        <i data-lucide="image"></i> PNG
                                    </button>
                                </div>`;
                    }else{
                        return `<a class="forma-button" id="pdf_download" title="<?php echo LANG::t('_GENERATE','certificate'); ?>"
                                    href="?r=mycertificate/generateMetaCert&id_certificate=${row.id_certificate}&id_association=${row.idAssociation}&aggCert=1">
                                    <i data-lucide="file-text"></i> <?php echo LANG::t('_GENERATE','certificate'); ?>
                                </a>`;
                    }
       }}
       ],
       drawCallback: function () { try { var n = $('#mymetacertificates').DataTable().page.info().recordsTotal; $('#meta-count').text(<?php echo $onegov ? 'String(n)' : "'(' + n + ')'"; ?>); } catch (e) {} ogCertCards('#mymetacertificates', 2); if (window.lucide) { lucide.createIcons(); } },
       scrollX: false,
       autoWidth: false,
       language:metaLanguageObj


  })


});
// the icons of the buttons are made as the rows are drawn
(function () {
    var page = document.querySelector('.cert-page'), timer = null;
    if (!page || !window.MutationObserver) { return; }
    new MutationObserver(function () {
        clearTimeout(timer);
        timer = setTimeout(function () { if (window.lucide && page.querySelector('i[data-lucide]')) { lucide.createIcons(); } }, 40);
    }).observe(page, { childList: true, subtree: true });
})();

function download_certificate(id_user, id_course, id_certificate, type, id_association = 0) {
    const authenticReq = '<?php echo Util::getSignature(); ?>';

    if (!window.jspdf || !window.fabric) {
        console.error('jsPDF or Fabric.js not loaded');
        Swal.fire({
            icon: 'error',
            title: 'Download Error',
            text: 'Required libraries are not properly loaded. Please refresh the page and try again.',
            customClass: {
                confirmButton: 'forma-button'
            },
            buttonsStyling: false
        });
        return;
    }

    const { jsPDF } = window.jspdf;

    Swal.fire({
        title: 'Generating certificate...',
        text: 'Please wait while we prepare the certificate for download.',
        allowOutsideClick: false,
        allowEscapeKey: false,
        didOpen: () => {
            Swal.showLoading();
        }
    });

    const op = id_association > 0 ? 'downloadmetacert' : 'downloadcert';

    let url = `ajax.adm_server.php?mn=certificate&plf=lms&op=${op}`
        + `&certificate_id=${encodeURIComponent(id_certificate)}`
        + `&user_id=${encodeURIComponent(id_user)}`
        + `&authentic_request=${encodeURIComponent(authenticReq)}`;

    if (id_association > 0) {
        url += `&id_association=${encodeURIComponent(id_association)}`;
    } else {
        url += `&course_id=${encodeURIComponent(id_course)}`;
    }

    fetch(url, {
        method: 'GET',
        headers: {
            'X-Requested-With': 'XMLHttpRequest',
            'Accept': 'application/json'
        }
    })
        .then(response => response.json())
        .then(data => {
            if (!data.success) {
                throw new Error(data.message || data.error || 'Unable to load certificate data.'); // the handler reports its reason in "error"
            }

            // issued before the designer: the saved PDF, as the learner received it (there is no PNG of it)
            if (data.legacy_url) {
                Swal.close();
                window.location.href = data.legacy_url;
                return;
            }

            const templateJson = typeof data.template === 'string' ? JSON.parse(data.template) : data.template;
            const fileExt  = (type === 'pdf') ? 'pdf' : 'png';
            const filename = data.cert_download_name ? data.cert_download_name : 'certificate_'+id_certificate;

            const canvasEl = document.createElement('canvas');
            const orientation = templateJson.orientation;

            const A4_WIDTH_PX = 842;
            const A4_HEIGHT_PX = 595;
            let pdfWidth = A4_WIDTH_PX;
            let pdfHeight = A4_HEIGHT_PX;

            if (orientation === 'portrait') {
                pdfWidth = A4_HEIGHT_PX;
                pdfHeight = A4_WIDTH_PX;
            }

            const scaleFactor = 300 / 72;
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

                // a copy for the server, in the formats it still needs (Certificate storage settings)
                if (window.CertificateStore) {
                    CertificateStore.save({certificate_id: id_certificate, course_id: id_course, user_id: id_user, id_association: id_association}, data.store_formats, imgData, function () {
                        const copy = new jsPDF({orientation: orientation, unit: 'px', format: [pdfWidth, pdfHeight], compress: true});
                        copy.addImage(imgData, 'PNG', 0, 0, pdfWidth, pdfHeight, undefined, 'FAST');
                        return copy.output('blob');
                    }, authenticReq);
                }

                if (type === 'pdf') {
                    const pdf = new jsPDF({
                        orientation: orientation,
                        unit: 'px',
                        format: [pdfWidth, pdfHeight]
                    });

                    pdf.addImage(imgData, 'PNG', 0, 0, pdfWidth, pdfHeight);

                    const pdfBlob = pdf.output('blob');
                    const pdfUrl = URL.createObjectURL(pdfBlob);

                    Swal.close();
                    const link = document.createElement('a');
                    link.href = pdfUrl;
                    link.download = filename + '.' + fileExt;
                    link.click();
                    setTimeout(() => URL.revokeObjectURL(pdfUrl), 2000);

                } else if (type === 'png') {
                    Swal.close();
                    const link = document.createElement('a');
                    link.href = imgData;
                    link.download = filename + '.' + fileExt;
                    link.click();
                }
            });

        })
        .catch(err => {
            console.error(err);
            Swal.fire({
                icon: 'error',
                title: 'Download Error',
                text: err.message || 'Failed to generate certificate.',
                customClass: {
                    confirmButton: 'forma-button'
                },
                buttonsStyling: false
            });
        });
}


</script>
