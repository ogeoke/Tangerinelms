const swalAlert = Swal.mixin({
    customClass: {
        confirmButton: 'btn btn-success btn-confirm ml-2',
        cancelButton: 'btn btn-danger ml-2'
    },
    buttonsStyling: false,
    confirmButtonText: 'OK',
    cancelButtonText: 'Cancel',
    backdrop: true,
    allowOutsideClick: false
})

function getResponse (success) {
    if (success) {
        return 'success'
    } else {
        return 'error'
    }
}