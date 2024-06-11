$(function () {
    //Initialize Select2 Elements
    $(".select2").select2();
    $('.jitsimeet-table').dataTable({
        "sort": false,
        "ordering": false,
        "bLengthChange": false,
        "responsive" : true,
    });

    $('#jitsimeet-table').on('click', '.btn-view', function() {
        var meetingid = $(this).attr("data-id");
        var action = $(this).attr('data-href');
        var modal = $('#modal_jitsimeeting');

        $.ajax({
            url: action,
            type: 'GET',
            data: {'meetingid': meetingid},
            success: function(data) {
                console.log(data);
                try {
                    var response = JSON.parse(data);
                    modal.find('#meeting_title').text(response.title);
                    modal.find('#meeting_description').text(response.description);
                    modal.find('#meeting_course').text(response.course);
                    modal.find('#meeting_timezone').text(response.timezone);
                    modal.find('#meeting_date').text(response.formated_meeting_date);
                    modal.find('#meeting_time').text(response.meeting_time);
                    modal.find('#meeting_created_by').text(response.created_by_user);
                    modal.find('#meeting_status').html(response.status_label);
                    modal.find('#joinbtn').attr('href', "index.php?r=lms/jitsimeet/meet&id=" + response.meeting_id);
                    modal.modal('show');
                } catch (e) {
                    console.log(e);
                }
            },
            error: function(request, error) {
                console.log(error);
            }
        });
    });
});

function deleteMeeting(buttonElement) {
    // Prevent the default link behavior
    event.preventDefault();

    Swal.fire({
        title: 'Are you sure you want to delete this meeting?',
        text: 'You won\'t be able to revert this!',
        icon: 'warning',
        showCancelButton: true,
        confirmButtonColor: '#3085d6',
        cancelButtonColor: '#d33',
        confirmButtonText: 'Yes, delete it!'
    }).then((result) => {
        if (result.isConfirmed) {
            window.location.href = buttonElement.getAttribute('href');
        }
    });

    return false;
}