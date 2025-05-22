$(function() {
    'use strict'
    $('.lmslogger-table').dataTable({
        "sort": false,
        "iDisplayLength" : 5,
        "responsive": true,
        "lengthChange": false,
        "autoWidth": false,
        "paging": false,
        "info": false
    });

    $(".select2").select2();

});

function fetchEmail(id) {
    const modal = $("#mailPreviewModal");
    showLoadingModal('Loading email log.... please wait...');

    fetch('ajax.adm_server.php?r=alms/emailqueue/getqueue', {
        method: 'POST',
        headers: {
            'Content-Type': 'application/json',
        },
        body: JSON.stringify({ logid: id }),
    })
        .then(response => response.json())
        .then(resp => {
            if (resp.success) {
                const data = resp?.data || {};
                modal.find(".modal-body").html(`
                    <div>
                        <strong>Recipient:</strong> ${data.recipient}<br>
                        <strong>Subject:</strong> ${data.subject}<br>
                        <hr>
                        <div class="maillog-body">${data.body}</div>
                    </div>
                `);
            } else {
                modal.find(".modal-body").html(`<p>Error: Unable to load email details.</p>`);
            }
            hideLoadingModal();
            modal.modal('show');

        })
        .catch(error => {
            modal.find(".modal-body").html(`<p>Error: Something went wrong while fetching the email log.</p>`);
            hideLoadingModal();
        });
}
