$(function () {
    'use strict'
    $('.support-table').dataTable({
        "sort": false,
        "responsive": false,
        "lengthChange": false,
        "paging": false,
        "info": false,
        "searching": false
    });

    $('.support-categories-table').dataTable({"iDisplayLength" : 25});

    $(".select2").select2();

    let readMore = document.querySelectorAll('.readmores')
    readMore.forEach((element, index) => {
        if (element.clientHeight <= 200) {
            element.children[0].classList.add('end')
        } else {
            element.children[0].classList.add('readMore')
        }
    })

    $(`.readMore`).showMore({
        minheight: 160,
        buttontxtmore: 'Read More',
        buttontxtless: 'Read Less',
        buttoncss: 'showmore-button forma-button forma-button-v1 mt-3',
        animationSpeed: 0.5
    });

    $('#categoryModal').on('show.bs.modal', function (event) {
        var button = $(event.relatedTarget);
        var category_id = button.data('catid');
        var category_name = button.data('catname');
        var sla = button.data('sla');
        var priority = button.data('priority');
        var title = button.data('title') ?? 'Edit Category';

        var modal = $(this);
        modal.find('input, select').not('#authentic_request_create_category_form').val('');
        modal.find('.modal-content #categoryModalTitle').text(title);
        modal.find('.modal-body #icategory_id').val(category_id);
        modal.find('.modal-body #icategory_name').val(category_name);
        modal.find('.modal-body #isla').val(sla);
        modal.find('.modal-body #ipriority').val(priority).change();
    });

    $('#supportEmailModal').on('show.bs.modal', function (event) {
        var button = $(event.relatedTarget);
        var email_id = button.data('id');
        var email = button.data('email');
        var title = button.data('title') ?? 'Edit Support Email';

        var modal = $(this);
        modal.find('input, select').not('#authentic_request_create_support_email_form').val('');
        modal.find('.modal-content #supportEmailModalTitle').text(title);
        modal.find('.modal-body #iemail_id').val(email_id);
        modal.find('.modal-body #iemail').val(email);
    });

});

document.addEventListener('DOMContentLoaded', () => {
    const fileList = document.getElementById('file-list');
    const addFileBtn = document.getElementById('add-attachment-btn');
    if (addFileBtn) {
        addFileBtn.addEventListener('click', () => {
            const fileGroup = document.createElement('div');
            fileGroup.className = 'd-flex align-items-center mb-2';

            const fileInput = document.createElement('input');
            fileInput.type = 'file';
            fileInput.className = 'fileupload form-control ticket-attachment';
            fileInput.name = 'attachment[]';
            fileInput.accept =".jpeg,.jpg,.png,.pdf";

            const removeBtn = document.createElement('button');
            removeBtn.type = 'button';
            removeBtn.className = 'filter forma-button__action forma-delete ms-2';
            removeBtn.textContent = 'Remove';

            removeBtn.addEventListener('click', () => {
                fileGroup.remove();
            });

            fileInput.addEventListener('change', function(event) {
                const allowedExtensions = ['jpeg', 'jpg', 'png', 'pdf'];
                const files = event.target.files;

                for (let i = 0; i < files.length; i++) {
                    let fileExtension = files[i].name.split('.').pop().toLowerCase();
                    if (!allowedExtensions.includes(fileExtension)) {
                        alert('Invalid file type: ' + files[i].name + '. Allowed types: JPEG, JPG, PNG, PDF.');
                        event.target.value = '';
                        break;
                    }
                }
            });

            fileGroup.appendChild(fileInput);
            fileGroup.appendChild(removeBtn);
            fileList.appendChild(fileGroup);
        });
    }

    document.querySelectorAll('.ticket-attachment').forEach(input => {
        input.addEventListener('change', function(event) {
            const allowedExtensions = ['jpeg', 'jpg', 'png', 'pdf'];
            const files = event.target.files;

            for (let i = 0; i < files.length; i++) {
                let fileExtension = files[i].name.split('.').pop().toLowerCase();
                if (!allowedExtensions.includes(fileExtension)) {
                    alert('Invalid file type: ' + files[i].name + '. Allowed types: JPEG, JPG, PNG, PDF.');
                    event.target.value = '';
                    break;
                }
            }
        });
    });
});

function deleteCategory(element) {
    if (confirm('Are you sure you want to delete this category?')) {
        var form = $(element).closest('form');
        form.submit();
    }
}

function deleteEmail(element) {
    if (confirm('Are you sure you want to delete this email?')) {
        var form = $(element).closest('form');
        form.submit();
    }
}
