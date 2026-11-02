// The course list: the reminder bell of a course opens its reminders in a modal (_coursemodal.php).
// The modal loads the course view (course.php) with modal=1. Each save, interval change or delete answers
// with JSON, and the modal then reloads itself. Closing the modal refreshes the list, so the bells show the new state.
$(function () {
    'use strict';

    var $modal = $('#crCourseModal');
    var $body = $('#crCourseModalBody');
    var base = 'ajax.adm_server.php?r=alms/coursereminder/';
    var courseId = 0;
    var changed = false;

    // the reply of the server when it is a short plain text (the same message the redirect showed), otherwise the fallback
    function serverText(xhr, fallback) {
        var text = $.trim(xhr.responseText || '');
        return text !== '' && text.length < 300 && text.indexOf('<') === -1 ? text : fallback;
    }

    function showMessage(text, ok) {
        $('<div class="alert"></div>')
            .addClass(ok ? 'alert-success' : 'alert-danger')
            .text(text)
            .prependTo($body);
    }

    function load(message, ok) {
        $body.html('<p class="cr-help">Loading...</p>');
        $.get(base + 'course&id=' + courseId + '&modal=1')
            .done(function (html) {
                $body.html(html);
                if (message) {
                    showMessage(message, ok);
                }
                if (window.lucide && typeof lucide.createIcons === 'function') {
                    lucide.createIcons();
                }
            })
            .fail(function (xhr) {
                $body.html('');
                showMessage(serverText(xhr, 'Error while loading the reminders of this course'), false);
            });
    }

    function sent(request) {
        changed = true;
        request
            .done(function (res) {
                load(res.message, res.success);
            })
            .fail(function (xhr) {
                showMessage(serverText(xhr, 'Error while processing the requested operation'), false);
            });
    }

    // the interval form: the same check as the interval modal of the other pages
    function validInterval($form) {
        var days = parseInt($form.find('[name=days]').val(), 10) || 0;
        var hours = parseInt($form.find('[name=hours]').val(), 10) || 0;
        var minutes = parseInt($form.find('[name=minutes]').val(), 10) || 0;
        var error = '';

        if (days === 0 && hours === 0 && minutes === 0) {
            error = 'Please enter a valid interval (Days, Hours, or Minutes)';
        } else if (days === 0 && hours === 0 && minutes < 10) {
            error = 'Sorry the minimum allowed minutes is 10';
        }
        $('#cr_interval_error').text(error).prop('hidden', error === '');

        return error === '';
    }

    // the bell that opened the modal is the trigger: Bootstrap passes it as relatedTarget
    $modal.on('show.bs.modal', function (event) {
        var trigger = event.relatedTarget || (event.originalEvent && event.originalEvent.relatedTarget);
        courseId = parseInt($(trigger).attr('data-cr-course'), 10) || 0;
        changed = false;
        load('');
    });

    $modal.on('hidden.bs.modal', function () {
        if (changed && window.DataTable_course_table) {
            window.DataTable_course_table.refresh();
        }
    });

    // the course settings and the interval form are sent in the background
    $modal.on('submit', 'form', function (event) {
        event.preventDefault();
        var $form = $(this);
        var isInterval = $form.attr('action').indexOf('saveinterval') !== -1;

        if (isInterval && !validInterval($form)) {
            return;
        }
        sent($.ajax({ url: $form.attr('action'), method: 'POST', data: $form.serialize(), dataType: 'json' }));
    });

    // Add or Edit opens the interval form with the values of the row
    $modal.on('click', '[data-cr-interval]', function () {
        var $button = $(this);
        var intervalId = $button.attr('data-intervalid') || '';
        var type = $button.attr('data-rtype') || 'course_login';
        var $panel = $('#cr_interval_form');

        $panel.find('[name=interval_id]').val(intervalId);
        $panel.find('[name=ireminder_type]').val(type);
        $('#cr_interval_type').val(type).prop('disabled', intervalId !== '');
        $('#cr_days').val($button.attr('data-days') || 0);
        $('#cr_hours').val($button.attr('data-hours') || 0);
        $('#cr_minutes').val($button.attr('data-mins') || 0);
        $('#cr_interval_title').text(intervalId ? 'Edit interval' : 'Add interval');
        $('#cr_interval_error').prop('hidden', true);
        $panel.prop('hidden', false);
    });

    // a disabled select is not sent, so its value goes to the hidden field
    $modal.on('change', '#cr_interval_type', function () {
        $('#cr_interval_form').find('[name=ireminder_type]').val($(this).val());
    });

    $modal.on('click', '[data-cr-cancel]', function () {
        $('#cr_interval_form').prop('hidden', true);
    });

    $modal.on('click', '.cr-delete', function (event) {
        event.preventDefault();
        if (!window.confirm('Are you sure you want to delete this reminder interval?')) {
            return;
        }
        sent($.ajax({ url: this.href + '&modal=1', dataType: 'json' }));
    });
});
