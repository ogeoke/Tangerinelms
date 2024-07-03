$(function() {
    'use strict'
    $('.lmslogger-table').dataTable({
        "sort": false,
        "aLengthMenu": [[5, 10, 15, 25, 50, 100 , -1], [5, 10, 15, 25, 50, 100, "All"]],
        "iDisplayLength" : 5,
        "responsive": true, "lengthChange": true, "autoWidth": false,
    });

    $(".select2").select2();

});
