window.helpdeskModalActive = true;

$(document).ready(function() {
    if (typeof window.unbindLegacyHelpdesk === 'function') {
        window.unbindLegacyHelpdesk();
    }

    const form = $('#contact');
    const loadingDiv = $('#loading_div');
    const sendButton = $('#send_request');
    const modal = $('#modal_helpdesk');

    let selectedFiles = [];

    // The send button waits (it is greyed, not hidden) until the privacy box is ticked
    function setConsent(on) {
        sendButton.prop('disabled', !on);
        $('#hd_note').toggle(!on);
    }

    // Start again each time the modal is opened: nothing ticked, normal priority
    modal.on('show.bs.modal', function() {
        $("#disclaimer").prop("checked", false);
        $('#priorita_select').val('normal');
        $('#priorita').prop('checked', true);
        setConsent(false);
    });

    // The server reads "priorita" as: on = normal priority, missing = high
    $('#priorita_select').on('change', function() {
        $('#priorita').prop('checked', $(this).val() === 'normal');
    });

    // Clear errors, inputs, and attachments when modal is closed
    modal.on('hidden.bs.modal', function() {
        clearError();
        $('#oggetto').val('');
        $('#msg').val('');
        selectedFiles = [];
        updateFileInputAndPreview();
    });

    function validateEmail(email) {
        const reg = /^(([^<>()[\]\\.,;:\s@\"]+(\.[^<>()[\]\\.,;:\s@\"]+)*)|(\".+\"))@((\[[0-9]{1,3}\.[0-9]{1,3}\.[0-9]{1,3}\.[0-9]{1,3}\])|(([a-zA-Z\-0-9]+\.)+[a-zA-Z]{2,}))$/;
        return reg.test(email);
    }

    function showError(message, isSuccess = false) {
        const msgDiv = $('#msgDiv');
        const msgSpan = $('#msgAlert');

        if (msgDiv && msgSpan) {
            msgDiv.removeClass('hidden');
            if (isSuccess) {
                msgDiv.removeClass('alert-danger').addClass('alert-success');
            } else {
                msgDiv.removeClass('alert-success').addClass('alert-danger');
                if (typeof LMSNotification !== 'undefined') {
                    LMSNotification.error(message);
                }
            }
            msgSpan.text(message);
        }
    }

    function clearError() {
        const msgDiv = $('#msgDiv');
        const msgSpan = $('#msgAlert');
        if (msgDiv && msgSpan) {
            msgSpan.text('');
            msgDiv.addClass('hidden');
        }
    }

    // Real-time validation
    $('#oggetto').on('input blur', function() {
        const value = $(this).val().trim();
        if (value) {
            clearError();
        }
    });

    $('#email').on('blur', function() {
        const value = $(this).val().trim();
        if (value && !validateEmail(value)) {
            showError('Please enter a valid email address');
        } else {
            clearError();
        }
    });

    $('#msgAlert').on('input blur', function() {
        const value = $(this).val().trim();
        if (!value) {
            clearError();
        } else if (value.length < 10) {
            showError('Message must be at least 10 characters long');
            $(this).focus();
        } else {
            clearError();
        }
    });

    $('#disclaimer').on('change', function() {
        if ($(this).is(':checked')) {
            clearError();
        }
        setConsent($(this).is(':checked'));
    });

    // Screenshots input changed
    $('#screenshots').on('change', function(e) {
        const files = Array.from(e.target.files);
        
        files.forEach(file => {
            if (file.type.startsWith('image/')) {
                // Avoid duplicates by name & size check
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
            fileInput.files = dt.files;
        }
        
        if (selectedFiles.length === 0) {
            countSpan.text('No images selected');
        } else if (selectedFiles.length === 1) {
            countSpan.text('1 image selected');
        } else {
            countSpan.text(`${selectedFiles.length} images selected`);
        }
    }

    // Form submission
    form.on('submit', function(e) {
        e.preventDefault();
        
        // Clear any existing errors
        clearError();
        
        // Sequential validation
        const oggetto = $('#oggetto').val().trim();
        if (!oggetto) {
            showError('Subject is required');
            $('#oggetto').focus();
            return;
        }

        const email = $('#email').val().trim();
        if (email && !validateEmail(email)) {
            showError('Please enter a valid email address');
            $('#email').focus();
            return;
        }

        const msg = $('#modal_helpdesk #msg').val().trim();
        if (!msg) {
            showError('Write a message for your request');
            $('#msg').focus();
            return;
        } else if (msg.length < 10) {
            showError('Message must be at least 10 characters long');
            $('#msg').focus();
            return;
        }

        // Check disclaimer
        const isDisclaimerChecked = $('#disclaimer').is(':checked');
        if (!isDisclaimerChecked) {
            showError('You must accept the disclaimer to continue');
            $('#disclaimer').focus();
            return;
        }

        // Show loading state
        loadingDiv.removeClass('hidden');
        sendButton.prop('disabled', true);

        const formData = new FormData(this);
        if (window.screen) {
            formData.append('help_req_resolution', `${window.screen.width}x${window.screen.height}`);
        }

        $.ajax({
            url: 'ajax.server.php?r=helpdesk/show',
            type: 'POST',
            data: formData,
            processData: false,
            contentType: false,
            success: function(response) {
                function handleSuccess() {
                    selectedFiles = [];
                    updateFileInputAndPreview();
                    $('#modal_helpdesk').modal('hide');

                    if (typeof Swal !== 'undefined') {
                        Swal.fire({
                            title: 'Success!',
                            text: 'Message Sent Successfully',
                            icon: 'success',
                            confirmButtonText: 'OK',
                            customClass: {
                                confirmButton: 'forma-button'
                            },
                            buttonsStyling: false
                        });
                    } else if (typeof LMSNotification !== 'undefined') {
                        LMSNotification.success('Help request sent successfully');
                    } else {
                        showError('Help request sent successfully', true);
                    }
                }

                try {
                    const trimmed = response.trim();
                    if (trimmed === 'true') {
                        handleSuccess();
                    } else {
                        try {
                            const result = JSON.parse(trimmed);
                            if (result && (result.success || result === true)) {
                                handleSuccess();
                                return;
                            }
                        } catch (jsonErr) {}
                        showError(trimmed || 'Failed to send help request');
                    }
                } catch (e) {
                    showError('An error occurred while processing the response');
                }
            },
            error: function() {
                showError('Failed to send help request. Please try again.');
            },
            complete: function() {
                loadingDiv.addClass('hidden');
                sendButton.prop('disabled', false);
            }
        });
    });
});