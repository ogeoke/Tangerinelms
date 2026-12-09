//var list = [];
//var list_cert = [];
var totnum = 0;
var glob_dialog = null;
var successful_printed = [];
var all_ok = true, all_finished = false;

var signature;

var arr_id_users = [];
var arr_id_certificates = [];
var arr_course_id = [];

function push_arr_id_users(elem) {
    
    arr_id_users.push(elem);
    
}

function push_arr_id_certificates(elem) {
    
    arr_id_certificates.push(elem);
    
}

function push_arr_course_id(elem) {
    
    arr_course_id.push(elem);
    
} 

function set_signature(sig){
    
    signature = sig;
    
}          

function send_download(e, args) {
    if (args.type=="total") initializeTotalSelection(true);
    if (args.type=="single") initializeSingleSelection(args.scope, true);
    window.location = '//' + window.location.hostname + window.location.pathname + '?modname=certificate&op=send_zip_certificates&list='+list+'&list_cert='+list_cert+'&id_course='+glob_id_course;
}

function send_print(e, args) {
    YAHOO.util.Connect.asyncRequest('post', ajax_url, {
        success: function(oResponse) {
            var res = YAHOO.lang.JSON.parse(oResponse.responseText);

            glob_dialog = new YAHOO.widget.Dialog('print_popup', {
                width: "600px",
                fixedcenter: true,
                draggable: true,
                modal: true,
                close: false,
                visible: false,
                buttons: [ {id: 'dialog_print_certificate', text: _STOP, handler: handleStopEvent} ]
            });

            glob_dialog.setHeader(res.head);
            glob_dialog.setBody(res.body);

            glob_dialog.render(document.body);
            glob_dialog.show();

            if (args.type=="total") initializeTotalSelection(false, arr_id_certificates.length);
            if (args.type=="single") initializeSingleSelection(args.scope, false);
           // do_printing(list_cert[counter], glob_id_course, list[counter]);
           
            do_printing(arr_id_certificates[counter], arr_course_id[counter], arr_id_users[counter], arr_id_certificates.length);
        }
    }, 'op=getpopup');

}


function initializeTotalSelection(skipDialog, lenght_id_users) {
  
    counter = 0;

    if (skipDialog) {return;}
    if (lenght_id_users <= 0) {
        glob_dialog.destroy();
    } else {
        updateDialogNums(counter, lenght_id_users);
    }
}

function initializeSingleSelection(o, skipDialog) {
    var id = o.id.split('_')[2]; //retrieve user id
    list = [id];

    var id_cert = o.id.split('_')[3]; //retrieve certificate id
    list_cert = [id_cert];

    totnum = 1;
    counter = 0;
    if (skipDialog) {return;}
    updateDialogNums(counter, totnum);
}

//clear popup and adjust table rows and selection
function finalizeSelection() {
    all_finished = true;
    glob_dialog.cfg.queueProperty("buttons", [
		{ text: 'Close', handler: force_reload }
    ]);
    glob_dialog.render();
}

function array_contains(value, arr) {
    for (var i=0; i<arr.length; i++)
        if (arr[i] == value) return true;
    return false;
}

function updateDialogNums(counter, totnum) {
        YAHOO.util.Dom.get('actual_num').innerHTML = counter+'';
        YAHOO.util.Dom.get('total_num').innerHTML = totnum+'';  
}

function handleStopEvent() {
    this.destroy();
    if (all_finished) force_reload();
}

function do_printing(id_certificate, id_course, id_user, totnum)
{
    if (totnum <= 0) return;
    var res_el = YAHOO.util.Dom.get('print_result');
    YAHOO.util.Connect.asyncRequest('post', ajax_url, {
        success: function(oResponse)
        {
            var res, el = document.createElement("p");
            el.innerHTML = counter+')&nbsp;';
            try
            {
                res = YAHOO.lang.JSON.parse(oResponse.responseText);
            }
            catch(e)
            {
                el.className = "red";
                el.innerHTML += _ERROR_PARSE;
                all_ok = false;
                res = {success: false};
            }
            if (res.success)
            {
                el.className = "green";
                el.innerHTML += _SUCCESS;
                successful_printed.push(res.printed);
            }
            else
            {
                el.className = "red";
                el.innerHTML += res.message || "";
                all_ok = false;

                res_el.appendChild(el);
            }
        },
        customevents:
            {
                onComplete: function()
                {
                    var el = YAHOO.util.Dom.get('actual_num');
                    var num = Number(el.innerHTML);
                    el.innerHTML = num--;
                    counter++;
                    var pbar = YAHOO.util.Dom.get('print_progressbar');
                    pbar.style.width = Math.ceil( 100*(counter/totnum) )+'%';
                    updateDialogNums(counter,totnum);

                    if (counter<totnum)
                        do_printing(arr_id_certificates[counter], arr_course_id[counter], arr_id_users[counter], totnum);
                    else
                        finalizeSelection();
                }
            }
    }, 'op=print&id_certificate='+id_certificate+'&id_course='+id_course+'&id_user='+id_user);
}

function force_reload() {
    //window.location.href = reload_url;
    try {
        var tform = document.createElement("FORM");
        tform.method = "POST";
        tform.action = reload_url;

        var authentic_request = document.createElement("INPUT");
        authentic_request.type = "hidden";
        authentic_request.name = "authentic_request";
        //authentic_request.value = YAHOO.util.Dom.get("authentic_request_certificates_emission").value;
        authentic_request.value = signature;
        

        tform.appendChild(authentic_request);


        document.body.appendChild(tform);

        tform.submit();
    } catch(e) { alert(e); }
}

function reload() {
    if (all_ok) {
        force_reload();
    }
}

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
                throw new Error(data.message || data.error || 'Unable to load certificate data.');
            }

            // issued before the designer: the saved PDF, as the learner received it (there is no PNG of it)
            if (data.legacy_url) {
                // only ever to this site: never follow a URL to another origin
                const legacyUrl = new URL(String(data.legacy_url), window.location.href);
                if (legacyUrl.origin !== window.location.origin) {
                    throw new Error('Unable to load certificate data.');
                }
                Swal.close();
                window.location.assign(legacyUrl.pathname + legacyUrl.search);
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
