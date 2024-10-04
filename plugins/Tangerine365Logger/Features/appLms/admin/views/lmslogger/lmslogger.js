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
