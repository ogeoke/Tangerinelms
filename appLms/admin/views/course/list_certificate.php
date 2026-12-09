<style>

    thead input {
        width: 100%;
    }


    .custom {
        background-color: yellow;
    }

</style>


<?php

require_once \Tangerine365\lib\Tangerine365::inc(_lms_ . '/lib/lib.subscribe.php');
require_once \Tangerine365\lib\Tangerine365::inc(_lib_ . '/formatable/include.php');

Util::get_js('../addons/jquery/datatables/Buttons-1.5.4/js/buttons.colVis.min.js', true, true);
Util::get_js('../appLms/admin/modules/certificate/certificate.js', true, true);

$vars = 'var ajax_url="ajax.adm_server.php?plf=lms&mn=certificate"; var _CLOSE="' . Lang::t('_CLOSE') . '"; var _STOP="' . Lang::t('_STOP') . '"; '
    . 'var glob_id_certificate = 0, glob_id_course = ' . (int)$id_course . ';'
    . 'var single_list = [' . (isset($downloadables) && count($downloadables) ? '"' . implode('","', $downloadables) . '"' : '') . ']; '
    . 'var reload_url = "' . str_replace('&amp;', '&', (isset(/*$form_url*/ $submit_url) ? /*$form_url*/ $submit_url : '')) . '", '
    . '_ERROR_PARSE = "' . Lang::t('_OPERATION_FAILURE') . '", _SUCCESS = "' . Lang::t('_OPERATION_SUCCESSFUL') . '", '
    . '_AREYOUSURE="' . Lang::t('_AREYOUSURE', 'standard') . '";';
cout('<script type="text/javascript">' . $vars . '</script>', 'page_head');

$back_label = Lang::t('_CERTIFICATE_ASSIGN_STATUS', 'course');

echo getContentHeader($course_name, [
    ['label' => Lang::t('_COURSE', 'course'), 'url' => 'index.php?r=alms/course/show'],
    ['label' => $back_label]
]);

$print_button = '<div>'
    . '<a id="print_selected_button_1" href="javascript:generate_all_certificate();">'
    . Tangerine365\lib\Get::icon('award', Lang::t('_GENERATE_ALL_SELECTED', 'certificate'))
    . Lang::t('_GENERATE_ALL_SELECTED', 'certificate')
    . '</a>'
    . '&nbsp;&nbsp;&nbsp;' .
    '<a id="download_selected_button_1" href="javascript:download_all_certificate();">'
    . Tangerine365\lib\Get::icon('award', Lang::t('_DOWNLOAD_ALL_SELECTED', 'certificate'))
    . Lang::t('_DOWNLOAD_ALL_SELECTED', 'certificate')
    . '</a>'
    . '</div>';

echo $print_button . '<br />';
echo "<div class='container-back'>";
switch ($from) {
    case 'course':
    echo "<a class='forma-button' href='index.php?r=alms/course/certificate&amp;id_course=" . $id_course . "'>" . Lang::t('_BACK', 'standard') . '</a>';
        break;
    case 'manage':
    echo "<aclass='forma-button' href='index.php?modname=certificate&op=report_certificate&of_platform=lms&id_certificate=" . $id_certificate . "'>" . Lang::t('_BACK', 'standard') . '</a>';
        break;
    default:
    echo "<a class='forma-button' href='index.php?r=alms/course/show'>" . Lang::t('_BACK', 'standard') . '</a>';
}

echo '</div>';

?>

<input type='hidden' id='show_search' value='false'>
<input type='hidden' id='sel_all' value='false'>

<div class='std_block'>
    <table id='table_certificate' data-id_course='<?php echo $id_course; ?>'
           data-id_certificate='<?php echo $id_certificate; ?>' class='table table-striped table-bordered'
           style='width:100%'></table>
    <script type="text/javascript">
        $.extend(jQuery.fn.dataTableExt.oSort, {
            "date-euro-pre": function (a) {
                var x;

                if ($.trim(a) !== '') {
                    var frDatea = $.trim(a).split(' ');
                    var frTimea = (undefined != frDatea[1]) ? frDatea[1].split(':') : [00, 00, 00];
                    var frDatea2 = frDatea[0].split('-');
                    x = (frDatea2[2] + frDatea2[1] + frDatea2[0] + frTimea[0] + frTimea[1] + ((undefined != frTimea[2]) ? frTimea[2] : 0)) * 1;
                } else {
                    x = Infinity;
                }

                return x;
            },

            "date-euro-asc": function (a, b) {
                return a - b;
            },

            "date-euro-desc": function (a, b) {
                return b - a;
            }
        });

        var id_course = $('#table_certificate').data('id_course');
        var cert_table = $('#table_certificate').FormaTable({
            margin: '0 auto',
            scrollX: true,
            rowId: function (row) {
                return row.id_user + '-' + row.id_certificate;
            },
            deferRender: true,
            data: <?php echo json_encode($data_certificate); ?>,
            select: {
                style: 'multi',
                all: true
            },
            columns: [{
                data: 'id_user',
                title: 'id_user',
                sortable: false,
                visible: false,
                searchable: false
            },
                {
                    data: 'id_certificate',
                    title: 'id_certificate',
                    sortable: false,
                    visible: false,
                    searchable: false
                },
                {
                    data: 'edition',
                    title: '<?php echo Lang::t('_EDITION', 'standard'); ?>',
                    sortable: true,
                    visible: <?php echo ($course_type == 'classroom') ? 'true' : 'false'; ?>
                },
                {
                    data: 'username',
                    title: '<?php echo Lang::t('_USERNAME', 'standard'); ?>',
                    sortable: true
                },
                {
                    data: 'lastname',
                    title: '<?php echo Lang::t('_LASTNAME', 'standard'); ?>',
                    sortable: true
                },
                {
                    data: 'firstname',
                    title: '<?php echo Lang::t('_NAME', 'standard'); ?>',
                    sortable: true
                },
                <?php
                $hidden_fields_n = 6;
                $hidden_fields_array = [];
                if ($custom_fields && is_countable($custom_fields)) {
                    foreach ($custom_fields as $key => $value) {
                        ++$hidden_fields_n;
                        $hidden_fields_array[] = $hidden_fields_n;
                        echo "{data:'cf_$key', title:'" . sanitizeData($value) . "', sortable:true, visible: false}," . PHP_EOL;
                    }
                }
                ?> {
                    data: 'status',
                    title: '<?php echo Lang::t('_STATUS', 'standard'); ?>',
                    sortable: true,
                    render: function (data, type, row) {

                        switch (data) {
                            case '-2':
                                return '<?php echo Lang::t('_WAITING', 'standard'); ?>'
                            case '-1':
                                return '<?php echo Lang::t('_USER_STATUS_CONFIRMED', 'standard'); ?>'
                            case '0':
                                return '<?php echo Lang::t('_NOT_STARTED', 'standard'); ?>'
                            case '1':
                                return '<?php echo Lang::t('_USER_STATUS_BEGIN', 'standard'); ?>'
                            case '2':
                                return '<?php echo Lang::t('_USER_STATUS_END', 'standard'); ?>'
                            case '3':
                                return '<?php echo Lang::t('_USER_STATUS_SUSPEND', 'standard'); ?>'
                            case '4':
                                return '<?php echo Lang::t('_USER_STATUS_OVERBOOKING', 'standard'); ?>'
                            default:
                                return ''
                        }


                    }
                },
                {
                    data: 'name_certificate',
                    title: '<?php echo Lang::t('_CERTIFICATE_REPORT', 'certificate'); ?>',
                    sortable: true
                },
                {
                    data: 'date_complete',
                    title: '<?php echo Lang::t('_DATE_END', 'standard'); ?>',
                    sortable: true,
                    type: 'date-euro'
                }, // TBD converting to local time
                {
                    data: 'on_date',
                    title: '<?php echo Lang::t('_RELASE_DATE', 'certificate'); ?>',
                    sortable: true,
                    type: 'date-euro'
                }, // TBD converting to local time
                {
                    data: 'cell_down_gen',
                    title: '<?php echo Lang::t('_TITLE_VIEW_CERT', 'certificate'); ?>',
                    sortable: true,
                    searchable: false
                },
                {
                    data: 'cell_del_cert',
                    title: '<?php echo Lang::t('_DEL', 'certificate'); ?>',
                    sortable: false,
                    searchable: false
                }
            ],
            pagingType: 'full_numbers',
            language: {
                'sInfo': '<?php echo Lang::t('_FROM', 'standard'); ?>  _START_  <?php echo Lang::t('_TO', 'standard'); ?> _END_ <?php echo Lang::t('_OF', 'standard'); ?>   _TOTAL_ <?php echo Lang::t('_CERTIFICATE', 'menu'); ?> <?php echo Lang::t('_TOTAL', 'standard'); ?> ',
                'infoEmpty': '',
                'sEmptyTable': '<?php echo Lang::t('_NO_CERTIFICATE_AVAILABLE', 'certificate'); ?> '
            },
            dom: 'Bfrtip',
            stateSave: true,
            buttons: [{
                extend: 'colvis',
                text: '<?php echo Lang::t('_CHANGEPOLICY', 'profile'); ?>',
                columns: '<?php echo implode(',', $hidden_fields_array); ?>',
            },
                {
                    text: '<?php echo Lang::t('_ADVANCED_SEARCH', 'standard'); ?>',
                    action: function (e, dt, node, config) {
                        cert_table.searchBar.show()
                    }
                }


            ]
        })
        cert_table.searchBar.init('#table_certificate');

        $('#table_certificate').on('column-visibility.dt', function (e, settings, column, state) {
            // if adding or remove fields, force redraw
            cert_table.searchBar.redraw()
        });

        $('#table_certificate').on('draw.dt', function () {

            initDialogHref.call({
                elementsFilter: 'a[href*=del_report_certificate]',
                title: '<?php echo Lang::t('_CONFIRM_DELETION'); ?>',
                okButton: '<?php echo Lang::t('_YES', 'standard'); ?>',
                cancelButton: '<?php echo Lang::t('_NO', 'standard'); ?>',
                composeBody: function (o) {
                    if ((o.title).match(':')) return (o.title).replace(/:/, ':<b>') + '<b>'
                    return o.title;
                },
                authentication: '<?php echo Util::getSignature(); ?>'
            })
            cert_table
        });

        function print_certificate(id_user, id_course, id_certificate) {
            var posting = $.get(
                'index.php', {
                    modname: 'certificate',
                    of_platform: 'lms',
                    op: 'print_certificate',
                    certificate_id: id_certificate,
                    course_id: id_course,
                    user_id: id_user
                }
            );
            posting.done(function (responseText) {
                location.reload();
            });
            posting.fail(function () {
                alert("Error generating certificate: " + id_certificate + " - " + id_course + " - " + id_user);
            })
        }

        function generate_all_certificate() {

            if (cert_table.getFlatSelection().length == 0) return

            $.each(cert_table.getFlatSelection(), function (index, value) {

                var this_row = value.split("-");
                push_arr_id_users(this_row[0]);
                push_arr_id_certificates(this_row[1]);
                push_arr_course_id(id_course);

            });


            set_signature('<?php echo Util::getSignature(); ?>');
            send_print(null, {
                scope: null,
                type: "total"
            });


        }

        function buildCertificateFile(id_user, id_course, id_certificate, type, authenticReq) {
            return new Promise((resolve, reject) => {
                if (!window.jspdf || !window.fabric) {
                    return reject(new Error('jsPDF or Fabric.js not loaded'));
                }

                const { jsPDF } = window.jspdf;

                const url = `ajax.adm_server.php?mn=certificate&plf=lms&op=downloadcert`
                    + `&certificate_id=${encodeURIComponent(id_certificate)}`
                    + `&user_id=${encodeURIComponent(id_user)}`
                    + `&course_id=${encodeURIComponent(id_course)}`
                    + `&authentic_request=${encodeURIComponent(authenticReq)}`;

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
                            throw new Error(data.message || data.error || 'Unable to load certificate data.');
                        }

                        // issued before the designer: the saved PDF goes into the download as it is
                        if (data.legacy_url) {
                            return fetch(data.legacy_url, { credentials: 'same-origin' })
                                .then(r => {
                                    if (!r.ok) {
                                        throw new Error('The certificate file was not found.');
                                    }
                                    return r.blob();
                                })
                                .then(blob => resolve({ blob, filename: (data.cert_download_name || 'certificate_' + id_certificate) + '.pdf' }));
                        }

                        const templateJson = typeof data.template === 'string'
                            ? JSON.parse(data.template)
                            : data.template;

                        const orientation = templateJson.orientation || 'landscape';

                        const A4_WIDTH_PX = 842;
                        const A4_HEIGHT_PX = 595;
                        let pdfWidth = A4_WIDTH_PX;
                        let pdfHeight = A4_HEIGHT_PX;

                        if (orientation === 'portrait') {
                            pdfWidth = A4_HEIGHT_PX;
                            pdfHeight = A4_WIDTH_PX;
                        }

                        const scaleFactor = 300 / 72;

                        const canvasEl = document.createElement('canvas');
                        canvasEl.width = pdfWidth;
                        canvasEl.height = pdfHeight;

                        const fabricCanvas = new fabric.Canvas(canvasEl, {
                            preserveObjectStacking: true,
                            selection: false
                        });

                        const fileExt = (type === 'pdf') ? 'pdf' : 'png';
                        const filenameBase = data.cert_download_name
                            ? data.cert_download_name
                            : 'certificate_' + id_certificate;
                        const filename = filenameBase + '.' + fileExt;

                        fabricCanvas.loadFromJSON(templateJson, function () {
                            fabricCanvas.renderAll();

                            const imgData = fabricCanvas.toDataURL({
                                format: 'png',
                                quality: 1,
                                multiplier: scaleFactor
                            });

                            // a copy for the server, in the formats it still needs (Certificate storage settings)
                            if (window.CertificateStore) {
                                CertificateStore.save({certificate_id: id_certificate, course_id: id_course, user_id: id_user, id_association: 0}, data.store_formats, imgData, function () {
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

                                fabricCanvas.dispose();

                                resolve({ blob: pdfBlob, filename });
                            } else {
                                const blob = dataURLtoBlob(imgData);
                                fabricCanvas.dispose();

                                resolve({ blob, filename });
                            }
                        });
                    })
                    .catch(err => {
                        reject(err);
                    });
            });
        }

        function dataURLtoBlob(dataurl) {
            const arr = dataurl.split(',');
            const mimeMatch = arr[0].match(/:(.*?);/);
            const mime = mimeMatch ? mimeMatch[1] : 'image/png';
            const bstr = atob(arr[1]);
            let n = bstr.length;
            const u8arr = new Uint8Array(n);
            while (n--) {
                u8arr[n] = bstr.charCodeAt(n);
            }
            return new Blob([u8arr], { type: mime });
        }

        function download_certificate(id_user, id_course, id_certificate, type) {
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

            Swal.fire({
                title: 'Generating certificate...',
                text: 'Please wait while we prepare the certificate for download.',
                allowOutsideClick: false,
                allowEscapeKey: false,
                didOpen: () => {
                    Swal.showLoading();
                }
            });

            buildCertificateFile(id_user, id_course, id_certificate, type, authenticReq)
                .then(({ blob, filename }) => {
                    Swal.close();
                    saveAs(blob, filename);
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

        async function download_all_certificate(type) {
            const authenticReq = '<?php echo Util::getSignature(); ?>';

            const selections = cert_table.getFlatSelection();
            if (!selections || !selections.length) {
                return;
            }

            const jobs = [];
            $.each(selections, function (index, value) {
                const parts = value.split('-');
                const id_user = parts[0];
                const id_certificate = parts[1];
                jobs.push({ id_user, id_certificate, id_course });
            });

            if (!jobs.length) {
                return;
            }

            Swal.fire({
                title: 'Generating certificates...',
                text: 'Please wait while we prepare the ZIP file.',
                allowOutsideClick: false,
                allowEscapeKey: false,
                didOpen: () => {
                    Swal.showLoading();
                }
            });

            try {
                const zip = new JSZip();

                const promises = jobs.map(job =>
                    buildCertificateFile(
                        job.id_user,
                        job.id_course,
                        job.id_certificate,
                        type,
                        authenticReq
                    )
                );

                const results = await Promise.all(promises);

                results.forEach(result => {
                    zip.file(result.filename, result.blob);
                });

                const zipBlob = await zip.generateAsync({ type: 'blob' });

                Swal.close();

                const now = new Date();
                const ts = now.getFullYear().toString()
                    + String(now.getMonth() + 1).padStart(2, '0')
                    + String(now.getDate()).padStart(2, '0')
                    + String(now.getHours()).padStart(2, '0')
                    + String(now.getMinutes()).padStart(2, '0')
                    + String(now.getSeconds()).padStart(2, '0');

                const zipName = `${ts}_certs.zip`;
                saveAs(zipBlob, zipName);

            } catch (err) {
                console.error(err);
                Swal.fire({
                    icon: 'error',
                    title: 'Download Error',
                    text: err.message || 'Failed to generate certificates ZIP.',
                    customClass: {
                        confirmButton: 'forma-button'
                    },
                    buttonsStyling: false
                });
            }
        }

    </script>

<?php

require_once _base_ . '/lib/lib.dialog.php';
setupHrefDialogBox('a[href*=del_report_certificate]', Lang::t('_CONFIRM_DELETION', 'iotask'), Lang::t('_YES', 'standard'), Lang::t('_NO', 'standard'));

echo $print_button . '<br />';

echo '</div>';

?>