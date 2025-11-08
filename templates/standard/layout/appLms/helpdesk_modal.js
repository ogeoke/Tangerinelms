$(document).ready(function() {
    const form = $('#contact');
    const loadingDiv = $('#loading_div');
    const sendButton = $('#send_request');
    const modal = $('#modal_helpdesk');

    // Clear errors when modal is closed
    modal.on('hidden.bs.modal', function() {
        clearError();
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
                LMSNotification.error(message);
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

    $('#email').on('input blur', function() {
        const value = $(this).val().trim();
        if (value && !validateEmail(value)) {
            showError('Please enter a valid email address');
            $(this).focus();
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
    });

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
        console.log(document.getElementById('msgAlert'));
        if (!msg) {
            showError('Write a message for your request');
            $('#msgAlert').focus();
            return;
        } else if (msg.length < 10) {
            showError('Message must be at least 10 characters long');
            $('#msgAlert').focus();
            return;
        }

        // Check disclaimer
        const isDisclaimerChecked = $('#disclaimer').is(':checked');
        if (!isDisclaimerChecked) {
            showError('You must accept the disclaimer to continue');
            $('#disclaimer').focus();
            return;
        }

        // If all validations pass
        if (isOggettoValid && isEmailValid && isMsgValid && isDisclaimerChecked) {
            let isValid = true;

          // Validate Subject
          if (!validateField('oggetto')) {
              isValid = false;
          } 
          // Validate Email only if previous passed
          else if (!validateField('email')) {
              isValid = false;
          } 
          // Validate Message only if previous passed
          else if (!validateField('msgAlert')) {
              isValid = false;
          }

          // Check disclaimer (only if all above are valid)
          else if (!$('#disclaimer').is(':checked')) {
              showError('You must accept the disclaimer to continue');
              isValid = false;
          }

          if (isValid) {
              // Show loading state
              loadingDiv.removeClass('hidden');
              sendButton.prop('disabled', true);

              const formData = new FormData(this);
              if (window.screen) {
                  formData.append('help_req_resolution', `${window.screen.width}x${window.screen.height}`);
              }

              $.ajax({
                  url: 'index.php?r=lms/helpdesk/send',
                  type: 'POST',
                  data: formData,
                  processData: false,
                  contentType: false,
                  success: function(response) {
                      try {
                          const result = JSON.parse(response);
                          if (result.success) {
                              showError('Help request sent successfully', true);
                              LMSNotification.success('Help request sent successfully');
                              setTimeout(() => $('#modal_helpdesk').modal('hide'), 1500);
                          } else {
                              showError(result.message || 'Failed to send help request');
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
          }

        } 
    });
});