$(document).ready(function() {
    let selectedFiles = [];
    let updatingFiles = false;

    $('#_HELPDESK').click(function() {
        $('#_HELPDESK').attr('href', '#');
        $('#send_request').hide();
        $("#disclaimer").prop("checked", false);
        $('#modal_helpdesk').modal('show');
    });

    if (window.helpdeskModalActive) {
        return;
    }

    $('#modal_helpdesk').on('hide.bs.modal', function () {
        clearForm();
        selectedFiles = [];
        updateFileInputAndPreview();
    });

    $("#disclaimer").change(function() {
        if ($("#disclaimer").is(":checked")) {
            $("#send_request").show();
        } else {
            $("#send_request").hide();
        }
    });

    $("#contact").submit(function() { return false; });

    // Screenshots input changed
    $('#screenshots').on('change', function(e) {
        if (updatingFiles) return;
        const files = Array.from(e.target.files);
        
        files.forEach(file => {
            if (file.type.startsWith('image/')) {
                const isDuplicate = selectedFiles.some(f => f.name === file.name && f.size === file.size);
                if (!isDuplicate) {
                    selectedFiles.push(file);
                }
            }
        });
        
        updateFileInputAndPreview();
    });

    function updateFileInputAndPreview() {
        const dt = new DataTransfer();
        const previewContainer = $('#screenshots-preview');
        const countSpan = $('#screenshots-count');
        
        if (previewContainer.length === 0) return;
        previewContainer.empty();
        
        selectedFiles.forEach((file, index) => {
            dt.items.add(file);
            
            const reader = new FileReader();
            reader.onload = function(e) {
                const previewItem = $(`
                    <div class="position-relative" style="width: 80px; height: 80px; border: 1px solid #ddd; border-radius: 4px; overflow: hidden; background: #f8f9fa; display: inline-block;">
                        <img src="${e.target.result}" style="width: 100%; height: 100%; object-fit: cover;" alt="Preview">
                        <button type="button" class="btn btn-danger btn-sm rounded-circle position-absolute" style="top: 2px; right: 2px; width: 18px; height: 18px; padding: 0; font-size: 10px; line-height: 1; display: flex; align-items: center; justify-content: center; opacity: 0.8; z-index: 10; border: none;" data-index="${index}">&times;</button>
                    </div>
                `);
                
                previewItem.find('button').on('click', function() {
                    const idxToRemove = parseInt($(this).data('index'), 10);
                    selectedFiles.splice(idxToRemove, 1);
                    updateFileInputAndPreview();
                });
                
                previewContainer.append(previewItem);
            };
            reader.readAsDataURL(file);
        });
        
        const fileInput = document.getElementById('screenshots');
        if (fileInput) {
            updatingFiles = true;
            fileInput.files = dt.files;
            updatingFiles = false;
        }
        
        if (countSpan.length > 0) {
            if (selectedFiles.length === 0) {
                countSpan.text('No images selected');
            } else if (selectedFiles.length === 1) {
                countSpan.text('1 image selected');
            } else {
                countSpan.text(`${selectedFiles.length} images selected`);
            }
        }
    }

    $("#send_request").on("click", function(){
        var emailval  = $("#email").val();
        var msgval    = $("#msg").val();
        var msglen    = msgval.length;
        var oggettoval    = $("#oggetto").val();
        var oggettolen    = oggettoval.length;
        var mailvalid = validateEmail(emailval);

        var loadingDiv = $("#loading_div");

        var sendtoval  = $("#sendto").val();
        var sendtovalid = validateEmail(sendtoval);

        mailvalid ? $("#email").removeClass("error") : $("#email").addClass("error");
        msglen >= 4 ? $("#msg").removeClass("error") : $("#msg").addClass("error");
        oggettolen >= 1 ? $("#oggetto").removeClass("error") : $("#oggetto").addClass("error");

        oggettolen < 1 ?  $('#div_err_obj').html(window.frontend.config.lang.translations.customer_help._OBJ_MISSING) : $('#div_err_obj').html("");
        oggettolen < 1 ?  $('#div_err_obj').addClass("alert alert-danger") : $('#div_err_obj').removeClass("alert alert-danger");

        msglen < 4    ?  $('#div_err_msg').html(window.frontend.config.lang.translations.customer_help._MSG_MISSING) : $('#div_err_msg').html("");
        msglen < 4    ?  $('#div_err_msg').addClass("alert alert-danger") : $('#div_err_msg').removeClass("alert alert-danger");

        if(mailvalid == true && msglen >= 4 && oggettolen >= 1 && sendtovalid == true) {
            loadingDiv.removeClass('hidden');
            $("#send_request").hide();

            var screen_size = getScreenSize();
            var resolutionStr = 'width: '+screen_size.width+' height: '+screen_size.height;
            document.getElementById('help_req_resolution').value = resolutionStr;

            var formData = new FormData(document.getElementById('contact'));
            formData.set('help_req_resolution', resolutionStr);

            $.ajax({
                type: 'POST',
                url: 'ajax.server.php?r=helpdesk/show',
                data: formData,
                cache: false,
                contentType: false,
                processData: false ,
                success: function(data) {
                    loadingDiv.addClass('hidden');
                    $("#send_request").show();
                    
                    var trimmed = data.trim();
                    if (trimmed == "true") {
                        if (typeof LMSNotification !== 'undefined') {
                            LMSNotification.success("Message Sent Successfully");
                            selectedFiles = [];
                            updateFileInputAndPreview();
                            $('#modal_helpdesk').modal('hide');
                        } else {
                            Swal.fire({
                                title: 'Success!',
                                text: 'Message Sent Successfully',
                                icon: 'success',
                                confirmButtonText: 'OK',
                                customClass: {
                                    confirmButton: 'forma-button'
                                },
                                buttonsStyling: false
                            }).then(function() {
                                selectedFiles = [];
                                updateFileInputAndPreview();
                                $('#modal_helpdesk').modal('hide');
                            });
                        }
                    } else {
                        alert(trimmed || "An error occurred when processing your request");
                    }
                },
                error: function(error) {
                    loadingDiv.addClass('hidden');
                    $("#send_request").show();
                    Swal.fire({
                        title: 'Error!',
                        text: 'An error occurrred when processing your request',
                        icon: 'error',
                        confirmButtonText: 'OK',
                        customClass: {
                            confirmButton: 'forma-button'
                        },
                        buttonsStyling: false
                    });
                }
            });
        }
    });
});

function validateEmail(email) {
    var reg = /^(([^<>()[\]\\.,;:\s@\"]+(\.[^<>()[\]\\.,;:\s@\"]+)*)|(\".+\"))@((\[[0-9]{1,3}\.[0-9]{1,3}\.[0-9]{1,3}\.[0-9]{1,3}\])|(([a-zA-Z\-0-9]+\.)+[a-zA-Z]{2,}))$/;
    return reg.test(email);
}

function clearForm(){
    $("#msg").val('');
    $("#oggetto").val('');
}

function getScreenSize () {
    var mql = window.matchMedia("(orientation: portrait)");

    if(mql.matches) {
        return {width: screen.width, height: screen.height};
    } else {
        return {width: screen.height, height: screen.width};
    }
}
