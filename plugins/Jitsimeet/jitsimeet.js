$(function () {
    // Initialize Select2
    $(".select2").select2();

    // Initialize DataTable
    initializeJitsiMeetTable();

    // Event handler for viewing details in a modal
    $('body').on('click', '.btn-view', function(event) {
        event.preventDefault();
        var action = $(this).attr("href");
        var modal = $('#modal_jitsimeeting');

        $.ajax({
            url: action,
            type: 'GET',
            success: function(data) {
                try {
                    var response = JSON.parse(data);
                    modal.find('#meeting_title').text(response.title);
                    modal.find('#meeting_description').text(response.description);
                    modal.find('#meeting_course').text(response.course);
                    if(response.course == ''){
                        modal.find('#course_row').hide();
                    }else{
                        modal.find('#course_row').show();
                    }
                    modal.find('#meeting_timezone').text(response.timezone);
                    modal.find('#meeting_date').text(response.formated_meeting_date);
                    modal.find('#meeting_time').text(response.meeting_time);
                    modal.find('#meeting_created_by').text(response.created_by_user);
                    modal.find('#meeting_status').html(response.status_label);
                    if (response.status == 'ongoing') {
                        modal.find('#joinbtn').attr('href', response.meeting_link);
                        modal.find('#joinbtn').css('display', '');
                        modal.find('#copybtn').attr('data-url',response.meeting_link);
                        modal.find('#meeting_link').show();
                    } else {
                        modal.find('#joinbtn').attr('href', "#");
                        modal.find('#joinbtn').css('display', 'none');
                        modal.find('#copybtn').attr('data-url',"");
                        modal.find('#meeting_link').hide();
                    }

                    modal.modal('show');
                } catch (e) {
                }
            },
            error: function(request, error) {
            }
        });
    });

    $('body').on('click', '.btn-participant', function(event) {
        event.preventDefault();
        var action = $(this).attr("href");
        var modal = $('#modal_jitsiparticipant');

        var participantsTableBody = modal.find('#participantsTableBody');
        participantsTableBody.empty();

        $.ajax({
            url: action,
            type: 'GET',
            success: function(data) {
                try {
                    var response = JSON.parse(data);
                    if (response.success) {
                        var participants = response.participants;
                        var meetingid ='';
                        if (participants.length > 0) {
                            participants.forEach(function(participant) {
                                meetingid = participant.meeting_id;
                                var row = $('<tr></tr>');
                                row.append($('<td></td>').text(participant.meeting_id));
                                row.append($('<td></td>').text(participant.username));
                                row.append($('<td></td>').text(participant.fullname));
                                row.append($('<td></td>').text(participant.participant_id));
                                row.append($('<td></td>').text(participant.joined_at));
                                row.append($('<td></td>').text(participant.left_at));
                                participantsTableBody.append(row);
                            });
                            modal.find('#exportbtn').attr('href', "index.php?r=lms/jitsimeet/csvexport&meetingid=" + meetingid);
                        } else {
                            var noParticipantsRow = $('<tr></tr>');
                            noParticipantsRow.append($('<td colspan="6" class="text-center"></td>').text('No participants found.'));
                            participantsTableBody.append(noParticipantsRow);
                            modal.find('#exportbtn').attr('href', "#");
                        }
                    } else {
                        var errorRow = $('<tr></tr>');
                        errorRow.append($('<td colspan="5" class="text-center text-danger"></td>').text(response.message || 'Failed to load participants.'));
                        participantsTableBody.append(errorRow);
                        modal.find('#exportbtn').attr('href', "#");
                    }

                    modal.modal('show');
                } catch (e) {
                    var errorRow = $('<tr></tr>');
                    errorRow.append($('<td colspan="5" class="text-center text-danger"></td>').text('Error parsing response.'));
                    participantsTableBody.append(errorRow);
                    modal.find('#exportbtn').attr('href', "#");
                }
            },
            error: function(request, error) {
                var errorRow = $('<tr></tr>');
                errorRow.append($('<td colspan="5" class="text-center text-danger"></td>').text('Error fetching participants.'));
                participantsTableBody.append(errorRow);
                modal.find('#exportbtn').attr('href', "#");
            }
        });
    });


    var confirmDialog = function (modalSelector, message, onConfirm) {
        var fClose = function() {
            modal.modal("hide");
        };
        var modal = $(modalSelector);
        modal.modal("show");
        modal.find("*[data-val=body]").empty().append(message);
        modal.find("*[data-val=yes]").unbind().one('click', onConfirm).one('click', fClose);
        modal.find("*[data-val=no]").unbind().one("click", fClose);
    }

        var delFunc = function(id) {
            confirmDialog("#confirmModal", {{ Lang_translate('_AREYOUSURE', 'standard') }}, function() {
                alert("SIIII!")
            });
        };

        var body = {{ langList | json_encode(constant('JSON_HEX_APOS')) | raw }};

        var columns = [
            {data: 'lang_code', title: '{{ Lang_translate('_LANGUAGE', 'admin_lang') }}', sortable: true},
            {data: 'lang_description', title: '{{ Lang_translate('_DESCRIPTION', 'admin_lang') }}', sortable: true},
            {data: 'lang_direction', title: '{{ Lang_translate('_ORIENTATION', 'admin_lang') }}', sortable: true},
            {data: 'lang_stats', title: '{{ Lang_translate('_STATISTICS', 'admin_lang') }}', sortable: true},
            {data: 'lang_translate', title: '<span class="ico-sprite subs_elem"><span>{{ Lang_translate("_TRANSLATELANG", "admin_lang") }}</span></span>', sortable: true},
            {data: 'lang_diff', title: '<span class="ico-sprite subs_diff"><span>{{ Lang_translate("_DIFF_LANG", "admin_lang") }}</span></span>', sortable: true},
            {data: 'lang_export', title: '<span class="ico-sprite subs_download"><span>{{ Lang_translate("_EXPORT_XML", "admin_lang") }}</span></span>', sortable: true},
            {data: 'lang_mod', title: '<span class="ico-sprite subs_mod"><span>{{ Lang_translate("_MOD", "admin_lang") }}</span></span>', sortable: true},
            {data: 'lang_del', title: '<span class="ico-sprite subs_del"><span>{{ Lang_translate("_DEL", "admin_lang") }}</span></span>', sortable: true}

        ];
        var rows = [];

        body.forEach(function (item, k) {
            link = '<a id="'+item.id+'" href="'+item.lang_translate+'" class="ico-sprite subs_elem" title="{{ Lang_translate("_TRANSLATELANG", "admin_lang") }}"><span></span></a>'
            item.lang_translate = link;
            link = '<a id="'+item.id+'" href="'+item.lang_diff+'" class="ico-sprite subs_diff" title="{{ Lang_translate("_DIFF_LANG", "admin_lang") }}"><span></span></a>'
            item.lang_diff = link;
            link = '<a id="'+item.id+'" href="'+item.lang_export+'" class="ico-sprite subs_download" title="{{ Lang_translate("_EXPORT_XML", "admin_lang") }}"><span></span></a>'
            item.lang_export = link;
            link = '<a id="'+item.id+'" href="'+item.lang_mod+'" class="ico-sprite subs_mod" title="{{ Lang_translate("_MOD", "admin_lang") }}"><span></span></a>'
            item.lang_mod = link;
            link = '<a id="'+item.id+'" href="'+item.lang_del+'" class="ico-sprite subs_del" title="{{ Lang_translate("_DEL", "admin_lang") }}"><span></span></a>'
            item.lang_del = link;

            rows.push(Object.assign({}, item));
        });

        var t = $('#langlist').FormaTable({
            rowId: function (row) {
                return row[0];
            },  // cambia
            scrollX: true,
            processing: true,
            serverSide: false,
            paging: true,
            searching: true,
            columns,
            data: rows,
            dom: 'Bfrtip',
            stateSave: true,
            deferRender: true,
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

function initializeJitsiMeetTable() {
    // Check if DataTable is already initialized and destroy it
    if ($.fn.DataTable.isDataTable('.jitsimeet-table')) {
        $('.jitsimeet-table').DataTable().destroy();
    }

    // Initialize DataTable
    $('.jitsimeet-table').DataTable({
        "sort": false,
        "ordering": false,
        "bLengthChange": false,
        "responsive": true,
    });

     // Check if DataTable is already initialized and destroy it
     if ($.fn.DataTable.isDataTable('.jitsimeet-history-table')) {
        $('.jitsimeet-history-table').DataTable().destroy();
    }

    // Initialize DataTable
    $('.jitsimeet-history-table').DataTable({
        "sort": false,
        "ordering": false,
        "bLengthChange": false,
        "responsive": true,
    });
}

function copyMeetingLink(copybtn, dataAttribute) {
    var meetingLink = copybtn.getAttribute(dataAttribute);

    var copytxt = document.createElement("input");
    copytxt.value = meetingLink;
    document.body.appendChild(copytxt);

    copytxt.select();
    copybtn.setAttribute('disabled', 'disabled');
    if (document.execCommand('copy')) {
        copybtn.innerHTML = 'Link copied to clipboard <i class="fa fa-copy"></i>';
        setTimeout(() => {
            window.getSelection().removeAllRanges();
            copybtn.removeAttribute('disabled');
            copybtn.innerHTML = 'Copy Meeting Link <i class="fa fa-copy"></i>';
            window.scrollTo(0, 0);
        }, 3000)
    }

    document.body.removeChild(copytxt);
}