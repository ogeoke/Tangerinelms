$(function () {
    'use strict';

    const table = $('.lms-table').DataTable({
        ordering: true,
        columnDefs: [
            { targets: [0, 1, -1], orderable: false }
        ],
        pageLength: 25,
        responsive: true,
        lengthChange: false,
        autoWidth: false,
        paging: false,
        info: false,
        language: {
            emptyTable: "No code found"
        },
        dom: '<"d-flex justify-content-between mb-3"fB>t',
        buttons: [
            {
                text: 'Generate Code',
                className: 'forma-button',
                attr: {
                    'data-toggle': 'modal',
                    'data-target': '#singleCodeModal'
                }
            },
            {
                text: 'Bulk Code Generation',
                className: 'forma-button',
                attr: {
                    'data-toggle': 'modal',
                    'data-target': '#bulkCodeModal'
                }
            },
            {
                text: 'Export Codes(csv)',
                className: 'forma-button',
                action: function () {
                     window.location.href = 'index.php?r=alms/regcodeman/exportcsv';
                }
            },
            {
                text: 'Resend Code',
                className: 'forma-button',
                attr: {
                    id: 'resendCodeBtn',
                    style: 'display: none;'
                },
                action: function () {
                    if (confirm('Are you sure you want to resend code to selected user emails?')) {
                        $('#form_action').val('resend_code');
                        $('#regcodemanform').submit();
                    }
                }
            },
            {
                text: 'Delete Selected',
                className: 'forma-button__action forma-delete',
                attr: {
                    id: 'deleteSelectedBtn',
                    style: 'display: none;'
                },
                action: function () {
                    if (confirm('Are you sure you want to delete selected code?')) {
                        $('#form_action').val('delete_selected');
                        $('#regcodemanform').submit();
                    }
                }
            }
        ]
    });

    const selectAll = $('#selectAll');
    const checkboxes = $('.delete-checkbox');
    const deleteButton = $('#deleteSelectedBtn');
    const resendCodeBtn = $('#resendCodeBtn');

    function updateButtonVisibility() {
        const anyChecked = checkboxes.is(':checked');
        deleteButton.toggle(anyChecked);
        resendCodeBtn.toggle(anyChecked);
    }

    selectAll.on('click', function () {
        checkboxes.prop('checked', this.checked);
        updateButtonVisibility();
    });

    checkboxes.on('change', function () {
        const allChecked = checkboxes.length === $('.delete-checkbox:checked').length;
        selectAll.prop('checked', allChecked);
        updateButtonVisibility();
    });
});
