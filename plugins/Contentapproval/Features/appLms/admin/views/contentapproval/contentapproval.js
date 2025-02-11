$(document).ready(function() {
    'use strict'

    $(".newboj-table").dataTable({searching: true, paging: true, info: true, sort: false});
    $(".history-table").dataTable({searching: true, paging: true, info: true, sort: false});
    $('.approval-table').dataTable({sort: false, iDisplayLength: 5, responsive: true, lengthChange: false, autoWidth: false, paging: false, info: false});

    $("#course_filter").select2();

    $('#adminSelect').select2({
        dropdownParent: $('#approvalModal'),
        placeholder: 'Select Admin(s)',
        allowClear: true
    });

    $('#approvalModal').on('show.bs.modal', function (event) {
        var button = $(event.relatedTarget);
        var idCourse = button.data('idcourse');
        var idOrg = button.data('idorg');
        var resend = button.data('resend');
        var modal = $(this);
        modal.find('.modal-body #contentapproval_idCourse').val(idCourse);
        modal.find('.modal-body #contentapproval_idOrg').val(idOrg);
        modal.find('.modal-body #contentapproval_resend').val(resend);
    });

    $('#approvalForm').on('submit', function(event) {
        const adminSelect = $('#adminSelect').val(); // Correct the ID selector here
        const errorElement = $('#ierror');
        let isValid = true;

        if (!errorElement.hasClass('hidden')) {
            errorElement.addClass('hidden');
        }

        // Check if the selected value is empty or no admin is selected
        if (adminSelect === null || adminSelect.length === 0) {
            errorElement.text('Please select at least one (1) admin');
            errorElement.removeClass('hidden');
            isValid = false;
        }

        if (!isValid) {
            event.preventDefault(); // Prevent the form submission if validation fails
        }
    });

    $('#contentapproval_select_all').on('click',function(event){
        var checkboxes = document.querySelectorAll('input[type="checkbox"][name="selected_ids[]"]');

        for(var i = 0; i < checkboxes.length; i++){
            checkboxes[i].checked = this.checked;
        }
        toggleButtons();
    });

    const checkboxes = document.querySelectorAll('.content-checkbox');
    const approveBtn = document.querySelector('.approve-btn');
    const rejectBtn = document.querySelector('.reject-btn');

    function toggleButtons() {
        const anyChecked = Array.from(checkboxes).some(checkbox => checkbox.checked);
        approveBtn.disabled = !anyChecked;
        rejectBtn.disabled = !anyChecked;
    }

    checkboxes.forEach(checkbox => {
        checkbox.addEventListener('change', toggleButtons);
    });

});