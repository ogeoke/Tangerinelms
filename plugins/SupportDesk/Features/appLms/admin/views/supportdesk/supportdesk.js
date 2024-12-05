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
            fileInput.className = 'fileupload form-control';
            fileInput.name = 'attachment[]';

            const removeBtn = document.createElement('button');
            removeBtn.type = 'button';
            removeBtn.className = 'filter forma-button__action forma-delete ms-2';
            removeBtn.textContent = 'Remove';

            removeBtn.addEventListener('click', () => {
                fileGroup.remove();
            });

            fileGroup.appendChild(fileInput);
            fileGroup.appendChild(removeBtn);
            fileList.appendChild(fileGroup);
        });
    }
});

function deleteCategory(element) {
    if (confirm('Are you sure you want to delete this category?')) {
        var form = $(element).closest('form');
        form.submit();
    }
}
