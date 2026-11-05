$(function() {
    'use strict'

    $(".reminder-table").dataTable({searching: false, paging: false, info: false, sort: false});

    var daysInput = document.getElementById('idays');
    var hoursInput = document.getElementById('ihours');
    var minutesInput = document.getElementById('iminutes');

    daysInput.addEventListener('input', function () {
        var days = parseInt(this.value, 10);
        if(isNaN(days)){
            this.value = '';
        } else if (days < 0) {
            this.value = 1;
        }
    });

    hoursInput.addEventListener('input', function () {
        var hours = parseInt(this.value, 10);
        if(isNaN(hours)){
            this.value = '';
        } else if (hours > 23) {
            this.value = 23;
        } else if (hours < 0) {
            this.value = 23;
        }
    });

    minutesInput.addEventListener('input', function () {
        var minutes = parseInt(this.value, 10);
        if(isNaN(minutes)){
            this.value = '';
        } else if (minutes > 59) {
            this.value = 59;
        } else if (minutes < 0) {
            this.value = 10;
        }
    });

    // the reminder type of the dialog: a drop-down; the hidden field is what is sent (a type cannot be changed when an interval is edited)
    $('#remindertype').on('change', function () {
        $('#ireminder_type').val($(this).val());
    });

    $('#intervalModal').on('show.bs.modal', function (event) {
        var button = $(event.relatedTarget);
        var reminderType = button.data('rtype') || 'course_login';
        var intervalId = button.data('intervalid') || '';
        var days = button.data('days');
        var hours = button.data('hours');
        var mins = button.data('mins');
        var modal = $(this);
        modal.find('.modal-body #interval_id').val(intervalId);
        modal.find('.modal-body #ireminder_type').val(reminderType);
        modal.find('.modal-body #remindertype').val(reminderType).prop('disabled', intervalId !== '');
        modal.find('.modal-body #idays').val(days || 0);
        modal.find('.modal-body #ihours').val(hours || 0);
        modal.find('.modal-body #iminutes').val(mins || 0);
    });

    $('#intervalForm').on('submit', function(event) {
        const days = $('#idays').val().trim();
        const hours = $('#ihours').val().trim();
        const minutes = $('#iminutes').val().trim();
        const errorElement = $('#ierror');
        let isValid = true;

        if (!errorElement.hasClass('hidden')) {
            errorElement.addClass('hidden');
        }

        if ((days === '' || parseInt(days) === 0) &&
            (hours === '' || parseInt(hours) === 0) &&
            (minutes === '' || parseInt(minutes) === 0)) {
            errorElement.text('Please enter a valid interval (Days, Hours, or Minutes)');
            errorElement.removeClass('hidden');
            isValid = false;
        } else if ((days === '' || parseInt(days) === 0) &&
            (hours === '' || parseInt(hours) === 0) &&
            (minutes !== '' && (parseInt(minutes) > 0 && parseInt(minutes) < 10))) {
            errorElement.text('Sorry the minimum allowed minutes is 10');
            errorElement.removeClass('hidden');
            isValid = false;
        }

        if (!isValid) {
            event.preventDefault();
        }
    });

});