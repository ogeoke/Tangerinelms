$(function() {
    'use strict'

    $(".reminder-table").dataTable({searching: false, paging: false, info: false, sort: false});

    var daysInput = document.getElementById('idays');
    var hoursInput = document.getElementById('ihours');
    var minutesInput = document.getElementById('iminutes');

    daysInput.addEventListener('input', function () {
        var days = parseInt(this.value, 10);
       if (days < 0 || isNaN(days)) {
            this.value = 0;
        }
    });

    hoursInput.addEventListener('input', function () {
        var hours = parseInt(this.value, 10);
        if (hours > 24) {
            this.value = 24;
        } else if (hours < 0 || isNaN(hours)) {
            this.value = 0;
        }
    });

    minutesInput.addEventListener('input', function () {
        var minutes = parseInt(this.value, 10);
        if (minutes > 59) {
            this.value = 59;
        } else if (minutes < 0 || isNaN(minutes)) {
            this.value = 0;
        }
    });

    let reminders = {
        course_login: "Course Login Reminder",
        course_start: "Course Start Reminder",
        course_end: "Course End Reminder"
    };

    $('#intervalModal').on('show.bs.modal', function (event) {
        var button = $(event.relatedTarget);
        var reminderType = button.data('rtype');
        var intervalId = button.data('intervalid');
        var days = button.data('days');
        var hours = button.data('hours');
        var mins = button.data('mins');
        var modal = $(this);
        console.log(reminderType);
        console.log(reminders[reminderType]);
        modal.find('.modal-body #interval_id').val(intervalId);
        modal.find('.modal-body #ireminder_type').val(reminderType);
        modal.find('.modal-body #remindertype').val(reminders[reminderType]);
        modal.find('.modal-body #idays').val(days);
        modal.find('.modal-body #ihours').val(hours);
        modal.find('.modal-body #iminutes').val(mins);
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
        }

        if (!isValid) {
            event.preventDefault();
        }
    });

});