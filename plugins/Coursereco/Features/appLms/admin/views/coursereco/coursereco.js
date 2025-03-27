$(function() {
    'use strict';

    $('.lms-table').DataTable({
        "sort": false,
        "iDisplayLength": 5,
        "responsive": true,
        "lengthChange": false,
        "autoWidth": false,
        "paging": false,
        "info": false,
        "language": {
            "emptyTable": "No recommendations found"
        },
        "dom": '<"d-flex justify-content-between mb-3"fB>t',
        "buttons": [
            {
                text: 'Add Recommendation',
                className: 'forma-button',
                action: function () {
                     window.location.href = 'index.php?r=alms/coursereco/recommend';
                }
            },
            {
                text: 'Delete Selected',
                className: 'forma-button__action forma-delete',
                attr: { id: 'deleteSelectedBtn', style: 'display: none;' },
                action: function () {
                    if (confirm('Are you sure you want to delete selected recommendations?')) {
                        $('#bulkDeleteForm').submit();
                    }
                }
            }
        ]
    });

    let selectAll = $('#selectAll');
    let checkboxes = $('.delete-checkbox');
    let deleteButton = $('#deleteSelectedBtn');

    function updateDeleteButtonVisibility() {
        let anyChecked = checkboxes.is(':checked');
        deleteButton.toggle(anyChecked);
    }

    selectAll.on('click', function() {
        checkboxes.prop('checked', this.checked);
        updateDeleteButtonVisibility();
    });

    checkboxes.on('change', function() {
        selectAll.prop('checked', checkboxes.length === $('.delete-checkbox:checked').length);
        updateDeleteButtonVisibility();
    });

});



function fetchEmail(id) {
    const modal = $("#mailPreviewModal");
    showLoadingModal('Loading email log.... please wait...');

    fetch('ajax.adm_server.php?r=alms/emaillogger/getLog', {
        method: 'POST',
        headers: {
            'Content-Type': 'application/json',
        },
        body: JSON.stringify({ logid: id }),
    })
        .then(response => response.json())
        .then(resp => {
            if (resp.success) { // Use 'resp' instead of 'data'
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
            console.error("Error fetching email log:", error);
            modal.find(".modal-body").html(`<p>Error: Something went wrong while fetching the email log.</p>`);
            hideLoadingModal();
        });
}
