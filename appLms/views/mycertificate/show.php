<?php

include \Tangerine365\lib\Tangerine365::inc(_lib_ . '/formatable/include.php');

echo getTitleArea(Lang::t('_MY_CERTIFICATE', 'certificate'));

$cert_columns = [
    ['key' => 'on_date', 'label' => Lang::t('_DATE'), 'className' => 'min-cell', 'sortable' => true],
    ['key' => 'code', 'label' => Lang::t('_CODE')],
    ['key' => 'course_name', 'label' => Lang::t('_COURSE', 'certificate')],
    ['key' => 'cert_name', 'label' => Lang::t('_CERTIFICATE_NAME', 'course')],
    ['key' => 'date_complete', 'label' => Lang::t('_DATE_COMPLETE', 'certificate')],
    ['key' => 'download', 'label' => Lang::t('_TAKE_A_COPY', 'certificate'), 'className' => 'img-cell'],
];

// tabs
$selected_tab = Tangerine365\lib\Get::req('current_tab', DOTY_STRING, 'cert');
$tabs_header = '<ul class="nav nav-tabs" role="tablist">
                    <li role="presentation" class="active" ' . ($selected_tab == 'cert' ? ' class="selected"' : '') . '>
                        <a href="#cert" aria-controls="cert" role="tab" data-toggle="tab"><em>' . Lang::t('_CERTIFICATE', 'menu') . '</em>
                        </a>
                    </li>
                    <li role="presentation" ' . ($selected_tab == 'meta' ? ' class="selected"' : '') . '>
                        <a href="#meta" aria-controls="meta" role="tab" data-toggle="tab"><em>' . Lang::t('_TITLE_META_CERTIFICATE', 'certificate') . '</em>
                        </a>
                    </li>
               </ul>';

?>

    <div class="std_block">
        <?php echo $tabs_header; ?>
        <div class="tab-content">
            <div role="tabpanel" class="tab-pane fade in <?php echo ($selected_tab == 'cert' ? ' active show ' : '');?>" id="cert">
                <table class="table table-striped table-bordered display" style="width:100%" id="mycertificates">
                  <thead>
                    <tr><?php
                      foreach ($cert_columns as $column) {?>
                        <th scope="col"><b><?php echo $column['label']; ?></b></th><?php
                      }?>
                    </tr>
                  </thead>
                </table>
            </div><!-- close tabs -->

            <div role="tabpanel" class="tab-pane fade in <?php echo ($selected_tab == 'meta' ? ' active show ' : '');?>" id="meta">
                    <table class="table table-striped table-bordered display" style="width:100%" id="mymetacertificates">
                    </table>
            </div> <!-- close tabs -->
        </div> <!-- close content -->
    </div> <!-- close std_block -->

<script>

$("body").on("click", "#pdf_download", function () {
    $(this).text("<?php echo Lang::t('_DOWNLOAD'); ?>")
});



$(function() {
  var tableId = '#mycertificates';
  var languageObj = {
                    'sInfo' :"<?php echo Lang::t('_FROM'); ?> _START_  <?php echo Lang::t('_TO'); ?> _END_ <?php echo Lang::t('_OF'); ?>   _TOTAL_ ",
                    'infoEmpty': '',
                    'sEmptyTable' : '<?php echo Lang::t('_NO_CERT_AVAILABLE', 'certificate'); ?> '
                 }


  $(tableId).FormaTable({
    processing: true,
    serverSide: true,
    scrollX: true,
    order: [[ 0, "asc" ]],
    ajax: {
      url: 'ajax.server.php?r=mycertificate/getMyCertificates',
      type: "POST",
      complete: function(json) {},
    },
    language:languageObj
  });



  var metacert_tb =  $('#mymetacertificates').FormaTable({
       data:  <?php echo $metacertificates; ?>,
       columns:[
       { data: 'id_certificate', title: 'id_certificate', sortable: false, visible: false, searchable: false },
       { data: 'idAssociation', title: 'idAssociation', sortable: false, visible: false, searchable: false },
       { data: 'on_date', title: '<?php echo Lang::t('_DATE'); ?>', sortable: true, visible: true, searchable: false, render: function(data){
           if (data !=  '' && data != '0000/00/00') {
               d = new Date(data)
               return d.toLocaleDateString()
           }
           return '';
       }},
       { data: 'code', title: '<?php echo Lang::t('_CODE'); ?>', sortable: true, visible: true, searchable: false },
       { data: 'name', title: '<?php echo Lang::t('_CERTIFICATE_NAME', 'course'); ?>', sortable: true, visible: true, searchable: true },
       { data: 'course_name', title: '<?php echo Lang::t('_COURSES'); ?>', sortable: true, visible: true, searchable: true, render: function(data){return data.split("|").join("<br>");} },
       { data: 'path_name', title: '<?php echo Lang::t('_COURSEPATH'); ?>', sortable: true, visible: true, searchable: true, render: function(data){return data.split("|").join("<br>");} },
       { data: 'cert_file', title: '<?php echo Lang::t('_TAKE_A_COPY', 'certificate'); ?>',
                sortable: false, visible: true, searchable: false, render: function(data, type, row){
                    if(row.on_date){
                        return  `<div class="btn-group mb-5">
                                    <button type="button" class="waves-effect waves-light btn forma-button" onclick="download_certificate( <?php echo $this->id_user; ?>, 0, ${row.id_certificate}, 'pdf',  ${row.idAssociation} );">
                                        <i data-lucide="file-text"></i> PDF
                                    </button>
                                    <button type="button" class="waves-effect waves-light btn forma-button" onclick="download_certificate( <?php echo $this->id_user; ?>, 0, ${row.id_certificate}, 'png',  ${row.idAssociation} );">
                                        <i data-lucide="file-image"></i> PNG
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
       language:languageObj


  })


});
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
                throw new Error(data.message || 'Unable to load certificate data.');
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
